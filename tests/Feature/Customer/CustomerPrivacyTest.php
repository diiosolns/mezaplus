<?php

namespace Tests\Feature\Customer;

use App\Enums\Customer\ConsentType;
use App\Jobs\Customer\CleanupExpiredVerificationCodesJob;
use App\Jobs\Customer\EraseInactiveCustomersJob;
use App\Models\Customer\Customer;
use App\Models\Customer\CustomerConsent;
use App\Models\Customer\CustomerSession;
use App\Models\Customer\CustomerVerificationChallenge;
use App\Models\Notification\NotificationLog;
use App\Services\Customer\CustomerPrivacyService;
use App\Services\Customer\CustomerService;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Phase 09 consent, profile, export, erasure, retention and staff access (ADR-0019 §6–10). */
class CustomerPrivacyTest extends TestCase
{
    use BuildsCustomers, RefreshDatabase;

    private function accountPost(string $slug, array $cookies, string $action, string $route, array $data = [])
    {
        app()->forgetScopedInstances();
        $page = $this->withHeaders($this->phone())->withBrowser($cookies)->get(route('customer.account', ['restaurant' => $slug]));
        [$token, $nonce] = $this->formFrom($page, $action);
        app()->forgetScopedInstances();
        $response = $this->withHeaders($this->origin())->withBrowser($cookies + [config('customers.form_cookie') => $nonce])
            ->post(route($route, ['restaurant' => $slug]), ['form_token' => $token] + $data);
        app()->forgetScopedInstances();

        return $response;
    }

