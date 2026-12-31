<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/** The picture a customer scans: the shop's KHQR card (resources/khqr/card.png) with the code and amount drawn in. */
class KhqrCard
{
    private const MIDDLE = 453;

    private const QR = ['centre' => 569, 'size' => 430]; // pixels on the card

    /** @param  array  $khqr  from Khqr::forOrder() */
    public static function png(array $khqr): string
    {
        $card = imagecreatefrompng(resource_path('khqr/card.png'));
        imagepalettetotruecolor($card);
        $black = imagecolorallocate($card, 0, 0, 0);
        $grey = imagecolorallocate($card, 90, 90, 90);

        // Large: what the code asks for. Small: the same in the other currency.
        $amounts = ['$'.number_format($khqr['usd'], 2), 'KHR '.number_format($khqr['riel'])];
        [$large, $small] = $khqr['currency'] === Khqr::RIEL ? array_reverse($amounts) : $amounts;
        self::write($card, $large, 'bold', 36, 280, $black);
        self::write($card, $small, 'medium', 19, 315, $grey);
        self::code($card, $khqr['code'], $black);
        self::write($card, $khqr['name'], 'bold', 50, 933, $black);
        if ($khqr['merchant'] !== '') {
            self::write($card, 'Merchant ID '.$khqr['merchant'], 'medium', 20, 999, $black);
        }

        ob_start();
        imagepng($card);

        return ob_get_clean();
    }

    /** The same card without a code, for when nobody should pay any more. */
    public static function closed(string $word, string $order): string
    {
        $card = imagecreatefrompng(resource_path('khqr/card.png'));
        imagepalettetotruecolor($card);
        self::write($card, $word, 'bold', 90, 600, imagecolorallocate($card, 23, 104, 60));
        self::write($card, $order, 'medium', 30, 680, imagecolorallocate($card, 90, 90, 90));

        ob_start();
        imagepng($card);

        return ob_get_clean();
    }

    private static function code(\GdImage $card, string $text, int $black): void
    {
        // L, like the shop's own card: bigger dots, and the mark in the middle hides only 2% of them.
        $matrix = Encoder::encode($text, ErrorCorrectionLevel::L())->getMatrix();
        $dot = intdiv(self::QR['size'], $matrix->getWidth());
        $left = self::MIDDLE - intdiv($dot * $matrix->getWidth(), 2);
        $top = self::QR['centre'] - intdiv($dot * $matrix->getWidth(), 2);
        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                if ($matrix->get($x, $y) === 1) {
                    imagefilledrectangle($card, $left + $x * $dot, $top + $y * $dot, $left + ($x + 1) * $dot - 1, $top + ($y + 1) * $dot - 1, $black);
                }
            }
        }

        $mark = imagecreatefrompng(resource_path('khqr/center.png'));
        imagecopy($card, $mark, self::MIDDLE - intdiv(imagesx($mark), 2), self::QR['centre'] - intdiv(imagesy($mark), 2), 0, 0, imagesx($mark), imagesy($mark));
    }

    /** One centred line, made smaller when it would not fit. $base: where the letters stand. */
    private static function write(\GdImage $card, string $text, string $font, float $size, int $base, int $colour): void
    {
        $file = resource_path("khqr/{$font}.ttf");
        do {
            $box = imagettfbbox($size, 0, $file, $text);
            $width = $box[2] - $box[0];
        } while ($width > 700 && --$size > 12);
        imagettftext($card, $size, 0, self::MIDDLE - intdiv($width, 2) - $box[0], $base, $colour, $file, $text);
    }
}
