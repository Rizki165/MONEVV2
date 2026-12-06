<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Pekerjaan akhir bulan: membukukan semua transaksi dan membuat tagihan bulan berikutnya.
 */
class MonthClosing
{
    /**
     * Bulan terakhir yang sudah selesai, yaitu bulan yang seharusnya sudah ditutup.
     */
    public static function month(): Carbon
    {
        $month = LoanPortfolio::reportDate()->startOfMonth();

        return $month->isSameMonth(today()) ? $month->subMonthNoOverflow() : $month;
    }

    /**
     * @return Collection<string, Collection<int, array<string, mixed>>> jenis => transaksi yang belum dibukukan
     */
    public static function pending(Carbon $month): Collection
    {
        $isLocked = Posting::isBeforeFirstJournal($month);

        return collect(Posting::KINDS)->map(fn (string $label, string $kind) => $isLocked ? collect() : Posting::pending($kind, $month));
    }
}
