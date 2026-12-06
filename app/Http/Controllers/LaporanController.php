<?php

namespace App\Http\Controllers;

use App\Support\Format;
use App\Support\LoanPortfolio;
use App\Support\Period;
use App\Support\ReportCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class LaporanController extends Controller
{
    public function __invoke(Request $request, string $laporan): View
    {
        $report = ReportCatalog::REPORTS[$laporan] ?? abort(404);
        [$from, $until, $periodLabel] = $this->period($report['filter']);
        $collector = $request->string('kolektor')->value() ?: null;

        return view('laporan.show', [
            'slug' => $laporan,
            'title' => $report['title'],
            'filter' => $report['filter'],
            'from' => $from,
            'until' => $until,
            'periodLabel' => $periodLabel,
            'collector' => $collector,
        ] + ReportCatalog::run($laporan, $from, $until, $collector));
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    private function period(string $filter): array
    {
        $today = LoanPortfolio::reportDate();

        if ($filter === 'bulan') {
            $month = Period::month();

            return [$month, $month->copy()->endOfMonth(), 'Periode '.Format::period($month)];
        }

        if ($filter === 'tahun') {
            $year = Period::year();

            return [Carbon::create($year), Carbon::create($year)->endOfYear(), 'Tahun '.$year];
        }

        $until = Period::date('sampai', $today);

        if ($filter === 'tanggal') {
            return [$until, $until, 'Per tanggal '.$until->format('d/m/Y')];
        }

        $from = Period::date('dari', $until->copy()->startOfMonth())->min($until);

        return [$from, $until, $from->format('d/m/Y').' s.d '.$until->format('d/m/Y')];
    }
}
