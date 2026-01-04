<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Upload extends Model
{
    use HasFactory, HasUuids;

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'original_filename',
        'mime_type',
        'total_size',
        'uploaded_size',
        'checksum_sha256',
        'storage_path',
        'temp_path',
        'status',
        'error_message',
        'completed_at',
    ];

    protected $casts = [
        'total_size' => 'integer',
        'uploaded_size' => 'integer',
        'completed_at' => 'datetime',
    ];

    
    public function image(): HasOne
    {
        return $this->hasOne(Image::class, 'upload_id', 'id');
    }

    
    public function isComplete(): bool
    {
        return $this->status === 'completed' && $this->uploaded_size === $this->total_size;
    }

   
    public function getProgressPercentage(): float
    {
        if ($this->total_size === 0) {
            return 0;
        }

        return round(($this->uploaded_size / $this->total_size) * 100, 2);
    }
}