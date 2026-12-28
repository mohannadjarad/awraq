<?php

namespace App\Actions\Portal;

use App\Actions\Activity\LogActivity;
use App\Enums\ActivityEvent;
use App\Models\DocumentFile;
use App\Models\DocumentRequest;
use App\Models\RequestItem;
use App\Support\PlanLimits;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Validates and stores a single client upload on the private portal disk.
 *
 * The tenant is always derived from the resolved request/link chain. Files
 * are stored under offices/{office_id}/requests/{request_id}/items/{item_id}/
 * with a generated UUID name; the original name is kept only for display.
 */
class UploadPortalFile
{
    /**
     * Content-detected MIME types accepted for each allowed extension. The
     * office's allow-list decides which extensions are permitted; this map
     * makes sure a renamed file (e.g. an executable named .pdf) is rejected.
     *
     * @var array<string, list<string>>
     */
    private const MIME_TYPES = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'heic' => ['image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence'],
        'doc' => ['application/msword', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/cdfv2'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xls' => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/cdfv2'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'csv' => ['text/csv', 'text/plain', 'application/csv', 'text/x-csv'],
        'zip' => ['application/zip', 'application/x-zip-compressed', 'multipart/x-zip'],
    ];

    public function __construct(
        private readonly LogActivity $logActivity,
        private readonly PlanLimits $planLimits,
    ) {}

    /**
     * Store one uploaded file. Returns null on success, or an error descriptor
     * (language key + replacement parameters) when the file is rejected.
     *
     * @return array{error: string, params?: array<string, mixed>}|null
     */
    public function handle(DocumentRequest $request, RequestItem $item, UploadedFile $file): ?array
    {
        if (! $request->isActive()) {
            return ['error' => 'request_not_active'];
        }

        if (! $item->type->isFile() || $item->request_id !== $request->id) {
            return ['error' => 'invalid_item'];
        }

        $maxFiles = $item->maxFilesLimit();
        $existing = DocumentFile::withoutGlobalScope('office')
            ->where('office_id', $request->office_id)
            ->where('request_id', $request->id)
            ->where('request_item_id', $item->id)
            ->count();

        if ($existing >= $maxFiles) {
            return ['error' => 'too_many_files', 'params' => ['max' => $maxFiles]];
        }

        if (! $file->isValid()) {
            return ['error' => 'upload_failed'];
        }

        $size = (int) $file->getSize();
        $maxKb = max(1, (int) config('portal.max_upload_kb', 25600));

        if ($size > $maxKb * 1024) {
            return ['error' => 'file_too_large', 'params' => ['mb' => $this->megabytesLabel($maxKb)]];
        }

        $accepted = $item->acceptedMimeList();
        $extension = strtolower((string) $file->getClientOriginalExtension());
        $typesLabel = implode(', ', $accepted);

        if ($extension === '' || ! in_array($extension, $accepted, true)) {
            return ['error' => 'file_type', 'params' => ['types' => $typesLabel]];
        }

        $detectedMime = $this->detectMime($file);
        $allowedMimes = self::MIME_TYPES[$extension] ?? [];

        if (! in_array($detectedMime, $allowedMimes, true)) {
            return ['error' => 'file_type', 'params' => ['types' => $typesLabel]];
        }

        $office = $request->office;

        if (! $office) {
            return ['error' => 'storage_limit'];
        }

        if (! $this->planLimits->withinStorage($office, $size)) {
            return ['error' => 'storage_limit'];
        }

        $originalName = $this->sanitizeName($file->getClientOriginalName(), $extension);
        $diskName = (string) config('portal.disk', 'local');
        $path = 'offices/'.$request->office_id
            .'/requests/'.$request->id
            .'/items/'.$item->id
            .'/'.Str::uuid().'.'.$extension;

        $stream = $this->openStream($file);

        if (! is_resource($stream)) {
            return ['error' => 'upload_failed'];
        }

        try {
            $stored = Storage::disk($diskName)->writeStream($path, $stream);
        } catch (Throwable) {
            $stored = false;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if (! $stored) {
            return ['error' => 'upload_failed'];
        }

        try {
            $checksum = $this->checksum($file);

            DB::transaction(function () use ($request, $item, $originalName, $path, $diskName, $detectedMime, $size, $checksum) {
                $documentFile = DocumentFile::withoutGlobalScope('office')->create([
                    'office_id' => $request->office_id,
                    'request_id' => $request->id,
                    'request_item_id' => $item->id,
                    'original_name' => $originalName,
                    'path' => $path,
                    'disk' => $diskName,
                    'mime' => $detectedMime,
                    'size' => $size,
                    'checksum' => $checksum,
                    'scan_status' => 'clean',
                    'uploaded_at' => now(),
                ]);

                if ($item->answered_at === null) {
                    $item->forceFill(['answered_at' => now()])->save();
                }

                $this->logActivity->handle(
                    $request->office_id,
                    $request,
                    'client',
                    null,
                    ActivityEvent::ItemFileUploaded,
                    [
                        'file_id' => $documentFile->id,
                        'item_id' => $item->id,
                        'name' => $originalName,
                        'size' => $size,
                    ],
                );
            });
        } catch (Throwable $exception) {
            Storage::disk($diskName)->delete($path);
            report($exception);

            return ['error' => 'upload_failed'];
        }

        return null;
    }

    /**
     * @return resource|false|null
     */
    private function openStream(UploadedFile $file)
    {
        if (method_exists($file, 'readStream')) {
            return $file->readStream();
        }

        $realPath = $file->getRealPath();

        return $realPath && is_file($realPath) ? @fopen($realPath, 'rb') : null;
    }

    private function detectMime(UploadedFile $file): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $realPath = $file->getRealPath();

        if ($realPath && is_file($realPath)) {
            $mime = $finfo->file($realPath);

            if (is_string($mime) && $mime !== '') {
                return strtolower($mime);
            }
        }

        if (method_exists($file, 'get')) {
            try {
                $contents = $file->get();
            } catch (Throwable) {
                $contents = null;
            }

            if (is_string($contents) && $contents !== '') {
                $mime = $finfo->buffer($contents);

                if (is_string($mime) && $mime !== '') {
                    return strtolower($mime);
                }
            }
        }

        return 'application/octet-stream';
    }

    private function checksum(UploadedFile $file): ?string
    {
        $realPath = $file->getRealPath();

        if (! $realPath || ! is_file($realPath)) {
            return null;
        }

        $hash = hash_file('sha256', $realPath);

        return is_string($hash) ? $hash : null;
    }

    private function sanitizeName(string $name, string $extension): string
    {
        $name = str_replace('\\', '/', $name);
        $name = basename($name);
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = trim($name);

        if ($name === '' || $name === '.' || $name === '..') {
            $name = 'file'.($extension !== '' ? '.'.$extension : '');
        }

        if (mb_strlen($name) > 180) {
            $suffix = $extension !== '' ? '.'.$extension : '';
            $name = mb_substr($name, 0, 180 - mb_strlen($suffix)).$suffix;
        }

        return $name;
    }

    private function megabytesLabel(int $kilobytes): string
    {
        $megabytes = $kilobytes / 1024;

        return rtrim(rtrim(number_format($megabytes, 1, '.', ''), '0'), '.');
    }
}
