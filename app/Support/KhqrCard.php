<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/** The picture a customer scans: the shop's KHQR card of that bank (resources/khqr) with the code and amount drawn in. */
class KhqrCard
{
    /** Where things go, in pixels on the card. */
    private const ABA = ['card' => 'card', 'mark' => 'center', 'x' => 453, 'y' => 569, 'size' => 430];

    private const ACLEDA = ['card' => 'card-acleda', 'mark' => 'center-acleda', 'x' => 459, 'y' => 770, 'size' => 708];

    /** @param  array  $khqr  from Khqr::forOrder() */
    public static function png(array $khqr): string
    {
        $place = $khqr['bank'] === 'acleda' ? self::ACLEDA : self::ABA;
        $card = self::open($place['card']);
        $black = imagecolorallocate($card, 0, 0, 0);
        $inRiel = $khqr['currency'] === Khqr::RIEL;
        self::code($card, $khqr['code'], $place, $black);

        if ($khqr['bank'] === 'acleda') {
            self::write($card, $khqr['name'], 'medium', 33, 241, $black, 91);
            self::write($card, $inRiel ? number_format($khqr['riel']).' KHR' : number_format($khqr['usd'], 2).' USD', 'bold', 46, 318, $black, 91);

            return self::picture($card);
        }

        // Someone who pays in riel sees no dollars.
        self::write($card, $inRiel ? 'KHR '.number_format($khqr['riel']) : '$'.number_format($khqr['usd'], 2), 'bold', 36, $inRiel ? 295 : 280, $black);
        if (! $inRiel) {
            self::write($card, 'KHR '.number_format($khqr['riel']), 'medium', 19, 315, imagecolorallocate($card, 90, 90, 90));
        }
        self::write($card, $khqr['name'], 'bold', 50, 933, $black);
        if ($khqr['note'] !== '') {
            self::write($card, $khqr['note'], 'medium', 20, 999, $black);
        }

        return self::picture($card);
    }

    /** The same card without a code, for when nobody should pay any more. */
    public static function closed(string $word, string $order): string
    {
        $card = self::open('card');
        self::write($card, $word, 'bold', 90, 600, imagecolorallocate($card, 23, 104, 60));
        self::write($card, $order, 'medium', 30, 680, imagecolorallocate($card, 90, 90, 90));

        return self::picture($card);
    }

    private static function open(string $name): \GdImage
    {
        $card = imagecreatefrompng(resource_path("khqr/{$name}.png"));
        imagepalettetotruecolor($card);

        return $card;
    }

    private static function picture(\GdImage $card): string
    {
        ob_start();
        imagepng($card);

        return ob_get_clean();
    }

    private static function code(\GdImage $card, string $text, array $place, int $black): void
    {
        // L, like the shop's own card: bigger dots, and the mark in the middle hides only 2–3% of them.
        $matrix = Encoder::encode($text, ErrorCorrectionLevel::L())->getMatrix();
        $dot = intdiv($place['size'], $matrix->getWidth());
        $left = $place['x'] - intdiv($dot * $matrix->getWidth(), 2);
        $top = $place['y'] - intdiv($dot * $matrix->getWidth(), 2);
        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                if ($matrix->get($x, $y) === 1) {
                    imagefilledrectangle($card, $left + $x * $dot, $top + $y * $dot, $left + ($x + 1) * $dot - 1, $top + ($y + 1) * $dot - 1, $black);
                }
            }
        }

        $mark = imagecreatefrompng(resource_path("khqr/{$place['mark']}.png"));
        imagecopy($card, $mark, $place['x'] - intdiv(imagesx($mark), 2), $place['y'] - intdiv(imagesy($mark), 2), 0, 0, imagesx($mark), imagesy($mark));
    }

    /** One line, made smaller when it would not fit. $base: where the letters stand. $left: where they start, or else centred. */
    private static function write(\GdImage $card, string $text, string $font, float $size, int $base, int $colour, ?int $left = null): void
    {
        $file = resource_path("khqr/{$font}.ttf");
        do {
            $box = imagettfbbox($size, 0, $file, $text);
            $width = $box[2] - $box[0];
        } while ($width > 700 && --$size > 12);
        imagettftext($card, $size, 0, ($left ?? self::ABA['x'] - intdiv($width, 2)) - $box[0], $base, $colour, $file, $text);
    }
}
