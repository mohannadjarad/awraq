<?php

namespace App\Models;

use App\Enums\ActivityEvent;
use App\Enums\RequestStatus;
use App\Models\Concerns\BelongsToOffice;
use Database\Factories\DocumentRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'office_id', 'client_id', 'template_id', 'title', 'message',
    'due_date', 'status', 'locale', 'completed_at',
])]
class DocumentRequest extends Model
{
    use BelongsToOffice;

    /** @use HasFactory<DocumentRequestFactory> */
    use HasFactory;

    protected $table = 'requests';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RequestStatus::class,
            'due_date' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(RequestItem::class, 'request_id')->orderBy('sort_order')->orderBy('id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(DocumentFile::class, 'request_id');
    }

    public function portalLinks(): HasMany
    {
        return $this->hasMany(PortalLink::class, 'request_id');
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class, 'request_id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class, 'request_id');
    }

    public function activePortalLink(): ?PortalLink
    {
        return $this->portalLinks()
            ->whereNull('revoked_at')
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->latest('id')
            ->first();
    }

    public function isActive(): bool
    {
        return $this->status === RequestStatus::Active;
    }

    public function isCompleted(): bool
    {
        return $this->status === RequestStatus::Completed;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [RequestStatus::Draft, RequestStatus::Active], true);
    }

    public function requiredItemsCount(): int
    {
        return $this->items->where('required', true)->count();
    }

    public function doneRequiredCount(): int
    {
        return $this->items->where('required', true)->filter(fn (RequestItem $item) => $item->isAnswered())->count();
    }

    public function progressPercent(): int
    {
        $total = $this->requiredItemsCount();

        if ($total === 0) {
            return 0;
        }

        return (int) round($this->doneRequiredCount() / $total * 100);
    }

    /**
     * Whether an office member reopened this request after it was completed.
     */
    public function wasReopened(): bool
    {
        return ActivityLog::withoutGlobalScope('office')
            ->where('request_id', $this->id)
            ->where('event', ActivityEvent::RequestReopened->value)
            ->exists();
    }
}
