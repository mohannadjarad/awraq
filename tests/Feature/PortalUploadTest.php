<?php

namespace Tests\Feature;

use App\Enums\ActivityEvent;
use App\Enums\ItemType;
use App\Enums\RequestStatus;
use App\Livewire\Portal\Checklist;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PortalUploadTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    private const PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('portal.disk', 'local'));
        Storage::fake('public');
        Mail::fake();
    }

    /**
     * Livewire's message assertion truncates anything after a colon, so the
     * file-type message (which embeds the allowed extensions) is checked directly.
     */
    private function assertUploadError($component, string $key, string $message): void
    {
        $component->assertHasErrors([$key]);
        $this->assertContains($message, (array) $component->errors()->get($key));
        $component->assertSee($message);
    }

    /**
     * @param  array<string, mixed>  $itemOverrides
     * @param  array<string, mixed>  $officeOverrides
     * @return array{0: Office, 1: User, 2: DocumentRequest, 3: PortalLink, 4: RequestItem}
     */
    private function makeUploadPortal(array $itemOverrides = [], array $officeOverrides = []): array
    {
        $office = Office::factory()->create(array_merge([
            'name' => 'Awraq Accounting',
            'default_locale' => 'ar',
        ], $officeOverrides));

        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $client = Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'Nakhla Trading',
            'email' => 'client@nakhla.test',
        ]);

        $documentRequest = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'VAT documents',
            'locale' => 'en',
        ]);

        $link = PortalLink::factory()->create([
            'request_id' => $documentRequest->id,
            'expires_at' => now()->addDays(20),
        ]);

        $item = RequestItem::factory()->ofType(ItemType::File)->create(array_merge([
            'request_id' => $documentRequest->id,
            'title' => 'Commercial registration',
            'required' => true,
            'accepted_types' => ['pdf', 'png'],
            'max_files' => 2,
            'sort_order' => 0,
        ], $itemOverrides));

        return [$office, $owner, $documentRequest, $link, $item];
    }

    private function pdf(string $name = 'cr.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::PDF);
    }

    public function test_client_can_upload_a_pdf_which_is_stored_privately_logged_and_notified(): void
    {
        [$office, $owner, $documentRequest, $link, $item] = $this->makeUploadPortal();
        $token = $link->plainToken();

        $component = Livewire::test(Checklist::class, ['token' => $token, 'locale' => 'en'])
            ->set('uploads.'.$item->id, [$this->pdf('cr.pdf')]);

        $component->assertHasNoErrors();
        $component->assertSet('uploads.'.$item->id, []);
        $component->assertSee(__('app.portal.upload_success', locale: 'en'));
        $component->assertSee(__('app.portal.uploaded_files', locale: 'en'));
        $component->assertSee('cr.pdf');
        $component->assertSee(__('app.portal.items_progress', ['done' => 1, 'total' => 1], 'en'));

        $file = DocumentFile::withoutGlobalScope('office')->where('request_id', $documentRequest->id)->sole();

        $this->assertSame($office->id, $file->office_id);
        $this->assertSame($documentRequest->id, $file->request_id);
        $this->assertSame($item->id, $file->request_item_id);
        $this->assertSame('cr.pdf', $file->original_name);
        $this->assertSame('application/pdf', $file->mime);
        $this->assertSame(strlen(self::PDF), $file->size);
        $this->assertSame(hash('sha256', self::PDF), $file->checksum);
        $this->assertSame('clean', $file->scan_status);
        $this->assertSame(config('portal.disk', 'local'), $file->disk);
        $this->assertNotNull($file->uploaded_at);

        $this->assertMatchesRegularExpression(
            '#^offices/'.$office->id.'/requests/'.$documentRequest->id.'/items/'.$item->id.'/[0-9a-f-]{36}\.pdf$#',
            $file->path,
        );

        $disk = Storage::disk(config('portal.disk', 'local'));
        $disk->assertExists($file->path);
        $this->assertSame(self::PDF, $disk->get($file->path));
        // Nothing is ever written to the public disk.
        Storage::disk('public')->assertDirectoryEmpty('/');

        $this->assertNotNull($item->fresh()->answered_at);

        $log = ActivityLog::withoutGlobalScope('office')
            ->where('request_id', $documentRequest->id)
            ->where('event', ActivityEvent::ItemFileUploaded->value)
            ->sole();

        $this->assertSame($office->id, $log->office_id);
        $this->assertSame('client', $log->actor_type);
        $this->assertNull($log->actor_id);
        $this->assertSame($file->id, $log->properties['file_id']);
        $this->assertSame($item->id, $log->properties['item_id']);
        $this->assertSame('cr.pdf', $log->properties['name']);
        $this->assertStringNotContainsString($token, json_encode($log->properties));
        $this->assertStringNotContainsString(self::PDF, json_encode($log->properties));
        $this->assertStringNotContainsString($file->path, json_encode($log->properties));

        Mail::assertQueued(OfficeActivityMail::class, function (OfficeActivityMail $mail) use ($owner) {
            return $mail->hasTo($owner->email) && $mail->activity === 'uploaded';
        });
    }

    public function test_disallowed_extensions_and_mismatched_content_are_rejected(): void
    {
        [$office, $owner, $documentRequest, $link, $item] = $this->makeUploadPortal();
        $expected = __('app.portal.errors.file_type', ['types' => 'pdf, png'], 'en');

        $component = Livewire::test(Checklist::class, ['token' => $link->plainToken(), 'locale' => 'en'])
            ->set('uploads.'.$item->id, [UploadedFile::fake()->createWithContent('virus.exe', 'MZ fake executable')]);

        $this->assertUploadError($component, 'upload.'.$item->id, $expected);
        $component->assertSee($expected);
        $component->assertSet('uploads.'.$item->id, []);

        // A PHP script renamed to .pdf must not pass the content check.
        $component->set('uploads.'.$item->id, [UploadedFile::fake()->createWithContent('invoice.pdf', '<?php echo "not a pdf";')]);
        $this->assertUploadError($component, 'upload.'.$item->id, $expected);

        // A PNG renamed to .pdf is detected from its contents.
        $component->set('uploads.'.$item->id, [UploadedFile::fake()->createWithContent('photo.pdf', base64_decode(self::PNG_BASE64))]);
        $this->assertUploadError($component, 'upload.'.$item->id, $expected);

        $this->assertSame(0, DocumentFile::withoutGlobalScope('office')->count());
        $this->assertSame(0, ActivityLog::withoutGlobalScope('office')->count());
        Mail::assertNothingQueued();
    }

    public function test_files_over_the_size_limit_are_rejected(): void
    {
        [$office, $owner, $documentRequest, $link, $item] = $this->makeUploadPortal();
        $maxKb = (int) config('portal.max_upload_kb', 25600);
        $expected = __('app.portal.errors.file_too_large', ['mb' => '25'], 'en');

        $component = Livewire::test(Checklist::class, ['token' => $link->plainToken(), 'locale' => 'en'])
            ->set('uploads.'.$item->id, [UploadedFile::fake()->create('huge.pdf', $maxKb + 1, 'application/pdf')]);

        $this->assertUploadError($component, 'upload.'.$item->id, $expected);
        $component->assertSee($expected);
        $this->assertSame(0, DocumentFile::withoutGlobalScope('office')->count());
        Mail::assertNothingQueued();
    }

    public function test_file_count_is_limited_per_item_and_capped_by_the_portal_maximum(): void
    {
        [$office, $owner, $documentRequest, $link, $item] = $this->makeUploadPortal(['max_files' => 2]);

        $component = Livewire::test(Checklist::class, ['token' => $link->plainToken(), 'locale' => 'en'])
            ->set('uploads.'.$item->id, [$this->pdf('a.pdf'), $this->pdf('b.pdf')]);

        $component->assertHasNoErrors();
        $this->assertSame(2, DocumentFile::withoutGlobalScope('office')->where('request_id', $documentRequest->id)->count());

        $component->set('uploads.'.$item->id, [$this->pdf('c.pdf')]);

        $component->assertHasErrors([
            'upload.'.$item->id => __('app.portal.errors.too_many_files', ['max' => 2], 'en'),
        ]);
        $component->assertSee(__('app.portal.errors.too_many_files', ['max' => 2], 'en'));
        $this->assertSame(2, DocumentFile::withoutGlobalScope('office')->where('request_id', $documentRequest->id)->count());
        Mail::assertQueued(OfficeActivityMail::class, 1);

        // An item limit above the portal-wide maximum is capped by config.
        $generous = RequestItem::factory()->ofType(ItemType::File)->create([
            'request_id' => $documentRequest->id,
            'title' => 'More documents',
            'max_files' => 50,
            'sort_order' => 1,
        ]);

        $this->assertSame(
            (int) config('portal.max_files_per_item', 10),
            $generous->maxFilesLimit(),
        );
    }

    public function test_batch_upload_reports_successes_and_failures_together(): void
    {
        [$office, $owner, $documentRequest, $link, $item] = $this->makeUploadPortal();
        $expected = __('app.portal.errors.file_type', ['types' => 'pdf, png'], 'en');

        $component = Livewire::test(Checklist::class, ['token' => $link->plainToken(), 'locale' => 'en'])
            ->set('uploads.'.$item->id, [
                $this->pdf('valid.pdf'),
                UploadedFile::fake()->createWithContent('broken.pdf', 'just plain text'),
            ]);

        $this->assertUploadError($component, 'upload.'.$item->id, $expected);
        $component->assertSee(__('app.portal.upload_success', locale: 'en'));
        $component->assertSet('uploads.'.$item->id, []);

        $this->assertSame(1, DocumentFile::withoutGlobalScope('office')->count());
        $this->assertSame('valid.pdf', DocumentFile::withoutGlobalScope('office')->sole()->original_name);
        Mail::assertQueued(OfficeActivityMail::class, 1);
    }

    public function test_upload_is_blocked_when_the_office_storage_limit_is_reached(): void
    {
        [$office, $owner, $documentRequest, $link, $item] = $this->makeUploadPortal([], [
            'plan' => 'starter',
            'trial_ends_at' => now()->subDays(30),
        ]);

        $otherRequest = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $documentRequest->client_id,
            'title' => 'Older request',
            'locale' => 'en',
        ]);

        $placeholder = RequestItem::factory()->ofType(ItemType::File)->create([
            'request_id' => $otherRequest->id,
            'title' => 'Archive',
        ]);

        // A previous request has already filled the Starter plan's 5 GB quota.
        DocumentFile::factory()->create([
            'office_id' => $office->id,
            'request_id' => $otherRequest->id,
            'request_item_id' => $placeholder->id,
            'original_name' => 'archive.zip',
            'path' => 'offices/'.$office->id.'/archive.zip',
            'size' => 5120 * 1048576,
        ]);

        $component = Livewire::test(Checklist::class, ['token' => $link->plainToken(), 'locale' => 'en'])
            ->set('uploads.'.$item->id, [$this->pdf('cr.pdf')]);

        $component->assertHasErrors([
            'upload.'.$item->id => __('app.portal.errors.storage_limit', locale: 'en'),
        ]);
        $component->assertSee(__('app.portal.errors.storage_limit', locale: 'en'));

        $this->assertSame(1, DocumentFile::withoutGlobalScope('office')->count());
        $this->assertSame(0, DocumentFile::withoutGlobalScope('office')->where('request_id', $documentRequest->id)->count());
        $this->assertNull($item->fresh()->answered_at);
        Mail::assertNothingQueued();
    }

    public function test_client_can_remove_a_file_before_submitting_and_upload_a_replacement(): void
    {
        [$office, $owner, $documentRequest, $link, $item] = $this->makeUploadPortal();
        $disk = Storage::disk(config('portal.disk', 'local'));

        $component = Livewire::test(Checklist::class, ['token' => $link->plainToken(), 'locale' => 'en'])
            ->set('uploads.'.$item->id, [$this->pdf('old.pdf')]);

        $component->assertHasNoErrors();

        $old = DocumentFile::withoutGlobalScope('office')->sole();
        $disk->assertExists($old->path);

        $component->call('removeFile', $old->id);

        $component->assertHasNoErrors();
        $component->assertSee(__('app.portal.file_removed', locale: 'en'));
        $component->assertSee(__('app.portal.items_progress', ['done' => 0, 'total' => 1], 'en'));

        $this->assertSame(0, DocumentFile::withoutGlobalScope('office')->count());
        $disk->assertMissing($old->path);
        $this->assertNull($item->fresh()->answered_at);

        $removed = ActivityLog::withoutGlobalScope('office')
            ->where('request_id', $documentRequest->id)
            ->where('event', ActivityEvent::ItemFileRemoved->value)
            ->sole();

        $this->assertSame('client', $removed->actor_type);
        $this->assertNull($removed->actor_id);
        $this->assertSame($old->id, $removed->properties['file_id']);
        $this->assertSame($item->id, $removed->properties['item_id']);
        $this->assertSame('old.pdf', $removed->properties['name']);

        // Removing a file does not notify the office by email.
        Mail::assertQueued(OfficeActivityMail::class, 1);

        // Upload a replacement.
        $component->set('uploads.'.$item->id, [
            UploadedFile::fake()->createWithContent('new.png', base64_decode(self::PNG_BASE64)),
        ]);

        $component->assertHasNoErrors();

        $replacement = DocumentFile::withoutGlobalScope('office')->sole();
        $this->assertSame('new.png', $replacement->original_name);
        $this->assertSame('image/png', $replacement->mime);
        $this->assertStringEndsWith('.png', $replacement->path);
        $this->assertNotSame($old->path, $replacement->path);
        $disk->assertExists($replacement->path);
        $this->assertNotNull($item->fresh()->answered_at);

        // Unknown file ids surface a localized error.
        $component->call('removeFile', 999999);
        $component->assertHasErrors([
            'remove.999999' => __('app.portal.errors.file_not_found', locale: 'en'),
        ]);
    }

    public function test_upload_and_remove_are_rejected_when_the_request_or_link_is_no_longer_active(): void
    {
        [$office, $owner, $documentRequest, $link, $item] = $this->makeUploadPortal();
        $disk = Storage::disk(config('portal.disk', 'local'));

        $component = Livewire::test(Checklist::class, ['token' => $link->plainToken(), 'locale' => 'en']);

        $path = 'offices/'.$office->id.'/requests/'.$documentRequest->id.'/items/'.$item->id.'/existing.pdf';
        $disk->put($path, self::PDF);
        $existing = DocumentFile::factory()->create([
            'office_id' => $office->id,
            'request_id' => $documentRequest->id,
            'request_item_id' => $item->id,
            'original_name' => 'existing.pdf',
            'path' => $path,
            'disk' => config('portal.disk', 'local'),
            'size' => strlen(self::PDF),
        ]);

        // The office completes the request while the client still has the page open.
        $documentRequest->update(['status' => RequestStatus::Completed, 'completed_at' => now()]);

        $component->set('uploads.'.$item->id, [$this->pdf('late.pdf')]);
        $component->assertHasErrors([
            'upload.'.$item->id => __('app.portal.errors.request_not_active', locale: 'en'),
        ]);
        $this->assertSame(1, DocumentFile::withoutGlobalScope('office')->where('request_id', $documentRequest->id)->count());
        Mail::assertNothingQueued();

        // A completed request is read-only: files cannot be removed either.
        $component->call('removeFile', $existing->id);
        $component->assertHasErrors([
            'upload.'.$item->id => __('app.portal.errors.request_not_active', locale: 'en'),
        ]);
        $this->assertNotNull(DocumentFile::withoutGlobalScope('office')->find($existing->id));
        $disk->assertExists($path);

        // Reopening lets the client continue; revoking the link after opening cuts access off.
        $documentRequest->update(['status' => RequestStatus::Active, 'completed_at' => null]);
        $link->forceFill(['revoked_at' => now()])->save();

        $component->set('uploads.'.$item->id, [$this->pdf('revoked.pdf')]);
        $component->assertHasErrors([
            'upload.'.$item->id => __('app.portal.errors.request_not_active', locale: 'en'),
        ]);
        $this->assertSame(1, DocumentFile::withoutGlobalScope('office')->where('request_id', $documentRequest->id)->count());
    }

    public function test_upload_to_a_non_file_item_or_a_foreign_item_is_rejected(): void
    {
        [$office, $owner, $documentRequest, $link, $item] = $this->makeUploadPortal();

        $textItem = RequestItem::factory()->ofType(ItemType::Text)->create([
            'request_id' => $documentRequest->id,
            'title' => 'Tax number',
            'required' => true,
            'sort_order' => 1,
        ]);

        [, , , , $foreignItem] = $this->makeUploadPortal([], ['name' => 'Other Office LLC']);

        $component = Livewire::test(Checklist::class, ['token' => $link->plainToken(), 'locale' => 'en'])
            ->set('uploads.'.$textItem->id, [$this->pdf('a.pdf')]);

        $component->assertHasErrors([
            'upload.'.$textItem->id => __('app.portal.errors.invalid_item', locale: 'en'),
        ]);

        // An item id from a different office's request is rejected by the token scope.
        $component->set('uploads.'.$foreignItem->id, [$this->pdf('b.pdf')]);

        $component->assertHasErrors([
            'upload.'.$foreignItem->id => __('app.portal.errors.invalid_item', locale: 'en'),
        ]);

        $this->assertSame(0, DocumentFile::withoutGlobalScope('office')->count());
        Mail::assertNothingQueued();
    }
}
