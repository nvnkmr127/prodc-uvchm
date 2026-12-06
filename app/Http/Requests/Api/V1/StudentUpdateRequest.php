<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StudentUpdateRequest extends FormRequest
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
        $fieldGroup = (string) $this->input('field_group', '');

        $rules = [
            'field_group' => ['required', 'in:address,photo,personal,dob'],
        ];

        if ($fieldGroup === 'photo') {
            $rules['photo'] = ['required', 'image', 'mimes:jpeg,png,jpg', 'max:2048'];
        } elseif ($fieldGroup === 'address') {
            $rules['address'] = ['required', 'string', 'min:10', 'max:500'];
        } elseif ($fieldGroup === 'personal') {
            $rules['mobile_number'] = ['required', 'digits:10'];
            $rules['mobile_type'] = ['required', 'in:student,father'];
        } elseif ($fieldGroup === 'dob') {
            $rules['dob'] = ['required', 'date', 'before:today'];
        }

        return $rules;
    }
}
