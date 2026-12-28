<?php

namespace Tests\Feature;

use App\Enums\ReminderStatus;
use App\Enums\RequestStatus;
use App\Mail\OfficeActivityMail;
use App\Mail\RequestInvitationMail;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\DocumentFile;
use App\Models\DocumentRequest;
use App\Models\Office;
use App\Models\PortalLink;
use App\Models\Reminder;
use App\Models\Template;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoOfficeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    private string $disk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disk = (string) config('portal.disk', 'local');
        Storage::fake($this->disk);
        Mail::fake();
    }

    public function test_database_seeder_builds_a_realistic_demo_office(): void
    {
        $this->seed(DatabaseSeeder::class);

        $office = Office::query()->where('slug', 'noor-accounting')->firstOrFail();

        $this->assertSame(1, Office::query()->count());
        $this->assertSame('sa', $office->country);
        $this->assertSame('ar', $office->default_locale);
        $this->assertTrue($office->isOnTrial());
        $this->assertFalse($office->isReadOnly());

        $owner = User::query()->where('email', DemoOfficeSeeder::OWNER_EMAIL)->firstOrFail();
        $member = User::query()->where('email', 'member@awraq.test')->firstOrFail();

        $this->assertSame(2, User::query()->count());
        $this->assertSame($office->id, $owner->office_id);
        $this->assertSame($office->id, $member->office_id);
        $this->assertTrue($owner->isOwner());
        $this->assertFalse($member->isOwner());
        $this->assertTrue(Hash::check(DemoOfficeSeeder::OWNER_PASSWORD, $owner->password));
        $this->assertTrue(Hash::check('password', $member->password));

        // Clients: 6, all using the reserved .test domain so demo mail can never reach a real person.
        $clients = Client::withoutGlobalScope('office')->where('office_id', $office->id)->get();
        $this->assertCount(6, $clients);
        $this->assertTrue($clients->every(fn (Client $client) => str_ends_with((string) $client->email, '@demo.awraq.test')));

        // Templates: 12 system + 1 office-owned copy.
        $this->assertSame(12, Template::query()->where('is_system', true)->count());
        $ownTemplates = Template::query()->where('office_id', $office->id)->get();
        $this->assertCount(1, $ownTemplates);
        $this->assertFalse($ownTemplates->first()->is_system);
        $this->assertGreaterThanOrEqual(5, $ownTemplates->first()->items()->count());

        // Requests: 1 draft, 3 active, 1 completed.
        $requests = DocumentRequest::withoutGlobalScope('office')
            ->where('office_id', $office->id)
            ->with(['items', 'portalLinks', 'reminders'])
            ->get();

        $this->assertCount(5, $requests);
        $this->assertSame(1, $requests->where('status', RequestStatus::Draft)->count());
        $this->assertSame(3, $requests->where('status', RequestStatus::Active)->count());
        $this->assertSame(1, $requests->where('status', RequestStatus::Completed)->count());

        $active = $requests->where('status', RequestStatus::Active)->values();
        $draft = $requests->firstWhere('status', RequestStatus::Draft);
        $completed = $requests->firstWhere('status', RequestStatus::Completed);

        $this->assertNotNull($completed->completed_at);
        $this->assertNull($draft->completed_at);
        $this->assertSame(0, $draft->portalLinks->count());

        foreach ($active as $request) {
            $link = $request->activePortalLink();
            $this->assertNotNull($link, "Active request {$request->title} must have an active portal link.");
            $this->assertTrue($link->isActive());
        }

        // One active request is overdue (due date in the past) and has nothing uploaded yet.
        $overdue = $active->first(fn (DocumentRequest $request) => $request->due_date?->isPast() === true);
        $this->assertNotNull($overdue);
        $this->assertSame(0, DocumentFile::withoutGlobalScope('office')->where('request_id', $overdue->id)->count());

        // The partially completed request has 2 of its required file items uploaded.
        $partial = $active->first(fn (DocumentRequest $request) => DocumentFile::withoutGlobalScope('office')->where('request_id', $request->id)->exists());
        $this->assertNotNull($partial);
        $this->assertSame(2, DocumentFile::withoutGlobalScope('office')->where('request_id', $partial->id)->count());
        $this->assertGreaterThan(0, $partial->progressPercent());
        $this->assertLessThan(100, $partial->progressPercent());

        // Completed request: every required item is answered (files on disk or checkbox/text answers).
        $this->assertSame(100, $completed->progressPercent());
        $this->assertTrue($completed->reminders->every(fn (Reminder $reminder) => $reminder->status !== ReminderStatus::Pending));

        // Storage: demo files live on the private disk under the office/request/item convention.
        $files = DocumentFile::withoutGlobalScope('office')->where('office_id', $office->id)->get();
        $this->assertGreaterThanOrEqual(2, $files->count());

        foreach ($files as $file) {
            $this->assertSame($this->disk, $file->disk);
            $this->assertSame('application/pdf', $file->mime);
            $this->assertStringStartsWith("offices/{$office->id}/requests/{$file->request_id}/items/{$file->request_item_id}/", $file->path);
            Storage::disk($this->disk)->assertExists($file->path);
            $this->assertStringStartsWith('%PDF-1.4', (string) Storage::disk($this->disk)->get($file->path));
        }

        // Automatic reminders were scheduled for the active requests.
        $this->assertGreaterThan(0, Reminder::query()->where('status', ReminderStatus::Pending->value)->count());

        // Activity trail is populated (sent, uploaded, completed, ...).
        $this->assertGreaterThan(0, ActivityLog::withoutGlobalScope('office')->where('office_id', $office->id)->count());
        $this->assertSame(4, ActivityLog::withoutGlobalScope('office')->where('office_id', $office->id)->where('event', 'request.sent')->count());

        // The seeder fakes the mailer, so the real mail flow is never touched:
        // 4 active invitations + 1 submission notification are only recorded in memory.
        Mail::assertQueued(RequestInvitationMail::class, 4);
        Mail::assertQueued(OfficeActivityMail::class, 1);
        Mail::assertNothingSent();
    }

    public function test_demo_seeder_is_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);

        $counts = [
            'offices' => Office::query()->count(),
            'users' => User::query()->count(),
            'clients' => Client::withoutGlobalScope('office')->count(),
            'requests' => DocumentRequest::withoutGlobalScope('office')->count(),
            'files' => DocumentFile::withoutGlobalScope('office')->count(),
            'templates' => Template::query()->count(),
            'portal_links' => PortalLink::query()->count(),
            'reminders' => Reminder::query()->count(),
            'activity_logs' => ActivityLog::withoutGlobalScope('office')->count(),
        ];

        $this->seed(DatabaseSeeder::class);
        $this->seed(DemoOfficeSeeder::class);

        $this->assertSame($counts['offices'], Office::query()->count());
        $this->assertSame($counts['users'], User::query()->count());
        $this->assertSame($counts['clients'], Client::withoutGlobalScope('office')->count());
        $this->assertSame($counts['requests'], DocumentRequest::withoutGlobalScope('office')->count());
        $this->assertSame($counts['files'], DocumentFile::withoutGlobalScope('office')->count());
        $this->assertSame($counts['templates'], Template::query()->count());
        $this->assertSame($counts['portal_links'], PortalLink::query()->count());
        $this->assertSame($counts['reminders'], Reminder::query()->count());
        $this->assertSame($counts['activity_logs'], ActivityLog::withoutGlobalScope('office')->count());
    }

    public function test_demo_owner_can_browse_the_seeded_app_pages_and_portal_link(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::query()->where('email', DemoOfficeSeeder::OWNER_EMAIL)->firstOrFail();

        $activeRequest = DocumentRequest::withoutGlobalScope('office')
            ->where('office_id', $owner->office_id)
            ->where('status', RequestStatus::Active)
            ->whereNotNull('due_date')
            ->orderByDesc('due_date')
            ->firstOrFail();

        $partialRequest = DocumentRequest::withoutGlobalScope('office')
            ->where('office_id', $owner->office_id)
            ->whereHas('files')
            ->firstOrFail();

        $this->actingAs($owner)->get(route('app.dashboard'))->assertOk();
        $this->actingAs($owner)->get(route('app.clients.index'))->assertOk()->assertSee('خالد العتيبي');
        $this->actingAs($owner)->get(route('app.requests.index'))->assertOk()->assertSee($partialRequest->title);
        $this->actingAs($owner)->get(route('app.requests.show', $partialRequest))->assertOk()->assertSee($partialRequest->title);
        $this->actingAs($owner)->get(route('app.templates.index'))->assertOk()->assertSee(__('app.templates.copy_suffix', locale: 'ar'));
        $this->actingAs($owner)->get(route('app.billing.index'))->assertOk()->assertSee(__('app.billing.status_trial', locale: 'ar'));

        $link = $activeRequest->activePortalLink();
        $this->assertNotNull($link);

        // The portal link works without logging in.
        auth()->logout();
        $this->get($link->url())->assertOk()->assertSee($activeRequest->title);
    }
}
