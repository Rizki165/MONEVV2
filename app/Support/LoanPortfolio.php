<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Data pinjaman dan perhitungan tunggakan yang dipakai Dashboard dan laporan.
 * Selama tabel pinjaman masih kosong, yang ditampilkan adalah data contoh.
 */
class LoanPortfolio
{
    /**
     * Kolektibilitas berdasarkan jumlah bulan angsuran yang menunggak.
     */
    public const QUALITY_RULES = [
        'Lancar' => '0 bulan',
        'Kurang Lancar' => '1 - 3 bulan',
        'Diragukan' => '4 - 6 bulan',
        'Macet' => '> 6 bulan',
    ];

    /**
     * Kualitas pinjaman menurut lama keterlambatan (hari), seperti di laporan tutup buku dan NPL cabang.
     */
    public const QUALITY_BY_DAYS = [
        'Lancar' => '0 - 30 hari',
        'Kurang Lancar' => '31 - 90 hari',
        'Diragukan' => '91 - 180 hari',
        'Macet' => 'di atas 180 hari',
    ];

    public static function qualityByDays(int $daysLate): string
    {
        return match (true) {
            $daysLate <= 30 => 'Lancar',
            $daysLate <= 90 => 'Kurang Lancar',
            $daysLate <= 180 => 'Diragukan',
            default => 'Macet',
        };
    }

    /**
     * Hari keterlambatan sejak angsuran tertua yang belum dibayar jatuh tempo. Angsuran pertama di tanggal mulai angsur,
     * atau sebulan setelah tanggal pinjam kalau tanggal mulai kosong.
     */
    public static function daysLate(object $loan, Carbon $date): int
    {
        if ($loan->balance <= 0) {
            return 0;
        }

        $start = filled($loan->MulaiAng ?? null) && ! str_starts_with((string) $loan->MulaiAng, '0000')
            ? Carbon::parse($loan->MulaiAng)
            : Carbon::parse($loan->TglPinjam)->addMonthNoOverflow();
        $oldestUnpaid = $start->startOfDay()->addMonthsNoOverflow((int) $loan->paid_count);

        return $oldestUnpaid->lt($date) ? (int) $oldestUnpaid->diffInDays($date->copy()->startOfDay()) : 0;
    }

    public static function quality(int $overdueMonths): string
    {
        return match (true) {
            $overdueMonths === 0 => 'Lancar',
            $overdueMonths <= 3 => 'Kurang Lancar',
            $overdueMonths <= 6 => 'Diragukan',
            default => 'Macet',
        };
    }

    public static function usesSampleData(): bool
    {
        $connection = DB::getDefaultConnection();

        return once(fn () => DB::connection($connection)->table('tpinjam')->doesntExist());
    }

    /**
     * Tanggal posisi data. Kalau bulan ini belum ada angsuran masuk, dipakai akhir bulan transaksi terakhir.
     */
    public static function reportDate(): Carbon
    {
        $lastPayment = static::usesSampleData() ? null : DB::table('tangsur')->max('TglBayar');

        if (! $lastPayment || Carbon::parse($lastPayment)->gte(today()->startOfMonth())) {
            return today();
        }

        return Carbon::parse($lastPayment)->endOfMonth()->startOfDay();
    }

    /**
     * Banyaknya angsuran yang sudah jatuh tempo sejak tanggal pinjam.
     */
    public static function monthsBetween(Carbon $loanDate, Carbon $date): int
    {
        $months = ($date->year - $loanDate->year) * 12 + $date->month - $loanDate->month;

        return $loanDate->copy()->startOfDay()->addMonthsNoOverflow($months)->gt($date) ? $months - 1 : $months;
    }

