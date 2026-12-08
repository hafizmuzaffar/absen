<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceLog extends Model
{
    protected $fillable = [
        'table_name',
        'record_id',
        'user_id',
        'action',
        'old_values',
        'new_values',
    ];
}
