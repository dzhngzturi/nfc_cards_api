<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'price_cents',
        'type',
        'is_active',
        'category_id',
        'sort_order',
    ];

    protected $casts = [
        'price_cents' => 'integer',
        'is_active' => 'boolean',
        'category_id' => 'integer',
        'sort_order' => 'integer',
    ];

    /**
     * Един продукт има много варианти (цветове/модели + custom).
     */
    public function variants()
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order');
    }

    /**
     * Всеки продукт принадлежи на една категория.
     */
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Полезен scope: само активните продукти.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Ако искаш да пазиш price_cents=0 в products и цената да идва от variant,
     * това помага да не се объркваш.
     */
    public function hasVariants(): bool
    {
        return $this->relationLoaded('variants')
            ? $this->variants->isNotEmpty()
            : $this->variants()->exists();
    }
}