    /**
     * Posisi semua pinjaman (atau pinjaman satu anggota) per tanggal tertentu, dihitung dari angsuran yang sudah dibayar sampai tanggal itu.
     *
     * @return Collection<int, object>
     */
    public static function positions(Carbon $date, ?string $ktp = null): Collection
    {
        $monthStart = $date->copy()->startOfMonth()->toDateTimeString();
        $dayEnd = $date->copy()->endOfDay()->toDateTimeString();

        $payments = DB::table('tangsur')
            ->whereNotNull('TglBayar')
            ->where('TglBayar', '<=', $dayEnd)
            ->groupBy('NoPinjam')
            ->selectRaw('NoPinjam, count(*) as paid_count, sum(AngsuranPokok) as paid_principal')
            ->selectRaw('sum(case when TglBayar >= ? then 1 else 0 end) as month_count', [$monthStart])
            ->selectRaw('sum(case when TglBayar >= ? then AngsuranPokok else 0 end) as month_principal', [$monthStart])
            ->selectRaw('sum(case when TglBayar >= ? then AngsuranBunga else 0 end) as month_interest', [$monthStart])
            ->selectRaw('sum(case when TglBayar >= ? then Denda else 0 end) as month_penalty', [$monthStart]);

        return DB::table('tpinjam as p')
            ->leftJoinSub($payments, 'a', 'a.NoPinjam', '=', 'p.NoPinjam')
            ->where('p.TglPinjam', '<=', $dayEnd)
            ->when($ktp, fn (Builder $query) => $query->where('p.NoKTP', $ktp))
            ->orderBy('p.NoPinjam')
            ->get([
                'p.NoPinjam', 'p.NoKTP', 'p.NmPeminjam', 'p.AlamatP', 'p.Telp', 'p.Penagih', 'p.TglPinjam', 'p.MulaiAng', 'p.Jaminan', 'p.LamaAngsur',
                'p.Bunga', 'p.JmlPinjaman', 'p.JmlAngsur', 'p.JmlBunga',
                'a.paid_count', 'a.paid_principal', 'a.month_count', 'a.month_principal', 'a.month_interest', 'a.month_penalty',
            ])
            ->each(function (object $loan) use ($date) {
                $loan->balance = $loan->JmlPinjaman - (float) $loan->paid_principal;
                $loan->overdue_months = $loan->balance > 0
                    ? max(static::monthsBetween(Carbon::parse($loan->TglPinjam), $date) - (int) $loan->paid_count, 0)
                    : 0;
            });
    }

    /**
     * paid = jumlah angsuran yang sudah dibayar, paid_this_month = yang dibayar di bulan berjalan.
     */
    public static function loans(Carbon $date): array
    {
        return static::usesSampleData() ? static::sampleLoans() : static::databaseLoans($date);
    }

    private static function databaseLoans(Carbon $date): array
    {
        $savings = Savings::perMember($date);

        return static::positions($date)
            ->filter(fn (object $loan) => $loan->balance > 0)
            ->map(fn (object $loan) => [
                'no_pk' => $loan->NoPinjam,
                'name' => $loan->NmPeminjam,
                'collector' => strtoupper((string) $loan->Penagih),
                'loan_date' => Carbon::parse($loan->TglPinjam)->toDateString(),
                'tenor' => max((int) $loan->LamaAngsur, 1),
                'rate' => (float) $loan->Bunga,
                'principal' => (float) $loan->JmlPinjaman,
                'paid' => (int) $loan->paid_count,
                'paid_this_month' => (int) $loan->month_count,
                'savings' => $savings[$loan->NoKTP] ?? 0,
                'balance' => $loan->balance,
                'last_month_balance' => $loan->balance + (float) $loan->month_principal,
            ])
            ->values()
            ->all();
    }

