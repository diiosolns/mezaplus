<?php

namespace Tests\Feature\Restaurant;

use App\DTOs\Tenancy\TenantRegistrationResult;
use App\Livewire\Tenant\BrandingEditor;
use App\Models\Access\Role;
use App\Models\Billing\SubscriptionPlan;
use App\Models\Restaurant\RestaurantBranding;
use App\Models\Restaurant\RestaurantProfile;
use App\Models\Restaurant\SocialLink;
use App\Services\Billing\SubscriptionService;
use App\Services\Restaurant\BrandingService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** SRS §03 profile, contacts, social links and branding (BrandingEditor, plan gating, public DTO). */
class BrandingAndProfileTest extends TestCase
{
    use RefreshDatabase;

    private function editor(TenantRegistrationResult $r, $user = null)
    {
        app(TenantContext::class)->set($r->tenant, $r->membership);

        return Livewire::actingAs($user ?? $r->owner)->test(BrandingEditor::class);
    }

    private function branding(TenantRegistrationResult $r): RestaurantBranding
    {
        return $this->inTenant($r->tenant, fn () => RestaurantBranding::query()->firstOrFail());
    }

    private function publicBranding(TenantRegistrationResult $r)
    {
        app()->forgetScopedInstances();

        return $this->inTenant($r->tenant, fn () => app(BrandingService::class)->publicBranding());
    }

    public function test_registration_creates_profile_and_default_branding(): void
    {
        $r = $this->registerTenant(['restaurant_name' => 'Mama Lishe Corner', 'slug' => 'mama']);

        $profile = $this->inTenant($r->tenant, fn () => RestaurantProfile::query()->sole());
        $this->assertSame('Mama Lishe Corner', $profile->display_name);
        $branding = $this->branding($r);
        $this->assertSame(['#206bc4', 'auto', 'list', 'system'], [$branding->primary_color, $branding->theme->value, $branding->layout->value, $branding->font->value]);
    }

    public function test_restaurants_from_before_phase_05_get_a_profile_on_first_use(): void
    {
        $r = $this->registerTenant(['restaurant_name' => 'Old Place', 'slug' => 'old-place']);
        $this->inTenant($r->tenant, function (): void {
            RestaurantProfile::query()->delete();
            RestaurantBranding::query()->delete();
        });

        $this->actingAs($r->owner)->get($this->tenantUrl($r->tenant, 'settings'))->assertOk()->assertSee('value="Old Place"', false);
        $this->get($this->tenantUrl($r->tenant, 'branding'))->assertOk();
        $this->assertSame(1, $this->inTenant($r->tenant, fn () => RestaurantProfile::query()->count()));
        $this->assertSame(1, $this->inTenant($r->tenant, fn () => RestaurantBranding::query()->count()));
    }

