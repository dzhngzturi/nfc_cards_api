<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductVariant extends Model
{
    protected $fillable = [
        'product_id','slug','name','price_cents','sort_order','is_active',
        'is_custom_design','images','meta'
    ];

    protected $casts = [
        'images' => 'array',
        'meta' => 'array',
        'is_active' => 'boolean',
        'is_custom_design' => 'boolean',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
