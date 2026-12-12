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

    /**
     * Persen gaya Indonesia tanpa nol di belakang: 1.2 -> "1,2", 2.0 -> "2".
     */
    public static function percent(int|float|string|null $value): string
    {
        return str_replace('.', ',', rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.'));
    }

    /**
     * Angka dalam huruf (terbilang): 13000000 -> "tiga belas juta".
     */
    public static function inWords(int|float|string|null $value): string
    {
        $number = (int) round((float) $value);

        if ($number === 0) {
            return 'nol';
        }

        return trim(($number < 0 ? 'minus ' : '').static::wordsBelow(abs($number)));
    }

    private static function wordsBelow(int $number): string
    {
        $units = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

        return match (true) {
            $number < 12 => $units[$number],
            $number < 20 => $units[$number - 10].' belas',
            $number < 100 => trim($units[intdiv($number, 10)].' puluh '.static::wordsBelow($number % 10)),
            $number < 200 => trim('seratus '.static::wordsBelow($number - 100)),
            $number < 1000 => trim($units[intdiv($number, 100)].' ratus '.static::wordsBelow($number % 100)),
            $number < 2000 => trim('seribu '.static::wordsBelow($number - 1000)),
            $number < 1000000 => trim(static::wordsBelow(intdiv($number, 1000)).' ribu '.static::wordsBelow($number % 1000)),
            $number < 1000000000 => trim(static::wordsBelow(intdiv($number, 1000000)).' juta '.static::wordsBelow($number % 1000000)),
            $number < 1000000000000 => trim(static::wordsBelow(intdiv($number, 1000000000)).' miliar '.static::wordsBelow($number % 1000000000)),
            default => trim(static::wordsBelow(intdiv($number, 1000000000000)).' triliun '.static::wordsBelow($number % 1000000000000)),
        };
    }
}
