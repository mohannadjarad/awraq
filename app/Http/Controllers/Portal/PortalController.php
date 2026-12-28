<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Activity\LogActivity;
use App\Enums\ActivityEvent;
use App\Http\Controllers\Controller;
use App\Mail\OfficeActivityMail;
use App\Models\DocumentRequest;
use App\Models\PortalLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class PortalController extends Controller
{
    public function show(Request $request, LogActivity $logActivity): View
    {
        $link = $request->attributes->get('portal_link');
        $documentRequest = $request->attributes->get('portal_request');

        abort_unless($link instanceof PortalLink && $documentRequest instanceof DocumentRequest, 404);

        $locale = (string) $request->attributes->get('portal_locale', app()->getLocale());
        $office = $documentRequest->office;

        $link->forceFill(['last_accessed_at' => now()])->save();

        if ($documentRequest->isActive()) {
            $this->recordFirstView($request, $documentRequest, $link, $logActivity);
        }

        return view('portal.show', [
            'link' => $link,
            'portalToken' => $link->plainToken(),
            'documentRequest' => $documentRequest,
            'office' => $office,
            'client' => $documentRequest->client,
            'locale' => $locale,
            'switchUrls' => (array) $request->attributes->get('portal_switch_urls', []),
        ]);
    }

    /**
     * Log the portal visit and notify the office once per link per session so
     * refreshing the page does not spam the owner's inbox.
     */
    private function recordFirstView(
        Request $request,
        DocumentRequest $documentRequest,
        PortalLink $link,
        LogActivity $logActivity,
    ): void {
        $sessionKey = 'portal.viewed.'.$link->id;

        if ($request->session()->has($sessionKey)) {
            return;
        }

        $request->session()->put($sessionKey, true);

        $logActivity->handle(
            $documentRequest->office_id,
            $documentRequest,
            'client',
            null,
            ActivityEvent::RequestViewed,
            ['portal' => true, 'link_id' => $link->id],
        );

        $owner = $documentRequest->office?->owner();

        if ($owner?->email) {
            Mail::to($owner->email)->queue(new OfficeActivityMail($documentRequest, 'viewed'));
        }
    }
}
