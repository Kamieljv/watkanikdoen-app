<?php

namespace App\Models;

use App\Models\Concerns\HasRecurrence;
use App\Services\ActieOccurrenceSync;
use App\Services\ImageOptimizer;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Facades\DB;
use MatanYadaev\EloquentSpatial\Traits\HasSpatial;
use MatanYadaev\EloquentSpatial\Objects\Point;
use MWGuerra\FileManager\Models\FileSystemItem;

class Actie extends Model
{
    use HasSpatial;
    use HasFactory;
    use HasRecurrence;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'user_id',
        'title',
        'excerpt',
        'body',
        'externe_link',
        'start_date',
        'start_time',
        'end_date',
        'end_time',
        'location',
        'location_human',
        'slug',
        'keywords',
        'status',
        'disobedient',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array
     */
    protected $appends = [
        'link',
        'afgelopen',
        'start_end',
        'start_unix',
        'image_url',
        'is_recurring',
        'recurrence_text',
        'image_card_url',
    ];

    /** @var array<string, mixed> */
    private array $imageCache = [];

    protected $hidden = [
        'user_id',
    ];

    protected $casts = [
        'location' => Point::class,
    ];

    /**
     * The relations to eager load on every query.
     *
     * @var array
     */
    protected $with = [
        'organizers:id,name,logo,slug',
        'categories:id,name',
        'themes:id,name,color',
        // The date shown for recurring acties
        'nextOccurrence',
    ];

    /**
     * Changes to these regenerate the occurrences.
     */
    private const OCCURRENCE_FIELDS = ['start_date', 'start_time', 'end_date', 'end_time', ...self::RECURRENCE_FIELDS];

