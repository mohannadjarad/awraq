<?php

namespace App\Actions\Portal;

use App\Actions\Activity\LogActivity;
use App\Enums\ActivityEvent;
use App\Models\DocumentFile;
use App\Models\DocumentRequest;
use App\Models\RequestItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Removes a client-uploaded file while the portal request is still active.
 * The client can upload a replacement immediately afterwards.
 */
class RemovePortalFile
{
    public function __construct(
        private readonly LogActivity $logActivity,
    ) {}

    public function handle(DocumentRequest $request, DocumentFile $file): bool
    {
        if (! $request->isActive() || $file->request_id !== $request->id) {
            return false;
        }

        $diskName = $file->disk ?: (string) config('portal.disk', 'local');
        $itemId = (int) $file->request_item_id;
        $fileId = $file->id;
        $name = $file->original_name;
        $path = $file->path;

        DB::transaction(function () use ($request, $file, $itemId, $fileId, $name) {
            $file->delete();

            $remaining = DocumentFile::withoutGlobalScope('office')
                ->where('office_id', $request->office_id)
                ->where('request_id', $request->id)
                ->where('request_item_id', $itemId)
                ->count();

            if ($remaining === 0) {
                RequestItem::query()
                    ->where('id', $itemId)
                    ->where('request_id', $request->id)
                    ->update(['answered_at' => null]);
            }

            $this->logActivity->handle(
                $request->office_id,
                $request,
                'client',
                null,
                ActivityEvent::ItemFileRemoved,
                ['file_id' => $fileId, 'item_id' => $itemId, 'name' => $name],
            );
        });

        if ($path !== '') {
            Storage::disk($diskName)->delete($path);
        }

        return true;
    }
}
