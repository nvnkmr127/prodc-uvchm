<?php

namespace App\Models;

use App\Traits\WebhookEnabled;
use Illuminate\Database\Eloquent\Model;

class LeaveApplication extends Model
{
    use WebhookEnabled;

    protected $fillable = ['user_id', 'student_id', 'leave_type_id', 'start_date', 'end_date', 'reason', 'status', 'approved_by', 'admin_notes', 'is_half_day'];

    public function leaveType(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(LeaveType::class);
    }
}
