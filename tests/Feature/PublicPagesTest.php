<?php

namespace Tests\Feature;

use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    private function switchLocale(string $locale): void
    {
        $this->get("/locale/{$locale}?redirect=/")->assertRedirect('/');
    }

    public function test_pricing_page_renders_all_three_plans_in_both_locales(): void
    {
        $contactEmail = config('plans.contact_email');

        foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $dir) {
            $this->switchLocale($locale);

            $response = $this->get('/pricing');

            $response->assertOk();
            $response->assertSee('<html lang="'.$locale.'" dir="'.$dir.'">', false);
            $response->assertSee('name="description"', false);
            $response->assertSee(__('app.pricing.meta_description', locale: $locale));
            $response->assertSee(__('app.pricing.title', locale: $locale));
            $response->assertSee(__('app.pricing.subtitle', locale: $locale));
            $response->assertSee(__('app.common.skip_to_content', locale: $locale));
            $response->assertSee('id="main-content"', false);

            foreach (config('plans.plans') as $plan) {
                $response->assertSee($locale === 'ar' ? $plan['name_ar'] : $plan['name_en']);
                $response->assertSee($locale === 'ar' ? $plan['tagline_ar'] : $plan['tagline_en']);
            }

            $response->assertSee(__('app.pricing.popular', locale: $locale));
            $response->assertSee(__('app.pricing.features', locale: $locale));
            $response->assertSee(__('app.pricing.not_included', locale: $locale));
            $response->assertSee(__('app.pricing.compare_title', locale: $locale));
            $response->assertSee(__('app.pricing.payment_title', locale: $locale));
            $response->assertSee(__('app.pricing.refund_title', locale: $locale));
            $response->assertSee('mailto:'.$contactEmail, false);
            $response->assertSee(__('app.pricing.faq_title', locale: $locale));

            foreach (range(1, 5) as $number) {
                $response->assertSee(__("app.pricing.faq_{$number}_q", locale: $locale));
                $response->assertSee(__("app.pricing.faq_{$number}_a", locale: $locale));
            }

            $response->assertSee(route('register'), false);
            $response->assertSee(route('contact'), false);
            $response->assertSee(route('legal.privacy'), false);
            $response->assertSee(route('legal.terms'), false);
        }
    }

    public function test_privacy_and_terms_pages_render_with_legal_copy_and_refund_section(): void
    {
        $contactEmail = config('plans.contact_email');
        $privacyEmail = 'privacy@'.substr($contactEmail, strpos($contactEmail, '@') + 1);

        foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $dir) {
            $this->switchLocale($locale);

            $privacy = $this->get('/privacy');
            $privacy->assertOk();
            $privacy->assertSee('<html lang="'.$locale.'" dir="'.$dir.'">', false);
            $privacy->assertSee(__('app.legal.privacy_title', locale: $locale));
            $privacy->assertSee(__('app.legal.privacy_updated', locale: $locale));
            $privacy->assertSee(__('app.legal.privacy_intro', locale: $locale));
            $privacy->assertSee('mailto:'.$privacyEmail, false);
            $privacy->assertSee(__('app.legal.privacy_s6_body', ['email' => $privacyEmail], $locale));
            $privacy->assertSee(route('legal.terms'), false);
            $privacy->assertSee(route('contact'), false);

            foreach (range(1, 6) as $number) {
                $privacy->assertSee(__("app.legal.privacy_s{$number}_title", locale: $locale));
            }

            $terms = $this->get('/terms');
            $terms->assertOk();
            $terms->assertSee('<html lang="'.$locale.'" dir="'.$dir.'">', false);
            $terms->assertSee(__('app.legal.terms_title', locale: $locale));
            $terms->assertSee(__('app.legal.terms_updated', locale: $locale));
            $terms->assertSee(__('app.legal.terms_intro', locale: $locale));
            $terms->assertSee('id="refunds"', false);
            $terms->assertSee(__('app.legal.terms_refund_title', locale: $locale));
            $terms->assertSee(__('app.legal.terms_refund_body', ['email' => $contactEmail], $locale));
            $terms->assertSee(__('app.legal.terms_s3_body', locale: $locale));
            $terms->assertSee('mailto:'.$contactEmail, false);
            $terms->assertSee(route('legal.privacy'), false);
            $terms->assertSee(route('pricing'), false);

            foreach (range(1, 6) as $number) {
                $terms->assertSee(__("app.legal.terms_s{$number}_title", locale: $locale));
            }
        }
    }

    public function test_contact_page_shows_support_and_privacy_emails_in_both_locales(): void
    {
        $contactEmail = config('plans.contact_email');
        $privacyEmail = 'privacy@'.substr($contactEmail, strpos($contactEmail, '@') + 1);

        foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $dir) {
            $this->switchLocale($locale);

            $response = $this->get('/contact');

            $response->assertOk();
            $response->assertSee('<html lang="'.$locale.'" dir="'.$dir.'">', false);
            $response->assertSee(__('app.contact.title', locale: $locale));
            $response->assertSee(__('app.contact.subtitle', locale: $locale));
            $response->assertSee(__('app.contact.support_title', locale: $locale));
            $response->assertSee(__('app.contact.privacy_title', locale: $locale));
            $response->assertSee(__('app.contact.response_time_title', locale: $locale));
            $response->assertSee(__('app.contact.help_title', locale: $locale));
            $response->assertSee('mailto:'.$contactEmail, false);
            $response->assertSee('mailto:'.$privacyEmail, false);
            $response->assertSee(route('pricing'), false);
            $response->assertSee(route('legal.privacy'), false);
            $response->assertSee(route('legal.terms'), false);
        }
    }

    public function test_landing_page_previews_pricing_and_public_layout_links_every_public_page(): void
    {
        $this->switchLocale('en');

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('id="main-content"', false);
        $response->assertSee('href="#main-content"', false);
        $response->assertSee('<details', false);
        $response->assertSee('id="pricing"', false);
        $response->assertSee(__('app.landing.pricing_title', locale: 'en'));
        $response->assertSee(__('app.landing.pricing_cta', locale: 'en'));
        $response->assertSee(__('app.landing.contact_title', locale: 'en'));
        $response->assertSee(__('app.landing.contact_body', ['email' => config('plans.contact_email')], 'en'));

        foreach (config('plans.plans') as $plan) {
            $response->assertSee($plan['name_en']);
        }

        // Header/footer navigation and contact email.
        $response->assertSee(route('pricing'), false);
        $response->assertSee(route('legal.privacy'), false);
        $response->assertSee(route('legal.terms'), false);
        $response->assertSee(route('contact'), false);
        $response->assertSee('mailto:'.config('plans.contact_email'), false);
        $response->assertSee(route('legal.terms').'#refunds', false);
        $response->assertSee(route('home').'#features', false);

        // Pricing is marked as the current page in its header/mobile navigation.
        $pricing = $this->get('/pricing');
        $pricing->assertOk();
        $pricing->assertSee('aria-current="page"', false);

        $contact = $this->get('/contact');
        $contact->assertOk();
        $contact->assertSee('aria-current="page"', false);
    }

    public function test_public_pages_use_the_configured_contact_email(): void
    {
        config(['plans.contact_email' => 'support@example.com']);
        $this->switchLocale('en');

        foreach (['/', '/pricing', '/privacy', '/terms', '/contact'] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertSee('support@example.com')
                ->assertDontSee('hello@awraq.app');
        }

        foreach (['/privacy', '/contact'] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertSee('mailto:privacy@example.com', false)
                ->assertSee('privacy@example.com');
        }

        $this->get('/privacy')->assertOk()->assertSee(__('app.legal.privacy_s6_body', ['email' => 'privacy@example.com'], 'en'));
        $this->get('/terms')->assertOk()->assertSee(__('app.legal.terms_s6_body', ['email' => 'support@example.com'], 'en'));
    }

    public function test_authenticated_users_see_dashboard_links_instead_of_registration_on_public_pages(): void
    {
        $office = Office::factory()->create();
        $user = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        foreach (['/', '/pricing', '/privacy', '/terms', '/contact'] as $path) {
            $response = $this->actingAs($user)->get($path);

            $response->assertOk();
            $response->assertSee(url('/app'), false);
            $response->assertDontSee(route('register'), false);
        }
    }
}
