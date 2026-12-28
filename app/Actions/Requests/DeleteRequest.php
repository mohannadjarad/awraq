<?php

namespace App\Actions\Requests;

use App\Actions\Activity\LogActivity;
use App\Enums\ActivityEvent;
use App\Enums\RequestStatus;
use App\Models\DocumentRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DeleteRequest
{
    /**
     * Delete a draft, cancelled or archived request together with its items,
     * links, reminders and stored files. Active and completed requests are
     * never deleted (archive them first).
     */
    public function handle(DocumentRequest $request, ?User $actor = null): bool
    {
        $deletable = [RequestStatus::Draft, RequestStatus::Cancelled, RequestStatus::Archived];

        if (! in_array($request->status, $deletable, true)) {
            return false;
        }

        $request->loadMissing(['files', 'client']);

        $filesByDisk = [];

        foreach ($request->files as $file) {
            if (blank($file->path)) {
                continue;
            }

            $disk = $file->disk ?: config('portal.disk', 'local');
            $filesByDisk[$disk][] = $file->path;
        }

        $properties = [
            'request_id' => $request->id,
            'title' => $request->title,
            'client_id' => $request->client_id,
            'client_name' => $request->client?->name,
            'files' => $request->files->count(),
        ];

        DB::transaction(function () use ($request, $actor, $properties) {
            $officeId = $request->office_id;

            // Items, uploaded files, portal links and reminders are removed by
            // the foreign-key cascades; audit rows keep the office trail.
            $request->delete();

            app(LogActivity::class)->handle(
                $officeId,
                null,
                'user',
                $actor?->id ?? auth()->id(),
                ActivityEvent::RequestDeleted,
                $properties,
            );
        });

        foreach ($filesByDisk as $disk => $paths) {
            Storage::disk($disk)->delete($paths);
        }

        return true;
    }
}
