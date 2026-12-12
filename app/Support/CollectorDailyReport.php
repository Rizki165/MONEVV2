<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Laporan tagihan harian per kolektor (lembar RINCIAN NPL dan NPL tutup buku cabang): target bulan ini,
 * realisasi hari ini dan sejak awal bulan, tagihan terlambat, pinjaman baru/perpanjangan, dan kualitas pinjaman.
 */
class CollectorDailyReport
{
    /**
     * @return array{collectors: list<string>, target: Collection, daily: Collection, monthly: Collection, lateToDate: Collection, overdue: Collection, newLoans: Collection, quality: Collection}
     */
    public static function make(Carbon $date): array
    {
        $loans = static::loans($date);
        $billed = $loans->where('is_billed', true);

        // Angsuran yang masuk tepat di tanggal laporan
        $today = DB::table('tangsur')
            ->whereBetween('TglBayar', [$date->copy()->startOfDay()->toDateTimeString(), $date->copy()->endOfDay()->toDateTimeString()])
            ->groupBy('NoPinjam')
            ->selectRaw('NoPinjam, sum(AngsuranPokok) as principal, sum(AngsuranBunga) as interest')
            ->get()
            ->filter(fn (object $payment) => $loans->has($payment->NoPinjam));

        $newLoans = DB::table('tpinjam')
            ->whereBetween('TglPinjam', [$date->copy()->startOfMonth()->toDateTimeString(), $date->copy()->endOfDay()->toDateTimeString()])
            ->get(['Penagih', 'JmlPinjaman', 'JenisPinjaman'])
            ->map(fn (object $loan) => (object) [
                'collector' => static::collector($loan->Penagih),
                'amount' => (float) $loan->JmlPinjaman,
                'isExtension' => str_starts_with(strtoupper((string) $loan->JenisPinjaman), 'PERPANJANG'),
            ]);

        $collectors = static::collectorOrder($billed->pluck('collector')->merge($newLoans->pluck('collector'))->unique());
        $perCollector = fn (callable $make) => collect($collectors)->mapWithKeys(fn (string $name) => [$name => $make($name)]);
        $target = fn (object $loan) => $loan->target_principal;
        $targetInterest = fn (object $loan) => $loan->target_interest;
        $opening = fn (object $loan) => $loan->opening;

        $targets = $perCollector(fn (string $name) => static::summary($billed->where('collector', $name), $target, $targetInterest, $opening));
        $monthly = $perCollector(fn (string $name) => static::summary(
            $billed->where('collector', $name)->where('paid_this_month', true),
            fn (object $loan) => $loan->month_principal,
            fn (object $loan) => $loan->month_interest,
            $opening,
        ));

        return [
            'collectors' => $collectors,
            'target' => $targets,
            'daily' => $perCollector(function (string $name) use ($today, $loans) {
                $rows = $today->filter(fn (object $payment) => $loans[$payment->NoPinjam]->collector === $name)
                    ->map(fn (object $payment) => (object) [
                        'amount' => $loans[$payment->NoPinjam]->amount,
                        'principal' => (float) $payment->principal,
                        'interest' => (float) $payment->interest,
                        'opening' => $loans[$payment->NoPinjam]->balance + (float) $payment->principal,
                    ]);

                return static::summary($rows, fn ($row) => $row->principal, fn ($row) => $row->interest, fn ($row) => $row->opening);
            }),
            'monthly' => $monthly,
            // Sudah lewat tanggal jatuh tempo bulan ini tetapi belum membayar: saldo = sisa pinjaman
            'lateToDate' => $perCollector(fn (string $name) => static::summary(
                $billed->where('collector', $name)->where('paid_this_month', false)->filter(fn (object $loan) => $loan->due_date->lte($date)),
                $target,
                $targetInterest,
                $opening,
                keepBalance: true,
            )),
            // Semua yang belum membayar bulan ini; pokok/bunga = realisasi bulanan dikurangi target (minus = kurang)
            'overdue' => $perCollector(function (string $name) use ($billed, $targets, $monthly, $target, $targetInterest, $opening) {
                $unpaid = static::summary($billed->where('collector', $name)->where('paid_this_month', false), $target, $targetInterest, $opening, keepBalance: true);
                $principal = $monthly[$name]['principal'] - $targets[$name]['principal'];
                $interest = $monthly[$name]['interest'] - $targets[$name]['interest'];

                return ['principal' => $principal, 'interest' => $interest, 'total' => $principal + $interest] + $unpaid;
            }),
            'newLoans' => $perCollector(function (string $name) use ($newLoans) {
                $rows = $newLoans->where('collector', $name);

                return [
                    'new_people' => $rows->where('isExtension', false)->count(),
                    'new_amount' => $rows->where('isExtension', false)->sum('amount'),
                    'extension_people' => $rows->where('isExtension', true)->count(),
                    'extension_amount' => $rows->where('isExtension', true)->sum('amount'),
                    'people' => $rows->count(),
                    'amount' => $rows->sum('amount'),
                ];
            }),
            'quality' => $perCollector(fn (string $name) => static::quality($billed->where('collector', $name))),
        ];
    }

