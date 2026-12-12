<?php

namespace App\Http\Controllers;

use App\Support\Branch;
use App\Support\LegacyTable;
use App\Support\LoanAgreement;
use App\Support\WordDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Surat perjanjian pinjaman (PK): isian ditarik dari data pinjaman/anggota, lalu dipratinjau dan diunduh sebagai Word.
 */
class PerjanjianController extends Controller
{
    public function index(Request $request): View
    {
        $loan = $request->filled('pinjaman') ? (DB::table('tpinjam')->where('NoPinjam', $request->query('pinjaman'))->first() ?? abort(404)) : null;
        $memberId = $loan->NoKTP ?? $request->query('anggota');
        $member = filled($memberId) ? DB::table('manggota')->where('NoKTP', $memberId)->first() : null;

        // Belum ada pinjaman tercatat: nomor PK disiapkan dari nomor pinjaman berikutnya
        $number = $loan?->NoKontrak ?: ($member ? LegacyTable::nextCode('tpinjam', 'NoPinjam', '', 5).'/PK/KSA/'.Branch::code().'/'.today()->format('d/m/Y') : '');
        $values = LoanAgreement::defaults($loan, $member, $number);

        return view('perjanjian.index', [
            'loan' => $loan,
            'member' => $member,
            'memberLoans' => $member ? DB::table('tpinjam')->where('NoKTP', $member->NoKTP)->orderByDesc('TglPinjam')->limit(12)->get(['NoPinjam', 'TglPinjam', 'JmlPinjaman', 'SisaP']) : collect(),
            'recentLoans' => $member ? collect() : DB::table('tpinjam')->orderByDesc('TglPinjam')->orderByDesc('NoPinjam')->limit(8)->get(['NoPinjam', 'NmPeminjam', 'TglPinjam', 'JmlPinjaman']),
            'values' => $values,
            'blocks' => (new LoanAgreement($values))->blocks(),
        ]);
    }

    /**
     * Potongan HTML dokumen untuk pratinjau yang diperbarui setiap kali isian berubah.
     */
    public function preview(Request $request): View
    {
        return view('perjanjian.dokumen', ['blocks' => $this->agreement($request)->blocks()]);
    }

    public function download(Request $request): StreamedResponse
    {
        $agreement = $this->agreement($request);
        $contents = (new WordDocument($agreement->blocks(), $agreement->title()))->contents();

        return response()->streamDownload(function () use ($contents) {
            echo $contents;
        }, $agreement->fileName(), ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);
    }

    public function print(Request $request): View
    {
        $agreement = $this->agreement($request);

        return view('perjanjian.cetak', ['blocks' => $agreement->blocks(), 'title' => $agreement->title()]);
    }

    /**
     * Isian yang tidak valid dibuang saja (dicetak sebagai titik-titik), supaya pratinjau tetap tampil selama admin mengetik.
     */
    private function agreement(Request $request): LoanAgreement
    {
        return new LoanAgreement(Validator::make($request->all(), LoanAgreement::rules())->valid());
    }
}
