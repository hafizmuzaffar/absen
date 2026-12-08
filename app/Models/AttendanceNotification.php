<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceNotification extends Model
{
    use HasUuids;

    protected $fillable = [
        'attendance_id',
        'parent_id',
        'notification_type',
        'status',
        'provider_message_id',
        'sent_at',
        'failed_at',
        'error_message',
        'retry_count',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }

    public function parentProfile(): BelongsTo
    {
        return $this->belongsTo(ParentModel::class, 'parent_id');
    }
}
