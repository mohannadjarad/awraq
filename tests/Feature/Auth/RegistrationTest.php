<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\Office;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertOk();
        $response->assertSee('<html lang="ar" dir="rtl">', false);
        $response->assertSee(__('app.auth.register_title'));
        $response->assertSee(__('app.fields.office_name'));
    }

    public function test_registration_creates_an_office_an_owner_and_a_trial(): void
    {
        Notification::fake();

        $response = $this->post('/register', [
            'office_name' => 'مكتب النور للمحاسبة',
            'name' => 'أحمد العلي',
            'email' => 'ahmed@example.com',
            'country' => 'sa',
            'locale' => 'ar',
            'password' => 'Password!123',
            'password_confirmation' => 'Password!123',
        ]);

        $response->assertRedirect('/app');
        $this->assertAuthenticated();

        $office = Office::query()->sole();

        $this->assertSame('مكتب النور للمحاسبة', $office->name);
        $this->assertSame('sa', $office->country);
        $this->assertSame('ar', $office->default_locale);
        $this->assertSame('Asia/Riyadh', $office->timezone);
        $this->assertSame('#0f766e', $office->brand_color);
        $this->assertNotNull($office->slug);
        $this->assertNotNull($office->trial_ends_at);
        $this->assertTrue($office->isOnTrial());
        $this->assertSame(14, $office->trialDaysLeft());

        $user = User::query()->sole();

        $this->assertSame($office->id, $user->office_id);
        $this->assertSame(UserRole::Owner, $user->role);
        $this->assertSame('ar', $user->locale);
        $this->assertNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);

        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_registration_for_egypt_uses_cairo_timezone_and_english_when_chosen(): void
    {
        Notification::fake();

        $this->post('/register', [
            'office_name' => 'Cairo Accounts',
            'name' => 'Mona Hassan',
            'email' => 'mona@example.com',
            'country' => 'eg',
            'locale' => 'en',
            'password' => 'Password!123',
            'password_confirmation' => 'Password!123',
        ])->assertRedirect('/app');

        $office = Office::query()->sole();
        $user = User::query()->sole();

        $this->assertSame('eg', $office->country);
        $this->assertSame('Africa/Cairo', $office->timezone);
        $this->assertSame('en', $office->default_locale);
        $this->assertSame('en', $user->locale);
        $this->assertSame(UserRole::Owner, $user->role);
    }

    public function test_registration_requires_valid_data(): void
    {
        Notification::fake();

        $response = $this->from('/register')->post('/register', []);

        $response->assertRedirect('/register');
        $response->assertSessionHasErrors(['office_name', 'name', 'email', 'country', 'password']);

        $this->assertGuest();
        $this->assertDatabaseCount('offices', 0);
        $this->assertDatabaseCount('users', 0);
        Notification::assertNothingSent();
    }

    public function test_registration_rejects_duplicate_email_and_mismatched_password(): void
    {
        Notification::fake();

        $existingOffice = Office::factory()->create();
        User::factory()->ownerOf($existingOffice)->create(['email' => 'taken@example.com']);

        $response = $this->from('/register')->post('/register', [
            'office_name' => 'Another Office',
            'name' => 'Another User',
            'email' => 'taken@example.com',
            'country' => 'sa',
            'locale' => 'ar',
            'password' => 'Password!123',
            'password_confirmation' => 'Different!123',
        ]);

        $response->assertRedirect('/register');
        $response->assertSessionHasErrors(['email', 'password']);

        $this->assertGuest();
        $this->assertDatabaseCount('offices', 1);
        $this->assertDatabaseCount('users', 1);
    }
}
