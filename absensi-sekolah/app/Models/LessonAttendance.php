<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LessonAttendance extends Model
{
    protected $fillable = [
        'lesson_session_id',
        'student_id',
        'status',
        'scan_time',
        'marked_by',
        'source',
        'method',
        'is_anomaly',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_anomaly' => 'boolean',
        ];
    }

    public function lessonSession(): BelongsTo
    {
        return $this->belongsTo(LessonSession::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by');
    }
}
