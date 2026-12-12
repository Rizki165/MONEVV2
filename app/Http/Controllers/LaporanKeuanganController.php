<?php

namespace App\Http\Controllers;

use App\Support\Branch;
use App\Support\DailyTransactions;
use App\Support\FinancialStatement;
use App\Support\Format;
use App\Support\LoanPortfolio;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class LaporanKeuanganController extends Controller
{
    private const DAILY_REPORT_MAX_DAYS = 30;

    public function cashFlow(): View
    {
        $month = Period::month('bulan', $this->reportDate()->startOfMonth());

        return view('keuangan.arus-kas', ['month' => $month] + $this->columns(fn () => FinancialStatement::cashFlow($month)));
    }

    /**
     * Di Konsolidasi, angka tiap bulan adalah jumlah semua cabang.
     */
    public function monthlyCashFlow(): View
    {
        $year = Period::year();
        $until = $this->reportDate();
        $data = $this->columns(fn () => FinancialStatement::monthlyCashSummary($year, $until));
        $branches = collect($data['columns']);

        return view('keuangan.arus-kas-bulanan', [
            'year' => $year,
            'branchNames' => array_keys($data['columns']),
            'months' => $branches->isEmpty() ? collect() : $branches->first()->map(fn (array $row, int $index) => collect($row)
                ->map(fn ($value, string $key) => $key === 'month' ? $value : $branches->sum(fn (Collection $months) => $months[$index][$key] ?? 0))
                ->all()),
        ] + $data);
    }

    /**
     * Semua transaksi kas dan bank per hari. Paling lama sebulan sekali tampil supaya halamannya tetap ringan.
     */
    public function dailyTransactions(Request $request): View
    {
        $byInputDate = $request->query('menurut') !== 'pembukuan';
        $lastDate = Branch::isConsolidated()
            ? Branch::each(fn () => DailyTransactions::lastDate($byInputDate))->filter()->max() ?? today()
            : DailyTransactions::lastDate($byInputDate);
        $from = Period::date('dari', $lastDate);
        $until = Period::date('sampai', $from);

        if ($until->lt($from)) {
            [$from, $until] = [$until, $from];
        }

        $isShortened = $from->diffInDays($until) > self::DAILY_REPORT_MAX_DAYS;

        if ($isShortened) {
            $until = $from->copy()->addDays(self::DAILY_REPORT_MAX_DAYS);
        }

        $data = $this->columns(fn () => DailyTransactions::report($from, $until, $byInputDate));

        return view($data['isConsolidated'] ? 'keuangan.harian-gabungan' : 'keuangan.harian', [
            'from' => $from,
            'until' => $until,
            'byInputDate' => $byInputDate,
            'isShortened' => $isShortened,
            'report' => collect($data['columns'])->first(),
        ] + $data);
    }

    public function profitAndLoss(Request $request): View
    {
        return view('keuangan.shu', Branch::isConsolidated()
            ? $this->consolidated(FinancialStatement::profitAndLoss(...))
            : $this->compared($request, FinancialStatement::profitAndLoss(...)));
    }

    public function balanceSheet(Request $request): View
    {
        return view('keuangan.neraca', Branch::isConsolidated()
            ? $this->consolidated(FinancialStatement::balanceSheet(...))
            : $this->compared($request, FinancialStatement::balanceSheet(...)));
    }

    /**
     * SHU setiap bulan dari Januari sampai bulan terpilih, dengan kolom jumlah (SHU sejak awal tahun).
     */
    public function monthlyProfitAndLoss(): View
    {
        return view('keuangan.shu', $this->monthly(FinancialStatement::profitAndLoss(...)) + ['summaryMode' => 'jumlah']);
    }

    /**
     * Posisi neraca di akhir setiap bulan dari Januari sampai bulan terpilih.
     */
    public function monthlyBalanceSheet(): View
    {
        return view('keuangan.neraca', $this->monthly(FinancialStatement::balanceSheet(...)) + ['summaryMode' => 'tanpa']);
    }

    /**
     * Satu kolom per bulan. Di Konsolidasi setiap kolom berisi jumlah semua cabang.
     *
     * @param  callable(Carbon): array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function monthly(callable $report): array
    {
        $until = Period::month('bulan', $this->reportDate()->startOfMonth());
        $months = collect(range(1, $until->month))->map(fn (int $month) => Carbon::create($until->year, $month));
        $unavailable = collect();

        $columns = $months->mapWithKeys(function (Carbon $month) use ($report, &$unavailable) {
            $label = strtoupper($month->copy()->locale('id')->translatedFormat('F'));

            if (! Branch::isConsolidated()) {
                return [$label => $report($month)];
            }

            $reports = Branch::each(fn () => $report($month));
            $unavailable = $reports->filter(fn ($columns) => $columns === null)->keys();

            return [$label => static::sumStatements($reports->filter()->values())];
        });

        return [
            'month' => $until,
            'compare' => null,
            'choice' => '',
            'monthly' => true,
            'isConsolidated' => Branch::isConsolidated(),
            'unavailable' => $unavailable,
            'columns' => $columns->all(),
        ];
    }

    /**
     * Menjumlahkan laporan yang sama dari beberapa cabang: baris akun digabung menurut kode akun, angka total dijumlahkan.
     *
     * @param  Collection<int, array<string, mixed>>  $reports
     * @return array<string, mixed>
     */
    private static function sumStatements(Collection $reports): array
    {
        $merge = function (Collection $values) use (&$merge) {
            if ($values->every(fn ($value) => $value === null || is_numeric($value))) {
                return $values->sum();
            }

            $lists = $values->map(fn ($value) => collect($value));
            $sample = $lists->flatten(1)->first();

            if (is_array($sample) && array_key_exists('code', $sample)) {
                return $lists->flatten(1)->groupBy('code')->map(fn (Collection $lines) => ['amount' => $lines->sum('amount')] + $lines->first())->values();
            }

            $merged = $lists->flatMap(fn (Collection $list) => $list->keys())->unique()
                ->mapWithKeys(fn ($key) => [$key => $merge($lists->map(fn (Collection $list) => $list->get($key)))]);

            return is_array($values->first(fn ($value) => $value !== null)) ? $merged->all() : $merged;
        };

        return $merge($reports);
    }

    /**
     * Laporan cabang yang dibuka (satu kolom), atau di Konsolidasi satu kolom per cabang.
     *
     * @param  callable(): mixed  $report
     * @return array{columns: array<string, mixed>, isConsolidated: bool, unavailable: Collection<int, string>}
     */
    private function columns(callable $report): array
    {
        if (! Branch::isConsolidated()) {
            return ['columns' => [Branch::current()['name'] => $report()], 'isConsolidated' => false, 'unavailable' => collect()];
        }

        $reports = Branch::each(fn () => $report());

        return [
            'columns' => $reports->reject(fn ($columns) => $columns === null)->mapWithKeys(fn ($columns, string $code) => [Branch::name($code) => $columns])->all(),
            'isConsolidated' => true,
            'unavailable' => $reports->filter(fn ($columns) => $columns === null)->keys(),
        ];
    }

    /**
     * Tanggal posisi data. Di Konsolidasi dipakai cabang yang datanya paling baru.
     */
    private function reportDate(): Carbon
    {
        return Branch::isConsolidated()
            ? Branch::each(fn () => LoanPortfolio::reportDate())->filter()->max() ?? today()
            : LoanPortfolio::reportDate();
    }

    /**
     * Laporan bulan terpilih untuk setiap cabang, satu kolom per cabang.
     *
     * @param  callable(Carbon): array<string, mixed>  $report
     * @return array{month: Carbon, compare: null, choice: string, columns: array<string, array<string, mixed>>, isConsolidated: true, unavailable: Collection<int, string>}
     */
    private function consolidated(callable $report): array
    {
        $month = Period::month('bulan', $this->reportDate()->startOfMonth());

        return ['month' => $month, 'compare' => null, 'choice' => ''] + $this->columns(fn () => $report($month));
    }

    /**
     * Laporan bulan terpilih, ditambah bulan pembanding kalau dipilih. Kolom diurutkan dari bulan yang lebih lama.
     *
     * @param  callable(Carbon): array<string, mixed>  $report
     * @return array{month: Carbon, compare: ?Carbon, choice: string, columns: array<string, array<string, mixed>>, isConsolidated: false, unavailable: Collection<int, string>}
     */
    private function compared(Request $request, callable $report): array
    {
        $month = Period::month();
        $choice = $request->string('banding')->value();
        $compare = match ($choice) {
            'bulan-lalu' => $month->copy()->subMonthNoOverflow(),
            'tahun-lalu' => $month->copy()->subYearNoOverflow(),
            'lain' => Period::optionalMonth('banding_bulan'),
            default => null,
        };

        if ($compare?->isSameMonth($month)) {
            $compare = null;
        }

        return [
            'month' => $month,
            'compare' => $compare,
            'isConsolidated' => false,
            'unavailable' => collect(),
            'choice' => $compare ? $choice : '',
            'columns' => collect([$month, $compare])
                ->filter()
                ->sort()
                ->mapWithKeys(fn (Carbon $date) => [Format::period($date) => $report($date)])
                ->all(),
        ];
    }
}
