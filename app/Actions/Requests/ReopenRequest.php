<?php

namespace App\Actions\Requests;

use App\Actions\Activity\LogActivity;
use App\Actions\Portal\GeneratePortalLink;
use App\Actions\Reminders\ScheduleReminders;
use App\Enums\ActivityEvent;
use App\Enums\RequestStatus;
use App\Mail\RequestInvitationMail;
use App\Models\DocumentRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class ReopenRequest
{
    /**
     * Reopen a completed/archived request for more documents. Keeps all answers and files.
     */
    public function handle(DocumentRequest $request, ?User $actor = null): DocumentRequest
    {
        if (! in_array($request->status, [RequestStatus::Completed, RequestStatus::Archived], true)) {
            return $request;
        }

        DB::transaction(function () use ($request, $actor) {
            $request->update([
                'status' => RequestStatus::Active,
                'completed_at' => null,
            ]);

            $link = $request->activePortalLink() ?? app(GeneratePortalLink::class)->handle($request);

            app(ScheduleReminders::class)->handle($request->refresh());

            app(LogActivity::class)->handle(
                $request->office_id,
                $request,
                'user',
                $actor?->id ?? auth()->id(),
                ActivityEvent::RequestReopened,
            );

            if ($request->client?->email) {
                Mail::to($request->client->email)->queue(
                    new RequestInvitationMail($request->fresh(['office', 'client']), $link, reopened: true)
                );
            }
        });

        return $request->refresh();
    }
}
