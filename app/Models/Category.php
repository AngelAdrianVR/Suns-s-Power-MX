<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    // No usa BelongsToBranch porque las categorías suelen ser globales
    protected $fillable = ['name', 'order'];

    protected static function booted(): void
    {
        static::creating(function (Category $category) {
            if ($category->order === null) {
                $category->order = (int) static::max('order') + 1;
            }
        });
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function subcategories()
    {
        return $this->hasMany(Subcategory::class);
    }
}