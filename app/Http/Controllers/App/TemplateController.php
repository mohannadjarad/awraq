<?php

namespace App\Http\Controllers\App;

use App\Actions\Templates\DuplicateTemplate;
use App\Enums\ItemType;
use App\Enums\Market;
use App\Http\Controllers\Controller;
use App\Http\Requests\TemplateRequest;
use App\Models\Office;
use App\Models\Template;
use App\Models\TemplateItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TemplateController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Template::class);

        /** @var Office $office */
        $office = $request->user()->office;
        $search = trim((string) $request->query('q', ''));
        $officeMarket = Market::fromCountry($office->country);
        $market = Market::tryFrom((string) $request->query('market', $officeMarket->value)) ?? $officeMarket;

        $searchFilter = function (Builder $query) use ($search) {
            $term = '%'.$search.'%';

            $query->where(function (Builder $query) use ($term) {
                $query->whereLike('name_ar', $term)
                    ->orWhereLike('name_en', $term)
                    ->orWhereLike('description_ar', $term)
                    ->orWhereLike('description_en', $term);
            });
        };

        $myTemplates = Template::query()
            ->where('office_id', $office->id)
            ->where('is_system', false)
            ->withCount('items')
            ->when($search !== '', $searchFilter)
            ->orderByDesc('id')
            ->get();

        $systemTemplates = Template::query()
            ->where('is_system', true)
            ->where('market', $market->value)
            ->withCount('items')
            ->when($search !== '', $searchFilter)
            ->orderBy('id')
            ->get();

        return view('app.templates.index', [
            'myTemplates' => $myTemplates,
            'systemTemplates' => $systemTemplates,
            'search' => $search,
            'market' => $market,
            'markets' => $this->marketOptions(),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        Gate::authorize('create', Template::class);

        /** @var Office $office */
        $office = $request->user()->office;

        if ($office->isReadOnly()) {
            return redirect()
                ->route('app.templates.index')
                ->with('error', __('app.billing.read_only_action'));
        }

        return view('app.templates.form', [
            'template' => new Template([
                'market' => Market::fromCountry($office->country)->value,
                'category' => 'general',
            ]),
            'markets' => $this->marketOptions(),
            'categories' => $this->categoryOptions(),
        ]);
    }

    public function store(TemplateRequest $request): RedirectResponse
    {
        /** @var Office $office */
        $office = $request->user()->office;

        if ($office->isReadOnly()) {
            return redirect()
                ->route('app.templates.index')
                ->with('error', __('app.billing.read_only_action'));
        }

        $template = Template::create(array_merge($request->validated(), [
            'office_id' => $office->id,
            'is_system' => false,
        ]));

        return redirect()
            ->route('app.templates.show', $template)
            ->with('success', __('app.templates.created'));
    }

    public function show(Request $request, Template $template): View
    {
        Gate::authorize('view', $template);

        $canEdit = $template->canBeEditedBy($request->user());
        $items = $template->items()->get();
        $editingItem = null;

        if ($canEdit && $request->filled('edit')) {
            $editingItem = $items->firstWhere('id', $request->integer('edit'));
            abort_if($editingItem === null, 404);
        }

        $formItem = $editingItem ?? new TemplateItem([
            'type' => ItemType::File,
            'required' => true,
            'max_files' => (int) config('portal.max_files_per_item', 10),
        ]);

        return view('app.templates.show', [
            'template' => $template,
            'items' => $items,
            'canEdit' => $canEdit,
            'editingItem' => $editingItem,
            'formItem' => $formItem,
            'itemTypes' => collect(ItemType::cases())
                ->mapWithKeys(fn (ItemType $type) => [$type->value => $type->label()])
                ->all(),
            'acceptedTypes' => config('portal.accepted_mimes', []),
            'requestsCount' => $template->requests()->count(),
        ]);
    }

    public function edit(Request $request, Template $template): View|RedirectResponse
    {
        Gate::authorize('update', $template);

        if ($request->user()->office->isReadOnly()) {
            return redirect()
                ->route('app.templates.show', $template)
                ->with('error', __('app.billing.read_only_action'));
        }

        return view('app.templates.form', [
            'template' => $template,
            'markets' => $this->marketOptions(),
            'categories' => $this->categoryOptions(),
        ]);
    }

    public function update(TemplateRequest $request, Template $template): RedirectResponse
    {
        if ($request->user()->office->isReadOnly()) {
            return redirect()
                ->route('app.templates.show', $template)
                ->with('error', __('app.billing.read_only_action'));
        }

        $template->update($request->validated());

        return redirect()
            ->route('app.templates.show', $template)
            ->with('success', __('app.templates.updated'));
    }

    public function destroy(Request $request, Template $template): RedirectResponse
    {
        Gate::authorize('delete', $template);

        if ($request->user()->office->isReadOnly()) {
            return redirect()
                ->route('app.templates.index')
                ->with('error', __('app.billing.read_only_action'));
        }

        $template->delete();

        return redirect()
            ->route('app.templates.index')
            ->with('success', __('app.templates.deleted'));
    }

    public function duplicate(Request $request, Template $template, DuplicateTemplate $duplicateTemplate): RedirectResponse
    {
        Gate::authorize('view', $template);
        Gate::authorize('create', Template::class);

        if ($request->user()->office->isReadOnly()) {
            return redirect()
                ->route('app.templates.show', $template)
                ->with('error', __('app.billing.read_only_action'));
        }

        $copy = $duplicateTemplate->handle($template, $request->user()->office);

        return redirect()
            ->route('app.templates.show', $copy)
            ->with('success', __('app.templates.duplicated'));
    }

    /**
     * @return array<string, string>
     */
    private function marketOptions(): array
    {
        return collect(Market::cases())
            ->mapWithKeys(fn (Market $market) => [$market->value => $market->label()])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function categoryOptions(): array
    {
        return (array) __('app.templates.categories');
    }
}
