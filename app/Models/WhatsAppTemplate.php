<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class WhatsAppTemplate extends Model
{
    use HasUuids;

    protected $table = 'whatsapp_templates';

    protected $fillable = ['name', 'type', 'template_body', 'language', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
