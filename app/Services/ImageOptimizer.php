<?php

namespace App\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;

/**
 * Converts images on the public disk to WebP, scaled down to fit the maximum size of their folder
 * (config/images.php). Images are never scaled up.
 *
 * Re-encoding also applies the EXIF orientation and drops all metadata (camera, GPS location).
 * GIFs (possibly animated) and SVGs are left alone.
 */
class ImageOptimizer
{
    public const OPTIMIZABLE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'bmp'];

    private Filesystem $disk;

    public function __construct()
    {
        $this->disk = Storage::disk('public');
    }

    public function canOptimize(string $path): bool
    {
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::OPTIMIZABLE_EXTENSIONS, true);
    }

    /**
     * The maximum size for an image, by its folder.
     *
     * @return array{width: ?int, height: ?int}
     */
    public function maxSizeFor(string $path): array
    {
        $folder = strtok(ltrim($path, '/'), '/');
        $size = config("images.folders.{$folder}") ?? config('images.default');

        return ['width' => $size['width'] ?? null, 'height' => $size['height'] ?? null];
    }

    /**
     * The optimized version of an image, without writing it: WebP bytes and dimensions,
     * or null when optimizing would not help (already WebP and small enough, or not smaller).
     *
     * @return array{data: string, width: int, height: int, resized: bool}|null
     */
    public function encode(string $path, bool $resize = true): ?array
    {
        if (!$this->canOptimize($path)) {
            return null;
        }
        $this->assertWebpSupport();

        $image = ImageManager::gd()->read($this->disk->path($path));
        $resized = $resize && $this->scaleDown($image, $path);

        if (!$resized && strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'webp') {
            return null;
        }

        $data = (string) $image->toWebp((int) config('images.quality', 80));

        // Converting alone must pay off; a few already well-compressed files grow as WebP
        if (!$resized && strlen($data) >= $this->disk->size($path)) {
            return null;
        }

        return ['data' => $data, 'width' => $image->width(), 'height' => $image->height(), 'resized' => $resized];
    }

    /**
     * Optimize an image on the public disk.
     *
     * @param  bool  $deleteOriginal  Delete the original when the optimized file got a new path (.webp)
     * @return string The path of the optimized image (the original path when nothing changed)
     */
    public function optimize(string $path, bool $resize = true, bool $deleteOriginal = true): string
    {
        $encoded = $this->encode($path, $resize);
        if ($encoded === null) {
            return $path;
        }

        $newPath = $this->webpPath($path);
        $this->disk->put($newPath, $encoded['data']);

        if ($deleteOriginal && $newPath !== $path) {
            $this->disk->delete($path);
        }

        return $newPath;
    }

    /**
     * Scale down to the folder's maximum size; true when the image was resized.
     */
    private function scaleDown(ImageInterface $image, string $path): bool
    {
        ['width' => $maxWidth, 'height' => $maxHeight] = $this->maxSizeFor($path);
        $width = $image->width();
        $height = $image->height();

        $tooWide = $maxWidth && $width > $maxWidth;
        $tooHigh = $maxHeight && $height > $maxHeight;
        if (!$tooWide && !$tooHigh) {
            return false;
        }

        $image->scaleDown(width: $maxWidth ?? $width, height: $maxHeight ?? $height);

        return true;
    }

    /**
     * foo/bar.png → foo/bar.webp; a different image that already has that name is not overwritten.
     */
    private function webpPath(string $path): string
    {
        $base = preg_replace('/\.[^.\/]+$/', '', $path);
        $newPath = "{$base}.webp";

        if ($newPath !== $path && $this->disk->exists($newPath)) {
            $newPath = $base . '-' . substr(md5($path . microtime()), 0, 8) . '.webp';
        }

        return $newPath;
    }

    private function assertWebpSupport(): void
    {
        if (!function_exists('imagewebp') || !function_exists('imagecreatefromwebp')) {
            throw new \RuntimeException('PHP GD is installed without WebP support (configure gd with --with-webp)');
        }
    }
}
