<?php

namespace App\Console\Commands;

use App\Models\Link;
use App\Services\ImageOptimizer;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use MWGuerra\FileManager\Models\FileSystemItem;
use Throwable;

/**
 * Optimizes all existing images: converts them to WebP and scales them down to the maximum size
 * of their folder (config/images.php). New uploads are optimized automatically (OptimizeUploadedImage).
 */
class OptimizeImages extends Command
{
    protected $signature = 'images:optimize
        {--dry-run : Only report the savings per folder, without changing anything}
        {--no-resize : Only convert to WebP, keep the pixel size}
        {--folder=* : Only these folders, e.g. --folder=acties --folder=avatars}';

    protected $description = 'Convert all images to WebP and scale them down to the maximum size of their folder (config/images.php).';

    /**
     * Text columns that may contain image paths (rich-text bodies). An original that is used there is kept.
     */
    private const CONTENT_COLUMNS = [
        'acties' => 'body',
        'reports' => 'body',
        'posts' => 'body',
        'pages' => 'body',
        'organizers' => 'description',
        'referenties' => 'description',
        'referentie_types' => 'description',
    ];

    public function handle(ImageOptimizer $optimizer): int
    {
        // Large photos need a lot of memory to decode
        ini_set('memory_limit', '1024M');

        $disk = Storage::disk('public');
        $images = $this->images()
            ->filter(fn ($references, $path) => $optimizer->canOptimize($path))
            ->filter(fn ($references, $path) => !$this->option('folder') || in_array(strtok($path, '/'), $this->option('folder'), true));

        if ($images->isEmpty()) {
            $this->info('No images to optimize.');
            return self::SUCCESS;
        }

        return $this->option('dry-run')
            ? $this->report($optimizer, $images)
            : $this->optimizeAll($optimizer, $images, $disk);
    }

    /**
     * Image paths with what refers to them: FileSystemItems and link thumbnails.
     *
     * @return Collection<string, array{items: Collection, links: Collection}>
     */
    private function images(): Collection
    {
        $items = FileSystemItem::query()
            ->where('type', 'file')
            ->where('file_type', 'image')
            ->whereNotNull('storage_path')
            ->get()
            ->groupBy('storage_path');

        $links = Link::query()->whereNotNull('thumbnail')->where('thumbnail', '!=', '')->get()->groupBy('thumbnail');

        return $items->keys()->merge($links->keys())->unique()->sort()->values()
            ->mapWithKeys(fn (string $path) => [$path => [
                'items' => $items->get($path, collect()),
                'links' => $links->get($path, collect()),
            ]]);
    }

    /**
     * --dry-run: per folder, the current size and the size after converting (and scaling down).
     */
    private function report(ImageOptimizer $optimizer, Collection $images): int
    {
        $disk = Storage::disk('public');
        $folders = [];
        $missing = 0;
        $variantsToCreate = 0;

        $this->withProgressBar($images->keys(), function (string $path) use ($optimizer, $disk, &$folders, &$missing, &$variantsToCreate) {
            if (!$disk->exists($path)) {
                $missing++;
                return;
            }
            $variantsToCreate += count($optimizer->missingVariants($path));

            $folder = strtok($path, '/');
            $folders[$folder] ??= ['count' => 0, 'before' => 0, 'webp' => 0, 'resized' => 0, 'downscaled' => 0];
            $before = $disk->size($path);

            try {
                $webp = $optimizer->encode($path, resize: false);
                $resized = $optimizer->encode($path, resize: true);
            } catch (Throwable $exception) {
                $this->newLine();
                $this->warn("{$path}: {$exception->getMessage()}");
                return;
            }

            $folders[$folder]['count']++;
            $folders[$folder]['before'] += $before;
            $folders[$folder]['webp'] += $webp ? strlen($webp['data']) : $before;
            $folders[$folder]['resized'] += $resized ? strlen($resized['data']) : $before;
            $folders[$folder]['downscaled'] += ($resized['resized'] ?? false) ? 1 : 0;
        });
        $this->newLine(2);

        $kb = fn (int $bytes) => number_format($bytes / 1024) . ' KB';
        $saving = fn (int $before, int $after) => $before ? round(100 - $after / $before * 100) . '%' : '-';
        $rows = collect($folders)->sortKeys()->map(fn ($f, $folder) => [
            $folder,
            $f['count'],
            $kb($f['before']),
            $kb($f['webp']) . ' (-' . $saving($f['before'], $f['webp']) . ')',
            $kb($f['resized']) . ' (-' . $saving($f['before'], $f['resized']) . ')',
            $f['downscaled'],
            $this->maxSizeLabel($optimizer, $folder),
        ])->values();

        $total = collect($folders)->reduce(fn ($carry, $f) => [
            $carry[0] + $f['count'], $carry[1] + $f['before'], $carry[2] + $f['webp'], $carry[3] + $f['resized'], $carry[4] + $f['downscaled'],
        ], [0, 0, 0, 0, 0]);
        $rows->push(['<options=bold>total</>', $total[0], $kb($total[1]),
            $kb($total[2]) . ' (-' . $saving($total[1], $total[2]) . ')',
            $kb($total[3]) . ' (-' . $saving($total[1], $total[3]) . ')',
            $total[4], '']);

        $this->table(['Folder', 'Images', 'Now', 'WebP only', 'WebP + scaled down', 'Scaled down', 'Max size'], $rows);

        if ($variantsToCreate) {
            $this->line("{$variantsToCreate} smaller versions (e.g. for cards, see images.variants) would be created.");
        }
        if ($missing) {
            $this->warn("{$missing} images are missing on disk.");
        }

        return self::SUCCESS;
    }

