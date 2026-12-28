<?php

namespace App\Http\Controllers\App;

use App\Actions\Activity\LogActivity;
use App\Actions\Portal\GeneratePortalLink;
use App\Actions\Reminders\SendManualReminder;
use App\Actions\Requests\ArchiveRequest;
use App\Actions\Requests\BuildRequestZip;
use App\Actions\Requests\CancelRequest;
use App\Actions\Requests\CompleteRequest;
use App\Actions\Requests\CreateRequest;
use App\Actions\Requests\DeleteRequest;
use App\Actions\Requests\ReopenRequest;
use App\Actions\Requests\SendRequest;
use App\Enums\ActivityEvent;
use App\Enums\ItemType;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDocumentRequestRequest;
use App\Http\Requests\UpdateDocumentRequestRequest;
use App\Models\Client;
use App\Models\DocumentRequest;
use App\Models\Office;
use App\Models\Template;
use App\Support\PlanLimits;
use App\Support\WhatsApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DocumentRequestController extends Controller
{
    public function __construct(private readonly PlanLimits $limits) {}

    public function index(Request $httpRequest): View
    {
        Gate::authorize('viewAny', DocumentRequest::class);

        /** @var Office $office */
        $office = $httpRequest->user()->office;
        $locale = app()->getLocale();

        $filters = [
            'q' => trim((string) $httpRequest->query('q', '')),
            'status' => (string) $httpRequest->query('status', ''),
            'client' => (string) $httpRequest->query('client', ''),
            'due' => (string) $httpRequest->query('due', ''),
        ];

        $validStatus = in_array($filters['status'], RequestStatus::values(), true) ? $filters['status'] : '';
        $validDue = in_array($filters['due'], ['overdue', 'soon', 'none'], true) ? $filters['due'] : '';
        $clientId = ctype_digit($filters['client']) ? (int) $filters['client'] : null;

        $now = now($office->timezone ?: 'UTC');
        $today = $now->toDateString();
        $soon = $now->copy()->addDays(7)->toDateString();

        $requests = $office->requests()
            ->with(['client', 'items.files'])
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $term = '%'.$filters['q'].'%';

                $query->where(function ($query) use ($term) {
                    $query->whereLike('title', $term)
                        ->orWhereHas('client', function ($query) use ($term) {
                            $query->whereLike('name', $term)->orWhereLike('company', $term);
                        });
                });
            })
            ->when($validStatus !== '', fn ($query) => $query->where('status', $validStatus))
            ->when($clientId !== null, fn ($query) => $query->where('client_id', $clientId))
            ->when($validDue === 'overdue', function ($query) use ($today) {
                $query->where('status', RequestStatus::Active->value)
                    ->whereNotNull('due_date')
                    ->whereDate('due_date', '<', $today);
            })
            ->when($validDue === 'soon', function ($query) use ($today, $soon) {
                $query->where('status', RequestStatus::Active->value)
                    ->whereNotNull('due_date')
                    ->whereDate('due_date', '>=', $today)
                    ->whereDate('due_date', '<=', $soon);
            })
            ->when($validDue === 'none', fn ($query) => $query->whereNull('due_date'))
            ->latest()
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $clients = $office->clients()->orderBy('name')->orderBy('id')->get(['id', 'name']);

        return view('app.requests.index', [
            'requests' => $requests,
            'clients' => $clients,
            'filters' => $filters,
            'statusOptions' => collect(RequestStatus::cases())
                ->mapWithKeys(fn (RequestStatus $status) => [$status->value => $status->label()])
                ->all(),
            'dueOptions' => [
                'overdue' => __('app.requests.due_overdue'),
                'soon' => __('app.requests.due_soon'),
                'none' => __('app.requests.no_due_date'),
            ],
            'readOnly' => $office->isReadOnly(),
            'limitReached' => $this->limits->reached($office, PlanLimits::ACTIVE_REQUESTS),
            'today' => $now->copy()->startOfDay(),
            'locale' => $locale,
        ]);
    }

    public function create(Request $httpRequest): View
    {
        Gate::authorize('create', DocumentRequest::class);

        /** @var Office $office */
        $office = $httpRequest->user()->office;
        $locale = app()->getLocale();

        $clients = $office->clients()->orderBy('name')->orderBy('id')->get();

        $templates = Template::query()
            ->availableTo($office)
            ->with('items')
            ->get()
            ->sortBy(fn (Template $template) => [
                $template->is_system ? 1 : 0,
                $template->localizedName($locale),
            ])
            ->values();

        $templateOptions = $templates->mapWithKeys(function (Template $template) use ($locale) {
            $itemsLabel = trans_choice('app.templates.items_count', $template->items->count(), [
                'count' => Number::format($template->items->count(), locale: $locale),
            ]);

            return [$template->id => $template->localizedName($locale).' — '.$itemsLabel];
        })->all();

        $templatePreview = $templates->mapWithKeys(fn (Template $template) => [
            $template->id => [
                'items' => $template->items->map(fn ($item) => [
                    'title' => $item->localizedTitle($locale),
                    'type' => $item->type->label(),
                    'required' => (bool) $item->required,
                ])->values()->all(),
            ],
        ])->all();

        $prefillClient = $clients->firstWhere('id', $httpRequest->integer('client'));
        $prefillTemplate = $templates->firstWhere('id', $httpRequest->integer('template'));

        $selectedClientId = old('client_id', $prefillClient?->id);
        $selectedTemplateId = (string) old('template_id', $prefillTemplate?->id ?? '');
        $defaultLocale = $prefillClient?->locale ?: $office->default_locale ?: 'ar';

        return view('app.requests.create', [
            'clients' => $clients,
            'templates' => $templates,
            'templateOptions' => $templateOptions,
            'templatePreview' => $templatePreview,
            'selectedClientId' => $selectedClientId,
            'selectedTemplateId' => $selectedTemplateId,
            'defaultTitle' => $prefillTemplate?->localizedName($locale) ?? '',
            'defaultLocale' => in_array($defaultLocale, ['ar', 'en'], true) ? $defaultLocale : 'ar',
            'readOnly' => $office->isReadOnly(),
            'limitReached' => $this->limits->reached($office, PlanLimits::ACTIVE_REQUESTS),
            'today' => now($office->timezone ?: 'UTC')->toDateString(),
        ]);
    }

    public function store(
        StoreDocumentRequestRequest $formRequest,
        CreateRequest $createRequest,
        SendRequest $sendRequest,
    ): RedirectResponse {
        /** @var Office $office */
        $office = $formRequest->user()->office;

        if ($office->isReadOnly()) {
            return redirect()->route('app.requests.index')->with('error', __('app.requests.read_only'));
        }

        $data = $formRequest->validated();
        $sendNow = $formRequest->boolean('send_now');

        if ($sendNow && $this->limits->reached($office, PlanLimits::ACTIVE_REQUESTS)) {
            return back()->withInput()->with('error', __('app.requests.limit_reached'));
        }

        $client = Client::query()->findOrFail($data['client_id']);
        $template = ! empty($data['template_id'])
            ? Template::query()->availableTo($office)->findOrFail($data['template_id'])
            : null;

        $documentRequest = $createRequest->handle($office, $client, [
            'title' => $data['title'],
            'message' => $data['message'] ?? null,
            'due_date' => $data['due_date'] ?? null,
            'locale' => $data['locale'],
        ], $template, $formRequest->user());

        if ($sendNow) {
            if ($documentRequest->items()->count() === 0) {
                return redirect()
                    ->route('app.requests.show', $documentRequest)
                    ->with('error', __('app.requests.need_items'));
            }

            $sendRequest->handle($documentRequest, $formRequest->user());

            return redirect()
                ->route('app.requests.show', $documentRequest)
                ->with('success', $client->email ? __('app.requests.created_and_sent') : __('app.requests.sent_no_email'));
        }

        return redirect()
            ->route('app.requests.show', $documentRequest)
            ->with('success', __('app.requests.created'));
    }

    public function show(DocumentRequest $request): View
    {
        Gate::authorize('view', $request);

        /** @var Office $office */
        $office = request()->user()->office;

        $request->load([
            'office',
            'client.office',
            'template',
            'items.files',
            'reminders' => fn ($query) => $query->orderBy('scheduled_at')->orderBy('id'),
            'activityLogs' => fn ($query) => $query->with('request.client')->latest('id'),
        ]);

        $activeLink = $request->activePortalLink();
        $portalUrl = $activeLink?->url($request->locale);
        $whatsappUrl = $activeLink && $portalUrl
            ? WhatsApp::reminderUrl($request->client, $request, $portalUrl, $request->locale)
            : null;

        return view('app.requests.show', [
            'documentRequest' => $request,
            'client' => $request->client,
            'activeLink' => $activeLink,
            'portalUrl' => $portalUrl,
            'whatsappUrl' => $whatsappUrl,
            'readOnly' => $office->isReadOnly(),
            'itemTypes' => collect(ItemType::cases())
                ->mapWithKeys(fn (ItemType $type) => [$type->value => $type->label()])
                ->all(),
        ]);
    }

    public function edit(DocumentRequest $request): View|RedirectResponse
    {
        Gate::authorize('update', $request);

        if (! $request->isEditable()) {
            return redirect()
                ->route('app.requests.show', $request)
                ->with('error', __('app.requests.not_editable'));
        }

        return view('app.requests.edit', [
            'documentRequest' => $request->load('client'),
        ]);
    }

    public function update(
        UpdateDocumentRequestRequest $formRequest,
        DocumentRequest $request,
        LogActivity $logActivity,
    ): RedirectResponse {
        /** @var Office $office */
        $office = $formRequest->user()->office;

        if ($office->isReadOnly()) {
            return redirect()->route('app.requests.show', $request)->with('error', __('app.requests.read_only'));
        }

        if (! $request->isEditable()) {
            return redirect()->route('app.requests.show', $request)->with('error', __('app.requests.not_editable'));
        }

        $data = $formRequest->validated();

        $request->fill([
            'title' => $data['title'],
            'message' => $data['message'] ?? null,
            'due_date' => $data['due_date'] ?? null,
            'locale' => $data['locale'],
        ]);

        if ($request->isDirty()) {
            $changed = array_keys($request->getDirty());
            $request->save();

            $logActivity->handle(
                $request->office_id,
                $request,
                'user',
                $formRequest->user()->id,
                ActivityEvent::RequestUpdated,
                ['changed' => $changed],
            );
        }

        return redirect()
            ->route('app.requests.show', $request)
            ->with('success', __('app.requests.updated'));
    }

    public function destroy(Request $httpRequest, DocumentRequest $request, DeleteRequest $deleteRequest): RedirectResponse
    {
        Gate::authorize('delete', $request);

        if ($httpRequest->user()->office->isReadOnly()) {
            return redirect()->route('app.requests.show', $request)->with('error', __('app.requests.read_only'));
        }

        if (! $deleteRequest->handle($request, $httpRequest->user())) {
            return redirect()->route('app.requests.show', $request)->with('error', __('app.requests.delete_blocked'));
        }

        return redirect()
            ->route('app.requests.index')
            ->with('success', __('app.requests.deleted'));
    }

    public function send(Request $httpRequest, SendRequest $sendRequest, DocumentRequest $request): RedirectResponse
    {
        Gate::authorize('manage', $request);

        /** @var Office $office */
        $office = $httpRequest->user()->office;

        if ($office->isReadOnly()) {
            return back()->with('error', __('app.requests.read_only'));
        }

        if ($request->status === RequestStatus::Active) {
            return back()->with('error', __('app.requests.already_sent'));
        }

        if ($request->status !== RequestStatus::Draft) {
            return back()->with('error', __('app.requests.action_unavailable'));
        }

        if ($this->limits->reached($office, PlanLimits::ACTIVE_REQUESTS)) {
            return back()->with('error', __('app.requests.limit_reached'));
        }

        if ($request->items()->count() === 0) {
            return back()->with('error', __('app.requests.need_items'));
        }

        $sendRequest->handle($request, $httpRequest->user());

        return redirect()
            ->route('app.requests.show', $request)
            ->with('success', $request->client?->email ? __('app.requests.sent') : __('app.requests.sent_no_email'));
    }

    public function complete(Request $httpRequest, CompleteRequest $completeRequest, DocumentRequest $request): RedirectResponse
    {
        Gate::authorize('manage', $request);

        if ($httpRequest->user()->office->isReadOnly()) {
            return back()->with('error', __('app.requests.read_only'));
        }

        if (! $request->isActive()) {
            return back()->with('error', __('app.requests.action_unavailable'));
        }

        $completeRequest->handle($request, 'user', $httpRequest->user()->id);

        return redirect()
            ->route('app.requests.show', $request)
            ->with('success', __('app.requests.completed'));
    }

    public function reopen(Request $httpRequest, ReopenRequest $reopenRequest, DocumentRequest $request): RedirectResponse
    {
        Gate::authorize('manage', $request);

        /** @var Office $office */
        $office = $httpRequest->user()->office;

        if ($office->isReadOnly()) {
            return back()->with('error', __('app.requests.read_only'));
        }

        if (! in_array($request->status, [RequestStatus::Completed, RequestStatus::Archived], true)) {
            return back()->with('error', __('app.requests.reopen_not_active'));
        }

        if ($this->limits->reached($office, PlanLimits::ACTIVE_REQUESTS)) {
            return back()->with('error', __('app.requests.limit_reached'));
        }

        $reopenRequest->handle($request, $httpRequest->user());

        return redirect()
            ->route('app.requests.show', $request)
            ->with('success', __('app.requests.reopened'));
    }

    public function archive(Request $httpRequest, ArchiveRequest $archiveRequest, DocumentRequest $request): RedirectResponse
    {
        Gate::authorize('manage', $request);

        if ($httpRequest->user()->office->isReadOnly()) {
            return back()->with('error', __('app.requests.read_only'));
        }

        if (in_array($request->status, [RequestStatus::Archived, RequestStatus::Cancelled], true)) {
            return back()->with('error', __('app.requests.action_unavailable'));
        }

        $archiveRequest->handle($request, $httpRequest->user());

        return redirect()
            ->route('app.requests.show', $request)
            ->with('success', __('app.requests.archived'));
    }

    public function cancel(Request $httpRequest, CancelRequest $cancelRequest, DocumentRequest $request): RedirectResponse
    {
        Gate::authorize('manage', $request);

        if ($httpRequest->user()->office->isReadOnly()) {
            return back()->with('error', __('app.requests.read_only'));
        }

        if (in_array($request->status, [RequestStatus::Cancelled, RequestStatus::Completed], true)) {
            return back()->with('error', __('app.requests.action_unavailable'));
        }

        $cancelRequest->handle($request, $httpRequest->user());

        return redirect()
            ->route('app.requests.show', $request)
            ->with('success', __('app.requests.cancelled'));
    }

    public function regenerateLink(
        Request $httpRequest,
        GeneratePortalLink $generatePortalLink,
        LogActivity $logActivity,
        DocumentRequest $request,
    ): RedirectResponse {
        Gate::authorize('manage', $request);

        if ($httpRequest->user()->office->isReadOnly()) {
            return back()->with('error', __('app.requests.read_only'));
        }

        if (! $request->isActive()) {
            return back()->with('error', __('app.requests.regenerate_not_active'));
        }

        $link = $generatePortalLink->handle($request);

        $logActivity->handle(
            $request->office_id,
            $request,
            'user',
            $httpRequest->user()->id,
            ActivityEvent::PortalLinkRegenerated,
            ['portal_link_id' => $link->id],
        );

        return redirect()
            ->route('app.requests.show', $request)
            ->with('success', __('app.requests.regenerated'));
    }

    public function remind(Request $httpRequest, SendManualReminder $sendManualReminder, DocumentRequest $request): RedirectResponse
    {
        Gate::authorize('manage', $request);

        if ($httpRequest->user()->office->isReadOnly()) {
            return back()->with('error', __('app.requests.read_only'));
        }

        $result = $sendManualReminder->handle($request, $httpRequest->user());

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function downloadZip(
        DocumentRequest $request,
        BuildRequestZip $buildRequestZip,
        LogActivity $logActivity,
    ): BinaryFileResponse|RedirectResponse {
        Gate::authorize('download', $request);

        $fileCount = $request->files()->count();

        if ($fileCount === 0) {
            return redirect()
                ->route('app.requests.show', $request)
                ->with('error', __('app.requests.no_files_to_zip'));
        }

        $path = $buildRequestZip->handle($request);
        $slug = Str::limit(Str::slug($request->title), 60, '');
        $fileName = 'awraq-'.($slug !== '' ? $slug : 'request-'.$request->id).'.zip';

        $logActivity->handle(
            $request->office_id,
            $request,
            'user',
            auth()->id(),
            ActivityEvent::ZipDownloaded,
            ['files' => $fileCount],
        );

        return response()
            ->download($path, $fileName, ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend(true);
    }
}
