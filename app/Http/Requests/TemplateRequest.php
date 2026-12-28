<?php

namespace App\Http\Requests;

use App\Enums\Market;
use App\Models\Template;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $template = $this->route('template');

        if ($template instanceof Template) {
            return $this->user()?->can('update', $template) ?? false;
        }

        return $this->user()?->can('create', Template::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name_ar' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'description_ar' => ['nullable', 'string', 'max:2000'],
            'description_en' => ['nullable', 'string', 'max:2000'],
            'market' => ['required', Rule::in(array_map(fn (Market $market) => $market->value, Market::cases()))],
            'category' => ['required', 'string', 'max:60'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name_ar' => __('app.fields.name_ar'),
            'name_en' => __('app.fields.name_en'),
            'description_ar' => __('app.fields.description_ar'),
            'description_en' => __('app.fields.description_en'),
            'market' => __('app.fields.market'),
            'category' => __('app.fields.category'),
        ];
    }
}
