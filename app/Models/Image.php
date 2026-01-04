<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Image extends Model
{
    use HasFactory;

    protected $fillable = [
        'upload_id',
        'original_path',
        'variant_256_path',
        'variant_512_path',
        'variant_1024_path',
        'original_width',
        'original_height',
        'format',
    ];

    protected $casts = [
        'original_width' => 'integer',
        'original_height' => 'integer',
    ];

    
    public function upload(): BelongsTo
    {
        return $this->belongsTo(Upload::class, 'upload_id', 'id');
    }

    
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_images')
            ->withPivot(['is_primary', 'sort_order'])
            ->withTimestamps();
    }

   
    public function getAspectRatioAttribute()
    {
        if (!$this->original_width || !$this->original_height) {
            return null;
        }

        return $this->original_width / $this->original_height;
    }
}