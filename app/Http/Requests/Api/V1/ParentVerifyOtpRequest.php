<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class ParentVerifyOtpRequest extends FormRequest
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
            'mobile' => ['required', 'string', 'regex:/^[6-9][0-9]{9}$/'],
            'otp' => ['required', 'string', 'digits:6'],
            'device_name' => ['nullable', 'string', 'max:128'],
        ];
    }
}
