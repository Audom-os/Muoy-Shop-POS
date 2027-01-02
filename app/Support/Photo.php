<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/** Photo sizes on the «uploads» disk: products/ holds the full photo, thumbs/ a small copy for lists. */
class Photo
{
    public const THUMB_SIDE = 480;

    /** For the shop's own pages: less than half the memory of a thumb on a phone. Made when it is asked for. */
    public const SMALL_SIDE = 320;

    /** The photo as a JPEG no larger than $side, or null when it is not a readable image. */
    public static function fit(string $bytes, int $side): ?string
    {
        $image = @imagecreatefromstring($bytes);
        if (! $image) {
            return null;
        }

        [$width, $height] = [imagesx($image), imagesy($image)];
        $scale = min(1, $side / max($width, $height));
        [$w, $h] = [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
        $small = imagecreatetruecolor($w, $h);
        imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255));
        imagecopyresampled($small, $image, 0, 0, 0, 0, $w, $h, $width, $height);
        ob_start();
        imagejpeg($small, null, 82);

        return ob_get_clean();
    }

    /** products/abc.png => thumbs/abc.jpg (ProductImage.vue uses the same rule) */
    public static function thumb(string $path): string
    {
        return 'thumbs/'.pathinfo($path, PATHINFO_FILENAME).'.jpg';
    }

    /** What is behind an address below /uploads, or null. */
    public static function read(string $path): ?string
    {
        $disk = Storage::disk('uploads');
        $small = str_starts_with($path, 'small/');
        $file = $small ? 'thumbs/'.basename($path) : $path;
        if (! $disk->exists($file)) {
            return null;
        }

        return $small ? self::fit($disk->get($file), self::SMALL_SIDE) : $disk->get($file);
    }

    public static function makeThumb(string $path): bool
    {
        $small = self::fit(Storage::disk('uploads')->get($path), self::THUMB_SIDE);

        return $small !== null && Storage::disk('uploads')->put(self::thumb($path), $small);
    }
}
