<?php

namespace Tests\Feature\Restaurant;

use App\DTOs\Tenancy\TenantRegistrationResult;
use App\Enums\Restaurant\MediaPurpose;
use App\Exceptions\Tenancy\MissingTenantContext;
use App\Models\Media\MediaAsset;
use App\Models\Restaurant\RestaurantProfile;
use App\Services\Media\MediaService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * SRS §12 uploads / ADR-0015: real-content checks, re-encoding (metadata and payloads
 * dropped), private tenant-separated storage and authorised, tenant-scoped serving.
 */
class MediaUploadTest extends TestCase
{
    use RefreshDatabase;

    private TenantRegistrationResult $a;

    private TenantRegistrationResult $b;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->a = $this->registerTenant(['restaurant_name' => 'Alpha Bistro', 'slug' => 'alpha']);
        $this->b = $this->registerTenant(['restaurant_name' => 'Beta Grill', 'slug' => 'beta']);
    }

    /** A real image file of the given type (GD-generated). */
    private function image(string $type, int $width, int $height, string $name = 'photo', string $append = ''): UploadedFile
    {
        $gd = imagecreatetruecolor($width, $height);
        imagefill($gd, 0, 0, imagecolorallocate($gd, 200, 40, 40));
        imagefilledrectangle($gd, 0, 0, (int) ($width / 2), (int) ($height / 2), imagecolorallocate($gd, 20, 90, 200));
        ob_start();
        match ($type) {
            'jpeg' => imagejpeg($gd, null, 90),
            'png' => imagepng($gd),
            'webp' => imagewebp($gd),
            'gif' => imagegif($gd),
        };
        $bytes = ob_get_clean().$append;
        imagedestroy($gd);

        return $this->file($bytes, $name.'.'.($type === 'jpeg' ? 'jpg' : $type), 'image/'.$type);
    }

    private function file(string $bytes, string $name, string $clientMime): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, $clientMime, null, true);
    }

    /** JPEG with an APP1 Exif segment carrying orientation 6 (rotate 90° clockwise) and a GPS marker string. */
    private function jpegWithExif(int $width, int $height): UploadedFile
    {
        $gd = imagecreatetruecolor($width, $height);
        ob_start();
        imagejpeg($gd);
        $jpeg = (string) ob_get_clean();

        // Minimal little-endian TIFF: IFD0 with Orientation (0x0112) = 6 and ImageDescription "GPS-SECRET".
        $desc = "GPS-SECRET\0";
        $tiff = "II*\0".pack('V', 8).pack('v', 2)
            .pack('vvVV', 0x0112, 3, 1, 6)
            .pack('vvVV', 0x010E, 2, strlen($desc), 8 + 2 + 24 + 4)
            .pack('V', 0).$desc;
        $app1 = "Exif\0\0".$tiff;
        $segment = "\xFF\xE1".pack('n', strlen($app1) + 2).$app1;

        return $this->file(substr($jpeg, 0, 2).$segment.substr($jpeg, 2), 'camera.jpg', 'image/jpeg');
    }

    private function upload(string $purpose, UploadedFile $file, ?TenantRegistrationResult $r = null)
    {
        $r ??= $this->a;

        return $this->actingAs($r->owner)->post($this->tenantUrl($r->tenant, 'branding/'.$purpose), ['image' => $file]);
    }

    private function profile(TenantRegistrationResult $r): RestaurantProfile
    {
        return $this->inTenant($r->tenant, fn () => RestaurantProfile::query()->firstOrFail());
    }

    public function test_valid_images_are_re_encoded_as_webp_in_tenant_separated_private_storage(): void
    {
        foreach (['jpeg' => 'logo', 'png' => 'cover', 'webp' => 'logo'] as $type => $purpose) {
            [$w, $h] = $purpose === 'logo' ? [300, 300] : [1000, 400];
            $this->upload($purpose, $this->image($type, $w, $h))->assertRedirect()->assertSessionHasNoErrors();
        }

        $assets = MediaAsset::acrossTenants()->where('tenant_id', $this->a->tenant->id)->get();
        $this->assertCount(2, $assets, 'the second logo replaced (and deleted) the first');
        foreach ($assets as $asset) {
            $this->assertSame('image/webp', $asset->mime_type);
            $this->assertStringStartsWith('tenants/'.$this->a->tenant->public_id.'/media/', $asset->path);
            $this->assertStringEndsWith('.webp', $asset->path);
            $bytes = Storage::disk('local')->get($asset->path);
            $this->assertSame('RIFF', substr($bytes, 0, 4));
            $this->assertSame('WEBP', substr($bytes, 8, 4));
            $this->assertSame(hash('sha256', $bytes), $asset->checksum);
        }
        $this->assertCount(2, Storage::disk('local')->allFiles('tenants/'.$this->a->tenant->public_id));
        $this->assertSame([], Storage::disk('local')->allFiles('tenants/'.$this->b->tenant->public_id));

        $profile = $this->profile($this->a);
        $this->assertNotNull($profile->logo_media_id);
        $this->assertNotNull($profile->cover_media_id);
    }

    public function test_large_images_are_scaled_down_to_the_purpose_box(): void
    {
        $this->upload('logo', $this->image('png', 1200, 600))->assertSessionHasNoErrors();

        $asset = MediaAsset::acrossTenants()->where('tenant_id', $this->a->tenant->id)->firstOrFail();
        $this->assertSame([512, 256], [$asset->width, $asset->height]);
    }

    public function test_exif_metadata_is_stripped_and_orientation_applied(): void
    {
        $file = $this->jpegWithExif(400, 200);
        $this->assertStringContainsString('GPS-SECRET', (string) file_get_contents($file->getRealPath()));

        $this->upload('logo', $file)->assertSessionHasNoErrors();

        $asset = MediaAsset::acrossTenants()->where('tenant_id', $this->a->tenant->id)->firstOrFail();
        $bytes = Storage::disk('local')->get($asset->path);
        $this->assertStringNotContainsString('GPS-SECRET', $bytes);
        $this->assertStringNotContainsString('Exif', $bytes);
        $this->assertSame([200, 400], [$asset->width, $asset->height], 'orientation 6 rotates the landscape photo to portrait');
    }

    public function test_a_polyglot_image_loses_its_payload(): void
    {
        $this->upload('logo', $this->image('jpeg', 300, 300, 'shell', '<?php system($_GET["c"]); ?>'))->assertSessionHasNoErrors();

        $asset = MediaAsset::acrossTenants()->where('tenant_id', $this->a->tenant->id)->firstOrFail();
        $this->assertStringNotContainsString('<?php', Storage::disk('local')->get($asset->path));
        $this->assertStringEndsWith('.webp', $asset->path, 'the client file name and extension are never used');
    }

    /** @return array<string, array{0: \Closure(self): UploadedFile}> */
    public static function unsafeUploads(): array
    {
        return [
            'svg with script' => [fn (self $t) => $t->file('<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><rect width="300" height="300"/></svg>', 'logo.svg', 'image/svg+xml')],
            'php named .jpg' => [fn (self $t) => $t->file("<?php echo 'pwned'; ?>", 'logo.jpg', 'image/jpeg')],
            'html named .png' => [fn (self $t) => $t->file('<html><script>alert(1)</script></html>', 'logo.png', 'image/png')],
            'gif' => [fn (self $t) => $t->image('gif', 300, 300)],
            'png renamed as jpg with wrong header' => [fn (self $t) => $t->file("\xFF\xD8\xFF\xE0garbage-not-a-jpeg", 'logo.jpg', 'image/jpeg')],
            'too small for a logo' => [fn (self $t) => $t->image('png', 100, 100)],
            'wider than the side limit' => [fn (self $t) => $t->image('png', 6001, 130)],
            'empty file' => [fn (self $t) => $t->file('', 'logo.png', 'image/png')],
        ];
    }

    #[DataProvider('unsafeUploads')]
    public function test_unsafe_uploads_are_rejected_and_nothing_is_stored(\Closure $make): void
    {
        $this->upload('logo', $make($this))->assertRedirect()->assertSessionHasErrors('image', null, 'logo');

        $this->assertSame(0, MediaAsset::acrossTenants()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertNull($this->profile($this->a)->logo_media_id);
    }

    public function test_size_and_pixel_limits_are_enforced(): void
    {
        config(['media.max_upload_kb' => 1]);
        $this->upload('logo', $this->image('png', 300, 300, 'big', str_repeat("\0", 2048)))->assertSessionHasErrors('image', null, 'logo');

        config(['media.max_upload_kb' => 5120, 'media.max_input_pixels' => 50_000]);
        $this->upload('cover', $this->image('png', 1000, 400))->assertSessionHasErrors('image', null, 'cover');

        $this->assertSame(0, MediaAsset::acrossTenants()->count());
    }

    public function test_service_refuses_without_a_tenant_context(): void
    {
        $this->expectException(MissingTenantContext::class);
        app(MediaService::class)->store($this->image('png', 300, 300), MediaPurpose::Logo, $this->a->owner);
    }

    public function test_media_is_served_only_to_members_of_its_restaurant(): void
    {
        $this->upload('logo', $this->image('png', 300, 300))->assertSessionHasNoErrors();
        $asset = MediaAsset::acrossTenants()->where('tenant_id', $this->a->tenant->id)->firstOrFail();

        $own = $this->actingAs($this->a->owner)->get($this->tenantUrl($this->a->tenant, 'media/'.$asset->public_id));
        $own->assertOk()
            ->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
        $this->assertStringContainsString('private', (string) $own->headers->get('Cache-Control'));
        $this->assertSame(Storage::disk('local')->get($asset->path), $own->getContent());

        // Same ETag: not modified.
        $this->get($this->tenantUrl($this->a->tenant, 'media/'.$asset->public_id), ['If-None-Match' => '"'.$asset->checksum.'"'])->assertStatus(304);

        // Another restaurant's owner: under their own workspace the id is not found; Alpha's workspace refuses them.
        $this->actingAs($this->b->owner)->get($this->tenantUrl($this->b->tenant, 'media/'.$asset->public_id))->assertNotFound();
        $this->actingAs($this->b->owner)->get($this->tenantUrl($this->a->tenant, 'media/'.$asset->public_id))->assertStatus(404);

        auth()->logout();
        $this->get($this->tenantUrl($this->a->tenant, 'media/'.$asset->public_id))->assertRedirect('/login');

        // Laravel's own /storage route for the private disk only serves signed URLs.
        foreach ([null, $this->a->owner] as $user) {
            $user !== null ? $this->actingAs($user) : auth()->logout();
            $this->assertContains($this->get('/storage/'.$asset->path)->getStatusCode(), [403, 404]);
        }
    }

    public function test_a_profile_can_never_reference_another_restaurants_media(): void
    {
        $this->upload('logo', $this->image('png', 300, 300), $this->b)->assertSessionHasNoErrors();
        $foreign = MediaAsset::acrossTenants()->where('tenant_id', $this->b->tenant->id)->firstOrFail();

        $this->expectException(QueryException::class);
        DB::table('restaurant_profiles')->where('tenant_id', $this->a->tenant->id)->update(['logo_media_id' => $foreign->id]);
    }

    public function test_replacing_and_removing_images_deletes_old_files(): void
    {
        $this->upload('logo', $this->image('png', 300, 300))->assertSessionHasNoErrors();
        $first = MediaAsset::acrossTenants()->firstOrFail();
        $this->upload('logo', $this->image('jpeg', 300, 300))->assertSessionHasNoErrors();

        $this->assertNull(MediaAsset::acrossTenants()->find($first->id));
        Storage::disk('local')->assertMissing($first->path);

        $second = MediaAsset::acrossTenants()->firstOrFail();
        $this->actingAs($this->a->owner)->delete($this->tenantUrl($this->a->tenant, 'branding/logo'))->assertRedirect();
        $this->assertNull($this->profile($this->a)->logo_media_id);
        Storage::disk('local')->assertMissing($second->path);
        $this->assertSame(0, MediaAsset::acrossTenants()->count());
    }

    public function test_uploads_need_branding_permission_and_are_rate_limited(): void
    {
        $waiter = $this->addMember($this->a->tenant, 'waiter');
        $this->actingAs($waiter->user)->post($this->tenantUrl($this->a->tenant, 'branding/logo'), ['image' => $this->image('png', 300, 300)])->assertForbidden();
        $this->actingAs($waiter->user)->get($this->tenantUrl($this->a->tenant, 'branding'))->assertForbidden();

        $unknown = $this->actingAs($this->a->owner)->post($this->tenantUrl($this->a->tenant, 'branding/banner'), ['image' => $this->image('png', 300, 300)]);
        $this->assertContains($unknown->status(), [404, 405], 'only logo and cover are accepted');

        for ($i = 0; $i < 20; $i++) {
            $this->upload('logo', $this->file('x', 'a.png', 'image/png'));
        }
        $this->upload('logo', $this->image('png', 300, 300))->assertStatus(429);
    }
}
