<?php

namespace App\Http\Controllers;

use App\Support\Branch;
use App\Support\LegacyTable;
use App\Support\SavingsTransactions;
use App\Support\TableBrowser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RekeningController extends Controller
{
    public function index(): View
    {
        $rows = TableBrowser::paginate(
            DB::table('tsimpanhd')->select(['NoSimpan', 'NoKTP', 'NmDebitur', 'TglBuka', 'TglKeluar']),
            ['NoSimpan', 'NoKTP', 'NmDebitur'],
            ['NoSimpan', 'NoKTP', 'NmDebitur', 'TglBuka'],
            'NoSimpan',
            'desc',
        );

        return view('rekening.index', [
            'rows' => $rows,
            'transactionCounts' => DB::table('tsimpandt')
                ->whereIn('NoSimpan', $rows->pluck('NoSimpan'))
                ->groupBy('NoSimpan')
                ->selectRaw('NoSimpan as nomor, count(*) as jumlah')
                ->pluck('jumlah', 'nomor'),
        ]);
    }

    public function create(Request $request): View
    {
        return view('rekening.create', [
            'member' => DB::table('manggota')->where('NoKTP', $request->query('anggota'))->first(),
            'types' => SavingsTransactions::types(),
            'cashiers' => DB::table('mcolector')->where('Aktif', 1)->orderBy('Colector')->pluck('Colector'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'NoKTP' => ['required', Rule::exists('manggota', 'NoKTP')],
            'TglBuka' => ['required', 'date'],
            'Keterangan' => ['nullable', 'string', 'max:100'],
            'transaksi' => ['required', 'array', 'min:1'],
        ] + SavingsTransactions::rules('transaksi.*.'), attributes: ['NoKTP' => 'anggota']);

        $account = DB::transaction(function () use ($data) {
            $account = LegacyTable::nextCode('tsimpanhd', 'NoSimpan', Branch::code().'-', 5);

            LegacyTable::insert('tsimpanhd', [
                'Cabang' => Branch::code(),
                'NoSimpan' => $account,
                'NoKTP' => $data['NoKTP'],
                'NmDebitur' => DB::table('manggota')->where('NoKTP', $data['NoKTP'])->value('NmAnggota'),
                'TglBuka' => $data['TglBuka'],
                'SisaS' => 0,
                'Keterangan' => $data['Keterangan'] ?? null,
            ]);
            SavingsTransactions::record($account, $data['transaksi']);

            return $account;
        });

        return redirect()->route('simpanan.show', $account)->with('sukses', "Rekening {$account} dibuka.");
    }

    public function destroy(string $rekening): RedirectResponse
    {
        if (DB::table('tsimpandt')->where('NoSimpan', $rekening)->exists()) {
            return back()->with('gagal', 'Rekening tidak bisa dihapus karena sudah punya transaksi.');
        }

        abort_unless(DB::table('tsimpanhd')->where('NoSimpan', $rekening)->delete(), 404);

        return redirect()->route('rekening.index')->with('sukses', "Rekening {$rekening} dihapus.");
    }
}
