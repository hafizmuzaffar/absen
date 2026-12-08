<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentParent extends Model
{
    use HasUuids;

    protected $fillable = [
        'student_id',
        'parent_id',
        'relationship',
        'is_primary',
        'is_notification_recipient',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'is_notification_recipient' => 'boolean',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function parentProfile(): BelongsTo
    {
        return $this->belongsTo(ParentModel::class, 'parent_id');
    }
}
