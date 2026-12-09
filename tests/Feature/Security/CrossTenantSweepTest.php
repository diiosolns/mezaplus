<?php

namespace Tests\Feature\Security;

use App\Enums\Billing\InvoiceType;
use App\Enums\Restaurant\MediaPurpose;
use App\Models\Billing\TenantSubscription;
use App\Services\Access\RoleService;
use App\Services\Billing\InvoiceService;
use App\Services\Customer\CustomerVisitService;
use App\Services\Feedback\FeedbackService;
use App\Services\Media\MediaService;
use App\Services\Menu\ModifierGroupService;
use App\Services\Platform\SupportTicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Loyalty\BuildsLoyalty;
use Tests\TestCase;

/**
 * Phase 12 isolation sweep (SRS §14 "cross-tenant records inaccessible", ADR-0022 §6): every
 * workspace page that takes a record (menus, items, branches, tables, QR codes, campaigns,
 * customers, loyalty, feedback, exports, tickets, invoices, media, roles, employees) is
 * requested by the owner of restaurant B with restaurant A's identifiers, in B's workspace and
 * in A's. Each must answer 403 or 404 — never A's data. New routes are covered automatically.
 */
class CrossTenantSweepTest extends TestCase
{
    use BuildsLoyalty, RefreshDatabase;

    /** Route parameter => table holding the record. */
    private const TABLES = [
        'account' => 'loyalty_accounts', 'branch' => 'branches', 'campaign' => 'campaigns', 'customer' => 'customers',
        'export' => 'report_exports', 'feedback' => 'customer_feedback', 'group' => 'modifier_groups', 'invoice' => 'invoices',
        'item' => 'menu_items', 'media' => 'media_assets', 'membership' => 'tenant_memberships', 'menu' => 'menus',
        'program' => 'loyalty_programs', 'qr' => 'qr_codes', 'reward' => 'loyalty_rewards', 'role' => 'roles',
        'table' => 'restaurant_tables', 'ticket' => 'support_tickets', 'tag' => 'dietary_tags', 'category' => 'menu_categories',
        'image' => 'menu_item_images', 'coupon' => 'coupons', 'voucher' => 'coupons', 'visit' => 'customer_visits', 'claim' => 'loyalty_reward_claims',
    ];

