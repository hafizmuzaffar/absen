<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    protected $fillable = [
        'nis',
        'name',
        'class_id',
        'qr_token',
        'qr_version',
        'photo_path',
    ];

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function parents(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'parents_students', 'student_id', 'parent_id')
            ->withPivot('invite_code', 'linked_at');
    }

    public function gateAttendances(): HasMany
    {
        return $this->hasMany(GateAttendance::class);
    }
}
