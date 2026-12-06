<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StudentVerifyOtpRequest extends FormRequest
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
            'otp' => ['required', 'string', 'digits:6'],
            'device_id' => ['required', 'string', 'max:128'],
            'device_name' => ['required', 'string', 'max:128'],
        ];
    }
}
