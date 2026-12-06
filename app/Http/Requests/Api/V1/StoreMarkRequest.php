<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreMarkRequest extends FormRequest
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
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'course_term_id' => ['nullable', 'integer', 'exists:course_terms,id'],
            'assessment_type' => ['required', 'string', 'in:theory,practical'],
            'exam_name' => ['required', 'string', 'max:120'],
            'marks_obtained' => ['required', 'numeric', 'min:0', 'lte:max_marks'],
            'max_marks' => ['required', 'numeric', 'gt:0', 'max:1000'],
            'remarks' => ['nullable', 'string', 'max:255'],
            'assessed_at' => ['nullable', 'date'],
        ];
    }
}
