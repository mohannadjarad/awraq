<?php

namespace App\Actions\Requests;

use App\Actions\Activity\LogActivity;
use App\Enums\ActivityEvent;
use App\Enums\ReminderStatus;
use App\Enums\RequestStatus;
use App\Mail\OfficeActivityMail;
use App\Models\DocumentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class CompleteRequest
{
    /**
     * Mark an active request as completed (called when the client submits all required items).
     */
    public function handle(DocumentRequest $request, string $actorType = 'client', ?int $actorId = null): DocumentRequest
    {
        if (! $request->isActive()) {
            return $request;
        }

        DB::transaction(function () use ($request, $actorType, $actorId) {
            $request->update([
                'status' => RequestStatus::Completed,
                'completed_at' => now(),
            ]);

            $request->reminders()
                ->where('status', ReminderStatus::Pending->value)
                ->update(['status' => ReminderStatus::Skipped->value]);

            if ($actorType === 'client') {
                // The client submitted through the portal: record their submission
                // and let the office owner know by email.
                app(LogActivity::class)->handle($request->office_id, $request, $actorType, $actorId, ActivityEvent::RequestSubmitted);
                app(LogActivity::class)->handle($request->office_id, $request, 'system', null, ActivityEvent::RequestCompleted);

                $owner = $request->office?->owner();

                if ($owner?->email) {
                    // Load the relations without the office scope so a portal
                    // submission still renders correctly if the browser happens
                    // to be signed in to a different office.
                    $fresh = DocumentRequest::withoutGlobalScope('office')
                        ->with([
                            'office',
                            'client' => fn ($query) => $query->withoutGlobalScope('office'),
                            'items.files' => fn ($query) => $query->withoutGlobalScope('office'),
                        ])
                        ->find($request->id) ?? $request;

                    Mail::to($owner->email)->queue(new OfficeActivityMail($fresh, 'submitted'));
                }
            } else {
                // An office member marked the request as completed manually.
                app(LogActivity::class)->handle($request->office_id, $request, $actorType, $actorId, ActivityEvent::RequestCompleted);
            }
        });

        return $request->refresh();
    }
}
