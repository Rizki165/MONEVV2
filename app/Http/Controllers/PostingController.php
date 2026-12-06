<?php

namespace App\Http\Controllers;

use App\Support\Format;
use App\Support\LoanPayments;
use App\Support\MonthClosing;
use App\Support\Period;
use App\Support\Posting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PostingController extends Controller
{
    /**
     * Tutup bulan: semua pekerjaan akhir bulan dalam satu halaman.
     */
    public function index(): View
    {
        $month = Period::month(default: MonthClosing::month());
        $nextMonth = $month->copy()->addMonthNoOverflow();

        return view('posting.index', [
            'month' => $month,
            'nextMonth' => $nextMonth,
            'pending' => MonthClosing::pending($month),
            'isBeforeFirstJournal' => Posting::isBeforeFirstJournal($month),
            'unbilledCount' => LoanPayments::unbilled($nextMonth)->count(),
        ]);
    }

    public function close(Request $request): RedirectResponse
    {
        $month = $this->month($request);

        if (Posting::isBeforeFirstJournal($month)) {
            return back()->with('gagal', 'Bulan ini sudah termasuk saldo awal, jadi tidak perlu dibukukan.');
        }

        $count = DB::transaction(fn () => collect(Posting::KINDS)->keys()->sum(fn (string $kind) => Posting::post($kind, $month)->count()));

        return redirect()->route('posting.index', ['bulan' => $month->format('Y-m')])->with('sukses', "{$count} transaksi ".Format::period($month).' dibukukan.');
    }

    /**
     * Bulan yang dipilih adalah dasar perhitungan; jatuh tempo dibuat untuk bulan berikutnya.
     */
    public function storeDueDates(Request $request): RedirectResponse
    {
        $target = $this->month($request)->addMonthNoOverflow();
        $count = LoanPayments::createDueDates($target);

        return back()->with('sukses', "{$count} tagihan dibuat untuk ".Format::period($target).'.');
    }

    public function show(string $aksi, string $jenis): View
    {
        $month = Period::month();

        return view('posting.show', [
            'aksi' => $aksi,
            'jenis' => $jenis,
            'label' => Posting::KINDS[$jenis],
            'month' => $month,
            'entries' => $aksi === 'posting' && ! Posting::isBeforeFirstJournal($month) ? Posting::pending($jenis, $month) : collect(),
        ]);
    }

    public function store(Request $request, string $aksi, string $jenis): RedirectResponse
    {
        $month = $this->month($request);

        if (Posting::isBeforeFirstJournal($month)) {
            return back()->with('gagal', 'Periode ini sudah termasuk saldo awal, jadi tidak bisa dibukukan atau dibuka.');
        }

        $message = $aksi === 'posting'
            ? Posting::post($jenis, $month)->count().' data telah dibukukan'
            : Posting::reopen($jenis, $month).' data telah dibuka kembali';

        return redirect()
            ->route('posting.show', ['aksi' => $aksi, 'jenis' => $jenis, 'bulan' => $month->format('Y-m')])
            ->with('sukses', $message.' untuk '.Format::period($month).'.');
    }

    private function month(Request $request): Carbon
    {
        return Carbon::createFromFormat('!Y-m', $request->validate(['bulan' => ['required', 'date_format:Y-m']])['bulan']);
    }
}
