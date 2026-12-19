<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AppUpdate extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'version',
        'category',
        'summary',
        'created_by',
    ];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(AppUpdateSection::class)->orderBy('position')->orderBy('id');
    }

    public function viewers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'app_update_views', 'app_update_id', 'user_id')
            ->withTimestamps();
    }
}
