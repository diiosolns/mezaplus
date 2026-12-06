<?php

namespace Tests\Feature\Platform;

use App\Livewire\Platform\ContactSettings;
use App\Models\Platform\PlatformSetting;
use App\Models\User;
use App\Services\Access\PlatformAccessService;
use App\Services\Platform\PlatformSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ContactSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_sees_current_contact_details(): void
    {
        $this->actingAs($this->platformOwner())->get('/platform/settings')
            ->assertOk()
            ->assertSeeLivewire(ContactSettings::class)
            ->assertSee('+255752194092')
            ->assertSee('support@mezaplus.nizybit.pw');
    }

    public function test_owner_can_update_contact_details(): void
    {
        $owner = $this->platformOwner();

        Livewire::actingAs($owner)->test(ContactSettings::class)
            ->set('phone', '+255 754 123 456')
            ->set('email', 'Help@MezaPlus.example')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('phone', '+255754123456');

        $settings = app(PlatformSettingsService::class);
        $this->assertSame('+255754123456', $settings->contactDetails()->phone);
        $this->assertSame('help@mezaplus.example', $settings->contactDetails()->email);
        $this->assertSame($owner->id, PlatformSetting::where('setting_key', 'contact.email')->value('updated_by'));

        $this->get('/contact')->assertSee('+255 754 123 456')->assertSee('help@mezaplus.example');
    }

    public function test_invalid_contact_details_are_rejected(): void
    {
        Livewire::actingAs($this->platformOwner())->test(ContactSettings::class)
            ->set('phone', 'call me')
            ->set('email', 'nope')
            ->call('save')
            ->assertHasErrors(['phone', 'email']);

        $this->assertSame('support@mezaplus.nizybit.pw', app(PlatformSettingsService::class)->contactDetails()->email);
    }

    public function test_non_owner_cannot_mount_or_call_component(): void
    {
        Livewire::actingAs(User::factory()->create())->test(ContactSettings::class)->assertForbidden();
        Livewire::test(ContactSettings::class)->assertForbidden();
    }

    public function test_owner_revoked_mid_session_cannot_save(): void
    {
        $owner = $this->platformOwner();
        $this->platformOwner(); // another owner, so revoking is allowed
        $component = Livewire::actingAs($owner)->test(ContactSettings::class);

        app(PlatformAccessService::class)->revokeRole($owner, 'owner');

        $component->set('email', 'attacker@example.com')->call('save')->assertForbidden();
        $this->assertSame('support@mezaplus.nizybit.pw', app(PlatformSettingsService::class)->contactDetails()->email);
    }
}
