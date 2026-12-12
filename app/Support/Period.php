<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Membaca filter bulan dan tanggal dari URL. Nilai yang tidak valid diganti dengan bawaan.
 */
class Period
{
    public static function month(string $key = 'bulan', ?Carbon $default = null): Carbon
    {
        return static::parse($key, 'Y-m') ?? $default ?? LoanPortfolio::reportDate()->startOfMonth();
    }

    /**
     * Bulan dari URL, atau null kalau tidak diisi atau tidak valid.
     */
    public static function optionalMonth(string $key): ?Carbon
    {
        return static::parse($key, 'Y-m');
    }

    public static function date(string $key, Carbon $default): Carbon
    {
        return static::parse($key, 'Y-m-d') ?? $default;
    }

    public static function year(string $key = 'tahun'): int
    {
        $year = request()->integer($key);

        return $year >= 2000 && $year <= 2100 ? $year : LoanPortfolio::reportDate()->year;
    }

    private static function parse(string $key, string $format): ?Carbon
    {
        $value = request()->input($key);

        return is_string($value) && Carbon::canBeCreatedFromFormat($value, $format) ? Carbon::createFromFormat('!'.$format, $value) : null;
    }
}
