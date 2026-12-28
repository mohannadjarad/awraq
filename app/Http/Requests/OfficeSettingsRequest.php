<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OfficeSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'country' => ['required', Rule::in(['sa', 'eg', 'other'])],
            'default_locale' => ['required', Rule::in(['ar', 'en'])],
            'timezone' => ['required', 'timezone'],
            'brand_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'remove_logo' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('app.fields.office_name'),
            'country' => __('app.fields.country'),
            'default_locale' => __('app.fields.language'),
            'timezone' => __('app.fields.timezone'),
            'brand_color' => __('app.fields.brand_color'),
            'logo' => __('app.fields.logo'),
        ];
    }
}
