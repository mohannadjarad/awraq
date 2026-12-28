<?php

namespace Tests\Feature;

use App\Models\Office;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('app.settings.profile'))->assertRedirect(route('login'));
        $this->put(route('app.settings.preferences.update'), ['locale' => 'en'])->assertRedirect(route('login'));
    }

    public function test_profile_page_can_be_rendered(): void
    {
        $office = Office::factory()->create();
        $user = User::factory()->ownerOf($office)->create(['locale' => 'en', 'name' => 'Sara Ali']);

        $response = $this->actingAs($user)->get(route('app.settings.profile'));

        $response->assertOk();
        $response->assertSee(__('app.settings.profile_title', locale: 'en'));
        $response->assertSee('Sara Ali');
        $response->assertSee($user->email);
    }

    public function test_profile_information_can_be_updated_and_email_change_requires_verification(): void
    {
        Notification::fake();

        $office = Office::factory()->create();
        $user = User::factory()->ownerOf($office)->create([
            'locale' => 'en',
            'name' => 'Old Name',
            'email' => 'old@example.com',
        ]);

        $response = $this->actingAs($user)
            ->from(route('app.settings.profile'))
            ->put(route('user-profile-information.update'), [
                'name' => 'New Name',
                'email' => 'new@example.com',
            ]);

        $response->assertRedirect(route('app.settings.profile'));
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('status', 'profile-information-updated');

        $user->refresh();

        $this->assertSame('New Name', $user->name);
        $this->assertSame('new@example.com', $user->email);
        $this->assertNull($user->email_verified_at);

        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_updating_only_the_name_keeps_the_email_verified(): void
    {
        Notification::fake();

        $office = Office::factory()->create();
        $user = User::factory()->ownerOf($office)->create([
            'locale' => 'en',
            'email' => 'same@example.com',
        ]);

        $this->actingAs($user)
            ->from(route('app.settings.profile'))
            ->put(route('user-profile-information.update'), [
                'name' => 'Updated Name',
                'email' => 'same@example.com',
            ])->assertSessionHasNoErrors();

        $user->refresh();

        $this->assertSame('Updated Name', $user->name);
        $this->assertNotNull($user->email_verified_at);
        Notification::assertNothingSent();
    }

    public function test_profile_information_validation_uses_its_own_error_bag(): void
    {
        $office = Office::factory()->create();
        $user = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        User::factory()->ownerOf(Office::factory()->create())->create(['email' => 'taken@example.com']);

        $response = $this->actingAs($user)
            ->from(route('app.settings.profile'))
            ->put(route('user-profile-information.update'), [
                'name' => '',
                'email' => 'taken@example.com',
            ]);

        $response->assertRedirect(route('app.settings.profile'));
        $response->assertSessionHasErrorsIn('updateProfileInformation', ['name', 'email']);
        $this->assertNotSame('taken@example.com', $user->fresh()->email);
    }

    public function test_password_can_be_updated(): void
    {
        $office = Office::factory()->create();
        $user = User::factory()->ownerOf($office)->create([
            'locale' => 'en',
            'password' => 'Password!123',
        ]);

        $response = $this->actingAs($user)
            ->from(route('app.settings.profile'))
            ->put(route('user-password.update'), [
                'current_password' => 'Password!123',
                'password' => 'NewPassword!456',
                'password_confirmation' => 'NewPassword!456',
            ]);

        $response->assertRedirect(route('app.settings.profile'));
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('status', 'password-updated');

        $this->assertTrue(Hash::check('NewPassword!456', $user->fresh()->password));
    }

    public function test_wrong_current_password_is_rejected_with_a_localized_message(): void
    {
        $office = Office::factory()->create();
        $user = User::factory()->ownerOf($office)->create([
            'locale' => 'en',
            'password' => 'Password!123',
        ]);

        $response = $this->actingAs($user)
            ->from(route('app.settings.profile'))
            ->put(route('user-password.update'), [
                'current_password' => 'WrongPassword!123',
                'password' => 'NewPassword!456',
                'password_confirmation' => 'NewPassword!456',
            ]);

        $response->assertRedirect(route('app.settings.profile'));
        $response->assertSessionHasErrorsIn('updatePassword', ['current_password']);

        $message = session('errors')->getBag('updatePassword')->first('current_password');

        $this->assertSame(__('app.settings.password_error', locale: 'en'), $message);
        $this->assertTrue(Hash::check('Password!123', $user->fresh()->password));
    }

    public function test_new_password_must_be_confirmed(): void
    {
        $office = Office::factory()->create();
        $user = User::factory()->ownerOf($office)->create([
            'locale' => 'en',
            'password' => 'Password!123',
        ]);

        $response = $this->actingAs($user)
            ->from(route('app.settings.profile'))
            ->put(route('user-password.update'), [
                'current_password' => 'Password!123',
                'password' => 'NewPassword!456',
                'password_confirmation' => 'Different!456',
            ]);

        $response->assertRedirect(route('app.settings.profile'));
        $response->assertSessionHasErrorsIn('updatePassword', ['password']);
        $this->assertTrue(Hash::check('Password!123', $user->fresh()->password));
    }

    public function test_preferences_can_switch_the_account_language(): void
    {
        $office = Office::factory()->create();
        $user = User::factory()->ownerOf($office)->create(['locale' => 'ar']);

        $response = $this->actingAs($user)
            ->from(route('app.settings.profile'))
            ->put(route('app.settings.preferences.update'), ['locale' => 'en']);

        $response->assertRedirect(route('app.settings.profile'));
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success', __('app.settings.preferences_saved', locale: 'en'));

        $this->assertSame('en', $user->fresh()->locale);
        $this->assertSame('en', session('locale'));

        $this->actingAs($user)->get(route('app.settings.profile'))
            ->assertOk()
            ->assertSee('<html lang="en" dir="ltr">', false);
    }

    public function test_preferences_reject_unsupported_locales(): void
    {
        $office = Office::factory()->create();
        $user = User::factory()->ownerOf($office)->create(['locale' => 'ar']);

        $response = $this->actingAs($user)
            ->from(route('app.settings.profile'))
            ->put(route('app.settings.preferences.update'), ['locale' => 'fr']);

        $response->assertRedirect(route('app.settings.profile'));
        $response->assertSessionHasErrors('locale');
        $this->assertSame('ar', $user->fresh()->locale);
    }
}
