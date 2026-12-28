<?php

namespace App\Http\Requests;

use App\Models\DocumentRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDocumentRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        $documentRequest = $this->route('request');

        return $documentRequest instanceof DocumentRequest
            && ($this->user()?->can('update', $documentRequest) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'message' => ['nullable', 'string', 'max:2000'],
            'due_date' => ['nullable', 'date'],
            'locale' => ['required', Rule::in(['ar', 'en'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => __('app.fields.title'),
            'message' => __('app.fields.message'),
            'due_date' => __('app.fields.due_date'),
            'locale' => __('app.fields.locale'),
        ];
    }
}
