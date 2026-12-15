<?php

namespace App\Providers;

use App\Observers\OptimizeUploadedImage;
use MWGuerra\FileManager\Models\FileSystemItem;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        if ($this->app->environment() === 'production') {
            $this->app['request']->server->set('HTTPS', true);
        }
        $this->setSchemaDefaultLength();

        // Convert uploaded images to WebP and scale them down (config/images.php)
        FileSystemItem::observe(OptimizeUploadedImage::class);
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
    }

    private function setSchemaDefaultLength(): void
    {
        try {
            Schema::defaultStringLength(191);
        } catch (Throwable $exception) {
        }
    }
}
