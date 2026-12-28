<?php

namespace App\Http\Controllers\App;

use App\Actions\Activity\LogActivity;
use App\Enums\ActivityEvent;
use App\Http\Controllers\Controller;
use App\Models\DocumentFile;
use App\Models\DocumentRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentFileController extends Controller
{
    public function download(
        DocumentRequest $request,
        DocumentFile $file,
        LogActivity $logActivity,
    ): StreamedResponse {
        Gate::authorize('download', $file);

        abort_unless($file->request_id === $request->id, 404);

        $disk = Storage::disk($file->disk ?: config('portal.disk', 'local'));
        abort_unless($file->path !== '' && $disk->exists($file->path), 404);

        $logActivity->handle(
            $file->office_id,
            $request,
            'user',
            auth()->id(),
            ActivityEvent::FileDownloaded,
            ['file_id' => $file->id, 'name' => $file->original_name],
        );

        return $disk->download($file->path, $file->original_name, [
            'Content-Type' => $file->mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function preview(
        DocumentRequest $request,
        DocumentFile $file,
        LogActivity $logActivity,
    ): StreamedResponse {
        Gate::authorize('download', $file);

        abort_unless($file->request_id === $request->id, 404);

        $disk = Storage::disk($file->disk ?: config('portal.disk', 'local'));
        abort_unless($file->path !== '' && $disk->exists($file->path), 404);

        if (! $file->isPreviewable()) {
            return $this->download($request, $file, $logActivity);
        }

        $logActivity->handle(
            $file->office_id,
            $request,
            'user',
            auth()->id(),
            ActivityEvent::FileDownloaded,
            ['file_id' => $file->id, 'name' => $file->original_name, 'preview' => true],
        );

        return $disk->response($file->path, $file->original_name, [
            'Content-Type' => $file->mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }
}
