<?php

namespace Tests\Feature;

use App\Enums\ActivityEvent;
use App\Enums\ItemType;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\DocumentFile;
use App\Models\DocumentRequest;
use App\Models\Office;
use App\Models\RequestItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class RequestFilesTest extends TestCase
{
    use RefreshDatabase;

    private string $disk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disk = config('portal.disk', 'local');
        Storage::fake($this->disk);
    }

    /**
     * @return array{0: Office, 1: User, 2: Client, 3: DocumentRequest, 4: RequestItem, 5: DocumentFile}
     */
    private function requestWithFile(string $content = 'PDF-CONTENT', string $name = 'invoice.pdf', string $mime = 'application/pdf'): array
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id]);
        $documentRequest = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'VAT return',
        ]);
        $item = RequestItem::factory()->create([
            'request_id' => $documentRequest->id,
            'title' => 'Invoices',
            'type' => ItemType::File,
        ]);

        $path = 'offices/'.$office->id.'/requests/'.$documentRequest->id.'/'.$name;
        Storage::disk($this->disk)->put($path, $content);

        $file = DocumentFile::factory()->create([
            'office_id' => $office->id,
            'request_id' => $documentRequest->id,
            'request_item_id' => $item->id,
            'original_name' => $name,
            'path' => $path,
            'disk' => $this->disk,
            'mime' => $mime,
            'size' => strlen($content),
        ]);

        return [$office, $owner, $client, $documentRequest, $item, $file];
    }

    public function test_owner_can_download_a_file_and_the_download_is_logged(): void
    {
        [, $owner, , $documentRequest, , $file] = $this->requestWithFile('PDF-CONTENT');

        $response = $this->actingAs($owner)->get(route('app.requests.files.download', [$documentRequest, $file]));

        $response->assertOk();
        $response->assertDownload('invoice.pdf');
        $this->assertSame('PDF-CONTENT', $response->streamedContent());

        $log = ActivityLog::withoutGlobalScope('office')
            ->where('request_id', $documentRequest->id)
            ->where('event', ActivityEvent::FileDownloaded->value)
            ->firstOrFail();

        $this->assertSame($owner->id, $log->actor_id);
        $this->assertSame('user', $log->actor_type);
        $this->assertSame($file->id, $log->properties['file_id']);
        $this->assertSame('invoice.pdf', $log->properties['name']);
        $this->assertArrayNotHasKey('preview', $log->properties);
    }

    public function test_preview_is_inline_for_previewable_files_and_logged(): void
    {
        [, $owner, , $documentRequest, , $file] = $this->requestWithFile('PDF-CONTENT');

        $response = $this->actingAs($owner)->get(route('app.requests.files.preview', [$documentRequest, $file]));

        $response->assertOk();
        $this->assertStringStartsWith('inline', (string) $response->headers->get('content-disposition'));
        $this->assertStringContainsString('invoice.pdf', (string) $response->headers->get('content-disposition'));
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertSame('PDF-CONTENT', $response->streamedContent());

        $log = ActivityLog::withoutGlobalScope('office')
            ->where('request_id', $documentRequest->id)
            ->where('event', ActivityEvent::FileDownloaded->value)
            ->firstOrFail();

        $this->assertSame($file->id, $log->properties['file_id']);
        $this->assertTrue($log->properties['preview']);

        // Images are previewable too.
        [, $owner2, , $request2, , $image] = $this->requestWithFile('PNG-DATA', 'scan.png', 'image/png');

        $imageResponse = $this->actingAs($owner2)->get(route('app.requests.files.preview', [$request2, $image]));
        $imageResponse->assertOk();
        $this->assertStringStartsWith('inline', (string) $imageResponse->headers->get('content-disposition'));
        $this->assertSame('PNG-DATA', $imageResponse->streamedContent());
    }

    public function test_preview_falls_back_to_download_for_non_previewable_files(): void
    {
        [, $owner, , $documentRequest, , $file] = $this->requestWithFile('PLAIN-TEXT', 'notes.txt', 'text/plain');

        $response = $this->actingAs($owner)->get(route('app.requests.files.preview', [$documentRequest, $file]));

        $response->assertOk();
        $response->assertDownload('notes.txt');
        $this->assertSame('PLAIN-TEXT', $response->streamedContent());

        $log = ActivityLog::withoutGlobalScope('office')
            ->where('request_id', $documentRequest->id)
            ->where('event', ActivityEvent::FileDownloaded->value)
            ->firstOrFail();

        $this->assertSame($file->id, $log->properties['file_id']);
        $this->assertArrayNotHasKey('preview', $log->properties);
    }

    public function test_missing_files_return_not_found_and_are_not_logged(): void
    {
        [, $owner, , $documentRequest, , $file] = $this->requestWithFile();

        Storage::disk($this->disk)->delete($file->path);

        $this->actingAs($owner)->get(route('app.requests.files.download', [$documentRequest, $file]))->assertNotFound();
        $this->actingAs($owner)->get(route('app.requests.files.preview', [$documentRequest, $file]))->assertNotFound();

        $this->assertDatabaseMissing('activity_logs', [
            'request_id' => $documentRequest->id,
            'event' => ActivityEvent::FileDownloaded->value,
        ]);
    }

    public function test_files_cannot_be_downloaded_or_previewed_across_offices_or_requests(): void
    {
        [, $ownerA, $clientA, $requestA, $itemA, $fileA] = $this->requestWithFile();

        // Another request in the same office that does not own the file.
        $otherRequest = DocumentRequest::factory()->active()->create([
            'office_id' => $requestA->office_id,
            'client_id' => $clientA->id,
            'title' => 'Other request',
        ]);

        $this->actingAs($ownerA)->get(route('app.requests.files.download', [$otherRequest, $fileA]))->assertNotFound();
        $this->actingAs($ownerA)->get(route('app.requests.files.preview', [$otherRequest, $fileA]))->assertNotFound();

        // A user from another office cannot reach the request or file at all.
        $officeB = Office::factory()->create();
        $ownerB = User::factory()->ownerOf($officeB)->create(['locale' => 'en']);
        $clientB = Client::factory()->create(['office_id' => $officeB->id]);
        $requestB = DocumentRequest::factory()->active()->create([
            'office_id' => $officeB->id,
            'client_id' => $clientB->id,
        ]);
        $itemB = RequestItem::factory()->create(['request_id' => $requestB->id]);
        $fileB = DocumentFile::factory()->create([
            'office_id' => $officeB->id,
            'request_id' => $requestB->id,
            'request_item_id' => $itemB->id,
        ]);

        $this->actingAs($ownerB)->get(route('app.requests.files.download', [$requestA, $fileA]))->assertNotFound();
        $this->actingAs($ownerB)->get(route('app.requests.files.preview', [$requestA, $fileA]))->assertNotFound();
        $this->actingAs($ownerB)->get(route('app.requests.files.download', [$requestB, $fileA]))->assertNotFound();
        $this->actingAs($ownerB)->get(route('app.requests.files.preview', [$requestB, $fileA]))->assertNotFound();

        $this->assertSame(0, ActivityLog::withoutGlobalScope('office')
            ->where('event', ActivityEvent::FileDownloaded->value)
            ->count());

        // The legitimate owner can still download the file and that is logged.
        $this->actingAs($ownerA)->get(route('app.requests.files.download', [$requestA, $fileA]))
            ->assertOk();

        $this->assertSame(1, ActivityLog::withoutGlobalScope('office')
            ->where('event', ActivityEvent::FileDownloaded->value)
            ->where('office_id', $requestA->office_id)
            ->count());
    }

    public function test_zip_contains_item_folders_with_sanitized_unique_names_and_is_logged(): void
    {
        [, $owner, $client, $documentRequest, $firstItem] = $this->requestWithFile('FIRST', 'doc:1.pdf');

        $firstItem->update(['title' => 'Bank / statements', 'sort_order' => 0]);

        $secondItem = RequestItem::factory()->create([
            'request_id' => $documentRequest->id,
            'title' => 'Invoices',
            'type' => ItemType::File,
            'sort_order' => 1,
        ]);

        // Same original name in the same item must get a deduplicated name.
        $secondPath = 'offices/'.$documentRequest->office_id.'/requests/'.$documentRequest->id.'/second.pdf';
        Storage::disk($this->disk)->put($secondPath, 'SECOND');
        DocumentFile::factory()->create([
            'office_id' => $documentRequest->office_id,
            'request_id' => $documentRequest->id,
            'request_item_id' => $firstItem->id,
            'original_name' => 'doc:1.pdf',
            'path' => $secondPath,
            'disk' => $this->disk,
            'mime' => 'application/pdf',
            'size' => 6,
        ]);

        // A file in the second item gets its own numbered folder.
        $thirdPath = 'offices/'.$documentRequest->office_id.'/requests/'.$documentRequest->id.'/vat.pdf';
        Storage::disk($this->disk)->put($thirdPath, 'THIRD');
        DocumentFile::factory()->create([
            'office_id' => $documentRequest->office_id,
            'request_id' => $documentRequest->id,
            'request_item_id' => $secondItem->id,
            'original_name' => 'vat.pdf',
            'path' => $thirdPath,
            'disk' => $this->disk,
            'mime' => 'application/pdf',
            'size' => 5,
        ]);

        $response = $this->actingAs($owner)->get(route('app.requests.zip', $documentRequest));

        $response->assertOk();
        $response->assertDownload('awraq-vat-return.zip');
        $this->assertSame('application/zip', $response->headers->get('content-type'));

        $zipPath = $response->baseResponse->getFile()->getPathname();
        $this->assertFileExists($zipPath);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true);

        $names = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }

        $zip->close();
        @unlink($zipPath);

        sort($names);

        $expected = [
            '01 - Bank _ statements/doc_1 (2).pdf',
            '01 - Bank _ statements/doc_1.pdf',
            '02 - Invoices/vat.pdf',
        ];
        sort($expected);

        $this->assertSame($expected, $names);

        $log = ActivityLog::withoutGlobalScope('office')
            ->where('request_id', $documentRequest->id)
            ->where('event', ActivityEvent::ZipDownloaded->value)
            ->firstOrFail();

        $this->assertSame($owner->id, $log->actor_id);
        $this->assertSame(3, $log->properties['files']);
    }

    public function test_zip_without_files_redirects_with_a_message_and_is_not_logged(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id]);
        $documentRequest = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
        ]);

        $response = $this->actingAs($owner)->get(route('app.requests.zip', $documentRequest));

        $response->assertRedirect(route('app.requests.show', $documentRequest));
        $response->assertSessionHas('error', __('app.requests.no_files_to_zip', locale: 'en'));
        $this->assertDatabaseMissing('activity_logs', [
            'request_id' => $documentRequest->id,
            'event' => ActivityEvent::ZipDownloaded->value,
        ]);
    }

    public function test_zip_cannot_be_downloaded_by_another_office(): void
    {
        [, , , $documentRequest] = $this->requestWithFile();

        $officeB = Office::factory()->create();
        $ownerB = User::factory()->ownerOf($officeB)->create(['locale' => 'en']);

        $this->actingAs($ownerB)->get(route('app.requests.zip', $documentRequest))->assertNotFound();

        $this->assertSame(0, ActivityLog::withoutGlobalScope('office')
            ->where('event', ActivityEvent::ZipDownloaded->value)
            ->count());
    }
}
