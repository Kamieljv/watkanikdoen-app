<?php

namespace App\Services;

/**
 * Converts book cover images to a small WebP version.
 *
 * A thin wrapper around ImageOptimizer: covers live in the "books" folder, whose maximum size
 * (config/images.php) is 480px wide: sharp on high-density screens at ~20-40 KB per cover.
 */
class BookCoverOptimizer
{
    /** Keep in sync with config('images.folders.books.width') */
    public const MAX_WIDTH = 480;

    public function __construct(private ImageOptimizer $optimizer)
    {
    }

    /**
     * @param string $storagePath Path on the public disk (e.g. "books/abc.png")
     * @return string Path of the optimized image (e.g. "books/abc.webp")
     */
    public function optimize(string $storagePath): string
    {
        return $this->optimizer->optimize($storagePath);
    }
}