    private function optimizeAll(ImageOptimizer $optimizer, Collection $images, $disk): int
    {
        $before = 0;
        $after = 0;
        $converted = 0;
        $keptOriginals = [];
        $failed = [];

        $this->withProgressBar($images->keys(), function (string $path) use ($images, $optimizer, $disk, &$before, &$after, &$converted, &$keptOriginals, &$failed) {
            $references = $images->get($path);

            if (!$disk->exists($path)) {
                $failed[] = "{$path}: file missing";
                return;
            }

            try {
                $size = $disk->size($path);
                // An original that is also used in a text stays, so that text keeps working
                $usedInContent = $this->isUsedInContent($path);
                $newPath = $optimizer->optimize($path, resize: !$this->option('no-resize'), deleteOriginal: !$usedInContent);
                $newSize = $disk->size($newPath);

                $before += $size;
                $after += $newSize;

                if ($newPath === $path && $newSize === $size) {
                    return; // nothing to gain
                }

                DB::transaction(function () use ($references, $newPath, $newSize) {
                    foreach ($references['items'] as $item) {
                        $item->update(['storage_path' => $newPath, 'name' => basename($newPath), 'size' => $newSize]);
                    }
                    foreach ($references['links'] as $link) {
                        // saveQuietly: the Link saving hook would try to optimize it again
                        $link->thumbnail = $newPath;
                        $link->saveQuietly();
                    }
                });

                $converted++;
                if ($usedInContent && $newPath !== $path) {
                    $keptOriginals[] = $path;
                }
            } catch (Throwable $exception) {
                $failed[] = "{$path}: {$exception->getMessage()}";
            }
        });
        $this->newLine(2);

        $this->info(sprintf(
            'Optimized %d of %d images: %s KB → %s KB (-%s%%)',
            $converted,
            $images->count(),
            number_format($before / 1024),
            number_format($after / 1024),
            $before ? round(100 - $after / $before * 100) : 0,
        ));

        foreach ($keptOriginals as $path) {
            $this->line("Kept the original of {$path}: it is used in a text.");
        }
        foreach ($failed as $failure) {
            $this->warn($failure);
        }

        return empty($failed) ? self::SUCCESS : self::FAILURE;
    }

    private function isUsedInContent(string $path): bool
    {
        foreach (self::CONTENT_COLUMNS as $table => $column) {
            if (Schema::hasColumn($table, $column)
                && DB::table($table)->where($column, 'like', '%' . basename($path) . '%')->exists()) {
                return true;
            }
        }

        return false;
    }

    private function maxSizeLabel(ImageOptimizer $optimizer, string $folder): string
    {
        ['width' => $width, 'height' => $height] = $optimizer->maxSizeFor("{$folder}/x");

        return ($width ?? '∞') . '×' . ($height ?? '∞');
    }
}
