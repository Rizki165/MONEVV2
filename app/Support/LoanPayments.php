<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Angsuran pinjaman: jatuh tempo berikutnya, denda, dan sisa pinjaman.
 */
class LoanPayments
{
    /**
     * Hitung ulang sisa pinjaman dari angsuran yang sudah dibayar.
     */
    public static function sync(string $loanNumber): void
    {
        $loan = DB::table('tpinjam')->where('NoPinjam', $loanNumber)->first();
        $paid = DB::table('tangsur')
            ->where('NoPinjam', $loanNumber)
            ->whereNotNull('TglBayar')
            ->selectRaw('count(*) as jumlah, sum(AngsuranPokok) as pokok, sum(AngsuranBunga) as bunga, max(TglBayar) as terakhir')
            ->first();

        $balance = $loan->JmlPinjaman - (float) $paid->pokok;

        DB::table('tpinjam')->where('NoPinjam', $loanNumber)->update([
            'SisaP' => $balance,
            'AngsuranKe' => $paid->jumlah,
            'TotalPokok' => (float) $paid->pokok,
            'TotalBunga' => (float) $paid->bunga,
            'TglLunas' => $balance <= 0 ? $paid->terakhir : null,
        ]);
    }

    /**
     * Tagihan tertua yang belum dibayar. Kalau belum dibuat lewat Tutup Bulan, jatuh temponya sebulan setelah yang terakhir.
     *
     * @return array{id: int|null, number: int, due_date: Carbon}
     */
    public static function next(object $loan): array
    {
        $number = DB::table('tangsur')->where('NoPinjam', $loan->NoPinjam)->whereNotNull('TglBayar')->count() + 1;
        $pending = DB::table('tangsur')->where('NoPinjam', $loan->NoPinjam)->whereNull('TglBayar')->orderBy('TglJTA')->first();

        if ($pending) {
            return ['id' => (int) $pending->Id, 'number' => $number, 'due_date' => Carbon::parse($pending->TglJTA)];
        }

        return ['id' => null, 'number' => $number, 'due_date' => static::nextDueDate($loan)];
    }

    public static function nextDueDate(object $loan): Carbon
    {
        $last = DB::table('tangsur')->where('NoPinjam', $loan->NoPinjam)->max('TglJTA');
        $loanDate = Carbon::parse($loan->TglPinjam)->startOfDay();

        if (! $last) {
            return $loanDate->addMonthsNoOverflow(1);
        }

        $months = LoanPortfolio::monthsBetween($loanDate, Carbon::parse($last)) + 1;

        return $loanDate->addMonthsNoOverflow($months);
    }

    /**
     * Denda per hari terlambat di luar toleransi. Pinjaman sejak 2026 tanpa denda (0%).
     */
    public static function penaltyPerDay(object $loan): float
    {
        return $loan->Persen_Denda / 100 * ($loan->JmlAngsur + $loan->JmlBunga);
    }

    /**
     * Pinjaman belum lunas yang belum punya tagihan jatuh tempo di bulan tertentu.
     *
     * @return Collection<int, object>
     */
    public static function unbilled(Carbon $month): Collection
    {
        $monthStart = $month->copy()->startOfMonth()->toDateTimeString();
        $billed = DB::table('tangsur')
            ->whereBetween('TglJTA', [$monthStart, $month->copy()->endOfMonth()->toDateTimeString()])
            ->pluck('NoPinjam')
            ->flip();

        return DB::table('tpinjam')
            ->where('SisaP', '>', 0)
            ->where('TglPinjam', '<', $monthStart)
            ->orderBy('NoPinjam')
            ->get()
            ->reject(fn (object $loan) => $billed->has($loan->NoPinjam))
            ->values();
    }

    /**
     * Buat tagihan jatuh tempo untuk semua pinjaman yang belum lunas di bulan tertentu.
     */
    public static function createDueDates(Carbon $month): int
    {
        $monthStart = $month->copy()->startOfMonth();

        return DB::transaction(function () use ($monthStart) {
            $id = LegacyTable::nextId('tangsur');
            $rows = static::unbilled($monthStart)->map(function (object $loan, int $index) use ($id, $monthStart) {
                $loanDate = Carbon::parse($loan->TglPinjam)->startOfDay();
                $months = (int) $loanDate->copy()->startOfMonth()->diffInMonths($monthStart);

                return [
                    'Id' => $id + $index,
                    'Cabang' => $loan->Cabang,
                    'NoPinjam' => $loan->NoPinjam,
                    'AngsuranKe' => $loan->AngsuranKe + 1,
                    'TglJTA' => $loanDate->addMonthsNoOverflow($months)->toDateTimeString(),
                    'AngsuranPokok' => 0,
                    'AngsuranBunga' => 0,
                    'SisaNow' => $loan->SisaP,
                    'Closed' => 0,
                    'TglUpdate' => now(),
                    'UpdateBy' => auth()->user()?->username,
                ];
            });

            $rows->chunk(500)->each(fn ($chunk) => DB::table('tangsur')->insert($chunk->all()));

            return $rows->count();
        });
    }
}
