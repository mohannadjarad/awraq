<?php

namespace Tests\Feature;

use App\Actions\Reminders\ScheduleReminders;
use App\Actions\Reminders\SendDueReminders;
use App\Actions\Reminders\SendManualReminder;
use App\Actions\Requests\CompleteRequest;
use App\Enums\ActivityEvent;
use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Enums\RequestStatus;
use App\Mail\ReminderMail;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\DocumentRequest;
use App\Models\Office;
use App\Models\PortalLink;
use App\Models\Reminder;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ReminderSchedulingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function activeRequest(Office $office, ?Client $client = null, array $attributes = [], bool $withLink = true): DocumentRequest
    {
        $client ??= Client::factory()->create([
            'office_id' => $office->id,
            'email' => 'client@nakhla.test',
            'name' => 'Nakhla Trading',
        ]);

        $request = DocumentRequest::factory()->active()->create(array_merge([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'VAT documents',
            'locale' => 'en',
        ], $attributes));

        if ($withLink) {
            PortalLink::factory()->create([
                'request_id' => $request->id,
                'expires_at' => now()->addDays(30),
            ]);
        }

        return $request;
    }

    public function test_scheduling_creates_pending_reminders_on_days_3_7_and_14_at_9am_office_time(): void
    {
        // 23:30 in Riyadh on 1 March 2026 (20:30 UTC).
        $this->travelTo(Carbon::parse('2026-03-01 20:30:00', 'UTC'));

        $office = Office::factory()->create(['timezone' => 'Asia/Riyadh']);
        $request = $this->activeRequest($office, attributes: ['locale' => 'ar']);

        app(ScheduleReminders::class)->handle($request);

        $reminders = $request->reminders()->orderBy('scheduled_at')->get();

        $this->assertCount(3, $reminders);

        $sentAt = Carbon::parse('2026-03-01 23:30:00', 'Asia/Riyadh');
        $expected = [
            $sentAt->copy()->addDays(3)->setTime(9, 0)->utc(),
            $sentAt->copy()->addDays(7)->setTime(9, 0)->utc(),
            $sentAt->copy()->addDays(14)->setTime(9, 0)->utc(),
        ];

        foreach ($reminders as $index => $reminder) {
            $this->assertSame(ReminderType::Automatic, $reminder->type);
            $this->assertSame(ReminderStatus::Pending, $reminder->status);
            $this->assertSame('email', $reminder->channel);
            $this->assertNull($reminder->sent_at);
            $this->assertTrue(
                $reminder->scheduled_at->equalTo($expected[$index]),
                "Reminder {$index} was scheduled at {$reminder->scheduled_at} instead of {$expected[$index]}",
            );
        }

        // 09:00 Asia/Riyadh is 06:00 UTC.
        $this->assertSame('2026-03-04 06:00:00', $reminders[0]->scheduled_at->toDateTimeString());
        $this->assertSame('2026-03-08 06:00:00', $reminders[1]->scheduled_at->toDateTimeString());
        $this->assertSame('2026-03-15 06:00:00', $reminders[2]->scheduled_at->toDateTimeString());

        // Calling the scheduler again is idempotent: no duplicate reminders.
        app(ScheduleReminders::class)->handle($request->refresh());
        $this->assertSame(3, $request->reminders()->count());
    }

    public function test_scheduling_respects_configured_days_and_ignores_non_active_requests(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));
        config(['portal.reminder_days' => [2, 5]]);

        $office = Office::factory()->create(['timezone' => 'Africa/Cairo']);

        $draft = DocumentRequest::factory()->create([
            'office_id' => $office->id,
            'client_id' => Client::factory()->create(['office_id' => $office->id])->id,
        ]);
        $completed = DocumentRequest::factory()->completed()->create([
            'office_id' => $office->id,
            'client_id' => Client::factory()->create(['office_id' => $office->id])->id,
        ]);
        $active = $this->activeRequest($office, withLink: false);

        app(ScheduleReminders::class)->handle($draft);
        app(ScheduleReminders::class)->handle($completed);
        app(ScheduleReminders::class)->handle($active);

        $this->assertSame(0, $draft->reminders()->count());
        $this->assertSame(0, $completed->reminders()->count());

        $scheduled = $active->reminders()->orderBy('scheduled_at')->get();
        $this->assertCount(2, $scheduled);
        // 09:00 Africa/Cairo is 07:00 UTC.
        $this->assertSame('2026-03-03 07:00:00', $scheduled[0]->scheduled_at->toDateTimeString());
        $this->assertSame('2026-03-06 07:00:00', $scheduled[1]->scheduled_at->toDateTimeString());
    }

    public function test_due_reminders_are_emailed_once_and_future_reminders_wait(): void
    {
        $this->travelTo(Carbon::parse('2026-03-10 09:00:00', 'UTC'));

        $office = Office::factory()->create();
        $client = Client::factory()->create([
            'office_id' => $office->id,
            'email' => 'client@nakhla.test',
            'name' => 'Nakhla Trading',
        ]);
        $request = $this->activeRequest($office, $client, ['locale' => 'ar']);
        $link = $request->activePortalLink();

        $due = Reminder::factory()->create([
            'request_id' => $request->id,
            'scheduled_at' => now()->subMinute(),
        ]);
        $future = Reminder::factory()->create([
            'request_id' => $request->id,
            'scheduled_at' => now()->addHour(),
        ]);

        $this->artisan('reminders:send')
            ->expectsOutput(__('app.commands.reminders_sent', ['count' => 1]))
            ->assertSuccessful();

        $due->refresh();
        $this->assertSame(ReminderStatus::Sent, $due->status);
        $this->assertNotNull($due->sent_at);
        $this->assertSame(ReminderStatus::Pending, $future->fresh()->status);

        Mail::assertQueued(ReminderMail::class, 1);
        Mail::assertQueued(ReminderMail::class, function (ReminderMail $mail) use ($client, $request, $link) {
            return $mail->hasTo($client->email)
                && $mail->request->is($request)
                && $mail->link->is($link)
                && $mail->locale === 'ar';
        });

        $log = ActivityLog::withoutGlobalScope('office')
            ->where('request_id', $request->id)
            ->where('event', ActivityEvent::ReminderSent->value)
            ->firstOrFail();

        $this->assertSame('system', $log->actor_type);
        $this->assertNull($log->actor_id);
        $this->assertSame('automatic', $log->properties['type']);
        $this->assertSame($due->id, $log->properties['reminder_id']);

        // Running the command again (or the action directly) never re-sends.
        $this->artisan('reminders:send')
            ->expectsOutput(__('app.commands.reminders_sent', ['count' => 0]))
            ->assertSuccessful();

        $this->assertSame(0, app(SendDueReminders::class)->handle());
        Mail::assertQueued(ReminderMail::class, 1);
        $this->assertSame(
            1,
            ActivityLog::withoutGlobalScope('office')->where('event', ActivityEvent::ReminderSent->value)->count(),
        );
    }

    public function test_reminders_for_inactive_requests_or_clients_without_email_are_skipped(): void
    {
        $office = Office::factory()->create();
        $client = Client::factory()->create(['office_id' => $office->id, 'email' => 'client@nakhla.test']);

        $completed = $this->activeRequest($office, $client, ['status' => RequestStatus::Completed]);
        $cancelled = $this->activeRequest($office, $client, ['status' => RequestStatus::Cancelled]);
        $draft = $this->activeRequest($office, $client, ['status' => RequestStatus::Draft]);

        $phoneOnly = Client::factory()->create(['office_id' => $office->id, 'email' => null, 'phone' => '0551234567']);
        $noEmail = $this->activeRequest($office, $phoneOnly);

        $reminders = collect([$completed, $cancelled, $draft, $noEmail])->map(
            fn (DocumentRequest $request) => Reminder::factory()->create([
                'request_id' => $request->id,
                'scheduled_at' => now()->subHour(),
            ]),
        );

        $this->artisan('reminders:send')
            ->expectsOutput(__('app.commands.reminders_sent', ['count' => 0]))
            ->assertSuccessful();

        foreach ($reminders as $reminder) {
            $reminder->refresh();
            $this->assertSame(ReminderStatus::Skipped, $reminder->status);
            $this->assertNull($reminder->sent_at);
        }

        Mail::assertNothingQueued();
        $this->assertSame(
            0,
            ActivityLog::withoutGlobalScope('office')->where('event', ActivityEvent::ReminderSent->value)->count(),
        );
    }

    public function test_a_due_reminder_reuses_the_active_link_and_creates_one_when_missing_or_expired(): void
    {
        $office = Office::factory()->create();

        // No portal link yet: a fresh one is created for the reminder.
        $noLinkRequest = $this->activeRequest($office, attributes: ['locale' => 'en'], withLink: false);
        $noLinkReminder = Reminder::factory()->create([
            'request_id' => $noLinkRequest->id,
            'scheduled_at' => now()->subMinute(),
        ]);

        $this->artisan('reminders:send')->assertSuccessful();

        $firstLink = $noLinkRequest->portalLinks()->firstOrFail();
        $this->assertNull($firstLink->revoked_at);
        $this->assertTrue($firstLink->expires_at->isFuture());
        $this->assertSame(ReminderStatus::Sent, $noLinkReminder->fresh()->status);
        Mail::assertQueued(ReminderMail::class, function (ReminderMail $mail) use ($firstLink, $noLinkRequest) {
            return $mail->link->is($firstLink)
                && $mail->request->is($noLinkRequest)
                && $mail->locale === 'en';
        });

        // An existing active link is reused as-is.
        $withLinkRequest = $this->activeRequest($office);
        $existingLink = $withLinkRequest->activePortalLink();
        Reminder::factory()->create([
            'request_id' => $withLinkRequest->id,
            'scheduled_at' => now()->subMinute(),
        ]);

        $this->artisan('reminders:send')->assertSuccessful();

        $this->assertSame(1, $withLinkRequest->portalLinks()->count());
        Mail::assertQueued(ReminderMail::class, fn (ReminderMail $mail) => $mail->link->is($existingLink)
            && $mail->request->is($withLinkRequest));

        // An expired link is replaced and the old one revoked.
        $expiredRequest = $this->activeRequest($office);
        $expiredLink = $expiredRequest->activePortalLink();
        $expiredLink->update(['expires_at' => now()->subDay()]);
        Reminder::factory()->create([
            'request_id' => $expiredRequest->id,
            'scheduled_at' => now()->subMinute(),
        ]);

        $this->artisan('reminders:send')->assertSuccessful();

        $this->assertNotNull($expiredLink->fresh()->revoked_at);
        $activeLink = $expiredRequest->activePortalLink();
        $this->assertNotNull($activeLink);
        $this->assertNotSame($expiredLink->id, $activeLink->id);
        $this->assertSame(2, $expiredRequest->portalLinks()->count());
        Mail::assertQueued(ReminderMail::class, fn (ReminderMail $mail) => $mail->link->is($activeLink)
            && $mail->request->is($expiredRequest));

        Mail::assertQueued(ReminderMail::class, 3);
    }

    public function test_completing_a_request_stops_its_pending_automatic_reminders(): void
    {
        $office = Office::factory()->create();
        $client = Client::factory()->create(['office_id' => $office->id, 'email' => 'client@nakhla.test']);
        $request = $this->activeRequest($office, $client);

        app(ScheduleReminders::class)->handle($request);
        $this->assertSame(3, $request->reminders()->where('status', ReminderStatus::Pending->value)->count());

        // Make one of the scheduled reminders already due.
        $request->reminders()->orderBy('scheduled_at')->first()->update(['scheduled_at' => now()->subMinute()]);

        app(CompleteRequest::class)->handle($request, 'client', null);

        $this->assertSame(0, $request->reminders()->where('status', ReminderStatus::Pending->value)->count());
        $this->assertSame(3, $request->reminders()->where('status', ReminderStatus::Skipped->value)->count());

        $this->artisan('reminders:send')
            ->expectsOutput(__('app.commands.reminders_sent', ['count' => 0]))
            ->assertSuccessful();

        Mail::assertNothingQueued();
    }

    public function test_manual_reminders_are_independent_from_automatic_ones_and_enforce_a_12_hour_cooldown(): void
    {
        $this->travelTo(Carbon::parse('2026-03-10 08:00:00', 'UTC'));

        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id, 'email' => 'client@nakhla.test']);
        $request = $this->activeRequest($office, $client);

        // An automatic reminder sent an hour ago does not count toward the manual cooldown.
        Reminder::factory()->create([
            'request_id' => $request->id,
            'type' => ReminderType::Automatic,
            'status' => ReminderStatus::Sent,
            'scheduled_at' => now()->subHour(),
            'sent_at' => now()->subHour(),
        ]);

        $action = app(SendManualReminder::class);

        $first = $action->handle($request, $owner);
        $this->assertTrue($first['ok']);
        $this->assertSame(__('app.requests.remind_sent'), $first['message']);
        $this->assertSame(1, $request->reminders()->where('type', ReminderType::Manual->value)->count());
        Mail::assertQueued(ReminderMail::class, 1);

        // Inside the cooldown window the next manual reminder is rejected.
        $this->travel(11)->hours();
        $this->travel(59)->minutes();

        $blocked = $action->handle($request, $owner);
        $this->assertFalse($blocked['ok']);
        $this->assertSame(
            __('app.requests.remind_cooldown', ['hours' => (int) config('portal.manual_reminder_cooldown_hours', 12)]),
            $blocked['message'],
        );
        $this->assertSame(1, $request->reminders()->where('type', ReminderType::Manual->value)->count());
        Mail::assertQueued(ReminderMail::class, 1);

        // Exactly 12 hours after the last manual reminder another one is allowed.
        $this->travel(1)->minutes();

        $second = $action->handle($request, $owner);
        $this->assertTrue($second['ok']);
        $this->assertSame(2, $request->reminders()->where('type', ReminderType::Manual->value)->count());
        Mail::assertQueued(ReminderMail::class, 2);

        $manual = $request->reminders()->where('type', ReminderType::Manual->value)->orderBy('id')->get();
        $this->assertSame('email', $manual[0]->channel);
        $this->assertSame(ReminderStatus::Sent, $manual[0]->status);
        $this->assertNotNull($manual[0]->sent_at);

        $logs = ActivityLog::withoutGlobalScope('office')
            ->where('request_id', $request->id)
            ->where('event', ActivityEvent::ReminderSent->value)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $logs);
        $this->assertSame('manual', $logs[0]->properties['type']);
        $this->assertSame($owner->id, $logs[0]->actor_id);
        $this->assertSame('manual', $logs[1]->properties['type']);
    }

    public function test_the_scheduler_runs_the_reminder_and_trial_commands(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('reminders:send')
            ->expectsOutputToContain('billing:notify-trial-ending')
            ->assertSuccessful();

        $events = collect(app(Schedule::class)->events());

        $reminders = $events->first(fn ($event) => str_contains((string) $event->command, 'reminders:send'));
        $this->assertNotNull($reminders);
        $this->assertSame('*/15 * * * *', $reminders->expression);
        $this->assertTrue($reminders->withoutOverlapping);

        $trial = $events->first(fn ($event) => str_contains((string) $event->command, 'billing:notify-trial-ending'));
        $this->assertNotNull($trial);
        $this->assertSame('0 * * * *', $trial->expression);
        $this->assertTrue($trial->withoutOverlapping);
    }
}
