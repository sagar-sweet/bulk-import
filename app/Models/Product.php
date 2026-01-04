<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'sku',
        'name',
        'description',
        'price_cents',
        'primary_image_id',
    ];

    protected $casts = [
        'price_cents' => 'integer',
        'primary_image_id' => 'integer',
    ];

    
    public function images(): BelongsToMany
    {
        return $this->belongsToMany(Image::class, 'product_images')
            ->withPivot(['is_primary', 'sort_order'])
            ->withTimestamps()
            ->orderBy('sort_order');
    }

   
    public function primaryImage(): BelongsTo
    {
        return $this->belongsTo(Image::class, 'primary_image_id');
    }

   
    public function getFormattedPriceAttribute(): string
    {
        return '$' . number_format($this->price_cents / 100, 2);
    }
}