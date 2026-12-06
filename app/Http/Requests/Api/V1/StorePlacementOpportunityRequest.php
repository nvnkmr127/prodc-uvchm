<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StorePlacementOpportunityRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:255'],
            'employer' => ['required', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:job,internship'],
            'description' => ['nullable', 'string', 'max:4000'],
            'eligibility' => ['nullable', 'array'],
            'eligibility.min_attendance' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'eligibility.zero_dues' => ['nullable', 'boolean'],
            'eligibility.course_ids' => ['nullable', 'array'],
            'eligibility.course_ids.*' => ['integer', 'exists:courses,id'],
            'deadline' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
