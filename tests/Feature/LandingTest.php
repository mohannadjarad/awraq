<?php

namespace Tests\Feature;

use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_is_rendered_for_guests_in_arabic(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('<html lang="ar" dir="rtl">', false);
        $response->assertSee(__('app.landing.hero_title', locale: 'ar'));
        $response->assertSee(__('app.landing.cta_primary', locale: 'ar'));
        $response->assertSee(route('login'), false);
        $response->assertSee(route('register'), false);
    }

    public function test_landing_page_is_rendered_in_english_when_locale_is_english(): void
    {
        $this->get('/locale/en?redirect=/')->assertRedirect('/');

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('<html lang="en" dir="ltr">', false);
        $response->assertSee(__('app.landing.hero_title', locale: 'en'));
        $response->assertSee(__('app.landing.cta_primary', locale: 'en'));
        $response->assertDontSee(__('app.landing.hero_title', locale: 'ar'));
    }

    public function test_authenticated_users_see_a_dashboard_link_instead_of_registration(): void
    {
        $office = Office::factory()->create();
        $user = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $response = $this->actingAs($user)->get('/');

        $response->assertOk();
        $response->assertSee(__('app.nav.dashboard', locale: 'en'));
        $response->assertDontSee(route('register'), false);
    }
}
