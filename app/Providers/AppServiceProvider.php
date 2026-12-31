<?php

namespace App\Providers;

use App\Support\DatabaseFiles;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Storage::extend('database', function ($app, array $config) {
            $files = new DatabaseFiles;

            return new FilesystemAdapter(new Filesystem($files, $config), $files, $config);
        });
    }
}
