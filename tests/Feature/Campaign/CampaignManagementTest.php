<?php

namespace Tests\Feature\Campaign;

use App\Enums\Campaign\CampaignStatus;
use App\Enums\Menu\MenuItemStatus;
use App\Events\Campaign\CampaignPublished;
use App\Exceptions\Billing\QuotaExceeded;
use App\Exceptions\Campaign\CampaignRuleViolation;
use App\Exceptions\Menu\MenuRuleViolation;
use App\Jobs\Campaign\ProcessCampaignSchedulesJob;
use App\Livewire\Tenant\Campaign\CampaignBuilder;
use App\Models\Audit\ActivityLog;
use App\Models\Campaign\Campaign;
use App\Models\Campaign\CampaignLimit;
use App\Models\Menu\MenuItem;
use App\Services\Campaign\CampaignService;
use App\Services\Menu\MenuItemService;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schedule;
use Livewire\Livewire;
use Tests\TestCase;

/** Phase 08 campaign builder and lifecycle (SRS §05, §09.2, §10; ADR-0018 §1–4, §14–17). */
class CampaignManagementTest extends TestCase
{
    use BuildsCampaigns, RefreshDatabase;

    private function violation(string $field, \Closure $action): void
    {
        try {
            $action();
            $this->fail("Accepted ($field)");
        } catch (CampaignRuleViolation $e) {
            $this->assertSame($field, $e->field, $e->getMessage());
        }
    }

    private function service(): CampaignService
    {
        return app(CampaignService::class);
    }

    public function test_owner_builds_and_publishes_a_campaign_through_the_builder(): void
    {
        $live = $this->livePortal('builder-owner');
        $r = $live['r'];
        $pilau = $this->itemId($r, 'Pilau');
        app(TenantContext::class)->set($r->tenant, $r->membership);

        Livewire::actingAs($r->owner)->test(CampaignBuilder::class)
            ->set('name', 'Pilau week')->set('title', 'Pilau 15% off')->set('terms', 'Dine in only.')
            ->set('offer_type', 'spending')->set('reward_type', 'percentage')->set('discount_value', '15')
            ->set('min_spend', '10,000')->set('items', [$pilau])->set('max_claims', '30')
            ->call('save')->assertHasNoErrors();

        $campaign = $this->inTenant($r->tenant, fn () => Campaign::query()->with(['reward', 'rules', 'limits', 'branches', 'menuItems'])->sole());
        $this->assertSame(CampaignStatus::Draft, $campaign->status);
        $this->assertSame(['percentage', '15.00'], [$campaign->reward->reward_type->value, (string) $campaign->reward->discount_value]);
        $this->assertSame('10000.00', $campaign->rule('min_spend'));
        $this->assertSame([30, 0], [$campaign->limits->max_claims, $campaign->limits->claimed_count]);
        $this->assertSame([$r->branch->id], $campaign->branches->modelKeys(), 'active branches are preselected');
        $this->assertSame([$pilau], $campaign->menuItems->pluck('public_id')->all());
        $this->assertTrue(ActivityLog::query()->where('action', 'campaign.created')->where('tenant_id', $r->tenant->id)->exists());

        app()->forgetScopedInstances();
        Event::fake([CampaignPublished::class]);
        $this->actingAs($r->owner)->post($this->tenantUrl($r->tenant, '/campaigns/'.$campaign->public_id.'/publish'))->assertRedirect()->assertSessionHas('status');
        Event::assertDispatched(CampaignPublished::class, fn ($e) => $e->change === 'published');
        $this->assertSame(CampaignStatus::Active, Campaign::acrossTenants()->findOrFail($campaign->id)->status);

        app()->forgetScopedInstances();
        $this->actingAs($r->owner)->get($this->tenantUrl($r->tenant, '/campaigns'))->assertOk()->assertSee('Pilau week');
        app()->forgetScopedInstances();
        $this->actingAs($r->owner)->get($this->tenantUrl($r->tenant, '/campaigns/'.$campaign->public_id))->assertOk()->assertSee('Pilau 15% off')->assertSee('Minimum spend TZS 10,000');
    }

