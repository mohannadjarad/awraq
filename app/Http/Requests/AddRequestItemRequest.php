<?php

namespace App\Http\Requests;

use App\Enums\ItemType;
use App\Models\DocumentRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AddRequestItemRequest extends FormRequest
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
            'description' => ['nullable', 'string', 'max:1000'],
            'type' => ['required', Rule::in(ItemType::values())],
            'required' => ['boolean'],
        ];
    }
}
