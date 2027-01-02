<?php

namespace App\Providers;

use App\Support\DatabaseFiles;
use App\Support\Push;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Push::class); // it gathers what happens in one request into one message
    }

    public function boot(): void
    {
        Storage::extend('database', function ($app, array $config) {
            $files = new DatabaseFiles;

            return new FilesystemAdapter(new Filesystem($files, $config), $files, $config);
        });
    }
}
