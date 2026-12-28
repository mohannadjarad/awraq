<?php

namespace Tests\Feature;

use App\Actions\Requests\CompleteRequest;
use App\Enums\ActivityEvent;
use App\Enums\ItemType;
use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Enums\RequestStatus;
use App\Mail\OfficeActivityMail;
use App\Mail\ReminderMail;
use App\Mail\RequestInvitationMail;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\DocumentFile;
use App\Models\DocumentRequest;
use App\Models\Office;
use App\Models\PortalLink;
use App\Models\Reminder;
use App\Models\RequestItem;
use App\Models\User;
use App\Support\PlanLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RequestLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('portal.disk', 'local'));
        Mail::fake();
    }

    private function draftWithItem(Office $office, Client $client, string $title = 'Draft request'): DocumentRequest
    {
        $documentRequest = DocumentRequest::factory()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => $title,
            'status' => RequestStatus::Draft,
            'locale' => 'en',
        ]);

        RequestItem::factory()->create([
            'request_id' => $documentRequest->id,
            'title' => 'Bank statements',
            'type' => ItemType::File,
            'required' => true,
        ]);

        return $documentRequest;
    }

    private function activeRequest(Office $office, Client $client, string $title = 'Active request'): DocumentRequest
    {
        $documentRequest = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => $title,
            'locale' => 'en',
        ]);

        PortalLink::factory()->create(['request_id' => $documentRequest->id]);

        return $documentRequest;
    }

    public function test_sending_a_draft_activates_it_creates_a_link_schedules_reminders_and_emails_the_client(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id, 'email' => 'client@example.test']);
        $draft = $this->draftWithItem($office, $client);

        $response = $this->actingAs($owner)->post(route('app.requests.send', $draft));

        $response->assertRedirect(route('app.requests.show', $draft));
        $response->assertSessionHas('success', __('app.requests.sent', locale: 'en'));

        $draft->refresh();
        $this->assertSame(RequestStatus::Active, $draft->status);

        $link = $draft->portalLinks()->firstOrFail();
        $this->assertNull($link->revoked_at);
        $this->assertTrue($link->expires_at->isFuture());
        $this->assertStringContainsString('/p/'.$link->plainToken(), $link->url());

        $reminders = $draft->reminders()->orderBy('scheduled_at')->get();
        $this->assertCount(3, $reminders);
        $this->assertTrue($reminders->every(fn (Reminder $reminder) => $reminder->type === ReminderType::Automatic
            && $reminder->status === ReminderStatus::Pending
            && $reminder->channel === 'email'));

        $this->assertDatabaseHas('activity_logs', [
            'office_id' => $office->id,
            'request_id' => $draft->id,
            'actor_type' => 'user',
            'actor_id' => $owner->id,
            'event' => ActivityEvent::RequestSent->value,
        ]);

        Mail::assertQueued(RequestInvitationMail::class, function (RequestInvitationMail $mail) use ($client, $draft) {
            return $mail->hasTo($client->email)
                && $mail->request->is($draft)
                && $mail->reopened === false;
        });

        // The request page now shows the portal link, timeline and scheduled reminders.
        $show = $this->actingAs($owner)->get(route('app.requests.show', $draft));
        $show->assertOk();
        $show->assertSee($link->url('en'));
        $show->assertSee(__('app.requests.share', locale: 'en'));
        $show->assertSee(__('app.events.request.sent', locale: 'en'));
        $show->assertSee(__('app.requests.reminder_auto', locale: 'en'));
        $show->assertSee(__('app.requests.reminder_pending', locale: 'en'));
        $show->assertSee(__('app.requests.regenerate_link', locale: 'en'));

        // Sending an already active request is rejected without side effects.
        $again = $this->actingAs($owner)->post(route('app.requests.send', $draft));
        $again->assertSessionHas('error', __('app.requests.already_sent', locale: 'en'));
        $this->assertSame(1, $draft->portalLinks()->count());
    }

    public function test_sending_without_a_client_email_activates_the_request_without_queueing_mail(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id, 'email' => null]);
        $draft = $this->draftWithItem($office, $client);

        $response = $this->actingAs($owner)->post(route('app.requests.send', $draft));

        $response->assertRedirect(route('app.requests.show', $draft));
        $response->assertSessionHas('success', __('app.requests.sent_no_email', locale: 'en'));

        $this->assertSame(RequestStatus::Active, $draft->fresh()->status);
        $this->assertSame(1, $draft->portalLinks()->count());
        $this->assertSame(3, $draft->reminders()->count());
        Mail::assertNothingQueued();
    }

    public function test_sending_a_request_without_items_is_rejected(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id]);
        $draft = DocumentRequest::factory()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'status' => RequestStatus::Draft,
        ]);

        $response = $this->actingAs($owner)->post(route('app.requests.send', $draft));

        $response->assertSessionHas('error', __('app.requests.need_items', locale: 'en'));
        $this->assertSame(RequestStatus::Draft, $draft->fresh()->status);
        $this->assertSame(0, $draft->portalLinks()->count());
        $this->assertSame(0, $draft->reminders()->count());
        Mail::assertNothingQueued();
    }

    public function test_office_can_complete_and_reopen_a_request_while_keeping_answers_and_files(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id, 'email' => 'client@example.test']);
        $documentRequest = $this->activeRequest($office, $client);

        $item = RequestItem::factory()->create([
            'request_id' => $documentRequest->id,
            'title' => 'Tax number',
            'type' => ItemType::Text,
            'response_value' => '300012345600003',
            'answered_at' => now(),
        ]);
        $file = DocumentFile::factory()->create([
            'office_id' => $office->id,
            'request_id' => $documentRequest->id,
            'request_item_id' => $item->id,
        ]);
        $pendingReminder = Reminder::factory()->create([
            'request_id' => $documentRequest->id,
            'status' => ReminderStatus::Pending,
            'scheduled_at' => now()->addDays(3),
        ]);
        $link = $documentRequest->portalLinks()->firstOrFail();

        $complete = $this->actingAs($owner)->post(route('app.requests.complete', $documentRequest));

        $complete->assertRedirect(route('app.requests.show', $documentRequest));
        $complete->assertSessionHas('success', __('app.requests.completed', locale: 'en'));

        $documentRequest->refresh();
        $this->assertSame(RequestStatus::Completed, $documentRequest->status);
        $this->assertNotNull($documentRequest->completed_at);
        $this->assertSame(ReminderStatus::Skipped, $pendingReminder->fresh()->status);

        $this->assertDatabaseHas('activity_logs', [
            'request_id' => $documentRequest->id,
            'actor_type' => 'user',
            'actor_id' => $owner->id,
            'event' => ActivityEvent::RequestCompleted->value,
        ]);
        $this->assertDatabaseMissing('activity_logs', [
            'request_id' => $documentRequest->id,
            'event' => ActivityEvent::RequestSubmitted->value,
        ]);
        Mail::assertNothingQueued();

        // Completed requests cannot be completed again.
        $again = $this->actingAs($owner)->post(route('app.requests.complete', $documentRequest));
        $again->assertSessionHas('error', __('app.requests.action_unavailable', locale: 'en'));

        // Reopening keeps the answers, files and still-valid portal link.
        $reopen = $this->actingAs($owner)->post(route('app.requests.reopen', $documentRequest));

        $reopen->assertRedirect(route('app.requests.show', $documentRequest));
        $reopen->assertSessionHas('success', __('app.requests.reopened', locale: 'en'));

        $documentRequest->refresh();
        $this->assertSame(RequestStatus::Active, $documentRequest->status);
        $this->assertNull($documentRequest->completed_at);
        $this->assertSame('300012345600003', $item->fresh()->response_value);
        $this->assertDatabaseHas('uploaded_files', ['id' => $file->id]);
        $this->assertSame($link->id, $documentRequest->activePortalLink()?->id);
        $this->assertSame(1, $documentRequest->portalLinks()->count());

        // New reminders were scheduled; the skipped one stays skipped.
        $this->assertSame(3, $documentRequest->reminders()->where('status', ReminderStatus::Pending->value)->count());
        $this->assertSame(ReminderStatus::Skipped, $pendingReminder->fresh()->status);

        $this->assertDatabaseHas('activity_logs', [
            'request_id' => $documentRequest->id,
            'actor_id' => $owner->id,
            'event' => ActivityEvent::RequestReopened->value,
        ]);

        Mail::assertQueued(RequestInvitationMail::class, function (RequestInvitationMail $mail) use ($client) {
            return $mail->hasTo($client->email) && $mail->reopened === true;
        });
    }

    public function test_archive_and_cancel_revoke_the_link_skip_reminders_and_are_audited(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id]);

        $active = $this->activeRequest($office, $client, 'To archive');
        $link = $active->portalLinks()->firstOrFail();
        $reminder = Reminder::factory()->create([
            'request_id' => $active->id,
            'status' => ReminderStatus::Pending,
        ]);

        $archive = $this->actingAs($owner)->post(route('app.requests.archive', $active));

        $archive->assertRedirect(route('app.requests.show', $active));
        $archive->assertSessionHas('success', __('app.requests.archived', locale: 'en'));

        $active->refresh();
        $this->assertSame(RequestStatus::Archived, $active->status);
        $this->assertNotNull($link->fresh()->revoked_at);
        $this->assertFalse($link->fresh()->isActive());
        $this->assertSame(ReminderStatus::Skipped, $reminder->fresh()->status);
        $this->assertDatabaseHas('activity_logs', [
            'request_id' => $active->id,
            'event' => ActivityEvent::RequestArchived->value,
        ]);

        // Archived requests cannot be archived again.
        $this->actingAs($owner)->post(route('app.requests.archive', $active))
            ->assertSessionHas('error', __('app.requests.action_unavailable', locale: 'en'));

        // Reopening an archived request issues a fresh portal link and emails the client.
        $this->actingAs($owner)->post(route('app.requests.reopen', $active))
            ->assertRedirect(route('app.requests.show', $active))
            ->assertSessionHas('success', __('app.requests.reopened', locale: 'en'));

        $active->refresh();
        $this->assertSame(RequestStatus::Active, $active->status);
        $this->assertSame(2, $active->portalLinks()->count());
        $this->assertNotNull($active->activePortalLink());
        $this->assertNotSame($link->id, $active->activePortalLink()->id);
        $this->assertNotNull($link->fresh()->revoked_at);
        $this->assertSame(3, $active->reminders()->where('status', ReminderStatus::Pending->value)->count());

        Mail::assertQueued(RequestInvitationMail::class, fn (RequestInvitationMail $mail) => $mail->reopened === true);

        // Cancelling an active request.
        $toCancel = $this->activeRequest($office, $client, 'To cancel');
        $cancelLink = $toCancel->portalLinks()->firstOrFail();
        $cancelReminder = Reminder::factory()->create([
            'request_id' => $toCancel->id,
            'status' => ReminderStatus::Pending,
        ]);

        $cancel = $this->actingAs($owner)->post(route('app.requests.cancel', $toCancel));

        $cancel->assertRedirect(route('app.requests.show', $toCancel));
        $cancel->assertSessionHas('success', __('app.requests.cancelled', locale: 'en'));

        $toCancel->refresh();
        $this->assertSame(RequestStatus::Cancelled, $toCancel->status);
        $this->assertNotNull($cancelLink->fresh()->revoked_at);
        $this->assertSame(ReminderStatus::Skipped, $cancelReminder->fresh()->status);
        $this->assertDatabaseHas('activity_logs', [
            'request_id' => $toCancel->id,
            'event' => ActivityEvent::RequestCancelled->value,
        ]);

        // A cancelled request cannot be archived or cancelled again.
        $this->actingAs($owner)->post(route('app.requests.archive', $toCancel))
            ->assertSessionHas('error', __('app.requests.action_unavailable', locale: 'en'));
        $this->actingAs($owner)->post(route('app.requests.cancel', $toCancel))
            ->assertSessionHas('error', __('app.requests.action_unavailable', locale: 'en'));

        // Completed requests cannot be cancelled.
        $completed = DocumentRequest::factory()->completed()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
        ]);

        $this->actingAs($owner)->post(route('app.requests.cancel', $completed))
            ->assertSessionHas('error', __('app.requests.action_unavailable', locale: 'en'));
        $this->assertSame(RequestStatus::Completed, $completed->fresh()->status);
    }

    public function test_regenerating_the_portal_link_invalidates_the_old_link_and_is_audited(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id]);
        $documentRequest = $this->activeRequest($office, $client);

        $oldLink = $documentRequest->portalLinks()->firstOrFail();
        $oldToken = $oldLink->plainToken();

        $response = $this->actingAs($owner)->post(route('app.requests.regenerate', $documentRequest));

        $response->assertRedirect(route('app.requests.show', $documentRequest));
        $response->assertSessionHas('success', __('app.requests.regenerated', locale: 'en'));

        $oldLink->refresh();
        $newLink = $documentRequest->activePortalLink();

        $this->assertNotNull($oldLink->revoked_at);
        $this->assertNotNull($newLink);
        $this->assertNotSame($oldLink->id, $newLink->id);
        $this->assertNotSame($oldToken, $newLink->plainToken());
        $this->assertSame(2, $documentRequest->portalLinks()->count());

        // The old token no longer resolves to an active link.
        $resolved = PortalLink::findByToken($oldToken);
        $this->assertFalse($resolved->isActive());

        $this->assertDatabaseHas('activity_logs', [
            'request_id' => $documentRequest->id,
            'actor_id' => $owner->id,
            'event' => ActivityEvent::PortalLinkRegenerated->value,
        ]);

        $show = $this->actingAs($owner)->get(route('app.requests.show', $documentRequest));
        $show->assertSee($newLink->url('en'));
        $show->assertDontSee($oldLink->url('en'));

        // Only active requests can regenerate a link.
        $draft = $this->draftWithItem($office, $client);
        $this->actingAs($owner)->post(route('app.requests.regenerate', $draft))
            ->assertSessionHas('error', __('app.requests.regenerate_not_active', locale: 'en'));
        $this->assertSame(0, $draft->portalLinks()->count());
    }

    public function test_deleting_a_request_removes_its_files_and_audits_the_deletion(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id]);

        $documentRequest = DocumentRequest::factory()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'Cancelled request to delete',
            'status' => RequestStatus::Cancelled,
        ]);
        $item = RequestItem::factory()->create([
            'request_id' => $documentRequest->id,
            'title' => 'Invoices',
        ]);
        $path = 'offices/'.$office->id.'/requests/'.$documentRequest->id.'/invoice.pdf';
        Storage::disk(config('portal.disk', 'local'))->put($path, 'PDF-DATA');
        $file = DocumentFile::factory()->create([
            'office_id' => $office->id,
            'request_id' => $documentRequest->id,
            'request_item_id' => $item->id,
            'path' => $path,
            'disk' => config('portal.disk', 'local'),
        ]);
        $link = PortalLink::factory()->create(['request_id' => $documentRequest->id, 'revoked_at' => now()]);
        $reminder = Reminder::factory()->create(['request_id' => $documentRequest->id]);

        $response = $this->actingAs($owner)->delete(route('app.requests.destroy', $documentRequest));

        $response->assertRedirect(route('app.requests.index'));
        $response->assertSessionHas('success', __('app.requests.deleted', locale: 'en'));

        $this->assertDatabaseMissing('requests', ['id' => $documentRequest->id]);
        $this->assertDatabaseMissing('request_items', ['id' => $item->id]);
        $this->assertDatabaseMissing('uploaded_files', ['id' => $file->id]);
        $this->assertDatabaseMissing('portal_links', ['id' => $link->id]);
        $this->assertDatabaseMissing('reminders', ['id' => $reminder->id]);
        Storage::disk(config('portal.disk', 'local'))->assertMissing($path);

        $log = ActivityLog::withoutGlobalScope('office')
            ->where('office_id', $office->id)
            ->where('event', ActivityEvent::RequestDeleted->value)
            ->firstOrFail();

        $this->assertNull($log->request_id);
        $this->assertSame($owner->id, $log->actor_id);
        $this->assertSame($documentRequest->id, $log->properties['request_id']);
        $this->assertSame('Cancelled request to delete', $log->properties['title']);
        $this->assertSame(1, $log->properties['files']);

        // Draft requests can be deleted as well.
        $draft = $this->draftWithItem($office, $client);
        $this->actingAs($owner)->delete(route('app.requests.destroy', $draft))
            ->assertRedirect(route('app.requests.index'));
        $this->assertDatabaseMissing('requests', ['id' => $draft->id]);
    }

    public function test_active_and_completed_requests_cannot_be_deleted(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id]);

        $active = $this->activeRequest($office, $client);
        $completed = DocumentRequest::factory()->completed()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
        ]);

        foreach ([$active, $completed] as $documentRequest) {
            $this->actingAs($owner)->delete(route('app.requests.destroy', $documentRequest))
                ->assertRedirect(route('app.requests.show', $documentRequest))
                ->assertSessionHas('error', __('app.requests.delete_blocked', locale: 'en'));
        }

        $this->assertDatabaseHas('requests', ['id' => $active->id]);
        $this->assertDatabaseHas('requests', ['id' => $completed->id]);
        $this->assertDatabaseMissing('activity_logs', ['event' => ActivityEvent::RequestDeleted->value]);
    }

    public function test_active_request_plan_limit_blocks_sending_and_reopening_until_a_slot_frees_up(): void
    {
        $office = Office::factory()->onPlan('starter')->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id, 'email' => 'client@example.test']);

        $limit = (int) config('plans.plans.starter.limits.active_requests');
        $this->assertSame(25, $limit);

        $actives = DocumentRequest::factory()->active()->count($limit)->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
        ]);

        $draft = $this->draftWithItem($office, $client, 'Draft at the limit');
        $completed = DocumentRequest::factory()->completed()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'Completed at the limit',
        ]);

        // Sending a draft is blocked at the limit.
        $send = $this->actingAs($owner)->post(route('app.requests.send', $draft));
        $send->assertSessionHas('error', __('app.requests.limit_reached', locale: 'en'));
        $this->assertSame(RequestStatus::Draft, $draft->fresh()->status);
        $this->assertSame(0, $draft->portalLinks()->count());
        $this->assertSame(0, $draft->reminders()->count());
        Mail::assertNothingQueued();

        // Creating with send now is blocked before the request is created.
        $store = $this->actingAs($owner)->post(route('app.requests.store'), [
            'client_id' => $client->id,
            'title' => 'Should not be created',
            'locale' => 'en',
            'send_now' => '1',
        ]);
        $store->assertSessionHas('error', __('app.requests.limit_reached', locale: 'en'));
        $this->assertDatabaseMissing('requests', ['title' => 'Should not be created']);

        // A plain draft can still be created while at the limit.
        $this->actingAs($owner)->post(route('app.requests.store'), [
            'client_id' => $client->id,
            'title' => 'Draft allowed at limit',
            'locale' => 'en',
        ])->assertRedirect();
        $this->assertDatabaseHas('requests', ['title' => 'Draft allowed at limit', 'status' => RequestStatus::Draft->value]);

        // Reopening a completed request is also blocked at the limit.
        $this->actingAs($owner)->post(route('app.requests.reopen', $completed))
            ->assertSessionHas('error', __('app.requests.limit_reached', locale: 'en'));
        $this->assertSame(RequestStatus::Completed, $completed->fresh()->status);
        Mail::assertNothingQueued();

        // The index page shows the limit warning.
        $this->actingAs($owner)->get(route('app.requests.index'))
            ->assertOk()
            ->assertSee(__('app.requests.limit_reached', locale: 'en'));

        // Completing active requests frees slots for sending and reopening.
        app(CompleteRequest::class)->handle($actives->get(0), 'user', $owner->id);
        app(CompleteRequest::class)->handle($actives->get(1), 'user', $owner->id);

        $this->actingAs($owner)->post(route('app.requests.send', $draft))
            ->assertRedirect(route('app.requests.show', $draft))
            ->assertSessionHas('success', __('app.requests.sent', locale: 'en'));

        $this->assertSame(RequestStatus::Active, $draft->fresh()->status);
        Mail::assertQueued(RequestInvitationMail::class, 1);

        $this->actingAs($owner)->post(route('app.requests.reopen', $completed))
            ->assertRedirect(route('app.requests.show', $completed))
            ->assertSessionHas('success', __('app.requests.reopened', locale: 'en'));
        $this->assertSame(RequestStatus::Active, $completed->fresh()->status);
    }

    public function test_plan_limits_helper_exposes_plan_and_trial_limits(): void
    {
        $limits = app(PlanLimits::class);

        $trial = Office::factory()->create();
        $this->assertTrue($trial->isOnTrial());
        $this->assertSame((int) config('plans.plans.pro.limits.active_requests'), $limits->limit($trial, PlanLimits::ACTIVE_REQUESTS));
        $this->assertTrue($limits->canWrite($trial));
        $this->assertTrue($limits->canActivateRequest($trial));

        $starter = Office::factory()->onPlan('starter')->create();
        $this->assertSame(25, $limits->limit($starter, PlanLimits::ACTIVE_REQUESTS));
        $this->assertSame(1, $limits->limit($starter, PlanLimits::USERS));
        $this->assertSame(5120, $limits->limit($starter, PlanLimits::STORAGE_MB));
        $this->assertSame(25, $limits->remaining($starter, PlanLimits::ACTIVE_REQUESTS));

        $expired = Office::factory()->expiredTrial()->create();
        $this->assertTrue($expired->isReadOnly());
        $this->assertFalse($limits->canWrite($expired));
        $this->assertFalse($limits->canActivateRequest($expired));
        $this->assertSame(0, $limits->limit($expired, PlanLimits::ACTIVE_REQUESTS));
    }

    public function test_read_only_office_cannot_reopen_or_regenerate_links(): void
    {
        $office = Office::factory()->expiredTrial()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id]);

        $completed = DocumentRequest::factory()->completed()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
        ]);

        $this->actingAs($owner)->post(route('app.requests.reopen', $completed))
            ->assertSessionHas('error', __('app.requests.read_only', locale: 'en'));
        $this->assertSame(RequestStatus::Completed, $completed->fresh()->status);

        $active = $this->activeRequest($office, $client);
        $link = $active->portalLinks()->firstOrFail();

        $this->actingAs($owner)->post(route('app.requests.regenerate', $active))
            ->assertSessionHas('error', __('app.requests.read_only', locale: 'en'));
        $this->assertNull($link->fresh()->revoked_at);
        $this->assertSame(1, $active->portalLinks()->count());
    }

    public function test_office_activity_mail_is_sent_when_a_client_completes_a_request(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id]);
        $documentRequest = $this->activeRequest($office, $client);

        app(CompleteRequest::class)->handle($documentRequest, 'client', null);

        $this->assertSame(RequestStatus::Completed, $documentRequest->fresh()->status);
        $this->assertDatabaseHas('activity_logs', [
            'request_id' => $documentRequest->id,
            'actor_type' => 'client',
            'event' => ActivityEvent::RequestSubmitted->value,
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'request_id' => $documentRequest->id,
            'actor_type' => 'system',
            'event' => ActivityEvent::RequestCompleted->value,
        ]);

        Mail::assertQueued(OfficeActivityMail::class, function (OfficeActivityMail $mail) use ($owner, $documentRequest) {
            return $mail->hasTo($owner->email)
                && $mail->activity === 'submitted'
                && $mail->request->is($documentRequest);
        });
    }

    public function test_request_mailables_render_localized_content_with_the_portal_link(): void
    {
        $office = Office::factory()->create(['name' => 'Awraq Accounting']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'Nakhla Trading',
            'email' => 'client@example.test',
            'locale' => 'ar',
        ]);
        $documentRequest = $this->activeRequest($office, $client, 'VAT documents');
        $documentRequest->update(['locale' => 'en']);
        $link = $documentRequest->portalLinks()->firstOrFail();
        $fresh = $documentRequest->fresh(['office', 'client']);

        $invitationHtml = (new RequestInvitationMail($fresh, $link))->render();
        $this->assertStringContainsString($link->url('en'), $invitationHtml);
        $this->assertStringContainsString(__('app.emails.invitation.button', locale: 'en'), $invitationHtml);
        $this->assertStringContainsString('Awraq Accounting', $invitationHtml);
        $this->assertStringContainsString('Nakhla Trading', $invitationHtml);

        $reopenedHtml = (new RequestInvitationMail($fresh, $link, reopened: true))->render();
        $this->assertStringContainsString(__('app.emails.invitation.reopened_intro', ['office' => 'Awraq Accounting'], 'en'), $reopenedHtml);

        $reminderHtml = (new ReminderMail($fresh, $link))->render();
        $this->assertStringContainsString($link->url('en'), $reminderHtml);
        $this->assertStringContainsString(__('app.emails.reminder.title', locale: 'en'), $reminderHtml);

        // Arabic requests render the Arabic email copy in RTL.
        $documentRequest->update(['locale' => 'ar']);
        $arabicHtml = (new RequestInvitationMail($documentRequest->fresh(['office', 'client']), $link))->render();
        $this->assertStringContainsString('dir="rtl"', $arabicHtml);
        $this->assertStringContainsString(__('app.emails.invitation.button', locale: 'ar'), $arabicHtml);

        $officeHtml = (new OfficeActivityMail($fresh, 'submitted'))->render();
        $this->assertStringContainsString(__('app.emails.office.submitted.title', locale: 'en'), $officeHtml);
        $this->assertStringContainsString(route('app.requests.show', $documentRequest), $officeHtml);
    }
}
