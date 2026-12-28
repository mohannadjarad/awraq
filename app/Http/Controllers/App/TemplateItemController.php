<?php

namespace App\Http\Controllers\App;

use App\Actions\Templates\MoveTemplateItem;
use App\Enums\ItemType;
use App\Http\Controllers\Controller;
use App\Http\Requests\MoveTemplateItemRequest;
use App\Http\Requests\TemplateItemRequest;
use App\Models\Template;
use App\Models\TemplateItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TemplateItemController extends Controller
{
    public function store(TemplateItemRequest $request, Template $template): RedirectResponse
    {
        if ($request->user()->office->isReadOnly()) {
            return redirect()
                ->route('app.templates.show', $template)
                ->with('error', __('app.billing.read_only_action'));
        }

        $maxSort = $template->items()->max('sort_order');
        $nextSort = $maxSort === null ? 0 : ((int) $maxSort + 1);

        $template->items()->create($this->itemData($request) + ['sort_order' => $nextSort]);

        return redirect()
            ->route('app.templates.show', $template)
            ->with('success', __('app.templates.item_added'));
    }

    public function update(TemplateItemRequest $request, Template $template, TemplateItem $item): RedirectResponse
    {
        if ($request->user()->office->isReadOnly()) {
            return redirect()
                ->route('app.templates.show', $template)
                ->with('error', __('app.billing.read_only_action'));
        }

        $item->update($this->itemData($request));

        return redirect()
            ->route('app.templates.show', $template)
            ->with('success', __('app.templates.item_updated'));
    }

    public function destroy(Request $request, Template $template, TemplateItem $item): RedirectResponse
    {
        Gate::authorize('update', $template);

        if ($request->user()->office->isReadOnly()) {
            return redirect()
                ->route('app.templates.show', $template)
                ->with('error', __('app.billing.read_only_action'));
        }

        $item->delete();

        return redirect()
            ->route('app.templates.show', $template)
            ->with('success', __('app.templates.item_deleted'));
    }

    public function move(
        MoveTemplateItemRequest $request,
        Template $template,
        TemplateItem $item,
        MoveTemplateItem $moveTemplateItem,
    ): RedirectResponse {
        if ($request->user()->office->isReadOnly()) {
            return redirect()
                ->route('app.templates.show', $template)
                ->with('error', __('app.billing.read_only_action'));
        }

        $moveTemplateItem->handle($template, $item, (string) $request->validated('direction'));

        return redirect()->route('app.templates.show', $template);
    }

    /**
     * Normalize validated item input: file-only fields are stored only for
     * file items, options only for choice lists, and every other type keeps
     * a single file slot.
     *
     * @return array<string, mixed>
     */
    private function itemData(TemplateItemRequest $request): array
    {
        $data = $request->validated();
        $type = ItemType::from($data['type']);

        return [
            'title_ar' => $data['title_ar'],
            'title_en' => $data['title_en'] ?? null,
            'description_ar' => $data['description_ar'] ?? null,
            'description_en' => $data['description_en'] ?? null,
            'type' => $type,
            'required' => $request->boolean('required'),
            'options' => $type === ItemType::Select ? array_values($data['options'] ?? []) : null,
            'accepted_types' => $type === ItemType::File
                ? (array_values($data['accepted_types'] ?? []) ?: null)
                : null,
            'max_files' => $type === ItemType::File
                ? (int) ($data['max_files'] ?? config('portal.max_files_per_item', 10))
                : 1,
        ];
    }
}
