<?php

namespace App\Providers;

use MWGuerra\FileManager\FileManagerServiceProvider as BaseFileManagerServiceProvider;
use Spatie\LaravelPackageTools\Package;

/**
 * The file manager package without its own migrations: the tables are created by the
 * app's published migrations in database/migrations (with app-specific indexes and
 * foreign keys). The vendor files have different names, so with runsMigrations() both
 * run and migrate fails with "Table 'file_system_items' already exists".
 */
class FileManagerServiceProvider extends BaseFileManagerServiceProvider
{
    /**
     * The package root is normally inferred from the provider's location; as our
     * subclass lives in the app, point it back at the vendor package.
     */
    protected function getPackageBaseDir(): string
    {
        return dirname((new \ReflectionClass(BaseFileManagerServiceProvider::class))->getFileName());
    }

    public function configurePackage(Package $package): void
    {
        parent::configurePackage($package);
        $package->runsMigrations(false);
    }
}
