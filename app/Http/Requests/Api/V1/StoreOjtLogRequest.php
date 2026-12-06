<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreOjtLogRequest extends FormRequest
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
            'hotel' => ['required', 'string', 'max:255'],
            'department' => ['required', 'string', 'max:120'],
            'log_date' => ['required', 'date'],
            'activities' => ['required', 'string', 'max:4000'],
        ];
    }
}
