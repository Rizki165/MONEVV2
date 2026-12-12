<?php

namespace App\Http\Controllers;

use App\Support\Branch;
use App\Support\CollectorDailyReport;
use App\Support\LoanPortfolio;
use App\Support\Period;
use Illuminate\View\View;

/**
 * Lembar NPL (kualitas pinjaman): per kolektor di satu cabang, atau per cabang di Konsolidasi.
 */
class NplController extends Controller
{
    public function __invoke(): View
    {
        if (! Branch::isConsolidated()) {
            $date = Period::date('tanggal', LoanPortfolio::reportDate());

            return view('keuangan.npl', ['date' => $date, 'isConsolidated' => false, 'unavailable' => collect(), 'rows' => CollectorDailyReport::qualityByCollector($date)]);
        }

        // Tanggal bawaan: data terbaru di antara semua cabang
        $date = Period::date('tanggal', Branch::each(fn () => LoanPortfolio::reportDate())->filter()->max() ?? today());
        $branches = Branch::each(fn () => CollectorDailyReport::sumQuality(CollectorDailyReport::qualityByCollector($date)));

        return view('keuangan.npl', [
            'date' => $date,
            'isConsolidated' => true,
            'unavailable' => $branches->filter(fn ($row) => $row === null)->keys(),
            'rows' => $branches->filter()->mapWithKeys(fn (array $row, string $code) => [Branch::name($code) => $row]),
        ]);
    }
}
