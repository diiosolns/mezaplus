<?php

namespace App\Services\Restaurant;

use App\Enums\Restaurant\TableStatus;
use App\Exceptions\Restaurant\DuplicateTableNumber;
use App\Exceptions\Restaurant\RestaurantRuleViolation;
use App\Models\Restaurant\RestaurantTable;
use App\Models\Tenancy\Branch;
use App\Models\User;
use App\Services\Audit\AuditService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * SRS §07.3 restaurant tables (ADR-0015). Callers authorize (branches.update with branch
 * scope). Table numbers are unique per branch: the service checks first for a friendly
 * message and the unique index (tenant, branch, number) decides races. Tables do not count
 * against a plan limit; Phase 07 QR codes will reference them.
 */
class TableService
{
    public const MAX_RANGE = 100;

    public function __construct(private readonly AuditService $audit) {}

    /** @param  array{table_number: string, name?: ?string, capacity?: ?int}  $data */
    public function create(Branch $branch, array $data, User $actor): RestaurantTable
    {
        $attributes = $this->attributes($data);

        return $this->guard($attributes['table_number'], fn (): RestaurantTable => DB::transaction(function () use ($branch, $attributes, $actor): RestaurantTable {
            $this->assertFree($branch, $attributes['table_number']);
            $table = new RestaurantTable;
            $table->forceFill($attributes + ['branch_id' => $branch->id, 'status' => TableStatus::Active])->save();
            $this->audit->record('table.created', $table, ['branch' => $branch->public_id, 'number' => $table->table_number], actor: $actor);

            return $table;
        }));
    }

    /**
     * Adds numbered tables from..to (e.g. 1-20, optional prefix "T" gives T1..T20) in one go.
     * Refused as a whole if any number already exists.
     *
     * @return int number of tables created
     */
    public function createRange(Branch $branch, int $from, int $to, string $prefix, ?int $capacity, User $actor): int
    {
        $prefix = trim($prefix);
        if ($from < 1 || $to < $from || $to - $from + 1 > self::MAX_RANGE || $to > 9999 || mb_strlen($prefix) > 10) {
            throw new RestaurantRuleViolation(__('Choose a range of at most :max tables, numbered 1 to 9999.', ['max' => self::MAX_RANGE]), 'from');
        }

        $numbers = array_map(fn (int $n): string => $prefix.$n, range($from, $to));

        return $this->guard($numbers[0].'…'.end($numbers), fn (): int => DB::transaction(function () use ($branch, $numbers, $capacity, $actor): int {
            $taken = RestaurantTable::query()->where('branch_id', $branch->id)->whereIn('table_number', $numbers)->pluck('table_number')->all();
            if ($taken !== []) {
                throw new DuplicateTableNumber(implode(', ', array_slice($taken, 0, 5)));
            }

            foreach ($numbers as $number) {
                $table = new RestaurantTable;
                $table->forceFill(['branch_id' => $branch->id, 'table_number' => $number, 'name' => null, 'capacity' => $capacity, 'status' => TableStatus::Active])->save();
            }
            $this->audit->record('table.range_created', $branch, ['from' => $numbers[0], 'to' => end($numbers), 'count' => count($numbers)], actor: $actor);

            return count($numbers);
        }));
    }

    /** @param  array{table_number: string, name?: ?string, capacity?: ?int}  $data */
    public function update(RestaurantTable $table, array $data, User $actor): RestaurantTable
    {
        $attributes = $this->attributes($data);

        return $this->guard($attributes['table_number'], fn (): RestaurantTable => DB::transaction(function () use ($table, $attributes, $actor): RestaurantTable {
            $locked = RestaurantTable::query()->whereKey($table->id)->lockForUpdate()->firstOrFail();
            if (mb_strtolower($locked->table_number) !== mb_strtolower($attributes['table_number'])) {
                $this->assertFree($locked->branch_id, $attributes['table_number']);
            }
            $locked->forceFill($attributes);
            $changes = array_keys($locked->getDirty());
            $locked->save();
            $this->audit->record('table.updated', $locked, ['changed' => $changes], actor: $actor);

            return $locked;
        }));
    }

    public function setStatus(RestaurantTable $table, TableStatus $status, User $actor): void
    {
        DB::transaction(function () use ($table, $status, $actor): void {
            $locked = RestaurantTable::query()->whereKey($table->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === $status) {
                return;
            }
            $locked->forceFill(['status' => $status])->save();
            $this->audit->record('table.status_changed', $locked, ['to' => $status->value], actor: $actor);
        });
    }

    /** Phase 07 must refuse deleting a table that has QR codes (deactivate instead). */
    public function delete(RestaurantTable $table, User $actor): void
    {
        DB::transaction(function () use ($table, $actor): void {
            $locked = RestaurantTable::query()->whereKey($table->id)->lockForUpdate()->firstOrFail();
            // Printed QR codes point at the table (Phase 07, ADR-0017): deactivate it instead.
            if (DB::table('qr_codes')->where('table_id', $locked->id)->lockForUpdate()->exists()) {
                throw new RestaurantRuleViolation(__('This table has QR codes. Set it to inactive instead.'), 'table');
            }
            $this->audit->record('table.deleted', $locked, ['number' => $locked->table_number], actor: $actor);
            $locked->delete();
        });
    }

    private function assertFree(Branch|int $branch, string $number): void
    {
        $branchId = $branch instanceof Branch ? $branch->id : $branch;

        if (RestaurantTable::query()->where('branch_id', $branchId)->where('table_number', $number)->exists()) {
            throw new DuplicateTableNumber($number);
        }
    }

    /**
     * Maps a lost race on the unique index to the same friendly error.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function guard(string $number, callable $callback): mixed
    {
        try {
            return $callback();
        } catch (UniqueConstraintViolationException) {
            throw new DuplicateTableNumber($number);
        }
    }

    /** @param  array<string, mixed>  $data  @return array{table_number: string, name: ?string, capacity: ?int} */
    private function attributes(array $data): array
    {
        $number = preg_replace('/\s+/u', ' ', trim((string) $data['table_number']));
        if ($number === '' || mb_strlen((string) $number) > 20) {
            throw new RestaurantRuleViolation(__('Enter a table number of up to 20 characters.'), 'table_number');
        }

        $capacity = $data['capacity'] ?? null;

        return [
            'table_number' => (string) $number,
            'name' => ($n = trim((string) ($data['name'] ?? ''))) === '' ? null : $n,
            'capacity' => $capacity === null || $capacity === '' ? null : (int) $capacity,
        ];
    }
}
