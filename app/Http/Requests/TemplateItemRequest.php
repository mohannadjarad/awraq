<?php

namespace App\Http\Requests;

use App\Enums\ItemType;
use App\Models\Template;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TemplateItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        $template = $this->route('template');

        return $template instanceof Template
            && ($this->user()?->can('update', $template) ?? false);
    }

    /**
     * Convert the one-option-per-line textarea into a clean options array
     * (only for choice-list items; every other type ignores options).
     */
    protected function prepareForValidation(): void
    {
        $options = null;

        if ($this->input('type') === ItemType::Select->value) {
            $raw = $this->input('options_text');
            $lines = is_string($raw) ? preg_split('/\r\n|\r|\n/', $raw) : [];

            $options = collect($lines ?: [])
                ->map(fn (string $line): string => trim($line))
                ->filter(fn (string $line): bool => $line !== '')
                ->unique()
                ->values()
                ->all();
        }

        $this->merge(['options' => $options]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isSelect = $this->input('type') === ItemType::Select->value;

        return [
            'title_ar' => ['required', 'string', 'max:255'],
            'title_en' => ['nullable', 'string', 'max:255'],
            'description_ar' => ['nullable', 'string', 'max:1000'],
            'description_en' => ['nullable', 'string', 'max:1000'],
            'type' => ['required', Rule::in(ItemType::values())],
            'required' => ['sometimes', 'boolean'],
            'options_text' => ['nullable', 'string', 'max:4000'],
            'options' => $isSelect
                ? ['required', 'array', 'min:2']
                : ['nullable'],
            'options.*' => ['string', 'max:120'],
            'accepted_types' => ['nullable', 'array'],
            'accepted_types.*' => ['string', Rule::in(config('portal.accepted_mimes', []))],
            'max_files' => [
                'nullable',
                'integer',
                'min:1',
                'max:'.(int) config('portal.max_files_per_item', 10),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title_ar' => __('app.fields.title_ar'),
            'title_en' => __('app.fields.title_en'),
            'description_ar' => __('app.fields.item_description_ar'),
            'description_en' => __('app.fields.item_description_en'),
            'type' => __('app.fields.item_type'),
            'required' => __('app.fields.required'),
            'options' => __('app.fields.options'),
            'options_text' => __('app.fields.options'),
            'accepted_types' => __('app.fields.accepted_types'),
            'max_files' => __('app.fields.max_files'),
        ];
    }
}
