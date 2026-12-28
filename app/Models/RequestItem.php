<?php

namespace App\Models;

use App\Enums\ItemType;
use Database\Factories\RequestItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'request_id', 'source_template_item_id', 'title', 'description', 'type',
    'required', 'options', 'accepted_types', 'max_files', 'sort_order',
    'response_value', 'answered_at', 'approved_at',
])]
class RequestItem extends Model
{
    /** @use HasFactory<RequestItemFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ItemType::class,
            'required' => 'boolean',
            'options' => 'array',
            'accepted_types' => 'array',
            'max_files' => 'integer',
            'sort_order' => 'integer',
            'answered_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(DocumentRequest::class, 'request_id');
    }

    public function sourceTemplateItem(): BelongsTo
    {
        return $this->belongsTo(TemplateItem::class, 'source_template_item_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(DocumentFile::class, 'request_item_id');
    }

    public function isAnswered(): bool
    {
        if ($this->type === ItemType::File) {
            if ($this->relationLoaded('files')) {
                return $this->files->isNotEmpty();
            }

            return $this->files()->exists();
        }

        if ($this->type === ItemType::Checkbox) {
            return (string) $this->response_value === '1';
        }

        return filled($this->response_value);
    }

    public function acceptedMimeList(): array
    {
        $types = $this->accepted_types;

        if (! is_array($types) || $types === []) {
            $types = config('portal.accepted_mimes', []);
        }

        return array_values(array_filter(array_map(
            fn ($type) => strtolower(trim((string) $type)),
            $types
        )));
    }

    /**
     * How many files this item may hold: the item's own limit, capped by the
     * portal-wide maximum.
     */
    public function maxFilesLimit(): int
    {
        $configured = max(1, (int) config('portal.max_files_per_item', 10));
        $itemMax = (int) ($this->max_files ?: $configured);

        return max(1, min($itemMax, $configured));
    }
}
