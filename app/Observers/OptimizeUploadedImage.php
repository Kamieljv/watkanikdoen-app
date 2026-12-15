<?php

namespace App\Observers;

use App\Services\ImageOptimizer;
use Illuminate\Support\Facades\Storage;
use MWGuerra\FileManager\Models\FileSystemItem;
use Throwable;

/**
 * Optimizes every image that is registered as a FileSystemItem: the uploads of the admin forms
 * (HandlesImageUpload), the report form, avatars and the file manager itself.
 */
class OptimizeUploadedImage
{
    public function __construct(private ImageOptimizer $optimizer)
    {
    }

    public function creating(FileSystemItem $item): void
    {
        $path = $item->storage_path;

        if ($item->type !== 'file' || $item->file_type !== 'image' || !$path
            || !$this->optimizer->canOptimize($path) || !Storage::disk('public')->exists($path)) {
            return;
        }

        try {
            $newPath = $this->optimizer->optimize($path);
        } catch (Throwable $exception) {
            // Never lose an upload over this: keep the original
            report($exception);
            return;
        }

        $item->storage_path = $newPath;
        $item->name = basename($newPath);
        $item->size = Storage::disk('public')->size($newPath);
    }
}
