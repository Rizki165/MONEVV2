<?php

namespace App\Http\Controllers;

use App\Support\Posting;
use App\Support\Savings;
use App\Support\SavingsTransactions;
use App\Support\TableBrowser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SimpananController extends Controller
{
    public function index(): View
    {
        return view('simpanan.index', [
            'rows' => TableBrowser::paginate(
                DB::table('tsimpanhd as h')
                    ->leftJoinSub(Savings::perAccount(), 's', 's.NoSimpan', '=', 'h.NoSimpan')
                    ->select(['h.NoSimpan', 'h.NmDebitur', 'h.TglBuka', 's.total_setor', 's.total_tarik', 's.saldo']),
                ['h.NoSimpan', 'h.NmDebitur', 'h.NoKTP'],
                ['h.NoSimpan', 'h.NmDebitur', 'h.TglBuka', 's.total_setor', 's.total_tarik', 's.saldo'],
                'h.NoSimpan',
                'desc',
            ),
        ]);
    }

    /**
     * Detail rekening, sekaligus kartu simpanan yang bisa dicetak.
     */
    public function show(string $simpanan): View
    {
        $account = DB::table('tsimpanhd as h')
            ->leftJoin('manggota as m', 'm.NoKTP', '=', 'h.NoKTP')
            ->where('h.NoSimpan', $simpanan)
            ->first(['h.*', 'm.AlamatTinggal', 'm.NoAnggota', 'm.TglGabung']) ?? abort(404);

        $transactions = DB::table('tsimpandt')->where('NoSimpan', $simpanan)->orderBy('TglTrans')->orderBy('Id')->get();
        $posted = Posting::postedNumbers($transactions->map(fn (object $row) => $this->journalNumber($row))->all());
        $balance = 0;

        $transactions->each(function (object $row) use (&$balance, $posted) {
            $row->is_withdrawal = str_starts_with((string) $row->KdTrans, 'T');
            $balance += $row->is_withdrawal ? -$row->Jumlah : $row->Jumlah;
            $row->running_balance = $balance;
            $row->is_locked = $row->Closed || isset($posted[$this->journalNumber($row)]);
        });

        return view('simpanan.show', [
            'account' => $account,
            'transactions' => $transactions,
            'balances' => Savings::balance($simpanan),
            'types' => SavingsTransactions::types(),
            'cashiers' => DB::table('mcolector')->where('Aktif', 1)->orderBy('Colector')->pluck('Colector'),
        ]);
    }

    public function store(Request $request, string $simpanan): RedirectResponse
    {
        $account = DB::table('tsimpanhd')->where('NoSimpan', $simpanan)->first(['NoKTP']) ?? abort(404);

        $data = $request->validate(['transaksi' => ['required', 'array', 'min:1']] + SavingsTransactions::rules('transaksi.*.'));
        SavingsTransactions::record($simpanan, $data['transaksi']);

        $request->session()->put('kasir', $data['transaksi'][array_key_last($data['transaksi'])]['kasir']);

        return back(fallback: route('simpanan.show', $simpanan))
            ->with('sukses', count($data['transaksi']).' transaksi disimpan.')
            ->with('bukti', route('anggota.bukti', [$account->NoKTP, Carbon::parse($data['transaksi'][array_key_first($data['transaksi'])]['tanggal'])->toDateString()]));
    }

    public function update(Request $request, int $transaksi): RedirectResponse
    {
        $row = $this->findOpen($transaksi);
        $data = $request->validate(SavingsTransactions::rules());

        SavingsTransactions::guardBalance($row->NoSimpan, fn () => DB::table('tsimpandt')->where('Id', $row->Id)->update(SavingsTransactions::values($data)));

        return redirect()->route('simpanan.show', $row->NoSimpan)->with('sukses', 'Transaksi diperbarui.');
    }

    public function destroy(int $transaksi): RedirectResponse
    {
        $row = $this->findOpen($transaksi);

        SavingsTransactions::guardBalance($row->NoSimpan, fn () => DB::table('tsimpandt')->where('Id', $row->Id)->delete());

        return redirect()->route('simpanan.show', $row->NoSimpan)->with('sukses', 'Transaksi dihapus.');
    }

    private function findOpen(int $id): object
    {
        $row = DB::table('tsimpandt')->where('Id', $id)->first() ?? abort(404);
        abort_if($row->Closed || Posting::postedNumbers([$this->journalNumber($row)]) !== [], 403, 'Transaksi sudah dibukukan.');

        return $row;
    }

    private function journalNumber(object $row): string
    {
        return (str_starts_with((string) $row->KdTrans, 'T') ? 'TRK-' : 'SIM-').$row->Id;
    }
}
