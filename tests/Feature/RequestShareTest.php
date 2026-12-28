<?php

namespace Tests\Feature;

use App\Actions\Activity\LogActivity;
use App\Enums\ActivityEvent;
use App\Enums\ItemType;
use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Enums\RequestStatus;
use App\Mail\ReminderMail;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\DocumentFile;
use App\Models\DocumentRequest;
use App\Models\Office;
use App\Models\PortalLink;
use App\Models\Reminder;
use App\Models\RequestItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RequestShareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('portal.disk', 'local'));
        Mail::fake();
    }

    private function activeRequestWithLink(Office $office, Client $client, string $title = 'VAT documents', string $locale = 'en'): DocumentRequest
    {
        $documentRequest = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => $title,
            'locale' => $locale,
        ]);

        PortalLink::factory()->create([
            'request_id' => $documentRequest->id,
            'expires_at' => now()->addDays(20),
        ]);

        return $documentRequest;
    }

    public function test_show_page_displays_the_portal_link_copy_whatsapp_and_email_reminder_controls(): void
    {
        $office = Office::factory()->create(['name' => 'Awraq Accounting', 'country' => 'sa']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'Nakhla Trading',
            'email' => 'client@nakhla.test',
            'phone' => '0551234567',
        ]);
        $documentRequest = $this->activeRequestWithLink($office, $client);
        $link = $documentRequest->portalLinks()->firstOrFail();

        $response = $this->actingAs($owner)->get(route('app.requests.show', $documentRequest));

        $response->assertOk();
        $response->assertSee($link->url('en'));
        $response->assertSee('id="portal-link"', false);
        $response->assertSee(__('app.requests.copy_link', locale: 'en'));
        $response->assertSee(__('app.requests.portal_link_help', locale: 'en'));
        $response->assertSee(__('app.requests.email_reminder', locale: 'en'));
        $response->assertSee(__('app.requests.whatsapp_reminder', locale: 'en'));
        $response->assertSee(__('app.requests.regenerate_link', locale: 'en'));
        $response->assertSee(__('app.requests.link_expires', ['date' => $link->expires_at->copy()->timezone('Asia/Riyadh')->locale('en')->translatedFormat('j M Y')], 'en'));
        $response->assertSee('https://wa.me/966551234567?text=', false);

        $whatsappUrl = $response->viewData('whatsappUrl');
        $this->assertNotNull($whatsappUrl);
        $this->assertStringStartsWith('https://wa.me/966551234567?text=', $whatsappUrl);

        parse_str((string) parse_url($whatsappUrl, PHP_URL_QUERY), $query);
        $message = $query['text'] ?? '';

        $this->assertStringContainsString($link->url('en'), $message);
        $this->assertStringContainsString('Nakhla Trading', $message);
        $this->assertStringContainsString('Awraq Accounting', $message);
        $this->assertStringContainsString('Thank you', $message);
    }

    public function test_whatsapp_message_uses_the_request_locale_and_egypt_country_code(): void
    {
        $office = Office::factory()->egypt()->create(['name' => 'Maktab Hisabat']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'Nakhla Trading',
            'phone' => '01012345678',
        ]);

        $arabicRequest = $this->activeRequestWithLink($office, $client, 'مستندات ضريبة', 'ar');

        $response = $this->actingAs($owner)->get(route('app.requests.show', $arabicRequest));
        $response->assertOk();

        $whatsappUrl = $response->viewData('whatsappUrl');
        $this->assertStringStartsWith('https://wa.me/201012345678?text=', $whatsappUrl);

        parse_str((string) parse_url($whatsappUrl, PHP_URL_QUERY), $query);
        $message = $query['text'] ?? '';

        $link = $arabicRequest->activePortalLink();
        $this->assertStringContainsString($link->url('ar'), $message);
        $this->assertStringContainsString('Nakhla Trading', $message);
        $this->assertStringContainsString('Maktab Hisabat', $message);
        // Arabic message starts with the Arabic greeting.
        $this->assertStringStartsWith('مرحباً', $message);
    }

    public function test_whatsapp_control_explains_when_the_client_has_no_phone(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create([
            'office_id' => $office->id,
            'email' => 'client@nakhla.test',
            'phone' => null,
        ]);
        $documentRequest = $this->activeRequestWithLink($office, $client);

        $response = $this->actingAs($owner)->get(route('app.requests.show', $documentRequest));

        $response->assertOk();
        $response->assertSee(__('app.requests.whatsapp_no_phone', locale: 'en'));
        $response->assertDontSee('wa.me/', false);
        $this->assertNull($response->viewData('whatsappUrl'));
    }

    public function test_manual_email_reminder_queues_mail_logs_activity_and_respects_the_cooldown(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create([
            'office_id' => $office->id,
            'email' => 'client@nakhla.test',
        ]);
        $documentRequest = $this->activeRequestWithLink($office, $client);

        $first = $this->actingAs($owner)->post(route('app.requests.remind', $documentRequest));

        $first->assertRedirect();
        $first->assertSessionHas('success', __('app.requests.remind_sent', locale: 'en'));

        $manual = $documentRequest->reminders()->where('type', ReminderType::Manual->value)->get();
        $this->assertCount(1, $manual);
        $this->assertSame(ReminderStatus::Sent, $manual[0]->status);
        $this->assertSame('email', $manual[0]->channel);
        $this->assertNotNull($manual[0]->sent_at);

        Mail::assertQueued(ReminderMail::class, function (ReminderMail $mail) use ($client) {
            return $mail->hasTo($client->email);
        });

        $log = ActivityLog::withoutGlobalScope('office')
            ->where('request_id', $documentRequest->id)
            ->where('event', ActivityEvent::ReminderSent->value)
            ->firstOrFail();

        $this->assertSame($owner->id, $log->actor_id);
        $this->assertSame('manual', $log->properties['type']);
        $this->assertSame($manual[0]->id, $log->properties['reminder_id']);

        // A second reminder inside the 12-hour cooldown window is rejected.
        $second = $this->actingAs($owner)->post(route('app.requests.remind', $documentRequest));

        $second->assertSessionHas('error', __('app.requests.remind_cooldown', ['hours' => (int) config('portal.manual_reminder_cooldown_hours', 12)], 'en'));
        $this->assertSame(1, $documentRequest->reminders()->where('type', ReminderType::Manual->value)->count());
        Mail::assertQueued(ReminderMail::class, 1);

        // After the cooldown passes another reminder can be sent.
        $this->travel((int) config('portal.manual_reminder_cooldown_hours', 12) + 1)->hours();

        $third = $this->actingAs($owner)->post(route('app.requests.remind', $documentRequest));

        $third->assertSessionHas('success', __('app.requests.remind_sent', locale: 'en'));
        $this->assertSame(2, $documentRequest->reminders()->where('type', ReminderType::Manual->value)->count());
        Mail::assertQueued(ReminderMail::class, 2);

        // Completed requests cannot be reminded.
        $documentRequest->update(['status' => RequestStatus::Completed]);

        $completed = $this->actingAs($owner)->post(route('app.requests.remind', $documentRequest));
        $completed->assertSessionHas('error', __('app.requests.remind_not_active', locale: 'en'));

        // Active requests without a client email cannot be reminded by email.
        $noEmailClient = Client::factory()->create([
            'office_id' => $office->id,
            'email' => null,
        ]);
        $noEmailRequest = $this->activeRequestWithLink($office, $noEmailClient, 'No email request');

        $noEmail = $this->actingAs($owner)->post(route('app.requests.remind', $noEmailRequest));
        $noEmail->assertSessionHas('error', __('app.requests.client_no_email', locale: 'en'));
        $this->assertSame(0, $noEmailRequest->reminders()->count());
    }

    public function test_share_controls_depend_on_request_status_and_link_state(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create([
            'office_id' => $office->id,
            'email' => 'client@nakhla.test',
            'phone' => '0551234567',
        ]);

        // Draft: sharing is not available yet.
        $draft = DocumentRequest::factory()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'Draft request',
            'status' => RequestStatus::Draft,
        ]);

        $draftPage = $this->actingAs($owner)->get(route('app.requests.show', $draft));
        $draftPage->assertOk();
        $draftPage->assertSee(__('app.requests.share_only_active', locale: 'en'));
        $draftPage->assertDontSee('id="portal-link"', false);
        $draftPage->assertDontSee('wa.me/', false);

        // Active but with an expired/revoked link: the office is invited to regenerate it.
        $active = $this->activeRequestWithLink($office, $client, 'Active with revoked link');
        $active->portalLinks()->update(['revoked_at' => now()]);

        $activePage = $this->actingAs($owner)->get(route('app.requests.show', $active));
        $activePage->assertOk();
        $activePage->assertSee(__('app.requests.link_inactive', locale: 'en'));
        $activePage->assertSee(__('app.requests.regenerate_link', locale: 'en'));
        $activePage->assertDontSee('id="portal-link"', false);
        $activePage->assertDontSee('wa.me/', false);
        $this->assertNull($activePage->viewData('portalUrl'));
        $this->assertNull($activePage->viewData('whatsappUrl'));

        // Active but with an expired link (not revoked) is treated the same way.
        $expired = $this->activeRequestWithLink($office, $client, 'Active with expired link');
        $expired->portalLinks()->update(['expires_at' => now()->subDay()]);

        $expiredPage = $this->actingAs($owner)->get(route('app.requests.show', $expired));
        $expiredPage->assertOk();
        $expiredPage->assertSee(__('app.requests.link_inactive', locale: 'en'));
        $this->assertNull($expiredPage->viewData('activeLink'));

        // Completed: links are revoked, so the share card explains that.
        $completed = DocumentRequest::factory()->completed()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'Completed request',
        ]);

        $completedPage = $this->actingAs($owner)->get(route('app.requests.show', $completed));
        $completedPage->assertOk();
        $completedPage->assertSee(__('app.requests.links_revoked', locale: 'en'));
        $completedPage->assertDontSee('id="portal-link"', false);
    }

    public function test_show_page_renders_item_responses_files_reminders_and_timeline(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id, 'name' => 'Nakhla Trading']);
        $documentRequest = $this->activeRequestWithLink($office, $client, 'Audit documents');

        $textItem = RequestItem::factory()->create([
            'request_id' => $documentRequest->id,
            'title' => 'Tax number',
            'type' => ItemType::Text,
            'required' => true,
            'response_value' => '300012345600003',
            'answered_at' => now(),
            'sort_order' => 0,
        ]);

        $fileItem = RequestItem::factory()->create([
            'request_id' => $documentRequest->id,
            'title' => 'Commercial registration',
            'type' => ItemType::File,
            'required' => false,
            'sort_order' => 1,
        ]);

        RequestItem::factory()->create([
            'request_id' => $documentRequest->id,
            'title' => 'Optional notes',
            'type' => ItemType::Textarea,
            'required' => false,
            'sort_order' => 2,
        ]);

        $path = 'offices/'.$office->id.'/requests/'.$documentRequest->id.'/cr.pdf';
        Storage::disk(config('portal.disk', 'local'))->put($path, 'CR-PDF');

        $file = DocumentFile::factory()->create([
            'office_id' => $office->id,
            'request_id' => $documentRequest->id,
            'request_item_id' => $fileItem->id,
            'original_name' => 'cr.pdf',
            'path' => $path,
            'disk' => config('portal.disk', 'local'),
            'mime' => 'application/pdf',
            'size' => 6,
        ]);

        Reminder::factory()->create([
            'request_id' => $documentRequest->id,
            'type' => ReminderType::Automatic,
            'status' => ReminderStatus::Pending,
            'scheduled_at' => now()->addDays(3),
        ]);

        app(LogActivity::class)->handle(
            $office->id,
            $documentRequest,
            'user',
            $owner->id,
            ActivityEvent::RequestCreated,
            ['title' => $documentRequest->title],
        );

        $response = $this->actingAs($owner)->get(route('app.requests.show', $documentRequest));

        $response->assertOk();
        $response->assertSee('Audit documents');
        $response->assertSee('Nakhla Trading');
        $response->assertSee('Tax number');
        $response->assertSee('300012345600003');
        $response->assertSee('Commercial registration');
        $response->assertSee('cr.pdf');
        $response->assertSee(route('app.requests.files.download', [$documentRequest, $file]), false);
        $response->assertSee(route('app.requests.files.preview', [$documentRequest, $file]), false);
        $response->assertSee(route('app.requests.zip', $documentRequest), false);
        $response->assertSee(__('app.requests.download_all', locale: 'en'));
        $response->assertSee(__('app.requests.reminder_auto', locale: 'en'));
        $response->assertSee(__('app.requests.reminder_pending', locale: 'en'));
        $response->assertSee(__('app.requests.answered', locale: 'en'));
        $response->assertSee(__('app.requests.not_answered', locale: 'en'));
        $response->assertSee(__('app.events.request.created', locale: 'en'));
        $response->assertSee(__('app.requests.activity_by', ['name' => $owner->name], 'en'));
        $response->assertSee(__('app.requests.progress', ['done' => 1, 'total' => 1], 'en'));

        // The text item response is shown but cannot be removed.
        $response->assertDontSee(route('app.requests.items.destroy', [$documentRequest, $textItem]), false);
        $response->assertDontSee(route('app.requests.items.destroy', [$documentRequest, $fileItem]), false);
    }
}
