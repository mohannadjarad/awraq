<?php

namespace Tests\Feature;

use App\Enums\ActivityEvent;
use App\Enums\ItemType;
use App\Enums\RequestStatus;
use App\Mail\OfficeActivityMail;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\DocumentFile;
use App\Models\DocumentRequest;
use App\Models\Office;
use App\Models\PortalLink;
use App\Models\RequestItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PortalAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('portal.disk', 'local'));
        Mail::fake();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: DocumentRequest, 1: PortalLink, 2: User}
     */
    private function makePortal(array $attributes = [], string $officeName = 'Awraq Accounting'): array
    {
        $office = Office::factory()->create([
            'name' => $officeName,
            'default_locale' => 'ar',
        ]);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $client = Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'Nakhla Trading',
            'email' => 'client@nakhla.test',
        ]);

        $documentRequest = DocumentRequest::factory()->active()->create(array_merge([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'VAT documents',
            'message' => 'Please send the documents before the deadline.',
            'locale' => 'en',
            'due_date' => now()->addDays(7)->toDateString(),
        ], $attributes));

        $link = PortalLink::factory()->create([
            'request_id' => $documentRequest->id,
            'expires_at' => now()->addDays(20),
        ]);

        return [$documentRequest, $link, $owner];
    }

    private function assertSecurityHeaders($response): void
    {
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $response->assertHeader('Referrer-Policy', 'no-referrer');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_valid_token_renders_the_portal_without_login_and_exposes_office_branding(): void
    {
        $office = Office::factory()->create([
            'name' => 'Awraq Accounting',
            'default_locale' => 'ar',
            'brand_color' => '#123456',
        ]);
        $client = Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'Nakhla Trading',
            'email' => 'client@nakhla.test',
        ]);
        $documentRequest = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'VAT documents',
            'message' => 'Please send the documents before the deadline.',
            'locale' => 'en',
            'due_date' => now()->addDays(7)->toDateString(),
        ]);
        $link = PortalLink::factory()->create([
            'request_id' => $documentRequest->id,
            'expires_at' => now()->addDays(20),
        ]);

        RequestItem::factory()->ofType(ItemType::Text)->create([
            'request_id' => $documentRequest->id,
            'title' => 'Tax number',
            'required' => true,
            'sort_order' => 0,
        ]);
        RequestItem::factory()->ofType(ItemType::File)->optional()->create([
            'request_id' => $documentRequest->id,
            'title' => 'Commercial registration',
            'sort_order' => 1,
        ]);

        $response = $this->get('/p/'.$link->plainToken());

        $response->assertOk();
        $this->assertGuest();
        $this->assertSecurityHeaders($response);

        $response->assertSee('<html lang="en" dir="ltr">', false);
        $response->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        $response->assertSee('VAT documents');
        $response->assertSee('Awraq Accounting');
        $response->assertSee('Nakhla Trading');
        $response->assertSee(__('app.portal.hello', ['name' => 'Nakhla Trading'], 'en'));
        $response->assertSee(__('app.portal.requested_by', ['office' => 'Awraq Accounting'], 'en'));
        $response->assertSee(__('app.portal.message_from_office', locale: 'en'));
        $response->assertSee('Please send the documents before the deadline.');
        $response->assertSee(__('app.portal.checklist', locale: 'en'));
        $response->assertSee('Tax number');
        $response->assertSee('Commercial registration');
        $response->assertSee(__('app.portal.privacy_title', locale: 'en'));
        $response->assertSee(__('app.portal.powered_by', locale: 'en'));
        $response->assertSee('#123456');
        // No login or app links are exposed on the portal.
        $response->assertDontSee(route('login'), false);
        $response->assertDontSee(route('app.dashboard'), false);
    }

    public function test_unknown_token_returns_404_unavailable_page_with_security_headers(): void
    {
        $response = $this->get('/p/'.str_repeat('x', 64));

        $response->assertNotFound();
        $this->assertSecurityHeaders($response);
        $response->assertSee(__('app.portal.unavailable.title', locale: 'ar'));
        $response->assertSee(__('app.portal.unavailable.contact', locale: 'ar'));
    }

    public function test_expired_link_shows_the_expired_page_with_410(): void
    {
        [$documentRequest, $link] = $this->makePortal();
        $link->forceFill(['expires_at' => now()->subMinute()])->save();

        $response = $this->get(route('portal.show', ['token' => $link->plainToken()]));

        $response->assertStatus(410);
        $this->assertSecurityHeaders($response);
        $response->assertSee(__('app.portal.unavailable.expired_title', locale: 'en'));
        $response->assertSee(__('app.portal.unavailable.expired_body', locale: 'en'));
        $response->assertDontSee($documentRequest->title);
    }

    public function test_revoked_link_shows_the_revoked_page_with_410(): void
    {
        // A revoked link wins over expiry when both apply.
        [$documentRequest, $link] = $this->makePortal();
        $link->forceFill(['expires_at' => now()->subMinute(), 'revoked_at' => now()])->save();

        $response = $this->get(route('portal.show', ['token' => $link->plainToken()]));

        $response->assertStatus(410);
        $this->assertSecurityHeaders($response);
        $response->assertSee(__('app.portal.unavailable.revoked_title', locale: 'en'));
        $response->assertSee(__('app.portal.unavailable.revoked_body', locale: 'en'));
        $response->assertDontSee($documentRequest->title);
    }

    public function test_links_for_requests_that_are_not_open_are_unavailable(): void
    {
        foreach ([RequestStatus::Draft, RequestStatus::Archived, RequestStatus::Cancelled] as $status) {
            [, $link] = $this->makePortal(['status' => $status]);

            $response = $this->get(route('portal.show', ['token' => $link->plainToken()]));

            $response->assertStatus(410);
            $this->assertSecurityHeaders($response);
            $response->assertSee(__('app.portal.unavailable.unavailable_title', locale: 'en'));
            $response->assertSee(__('app.portal.unavailable.unavailable_body', locale: 'en'));
        }
    }

    public function test_completed_request_shows_the_confirmation_screen_with_a_read_only_summary(): void
    {
        $office = Office::factory()->create(['name' => 'Awraq Accounting', 'default_locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id, 'name' => 'Nakhla Trading']);
        $documentRequest = DocumentRequest::factory()->completed()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'VAT documents',
            'locale' => 'en',
        ]);
        $link = PortalLink::factory()->create(['request_id' => $documentRequest->id]);

        RequestItem::factory()->ofType(ItemType::Text)->create([
            'request_id' => $documentRequest->id,
            'title' => 'Tax number',
            'response_value' => '300012345600003',
            'answered_at' => now(),
            'sort_order' => 0,
        ]);

        $fileItem = RequestItem::factory()->ofType(ItemType::File)->create([
            'request_id' => $documentRequest->id,
            'title' => 'Commercial registration',
            'sort_order' => 1,
        ]);

        $path = 'offices/'.$office->id.'/requests/'.$documentRequest->id.'/items/'.$fileItem->id.'/cr.pdf';
        Storage::disk(config('portal.disk', 'local'))->put($path, 'PDF-CONTENT');

        $file = DocumentFile::factory()->create([
            'office_id' => $office->id,
            'request_id' => $documentRequest->id,
            'request_item_id' => $fileItem->id,
            'original_name' => 'cr.pdf',
            'path' => $path,
            'disk' => config('portal.disk', 'local'),
            'mime' => 'application/pdf',
            'size' => 11,
        ]);

        $response = $this->get(route('portal.show', ['token' => $link->plainToken()]));

        $response->assertOk();
        $this->assertSecurityHeaders($response);
        $response->assertSee(__('app.portal.submitted_title', locale: 'en'));
        $response->assertSee(__('app.portal.submitted_body', ['office' => 'Awraq Accounting'], 'en'));
        $response->assertSee(__('app.portal.submitted_summary', locale: 'en'));
        $response->assertSee('Tax number');
        $response->assertSee('300012345600003');
        $response->assertSee('cr.pdf');
        $response->assertSee(route('portal.files.download', ['token' => $link->plainToken(), 'file' => $file->id]), false);

        // Completed requests are read-only: no checklist inputs, no submit button, no view logging.
        $response->assertDontSee(__('app.portal.choose_files', locale: 'en'));
        $response->assertDontSee(__('app.portal.submit', locale: 'en'));
        $this->assertSame(0, ActivityLog::withoutGlobalScope('office')
            ->where('request_id', $documentRequest->id)
            ->where('event', ActivityEvent::RequestViewed->value)
            ->count());
    }

    public function test_language_switch_is_persisted_per_link_and_defaults_to_the_request_locale(): void
    {
        [$documentRequest, $link] = $this->makePortal(['locale' => 'ar']);

        // Request locale is Arabic even though the office default_locale is Arabic too.
        $arabic = $this->get(route('portal.show', ['token' => $link->plainToken()]));
        $arabic->assertOk();
        $arabic->assertSee('<html lang="ar" dir="rtl">', false);
        $arabic->assertSee(__('app.portal.checklist', locale: 'ar'));
        $arabic->assertSee('?lang=ar', false);
        $arabic->assertSee('?lang=en', false);

        // Switch to English: the page renders LTR and the choice is remembered.
        $english = $this->get(route('portal.show', ['token' => $link->plainToken(), 'lang' => 'en']));
        $english->assertOk();
        $english->assertSee('<html lang="en" dir="ltr">', false);
        $english->assertSee(__('app.portal.checklist', locale: 'en'));
        $english->assertSee(__('app.portal.hello', ['name' => 'Nakhla Trading'], 'en'));
        $this->assertSame('en', session('portal.locale.'.$link->id));

        // Reloading without ?lang keeps the remembered language for this link.
        $reloaded = $this->get(route('portal.show', ['token' => $link->plainToken()]));
        $reloaded->assertOk();
        $reloaded->assertSee('<html lang="en" dir="ltr">', false);

        // Another link in the same session falls back to its own request locale.
        [, $secondLink] = $this->makePortal(['locale' => 'ar'], 'Second Office');
        $second = $this->get(route('portal.show', ['token' => $secondLink->plainToken()]));
        $second->assertOk();
        $second->assertSee('<html lang="ar" dir="rtl">', false);
    }

    public function test_locale_falls_back_to_the_office_default_when_the_request_locale_is_unknown(): void
    {
        $office = Office::factory()->create(['name' => 'Awraq Accounting', 'default_locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id, 'name' => 'Nakhla Trading']);
        $documentRequest = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'VAT documents',
            'locale' => 'fr',
        ]);
        $link = PortalLink::factory()->create(['request_id' => $documentRequest->id]);

        $response = $this->get(route('portal.show', ['token' => $link->plainToken()]));

        $response->assertOk();
        $response->assertSee('<html lang="en" dir="ltr">', false);
    }

    public function test_first_visit_touches_the_link_logs_viewed_and_queues_one_office_notification_per_session(): void
    {
        [$documentRequest, $link, $owner] = $this->makePortal(['locale' => 'en']);
        $token = $link->plainToken();

        $this->assertNull($link->last_accessed_at);

        $first = $this->get(route('portal.show', ['token' => $token]));
        $first->assertOk();

        $this->assertNotNull($link->fresh()->last_accessed_at);

        $logs = ActivityLog::withoutGlobalScope('office')
            ->where('request_id', $documentRequest->id)
            ->where('event', ActivityEvent::RequestViewed->value)
            ->get();

        $this->assertCount(1, $logs);
        $this->assertSame('client', $logs[0]->actor_type);
        $this->assertNull($logs[0]->actor_id);
        $this->assertTrue($logs[0]->properties['portal']);

        // The logged breadcrumb must never include the plain token.
        $this->assertStringNotContainsString($token, json_encode($logs[0]->properties));

        Mail::assertQueued(OfficeActivityMail::class, function (OfficeActivityMail $mail) use ($owner) {
            return $mail->hasTo($owner->email) && $mail->activity === 'viewed';
        });

        // Reloading in the same session does not log or notify again.
        $this->get(route('portal.show', ['token' => $token]))->assertOk();

        $this->assertSame(1, ActivityLog::withoutGlobalScope('office')
            ->where('request_id', $documentRequest->id)
            ->where('event', ActivityEvent::RequestViewed->value)
            ->count());
        Mail::assertQueued(OfficeActivityMail::class, 1);
    }

    public function test_signed_in_member_of_another_office_can_open_the_portal_without_tenant_scope_leaks(): void
    {
        [$documentRequest, $link] = $this->makePortal(['locale' => 'en']);

        RequestItem::factory()->ofType(ItemType::Text)->create([
            'request_id' => $documentRequest->id,
            'title' => 'Tax number',
            'required' => true,
            'response_value' => '300012345600003',
            'answered_at' => now(),
            'sort_order' => 0,
        ]);
        RequestItem::factory()->ofType(ItemType::Text)->optional()->create([
            'request_id' => $documentRequest->id,
            'title' => 'Extra notes',
            'sort_order' => 1,
        ]);

        $otherOffice = Office::factory()->create(['name' => 'Other Office LLC', 'default_locale' => 'en']);
        $otherOwner = User::factory()->ownerOf($otherOffice)->create(['locale' => 'en']);

        $response = $this->actingAs($otherOwner)->get(route('portal.show', ['token' => $link->plainToken()]));

        $response->assertOk();
        $response->assertSee('VAT documents');
        $response->assertSee('Awraq Accounting');
        // The client greeting comes from the unscoped client relation.
        $response->assertSee(__('app.portal.hello', ['name' => 'Nakhla Trading'], 'en'));
        $response->assertSee('Tax number');
        $response->assertSee('Extra notes');
        $response->assertDontSee('Other Office LLC');
    }

    public function test_sixtieth_portal_request_is_allowed_and_the_next_is_rate_limited(): void
    {
        [$documentRequest, $link] = $this->makePortal(['locale' => 'en']);
        $url = route('portal.show', ['token' => $link->plainToken()]);

        for ($i = 0; $i < 60; $i++) {
            $this->get($url)->assertOk();
        }

        $limited = $this->get($url);

        $limited->assertStatus(429);
        $this->assertSecurityHeaders($limited);
        $limited->assertHeader('Retry-After');
        $limited->assertSee(__('app.portal.unavailable.rate_limited_title', locale: 'en'));
        $limited->assertSee(__('app.portal.unavailable.rate_limited_body', locale: 'en'));

        // JSON clients get a machine-readable message.
        $json = $this->getJson($url);
        $json->assertStatus(429);
        $json->assertJsonPath('message', __('app.portal.errors.rate_limited', locale: 'en'));
    }

    public function test_portal_rate_limiters_are_configured_with_the_documented_limits(): void
    {
        $portal = RateLimiter::limiter('portal')(HttpRequest::create('/p/token', 'GET'));
        $this->assertSame(60, $portal->maxAttempts);

        $uploads = RateLimiter::limiter('portal-uploads')(HttpRequest::create('/livewire/upload-file', 'POST'));
        $this->assertSame(20, $uploads->maxAttempts);
    }

    public function test_token_scoped_file_download_streams_the_file_with_headers_logs_activity_and_ignores_foreign_files(): void
    {
        [$documentRequest, $link, $owner] = $this->makePortal(['locale' => 'en']);
        $token = $link->plainToken();

        $item = RequestItem::factory()->ofType(ItemType::File)->create([
            'request_id' => $documentRequest->id,
            'title' => 'Commercial registration',
        ]);

        $path = 'offices/'.$documentRequest->office_id.'/requests/'.$documentRequest->id.'/items/'.$item->id.'/cr.pdf';
        Storage::disk(config('portal.disk', 'local'))->put($path, 'PDF-CONTENT');

        $file = DocumentFile::factory()->create([
            'office_id' => $documentRequest->office_id,
            'request_id' => $documentRequest->id,
            'request_item_id' => $item->id,
            'original_name' => 'cr.pdf',
            'path' => $path,
            'disk' => config('portal.disk', 'local'),
            'mime' => 'application/pdf',
            'size' => 11,
        ]);

        // A file belonging to a different request (another office) must not be reachable with this token.
        [, $foreignLink] = $this->makePortal(['locale' => 'en'], 'Other Office LLC');
        $foreignFile = DocumentFile::factory()->create([
            'office_id' => $foreignLink->request->office_id,
            'request_id' => $foreignLink->request_id,
            'request_item_id' => RequestItem::factory()->ofType(ItemType::File)->create([
                'request_id' => $foreignLink->request_id,
                'title' => 'Foreign item',
            ])->id,
            'original_name' => 'secret.pdf',
            'path' => 'offices/foreign/secret.pdf',
            'disk' => config('portal.disk', 'local'),
        ]);

        // A file from the same office but a different request is also out of scope for this token.
        $siblingRequest = DocumentRequest::factory()->active()->create([
            'office_id' => $documentRequest->office_id,
            'client_id' => $documentRequest->client_id,
            'title' => 'Sibling request',
            'locale' => 'en',
        ]);
        $siblingFile = DocumentFile::factory()->create([
            'office_id' => $documentRequest->office_id,
            'request_id' => $siblingRequest->id,
            'request_item_id' => RequestItem::factory()->ofType(ItemType::File)->create([
                'request_id' => $siblingRequest->id,
                'title' => 'Sibling item',
            ])->id,
            'original_name' => 'sibling.pdf',
            'path' => 'offices/sibling/sibling.pdf',
            'disk' => config('portal.disk', 'local'),
        ]);

        $this->get(route('portal.files.download', ['token' => $token, 'file' => $foreignFile->id]))->assertNotFound();
        $this->get(route('portal.files.download', ['token' => $token, 'file' => $siblingFile->id]))->assertNotFound();
        $this->get(route('portal.files.download', ['token' => $token, 'file' => 'not-a-number']))->assertNotFound();

        $this->assertSame(0, ActivityLog::withoutGlobalScope('office')
            ->where('event', ActivityEvent::FileDownloaded->value)
            ->count());

        $response = $this->get(route('portal.files.download', ['token' => $token, 'file' => $file->id]));

        $response->assertOk();
        $this->assertSecurityHeaders($response);
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('cr.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('PDF-CONTENT', $response->streamedContent());

        $log = ActivityLog::withoutGlobalScope('office')
            ->where('request_id', $documentRequest->id)
            ->where('event', ActivityEvent::FileDownloaded->value)
            ->firstOrFail();

        $this->assertSame($documentRequest->office_id, $log->office_id);
        $this->assertSame('client', $log->actor_type);
        $this->assertNull($log->actor_id);
        $this->assertSame($file->id, $log->properties['file_id']);
        $this->assertTrue($log->properties['portal']);
        $this->assertStringNotContainsString($token, json_encode($log->properties));

        // A missing file on disk returns 404 (after the row lookup) and is not logged as downloaded.
        Storage::disk(config('portal.disk', 'local'))->delete($path);
        $this->get(route('portal.files.download', ['token' => $token, 'file' => $file->id]))->assertNotFound();

        $this->assertSame(1, ActivityLog::withoutGlobalScope('office')
            ->where('event', ActivityEvent::FileDownloaded->value)
            ->count());
        $this->assertNotNull($owner);
    }

    public function test_files_can_still_be_downloaded_after_submission_but_not_through_an_expired_or_revoked_link(): void
    {
        [$documentRequest, $link] = $this->makePortal(['locale' => 'en']);
        $token = $link->plainToken();

        $item = RequestItem::factory()->ofType(ItemType::File)->create([
            'request_id' => $documentRequest->id,
            'title' => 'Commercial registration',
        ]);

        $path = 'offices/'.$documentRequest->office_id.'/requests/'.$documentRequest->id.'/items/'.$item->id.'/cr.pdf';
        Storage::disk(config('portal.disk', 'local'))->put($path, 'PDF-CONTENT');

        $file = DocumentFile::factory()->create([
            'office_id' => $documentRequest->office_id,
            'request_id' => $documentRequest->id,
            'request_item_id' => $item->id,
            'original_name' => 'cr.pdf',
            'path' => $path,
            'disk' => config('portal.disk', 'local'),
            'mime' => 'application/pdf',
            'size' => 11,
        ]);

        $documentRequest->update([
            'status' => RequestStatus::Completed,
            'completed_at' => now(),
        ]);

        $this->get(route('portal.files.download', ['token' => $token, 'file' => $file->id]))->assertOk();

        $link->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->get(route('portal.files.download', ['token' => $token, 'file' => $file->id]))->assertStatus(410);

        $link->forceFill(['expires_at' => now()->addDay(), 'revoked_at' => now()])->save();
        $this->get(route('portal.files.download', ['token' => $token, 'file' => $file->id]))->assertStatus(410);

        // Only the single successful download was logged.
        $this->assertSame(1, ActivityLog::withoutGlobalScope('office')
            ->where('event', ActivityEvent::FileDownloaded->value)
            ->count());
    }
}
