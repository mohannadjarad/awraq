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
use Illuminate\Validation\ValidationException;

class SendRequest
{
    /**
     * Activate a draft request: create a portal link, schedule reminders and email the client.
     */
    public function handle(DocumentRequest $request, ?User $actor = null): DocumentRequest
    {
        if ($request->status !== RequestStatus::Draft) {
            return $request;
        }

        if ($request->items()->count() === 0) {
            throw ValidationException::withMessages([
                'request' => __('app.requests.need_items'),
            ]);
        }

        DB::transaction(function () use ($request, $actor) {
            $link = app(GeneratePortalLink::class)->handle($request);

            $request->update(['status' => RequestStatus::Active]);

            app(ScheduleReminders::class)->handle($request->refresh());

            app(LogActivity::class)->handle(
                $request->office_id,
                $request,
                'user',
                $actor?->id ?? auth()->id(),
                ActivityEvent::RequestSent,
            );

            if ($request->client?->email) {
                Mail::to($request->client->email)->queue(
                    new RequestInvitationMail($request->fresh(['office', 'client']), $link)
                );
            }
        });

        return $request->refresh();
    }
}
