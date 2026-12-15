<?php

namespace App\Models;

use App\Services\ImageOptimizer;
use Illuminate\Database\Eloquent\Model;
use App\Models\ReferentieType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use MWGuerra\FileManager\Models\FileSystemItem;

class Referentie extends Model
{
    use HasFactory;

    protected $table = 'referenties';

    protected $appends = [
        'image_url',
        'image_card_url',
    ];

    /** @var array<string, mixed> */
    private array $imageCache = [];

    protected $fillable = [
        'title',
        'url',
        'description',
        'status',
    ];

    protected $with = [
        'themes:id,name,color',
    ];

    public function referentie_types()
    {
        return $this->belongsToMany(ReferentieType::class, 'referentie_referentie_type');
    }

    public function themes()
    {
        return $this->belongsToMany(Theme::class);
    }

    public function image()
    {
        return $this->morphToMany(FileSystemItem::class, 'model', 'file_has_models', 'model_id', 'file_id');
    }

    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }

    /**
     * Path of the image on the public disk; looked up once per model.
     */
    public function imagePath(): ?string
    {
        if (!array_key_exists('imagePath', $this->imageCache)) {
            $this->imageCache['imagePath'] = $this->image()->where('file_type', 'image')->first()?->storage_path;
        }

        return $this->imageCache['imagePath'];
    }

    public function getImageUrlAttribute()
    {
        $path = $this->imagePath();
        return $path ? asset('storage/' . $path) : null;
    }

    /**
     * The smaller card version of the image (config images.variants.card); the full image when there is none.
     */
    public function getImageCardUrlAttribute(): ?string
    {
        $path = $this->imagePath();
        return $path ? app(ImageOptimizer::class)->variantUrl($path, 'card') : null;
    }

    public function scopePublished($query)
    {
        return $query->where('status', 'PUBLISHED');
    }

}
