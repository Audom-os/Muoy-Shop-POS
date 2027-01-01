<?php

namespace App\Http\Controllers;

use App\Support\LiveStamp;
use Illuminate\Http\Response;

/** The script that lets /admin open without Internet: resources/js/sw.js, with the files of this version written above it. */
class ServiceWorkerController extends Controller
{
    public function __invoke(): Response
    {
        $version = LiveStamp::app();
        // Not the map, which needs Internet anyway, and not the fonts for old browsers.
        $built = array_filter(glob(public_path('build/assets/*')) ?: [], fn ($file) => ! str_ends_with($file, '.woff') && filesize($file) < 400_000 && ! str_contains($file, 'MapPin-'));
        $files = [...array_map(fn ($file) => '/build/assets/'.basename($file), array_values($built)), '/images/logo-mark.png', '/images/logo-word.png', '/images/logo-full.png', '/images/favicon.png'];

        return response('const VERSION = '.json_encode($version).";\nconst FILES = ".json_encode($files, JSON_UNESCAPED_SLASHES).";\n".file_get_contents(resource_path('js/sw.js')), 200, [
            'Content-Type' => 'text/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
