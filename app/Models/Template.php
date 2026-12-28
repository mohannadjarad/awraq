<?php

namespace App\Models;

use App\Enums\Market;
use Database\Factories\TemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Lang;

#[Fillable([
    'office_id', 'market', 'category', 'is_system',
    'name_ar', 'name_en', 'description_ar', 'description_en',
])]
class Template extends Model
{
    /** @use HasFactory<TemplateFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'market' => Market::class,
        ];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(TemplateItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Requests created from this template. Requests carry the office global
     * scope, so counts are always limited to the current office.
     */
    public function requests(): HasMany
    {
        return $this->hasMany(DocumentRequest::class, 'template_id');
    }

    /**
     * System templates plus the office's own templates.
     */
    public function scopeAvailableTo(Builder $query, Office $office): Builder
    {
        return $query->where(function (Builder $query) use ($office) {
            $query->where('office_id', $office->id)
                ->orWhere('is_system', true);
        });
    }

    public function isOwnedBy(Office $office): bool
    {
        return ! $this->is_system && $this->office_id === $office->id;
    }

    public function canBeEditedBy(User $user): bool
    {
        return ! $this->is_system && $user->office_id !== null && $this->office_id === $user->office_id;
    }

    public function localizedName(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        if ($locale === 'ar') {
            return $this->name_ar;
        }

        return $this->name_en ?: $this->name_ar;
    }

    public function localizedDescription(?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();

        if ($locale === 'ar') {
            return $this->description_ar;
        }

        return $this->description_en ?: $this->description_ar;
    }

    /**
     * Human label for the category key (falls back to the raw value for
     * custom categories typed by an office).
     */
    public function categoryLabel(): string
    {
        $category = $this->category ?: 'general';
        $key = 'app.templates.categories.'.$category;

        return Lang::has($key) ? __($key) : $category;
    }
}
