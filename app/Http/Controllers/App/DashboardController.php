<?php

namespace App\Http\Controllers\App;

use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Models\DocumentRequest;
use App\Models\Office;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        /** @var Office $office */
        $office = $request->user()->office;

        $now = now($office->timezone ?: 'UTC');

        $activeRequests = $office->requests()
            ->where('status', RequestStatus::Active)
            ->with(['items.files'])
            ->get();

        $activeCount = $activeRequests->count();

        $awaitingCount = $activeRequests
            ->filter(fn (DocumentRequest $documentRequest) => $documentRequest->progressPercent() < 100)
            ->count();

        $completedThisMonth = $office->requests()
            ->where('status', RequestStatus::Completed)
            ->whereBetween('completed_at', [
                $now->copy()->startOfMonth()->utc(),
                $now->copy()->endOfMonth()->utc(),
            ])
            ->count();

        $overdueCount = $office->requests()
            ->where('status', RequestStatus::Active)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $now->toDateString())
            ->count();

        $stats = [
            'active' => $activeCount,
            'awaiting' => $awaitingCount,
            'completed_this_month' => $completedThisMonth,
            'overdue' => $overdueCount,
        ];

        $recentRequests = $office->requests()
            ->with(['client', 'items.files'])
            ->latest()
            ->latest('id')
            ->limit(5)
            ->get();

        $hasClient = $office->clients()->exists();
        $hasRequest = $office->requests()->exists();
        $hasSentRequest = $office->requests()
            ->where('status', '!=', RequestStatus::Draft)
            ->exists();

        $onboarding = [
            [
                'key' => 'office',
                'done' => true,
                'url' => null,
            ],
            [
                'key' => 'client',
                'done' => $hasClient,
                'url' => Route::has('app.clients.create') ? route('app.clients.create') : null,
            ],
            [
                'key' => 'request',
                'done' => $hasRequest,
                'url' => Route::has('app.requests.create') ? route('app.requests.create') : null,
            ],
            [
                'key' => 'send',
                'done' => $hasSentRequest,
                'url' => Route::has('app.requests.index') ? route('app.requests.index') : null,
            ],
        ];

        $onboardingDone = collect($onboarding)->where('done', true)->count();

        return view('app.dashboard', [
            'office' => $office,
            'stats' => $stats,
            'recentRequests' => $recentRequests,
            'onboarding' => $onboarding,
            'onboardingDone' => $onboardingDone,
        ]);
    }
}
