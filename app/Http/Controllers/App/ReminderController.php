<?php

namespace App\Http\Controllers\App;

use App\Actions\Reminders\AddReminder;
use App\Actions\Reminders\RescheduleReminder;
use App\Actions\Reminders\SkipReminder;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReminderRequest;
use App\Models\DocumentRequest;
use App\Models\Reminder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReminderController extends Controller
{
    public function store(
        ReminderRequest $formRequest,
        AddReminder $addReminder,
        DocumentRequest $request,
    ): RedirectResponse {
        Gate::authorize('manage', $request);

        if ($formRequest->user()->office->isReadOnly()) {
            return redirect()->route('app.requests.show', $request)->with('error', __('app.requests.read_only'));
        }

        if (! $request->isActive()) {
            return redirect()->route('app.requests.show', $request)->with('error', __('app.requests.reminders_only_active'));
        }

        $reminder = $addReminder->handle($request, $formRequest->scheduledAtUtc(), $formRequest->user());

        if (! $reminder) {
            return redirect()->route('app.requests.show', $request)->with('error', __('app.requests.reminders_only_active'));
        }

        return redirect()
            ->route('app.requests.show', $request)
            ->with('success', __('app.requests.reminder_added'));
    }

    public function update(
        ReminderRequest $formRequest,
        RescheduleReminder $rescheduleReminder,
        DocumentRequest $request,
        Reminder $reminder,
    ): RedirectResponse {
        Gate::authorize('manage', $request);

        abort_unless($reminder->request_id === $request->id, 404);

        if ($formRequest->user()->office->isReadOnly()) {
            return redirect()->route('app.requests.show', $request)->with('error', __('app.requests.read_only'));
        }

        $changed = $rescheduleReminder->handle($request, $reminder, $formRequest->scheduledAtUtc(), $formRequest->user());

        return redirect()
            ->route('app.requests.show', $request)
            ->with(
                $changed ? 'success' : 'error',
                $changed ? __('app.requests.reminder_rescheduled') : __('app.requests.reminder_not_editable'),
            );
    }

    public function skip(
        Request $httpRequest,
        SkipReminder $skipReminder,
        DocumentRequest $request,
        Reminder $reminder,
    ): RedirectResponse {
        Gate::authorize('manage', $request);

        abort_unless($reminder->request_id === $request->id, 404);

        if ($httpRequest->user()->office->isReadOnly()) {
            return redirect()->route('app.requests.show', $request)->with('error', __('app.requests.read_only'));
        }

        $skipped = $skipReminder->handle($request, $reminder, $httpRequest->user());

        return redirect()
            ->route('app.requests.show', $request)
            ->with(
                $skipped ? 'success' : 'error',
                $skipped ? __('app.requests.reminder_skipped_done') : __('app.requests.reminder_not_editable'),
            );
    }
}
