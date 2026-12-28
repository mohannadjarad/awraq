<?php

namespace Tests\Feature;

use App\Mail\TrialEndingMail;
use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrialReminderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: Office, 1: User}
     */
    private function trialingOffice(array $attributes = [], string $ownerLocale = 'en'): array
    {
        $office = Office::factory()->create(array_merge([
            'name' => 'Awraq Accounting',
            'country' => 'sa',
            'timezone' => 'Asia/Riyadh',
            'trial_ends_at' => now()->addDays(2),
            'plan' => null,
            'settings' => [],
        ], $attributes));

        $owner = User::factory()->ownerOf($office)->create([
            'name' => 'Salem Owner',
            'email' => 'owner'.$office->id.'@awraq.test',
            'locale' => $ownerLocale,
        ]);

        return [$office, $owner];
    }

    public function test_command_emails_owners_whose_trial_ends_within_three_days(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));

        // Ends in 2 days 5 hours -> reported as 3 days left.
        [$dueSoon, $dueOwner] = $this->trialingOffice(['trial_ends_at' => now()->addDays(2)->addHours(5)]);
        [$exact] = $this->trialingOffice(['trial_ends_at' => now()->addDays(3)]);
        [$later] = $this->trialingOffice(['trial_ends_at' => now()->addDays(4)]);
        [$expired] = $this->trialingOffice(['trial_ends_at' => now()->subDay()]);

        // Excluded: a paid plan, or a trial office without any user to notify.
        $this->trialingOffice(['trial_ends_at' => now()->addDay(), 'plan' => 'starter']);
        Office::factory()->create(['trial_ends_at' => now()->addDay(), 'plan' => null]);

        $this->artisan('billing:notify-trial-ending')
            ->expectsOutput(__('app.commands.trial_notified', ['count' => 2]))
            ->assertSuccessful();

        Mail::assertQueued(TrialEndingMail::class, 2);

        Mail::assertQueued(TrialEndingMail::class, function (TrialEndingMail $mail) use ($dueSoon, $dueOwner) {
            return $mail->hasTo($dueOwner->email)
                && $mail->office->is($dueSoon)
                && $mail->daysLeft === 3
                && $mail->locale === 'en';
        });

        Mail::assertQueued(TrialEndingMail::class, function (TrialEndingMail $mail) use ($exact) {
            return $mail->office->is($exact) && $mail->daysLeft === 3;
        });

        foreach ([$dueSoon, $exact] as $office) {
            $fresh = $office->fresh();
            $settings = $fresh->settings;

            $this->assertSame($fresh->trial_ends_at->toIso8601String(), $settings['trial_reminder_for'] ?? null);
            $this->assertNotEmpty($settings['trial_reminder_sent_at'] ?? null);
        }

        foreach ([$later, $expired] as $office) {
            $this->assertArrayNotHasKey('trial_reminder_for', $office->fresh()->settings ?? []);
        }

        // Running the command again is idempotent.
        $this->artisan('billing:notify-trial-ending')
            ->expectsOutput(__('app.commands.trial_notified', ['count' => 0]))
            ->assertSuccessful();

        Mail::assertQueued(TrialEndingMail::class, 2);
    }

    public function test_the_reminder_window_is_configurable(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));

        [$office] = $this->trialingOffice(['trial_ends_at' => now()->addDays(4)]);

        $this->artisan('billing:notify-trial-ending')
            ->expectsOutput(__('app.commands.trial_notified', ['count' => 0]))
            ->assertSuccessful();
        Mail::assertNothingQueued();

        config(['plans.trial_reminder_days' => 5]);

        $this->artisan('billing:notify-trial-ending')
            ->expectsOutput(__('app.commands.trial_notified', ['count' => 1]))
            ->assertSuccessful();

        Mail::assertQueued(TrialEndingMail::class, function (TrialEndingMail $mail) use ($office) {
            return $mail->office->is($office) && $mail->daysLeft === 4;
        });
    }

    public function test_an_extended_trial_is_notified_again_once_it_re_enters_the_window(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));

        [$office] = $this->trialingOffice(['trial_ends_at' => now()->addDays(2)]);

        $this->artisan('billing:notify-trial-ending')->assertSuccessful();
        Mail::assertQueued(TrialEndingMail::class, 1);

        // Extend the trial by 7 days: outside the 3-day window, so nothing is sent.
        $office->update(['trial_ends_at' => now()->addDays(7)]);

        $this->artisan('billing:notify-trial-ending')
            ->expectsOutput(__('app.commands.trial_notified', ['count' => 0]))
            ->assertSuccessful();
        Mail::assertQueued(TrialEndingMail::class, 1);

        // Four days later the extended trial is 3 days from ending: notify once more.
        $this->travel(4)->days();

        $this->artisan('billing:notify-trial-ending')
            ->expectsOutput(__('app.commands.trial_notified', ['count' => 1]))
            ->assertSuccessful();

        Mail::assertQueued(TrialEndingMail::class, 2);
        $this->assertSame(
            $office->fresh()->trial_ends_at->toIso8601String(),
            $office->fresh()->settings['trial_reminder_for'],
        );

        // And only once for the new trial end date.
        $this->artisan('billing:notify-trial-ending')
            ->expectsOutput(__('app.commands.trial_notified', ['count' => 0]))
            ->assertSuccessful();
        Mail::assertQueued(TrialEndingMail::class, 2);
    }

    public function test_trial_ending_mail_renders_localized_content_with_office_date_and_button(): void
    {
        $this->travelTo(Carbon::parse('2026-03-06 10:00:00', 'UTC'));

        [$office, $owner] = $this->trialingOffice([
            'trial_ends_at' => Carbon::parse('2026-03-09 15:00:00', 'UTC'),
        ], 'en');

        $expectedUrl = Route::has('app.billing.index') ? route('app.billing.index') : route('app.dashboard');
        // 15:00 UTC is 18:00 in Riyadh on the same day.
        $expectedDate = $office->trial_ends_at->copy()->timezone('Asia/Riyadh')->locale('en')->translatedFormat('j F Y');

        $mail = new TrialEndingMail($office, 3);
        $this->assertSame('en', $mail->locale);

        $html = $mail->render();
        $this->assertStringContainsString('dir="ltr"', $html);
        $this->assertStringContainsString(__('app.emails.trial.title', locale: 'en'), $html);
        $this->assertStringContainsString(__('app.emails.greeting', ['name' => $owner->name], 'en'), $html);
        $this->assertStringContainsString(
            __('app.emails.trial.intro', ['office' => 'Awraq Accounting', 'date' => $expectedDate, 'days' => 3], 'en'),
            $html,
        );
        $this->assertStringContainsString(__('app.emails.trial.body', locale: 'en'), $html);
        $this->assertStringContainsString(__('app.emails.trial.button', locale: 'en'), $html);
        $this->assertStringContainsString(__('app.emails.trial.no_action', locale: 'en'), $html);
        $this->assertStringContainsString($expectedUrl, $html);
        $this->assertStringContainsString('9 March 2026', $html);

        // An Arabic owner locale renders RTL Arabic copy.
        $owner->update(['locale' => 'ar']);

        $arabicMail = new TrialEndingMail($office->fresh(), 3);
        $this->assertSame('ar', $arabicMail->locale);

        $arabicHtml = $arabicMail->render();
        $this->assertStringContainsString('dir="rtl"', $arabicHtml);
        $this->assertStringContainsString(__('app.emails.trial.title', locale: 'ar'), $arabicHtml);
        $this->assertStringContainsString(__('app.emails.trial.button', locale: 'ar'), $arabicHtml);
        $this->assertStringContainsString($expectedUrl, $arabicHtml);

        // Without an owner locale the office default locale is used.
        $owner->update(['locale' => null]);
        $office->update(['default_locale' => 'en']);

        $fallbackMail = new TrialEndingMail($office->fresh(), 3);
        $this->assertSame('en', $fallbackMail->locale);
    }
}
