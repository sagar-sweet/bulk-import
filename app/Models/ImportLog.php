<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ImportLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'filename',
        'type',
        'total_rows',
        'imported_rows',
        'updated_rows',
        'invalid_rows',
        'duplicate_rows',
        'invalid_details',
        'status',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'total_rows' => 'integer',
        'imported_rows' => 'integer',
        'updated_rows' => 'integer',
        'invalid_rows' => 'integer',
        'duplicate_rows' => 'integer',
        'invalid_details' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];
}