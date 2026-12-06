<?php

namespace App\Http\Controllers;

use App\Support\LoanPortfolio;
use App\Support\TableBrowser;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class KartuController extends Controller
{
    /**
     * Pilih anggota atau rekening yang kartunya akan ditampilkan.
     */
    public function index(string $jenis): View
    {
        $isSavings = $jenis === 'simpanan';

        return view('kartu.index', [
            'isSavings' => $isSavings,
            'rows' => $isSavings
                ? TableBrowser::paginate(
                    DB::table('tsimpanhd')->select(['NoSimpan as nomor', 'NoKTP as ktp', 'NmDebitur as nama', 'TglBuka as tanggal']),
                    ['NoSimpan', 'NoKTP', 'NmDebitur'], ['nomor', 'ktp', 'nama', 'tanggal'], 'nama')
                : TableBrowser::paginate(
                    DB::table('manggota')->select(['NoAnggota as nomor', 'NoKTP as ktp', 'NmAnggota as nama', 'TglGabung as tanggal']),
                    ['NoAnggota', 'NoKTP', 'NmAnggota'], ['nomor', 'ktp', 'nama', 'tanggal'], 'nama'),
        ]);
    }

    public function membership(string $anggota): View
    {
        return view('kartu.perkumpulan', ['member' => DB::table('manggota')->where('NoKTP', $anggota)->first() ?? abort(404)]);
    }

    /**
     * Kartu angsuran. Selama tabel pinjaman kosong, halaman memakai data contoh miliknya sendiri.
     */
    public function installments(Request $request): View
    {
        if (LoanPortfolio::usesSampleData()) {
            return view('kartuangsuran.index');
        }

        $date = LoanPortfolio::reportDate();
        $members = LoanPortfolio::positions($date)
            ->sortBy([['balance', 'desc'], ['NmPeminjam', 'asc']])
            ->mapWithKeys(fn (object $loan) => [$loan->NoPinjam => [
                'name' => trim((string) $loan->NmPeminjam) ?: '-',
                'loan_no' => $loan->NoPinjam,
                'loan_date' => $loan->TglPinjam,
                'principal' => (float) $loan->JmlPinjaman,
                'tenor' => max((int) $loan->LamaAngsur, 1),
                'paid' => (int) $loan->paid_count,
                'balance' => $loan->balance,
            ]])
            ->all();

        $selected = array_key_exists((string) $request->query('anggota'), $members) ? (string) $request->query('anggota') : (string) array_key_first($members);
        $members[$selected] += $this->loanDetail($selected, $date);

        return view('kartuangsuran.index', ['members' => $members, 'date' => $date]);
    }

    /**
     * @return array<string, mixed>
     */
    private function loanDetail(string $number, Carbon $date): array
    {
        $loan = DB::table('tpinjam as p')->leftJoin('manggota as m', 'm.NoKTP', '=', 'p.NoKTP')->where('p.NoPinjam', $number)
            ->first(['p.*', 'm.NoAnggota', 'm.Pekerjaan']);

        return [
            'member_no' => $loan->NoAnggota ?? '-',
            'ktp' => $loan->NoKTP,
            'phone' => $loan->Telp ?: '-',
            'job' => $loan->Pekerjaan ?: '-',
            'address' => $loan->AlamatP ?: '-',
            'rate' => (float) $loan->Bunga,
            'provision_rate' => (float) $loan->Provisi,
            'admin_rate' => (float) $loan->Admin,
            'collector' => $loan->Penagih,
            'collateral' => $loan->Jaminan ?: '-',
            'payments' => DB::table('tangsur')
                ->where('NoPinjam', $number)
                ->whereNotNull('TglBayar')
                ->where('TglBayar', '<=', $date->copy()->endOfDay()->toDateTimeString())
                ->orderBy('TglBayar')->orderBy('Id')
                ->get()
                ->map(fn (object $payment) => ['principal' => (float) $payment->AngsuranPokok, 'interest' => (float) $payment->AngsuranBunga, 'date' => Carbon::parse($payment->TglBayar)])
                ->all(),
        ];
    }
}
