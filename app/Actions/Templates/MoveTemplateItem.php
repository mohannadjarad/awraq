<?php

namespace App\Actions\Templates;

use App\Models\Template;
use App\Models\TemplateItem;
use Illuminate\Support\Facades\DB;

class MoveTemplateItem
{
    /**
     * Move an item one position up or down and renumber the template items
     * so their sort order is always sequential.
     *
     * Returns false when the item is already at the edge or does not belong
     * to the template.
     */
    public function handle(Template $template, TemplateItem $item, string $direction): bool
    {
        return DB::transaction(function () use ($template, $item, $direction) {
            $items = $template->items()->lockForUpdate()->get()->values();

            $index = $items->search(fn (TemplateItem $candidate): bool => $candidate->id === $item->id);

            if ($index === false) {
                return false;
            }

            $target = $direction === 'up' ? $index - 1 : $index + 1;

            if ($target < 0 || $target >= $items->count()) {
                return false;
            }

            $items->splice($target, 0, $items->splice($index, 1));

            foreach ($items->values() as $position => $candidate) {
                if ($candidate->sort_order !== $position) {
                    $candidate->forceFill(['sort_order' => $position])->save();
                }
            }

            return true;
        });
    }
}
