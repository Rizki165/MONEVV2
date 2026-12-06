<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Format angka dan tanggal untuk tampilan.
 */
class Format
{
    public static function money(int|float|string|null $value): string
    {
        return number_format((float) $value, 0, ',', '.');
    }

    /**
     * Tanggal kosong di data lama bisa berupa null atau 0000-00-00.
     */
    public static function date(?string $value, string $format = 'd/m/Y'): string
    {
        return blank($value) || str_starts_with($value, '0000') ? '-' : Carbon::parse($value)->format($format);
    }

    /**
     * Nomor pertama dalam bentuk 628xxx, atau null kalau bukan nomor HP.
     */
    public static function whatsapp(?string $phone): ?string
    {
        $digits = preg_replace('/[^0-9]/', '', explode('/', (string) $phone)[0]);

        return preg_match('/^(?:0|62)(8[0-9]{8,11})$/', $digits, $match) ? '62'.$match[1] : null;
    }

    public static function period(Carbon $date): string
    {
        return $date->copy()->locale('id')->translatedFormat('F Y');
    }
}
