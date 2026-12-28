<?php

namespace App\Actions\Requests;

use App\Actions\Activity\LogActivity;
use App\Enums\ActivityEvent;
use App\Enums\ItemType;
use App\Models\DocumentRequest;
use App\Models\RequestItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AddRequestItem
{
    /**
     * Append an ad-hoc item to a draft or active request. Returns null when the
     * request is no longer editable.
     *
     * @param  array{title: string, description?: ?string, type: string, required?: bool}  $data
     */
    public function handle(DocumentRequest $request, array $data, ?User $actor = null): ?RequestItem
    {
        if (! $request->isEditable()) {
            return null;
        }

        return DB::transaction(function () use ($request, $data, $actor) {
            $type = ItemType::from($data['type']);
            $maxSort = $request->items()->max('sort_order');
            $nextSort = $maxSort === null ? 0 : ((int) $maxSort + 1);

            $item = $request->items()->create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'type' => $type,
                'required' => (bool) ($data['required'] ?? false),
                'options' => null,
                'accepted_types' => null,
                'max_files' => $type === ItemType::File ? (int) config('portal.max_files_per_item', 10) : 1,
                'sort_order' => $nextSort,
            ]);

            app(LogActivity::class)->handle(
                $request->office_id,
                $request,
                'user',
                $actor?->id ?? auth()->id(),
                ActivityEvent::ItemAdded,
                ['item_id' => $item->id, 'title' => $item->title],
            );

            return $item;
        });
    }
}
