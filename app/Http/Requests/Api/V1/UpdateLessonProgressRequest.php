<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdateLessonProgressRequest extends FormRequest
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
            'watched_seconds' => ['required', 'integer', 'min:0', 'max:86400'],
            'completed' => ['nullable', 'boolean'],
        ];
    }
}
