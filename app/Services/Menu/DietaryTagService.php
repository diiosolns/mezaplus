<?php

namespace App\Services\Menu;

use App\Events\Menu\MenuItemUpdated;
use App\Exceptions\Menu\MenuRuleViolation;
use App\Models\Menu\Allergen;
use App\Models\Menu\DietaryTag;
use App\Models\Menu\MenuItemDietaryTag;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * SRS §07.4 dietary tags and allergens (ADR-0016). Each restaurant gets the default tags
 * (config/menu.php) at registration or on first use and may add its own; allergens are one
 * shared list.
 */
class DietaryTagService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
    ) {}

    /** Creates any missing default tags for the tenant in context (idempotent). */
    public function ensureDefaults(): void
    {
        $this->context->tenantOrFail('create dietary tags');
        $existing = DietaryTag::query()->pluck('code')->all();
        $order = 0;
        foreach ((array) config('menu.default_dietary_tags') as $code => $name) {
            $order++;
            if (in_array($code, $existing, true)) {
                continue;
            }
            try {
                $tag = new DietaryTag;
                $tag->forceFill(['code' => $code, 'name' => $name, 'is_default' => true, 'sort_order' => $order])->save();
            } catch (UniqueConstraintViolationException) {
                // Created by a concurrent request.
            }
        }
    }

    /** @return Collection<int, DietaryTag> */
    public function all(): Collection
    {
        if (! DietaryTag::query()->where('is_default', true)->exists()) {
            $this->ensureDefaults();
        }

        return DietaryTag::query()->orderBy('sort_order')->orderBy('id')->get();
    }

    /** @return Collection<int, Allergen> */
    public function allergens(): Collection
    {
        return Allergen::query()->orderBy('sort_order')->get();
    }

    /** @param  array{name?: ?string, translations?: array<string, ?string>}  $data */
    public function create(array $data, User $actor): DietaryTag
    {
        $tenant = $this->context->tenantOrFail('create dietary tag');
        $name = MenuInput::name($data['name'] ?? '', 'tag_name', 60);
        if (DietaryTag::query()->get()->contains(fn (DietaryTag $t): bool => mb_strtolower($t->label($tenant->locale)) === mb_strtolower($name))) {
            throw new MenuRuleViolation(__('This tag already exists.'), 'tag_name');
        }

        try {
            return DB::transaction(function () use ($tenant, $name, $data, $actor): DietaryTag {
                $tag = new DietaryTag;
                $tag->forceFill([
                    'code' => 'c-'.Str::lower((string) Str::ulid()), // 28 characters (code is 30)
                    'name' => $name,
                    'translations' => MenuInput::nameTranslations($data['translations'] ?? null, $tenant->locale, 'tag_translations', 60),
                    'is_default' => false,
                    'sort_order' => (int) DietaryTag::query()->max('sort_order') + 1,
                ])->save();
                $this->audit->record('menu.dietary_tag_created', $tag, ['name' => $name], actor: $actor);

                return $tag;
            });
        } catch (UniqueConstraintViolationException) {
            throw new MenuRuleViolation(__('This tag already exists.'), 'tag_name');
        }
    }

    /** Deletes one of the restaurant's own tags (default tags stay). */
    public function delete(DietaryTag $tag, User $actor): void
    {
        if ($tag->is_default) {
            throw new MenuRuleViolation(__('Default tags cannot be deleted.'), 'tag');
        }

        DB::transaction(function () use ($tag, $actor): void {
            $itemIds = MenuItemDietaryTag::query()->where('dietary_tag_id', $tag->id)->pluck('menu_item_id')->all();
            $this->audit->record('menu.dietary_tag_deleted', $tag, ['name' => $tag->name, 'items' => count($itemIds)], actor: $actor);
            $tag->delete();
            foreach ($itemIds as $itemId) {
                MenuItemUpdated::dispatch($tag->tenant_id, (int) $itemId, 'dietary_tags');
            }
        });
    }
}
