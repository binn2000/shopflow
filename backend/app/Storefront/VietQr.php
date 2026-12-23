<?php

namespace App\Storefront;

use chillerlan\QRCode\QRCode;

/**
 * A VietQR (NAPAS 247, EMVCo) transfer code with the amount and the order code filled in. Built here, so no
 * third-party service learns the account, the amount or the order. Nothing is confirmed automatically.
 */
class VietQr
{
    public static function configured(): bool
    {
        return preg_match('/^\d{6}$/', (string) config('storefront.bank.bin')) === 1
            && preg_match('/^[0-9A-Za-z]{4,19}$/', (string) config('storefront.bank.account')) === 1;
    }

    public static function payload(string $bin, string $account, int $amount, string $memo): string
    {
        $beneficiary = self::field('00', $bin).self::field('01', $account);
        $body = self::field('00', '01')
            .self::field('01', '12')
            .self::field('38', self::field('00', 'A000000727').self::field('01', $beneficiary).self::field('02', 'QRIBFTTA'))
            .self::field('53', '704')
            .self::field('54', (string) $amount)
            .self::field('58', 'VN')
            .self::field('62', self::field('08', $memo))
            .'6304';

        return $body.self::crc($body);
    }

    /** The code as an image (data URI) for an <img> tag. */
    public static function image(int $amount, string $memo): string
    {
        return (new QRCode)->render(self::payload((string) config('storefront.bank.bin'), (string) config('storefront.bank.account'), $amount, $memo));
    }

    /** CRC-16/CCITT-FALSE, four upper-case hex digits. */
    public static function crc(string $data): string
    {
        $crc = 0xFFFF;
        for ($i = 0, $n = strlen($data); $i < $n; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000 ? ($crc << 1) ^ 0x1021 : $crc << 1) & 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    private static function field(string $id, string $value): string
    {
        return $id.str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT).$value;
    }
}
