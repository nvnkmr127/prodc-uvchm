<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreSyllabusItemRequest extends FormRequest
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
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'course_term_id' => ['nullable', 'integer', 'exists:course_terms,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'unit_number' => ['nullable', 'integer', 'min:1', 'max:500'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'hours' => ['nullable', 'integer', 'min:1', 'max:500'],
            'is_practical' => ['nullable', 'boolean'],
        ];
    }
}