    public function test_owner_saves_profile_contacts_and_timezone(): void
    {
        $r = $this->registerTenant(['slug' => 'profile-test']);
        $url = $this->tenantUrl($r->tenant, 'settings/profile');

        $this->actingAs($r->owner)->put($url, [
            'display_name' => 'Kahawa Corner', 'description' => 'Coffee & mandazi', 'phone' => '+255 712 345 678',
            'email' => 'Hello@Kahawa.example', 'website' => 'https://kahawa.example', 'timezone' => 'Africa/Nairobi',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $profile = $this->inTenant($r->tenant, fn () => RestaurantProfile::query()->sole());
        $this->assertSame(['Kahawa Corner', 'hello@kahawa.example', 'https://kahawa.example'], [$profile->display_name, $profile->email, $profile->website]);
        $this->assertSame('Africa/Nairobi', $r->tenant->refresh()->timezone);

        foreach ([
            ['display_name' => ''],
            ['website' => 'http://insecure.example'],
            ['website' => 'javascript:alert(1)'],
            ['email' => 'not-an-email'],
            ['phone' => 'call me'],
            ['timezone' => 'Mars/Olympus'],
            ['description' => str_repeat('x', 1001)],
        ] as $bad) {
            $this->put($url, array_merge(['display_name' => 'Kahawa Corner', 'timezone' => 'Africa/Nairobi'], $bad))
                ->assertSessionHasErrors(array_key_first($bad));
        }
    }

    public function test_social_links_accept_only_https_links_on_the_network(): void
    {
        $r = $this->registerTenant(['slug' => 'social-test']);
        $url = $this->tenantUrl($r->tenant, 'settings/social');
        $this->actingAs($r->owner);

        $this->put($url, ['social' => ['instagram' => 'https://www.instagram.com/kahawa', 'whatsapp' => 'https://wa.me/255712345678', 'facebook' => '']])
            ->assertSessionHasNoErrors();
        $this->assertSame(['instagram', 'whatsapp'], $this->inTenant($r->tenant, fn () => SocialLink::query()->orderBy('sort_order')->get()->map(fn ($l) => $l->platform->value)->all()));

        foreach ([
            'instagram' => 'http://instagram.com/kahawa',            // not https
            'facebook' => 'https://evil.example/facebook.com',         // wrong host
            'tiktok' => 'https://tiktok.com.evil.example/@x',          // look-alike host
            'x' => 'https://user:pass@x.com/kahawa',                    // credentials
            'youtube' => 'javascript:alert(1)//youtube.com',
        ] as $platform => $link) {
            $this->put($url, ['social' => [$platform => $link]])->assertSessionHasErrors('social.'.$platform);
        }
        $this->put($url, ['social' => ['myspace' => 'https://myspace.com/x']])->assertSessionHasErrors('social');

        $this->assertSame(2, $this->inTenant($r->tenant, fn () => SocialLink::query()->count()), 'failed saves change nothing');
    }

    public function test_branding_editor_previews_live_and_saves_allowlisted_values(): void
    {
        $r = $this->registerTenant(['slug' => 'brand-test', 'plan' => 'business']);

        $this->editor($r)
            ->set('primary_color', '#0B6E4F')
            ->assertSee('--brand-primary: #0b6e4f', false)
            ->set('layout', 'grid')
            ->assertSee('data-layout="grid"', false)
            ->set('secondary_color', '#f90')
            ->set('font', 'serif')
            ->set('theme', 'dark')
            ->call('save')
            ->assertHasNoErrors();

        $branding = $this->branding($r);
        $this->assertSame(['#0b6e4f', '#ff9900', 'dark', 'grid', 'serif'], [$branding->primary_color, $branding->secondary_color, $branding->theme->value, $branding->layout->value, $branding->font->value]);

        $this->editor($r)->set('primary_color', 'red; background:url(x)')->assertHasErrors('primary_color')->call('save')->assertHasErrors('primary_color');
        $this->editor($r)->set('layout', 'magazine')->call('save')->assertHasErrors('layout');
        $this->editor($r)->set('font', '"Comic Sans"; } body { display:none')->call('save')->assertHasErrors('font');
        $this->assertSame('#0b6e4f', $this->branding($r)->primary_color);
    }

    public function test_advanced_branding_needs_the_plan_feature_and_downgrades_keep_saved_values(): void
    {
        $r = $this->registerTenant(['slug' => 'starter-brand', 'plan' => 'starter']);

        // Starter: main colour and theme only.
        $this->editor($r)->assertSee('Not in your plan')->set('primary_color', '#123456')->set('theme', 'light')->call('save')->assertHasNoErrors();
        $this->editor($r)->set('layout', 'grid')->call('save')->assertHasErrors('layout');
        $this->assertSame(['#123456', 'list'], [$this->branding($r)->primary_color, $this->branding($r)->layout->value]);

        // Business: advanced values saved and published.
        $this->inTenant($r->tenant, fn () => app(SubscriptionService::class)->changePlan($r->tenant, SubscriptionPlan::query()->where('code', 'business')->firstOrFail(), $r->owner));
        app()->forgetScopedInstances();
        $this->editor($r)->set('layout', 'grid')->set('font', 'rounded')->set('secondary_color', '#ff0000')->call('save')->assertHasNoErrors();
        $public = $this->publicBranding($r);
        $this->assertSame(['grid', 'rounded', '#ff0000', true], [$public->layout, $public->font, $public->secondaryColor, $public->advanced]);

        // Back on Starter: values are kept, the public branding falls back to the defaults at once.
        $this->inTenant($r->tenant, fn () => app(SubscriptionService::class)->changePlan($r->tenant, SubscriptionPlan::query()->where('code', 'starter')->firstOrFail(), $r->owner));
        $public = $this->publicBranding($r);
        $this->assertSame(['list', 'system', '#123456', false], [$public->layout, $public->font, $public->secondaryColor, $public->advanced]);
        $this->assertSame('grid', $this->branding($r)->layout->value);
    }

    public function test_public_branding_dto_is_safe_cached_and_refreshed_after_changes(): void
    {
        $r = $this->registerTenant(['restaurant_name' => 'Pwani', 'slug' => 'pwani', 'plan' => 'business']);
        $first = $this->publicBranding($r);
        $this->assertSame('Pwani', $first->displayName);
        $this->assertSame('#ffffff', $first->onPrimaryColor, 'white text on the default blue');
        $this->assertSame('--brand-primary: #206bc4; --brand-on-primary: #ffffff; --brand-secondary: #206bc4; --brand-font: '.$first->fontStack.';', $first->cssVariables());

        $this->actingAs($r->owner)->put($this->tenantUrl($r->tenant, 'settings/profile'), ['display_name' => 'Pwani Grill', 'timezone' => 'Africa/Dar_es_Salaam'])->assertSessionHasNoErrors();
        $this->editor($r)->set('primary_color', '#ffe066')->call('save');

        $after = $this->publicBranding($r);
        $this->assertSame('Pwani Grill', $after->displayName);
        $this->assertSame('#000000', $after->onPrimaryColor, 'black text on a light yellow');
        $this->assertGreaterThanOrEqual(4.5, BrandingService::contrast($after->primaryColor, $after->onPrimaryColor));
    }

    public function test_names_are_escaped_in_the_preview(): void
    {
        $r = $this->registerTenant(['slug' => 'xss-test']);
        $this->actingAs($r->owner)->put($this->tenantUrl($r->tenant, 'settings/profile'), ['display_name' => '<script>alert(1)</script>', 'timezone' => 'Africa/Dar_es_Salaam'])->assertSessionHasNoErrors();

        $this->get($this->tenantUrl($r->tenant, 'branding'))->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_only_branding_and_settings_managers_get_in(): void
    {
        $r = $this->registerTenant(['slug' => 'perm-brand']);
        $manager = $this->addMember($r->tenant, 'manager');
        $branchManager = $this->addMember($r->tenant, 'branch_manager');
        $menuManager = $this->addMember($r->tenant, 'menu_manager');

        $this->actingAs($manager->user)->get($this->tenantUrl($r->tenant, 'settings'))->assertOk();
        $this->actingAs($manager->user)->get($this->tenantUrl($r->tenant, 'branding'))->assertOk();
        foreach ([$branchManager, $menuManager] as $m) {
            $this->actingAs($m->user)->get($this->tenantUrl($r->tenant, 'settings'))->assertForbidden();
            $this->actingAs($m->user)->get($this->tenantUrl($r->tenant, 'branding'))->assertForbidden();
            $this->actingAs($m->user)->put($this->tenantUrl($r->tenant, 'settings/profile'), ['display_name' => 'Hacked', 'timezone' => 'UTC'])->assertForbidden();
            $this->actingAs($m->user)->put($this->tenantUrl($r->tenant, 'settings/social'), ['social' => ['x' => 'https://x.com/h']])->assertForbidden();
        }

        // Livewire: a member without branding.manage cannot mount, and a demoted member's open editor stops working.
        $this->editor($r, $menuManager->user)->assertForbidden();
        // (a 403 response carries no snapshot, so each open editor is checked once)
        $saving = $this->editor($r, $manager->user)->set('primary_color', '#000000');
        $typing = $this->editor($r, $manager->user);
        $this->inTenant($r->tenant, fn () => $manager->roles()->sync([Role::query()->forTenant($r->tenant->id)->where('code', 'menu_manager')->value('id') => ['tenant_id' => $r->tenant->id]]));
        app(TenantContext::class)->clear();
        $saving->call('save')->assertForbidden();
        $typing->set('primary_color', '#000000')->assertForbidden();
        $this->assertSame('#206bc4', $this->branding($r)->primary_color);
    }

    public function test_another_restaurants_editor_cannot_write_here(): void
    {
        $a = $this->registerTenant(['slug' => 'brand-a']);
        $b = $this->registerTenant(['slug' => 'brand-b']);
        $saving = $this->editor($a)->set('primary_color', '#000000');
        $typing = $this->editor($a);

        app(TenantContext::class)->set($b->tenant, $b->membership);
        $saving->call('save')->assertForbidden();
        $typing->set('primary_color', '#000000')->assertForbidden();
        $this->assertSame('#206bc4', $this->branding($a)->primary_color);
        $this->assertSame('#206bc4', $this->branding($b)->primary_color);
    }
}