    public function test_settings_are_validated_and_only_approved_rules_exist(): void
    {
        $live = $this->livePortal('builder-validate');
        $r = $live['r'];
        $other = $this->livePortal('builder-validate-other');
        $draft = fn (array $o) => $this->draft($r, $o);

        $this->violation('offer_type', fn () => $draft(['offer_type' => 'random']));
        $this->violation('reward_type', fn () => $draft(['reward_type' => 'cashback']));
        $this->violation('discount_value', fn () => $draft(['discount_value' => '120']));
        $this->violation('discount_value', fn () => $draft(['discount_value' => '0']));
        $this->violation('discount_value', fn () => $draft(['discount_value' => '1.234']));
        $this->violation('reward_item', fn () => $draft(['reward_type' => 'free_item', 'reward_item' => '']));
        $this->violation('ends_at', fn () => $draft(['starts_at' => '2030-01-02T10:00', 'ends_at' => '2030-01-01T10:00']));
        $this->violation('branches', fn () => $draft(['branches' => [$other['r']->branch->public_id]]));
        $this->violation('items', fn () => $draft(['items' => [$this->itemId($other['r'], 'Pilau')]]));
        $this->violation('schedules', fn () => $draft(['schedules' => [['day' => 8, 'starts_at' => '10:00', 'ends_at' => '11:00']]]));
        $this->violation('schedules', fn () => $draft(['schedules' => [['day' => 1, 'starts_at' => '22:00', 'ends_at' => '02:00']]]));
        $this->violation('max_claims', fn () => $draft(['max_claims' => '0']));
        $this->violation('voucher_validity_minutes', fn () => $draft(['voucher_validity_minutes' => '5']));
        $this->violation('title', fn () => $draft(['title' => str_repeat('x', 121)]));

        // The database refuses anything outside the allowlist, whatever the code does.
        $campaign = $draft([]);
        $this->expectException(QueryException::class);
        DB::table('campaign_rules')->insert(['tenant_id' => $r->tenant->id, 'campaign_id' => $campaign->id, 'rule_type' => 'php_eval', 'operator' => 'raw', 'rule_value' => 'phpinfo()', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_publishing_checks_offer_types_reviews_and_completeness(): void
    {
        $live = $this->livePortal('builder-publish');
        $r = $live['r'];
        $publish = fn (array $o) => $this->published($r, $o);

        // Phase 09: personal offer types and verified audiences work. Phase 10 (ADR-0020 §17):
        // loyalty offers publish too; members-only eligibility is covered in LoyaltyIntegrationTest.
        $this->assertSame('loyalty', $publish(['offer_type' => 'loyalty'])->offer_type->value);
        $this->violation('title', fn () => $publish(['title' => 'Leave us a Google review for 10% off']));
        $this->violation('title', fn () => $publish(['terms' => 'Tupe nyota tano']));
        $this->violation('title', fn () => $publish(['description' => 'Give us 5 stars']));
        $this->violation('schedules', fn () => $publish(['offer_type' => 'happy_hour']));
        $this->violation('min_spend', fn () => $publish(['offer_type' => 'spending']));
        $this->violation('items', fn () => $publish(['reward_type' => 'bogo', 'discount_value' => '']));
        $this->violation('min_eligible_quantity', fn () => $publish(['min_eligible_quantity' => '2']));
        $this->violation('max_claims', fn () => $publish(['max_claims' => '']));
        $this->violation('ends_at', fn () => $publish(['ends_at' => '']));
        $this->violation('branches', fn () => $publish(['branches' => []]));

        $this->assertSame(['loyalty'], Campaign::acrossTenants()->where('tenant_id', $r->tenant->id)->where('status', '!=', 'draft')->pluck('offer_type')->map->value->all());

        // The builder warns about review wording while typing.
        app(TenantContext::class)->set($r->tenant, $r->membership);
        Livewire::actingAs($r->owner)->test(CampaignBuilder::class)->set('title', 'Rate us on Google')->assertSee('Offers cannot ask for reviews or ratings');
    }

    public function test_lifecycle_and_schedules(): void
    {
        $live = $this->livePortal('builder-lifecycle');
        $r = $live['r'];
        $tz = $r->tenant->timezone;
        $later = $this->published($r, [
            'starts_at' => now()->setTimezone($tz)->addHour()->format('Y-m-d\TH:i'),
            'ends_at' => now()->setTimezone($tz)->addHours(3)->format('Y-m-d\TH:i'),
        ]);
        $this->assertSame(CampaignStatus::Scheduled, $later->status);

        $now = $this->published($r, ['name' => 'Now']);
        $this->assertSame(CampaignStatus::Active, $now->status);
        $s = fn (Campaign $c, string $action) => $this->inTenant($r->tenant, fn () => $this->service()->{$action}($c->fresh(), $r->owner));

        $this->assertSame(CampaignStatus::Paused, $s($now, 'pause')->status);
        $this->violation('status', fn () => $s($now, 'pause'));
        $this->violation('status', fn () => $s($now, 'publish'));
        $this->assertSame(CampaignStatus::Active, $s($now, 'resume')->status);
        $this->violation('status', fn () => $s($now, 'archive'));
        $this->assertSame(CampaignStatus::Ended, $s($now, 'end')->status);
        $this->violation('status', fn () => $s($now, 'resume'));
        $this->violation('status', fn () => $this->inTenant($r->tenant, fn () => $this->service()->update($now->fresh(), $this->offerData($r), $r->owner)));
        $this->assertSame(CampaignStatus::Archived, $s($now, 'archive')->status);

        // The scheduler starts and ends campaigns on their dates.
        $this->travel(61)->minutes();
        (new ProcessCampaignSchedulesJob)->handle($this->service());
        $this->assertSame(CampaignStatus::Active, Campaign::acrossTenants()->findOrFail($later->id)->status);
        $this->travel(3)->hours();
        (new ProcessCampaignSchedulesJob)->handle($this->service());
        $this->assertSame(CampaignStatus::Ended, Campaign::acrossTenants()->findOrFail($later->id)->status);
        $this->assertTrue(ActivityLog::query()->where('action', 'campaign.ended')->where('subject_id', $later->id)->exists());

        $events = collect(Schedule::events())->map->description;
        $this->assertContains('campaigns:process-schedules', $events);
        $this->assertContains('campaigns:expire-coupons', $events);
    }

    public function test_plan_limit_counts_running_campaigns(): void
    {
        $live = $this->livePortal('builder-limit');
        $r = $live['r'];
        $this->setFeature($r, CampaignService::LIMIT, true, 2);

        $a = $this->published($r, ['name' => 'A']);
        $this->published($r, ['name' => 'B']);
        $this->draft($r, ['name' => 'Draft does not count']);
        try {
            $this->published($r, ['name' => 'C']);
            $this->fail('over the limit');
        } catch (QuotaExceeded) {
        }

        // Pausing keeps the place; ending frees it.
        $this->inTenant($r->tenant, fn () => $this->service()->pause($a, $r->owner));
        $this->expectExceptionObject(new QuotaExceeded(CampaignService::LIMIT, 2));
        try {
            $this->published($r, ['name' => 'D']);
        } finally {
            $this->inTenant($r->tenant, fn () => $this->service()->end($a->fresh(), $r->owner));
            app()->forgetScopedInstances();
            $this->assertSame(CampaignStatus::Active, $this->published($r, ['name' => 'E'])->status);
        }
    }

    public function test_settings_lock_once_vouchers_exist_and_quota_only_rises(): void
    {
        $live = $this->livePortal('builder-lock');
        $r = $live['r'];
        $campaign = $this->published($r);
        $data = $this->offerData($r, ['discount_value' => '25', 'starts_at' => $campaign->starts_at->setTimezone($r->tenant->timezone)->format('Y-m-d\TH:i')]);
        $update = fn (array $o) => $this->inTenant($r->tenant, fn () => $this->service()->update($campaign->fresh(), $o + $data, $r->owner));

        // Before any voucher, a published campaign can still change its reward.
        $update([]);
        $this->claim($r, $campaign);
        $this->claim($r, $campaign);

        $this->violation('locked', fn () => $update(['discount_value' => '30']));
        $this->violation('locked', fn () => $update(['min_spend' => '5000']));
        $this->violation('locked', fn () => $update(['is_stackable' => true]));
        $this->violation('max_claims', fn () => $update(['max_claims' => '1']));

        $updated = $update(['title' => 'Now 25% off lunch', 'max_claims' => '80', 'ends_at' => now()->setTimezone($r->tenant->timezone)->addDays(20)->format('Y-m-d\TH:i')]);
        $this->assertSame('Now 25% off lunch', $updated->title);
        $this->assertSame(80, CampaignLimit::acrossTenants()->where('campaign_id', $campaign->id)->value('max_claims'));

        // The database refuses a quota below the vouchers claimed.
        $this->expectException(QueryException::class);
        DB::table('campaign_limits')->where('campaign_id', $campaign->id)->update(['max_claims' => 1]);
    }

    public function test_permissions_branch_scope_and_isolation(): void
    {
        $live = $this->livePortal('builder-scope');
        $r = $live['r'];
        $second = $this->addBranch($r->tenant, 'Kariakoo');
        $campaign = $this->published($r);

        $marketing = $this->addMember($r->tenant, 'marketing_manager');
        $waiter = $this->addMember($r->tenant, 'waiter')->user;
        app()->forgetScopedInstances();

        $this->actingAs($marketing->user)->get($this->tenantUrl($r->tenant, '/campaigns/create'))->assertOk();
        app()->forgetScopedInstances();
        $this->actingAs($waiter)->get($this->tenantUrl($r->tenant, '/campaigns'))->assertForbidden();
        app()->forgetScopedInstances();
        $this->actingAs($waiter)->post($this->tenantUrl($r->tenant, '/campaigns/'.$campaign->public_id.'/pause'))->assertForbidden();

        // Limited to one branch: can look, cannot manage.
        $this->limitToBranches($marketing, [$second]);
        app()->forgetScopedInstances();
        $this->actingAs($marketing->user)->get($this->tenantUrl($r->tenant, '/campaigns/'.$campaign->public_id))->assertOk();
        app()->forgetScopedInstances();
        $this->actingAs($marketing->user)->get($this->tenantUrl($r->tenant, '/campaigns/create'))->assertForbidden();
        app()->forgetScopedInstances();
        $this->actingAs($marketing->user)->post($this->tenantUrl($r->tenant, '/campaigns/'.$campaign->public_id.'/pause'))->assertForbidden();

        // Another restaurant's campaign is not found.
        $other = $this->livePortal('builder-scope-other');
        $foreign = $this->published($other['r']);
        app()->forgetScopedInstances();
        $this->actingAs($r->owner)->get($this->tenantUrl($r->tenant, '/campaigns/'.$foreign->public_id))->assertNotFound();
        app()->forgetScopedInstances();
        $this->actingAs($r->owner)->post($this->tenantUrl($r->tenant, '/campaigns/'.$foreign->public_id.'/pause'))->assertNotFound();
        $this->assertSame(CampaignStatus::Active, Campaign::acrossTenants()->findOrFail($foreign->id)->status);

        // A plan without campaigns hides the module.
        $this->setFeature($r, 'campaigns.enabled', false);
        $this->actingAs($r->owner)->get($this->tenantUrl($r->tenant, '/campaigns'))->assertForbidden();
    }

    public function test_banner_is_public_only_while_the_offer_is_published_and_records_cannot_be_deleted(): void
    {
        $live = $this->livePortal('builder-banner');
        $r = $live['r'];
        $campaign = $this->draft($r);
        app()->forgetScopedInstances();
        $this->actingAs($r->owner)->post($this->tenantUrl($r->tenant, '/campaigns/'.$campaign->public_id.'/banner'), ['banner' => $this->photo(1200, 500)])->assertSessionHas('status');
        $banner = $this->inTenant($r->tenant, fn () => Campaign::query()->with('banner')->findOrFail($campaign->id)->banner);
        $this->assertSame('campaign_banner', $banner->purpose->value);

        $url = route('customer.media', ['restaurant' => 'builder-banner', 'media' => $banner->public_id]);
        $this->get($url)->assertNotFound();
        $this->inTenant($r->tenant, fn () => $this->service()->publish($campaign, $r->owner));
        app()->forgetScopedInstances();
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');

        // A branch used by an offer, and an item given away by one, cannot be deleted.
        $chai = $this->inTenant($r->tenant, fn () => MenuItem::query()->where('name', 'Chai')->firstOrFail());
        $this->draft($r, ['name' => 'Free chai', 'reward_type' => 'free_item', 'reward_item' => $chai->public_id, 'discount_value' => '']);
        $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->setStatus($chai, MenuItemStatus::Archived, $r->owner));
        $this->expectException(MenuRuleViolation::class);
        $this->inTenant($r->tenant, fn () => app(MenuItemService::class)->delete($chai->fresh(), $r->owner));
    }
}
