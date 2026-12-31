<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Setting;

/**
 * The shop's own KHQR codes, the ones on its cards, with the amount of an order written into them.
 * ABA says in the shop's Telegram group what was paid (BankGroup). For the other bank staff look in its app.
 * The text is a list of fields (EMV): two digits of name, two digits of length, the value.
 */
class Khqr
{
    private const VALID_MINUTES = 24 * 60;

    /** Currencies by their number in the code (ISO 4217). */
    public const DOLLAR = '840';

    public const RIEL = '116';

    /** The shop's codes: how a sale names the bank, and the setting with the text. */
    public const BANKS = ['aba' => 'shop_khqr', 'acleda' => 'shop_khqr_acleda'];

    /** The fields by name, or null when this is not the text of a KHQR code. */
    public static function read(string $text): ?array
    {
        $fields = self::split($text);
        $sum = array_key_last($fields ?? []) == '63' ? strtoupper(array_pop($fields)) : null;
        if ($sum === null || $sum !== self::sum(substr($text, 0, -4))) {
            return null;
        }

        return ($fields['00'] ?? null) === '01' && (isset($fields['29']) || isset($fields['30'])) && isset($fields['59']) ? $fields : null;
    }

    /**
     * What the customer scans for this order: null without a code in the settings.
     *
     * @return array{code: string, currency: string, riel: int, usd: float, bank: string, name: string, note: string}|null
     */
    public static function forOrder(Order $order, string $bank = 'aba', string $currency = self::RIEL, int $minutes = self::VALID_MINUTES): ?array
    {
        return self::forAmount($order->total, $bank, $currency, $order->id, $minutes);
    }

    /** The same for any amount in dollars. $number: keeps codes made in the same moment apart. */
    public static function forAmount(float $usd, string $bank = 'aba', string $currency = self::RIEL, int $number = 0, int $minutes = self::VALID_MINUTES): ?array
    {
        $settings = Setting::values();
        $riel = self::riel($usd);
        $amount = $currency === self::RIEL ? (string) $riel : sprintf('%.2f', $usd);
        $made = self::withAmount($settings[self::BANKS[$bank]], $amount, $currency, now()->getTimestampMs() + $number % 1000, $minutes);

        return $made ? $made + ['currency' => $currency, 'riel' => $riel, 'usd' => $usd, 'bank' => $bank] : null;
    }

    /** Dollars in riel, rounded to 100 as everywhere on the website. */
    public static function riel(float $usd): int
    {
        return (int) round($usd * (int) Setting::values()['exchange_rate'] / 100) * 100;
    }

    /** @param  int  $made  in milliseconds: no two codes should share it */
    public static function withAmount(string $text, string $amount, string $currency, int $made, int $minutes = self::VALID_MINUTES): ?array
    {
        if ((float) $amount <= 0 || ! $fields = self::read($text)) {
            return null;
        }
        // 30: a merchant, who has a number. 29: a person's account, at the bank named in it.
        $merchant = self::split($fields['30'] ?? '')['01'] ?? '';
        $note = $merchant !== '' ? "Merchant ID {$merchant}" : (self::split($fields['29'] ?? '')['02'] ?? '');
        // 12: for one payment. 99: when it was made and when it ends.
        $fields = ['01' => '12', '53' => $currency, '54' => $amount,
            '99' => self::field('00', $made).self::field('01', $made + $minutes * 60 * 1000)] + $fields;
        ksort($fields, SORT_NUMERIC);
        $code = '';
        foreach ($fields as $name => $value) {
            $code .= self::field(str_pad($name, 2, '0', STR_PAD_LEFT), $value);
        }
        $code .= '6304';

        return ['code' => $code.self::sum($code), 'name' => $fields['59'], 'note' => $note];
    }

    private static function field(string $name, string|int $value): string
    {
        return $name.str_pad((string) strlen((string) $value), 2, '0', STR_PAD_LEFT).$value;
    }

    /** PHP turns keys like "63" into numbers and keeps "01" as text. Looking them up works either way. */
    private static function split(string $text): ?array
    {
        $fields = [];
        for ($at = 0; $at < strlen($text); $at += 4 + $length) {
            $head = substr($text, $at, 4);
            if (! preg_match('/^\d{4}$/', $head)) {
                return null;
            }
            $length = (int) substr($head, 2);
            $value = substr($text, $at + 4, $length);
            if (strlen($value) !== $length) {
                return null;
            }
            $fields[substr($head, 0, 2)] = $value;
        }

        return $fields;
    }

    /** CRC-16/CCITT-FALSE */
    private static function sum(string $text): string
    {
        $sum = 0xFFFF;
        foreach (unpack('C*', $text) as $byte) {
            $sum ^= $byte << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $sum = ($sum & 0x8000 ? ($sum << 1) ^ 0x1021 : $sum << 1) & 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($sum), 4, '0', STR_PAD_LEFT));
    }
}
