<?php

namespace App\Http\Controllers;

use App\Support\CollectorDailyReport;
use App\Support\LoanPortfolio;
use App\Support\Period;
use Illuminate\View\View;

/**
 * Laporan tagihan harian per kolektor untuk tutup buku cabang.
 */
class TagihanHarianKolektorController extends Controller
{
    public function __invoke(): View
    {
        $date = Period::date('tanggal', LoanPortfolio::reportDate());

        return view('laporan.tagihan-harian-kolektor', ['date' => $date] + CollectorDailyReport::make($date));
    }
}
