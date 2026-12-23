<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ProductVariant extends Model
{
    protected $fillable = [
        'product_id',
        'slug',
        'name',
        'price_cents',
        'sort_order',
        'is_active',
        'is_custom_design',
        'images',
        'meta'
    ];

    protected $casts = [
        'price_cents' => 'integer',
        'images' => 'array',
        'meta' => 'array',
        'is_active' => 'boolean',
        'is_custom_design' => 'boolean',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * A variant is available only when it and its parent product are active.
     */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->active()
            ->whereHas('product', fn(Builder $product) => $product->available());
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
