<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePlaidItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->exists('custom_name') || ! is_string($this->input('custom_name'))) {
            return;
        }

        $trimmed = trim($this->input('custom_name'));

        $this->merge([
            'custom_name' => $trimmed === '' ? null : $trimmed,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'custom_name' => ['present', 'nullable', 'string', 'max:60'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'custom_name.present' => 'Enter a name, or leave it blank to use the bank name.',
            'custom_name.max' => 'Name must be 60 characters or fewer.',
        ];
    }
}