    public static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            // remove 'header' tags and content from body
            $model->body = preg_replace('~<header(.*?)</header>~Usi', "", $model->body);
        });
        // (Not one `saved` hook with wasRecentlyCreated: that stays true for later saves of the same instance)
        static::created(fn(Actie $actie) => $actie->syncOccurrences());
        static::updated(function (Actie $actie) {
            if ($actie->wasChanged(self::OCCURRENCE_FIELDS)) {
                $actie->syncOccurrences();
            }
        });
    }

    /**
     * Regenerate the dates (see App\Services\ActieOccurrenceSync).
     */
    public function syncOccurrences(): void
    {
        ActieOccurrenceSync::sync($this);
        $this->unsetRelation('nextOccurrence');
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(ActieOccurrence::class)->orderBy('starts_at');
    }

    /**
     * The first date that is not over and not cancelled.
     */
    public function nextOccurrence(): HasOne
    {
        return $this->hasOne(ActieOccurrence::class)->ofMany(
            ['starts_at' => 'min'],
            fn($query) => $query->where('cancelled', false)->where('ends_at', '>', now()),
        );
    }

    /**
     * The next dates, e.g. for the detail page.
     */
    public function upcomingOccurrences(int $limit = 5)
    {
        return $this->occurrences()->upcoming()->limit($limit)->get();
    }

    /**
     * The dates to show: for a recurring actie its next date (or, when there is none, its first),
     * for a one-off actie its own dates.
     *
     * @return array{start_date: ?string, start_time: ?string, end_date: ?string, end_time: ?string}
     */
    public function displayDates(): array
    {
        $source = $this->isRecurring() && $this->nextOccurrence ? $this->nextOccurrence : $this;

        return [
            'start_date' => $source->start_date,
            'start_time' => $source->start_time,
            'end_date' => $source->end_date,
            'end_time' => $source->end_time,
        ];
    }

    public function getLinkAttribute()
    {
        return route('acties.actie', $this->slug);
    }

    public function getStartAttribute()
    {
        ['start_date' => $startDate, 'start_time' => $startTime] = $this->displayDates();
        return Carbon::parse($startDate . " " . $startTime);
    }

    public function getEndAttribute()
    {
        ['end_date' => $endDate, 'end_time' => $endTime] = $this->displayDates();
        return Carbon::parse($endDate . " " . $endTime);
    }

    public function getStartEndAttribute()
    {
        ['start_date' => $startDate, 'start_time' => $startTime, 'end_date' => $endDate, 'end_time' => $endTime] = $this->displayDates();

        if ($startDate && $endDate) {
            $start = Carbon::parse($startDate . " " . $startTime);
            $end = Carbon::parse($endDate . " " . $endTime);

            if ($startDate == $endDate) {
                // start and end on same day
                if ($startTime && $endTime) {
                    return $start->translatedFormat('j M Y, G:i') . '-' . $end->translatedFormat('G:i');
                } else if ($startTime) {
                    return $start->translatedFormat('j M Y, G:i');
                } else {
                    return $start->translatedFormat('j M Y');
                }
            } else if ($start->diffInDays($end) < 3) {
                // start and end < 3 days difference
                if ($startTime && $endTime) {
                    return $start->translatedFormat('j M Y, G:i') . ' ' . __('general.until') . ' ' . $end->translatedFormat('j M Y, G:i');
                } else if ($startTime) {
                    return $start->translatedFormat('j M Y, G:i') . ' ' . __('general.until') . ' ' . $end->translatedFormat('j M Y');
                } else {
                    return $start->translatedFormat('j M Y');
                }
            } else {
                // start and end >= 3 days difference
                return $start->translatedFormat('j M Y') . ' ' . __('general.until') . ' ' . $end->translatedFormat('j M Y');
            }
        } else if ($startDate) {
            $start = Carbon::parse($startDate . " " . $startTime);
            if ($startTime) {
                return $start->translatedFormat('j M Y, G:i');
            } else {
                return $start->translatedFormat('j M Y');
            }
        } else {
            return null;
        }
    }

    public function getStartUnixAttribute()
    {
        return $this->start->timestamp;
    }

    public function getPageviewsTextAttribute()
    {
        if ($this->pageviews) {
            if ($this->pageviews > 1000) {
                $rounded = round($this->pageviews / 1000, 1);
                return strval($rounded) . 'k';
            }
            return strval($this->pageviews);
        }
        return false;
    }

    public function setExterneLinkAttribute($value)
    {
        // check if value is array, then implode, else use as is
        if (is_array($value)) {
            $this->attributes['externe_link'] = implode(",", $value);
        } else {
            $this->attributes['externe_link'] = $value;
        }
    }

    public function getExterneLinkAttribute($value)
    {
        return explode(",", $value);
    }

    /**
     * Get a new query builder for the model's table.
     * Manipulate in case we need to convert geometrical fields to text.
     *
     * @param  bool $excludeDeleted
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function newQuery($excludeDeleted = true)
    {
        if (!empty($this->spatial) && $this->geometryAsText === true) {
            $raw = '';
            foreach ($this->spatial as $column) {
                $raw .= 'ST_AsText(`' . $this->table . '`.`' . $column . '`) as `' . $column . '`, ';
            }
            $raw = substr($raw, 0, -2);

            return parent::newQuery($excludeDeleted)->addSelect('*', DB::raw($raw));
        }

        return parent::newQuery($excludeDeleted);
    }

    public function organizers()
    {
        return $this->belongsToMany(Organizer::class);
    }

    public function categories()
    {
        return $this->belongsToMany(Category::class);
    }

    public function themes()
    {
        return $this->belongsToMany(Theme::class);
    }

    public function image()
    {
        return $this->morphToMany(FileSystemItem::class, 'model', 'file_has_models', 'model_id', 'file_id');
    }

    public function report()
    {
        return $this->hasOne(Report::class)->without('actie');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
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

    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }

    public function getPublishedAttribute()
    {
        return $this->status === "PUBLISHED";
    }

    public function getAfgelopenAttribute()
    {
        // A recurring actie is over when it has no upcoming dates left
        if ($this->isRecurring()) {
            return $this->nextOccurrence === null;
        }

        if ($this->end_time === null) {
            // if end_time is not set, take the end of the day
            return Carbon::parse($this->end_date . " " . "23:59:59")->timestamp < time();
        }
        return Carbon::parse($this->end_date . " " . $this->end_time)->timestamp < time();
    }

    /**
     * Acties with at least one upcoming (not cancelled) date.
     */
    public function scopeNietAfgelopen($query)
    {
        return $query->whereHas('occurrences', fn($q) => $q->upcoming());
    }

    /**
     * Acties without any upcoming date.
     */
    public function scopeAfgelopen($query)
    {
        return $query->whereDoesntHave('occurrences', fn($q) => $q->upcoming());
    }

    /**
     * Sort on the next date; acties without upcoming dates sort on their (first) start date.
     */
    public function scopeOrderByNextDate(Builder $query, string $direction = 'asc'): Builder
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        return $query->orderByRaw(
            "COALESCE((
                SELECT MIN(o.starts_at) FROM actie_occurrences o
                WHERE o.actie_id = acties.id AND o.cancelled = 0 AND o.ends_at > ?
            ), TIMESTAMP(acties.start_date, COALESCE(acties.start_time, '00:00:00'))) {$direction}",
            [now()],
        );
    }

    public function scopePublished($query)
    {
        return $query->where('status', 'PUBLISHED');
    }

    public function isPublished(): bool
    {
        return $this->status === 'PUBLISHED';
    }

    public function publish()
    {
        $this->status = 'PUBLISHED';
        $this->save();
    }
}