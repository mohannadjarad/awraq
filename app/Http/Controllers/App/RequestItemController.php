<?php

namespace App\Http\Controllers\App;

use App\Actions\Requests\AddRequestItem;
use App\Actions\Requests\RemoveRequestItem;
use App\Http\Controllers\Controller;
use App\Http\Requests\AddRequestItemRequest;
use App\Models\DocumentRequest;
use App\Models\RequestItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RequestItemController extends Controller
{
    public function store(
        AddRequestItemRequest $formRequest,
        AddRequestItem $addRequestItem,
        DocumentRequest $request,
    ): RedirectResponse {
        if ($formRequest->user()->office->isReadOnly()) {
            return redirect()->route('app.requests.show', $request)->with('error', __('app.requests.read_only'));
        }

        if (! $request->isEditable()) {
            return redirect()->route('app.requests.show', $request)->with('error', __('app.requests.not_editable'));
        }

        $data = $formRequest->validated();

        $item = $addRequestItem->handle($request, [
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'type' => $data['type'],
            'required' => $formRequest->boolean('required'),
        ], $formRequest->user());

        if (! $item) {
            return redirect()->route('app.requests.show', $request)->with('error', __('app.requests.not_editable'));
        }

        return redirect()
            ->route('app.requests.show', $request)
            ->with('success', __('app.requests.item_added'));
    }

    public function destroy(
        Request $httpRequest,
        RemoveRequestItem $removeRequestItem,
        DocumentRequest $request,
        RequestItem $item,
    ): RedirectResponse {
        Gate::authorize('update', $request);

        abort_unless($item->request_id === $request->id, 404);

        if ($httpRequest->user()->office->isReadOnly()) {
            return redirect()->route('app.requests.show', $request)->with('error', __('app.requests.read_only'));
        }

        if (! $request->isEditable()) {
            return redirect()->route('app.requests.show', $request)->with('error', __('app.requests.not_editable'));
        }

        if (! $removeRequestItem->handle($request, $item, $httpRequest->user())) {
            return redirect()->route('app.requests.show', $request)->with('error', __('app.requests.item_delete_blocked'));
        }

        return redirect()
            ->route('app.requests.show', $request)
            ->with('success', __('app.requests.item_deleted'));
    }
}
