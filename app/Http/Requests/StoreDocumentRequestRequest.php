<?php

namespace App\Http\Requests;

use App\Models\DocumentRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDocumentRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', DocumentRequest::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $office = $this->user()->office;

        return [
            'client_id' => [
                'required',
                Rule::exists('clients', 'id')->where('office_id', $office->id),
            ],
            'template_id' => [
                'nullable',
                Rule::exists('templates', 'id')->where(function ($query) use ($office) {
                    $query->where('office_id', $office->id)->orWhere('is_system', true);
                }),
            ],
            'title' => ['required', 'string', 'max:255'],
            'message' => ['nullable', 'string', 'max:2000'],
            'due_date' => ['nullable', 'date', 'after_or_equal:today'],
            'locale' => ['required', Rule::in(['ar', 'en'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'client_id' => __('app.fields.client'),
            'template_id' => __('app.fields.template'),
            'title' => __('app.fields.title'),
            'message' => __('app.fields.message'),
            'due_date' => __('app.fields.due_date'),
            'locale' => __('app.fields.locale'),
        ];
    }
}
