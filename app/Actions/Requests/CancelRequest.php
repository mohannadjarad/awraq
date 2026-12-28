<?php

namespace App\Actions\Requests;

use App\Actions\Activity\LogActivity;
use App\Enums\ActivityEvent;
use App\Enums\ReminderStatus;
use App\Enums\RequestStatus;
use App\Models\DocumentRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CancelRequest
{
    public function handle(DocumentRequest $request, ?User $actor = null): DocumentRequest
    {
        if (in_array($request->status, [RequestStatus::Cancelled, RequestStatus::Completed], true)) {
            return $request;
        }

        DB::transaction(function () use ($request, $actor) {
            $request->update(['status' => RequestStatus::Cancelled]);

            $request->reminders()
                ->where('status', ReminderStatus::Pending->value)
                ->update(['status' => ReminderStatus::Skipped->value]);

            $request->portalLinks()->whereNull('revoked_at')->update(['revoked_at' => now()]);

            app(LogActivity::class)->handle(
                $request->office_id,
                $request,
                'user',
                $actor?->id ?? auth()->id(),
                ActivityEvent::RequestCancelled,
            );
        });

        return $request->refresh();
    }
}
