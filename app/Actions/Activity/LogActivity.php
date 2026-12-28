<?php

namespace App\Actions\Activity;

use App\Enums\ActivityEvent;
use App\Models\ActivityLog;
use App\Models\DocumentRequest;

class LogActivity
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public function handle(
        int $officeId,
        ?DocumentRequest $request,
        string $actorType,
        ?int $actorId,
        ActivityEvent $event,
        array $properties = [],
    ): ActivityLog {
        return ActivityLog::withoutGlobalScope('office')->create([
            'office_id' => $officeId,
            'request_id' => $request?->id,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'event' => $event,
            'properties' => $properties ?: null,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
            'user_agent' => app()->runningInConsole() ? null : request()->userAgent(),
        ]);
    }
}
