<?php

namespace Tests\Feature\Auth;

use App\Models\Office;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee('<html lang="ar" dir="rtl">', false);
        $response->assertSee(__('app.auth.login_title'));
    }

    public function test_users_can_log_in_with_valid_credentials(): void
    {
        $office = Office::factory()->create();
        $user = User::factory()->ownerOf($office)->create([
            'email' => 'owner@example.com',
            'password' => 'Password!123',
        ]);

        $response = $this->post('/login', [
            'email' => 'owner@example.com',
            'password' => 'Password!123',
        ]);

        $response->assertRedirect('/app');
        $response->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_users_cannot_log_in_with_an_invalid_password(): void
    {
        $office = Office::factory()->create();
        $user = User::factory()->ownerOf($office)->create([
            'email' => 'owner@example.com',
            'password' => 'Password!123',
        ]);

        $response = $this->from('/login')->post('/login', [
            'email' => 'owner@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertNotSame($user->password, null);
    }

    public function test_users_can_log_out(): void
    {
        $office = Office::factory()->create();
        $user = User::factory()->ownerOf($office)->create();

        $response = $this->actingAs($user)->post('/logout');

        $response->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_password_reset_link_can_be_requested(): void
    {
        Notification::fake();

        $office = Office::factory()->create();
        $user = User::factory()->ownerOf($office)->create(['email' => 'owner@example.com']);

        $response = $this->post('/forgot-password', ['email' => 'owner@example.com']);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('status', __('passwords.sent'));
        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_password_can_be_reset_with_a_valid_token(): void
    {
        $office = Office::factory()->create();
        $user = User::factory()->ownerOf($office)->create([
            'email' => 'owner@example.com',
            'password' => 'Password!123',
        ]);

        $token = Password::broker()->createToken($user);

        $response = $this->post('/reset-password', [
            'token' => $token,
            'email' => 'owner@example.com',
            'password' => 'NewPassword!456',
            'password_confirmation' => 'NewPassword!456',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHas('status', __('passwords.reset'));
        $this->assertTrue(Hash::check('NewPassword!456', $user->fresh()->password));
        $this->assertGuest();
    }

    public function test_password_cannot_be_reset_with_an_invalid_token(): void
    {
        $office = Office::factory()->create();
        $user = User::factory()->ownerOf($office)->create([
            'email' => 'owner@example.com',
            'password' => 'Password!123',
        ]);

        $response = $this->from('/reset-password/invalid-token')->post('/reset-password', [
            'token' => 'invalid-token',
            'email' => 'owner@example.com',
            'password' => 'NewPassword!456',
            'password_confirmation' => 'NewPassword!456',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('Password!123', $user->fresh()->password));
        $this->assertGuest();
    }

    public function test_reset_password_screen_can_be_rendered_with_email_and_token(): void
    {
        $response = $this->get('/reset-password/sample-token?email=owner%40example.com');

        $response->assertOk();
        $response->assertSee(__('app.auth.reset_title'));
        $response->assertSee('owner@example.com');
    }

    public function test_email_verification_notice_can_be_rendered(): void
    {
        $office = Office::factory()->create();
        $user = User::factory()->unverified()->ownerOf($office)->create(['email' => 'unverified@example.com']);

        $response = $this->actingAs($user)->get('/email/verify');

        $response->assertOk();
        $response->assertSee(__('app.auth.verify_title'));
        $response->assertSee('unverified@example.com');
    }

    public function test_verification_link_can_be_resent(): void
    {
        Notification::fake();

        $office = Office::factory()->create();
        $user = User::factory()->unverified()->ownerOf($office)->create();

        $response = $this->actingAs($user)
            ->from('/email/verify')
            ->post('/email/verification-notification');

        $response->assertRedirect('/email/verify');
        $response->assertSessionHas('status', 'verification-link-sent');
        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_email_can_be_verified_with_a_signed_link(): void
    {
        $office = Office::factory()->create();
        $user = User::factory()->unverified()->ownerOf($office)->create(['email' => 'verify@example.com']);

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $response = $this->actingAs($user)->get($url);

        $response->assertRedirect('/app?verified=1');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        $this->actingAs($user->fresh())->get('/app?verified=1')
            ->assertOk()
            ->assertSee(__('app.auth.verified', locale: 'ar'));
    }

    public function test_unverified_users_can_open_the_dashboard_and_see_the_verification_banner(): void
    {
        $office = Office::factory()->create();
        $user = User::factory()->unverified()->ownerOf($office)->create(['locale' => 'en']);

        $response = $this->actingAs($user)->get('/app');

        $response->assertOk();
        $response->assertSee(__('app.auth.verify_notice', locale: 'en'));
        $response->assertSee(__('app.settings.resend_verification', locale: 'en'));
    }
}
