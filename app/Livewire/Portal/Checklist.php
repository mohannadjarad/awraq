<?php

namespace App\Livewire\Portal;

use App\Actions\Activity\LogActivity;
use App\Actions\Portal\RemovePortalFile;
use App\Actions\Portal\UploadPortalFile;
use App\Actions\Requests\CompleteRequest;
use App\Enums\ActivityEvent;
use App\Enums\ItemType;
use App\Mail\OfficeActivityMail;
use App\Models\DocumentFile;
use App\Models\DocumentRequest;
use App\Models\PortalLink;
use App\Models\RequestItem;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Mobile-first checklist for the no-login client portal.
 *
 * Every interaction is token-scoped: the link is re-resolved from the opaque
 * token on each request and the tenant is derived only from its request chain
 * (never from client-supplied IDs). Answers and files are saved immediately so
 * the client can resume later from the same link.
 */
class Checklist extends Component
{
    use WithFileUploads;

    #[Locked]
    public string $token = '';

    #[Locked]
    public string $locale = 'ar';

    /** @var array<int|string, mixed> */
    public array $answers = [];

    /** @var array<int|string, mixed> */
    public array $uploads = [];

    /** @var array<int|string, bool> */
    public array $saved = [];

    public ?string $flash = null;

    public function boot(): void
    {
        $this->applyLocale();
    }

    public function mount(string $token, string $locale = 'ar'): void
    {
        $this->token = $token;
        $this->locale = in_array($locale, ['ar', 'en'], true) ? $locale : 'ar';
        $this->applyLocale();

        $request = $this->resolveRequest();

        abort_unless($request !== null, 404);

        foreach ($request->items as $item) {
            if ($item->type === ItemType::File) {
                continue;
            }

            $this->answers[$item->id] = $item->type === ItemType::Checkbox
                ? (string) $item->response_value === '1'
                : (string) ($item->response_value ?? '');
        }
    }

    public function updatedAnswers(mixed $value, string|int|null $key = null): void
    {
        if ($key === null || $key === '' || ! is_numeric($key)) {
            return;
        }

        $this->saved = [];
        $this->flash = null;

        $this->saveAnswer((int) $key);
    }

    public function updatedUploads(mixed $value, string|int|null $key = null): void
    {
        if ($key === null || $key === '' || ! is_numeric($key)) {
            $this->uploads = [];

            return;
        }

        $this->processUploads((int) $key);
    }

    public function removeFile(int $fileId): void
    {
        $this->applyLocale();
        $this->flash = null;

        $request = $this->resolveRequest();
        $file = $request
            ? DocumentFile::withoutGlobalScope('office')
                ->where('office_id', $request->office_id)
                ->where('request_id', $request->id)
                ->find($fileId)
            : null;

        if (! $request || ! $file) {
            $this->addError('remove.'.$fileId, __('app.portal.errors.file_not_found'));

            return;
        }

        $errorKey = 'upload.'.$file->request_item_id;
        $this->resetErrorBag($errorKey);
        $this->resetErrorBag('remove.'.$fileId);

        if (! $request->isActive()) {
            $this->addError($errorKey, __('app.portal.errors.request_not_active'));

            return;
        }

        $itemId = (int) $file->request_item_id;

        if (app(RemovePortalFile::class)->handle($request, $file)) {
            unset($this->saved[$itemId]);
            $this->flash = __('app.portal.file_removed');
        } else {
            $this->addError($errorKey, __('app.portal.errors.file_not_found'));
        }
    }

    public function submit(): void
    {
        $this->applyLocale();
        $this->flash = null;
        $this->resetErrorBag('submit');

        $request = $this->resolveRequest();

        if (! $request || ! $request->isActive()) {
            $this->addError('submit', __('app.portal.errors.request_not_active'));

            return;
        }

        // Persist any pending inputs (e.g. text typed right before clicking
        // submit) before deciding whether the request is complete.
        if (! $this->persistPendingAnswers($request)) {
            $this->addError('submit', __('app.portal.submit_missing'));

            return;
        }

        $request = $this->resolveRequest();

        if (! $request || ! $request->isActive()) {
            $this->addError('submit', __('app.portal.errors.request_not_active'));

            return;
        }

        if ($request->doneRequiredCount() < $request->requiredItemsCount()) {
            $this->addError('submit', __('app.portal.submit_missing'));

            return;
        }

        app(CompleteRequest::class)->handle($request, 'client', null);

        $this->redirectRoute('portal.show', [
            'token' => $this->token,
            'lang' => $this->locale,
        ]);
    }

