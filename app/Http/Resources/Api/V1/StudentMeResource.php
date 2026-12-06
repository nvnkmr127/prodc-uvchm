<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Student
 */
class StudentMeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'enrollment_number' => $this->enrollment_number,
            'name' => $this->name,
            'email' => $this->email,
            'student_mobile' => $this->student_mobile,
            'status' => $this->status,
            'batch_id' => $this->batch_id,
            'photo_url' => $this->photo_url ?? null,
        ];
    }
}
