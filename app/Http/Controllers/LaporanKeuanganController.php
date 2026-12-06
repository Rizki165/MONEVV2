<?php

namespace App\Http\Controllers;

use App\Support\FinancialStatement;
use App\Support\Format;
use App\Support\LoanPortfolio;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class LaporanKeuanganController extends Controller
{
    public function cashFlow(): View
    {
        $month = Period::month();

        return view('keuangan.arus-kas', ['month' => $month, 'report' => FinancialStatement::cashFlow($month)]);
    }

    public function monthlyCashFlow(): View
    {
        $year = Period::year();
        $lastDate = LoanPortfolio::reportDate();

        return view('keuangan.arus-kas-bulanan', [
            'year' => $year,
            'months' => collect(range(1, 12))
                ->map(fn (int $month) => Carbon::create($year, $month))
                ->filter(fn (Carbon $month) => $month->lte($lastDate))
                ->map(fn (Carbon $month) => [
                    'month' => $month,
                    'cash' => FinancialStatement::cashFlow($month),
                    'profit' => FinancialStatement::profitAndLoss($month)['profit'],
                ]),
        ]);
    }

    public function profitAndLoss(): View
    {
        $month = Period::month();

        return view('keuangan.shu', ['month' => $month, 'report' => FinancialStatement::profitAndLoss($month)]);
    }

    public function balanceSheet(): View
    {
        $month = Period::month();

        return view('keuangan.neraca', [
            'month' => $month,
            'isYearly' => false,
            'isComparison' => false,
            'columns' => [Format::period($month) => FinancialStatement::balanceSheet($month)],
        ]);
    }

    /**
     * Bandingkan dengan bulan sebelumnya, atau dengan tahun sebelumnya.
     */
    public function comparison(Request $request): View
    {
        $isYearly = $request->query('periode') === 'tahun';
        $month = $isYearly ? Carbon::create(Period::year(), 12) : Period::month();
        $previous = $isYearly ? $month->copy()->subYearNoOverflow() : $month->copy()->subMonthNoOverflow();
        $label = fn (Carbon $date): string => $isYearly ? 'Tahun '.$date->year : Format::period($date);

        return view('keuangan.neraca', [
            'month' => $month,
            'isYearly' => $isYearly,
            'isComparison' => true,
            'columns' => [
                $label($previous) => FinancialStatement::balanceSheet($previous),
                $label($month) => FinancialStatement::balanceSheet($month),
            ],
        ]);
    }
}
