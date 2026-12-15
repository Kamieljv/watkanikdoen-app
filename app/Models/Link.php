<?php

namespace App\Models;

use App\Services\ImageOptimizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Link extends Model
{

    public $fillable = [
        'title',
        'subtitle',
        'url',
        'thumbnail',
        'sort_order',
        'status',
    ];

    protected static function booted(): void
    {
        // Convert a new thumbnail to WebP and scale it down (config/images.php)
        static::saving(function (Link $link) {
            if ($link->isDirty('thumbnail') && $link->thumbnail) {
                try {
                    $link->thumbnail = app(ImageOptimizer::class)->optimize($link->thumbnail);
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
        });
    }

    public function getThumbnailUrlAttribute(): ?string
    {
        return $this->thumbnail ? Storage::disk('public')->url($this->thumbnail) : null;
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'ACTIVE');
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order');
    }
}
