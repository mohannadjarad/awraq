<?php

namespace Tests\Feature;

use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OfficeSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('portal.disk', 'local'));
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $office = Office::factory()->create();

        $this->get(route('app.settings.office'))->assertRedirect(route('login'));
        $this->put(route('app.settings.office.update'), ['name' => 'Hacked'])->assertRedirect(route('login'));

        $this->assertNotSame('Hacked', $office->fresh()->name);
    }

    public function test_owner_can_view_office_settings(): void
    {
        $office = Office::factory()->create(['name' => 'Noor Accounting']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $response = $this->actingAs($owner)->get(route('app.settings.office'));

        $response->assertOk();
        $response->assertSee(__('app.settings.office_title', locale: 'en'));
        $response->assertSee('Noor Accounting');
        $response->assertSee(__('app.common.save_changes', locale: 'en'));
    }

    public function test_owner_can_update_office_settings(): void
    {
        $office = Office::factory()->create([
            'country' => 'sa',
            'timezone' => 'Asia/Riyadh',
            'default_locale' => 'ar',
        ]);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $response = $this->actingAs($owner)->put(route('app.settings.office.update'), [
            'name' => 'Noor Accounting & Tax',
            'country' => 'eg',
            'default_locale' => 'en',
            'timezone' => 'Africa/Cairo',
            'brand_color' => '#123abc',
        ]);

        $response->assertRedirect(route('app.settings.office'));
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success', __('app.settings.office_updated', locale: 'en'));

        $office->refresh();

        $this->assertSame('Noor Accounting & Tax', $office->name);
        $this->assertSame('eg', $office->country);
        $this->assertSame('en', $office->default_locale);
        $this->assertSame('Africa/Cairo', $office->timezone);
        $this->assertSame('#123abc', $office->brand_color);
    }

    public function test_office_settings_are_validated(): void
    {
        $office = Office::factory()->create(['name' => 'Original Name']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $response = $this->actingAs($owner)
            ->from(route('app.settings.office'))
            ->put(route('app.settings.office.update'), [
                'name' => '',
                'country' => 'fr',
                'default_locale' => 'de',
                'timezone' => 'Mars/Phobos',
                'brand_color' => 'not-a-color',
            ]);

        $response->assertRedirect(route('app.settings.office'));
        $response->assertSessionHasErrors(['name', 'country', 'default_locale', 'timezone', 'brand_color']);

        $this->assertSame('Original Name', $office->fresh()->name);
        $this->assertSame('sa', $office->fresh()->country);
    }

    public function test_owner_can_upload_a_logo_to_the_private_disk_and_it_is_served_publicly(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $response = $this->actingAs($owner)->put(route('app.settings.office.update'), array_merge(
            $this->payload($office),
            ['logo' => UploadedFile::fake()->image('logo.png', 300, 300)],
        ));

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('app.settings.office'));

        $office->refresh();

        $this->assertNotNull($office->logo_path);
        $this->assertStringStartsWith("offices/{$office->id}/branding/", $office->logo_path);
        $this->assertStringEndsWith('.png', $office->logo_path);
        Storage::disk(config('portal.disk', 'local'))->assertExists($office->logo_path);

        $logoResponse = $this->get($office->logoUrl());

        $logoResponse->assertOk();
        $logoResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $logoResponse->assertHeader('Cache-Control', 'max-age=86400, public');
    }

    public function test_replacing_a_logo_deletes_the_old_file(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $disk = Storage::disk(config('portal.disk', 'local'));

        $this->actingAs($owner)->put(route('app.settings.office.update'), array_merge(
            $this->payload($office),
            ['logo' => UploadedFile::fake()->image('first.png', 200, 200)],
        ))->assertSessionHasNoErrors();

        $office->refresh();
        $firstPath = $office->logo_path;

        $this->actingAs($owner)->put(route('app.settings.office.update'), array_merge(
            $this->payload($office),
            ['logo' => UploadedFile::fake()->image('second.jpg', 200, 200)],
        ))->assertSessionHasNoErrors();

        $office->refresh();

        $this->assertNotSame($firstPath, $office->logo_path);
        $this->assertStringEndsWith('.jpg', $office->logo_path);
        $disk->assertMissing($firstPath);
        $disk->assertExists($office->logo_path);
    }

    public function test_owner_can_remove_the_logo(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $disk = Storage::disk(config('portal.disk', 'local'));

        $this->actingAs($owner)->put(route('app.settings.office.update'), array_merge(
            $this->payload($office),
            ['logo' => UploadedFile::fake()->image('logo.png', 200, 200)],
        ))->assertSessionHasNoErrors();

        $office->refresh();
        $logoPath = $office->logo_path;
        $logoUrl = $office->logoUrl();

        $this->actingAs($owner)->put(route('app.settings.office.update'), array_merge(
            $this->payload($office),
            ['remove_logo' => '1'],
        ))->assertSessionHasNoErrors();

        $office->refresh();

        $this->assertNull($office->logo_path);
        $this->assertNull($office->logoUrl());
        $disk->assertMissing($logoPath);
        $this->get($logoUrl)->assertNotFound();
    }

    public function test_logo_must_be_an_allowed_image_type(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $response = $this->actingAs($owner)
            ->from(route('app.settings.office'))
            ->put(route('app.settings.office.update'), array_merge(
                $this->payload($office),
                ['logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')],
            ));

        $response->assertSessionHasErrors('logo');
        $this->assertNull($office->fresh()->logo_path);
    }

    public function test_members_can_view_settings_but_cannot_update_them(): void
    {
        $office = Office::factory()->create(['name' => 'Noor Accounting']);
        $member = User::factory()->memberOf($office)->create(['locale' => 'en']);

        $this->actingAs($member)->get(route('app.settings.office'))
            ->assertOk()
            ->assertSee(__('app.settings.owner_only', locale: 'en'));

        $this->actingAs($member)->put(route('app.settings.office.update'), [
            'name' => 'Changed by member',
            'country' => 'sa',
            'default_locale' => 'ar',
            'timezone' => 'Asia/Riyadh',
            'brand_color' => '#0f766e',
        ])->assertForbidden();

        $this->assertSame('Noor Accounting', $office->fresh()->name);
    }

    public function test_owner_of_another_office_cannot_change_this_office(): void
    {
        $office = Office::factory()->create(['name' => 'Office A']);
        $otherOffice = Office::factory()->create(['name' => 'Office B']);
        $otherOwner = User::factory()->ownerOf($otherOffice)->create(['locale' => 'en']);

        $this->actingAs($otherOwner)->put(route('app.settings.office.update'), [
            'name' => 'Renamed by outsider',
            'country' => 'sa',
            'default_locale' => 'ar',
            'timezone' => 'Asia/Riyadh',
            'brand_color' => '#0f766e',
        ])->assertRedirect(route('app.settings.office'));

        $this->assertSame('Office A', $office->fresh()->name);
        $this->assertSame('Renamed by outsider', $otherOffice->fresh()->name);
    }

    public function test_logo_route_returns_not_found_when_no_logo_is_set(): void
    {
        $office = Office::factory()->create();

        $this->get(route('branding.logo', ['office' => $office->slug]))->assertNotFound();
    }

    /**
     * @return array<string, string>
     */
    private function payload(Office $office): array
    {
        return [
            'name' => $office->name,
            'country' => $office->country,
            'default_locale' => $office->default_locale,
            'timezone' => $office->timezone,
            'brand_color' => $office->brand_color ?: '#0f766e',
        ];
    }
}