    /**
     * Kualitas pinjaman (lembar NPL): total pinjaman dengan sisa awal bulan, lalu saldo sekarang per kualitas.
     *
     * @param  Collection<string, object>  $loans
     * @return array{people: int, amount: float, opening: float, qualities: array<string, array{people: int, balance: float}>, balance: float, npl_people: int, npl_balance: float}
     */
    public static function quality(Collection $loans): array
    {
        $bad = $loans->where('quality', '!=', 'Lancar');

        return [
            'people' => $loans->count(),
            'amount' => (float) $loans->sum('amount'),
            'opening' => (float) $loans->sum('opening'),
            'qualities' => collect(LoanPortfolio::QUALITY_BY_DAYS)->keys()->mapWithKeys(fn (string $quality) => [$quality => [
                'people' => $loans->where('quality', $quality)->count(),
                'balance' => (float) $loans->where('quality', $quality)->sum('balance'),
            ]])->all(),
            'balance' => (float) $loans->sum('balance'),
            'npl_people' => $bad->count(),
            'npl_balance' => (float) $bad->sum('balance'),
        ];
    }

    /**
     * Kualitas pinjaman satu cabang per kolektor, untuk halaman NPL.
     *
     * @return Collection<string, array<string, mixed>>
     */
    public static function qualityByCollector(Carbon $date): Collection
    {
        $billed = static::loans($date)->where('is_billed', true);

        return collect(static::collectorOrder($billed->pluck('collector')->unique()))
            ->mapWithKeys(fn (string $name) => [$name => static::quality($billed->where('collector', $name))]);
    }

    /**
     * Menjumlahkan beberapa baris kualitas (mis. semua kolektor atau semua cabang).
     *
     * @param  Collection<int|string, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public static function sumQuality(Collection $rows): array
    {
        return [
            'people' => (int) $rows->sum('people'),
            'amount' => (float) $rows->sum('amount'),
            'opening' => (float) $rows->sum('opening'),
            'qualities' => collect(LoanPortfolio::QUALITY_BY_DAYS)->keys()->mapWithKeys(fn (string $quality) => [$quality => [
                'people' => (int) $rows->sum(fn (array $row) => $row['qualities'][$quality]['people']),
                'balance' => (float) $rows->sum(fn (array $row) => $row['qualities'][$quality]['balance']),
            ]])->all(),
            'balance' => (float) $rows->sum('balance'),
            'npl_people' => (int) $rows->sum('npl_people'),
            'npl_balance' => (float) $rows->sum('npl_balance'),
        ];
    }

    /**
     * Pinjaman per tanggal laporan. is_billed = sudah berjalan sebelum bulan ini dan masih bersisa di awal bulan
     * (dasar target, tagihan, dan kualitas pinjaman).
     *
     * @return Collection<string, object>
     */
    private static function loans(Carbon $date): Collection
    {
        $monthStart = $date->copy()->startOfMonth();

        return LoanPortfolio::positions($date)->map(function (object $loan) use ($date, $monthStart) {
            $opening = $loan->balance + (float) $loan->month_principal;
            $isBilled = Carbon::parse($loan->TglPinjam)->lt($monthStart) && $opening > 0;
            $firstDue = filled($loan->MulaiAng) && ! str_starts_with((string) $loan->MulaiAng, '0000') ? Carbon::parse($loan->MulaiAng) : Carbon::parse($loan->TglPinjam);

            return (object) [
                'number' => $loan->NoPinjam,
                'collector' => static::collector($loan->Penagih),
                'amount' => (float) $loan->JmlPinjaman,
                'opening' => $opening,
                'balance' => (float) $loan->balance,
                'is_billed' => $isBilled,
                'target_principal' => $isBilled ? min((float) $loan->JmlAngsur, $opening) : 0.0,
                'target_interest' => $isBilled ? (float) $loan->JmlBunga : 0.0,
                'month_principal' => (float) $loan->month_principal,
                'month_interest' => (float) $loan->month_interest,
                'paid_this_month' => (int) $loan->month_count > 0,
                'due_date' => $monthStart->copy()->day(min($firstDue->day, $monthStart->daysInMonth)),
                'quality' => LoanPortfolio::qualityByDays(LoanPortfolio::daysLate($loan, $date)),
            ];
        })->keyBy('number');
    }

    /**
     * Baris ringkasan: orang, pinjaman, sisa, pokok, bunga, jumlah, dan saldo (sisa dikurangi pokok, atau sisa saja).
     *
     * @return array{people: int, amount: float, opening: float, principal: float, interest: float, total: float, closing: float}
     */
    private static function summary(Collection $rows, callable $principal, callable $interest, callable $opening, bool $keepBalance = false): array
    {
        $openingTotal = (float) $rows->sum($opening);
        $principalTotal = (float) $rows->sum($principal);
        $interestTotal = (float) $rows->sum($interest);

        return [
            'people' => $rows->count(),
            'amount' => (float) $rows->sum('amount'),
            'opening' => $openingTotal,
            'principal' => $principalTotal,
            'interest' => $interestTotal,
            'total' => $principalTotal + $interestTotal,
            'closing' => $keepBalance ? $openingTotal : $openingTotal - $principalTotal,
        ];
    }

    private static function collector(?string $name): string
    {
        return strtoupper(trim((string) $name)) ?: '-';
    }

    /**
     * Urutan kolektor mengikuti daftar Kolektor & Kasir, nama lain (mis. kolektor yang sudah dihapus) di belakang.
     *
     * @param  Collection<int, string>  $names
     * @return list<string>
     */
    private static function collectorOrder(Collection $names): array
    {
        $listed = DB::table('mcolector')->orderBy('Colector')->pluck('Colector')->map(fn ($name) => static::collector($name));

        return $listed->intersect($names)->merge($names->diff($listed)->sort())->values()->all();
    }
}