    private static function sampleLoans(): array
    {
        return [
            ['no_pk' => '00007', 'name' => 'AULIA NUR AINI', 'collector' => 'HENDRA', 'loan_date' => '2025-03-03', 'tenor' => 24, 'rate' => 1.5, 'principal' => 14000000, 'paid' => 18, 'paid_this_month' => 0, 'savings' => 1250000],
            ['no_pk' => '00012', 'name' => 'FAZRIANI AGUSTIN', 'collector' => 'SLAMET', 'loan_date' => '2025-09-05', 'tenor' => 12, 'rate' => 1.5, 'principal' => 7000000, 'paid' => 6, 'paid_this_month' => 0, 'savings' => 400000],
            ['no_pk' => '00021', 'name' => 'BUDI SANTOSO', 'collector' => 'HENDRA', 'loan_date' => '2026-06-01', 'tenor' => 12, 'rate' => 1.5, 'principal' => 6000000, 'paid' => 3, 'paid_this_month' => 1, 'savings' => 500000],
            ['no_pk' => '00025', 'name' => 'SITI AMINAH', 'collector' => 'YUSUF', 'loan_date' => '2026-03-15', 'tenor' => 10, 'rate' => 1.25, 'principal' => 9000000, 'paid' => 6, 'paid_this_month' => 0, 'savings' => 2000000],
            ['no_pk' => '00030', 'name' => 'RINA MARLINA', 'collector' => 'YUSUF', 'loan_date' => '2026-01-02', 'tenor' => 12, 'rate' => 1.5, 'principal' => 5000000, 'paid' => 7, 'paid_this_month' => 0, 'savings' => 750000],
            ['no_pk' => '00034', 'name' => 'ANDI WIJAYA', 'collector' => 'HENDRA', 'loan_date' => '2026-08-20', 'tenor' => 6, 'rate' => 1.5, 'principal' => 4000000, 'paid' => 1, 'paid_this_month' => 0, 'savings' => 300000],
            ['no_pk' => '00041', 'name' => 'DEDI KURNIAWAN', 'collector' => 'SLAMET', 'loan_date' => '2026-07-01', 'tenor' => 12, 'rate' => 1.25, 'principal' => 8000000, 'paid' => 4, 'paid_this_month' => 1, 'savings' => 1100000],
            ['no_pk' => '00045', 'name' => 'NELDA ENDARYANI', 'collector' => 'YUSUF', 'loan_date' => '2026-02-01', 'tenor' => 10, 'rate' => 1.5, 'principal' => 4000000, 'paid' => 8, 'paid_this_month' => 0, 'savings' => 650000],
            ['no_pk' => '00050', 'name' => 'TRI SUDARMANTO', 'collector' => 'SLAMET', 'loan_date' => '2026-05-10', 'tenor' => 12, 'rate' => 1.5, 'principal' => 10000000, 'paid' => 5, 'paid_this_month' => 0, 'savings' => 1500000],
            ['no_pk' => '00052', 'name' => 'WAHYU HIDAYAT', 'collector' => 'HENDRA', 'loan_date' => '2026-04-12', 'tenor' => 12, 'rate' => 1.5, 'principal' => 6000000, 'paid' => 4, 'paid_this_month' => 0, 'savings' => 450000],
            ['no_pk' => '00055', 'name' => 'SRI WAHYUNI', 'collector' => 'YUSUF', 'loan_date' => '2025-08-20', 'tenor' => 12, 'rate' => 1.25, 'principal' => 5000000, 'paid' => 9, 'paid_this_month' => 0, 'savings' => 900000],
            ['no_pk' => '00058', 'name' => 'AGUS SETIAWAN', 'collector' => 'SLAMET', 'loan_date' => '2026-05-25', 'tenor' => 10, 'rate' => 1.5, 'principal' => 3000000, 'paid' => 3, 'paid_this_month' => 0, 'savings' => 250000],
            ['no_pk' => '00061', 'name' => 'DEWI LESTARI', 'collector' => 'HENDRA', 'loan_date' => '2026-07-15', 'tenor' => 6, 'rate' => 1.5, 'principal' => 2500000, 'paid' => 2, 'paid_this_month' => 0, 'savings' => 200000],
            ['no_pk' => '00063', 'name' => 'BAMBANG PRASETYO', 'collector' => 'YUSUF', 'loan_date' => '2025-11-01', 'tenor' => 12, 'rate' => 1.5, 'principal' => 12000000, 'paid' => 9, 'paid_this_month' => 0, 'savings' => 1800000],
            ['no_pk' => '00066', 'name' => 'RATNA SARI', 'collector' => 'SLAMET', 'loan_date' => '2026-03-08', 'tenor' => 12, 'rate' => 1.25, 'principal' => 7500000, 'paid' => 5, 'paid_this_month' => 0, 'savings' => 700000],
            ['no_pk' => '00068', 'name' => 'JOKO SUSILO', 'collector' => 'HENDRA', 'loan_date' => '2025-06-18', 'tenor' => 12, 'rate' => 1.5, 'principal' => 9000000, 'paid' => 10, 'paid_this_month' => 0, 'savings' => 1350000],
            ['no_pk' => '00070', 'name' => 'LINDA KUSUMA', 'collector' => 'YUSUF', 'loan_date' => '2026-09-10', 'tenor' => 6, 'rate' => 1.5, 'principal' => 3000000, 'paid' => 0, 'paid_this_month' => 0, 'savings' => 150000],
            ['no_pk' => '00072', 'name' => 'HARYANTO', 'collector' => 'SLAMET', 'loan_date' => '2026-02-14', 'tenor' => 18, 'rate' => 1.25, 'principal' => 15000000, 'paid' => 5, 'paid_this_month' => 0, 'savings' => 2200000],
            ['no_pk' => '00075', 'name' => 'MEGA PUSPITA', 'collector' => 'HENDRA', 'loan_date' => '2026-01-20', 'tenor' => 10, 'rate' => 1.5, 'principal' => 4500000, 'paid' => 5, 'paid_this_month' => 0, 'savings' => 550000],
            ['no_pk' => '00078', 'name' => 'RUDI HARTONO', 'collector' => 'YUSUF', 'loan_date' => '2026-06-28', 'tenor' => 12, 'rate' => 1.5, 'principal' => 5500000, 'paid' => 3, 'paid_this_month' => 0, 'savings' => 400000],
            ['no_pk' => '00080', 'name' => 'SUSI SUSANTI', 'collector' => 'SLAMET', 'loan_date' => '2025-12-01', 'tenor' => 12, 'rate' => 1.5, 'principal' => 8500000, 'paid' => 10, 'paid_this_month' => 0, 'savings' => 1000000],
            ['no_pk' => '00083', 'name' => 'EKO PRABOWO', 'collector' => 'HENDRA', 'loan_date' => '2026-04-30', 'tenor' => 12, 'rate' => 1.25, 'principal' => 6500000, 'paid' => 4, 'paid_this_month' => 0, 'savings' => 600000],
            ['no_pk' => '00085', 'name' => 'ARIF RAHMAN', 'collector' => 'HENDRA', 'loan_date' => '2026-03-01', 'tenor' => 12, 'rate' => 1.5, 'principal' => 6000000, 'paid' => 8, 'paid_this_month' => 1, 'savings' => 800000],
            ['no_pk' => '00086', 'name' => 'NUR HASANAH', 'collector' => 'YUSUF', 'loan_date' => '2026-05-02', 'tenor' => 10, 'rate' => 1.5, 'principal' => 4000000, 'paid' => 6, 'paid_this_month' => 1, 'savings' => 500000],
            ['no_pk' => '00087', 'name' => 'TEGUH SANTOSO', 'collector' => 'SLAMET', 'loan_date' => '2026-04-15', 'tenor' => 12, 'rate' => 1.25, 'principal' => 8000000, 'paid' => 6, 'paid_this_month' => 0, 'savings' => 950000],
            ['no_pk' => '00088', 'name' => 'YULIANA', 'collector' => 'HENDRA', 'loan_date' => '2026-06-20', 'tenor' => 12, 'rate' => 1.5, 'principal' => 5000000, 'paid' => 4, 'paid_this_month' => 0, 'savings' => 450000],
            ['no_pk' => '00089', 'name' => 'FAJAR NUGROHO', 'collector' => 'YUSUF', 'loan_date' => '2026-08-01', 'tenor' => 6, 'rate' => 1.5, 'principal' => 3000000, 'paid' => 3, 'paid_this_month' => 1, 'savings' => 300000],
            ['no_pk' => '00090', 'name' => 'MAYA SAFITRI', 'collector' => 'SLAMET', 'loan_date' => '2026-02-25', 'tenor' => 18, 'rate' => 1.25, 'principal' => 12000000, 'paid' => 8, 'paid_this_month' => 0, 'savings' => 1600000],
            ['no_pk' => '00091', 'name' => 'HENDRO WIBOWO', 'collector' => 'HENDRA', 'loan_date' => '2026-09-12', 'tenor' => 12, 'rate' => 1.5, 'principal' => 7000000, 'paid' => 1, 'paid_this_month' => 0, 'savings' => 350000],
            ['no_pk' => '00092', 'name' => 'INDAH PERMATA', 'collector' => 'YUSUF', 'loan_date' => '2026-07-02', 'tenor' => 10, 'rate' => 1.5, 'principal' => 4500000, 'paid' => 4, 'paid_this_month' => 1, 'savings' => 600000],
            ['no_pk' => '00093', 'name' => 'SUPRIYADI', 'collector' => 'SLAMET', 'loan_date' => '2026-01-18', 'tenor' => 12, 'rate' => 1.5, 'principal' => 6500000, 'paid' => 9, 'paid_this_month' => 0, 'savings' => 900000],
            ['no_pk' => '00094', 'name' => 'KARTIKA DEWI', 'collector' => 'HENDRA', 'loan_date' => '2026-10-05', 'tenor' => 6, 'rate' => 1.5, 'principal' => 2000000, 'paid' => 0, 'paid_this_month' => 0, 'savings' => 100000],
            ['no_pk' => '00095', 'name' => 'ROSYID ALI', 'collector' => 'YUSUF', 'loan_date' => '2025-12-01', 'tenor' => 12, 'rate' => 1.25, 'principal' => 10000000, 'paid' => 11, 'paid_this_month' => 1, 'savings' => 1700000],
            ['no_pk' => '00096', 'name' => 'WINDA SARI', 'collector' => 'SLAMET', 'loan_date' => '2026-05-28', 'tenor' => 12, 'rate' => 1.5, 'principal' => 5500000, 'paid' => 5, 'paid_this_month' => 0, 'savings' => 500000],
            ['no_pk' => '00097', 'name' => 'BAYU PAMUNGKAS', 'collector' => 'HENDRA', 'loan_date' => '2026-03-22', 'tenor' => 12, 'rate' => 1.5, 'principal' => 9000000, 'paid' => 7, 'paid_this_month' => 0, 'savings' => 1200000],
            ['no_pk' => '00098', 'name' => 'LESTARI HANDAYANI', 'collector' => 'YUSUF', 'loan_date' => '2026-08-01', 'tenor' => 10, 'rate' => 1.25, 'principal' => 3500000, 'paid' => 3, 'paid_this_month' => 1, 'savings' => 300000],
            ['no_pk' => '00099', 'name' => 'DONI SAPUTRA', 'collector' => 'SLAMET', 'loan_date' => '2026-06-08', 'tenor' => 12, 'rate' => 1.5, 'principal' => 6000000, 'paid' => 4, 'paid_this_month' => 0, 'savings' => 550000],
        ];
    }

