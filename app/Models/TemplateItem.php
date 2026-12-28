<?php

namespace App\Models;

use App\Enums\ItemType;
use Database\Factories\TemplateItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'template_id', 'title_ar', 'title_en', 'description_ar', 'description_en',
    'type', 'required', 'options', 'accepted_types', 'max_files', 'sort_order',
])]
class TemplateItem extends Model
{
    /** @use HasFactory<TemplateItemFactory> */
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
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    public function localizedTitle(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        if ($locale === 'ar') {
            return $this->title_ar;
        }

        return $this->title_en ?: $this->title_ar;
    }

    public function localizedDescription(?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();

        if ($locale === 'ar') {
            return $this->description_ar;
        }

        return $this->description_en ?: $this->description_ar;
    }
}
