<?php

namespace App\Http\Controllers\App;

use App\Actions\Clients\DeleteClient;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ClientRequest;
use App\Models\Client;
use App\Models\Office;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ClientController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Client::class);

        /** @var Office $office */
        $office = $request->user()->office;
        $search = trim((string) $request->query('q', ''));

        $clients = $office->clients()
            ->withCount([
                'requests as requests_count',
                'requests as open_requests_count' => fn ($query) => $query->whereIn('status', [
                    RequestStatus::Draft->value,
                    RequestStatus::Active->value,
                ]),
            ])
            ->when($search !== '', function ($query) use ($search) {
                $term = '%'.$search.'%';

                $query->where(function ($query) use ($term) {
                    foreach (['name', 'company', 'email', 'phone'] as $column) {
                        $query->orWhereLike($column, $term);
                    }
                });
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('app.clients.index', [
            'clients' => $clients,
            'search' => $search,
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        Gate::authorize('create', Client::class);

        /** @var Office $office */
        $office = $request->user()->office;

        if ($office->isReadOnly()) {
            return redirect()
                ->route('app.clients.index')
                ->with('error', __('app.billing.read_only_action'));
        }

        return view('app.clients.form', [
            'client' => new Client(['locale' => $office->default_locale]),
        ]);
    }

    public function store(ClientRequest $request): RedirectResponse
    {
        /** @var Office $office */
        $office = $request->user()->office;

        if ($office->isReadOnly()) {
            return redirect()
                ->route('app.clients.index')
                ->with('error', __('app.billing.read_only_action'));
        }

        $data = $request->validated();
        $data['locale'] = $data['locale'] ?? $office->default_locale;

        $office->clients()->create($data);

        return redirect()
            ->route('app.clients.index')
            ->with('success', __('app.clients.created'));
    }

    public function show(Client $client): View
    {
        Gate::authorize('view', $client);

        $client->loadCount([
            'requests as requests_count',
            'requests as open_requests_count' => fn ($query) => $query->whereIn('status', [
                RequestStatus::Draft->value,
                RequestStatus::Active->value,
            ]),
        ]);

        $requests = $client->requests()
            ->latest()
            ->latest('id')
            ->limit(50)
            ->get();

        return view('app.clients.show', [
            'client' => $client,
            'requests' => $requests,
        ]);
    }

    public function edit(Request $request, Client $client): View|RedirectResponse
    {
        Gate::authorize('update', $client);

        if ($request->user()->office->isReadOnly()) {
            return redirect()
                ->route('app.clients.show', $client)
                ->with('error', __('app.billing.read_only_action'));
        }

        return view('app.clients.form', [
            'client' => $client,
        ]);
    }

    public function update(ClientRequest $request, Client $client): RedirectResponse
    {
        if ($request->user()->office->isReadOnly()) {
            return redirect()
                ->route('app.clients.show', $client)
                ->with('error', __('app.billing.read_only_action'));
        }

        $data = $request->validated();
        $data['locale'] = $data['locale'] ?? $request->user()->office->default_locale;

        $client->update($data);

        return redirect()
            ->route('app.clients.show', $client)
            ->with('success', __('app.clients.updated'));
    }

    public function destroy(Request $request, Client $client, DeleteClient $deleteClient): RedirectResponse
    {
        Gate::authorize('delete', $client);

        if ($request->user()->office->isReadOnly()) {
            return redirect()
                ->route('app.clients.show', $client)
                ->with('error', __('app.billing.read_only_action'));
        }

        if (! $deleteClient->handle($client)) {
            return redirect()
                ->route('app.clients.show', $client)
                ->with('error', __('app.clients.delete_blocked'));
        }

        return redirect()
            ->route('app.clients.index')
            ->with('success', __('app.clients.deleted'));
    }
}