    /**
     * Hitung posisi setiap pinjaman per tanggal laporan, termasuk yang lancar (status 'Lancar').
     */
    public static function rows(Carbon $dateTo): Collection
    {
        $monthStart = $dateTo->copy()->startOfMonth();
        $monthEnd = $dateTo->copy()->endOfMonth();

        return collect(static::loans($dateTo))->map(function ($loan) use ($dateTo, $monthStart, $monthEnd) {
            $loanDate = Carbon::parse($loan['loan_date']);
            $principalPart = $loan['principal'] / $loan['tenor'];
            $interestPart = $loan['principal'] * $loan['rate'] / 100;

            // Angsuran sampai akhir bulan laporan. Selama masih ada yang belum dibayar, tagihan terus
            // bertambah tiap bulan walaupun sudah lewat tenor (bunga saja, pokok sudah jatuh tempo semua).
            $installments = collect();
            for ($i = 1; ; $i++) {
                $dueDate = $loanDate->copy()->addMonthsNoOverflow($i);
                $isExtension = $i > $loan['tenor'];

                $isSettled = ($loan['balance'] ?? 0) <= 0 && $loan['paid'] >= $i - 1;

                if ($dueDate->gt($monthEnd) || ($isExtension && $isSettled)) {
                    break;
                }

                $installments->push([
                    'due_date' => $dueDate,
                    'principal' => $isExtension ? 0 : $principalPart,
                    'interest' => $interestPart,
                    'is_extension' => $isExtension,
                    'is_paid' => $i <= $loan['paid'],
                ]);
            }

            $dueUntilDate = $installments->filter(fn ($item) => $item['due_date']->lte($dateTo));
            $unpaid = $dueUntilDate->reject(fn ($item) => $item['is_paid']);
            $arrears = $unpaid->filter(fn ($item) => $item['due_date']->lt($monthStart));
            $late = $unpaid->filter(fn ($item) => $item['due_date']->gte($monthStart));
            $bill = $installments->first(fn ($item) => $item['due_date']->gte($monthStart));

            $arrearsMonths = $arrears->count();

            return [
                'no_pk' => $loan['no_pk'],
                'loan_date' => $loanDate->toDateString(),
                'tenor' => $loan['tenor'],
                'paid_off_date' => $loanDate->copy()->addMonthsNoOverflow($loan['tenor'])->toDateString(),
                'name' => $loan['name'],
                'collector' => $loan['collector'],
                'rate' => $loan['rate'],
                'principal' => $loan['principal'],
                'last_month_balance' => $loan['last_month_balance'] ?? $loan['principal'] - $principalPart * min($loan['paid'] - $loan['paid_this_month'], $loan['tenor']),
                'late_days' => $late->isNotEmpty() ? (int) $late->first()['due_date']->diffInDays($dateTo) : 0,
                'late_principal' => $late->sum('principal'),
                'late_interest' => $late->sum('interest'),
                'arrears_months' => $arrearsMonths,
                'arrears_principal' => $arrears->sum('principal'),
                'arrears_interest' => $arrears->sum('interest'),
                'arrears_total' => $arrears->sum('principal') + $arrears->sum('interest'),
                'balance' => $loan['balance'] ?? $loan['principal'] - $principalPart * min($loan['paid'], $loan['tenor']),
                'savings' => $loan['savings'],
                // Tagihan bulan laporan (jatuh tempo kapan saja di bulan itu)
                'has_bill' => $bill !== null,
                'bill_paid' => $bill['is_paid'] ?? false,
                'bill_principal' => $bill['principal'] ?? 0,
                'bill_interest' => $bill['interest'] ?? 0,
                'bill_amount' => $bill ? $bill['principal'] + $bill['interest'] : 0,
                'overdue_months' => $unpaid->count(),
                'status' => static::quality($unpaid->count()),
                'is_overdue' => $unpaid->isNotEmpty(),
            ];
        });
    }
}
