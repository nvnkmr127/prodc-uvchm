<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StudentRequestOtpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'enrollment_number' => ['required', 'string', 'max:64'],
            'mobile' => ['required', 'string', 'regex:/^[6-9][0-9]{9}$/'],
        ];
    }
}
