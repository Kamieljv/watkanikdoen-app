<?php

namespace App\Console\Commands;

use App\Services\OrphanedFileCleanup;
use Illuminate\Console\Command;

/**
 * Deletes FileSystemItems that are not linked to any model (no row in file_has_models),
 * e.g. files left behind when an image is detached from an actie, book, organizer, ...
 */
class DeleteOrphanedFiles extends Command
{
    protected $signature = 'files:delete-orphans
        {--dry-run : Only list the orphaned files, without deleting anything}';

    protected $description = 'Delete files from the file manager that are not linked to any model (no row in file_has_models).';

    public function handle(OrphanedFileCleanup $cleanup): int
    {
        $orphans = $cleanup->orphanQuery()->get(['id', 'name', 'storage_path']);

        if ($orphans->isEmpty()) {
            $this->info('No orphaned files.');

            return self::SUCCESS;
        }

        $this->table(['id', 'name', 'path'], $orphans->map(fn ($orphan) => [
            $orphan->id, $orphan->name, $orphan->storage_path ?? '-',
        ])->all());

        if ($this->option('dry-run')) {
            $this->comment("{$orphans->count()} orphaned file(s) found. Run without --dry-run to delete them.");

            return self::SUCCESS;
        }

        if (!$this->confirm("Delete {$orphans->count()} orphaned file(s) and their image variants?")) {
            $this->comment('Aborted.');

            return self::SUCCESS;
        }

        ['deleted' => $deleted, 'freed' => $freed] = $cleanup->deleteOrphans();

        $this->info("Deleted {$deleted} orphaned file(s), " . number_format($freed / 1024, 1) . ' KiB freed.');

        return self::SUCCESS;
    }
}
