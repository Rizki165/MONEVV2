<?php

namespace App\Http\Controllers;

use App\Support\LegacyTable;
use App\Support\LoanPayments;
use App\Support\Posting;
use App\Support\Savings;
use App\Support\SavingsTransactions;
use App\Support\TableBrowser;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AngsuranController extends Controller
{
    public function index(Request $request): View
    {
        $showsPaidOff = $request->query('status') === 'lunas';

        return view('angsuran.index', [
            'showsPaidOff' => $showsPaidOff,
            'rows' => TableBrowser::paginate(
                DB::table('tpinjam')
                    ->where('SisaP', $showsPaidOff ? '<=' : '>', 0)
                    ->select(['NoPinjam', 'NmPeminjam', 'TglPinjam', 'JmlPinjaman', 'SisaP', 'AngsuranKe', 'LamaAngsur', 'Penagih']),
                ['NoPinjam', 'NmPeminjam', 'Penagih'],
                ['NoPinjam', 'NmPeminjam', 'TglPinjam', 'JmlPinjaman', 'SisaP', 'Penagih'],
                'TglPinjam',
                'desc',
            ),
        ]);
    }

    public function show(Request $request, string $pinjaman): View
    {
        $loan = $this->findLoan($pinjaman);
        $payments = DB::table('tangsur')->where('NoPinjam', $pinjaman)->whereNotNull('TglBayar')->orderBy('TglBayar')->orderBy('Id')->get();
        $last = $payments->last();
        $canEditLast = $last && $this->isOpen($last);
        $editing = $canEditLast && $request->integer('ubah') === (int) $last->Id;
        $next = LoanPayments::next($loan);
        $account = Savings::mainAccount((string) $loan->NoKTP);

        return view('angsuran.show', [
            'loan' => $loan,
            'payments' => $payments,
            'accounts' => $this->paymentAccounts(),
            'collectors' => DB::table('mcolector')->where('Aktif', 1)->orderBy('Colector')->pluck('Colector'),
            'editing' => $editing ? $last : null,
            'lastOpenId' => $canEditLast ? (int) $last->Id : null,
            'next' => $next,
            'savingsAccount' => $account,
            'usualDeposit' => $account ? Savings::usualDeposit($account) : 0,
            'dueDate' => $editing ? Carbon::parse($last->TglJTA) : $next['due_date'],
            'balance' => $loan->SisaP + ($editing ? $last->AngsuranPokok : 0),
        ]);
    }

    public function store(Request $request, string $pinjaman): RedirectResponse
    {
        $loan = DB::transaction(function () use ($request, $pinjaman) {
            $loan = $this->findLoan($pinjaman, lock: true);
            abort_if($loan->SisaP <= 0, 403, 'Pinjaman sudah lunas.');

            $values = $this->validated($request, (float) $loan->SisaP);
            $next = LoanPayments::next($loan);
            $values += ['AngsuranKe' => $next['number']];

            if ($next['id']) {
                DB::table('tangsur')->where('Id', $next['id'])->update($values);
            } else {
                DB::table('tangsur')->insert($values + [
                    'Id' => LegacyTable::nextId('tangsur'),
                    'Cabang' => $loan->Cabang,
                    'NoPinjam' => $loan->NoPinjam,
                    'TglJTA' => $next['due_date']->toDateTimeString(),
                    'Closed' => 0,
                ]);
            }

            LoanPayments::sync($loan->NoPinjam);
            $this->recordSavings($request, $loan);

            return $loan;
        });

        $request->session()->put('kasir', $request->input('Terima'));

        return redirect()->route('angsuran.show', $pinjaman)
            ->with('sukses', 'Pembayaran disimpan.')
            ->with('bukti', route('anggota.bukti', [$loan->NoKTP, Carbon::parse($request->input('TglBayar'))->toDateString()]));
    }

    public function update(Request $request, int $angsuran): RedirectResponse
    {
        $payment = $this->findLastOpen($angsuran);
        $loan = $this->findLoan($payment->NoPinjam);
        $values = $this->validated($request, $loan->SisaP + $payment->AngsuranPokok);

        DB::transaction(function () use ($payment, $values) {
            DB::table('tangsur')->where('Id', $payment->Id)->update($values);
            LoanPayments::sync($payment->NoPinjam);
        });

        return redirect()->route('angsuran.show', $payment->NoPinjam)->with('sukses', 'Pembayaran angsuran diperbarui.');
    }

    /**
     * Pembayaran dibatalkan, tetapi tagihan jatuh temponya tetap ada.
     */
    public function destroy(int $angsuran): RedirectResponse
    {
        $payment = $this->findLastOpen($angsuran);

        DB::transaction(function () use ($payment) {
            DB::table('tangsur')->where('Id', $payment->Id)->update([
                'TglBayar' => null, 'TglAkByr' => null, 'JamByr' => null, 'AngsuranPokok' => 0, 'AngsuranBunga' => 0,
                'Denda' => 0, 'Terima' => '0', 'CaraBayar' => null, 'TglUpdate' => now(), 'UpdateBy' => auth()->user()->username,
            ]);
            LoanPayments::sync($payment->NoPinjam);
        });

        return redirect()->route('angsuran.show', $payment->NoPinjam)->with('sukses', 'Pembayaran angsuran dibatalkan.');
    }

    /**
     * Simpanan yang dibayar bersama angsuran langsung dicatat di rekening anggota.
     */
    private function recordSavings(Request $request, object $loan): void
    {
        $account = Savings::mainAccount((string) $loan->NoKTP);
        $rules = $account ? ['nullable', 'integer', 'min:0', 'max:2000000000'] : ['prohibited'];
        $amounts = $request->validate(['SimpananWajib' => $rules, 'SimpananSukarela' => $rules]);

        $rows = collect(['S02' => $amounts['SimpananWajib'] ?? 0, 'S03' => $amounts['SimpananSukarela'] ?? 0])
            ->filter()
            ->map(fn (int|string $amount, string $code) => [
                'tanggal' => Carbon::parse($request->input('TglBayar'))->setTimeFrom(now())->toDateTimeString(),
                'kode' => $code,
                'jumlah' => $amount,
                'kasir' => $request->input('Terima'),
            ]);

        if ($rows->isNotEmpty()) {
            SavingsTransactions::record($account, $rows->values()->all());
        }
    }

    private function findLoan(string $number, bool $lock = false): object
    {
        return DB::table('tpinjam')->where('NoPinjam', $number)->when($lock, fn (Builder $query) => $query->lockForUpdate())->first() ?? abort(404);
    }

    /**
     * Hanya pembayaran terakhir yang belum diposting yang bisa diubah, supaya sisa pinjaman tetap berurutan.
     */
    private function findLastOpen(int $id): object
    {
        $payment = DB::table('tangsur')->where('Id', $id)->whereNotNull('TglBayar')->first() ?? abort(404);
        $lastId = DB::table('tangsur')->where('NoPinjam', $payment->NoPinjam)->whereNotNull('TglBayar')->orderByDesc('TglBayar')->orderByDesc('Id')->value('Id');

        abort_unless((int) $lastId === (int) $payment->Id && $this->isOpen($payment), 403, 'Pembayaran sudah dibukukan atau bukan yang terakhir.');

        return $payment;
    }

    private function isOpen(object $payment): bool
    {
        return ! $payment->Closed && Posting::postedNumbers(['AGS-'.$payment->Id]) === [];
    }

    private function paymentAccounts(): Collection
    {
        return DB::table('tblgl_acc')->where('LogCaraBayar', 1)->where('acc_code', 'like', '1-%')->orderBy('acc_code')->pluck('acc_desc', 'acc_code');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, float $balance): array
    {
        $data = $request->validate([
            'TglBayar' => ['required', 'date'],
            'AngsuranPokok' => ['required', 'integer', 'min:0', 'max:'.(int) ceil($balance)],
            'AngsuranBunga' => ['required', 'integer', 'min:0'],
            'Denda' => ['nullable', 'integer', 'min:0'],
            'Terima' => ['required', Rule::exists('mcolector', 'Colector')],
            'CaraBayar' => ['required', Rule::in($this->paymentAccounts()->keys())],
        ], ['AngsuranPokok.max' => 'Angsuran pokok melebihi sisa pinjaman.'], ['TglBayar' => 'tanggal bayar', 'AngsuranPokok' => 'angsuran pokok', 'AngsuranBunga' => 'angsuran bunga', 'Terima' => 'penerima', 'CaraBayar' => 'cara bayar']);

        return ['Denda' => $data['Denda'] ?? 0] + $data + [
            'JamByr' => now()->format('H:i'),
            'SisaNow' => $balance - $data['AngsuranPokok'],
            'TglUpdate' => now(),
            'UpdateBy' => $request->user()->username,
        ];
    }
}
