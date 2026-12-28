<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Activity\LogActivity;
use App\Enums\ActivityEvent;
use App\Http\Controllers\Controller;
use App\Models\DocumentFile;
use App\Models\DocumentRequest;
use App\Models\PortalLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PortalFileController extends Controller
{
    public function download(Request $request, LogActivity $logActivity): StreamedResponse
    {
        $link = $request->attributes->get('portal_link');
        $documentRequest = $request->attributes->get('portal_request');

        abort_unless($link instanceof PortalLink && $documentRequest instanceof DocumentRequest, 404);

        $file = DocumentFile::withoutGlobalScope('office')
            ->where('office_id', $documentRequest->office_id)
            ->where('request_id', $documentRequest->id)
            ->find($request->route('file'));

        abort_unless($file instanceof DocumentFile, 404);

        $disk = Storage::disk($file->disk ?: config('portal.disk', 'local'));
        abort_unless($file->path !== '' && $disk->exists($file->path), 404);

        $logActivity->handle(
            $file->office_id,
            $documentRequest,
            'client',
            null,
            ActivityEvent::FileDownloaded,
            ['file_id' => $file->id, 'name' => $file->original_name, 'portal' => true],
        );

        return $disk->download($file->path, $file->original_name, [
            'Content-Type' => $file->mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