    public function render(): View
    {
        $this->applyLocale();

        $request = $this->resolveRequest();

        $data = [
            'available' => false,
            'completed' => false,
            'documentRequest' => $request,
            'office' => $request?->office,
            'locale' => $this->locale,
            'items' => collect(),
            'totalRequired' => 0,
            'doneRequired' => 0,
            'progress' => 0,
            'canSubmit' => false,
            'wasReopened' => false,
            'maxFilesPerItem' => max(1, (int) config('portal.max_files_per_item', 10)),
            'maxSizeLabel' => $this->maxSizeLabel(),
            'portalToken' => $this->token,
        ];

        if ($request && $request->isCompleted()) {
            $data['available'] = true;
            $data['completed'] = true;
            $data['items'] = $request->items;

            return view('livewire.portal.checklist', $data);
        }

        if ($request && $request->isActive()) {
            $totalRequired = $request->requiredItemsCount();
            $doneRequired = $request->doneRequiredCount();

            $data['available'] = true;
            $data['items'] = $request->items;
            $data['totalRequired'] = $totalRequired;
            $data['doneRequired'] = $doneRequired;
            $data['progress'] = $totalRequired > 0 ? (int) round($doneRequired / $totalRequired * 100) : 100;
            $data['canSubmit'] = $doneRequired >= $totalRequired;
            $data['wasReopened'] = $request->wasReopened();
        }

        return view('livewire.portal.checklist', $data);
    }

    private function applyLocale(): void
    {
        if (in_array($this->locale, ['ar', 'en'], true)) {
            app()->setLocale($this->locale);
        }
    }

    private function resolveRequest(): ?DocumentRequest
    {
        $link = $this->token !== '' ? PortalLink::findByToken($this->token) : null;

        if (! $link || ! $link->isActive()) {
            return null;
        }

        return $link->resolveRequest();
    }

    private function saveAnswer(int $itemId, bool $quiet = false): bool
    {
        $errorKey = 'answer.'.$itemId;
        $request = $this->resolveRequest();

        if (! $request || ! $request->isActive()) {
            $this->addError($errorKey, __('app.portal.errors.request_not_active'));

            return false;
        }

        $item = $request->items->firstWhere('id', $itemId);

        if (! $item instanceof RequestItem || $item->type === ItemType::File) {
            $this->addError($errorKey, __('app.portal.errors.invalid_item'));

            return false;
        }

        // [persist, normalized value, error key]. Clearing a field (or unchecking
        // a checkbox) is persisted even when it is required, so the stored state
        // always mirrors what the client sees.
        [$persist, $normalized, $error] = $this->validateAnswer($item, $this->answers[$itemId] ?? null);

        if ($error !== null) {
            $this->addError($errorKey, __('app.portal.errors.'.$error));
            unset($this->saved[$itemId]);
        } else {
            $this->resetErrorBag($errorKey);
        }

        if ($persist) {
            $wasAnswered = $item->isAnswered();
            $changed = (string) ($item->response_value ?? '') !== (string) ($normalized ?? '');

            if ($changed) {
                $item->response_value = $normalized;
                $item->answered_at = $normalized !== null ? ($item->answered_at ?? now()) : null;
                $item->save();

                app(LogActivity::class)->handle(
                    $request->office_id,
                    $request,
                    'client',
                    null,
                    ActivityEvent::ItemAnswered,
                    [
                        'item_id' => $item->id,
                        'title' => $item->title,
                        'type' => $item->type->value,
                    ],
                );

                // Email the office only when an item becomes answered for the
                // first time, so editing an answer does not spam the inbox.
                if (! $wasAnswered && $item->isAnswered()) {
                    $this->notifyOffice($request, 'answered');
                }
            }
        }

        if ($error === null && ! $quiet) {
            $this->saved[$itemId] = true;
        }

        return $error === null;
    }

    /**
     * Persist answers that differ from what is stored (used before submit).
     */
    private function persistPendingAnswers(DocumentRequest $request): bool
    {
        $ok = true;

        foreach ($request->items as $item) {
            if ($item->type === ItemType::File) {
                continue;
            }

            $raw = $this->answers[$item->id] ?? null;
            $incoming = $item->type === ItemType::Checkbox
                ? in_array($raw, [true, 1, '1', 'true', 'on'], true)
                : (is_scalar($raw) ? trim((string) $raw) : '');
            $current = $item->type === ItemType::Checkbox
                ? (string) $item->response_value === '1'
                : (string) ($item->response_value ?? '');

            if ($incoming === $current) {
                continue;
            }

            if (! $this->saveAnswer($item->id, true)) {
                $ok = false;
            }
        }

        return $ok;
    }

