<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SyncCallsRequest extends FormRequest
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
            'device_id' => ['nullable', 'string', 'max:120'],
            'calls' => ['required', 'array', 'max:200'],
            'calls.*.external_ref' => ['required', 'string', 'max:191'],
            'calls.*.number' => ['required', 'string', 'max:40'],
            'calls.*.direction' => ['required', 'in:outgoing,incoming'],
            'calls.*.started_at' => ['required', 'date'],
            'calls.*.duration_sec' => ['required', 'integer', 'min:0', 'max:86400'],
            'calls.*.sim_label' => ['nullable', 'string', 'max:60'],
            'calls.*.alerted_on_device' => ['nullable', 'boolean'],
        ];
    }
}
