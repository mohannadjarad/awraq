<?php

namespace App\Actions\Billing;

use App\Actions\Activity\LogActivity;
use App\Enums\ActivityEvent;
use App\Models\Office;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Manual plan activation for design partners (invoice / direct transfer)
 * until Paddle checkout is live. Sets the paid plan and its end date, which
 * takes precedence over any running trial, and records an audit entry.
 */
class ActivatePlan
{
    public function __construct(private readonly LogActivity $logActivity) {}

    public function handle(Office $office, string $plan, ?CarbonInterface $endsAt = null): Office
    {
        if (! is_array(config("plans.plans.{$plan}"))) {
            throw new InvalidArgumentException("Unknown plan [{$plan}].");
        }

        $endsAt = $endsAt?->copy()->utc();

        return DB::transaction(function () use ($office, $plan, $endsAt) {
            $now = now();
            $settings = is_array($office->settings) ? $office->settings : [];

            $settings['plan_activated_at'] = $now->toIso8601String();
            $settings['plan_activation'] = 'manual';
            $settings['plan_activated_plan'] = $plan;

            $office->forceFill([
                'plan' => $plan,
                'plan_ends_at' => $endsAt,
                'settings' => $settings,
            ])->save();

            $properties = ['plan' => $plan, 'source' => 'manual'];

            if ($endsAt !== null) {
                $properties['plan_ends_at'] = $endsAt->toIso8601String();
            }

            $this->logActivity->handle(
                officeId: $office->id,
                request: null,
                actorType: 'system',
                actorId: null,
                event: ActivityEvent::PlanActivated,
                properties: $properties,
            );

            return $office->refresh();
        });
    }
}
