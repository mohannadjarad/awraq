<?php

namespace App\Actions\Requests;

use App\Actions\Activity\LogActivity;
use App\Enums\ActivityEvent;
use App\Models\DocumentRequest;
use App\Models\RequestItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RemoveRequestItem
{
    /**
     * Remove an item from an editable request. Items that already have files or
     * a recorded answer are kept so client submissions are never lost.
     */
    public function handle(DocumentRequest $request, RequestItem $item, ?User $actor = null): bool
    {
        if (! $request->isEditable() || $item->request_id !== $request->id) {
            return false;
        }

        $item->loadMissing('files');

        if ($item->files->isNotEmpty() || filled($item->response_value)) {
            return false;
        }

        DB::transaction(function () use ($request, $item, $actor) {
            $properties = ['item_id' => $item->id, 'title' => $item->title];

            $item->delete();

            app(LogActivity::class)->handle(
                $request->office_id,
                $request,
                'user',
                $actor?->id ?? auth()->id(),
                ActivityEvent::ItemRemoved,
                $properties,
            );
        });

        return true;
    }
}
