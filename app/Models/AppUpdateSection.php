<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class AppUpdateSection extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia;

    protected $fillable = [
        'app_update_id',
        'title',
        'description',
        'position',
    ];

    public function appUpdate(): BelongsTo
    {
        return $this->belongsTo(AppUpdate::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('media')->useDisk('public');
    }
}
