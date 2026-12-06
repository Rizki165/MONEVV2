<?php

namespace App\Http\Controllers;

use App\Support\Billing;
use App\Support\Format;
use App\Support\LoanPayments;
use App\Support\LoanPortfolio;
use App\Support\MonthClosing;
use App\Support\Savings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $date = LoanPortfolio::reportDate();
        $usesSampleData = LoanPortfolio::usesSampleData();

        return view('dashboard.index', ['date' => $date, 'usesSampleData' => $usesSampleData, 'tasks' => $usesSampleData ? [] : $this->tasks()] + ($usesSampleData ? $this->sampleFigures() : $this->figures($date)));
    }

    /**
     * @return array<string, mixed>
     */
    private function figures(Carbon $date): array
    {
        $year = [$date->copy()->startOfYear()->toDateTimeString(), $date->copy()->endOfDay()->toDateTimeString()];
        $month = [$date->copy()->startOfMonth()->toDateTimeString(), $date->copy()->endOfDay()->toDateTimeString()];
        $savings = DB::query()->fromSub(Savings::perAccount(until: $date), 's')
            ->selectRaw('sum(pokok) as pokok, sum(wajib) as wajib, sum(sukarela) as sukarela, sum(berjangka) as berjangka')
            ->first();

        return [
            'memberCount' => DB::table('manggota')->whereNull('TglKeluar')->count(),
            'savings' => [
                'Simp. Pokok' => (float) $savings->pokok,
                'Simp. Wajib' => (float) $savings->wajib,
                'Simp. Sukarela' => (float) $savings->sukarela,
                'Simp. Berjangka' => (float) $savings->berjangka,
            ],
            'disbursed' => DB::table('tpinjam')->whereBetween('TglPinjam', $year)->selectRaw('count(*) as jumlah, sum(JmlPinjaman) as total')->first(),
            'collected' => DB::table('tangsur')->whereBetween('TglBayar', $month)->selectRaw('count(*) as jumlah, count(distinct NoPinjam) as orang, sum(AngsuranPokok) as pokok, sum(AngsuranBunga) as bunga')->first(),
            'transactions' => $this->latestTransactions(),
        ];
    }

    /**
     * Pekerjaan yang menunggu, supaya admin tidak perlu mengingat jadwalnya.
     *
     * @return list<array{icon: string, count: int, title: string, detail: string, url: string, action: string}>
     */
    private function tasks(): array
    {
        $bills = Billing::due(today());
        $staleSince = Billing::staleSince();
        $tasks = [
            [
                'icon' => 'calendar',
                'count' => $bills->whereBetween('days_left', [0, 7])->count(),
                'title' => 'angsuran jatuh tempo minggu ini',
                'detail' => 'Ingatkan anggota lewat WhatsApp sebelum terlambat.',
                'url' => route('tagihan'),
                'action' => 'Lihat',
            ],
            [
                'icon' => 'alert-circle',
                'count' => $bills->where('days_left', '<', 0)->count(),
                'title' => 'pinjaman terlambat bayar',
                'detail' => $staleSince
                    ? 'Angsuran terakhir dicatat '.$staleSince->format('d/m/Y').'. Catat dulu pembayaran setelah tanggal itu.'
                    : 'Hubungi anggota atau minta kolektor menagih.',
                'url' => route('tagihan', ['status' => 'terlambat']),
                'action' => 'Lihat',
            ],
        ];

        if (Gate::allows('admin')) {
            $month = MonthClosing::month();
            $nextMonth = $month->copy()->addMonthNoOverflow();

            $tasks[] = [
                'icon' => 'lock',
                'count' => MonthClosing::pending($month)->sum->count(),
                'title' => 'transaksi '.Format::period($month).' belum dibukukan',
                'detail' => 'Belum masuk ke laporan keuangan.',
                'url' => route('posting.index'),
                'action' => 'Tutup bulan',
            ];
            $tasks[] = [
                'icon' => 'receipt',
                'count' => LoanPayments::unbilled($nextMonth)->count(),
                'title' => 'tagihan '.Format::period($nextMonth).' belum dibuat',
                'detail' => 'Dibuat sekali setiap akhir bulan.',
                'url' => route('posting.index'),
                'action' => 'Buat',
            ];
        }

        return array_values(array_filter($tasks, fn (array $task) => $task['count'] > 0));
    }

    private function latestTransactions(): Collection
    {
        $savings = DB::table('tsimpandt as d')->join('tsimpanhd as h', 'h.NoSimpan', '=', 'd.NoSimpan')->where('d.KdTrans', 'like', 'S%')
            ->orderByDesc('d.TglTrans')->limit(5)->get(['h.NmDebitur as name', 'd.TglTrans as date', 'd.Jumlah as amount'])->each(fn (object $row) => $row->type = 'Simpanan');
        $payments = DB::table('tangsur as a')->join('tpinjam as p', 'p.NoPinjam', '=', 'a.NoPinjam')->whereNotNull('a.TglBayar')
            ->orderByDesc('a.TglBayar')->limit(5)->selectRaw('p.NmPeminjam as name, a.TglBayar as date, a.AngsuranPokok + a.AngsuranBunga as amount')->get()->each(fn (object $row) => $row->type = 'Angsuran');
        $loans = DB::table('tpinjam')->orderByDesc('TglPinjam')->limit(5)->get(['NmPeminjam as name', 'TglPinjam as date', 'JmlPinjaman as amount'])->each(fn (object $row) => $row->type = 'Pinjaman');

        return $savings->concat($payments)->concat($loans)->sortByDesc('date')->take(6)->map(fn (object $row) => [
            'name' => (string) $row->name,
            'type' => $row->type,
            'date' => Carbon::parse($row->date)->locale('id')->translatedFormat('d M Y'),
            'amount' => 'Rp '.Format::money($row->amount),
        ])->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function sampleFigures(): array
    {
        $loans = LoanPortfolio::rows(today());
        $yearLoans = $loans->filter(fn (array $row) => Carbon::parse($row['loan_date'])->between(today()->startOfYear(), today()));
        $paidBills = $loans->where('has_bill', true)->where('bill_paid', true);

        return [
            'memberCount' => 1250,
            'savings' => ['Simp. Pokok' => 50380000, 'Simp. Wajib' => 320316797, 'Simp. Sukarela' => 18590767, 'Simp. Berjangka' => 50250000],
            'disbursed' => (object) ['jumlah' => $yearLoans->count(), 'total' => $yearLoans->sum('principal')],
            'collected' => (object) ['jumlah' => $paidBills->count(), 'orang' => $paidBills->count(), 'pokok' => $paidBills->sum('bill_principal'), 'bunga' => $paidBills->sum('bill_interest')],
            'transactions' => collect([
                ['name' => 'Budi Santoso', 'type' => 'Simpanan', 'date' => '01 Nov 2026', 'amount' => 'Rp 500.000'],
                ['name' => 'Siti Aminah', 'type' => 'Angsuran', 'date' => '01 Nov 2026', 'amount' => 'Rp 750.000'],
                ['name' => 'Andi Wijaya', 'type' => 'Pinjaman', 'date' => '31 Okt 2026', 'amount' => 'Rp 5.000.000'],
            ]),
        ];
    }
}