    /**
     * @return array{0: bool, 1: ?string, 2: ?string} [persist, normalized value, error key]
     */
    private function validateAnswer(RequestItem $item, mixed $raw): array
    {
        if ($item->type === ItemType::Checkbox) {
            $checked = in_array($raw, [true, 1, '1', 'true', 'on'], true);

            return [
                true,
                $checked ? '1' : null,
                $item->required && ! $checked ? 'required' : null,
            ];
        }

        $value = is_scalar($raw) ? trim((string) $raw) : '';

        if ($value === '') {
            return [true, null, $item->required ? 'required' : null];
        }

        switch ($item->type) {
            case ItemType::Text:
                if (mb_strlen($value) > 255) {
                    return [false, null, 'too_long'];
                }
                break;

            case ItemType::Textarea:
                if (mb_strlen($value) > 5000) {
                    return [false, null, 'too_long'];
                }
                break;

            case ItemType::Number:
                if (! is_numeric($value)) {
                    return [false, null, 'not_number'];
                }
                break;

            case ItemType::Date:
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

                if (! $date || $date->format('Y-m-d') !== $value) {
                    return [false, null, 'not_date'];
                }
                break;

            case ItemType::Select:
                $options = array_map(
                    fn ($option) => (string) $option,
                    is_array($item->options) ? $item->options : [],
                );

                if (! in_array($value, $options, true)) {
                    return [false, null, 'not_option'];
                }
                break;

            default:
                return [false, null, 'invalid_value'];
        }

        return [true, $value, null];
    }

    private function processUploads(int $itemId): void
    {
        $this->applyLocale();
        $this->saved = [];
        $this->flash = null;

        $raw = $this->uploads[$itemId] ?? [];
        $files = is_array($raw) ? array_values($raw) : ($raw ? [$raw] : []);

        if ($files === []) {
            $this->uploads[$itemId] = [];

            return;
        }

        $errorKey = 'upload.'.$itemId;
        $this->resetErrorBag($errorKey);

        $request = null;
        $errors = [];
        $uploaded = 0;

        try {
            $request = $this->resolveRequest();

            if (! $request || ! $request->isActive()) {
                $this->addError($errorKey, __('app.portal.errors.request_not_active'));

                return;
            }

            $item = $request->items->firstWhere('id', $itemId);

            if (! $item instanceof RequestItem || ! $item->type->isFile()) {
                $this->addError($errorKey, __('app.portal.errors.invalid_item'));

                return;
            }

            $action = app(UploadPortalFile::class);

            foreach ($files as $file) {
                if (! $file instanceof UploadedFile) {
                    continue;
                }

                $result = $action->handle($request, $item, $file);

                if ($result === null) {
                    $uploaded++;

                    continue;
                }

                $message = __('app.portal.errors.'.$result['error'], $result['params'] ?? []);
                $errors[$message] = $message;
            }
        } finally {
            foreach ($files as $file) {
                if ($file instanceof UploadedFile && method_exists($file, 'delete')) {
                    try {
                        $file->delete();
                    } catch (Throwable) {
                        // Temporary uploads are swept on the next cleanup run.
                    }
                }
            }

            $this->uploads[$itemId] = [];
        }

        if ($errors !== []) {
            $this->addError($errorKey, implode(' ', array_values($errors)));
        }

        if ($uploaded > 0 && $request) {
            $this->flash = __('app.portal.upload_success');

            if (! $request->isActive()) {
                // The request may have been completed concurrently; nothing
                // more to notify in that case.
                return;
            }

            $this->notifyOffice($request, 'uploaded');
        }
    }

    private function maxSizeLabel(): string
    {
        $kilobytes = max(1, (int) config('portal.max_upload_kb', 25600));
        $megabytes = $kilobytes / 1024;

        return rtrim(rtrim(number_format($megabytes, 1, '.', ''), '0'), '.').' MB';
    }

    private function notifyOffice(DocumentRequest $request, string $event): void
    {
        $owner = $request->office?->owner();

        if ($owner?->email) {
            Mail::to($owner->email)->queue(new OfficeActivityMail($request, $event));
        }
    }
}
