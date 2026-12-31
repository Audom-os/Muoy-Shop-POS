<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * Product photos, where the web server has no public/uploads folder to serve them from.
 * Every photo has its own name for good, so browsers and the CDN may keep it.
 */
class PhotoController extends Controller
{
    public function __invoke(string $path): Response
    {
        $disk = Storage::disk('uploads');
        abort_unless($disk->exists($path), 404);

        return response($disk->get($path), 200, [
            'Content-Type' => 'image/'.str_replace('jpg', 'jpeg', pathinfo($path, PATHINFO_EXTENSION)),
            'Cache-Control' => 'public, max-age=31536000, s-maxage=31536000, immutable',
        ]);
    }
}
