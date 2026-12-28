<?php

namespace Tests\Feature;

use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_arabic_is_the_default_locale_and_renders_right_to_left(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('<html lang="ar" dir="rtl">', false);
        $response->assertSee(__('app.landing.hero_title', locale: 'ar'));
        $response->assertSee(__('app.landing.cta_primary', locale: 'ar'));
    }

    public function test_guests_can_switch_to_english_and_stay_on_the_same_page(): void
    {
        $this->get('/locale/en?redirect=login')->assertRedirect('/login');
        $this->assertSame('en', session('locale'));

        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee('<html lang="en" dir="ltr">', false);
        $response->assertSee(__('app.auth.login_title', locale: 'en'));
        $response->assertSee('dir="ltr"', false);
    }

    public function test_guests_can_switch_back_to_arabic_from_the_home_page(): void
    {
        $this->get('/locale/en?redirect=/')->assertRedirect('/');

        $this->get('/')->assertSee('<html lang="en" dir="ltr">', false);

        $this->get('/locale/ar?redirect=/')->assertRedirect('/');

        $this->get('/')->assertSee('<html lang="ar" dir="rtl">', false);
    }

    public function test_unsupported_locales_are_rejected(): void
    {
        $this->get('/locale/fr')->assertNotFound();
        $this->get('/locale/ar?redirect=/')->assertRedirect('/');
        $this->assertSame('ar', session('locale'));
    }

    public function test_external_redirects_are_ignored(): void
    {
        $this->get('/locale/en?redirect=//evil.example')->assertRedirect('/');
        $this->get('/locale/en?redirect=https://evil.example')->assertRedirect('/');
        $this->get('/locale/en?redirect=/\\evil.example')->assertRedirect('/');
    }

    public function test_signed_in_user_locale_is_used_and_persisted(): void
    {
        $office = Office::factory()->create();
        $user = User::factory()->ownerOf($office)->create(['locale' => 'ar']);

        $this->actingAs($user)->get('/app')
            ->assertOk()
            ->assertSee('<html lang="ar" dir="rtl">', false);

        $this->actingAs($user)->get('/locale/en?redirect=/app')->assertRedirect('/app');

        $this->assertSame('en', $user->fresh()->locale);
        $this->assertSame('en', session('locale'));

        $response = $this->actingAs($user)->get('/app');

        $response->assertOk();
        $response->assertSee('<html lang="en" dir="ltr">', false);
        $response->assertSee(__('app.dashboard.title', locale: 'en'));
        $response->assertDontSee(__('app.dashboard.title', locale: 'ar'));
    }

    public function test_authenticated_user_switching_locale_without_redirect_goes_to_dashboard(): void
    {
        $office = Office::factory()->create();
        $user = User::factory()->ownerOf($office)->create(['locale' => 'ar']);

        $this->actingAs($user)->get('/locale/en')->assertRedirect(route('app.dashboard'));

        $this->assertSame('en', $user->fresh()->locale);
    }
}
