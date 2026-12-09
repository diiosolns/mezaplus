<?php

namespace App\Services\Menu;

use App\Enums\Menu\OptionStatus;
use App\Events\Menu\MenuItemUpdated;
use App\Exceptions\Menu\MenuRuleViolation;
use App\Models\Menu\MenuItemModifierGroup;
use App\Models\Menu\ModifierGroup;
use App\Models\Menu\ModifierOption;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * SRS §07.4 modifier groups and options (ADR-0016): reusable across items, each option adds
 * a fixed amount. min/max selection is shown to customers for information only (no ordering).
 */
class ModifierGroupService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
    ) {}

    /**
     * @param  array{name?: ?string, translations?: array<string, ?string>, min_selection?: int|string, max_selection?: int|string, status?: string, options?: array<array-key, array<string, mixed>>}  $data
     */
    public function save(?ModifierGroup $group, array $data, User $actor): ModifierGroup
    {
        $tenant = $this->context->tenantOrFail('save modifier group');
        $name = MenuInput::name($data['name'] ?? '', 'name', 80);
        $translations = MenuInput::nameTranslations($data['translations'] ?? null, $tenant->locale, 'translations', 80);
        $status = OptionStatus::tryFrom((string) ($data['status'] ?? 'active')) ?? throw new MenuRuleViolation(__('Choose a status from the list.'), 'status');
        $options = $this->options((array) ($data['options'] ?? []), $tenant->locale);
        $min = (int) ($data['min_selection'] ?? 0);
        $max = (int) ($data['max_selection'] ?? 1);
        $activeOptions = count(array_filter($options, fn (array $o): bool => $o['status'] === OptionStatus::Active));

        if ($options === []) {
            throw new MenuRuleViolation(__('Add at least one option.'), 'options');
        }
        if ($min < 0 || $max < 1 || $min > $max) {
            throw new MenuRuleViolation(__('The minimum must be between 0 and the maximum, and the maximum at least 1.'), 'max_selection');
        }
        if ($max > $activeOptions) {
            throw new MenuRuleViolation(__('The maximum cannot be more than the number of active options (:count).', ['count' => $activeOptions]), 'max_selection');
        }

        return DB::transaction(function () use ($group, $name, $translations, $status, $min, $max, $options, $actor): ModifierGroup {
            $locked = $group !== null ? ModifierGroup::query()->whereKey($group->id)->lockForUpdate()->firstOrFail() : new ModifierGroup;
            $locked->forceFill(['name' => $name, 'translations' => $translations, 'min_selection' => $min, 'max_selection' => $max, 'status' => $status])->save();

            $existing = ModifierOption::query()->where('modifier_group_id', $locked->id)->get()->keyBy('public_id');
            $keep = [];
            foreach ($options as $position => $o) {
                $option = ($o['public_id'] !== null ? $existing->get($o['public_id']) : null) ?? new ModifierOption;
                $option->forceFill([
                    'modifier_group_id' => $locked->id,
                    'name' => $o['name'],
                    'translations' => $o['translations'],
                    'additional_price' => $o['additional_price'],
                    'status' => $o['status'],
                    'sort_order' => $position + 1,
                ])->save();
                $keep[] = $option->id;
            }
            ModifierOption::query()->where('modifier_group_id', $locked->id)->whereNotIn('id', $keep)->delete();

            $this->audit->record($group === null ? 'menu.modifier_group_created' : 'menu.modifier_group_updated', $locked, ['options' => count($keep)], actor: $actor);
            foreach (MenuItemModifierGroup::query()->where('modifier_group_id', $locked->id)->pluck('menu_item_id') as $itemId) {
                MenuItemUpdated::dispatch($locked->tenant_id, (int) $itemId, 'modifiers');
            }

            return $locked;
        });
    }

    /** Refused while items still use the group. */
    public function delete(ModifierGroup $group, User $actor): void
    {
        DB::transaction(function () use ($group, $actor): void {
            $locked = ModifierGroup::query()->whereKey($group->id)->lockForUpdate()->firstOrFail();
            $uses = MenuItemModifierGroup::query()->where('modifier_group_id', $locked->id)->count();
            if ($uses > 0) {
                throw new MenuRuleViolation(trans_choice('Remove this group from :count item first.|Remove this group from :count items first.', $uses), 'group');
            }
            $this->audit->record('menu.modifier_group_deleted', $locked, ['name' => $locked->name], actor: $actor);
            $locked->delete();
        });
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $input
     * @return list<array{public_id: ?string, name: string, translations: ?array<string, string>, additional_price: string, status: OptionStatus}>
     */
    private function options(array $input, string $baseLocale): array
    {
        $options = [];
        foreach (array_values($input) as $i => $o) {
            if (trim((string) ($o['name'] ?? '')) === '' && trim((string) ($o['additional_price'] ?? '')) === '') {
                continue;
            }
            $options[] = [
                'public_id' => ($id = trim((string) ($o['public_id'] ?? ''))) === '' ? null : $id,
                'name' => MenuInput::name($o['name'] ?? '', "options.$i.name", 80),
                'translations' => MenuInput::nameTranslations((array) ($o['translations'] ?? []), $baseLocale, "options.$i.translations", 80),
                'additional_price' => trim((string) ($o['additional_price'] ?? '')) === '' ? '0.00' : MenuInput::price($o['additional_price'], "options.$i.additional_price"),
                'status' => OptionStatus::tryFrom((string) ($o['status'] ?? 'active')) ?? OptionStatus::Active,
            ];
        }

        if (count($options) > (int) config('menu.max_options_per_group', 20)) {
            throw new MenuRuleViolation(__('At most :max options per group.', ['max' => config('menu.max_options_per_group', 20)]), 'options');
        }
        $names = array_map(fn (array $o): string => mb_strtolower($o['name']), $options);
        if (count($names) !== count(array_unique($names))) {
            throw new MenuRuleViolation(__('Each option needs a different name.'), 'options');
        }

        return $options;
    }
}