    public function test_no_workspace_page_opens_another_restaurants_record(): void
    {
        ['r' => $a, 'program' => $program] = $this->loyaltyRestaurant('sweep-a');
        $this->reward($a, $program);
        $this->published($a);
        $customer = $this->verifiedCustomer($a, 'sweep@example.com');
        $this->earn($a, $customer, '20000');
        $this->qr($a, ['type' => 'restaurant']);
        $this->addMember($a->tenant, 'waiter');
        $this->inTenant($a->tenant, function () use ($a, $customer): void {
            app(RoleService::class)->create('Night shift', null, ['menus.view'], $a->owner);
            app(ModifierGroupService::class)->save(null, ['name' => 'Sauce', 'options' => [['name' => 'Chilli']]], $a->owner);
            app(FeedbackService::class)->submit($a->tenant, $a->branch, $customer, null, null, 4, 'Good', false, 'en');
            app(SupportTicketService::class)->open($a->tenant, $a->owner, 'Printer', 'QR sheet prints faint', 'normal');
            app(MediaService::class)->store($this->photo(), MediaPurpose::Logo, $a->owner);
        });
        DB::table('report_exports')->insert(['tenant_id' => $a->tenant->id, 'public_id' => (string) Str::ulid(), 'user_id' => $a->owner->id,
            'report' => 'daily', 'format' => 'csv', 'filters' => '{}', 'status' => 'queued', 'expires_at' => now()->addDay(),
            'created_at' => now(), 'updated_at' => now()]);
        $sub = TenantSubscription::acrossTenants()->where('tenant_id', $a->tenant->id)->firstOrFail();
        $this->inTenant($a->tenant, fn () => app(InvoiceService::class)->issue($sub, InvoiceType::Renewal, $sub->plan, '1.00', now(), now()->addMonth()));
        unset($customer);

        $b = $this->readyRestaurant(['slug' => 'sweep-b', 'restaurant_name' => 'Sweep B']);

        $checked = 0;
        $missing = [];
        $leaks = [];
        foreach (Router::getRoutes() as $route) {
            /** @var Route $route */
            if (! str_starts_with($route->uri(), 'app/{tenant}') || ! in_array('GET', $route->methods(), true)) {
                continue;
            }
            $params = array_values(array_diff($route->parameterNames(), ['tenant']));
            if ($params === []) {
                continue;
            }
            $values = [];
            foreach ($params as $param) {
                $value = $this->recordOf($a->tenant->id, $param);
                if ($value === null) {
                    $missing[$route->uri()] = $param;

                    continue 2;
                }
                $values[$param] = $value;
            }
            foreach ([$b->tenant->slug, $a->tenant->slug] as $slug) {
                $uri = '/'.str_replace('{tenant}', $slug, $route->uri());
                foreach ($values as $param => $value) {
                    $uri = preg_replace('/\{'.$param.'(:[a-z_]+)?\??\}/', $value, $uri);
                }
                $status = $this->actingAs($b->owner)->get($uri)->status();
                $checked++;
                if (! in_array($status, [403, 404], true)) {
                    $leaks[] = "{$status} {$uri}";
                }
            }
        }

        if (getenv('SWEEP_REPORT')) {
            fwrite(STDERR, "checked {$checked}; not covered: ".json_encode($missing).PHP_EOL);
        }
        $this->assertSame([], $leaks, 'Restaurant B reached restaurant A\'s records');
        $this->assertSame([], $missing, 'Routes not covered');
        $this->assertGreaterThanOrEqual(50, $checked, 'Too few routes checked: '.json_encode($missing));

        // Control: A's owner does open the same records in A's workspace.
        $menu = DB::table('menus')->where('tenant_id', $a->tenant->id)->value('public_id');
        $this->actingAs($a->owner)->get('/app/sweep-a/menus/'.$menu)->assertOk();
        unset($program);
        $this->assertTrue(class_exists(CustomerVisitService::class));
    }

    public function test_no_portal_page_shows_another_restaurants_menu_item_offer_or_image(): void
    {
        $a = $this->livePortal('portal-a', 'Portal A')['r'];
        $campaign = $this->published($a);
        $logo = $this->inTenant($a->tenant, fn () => app(MediaService::class)->store($this->photo(), MediaPurpose::Logo, $a->owner));
        DB::table('restaurant_profiles')->where('tenant_id', $a->tenant->id)->update(['logo_media_id' => $logo->id]);
        $this->livePortal('portal-b', 'Portal B');

        $ids = [
            'menu' => $this->recordOf($a->tenant->id, 'menu'), 'item' => $this->recordOf($a->tenant->id, 'item'),
            'campaign' => $campaign->public_id, 'media' => $this->recordOf($a->tenant->id, 'media'),
        ];
        $pages = ['/r/{slug}/menu/'.$ids['menu'], '/r/{slug}/items/'.$ids['item'], '/r/{slug}/offers/'.$ids['campaign'], '/r/{slug}/media/'.$ids['media']];
        foreach ($pages as $page) {
            $this->assertSame(200, $this->get(str_replace('{slug}', 'portal-a', $page))->status(), $page);
            $this->get(str_replace('{slug}', 'portal-b', $page))->assertNotFound();
        }
    }

    private function recordOf(int $tenantId, string $param): ?string
    {
        $table = self::TABLES[$param] ?? null;
        if ($table === null || ! Schema::hasTable($table)) {
            return null;
        }
        $query = DB::table($table);
        if (Schema::hasColumn($table, 'tenant_id')) {
            $query->where('tenant_id', $tenantId);
        } else {
            return null;
        }
        $column = Schema::hasColumn($table, 'public_id') ? 'public_id' : 'id';
        $value = $query->orderBy('id')->value($column);

        return $value === null ? null : (string) $value;
    }
}
