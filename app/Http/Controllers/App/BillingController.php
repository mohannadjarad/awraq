<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Office;
use App\Support\PlanLimits;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BillingController extends Controller
{
    public function __construct(private readonly PlanLimits $limits) {}

    public function index(Request $request): View
    {
        /** @var Office $office */
        $office = $request->user()->office;
        $locale = app()->getLocale();

        $usage = [];

        foreach ([PlanLimits::USERS, PlanLimits::ACTIVE_REQUESTS, PlanLimits::STORAGE_MB] as $key) {
            $used = $this->limits->used($office, $key);
            $limit = $this->limits->limit($office, $key);

            $usage[$key] = [
                'used' => $used,
                'limit' => $limit,
                'percent' => $this->limits->percent($office, $key),
                'reached' => $limit > 0 && $used >= $limit,
            ];
        }

        $contactEmail = (string) config('plans.contact_email', 'hello@awraq.app');
        $baseSubject = __('app.billing.contact_subject', ['office' => $office->name]);
        $plans = [];
        $planContactHrefs = [];

        foreach ((array) config('plans.plans', []) as $key => $plan) {
            $name = $locale === 'ar' ? $plan['name_ar'] : $plan['name_en'];

            $plans[$key] = [
                'key' => $key,
                'name' => $name,
                'tagline' => $locale === 'ar' ? ($plan['tagline_ar'] ?? '') : ($plan['tagline_en'] ?? ''),
                'price' => $office->priceFor($key),
                'is_current' => $office->currentPlanKey() === $key,
                'limits' => $plan['limits'],
                'features' => $plan['features'] ?? [],
            ];

            $planContactHrefs[$key] = $this->mailto($contactEmail, $baseSubject.' — '.$name);
        }

        return view('app.billing.index', [
            'office' => $office,
            'usage' => $usage,
            'plans' => $plans,
            'currency' => $office->currency(),
            'contactEmail' => $contactEmail,
            'contactHref' => $this->mailto($contactEmail, $baseSubject),
            'planContactHrefs' => $planContactHrefs,
        ]);
    }

    private function mailto(string $email, string $subject): string
    {
        return 'mailto:'.$email.'?subject='.rawurlencode($subject);
    }
}
