<?php

namespace App\Http\Controllers;

use App\Models\Office;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BrandingController extends Controller
{
    public function logo(Office $office): StreamedResponse
    {
        $path = $office->logo_path;

        abort_if(blank($path), 404);

        $disk = Storage::disk(config('portal.disk', 'local'));

        abort_unless($disk->exists($path), 404);

        return $disk->response($path, basename($path), [
            'Content-Type' => $disk->mimeType($path) ?: 'image/png',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
