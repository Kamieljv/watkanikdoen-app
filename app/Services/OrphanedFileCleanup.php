<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use MWGuerra\FileManager\Models\FileSystemItem;

/**
 * Finds and deletes FileSystemItems that are not linked to any model
 * (no row in file_has_models), e.g. files left behind by image()->detach().
 *
 * Deleting also removes the image variants on disk (ImageOptimizer::deleteVariants),
 * which are not FileSystemItems themselves.
 */
class OrphanedFileCleanup
{
    public function orphanQuery(): Builder
    {
        return FileSystemItem::query()
            ->where('type', 'file')
            ->whereNotExists(fn ($query) => $query
                ->selectRaw(1)
                ->from('file_has_models')
                ->whereColumn('file_has_models.file_id', 'file_system_items.id'));
    }

    /**
     * @return array{deleted: int, freed: int} Number of items removed and bytes freed on disk
     */
    public function deleteOrphans(): array
    {
        $disk = Storage::disk('public');
        $optimizer = app(ImageOptimizer::class);
        $deleted = 0;
        $freed = 0;

        $this->orphanQuery()->chunkById(100, function ($orphans) use ($disk, $optimizer, &$deleted, &$freed) {
            foreach ($orphans as $orphan) {
                $path = $orphan->storage_path;

                if ($path && $disk->exists($path)) {
                    $freed += $disk->size($path);
                    $disk->delete($path);
                }

                if ($path) {
                    $freed += $optimizer->deleteVariants($path);
                }

                $orphan->delete();
                $deleted++;
            }
        });

        return ['deleted' => $deleted, 'freed' => $freed];
    }
}
