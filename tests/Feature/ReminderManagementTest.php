<?php

namespace Tests\Feature;

use App\Enums\ActivityEvent;
use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Mail\ReminderMail;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\DocumentRequest;
use App\Models\Office;
use App\Models\PortalLink;
use App\Models\Reminder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ReminderManagementTest extends TestCase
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
    private function activeRequest(Office $office, ?Client $client = null, array $attributes = []): DocumentRequest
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

        PortalLink::factory()->create([
            'request_id' => $request->id,
            'expires_at' => now()->addDays(30),
        ]);

        return $request;
    }

    public function test_office_can_add_a_custom_reminder_entered_in_office_time(): void
    {
        $this->travelTo(Carbon::parse('2026-03-10 10:00:00', 'UTC'));

        // 10:00 UTC is 13:00 in Riyadh.
        $office = Office::factory()->create(['timezone' => 'Asia/Riyadh']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $request = $this->activeRequest($office);

        $response = $this->actingAs($owner)->post(route('app.requests.reminders.store', $request), [
            'scheduled_at' => '2026-03-12T09:00',
        ]);

        $response->assertRedirect(route('app.requests.show', $request));
        $response->assertSessionHas('success', __('app.requests.reminder_added'));

        $reminder = $request->reminders()->sole();

        $this->assertSame(ReminderType::Automatic, $reminder->type);
        $this->assertSame('email', $reminder->channel);
        $this->assertSame(ReminderStatus::Pending, $reminder->status);
        $this->assertNull($reminder->sent_at);
        // 09:00 Asia/Riyadh is 06:00 UTC.
        $this->assertSame('2026-03-12 06:00:00', $reminder->scheduled_at->toDateTimeString());

        $log = ActivityLog::withoutGlobalScope('office')
            ->where('request_id', $request->id)
            ->where('event', ActivityEvent::ReminderScheduled->value)
            ->sole();

        $this->assertSame('user', $log->actor_type);
        $this->assertSame($owner->id, $log->actor_id);
        $this->assertSame($reminder->id, $log->properties['reminder_id']);
        $this->assertSame('2026-03-12T06:00:00+00:00', $log->properties['scheduled_at']);

        // The custom reminder is emailed by the regular sender once it is due.
        $this->travelTo(Carbon::parse('2026-03-12 05:59:00', 'UTC'));
        $this->artisan('reminders:send')->assertSuccessful();
        Mail::assertNothingQueued();
        $this->assertSame(ReminderStatus::Pending, $reminder->fresh()->status);

        $this->travelTo(Carbon::parse('2026-03-12 06:01:00', 'UTC'));
        $this->artisan('reminders:send')->assertSuccessful();
        Mail::assertQueued(ReminderMail::class, fn (ReminderMail $mail) => $mail->hasTo('client@nakhla.test')
            && $mail->request->is($request));
        $this->assertSame(ReminderStatus::Sent, $reminder->fresh()->status);
    }

    public function test_added_reminder_must_be_a_future_datetime(): void
    {
        $this->travelTo(Carbon::parse('2026-03-10 10:00:00', 'UTC'));

        $office = Office::factory()->create(['timezone' => 'Asia/Riyadh']);
        $owner = User::factory()->ownerOf($office)->create();
        $request = $this->activeRequest($office);

        $invalidValues = [
            '2026-03-09T09:00',   // in the past
            '2026-03-10T12:59',   // 12:59 Riyadh = 09:59 UTC, one minute ago
            'not-a-date',
            '',
        ];

        foreach ($invalidValues as $value) {
            $response = $this->actingAs($owner)->post(route('app.requests.reminders.store', $request), [
                'scheduled_at' => $value,
            ]);

            $response->assertSessionHasErrors('scheduled_at');
            $this->assertSame(0, $request->reminders()->count(), "Value [{$value}] should not create a reminder");
        }

        // 13:00 Riyadh (10:00 UTC) is the current minute, so it is not in the future either.
        $this->actingAs($owner)
            ->post(route('app.requests.reminders.store', $request), ['scheduled_at' => '2026-03-10T13:00'])
            ->assertSessionHasErrors('scheduled_at');

        // One minute later is accepted.
        $this->actingAs($owner)
            ->post(route('app.requests.reminders.store', $request), ['scheduled_at' => '2026-03-10T13:01'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame(1, $request->reminders()->count());
    }

    public function test_reminders_cannot_be_added_to_non_active_requests(): void
    {
        $this->travelTo(Carbon::parse('2026-03-10 10:00:00', 'UTC'));

        $office = Office::factory()->create(['timezone' => 'Asia/Riyadh']);
        $owner = User::factory()->ownerOf($office)->create();
        $client = Client::factory()->create(['office_id' => $office->id, 'email' => 'client@nakhla.test']);

        $completed = $this->activeRequest($office, $client, ['status' => 'completed']);
        $cancelled = $this->activeRequest($office, $client, ['status' => 'cancelled']);
        $draft = $this->activeRequest($office, $client, ['status' => 'draft']);

        foreach ([$completed, $cancelled, $draft] as $request) {
            $this->actingAs($owner)
                ->post(route('app.requests.reminders.store', $request), ['scheduled_at' => '2026-03-15T09:00'])
                ->assertRedirect(route('app.requests.show', $request))
                ->assertSessionHas('error', __('app.requests.reminders_only_active'));

            $this->assertSame(0, $request->reminders()->count());
        }
    }

    public function test_office_can_reschedule_a_pending_reminder_and_it_no_longer_sends_at_the_old_time(): void
    {
        $this->travelTo(Carbon::parse('2026-03-10 08:00:00', 'UTC'));

        $office = Office::factory()->create(['timezone' => 'Asia/Riyadh']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $request = $this->activeRequest($office);

        // Originally due now: it would be sent by the next run.
        $reminder = Reminder::factory()->create([
            'request_id' => $request->id,
            'scheduled_at' => now()->subMinutes(5),
        ]);

        // Move it to 12 March 09:00 Riyadh (06:00 UTC).
        $response = $this->actingAs($owner)->patch(route('app.requests.reminders.update', [$request, $reminder]), [
            'scheduled_at' => '2026-03-12T09:00',
        ]);

        $response->assertRedirect(route('app.requests.show', $request));
        $response->assertSessionHas('success', __('app.requests.reminder_rescheduled'));

        $reminder->refresh();
        $this->assertSame(ReminderStatus::Pending, $reminder->status);
        $this->assertSame('2026-03-12 06:00:00', $reminder->scheduled_at->toDateTimeString());

        $log = ActivityLog::withoutGlobalScope('office')
            ->where('request_id', $request->id)
            ->where('event', ActivityEvent::ReminderRescheduled->value)
            ->sole();

        $this->assertSame('user', $log->actor_type);
        $this->assertSame($owner->id, $log->actor_id);
        $this->assertSame($reminder->id, $log->properties['reminder_id']);
        $this->assertSame('2026-03-12T06:00:00+00:00', $log->properties['scheduled_at']);
        $this->assertSame('2026-03-10T07:55:00+00:00', $log->properties['previous_scheduled_at']);

        // Nothing is sent at the old time.
        $this->artisan('reminders:send')->assertSuccessful();
        Mail::assertNothingQueued();
        $this->assertSame(ReminderStatus::Pending, $reminder->fresh()->status);

        // It is sent at the new time.
        $this->travelTo(Carbon::parse('2026-03-12 06:01:00', 'UTC'));
        $this->artisan('reminders:send')->assertSuccessful();
        Mail::assertQueued(ReminderMail::class, 1);
        $this->assertSame(ReminderStatus::Sent, $reminder->fresh()->status);
    }

    public function test_reschedule_validation_mirrors_add_validation(): void
    {
        $this->travelTo(Carbon::parse('2026-03-10 10:00:00', 'UTC'));

        $office = Office::factory()->create(['timezone' => 'Asia/Riyadh']);
        $owner = User::factory()->ownerOf($office)->create();
        $request = $this->activeRequest($office);
        $original = now()->addDays(3);
        $reminder = Reminder::factory()->create([
            'request_id' => $request->id,
            'scheduled_at' => $original,
        ]);

        foreach (['2026-03-01T09:00', 'nonsense', ''] as $value) {
            $this->actingAs($owner)
                ->patch(route('app.requests.reminders.update', [$request, $reminder]), ['scheduled_at' => $value])
                ->assertSessionHasErrors('scheduled_at');
        }

        $this->assertTrue($reminder->fresh()->scheduled_at->equalTo($original));
    }

    public function test_office_can_skip_a_pending_reminder_so_it_is_never_sent(): void
    {
        $this->travelTo(Carbon::parse('2026-03-10 08:00:00', 'UTC'));

        $office = Office::factory()->create(['timezone' => 'Asia/Riyadh']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $request = $this->activeRequest($office);

        $reminder = Reminder::factory()->create([
            'request_id' => $request->id,
            'scheduled_at' => now()->subMinutes(5),
        ]);

        $response = $this->actingAs($owner)->post(route('app.requests.reminders.skip', [$request, $reminder]));

        $response->assertRedirect(route('app.requests.show', $request));
        $response->assertSessionHas('success', __('app.requests.reminder_skipped_done'));

        $reminder->refresh();
        $this->assertSame(ReminderStatus::Skipped, $reminder->status);
        $this->assertNull($reminder->sent_at);

        $log = ActivityLog::withoutGlobalScope('office')
            ->where('request_id', $request->id)
            ->where('event', ActivityEvent::ReminderSkipped->value)
            ->sole();

        $this->assertSame('user', $log->actor_type);
        $this->assertSame($owner->id, $log->actor_id);
        $this->assertSame($reminder->id, $log->properties['reminder_id']);

        // The skipped reminder is due but never emailed or logged as sent.
        $this->artisan('reminders:send')->assertSuccessful();
        Mail::assertNothingQueued();
        $this->assertSame(ReminderStatus::Skipped, $reminder->fresh()->status);
        $this->assertSame(
            0,
            ActivityLog::withoutGlobalScope('office')->where('event', ActivityEvent::ReminderSent->value)->count(),
        );
    }

    public function test_sent_or_skipped_reminders_cannot_be_rescheduled_or_skipped_again(): void
    {
        $this->travelTo(Carbon::parse('2026-03-10 10:00:00', 'UTC'));

        $office = Office::factory()->create(['timezone' => 'Asia/Riyadh']);
        $owner = User::factory()->ownerOf($office)->create();
        $request = $this->activeRequest($office);

        $sentAt = now()->subHour();
        $sent = Reminder::factory()->create([
            'request_id' => $request->id,
            'status' => ReminderStatus::Sent,
            'scheduled_at' => $sentAt,
            'sent_at' => $sentAt,
        ]);
        $skipped = Reminder::factory()->create([
            'request_id' => $request->id,
            'status' => ReminderStatus::Skipped,
            'scheduled_at' => now()->addDays(2),
        ]);

        foreach ([$sent, $skipped] as $locked) {
            $before = $locked->fresh()->only(['status', 'scheduled_at', 'sent_at']);

            $this->actingAs($owner)
                ->patch(route('app.requests.reminders.update', [$request, $locked]), ['scheduled_at' => '2026-03-20T09:00'])
                ->assertRedirect(route('app.requests.show', $request))
                ->assertSessionHas('error', __('app.requests.reminder_not_editable'));

            $this->actingAs($owner)
                ->post(route('app.requests.reminders.skip', [$request, $locked]))
                ->assertRedirect(route('app.requests.show', $request))
                ->assertSessionHas('error', __('app.requests.reminder_not_editable'));

            $fresh = $locked->fresh();
            $this->assertSame($before['status'], $fresh->status);
            $this->assertTrue($fresh->scheduled_at->equalTo($before['scheduled_at']));
            $this->assertTrue($fresh->sent_at?->equalTo($before['sent_at']) ?? $before['sent_at'] === null);
        }

        $this->assertSame(
            0,
            ActivityLog::withoutGlobalScope('office')
                ->whereIn('event', [ActivityEvent::ReminderRescheduled->value, ActivityEvent::ReminderSkipped->value])
                ->count(),
        );
    }

    public function test_read_only_office_cannot_add_reschedule_or_skip_reminders(): void
    {
        $this->travelTo(Carbon::parse('2026-03-10 10:00:00', 'UTC'));

        $office = Office::factory()->expiredTrial()->create(['timezone' => 'Asia/Riyadh']);
        $owner = User::factory()->ownerOf($office)->create();
        $client = Client::factory()->create(['office_id' => $office->id, 'email' => 'client@nakhla.test']);
        // Bypass the active-request factory: the request stays active, only the trial is over.
        $request = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'locale' => 'en',
        ]);
        $reminder = Reminder::factory()->create([
            'request_id' => $request->id,
            'scheduled_at' => now()->addDay(),
        ]);

        $this->assertTrue($office->isReadOnly());

        $this->actingAs($owner)
            ->post(route('app.requests.reminders.store', $request), ['scheduled_at' => '2026-03-15T09:00'])
            ->assertSessionHas('error', __('app.requests.read_only'));
        $this->assertSame(1, $request->reminders()->count());

        $this->actingAs($owner)
            ->patch(route('app.requests.reminders.update', [$request, $reminder]), ['scheduled_at' => '2026-03-15T09:00'])
            ->assertSessionHas('error', __('app.requests.read_only'));
        $this->assertTrue($reminder->fresh()->scheduled_at->equalTo(now()->addDay()));

        $this->actingAs($owner)
            ->post(route('app.requests.reminders.skip', [$request, $reminder]))
            ->assertSessionHas('error', __('app.requests.read_only'));
        $this->assertSame(ReminderStatus::Pending, $reminder->fresh()->status);

        $this->assertSame(
            0,
            ActivityLog::withoutGlobalScope('office')
                ->whereIn('event', [
                    ActivityEvent::ReminderScheduled->value,
                    ActivityEvent::ReminderRescheduled->value,
                    ActivityEvent::ReminderSkipped->value,
                ])
                ->count(),
        );
    }

    public function test_reminder_actions_are_scoped_to_the_request_and_office(): void
    {
        $this->travelTo(Carbon::parse('2026-03-10 10:00:00', 'UTC'));

        $officeA = Office::factory()->create(['timezone' => 'Asia/Riyadh']);
        $ownerA = User::factory()->ownerOf($officeA)->create();
        $clientA = Client::factory()->create(['office_id' => $officeA->id, 'email' => 'client@nakhla.test']);

        $requestA = $this->activeRequest($officeA, $clientA);
        $requestB = $this->activeRequest($officeA, $clientA);

        $reminderOnA = Reminder::factory()->create([
            'request_id' => $requestA->id,
            'scheduled_at' => now()->addDays(2),
        ]);

        // A reminder from request A cannot be changed through request B's URL.
        $this->actingAs($ownerA)
            ->patch(route('app.requests.reminders.update', [$requestB, $reminderOnA]), ['scheduled_at' => '2026-03-15T09:00'])
            ->assertNotFound();
        $this->actingAs($ownerA)
            ->post(route('app.requests.reminders.skip', [$requestB, $reminderOnA]))
            ->assertNotFound();
        $this->assertSame(ReminderStatus::Pending, $reminderOnA->fresh()->status);
        $this->assertTrue($reminderOnA->fresh()->scheduled_at->equalTo(now()->addDays(2)->startOfSecond()));

        // Another office gets 404 on every action and sees nothing.
        $officeB = Office::factory()->create(['timezone' => 'Asia/Riyadh']);
        $ownerB = User::factory()->ownerOf($officeB)->create();

        $this->actingAs($ownerB)
            ->post(route('app.requests.reminders.store', $requestA), ['scheduled_at' => '2026-03-15T09:00'])
            ->assertNotFound();
        $this->actingAs($ownerB)
            ->patch(route('app.requests.reminders.update', [$requestA, $reminderOnA]), ['scheduled_at' => '2026-03-15T09:00'])
            ->assertNotFound();
        $this->actingAs($ownerB)
            ->post(route('app.requests.reminders.skip', [$requestA, $reminderOnA]))
            ->assertNotFound();

        $this->assertSame(1, $requestA->reminders()->count());
        $this->assertSame(ReminderStatus::Pending, $reminderOnA->fresh()->status);

        // Guests are redirected to login.
        auth()->logout();
        $this->post(route('app.requests.reminders.store', $requestA), ['scheduled_at' => '2026-03-15T09:00'])
            ->assertRedirect(route('login'));
        $this->post(route('app.requests.reminders.skip', [$requestA, $reminderOnA]))
            ->assertRedirect(route('login'));
    }

    public function test_request_page_shows_reminder_controls_only_when_they_can_be_used(): void
    {
        $this->travelTo(Carbon::parse('2026-03-10 10:00:00', 'UTC'));

        $office = Office::factory()->create(['timezone' => 'Asia/Riyadh', 'trial_ends_at' => now()->addDays(10), 'plan' => null]);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id, 'email' => 'client@nakhla.test', 'name' => 'Nakhla Trading']);
        $request = $this->activeRequest($office, $client);
        $pending = Reminder::factory()->create(['request_id' => $request->id, 'scheduled_at' => now()->addDays(3)]);
        $sent = Reminder::factory()->create([
            'request_id' => $request->id,
            'status' => ReminderStatus::Sent,
            'scheduled_at' => now()->subDay(),
            'sent_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($owner)->get(route('app.requests.show', $request));

        $response->assertOk();
        $response->assertSee(route('app.requests.reminders.store', $request), false);
        $response->assertSee(route('app.requests.reminders.update', [$request, $pending]), false);
        $response->assertSee(route('app.requests.reminders.skip', [$request, $pending]), false);
        $response->assertSee(__('app.requests.add_reminder', locale: 'en'));
        $response->assertSee(__('app.requests.reschedule_reminder', locale: 'en'));
        $response->assertSee(__('app.requests.skip_reminder', locale: 'en'));
        // The scheduled input is pre-filled in office time (09:00 UTC+3).
        $response->assertSee('value="'.$pending->scheduled_at->copy()->timezone('Asia/Riyadh')->format('Y-m-d\TH:i').'"', false);
        // Sent reminders have no actions.
        $response->assertDontSee(route('app.requests.reminders.update', [$request, $sent]), false);
        $response->assertDontSee(route('app.requests.reminders.skip', [$request, $sent]), false);

        // Read-only office: no add / reschedule / skip controls.
        $office->update(['trial_ends_at' => now()->subDay()]);
        $readOnlyResponse = $this->actingAs($owner->fresh())->get(route('app.requests.show', $request));
        $readOnlyResponse->assertOk();
        $readOnlyResponse->assertDontSee(route('app.requests.reminders.store', $request), false);
        $readOnlyResponse->assertDontSee(route('app.requests.reminders.update', [$request, $pending]), false);
        $readOnlyResponse->assertDontSee(route('app.requests.reminders.skip', [$request, $pending]), false);

        // Active office, completed request: no controls either.
        $office->update(['trial_ends_at' => now()->addDays(10)]);
        $request->update(['status' => 'completed', 'completed_at' => now()]);
        $completedResponse = $this->actingAs($owner->fresh())->get(route('app.requests.show', $request));
        $completedResponse->assertOk();
        $completedResponse->assertDontSee(route('app.requests.reminders.store', $request), false);
        $completedResponse->assertDontSee(route('app.requests.reminders.update', [$request, $pending]), false);
        $completedResponse->assertDontSee(route('app.requests.reminders.skip', [$request, $pending]), false);
    }

    public function test_validation_errors_are_shown_on_the_reminders_section(): void
    {
        $this->travelTo(Carbon::parse('2026-03-10 10:00:00', 'UTC'));

        $office = Office::factory()->create(['timezone' => 'Asia/Riyadh', 'trial_ends_at' => now()->addDays(10), 'plan' => null]);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $request = $this->activeRequest($office);

        $this->actingAs($owner)
            ->from(route('app.requests.show', $request))
            ->post(route('app.requests.reminders.store', $request), ['scheduled_at' => '2020-01-01T09:00'])
            ->assertRedirect(route('app.requests.show', $request));

        $this->actingAs($owner)
            ->get(route('app.requests.show', $request))
            ->assertOk()
            ->assertSee(__('app.requests.reminder_must_be_future', locale: 'en'));
    }
}
