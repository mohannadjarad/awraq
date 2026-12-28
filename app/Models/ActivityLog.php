<?php

namespace App\Models;

use App\Enums\ActivityEvent;
use App\Models\Concerns\BelongsToOffice;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['office_id', 'request_id', 'actor_type', 'actor_id', 'event', 'properties', 'ip', 'user_agent'])]
class ActivityLog extends Model
{
    use BelongsToOffice;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => ActivityEvent::class,
            'properties' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(DocumentRequest::class, 'request_id');
    }

    public function actorName(): string
    {
        return match ($this->actor_type) {
            'user' => User::find($this->actor_id)?->name ?? __('app.system'),
            'client' => $this->request?->client?->name ?? __('app.client'),
            default => __('app.system'),
        };
    }
}
