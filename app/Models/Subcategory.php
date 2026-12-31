<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subcategory extends Model
{
    protected $fillable = ['category_id', 'name', 'order'];

    protected static function booted(): void
    {
        static::creating(function (Subcategory $subcategory) {
            if ($subcategory->order === null) {
                $subcategory->order = (int) static::where('category_id', $subcategory->category_id)->max('order') + 1;
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
