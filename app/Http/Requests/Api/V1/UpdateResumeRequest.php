<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdateResumeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>|string>
     */
    public function rules(): array
    {
        return [
            'profile' => ['required', 'array'],
            'profile.full_name' => ['nullable', 'string', 'max:255'],
            'profile.headline' => ['nullable', 'string', 'max:255'],
            'profile.email' => ['nullable', 'email', 'max:255'],
            'profile.phone' => ['nullable', 'string', 'max:30'],
            'profile.skills' => ['nullable', 'array'],
            'profile.languages' => ['nullable', 'array'],
            'template_no' => ['nullable', 'integer', 'min:1', 'max:12'],
        ];
    }
}
