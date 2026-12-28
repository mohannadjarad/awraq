<?php

namespace App\Actions\Clients;

use App\Enums\RequestStatus;
use App\Models\Client;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DeleteClient
{
    /**
     * Delete a client together with all of their requests and stored files.
     *
     * Returns false without deleting anything when the client still has draft
     * or active requests — the office must archive or delete those first.
     */
    public function handle(Client $client): bool
    {
        $hasOpenRequests = $client->requests()
            ->whereIn('status', [RequestStatus::Draft->value, RequestStatus::Active->value])
            ->exists();

        if ($hasOpenRequests) {
            return false;
        }

        $filesByDisk = [];

        foreach ($client->requests()->with('files')->get() as $request) {
            foreach ($request->files as $file) {
                if (blank($file->path)) {
                    continue;
                }

                $disk = $file->disk ?: config('portal.disk', 'local');
                $filesByDisk[$disk][] = $file->path;
            }
        }

        DB::transaction(function () use ($client) {
            // requests.client_id is restrictOnDelete, so remove the (completed,
            // archived or cancelled) requests explicitly before the client.
            $client->requests()->delete();
            $client->delete();
        });

        foreach ($filesByDisk as $disk => $paths) {
            Storage::disk($disk)->delete($paths);
        }

        return true;
    }
}
