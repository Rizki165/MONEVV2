<?php

namespace App\Http\Controllers;

use App\Support\Billing;
use App\Support\Format;
use App\Support\LoanPortfolio;
use App\Support\MonthClosing;
use App\Support\Navigation;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Halaman modul berisi kotak menu dengan angka penting di dalamnya.
 */
class ModulController extends Controller
{
    public function __invoke(string $modul): View
    {
        $module = Navigation::modules()[$modul] ?? abort(404);

        return view('modul.show', ['module' => $module, 'figures' => $this->figures($modul)]);
    }

    /**
     * @return array<string, string> nama menu => angka di kotaknya
     */
    private function figures(string $module): array
    {
        return match ($module) {
            'anggota' => [
                'Daftar Anggota' => Format::money(DB::table('manggota')->whereNull('TglKeluar')->count()).' aktif',
                'Rekening Anggota' => Format::money(DB::table('tsimpanhd')->count()).' rekening',
                'Simpanan Anggota' => 'Rp '.Format::money(DB::table('tsimpandt')->selectRaw("sum(case when KdTrans like 'T%' then -Jumlah else Jumlah end) as saldo")->value('saldo')),
            ],
            'pinjaman' => [
                'Tagihan Anggota' => Billing::due(today())->where('days_left', '<', 0)->count().' terlambat',
                'Pinjaman Anggota' => DB::table('tpinjam')->where('SisaP', '>', 0)->count().' aktif',
                'Angsuran Anggota' => 'Sisa Rp '.Format::money(DB::table('tpinjam')->where('SisaP', '>', 0)->sum('SisaP')),
            ],
            'pembukuan' => [
                'Daftar Akun' => DB::table('tblgl_acc')->count().' akun',
                'Tutup Bulan' => MonthClosing::pending(MonthClosing::month())->sum->count().' belum dibukukan',
            ],
            'laporan' => [
                'Pinjaman Belum Bayar' => LoanPortfolio::rows(LoanPortfolio::reportDate())->where('is_overdue', true)->count().' nunggak',
            ],
            default => [],
        };
    }
}