    public function test_marketing_consent_is_separate_versioned_and_withdrawable(): void
    {
        $live = $this->livePortal('privacy-consent');
        $r = $live['r'];
        $this->enableEmail();

        // Privacy notice is required; marketing is optional.
        [, $cookies] = $this->requestCode('privacy-consent', 'c@example.com');
        app()->forgetScopedInstances();
        [$refused] = $this->confirmCode('privacy-consent', $this->lastCode('c@example.com'), $cookies, ['marketing' => '1']);
        $refused->assertStatus(422);
        $this->assertNull($this->customerByEmail($r, 'c@example.com'));
        app()->forgetScopedInstances();
        [, $cookies] = $this->confirmCode('privacy-consent', $this->lastCode('c@example.com'), $cookies, ['privacy' => '1']);
        $customer = $this->customerByEmail($r, 'c@example.com');
        $this->assertSame(['service'], CustomerConsent::acrossTenants()->where('customer_id', $customer->id)->pluck('consent_type')->map->value->all());

        // Turn personal offers on, off, on: history is kept, one active row at a time.
        $this->accountPost('privacy-consent', $cookies, '/customer/consent', 'customer.consent', ['marketing' => '1'])->assertStatus(303);
        $this->accountPost('privacy-consent', $cookies, '/customer/consent', 'customer.consent', ['marketing' => '0'])->assertStatus(303);
        $this->withBrowser($cookies)->get(route('customer.account', ['restaurant' => 'privacy-consent', 'done' => 'consent_off']))->assertSee('Personal offers are off.');
        config(['customers.policy_version' => '2027-01']);
        $this->accountPost('privacy-consent', $cookies, '/customer/consent', 'customer.consent', ['marketing' => '1'])->assertStatus(303);

        $rows = CustomerConsent::acrossTenants()->where('customer_id', $customer->id)->where('consent_type', 'marketing')->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertNotNull($rows[0]->revoked_at);
        $this->assertSame('2027-01', $rows[1]->policy_version);
        $this->assertNull($rows[1]->revoked_at);
        // The service consent was never touched.
        $this->assertSame(1, CustomerConsent::acrossTenants()->where('customer_id', $customer->id)->where('consent_type', 'service')->whereNull('revoked_at')->count());

        // The database refuses a second active consent of the same type.
        $this->expectException(QueryException::class);
        DB::table('customer_consents')->insert(['tenant_id' => $r->tenant->id, 'customer_id' => $customer->id, 'consent_type' => 'marketing',
            'policy_version' => 'x', 'source' => 'portal', 'granted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_customers_edit_their_name_and_set_their_birthday_once(): void
    {
        $live = $this->livePortal('privacy-profile');
        $this->enableEmail();
        $cookies = $this->signIn('privacy-profile', 'p@example.com');

        $this->accountPost('privacy-profile', $cookies, '/customer/profile', 'customer.profile', ['name' => 'Neema', 'birth_month' => '2', 'birth_day' => '30'])
            ->assertStatus(422)->assertSee('Choose a valid birthday');
        $this->accountPost('privacy-profile', $cookies, '/customer/profile', 'customer.profile', ['name' => 'Neema', 'birth_month' => '2', 'birth_day' => '29'])->assertStatus(303);
        $customer = $this->customerByEmail($live['r'], 'p@example.com');
        $this->assertSame([2, 29, 'Neema'], [$customer->birth_month, $customer->birth_day, $customer->name]);
        $this->assertNotNull($customer->birthday_set_at);

        $this->accountPost('privacy-profile', $cookies, '/customer/profile', 'customer.profile', ['name' => 'Neema J', 'birth_month' => '3', 'birth_day' => '1'])
            ->assertStatus(422)->assertSee('Your birthday is already saved.');
        $this->assertSame(2, $customer->fresh()->birth_month);
        $this->accountPost('privacy-profile', $cookies, '/customer/profile', 'customer.profile', ['name' => str_repeat('x', 81)])->assertStatus(422);
        $this->accountPost('privacy-profile', $cookies, '/customer/profile', 'customer.profile', ['name' => '<b>Neema</b>'])->assertStatus(303);
        $this->withBrowser($cookies)->get(route('customer.account', ['restaurant' => 'privacy-profile']))->assertDontSee('<b>Neema</b>', false);

        // Not signed in: back to the sign-in page, nothing changes.
        $this->accountPost('privacy-profile', [], '/customer/verify/request', 'customer.profile', ['name' => 'Hacker'])->assertStatus(303);
        $this->assertNotSame('Hacker', $customer->fresh()->name);
    }

    public function test_customers_download_their_data_and_delete_their_account(): void
    {
        $live = $this->livePortal('privacy-erase');
        $r = $live['r'];
        $this->enableEmail();
        $cookies = $this->signIn('privacy-erase', 'erase@example.com', ['privacy' => '1', 'marketing' => '1', 'name' => 'Erasto']);
        $customer = $this->customerByEmail($r, 'erase@example.com');

        $export = $this->withBrowser($cookies)->get(route('customer.export', ['restaurant' => 'privacy-erase']));
        $export->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="privacy-erase-my-data.json"');
        $this->assertSame('erase@example.com', $export->json('customer.email'));
        $this->assertSame('Erasto', $export->json('customer.name'));
        $this->assertCount(2, $export->json('consents'));
        $this->withBrowser([])->get(route('customer.export', ['restaurant' => 'privacy-erase']))->assertStatus(303);

        // Without the confirmation tick nothing happens.
        $this->accountPost('privacy-erase', $cookies, '/customer/delete', 'customer.delete')->assertStatus(422);
        $this->assertTrue($customer->fresh()->isActive());

        $this->accountPost('privacy-erase', $cookies, '/customer/delete', 'customer.delete', ['confirm' => '1'])->assertStatus(303);
        $erased = Customer::acrossTenants()->find($customer->id);
        $this->assertSame('erased', $erased->status->value);
        $this->assertNotNull($erased->erased_at);
        foreach (['name', 'phone_hash', 'phone_ciphertext', 'email_hash', 'email_ciphertext', 'email_verified_at', 'birth_month', 'visit_code_hash'] as $field) {
            $this->assertNull($erased->getRawOriginal($field), $field);
        }
        $this->assertSame(0, CustomerConsent::acrossTenants()->where('customer_id', $customer->id)->whereNull('revoked_at')->count());
        $this->assertSame(0, CustomerSession::acrossTenants()->whereNull('revoked_at')->count());
        $this->assertSame(0, CustomerVerificationChallenge::acrossTenants()->count());
        $this->assertNull(NotificationLog::query()->first()->destination_hint);
        $this->assertSame(1, DB::table('activity_logs')->where('action', 'customer.erased')->where('actor_type', 'customer')->count());
        $this->withBrowser($cookies)->get(route('customer.account', ['restaurant' => 'privacy-erase']))->assertSee('Send me a code');

        // The same address can register again later as a new customer.
        $this->travel(2)->minutes();
        app()->forgetScopedInstances();
        $this->signIn('privacy-erase', 'erase@example.com');
        $this->assertNotSame($customer->id, $this->customerByEmail($r, 'erase@example.com')->id);
    }

    public function test_retention_erases_inactive_customers_and_cleans_codes_and_logs(): void
    {
        $r = $this->livePortal('privacy-retention')['r'];
        $old = $this->verifiedCustomer($r, 'old@example.com');
        $this->travel(2)->minutes();
        $recent = $this->verifiedCustomer($r, 'recent@example.com');
        Customer::acrossTenants()->whereKey($old->id)->update(['last_seen_at' => now()->subMonths(25), 'registered_at' => now()->subMonths(30)]);

        // A lost challenge from two days ago and an old log line.
        DB::table('customer_verification_challenges')->update(['created_at' => now()->subDays(2), 'expires_at' => now()->subDays(2)->addMinutes(10)]);
        NotificationLog::query()->orderBy('id')->limit(1)->update(['created_at' => now()->subDays(91)]);

        (new EraseInactiveCustomersJob)->handle(app(TenantContext::class), app(CustomerPrivacyService::class));
        $this->assertSame('erased', Customer::acrossTenants()->find($old->id)->status->value);
        $this->assertSame('active', Customer::acrossTenants()->find($recent->id)->status->value);
        $this->assertSame(1, DB::table('activity_logs')->where('action', 'customer.erased')->where('metadata', 'like', '%retention%')->count());

        app(CleanupExpiredVerificationCodesJob::class)->handle();
        $this->assertSame(0, CustomerVerificationChallenge::acrossTenants()->count());
        $this->assertSame(1, NotificationLog::query()->count());

        // Retention switched off.
        config(['customers.retention.inactive_months' => 0]);
        Customer::acrossTenants()->whereKey($recent->id)->update(['last_seen_at' => now()->subYears(5)]);
        (new EraseInactiveCustomersJob)->handle(app(TenantContext::class), app(CustomerPrivacyService::class));
        $this->assertSame('active', Customer::acrossTenants()->find($recent->id)->status->value);
    }

    public function test_staff_see_masked_contacts_unless_they_manage_customers(): void
    {
        $r = $this->livePortal('privacy-staff')['r'];
        $customer = $this->verifiedCustomer($r, 'staffview@example.com');
        $url = $this->tenantUrl($r->tenant, '/customers/'.$customer->public_id);

        $viewer = $this->addMember($r->tenant, 'branch_manager')->user;
        $this->actingAs($viewer)->get($url)->assertOk()->assertSee('s•••@example.com')->assertDontSee('staffview@example.com')
            ->assertDontSee('Erase personal details');
        $this->actingAs($viewer)->get($this->tenantUrl($r->tenant, '/customers'))->assertOk()->assertSee('s•••@example.com')->assertDontSee('staffview@example.com');
        $this->actingAs($viewer)->get($url.'/export')->assertForbidden();
        $this->actingAs($viewer)->post($url.'/block')->assertForbidden();

        $cashier = $this->addMember($r->tenant, 'cashier')->user;
        $this->actingAs($cashier)->get($url)->assertForbidden();
        $this->actingAs($cashier)->get($this->tenantUrl($r->tenant, '/customers'))->assertForbidden();

        $owner = $r->owner;
        $this->actingAs($owner)->get($url)->assertOk()->assertSee('staffview@example.com');
        $download = $this->actingAs($owner)->get($url.'/export');
        $download->assertOk();
        $this->assertSame('staffview@example.com', $download->json('customer.email'));
        $this->assertSame(1, DB::table('activity_logs')->where('action', 'customer.exported')->where('actor_id', $owner->id)->count());

        $this->actingAs($owner)->patch($url, ['name' => 'Juma', 'birth_month' => '7', 'birth_day' => '7'])->assertRedirect();
        $this->assertSame('Juma', $customer->fresh()->name);
        $this->actingAs($owner)->post($url.'/erase')->assertSessionHasErrors('confirm');
        $this->actingAs($owner)->post($url.'/erase', ['confirm' => '1'])->assertRedirect();
        $this->assertSame('erased', Customer::acrossTenants()->find($customer->id)->status->value);
        $this->actingAs($owner)->patch($url, ['name' => 'Again'])->assertSessionHasErrors();
    }

    public function test_another_restaurant_cannot_reach_a_customer(): void
    {
        $a = $this->livePortal('privacy-iso-a')['r'];
        $b = $this->livePortal('privacy-iso-b', 'Other')['r'];
        $customer = $this->verifiedCustomer($a, 'iso@example.com');

        $this->actingAs($b->owner)->get($this->tenantUrl($b->tenant, '/customers/'.$customer->public_id))->assertNotFound();
        $this->actingAs($b->owner)->get($this->tenantUrl($b->tenant, '/customers/'.$customer->public_id.'/export'))->assertNotFound();
        $this->actingAs($b->owner)->post($this->tenantUrl($b->tenant, '/customers/'.$customer->public_id.'/erase'), ['confirm' => '1'])->assertNotFound();
        $this->actingAs($b->owner)->get($this->tenantUrl($b->tenant, '/customers'))->assertOk()->assertDontSee('i•••@example.com');
        $this->assertSame(0, $this->inTenant($b->tenant, fn () => app(CustomerService::class)->search('iso@example.com')->count()));
        $this->assertSame(1, $this->inTenant($a->tenant, fn () => app(CustomerService::class)->search('ISO@example.com ')->count()));
        $this->assertTrue($customer->fresh()->isActive());
        $this->assertTrue($this->inTenant($a->tenant, fn () => $customer->fresh()->hasActiveConsent(ConsentType::Service)));
    }
}
