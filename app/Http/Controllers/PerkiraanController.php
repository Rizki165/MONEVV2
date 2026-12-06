<?php

namespace App\Http\Controllers;

use App\Support\LegacyTable;
use App\Support\TableBrowser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PerkiraanController extends Controller
{
    public const GROUPS = [
        'AKTIVA LANCAR', 'AKTIVA TETAP', 'KEWAJIBAN LANCAR', 'KEWAJIBAN JANGKA PANJANG', 'EKUITAS', 'PENDAPATAN',
        'BEBAN USAHA', 'BEBAN KARYAWAN', 'BEBAN ADMINISTRASI DAN UMUM', 'BEBAN PERKOPERASIAN', 'BEBAN PIUTANG TAK TERTAGIH', 'BEBAN PAJAK',
    ];

    /** Kode jenis perkiraan di tabel lama menurut angka depan nomor perkiraan. */
    private const TYPES = ['1' => '1', '2' => '2', '3' => '3', '4' => '5', '5' => '4'];

    public function index(): View
    {
        return view('perkiraan.index', [
            'rows' => TableBrowser::paginate(
                DB::table('tblgl_acc')->select(['acc_code', 'acc_desc', 'GroupRpt', 'Sub_Acc', 'begBal']),
                ['acc_code', 'acc_desc', 'GroupRpt'],
                ['acc_code', 'acc_desc', 'GroupRpt', 'begBal'],
                'acc_code',
            ),
        ]);
    }

    public function create(): View
    {
        return view('perkiraan.form', ['account' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(fn () => LegacyTable::insert('tblgl_acc', $data + [
            'Seq' => LegacyTable::nextId('tblgl_acc', 'Seq'),
            'acc_type' => self::TYPES[$data['acc_code'][0]],
            'status' => 0,
            'Header' => 0,
        ], ['kb' => 0]));

        return redirect()->route('perkiraan.index')->with('sukses', 'Perkiraan '.$data['acc_code'].' ditambahkan.');
    }

    public function edit(string $perkiraan): View
    {
        return view('perkiraan.form', ['account' => $this->find($perkiraan)]);
    }

    public function update(Request $request, string $perkiraan): RedirectResponse
    {
        $account = $this->find($perkiraan);

        DB::table('tblgl_acc')->where('acc_code', $account->acc_code)->update($this->validated($request, $account));

        return redirect()->route('perkiraan.index')->with('sukses', 'Perkiraan '.$account->acc_code.' diperbarui.');
    }

    public function destroy(string $perkiraan): RedirectResponse
    {
        $account = $this->find($perkiraan);

        if (DB::table('tblgl_jnl')->where('acc_code', $account->acc_code)->exists() || (float) $account->begBal !== 0.0) {
            return back()->with('gagal', 'Perkiraan tidak bisa dihapus karena punya saldo awal atau sudah dipakai di jurnal.');
        }

        DB::table('tblgl_acc')->where('acc_code', $account->acc_code)->delete();

        return redirect()->route('perkiraan.index')->with('sukses', 'Perkiraan '.$account->acc_code.' dihapus.');
    }

    private function find(string $code): object
    {
        return DB::table('tblgl_acc')->where('acc_code', $code)->first() ?? abort(404);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?object $account = null): array
    {
        $data = $request->validate([
            'acc_code' => $account ? ['exclude'] : ['required', 'regex:/^[1-5]-\d{4}[A-Z]?$/', Rule::unique('tblgl_acc', 'acc_code')],
            'acc_desc' => ['required', 'string', 'max:100'],
            'GroupRpt' => ['required', Rule::in(self::GROUPS)],
            'begBal' => ['nullable', 'numeric'],
            'LogBank' => ['boolean'],
            'LogCaraBayar' => ['boolean'],
        ], ['acc_code.regex' => 'Format nomor perkiraan: 1-1111 atau 1-1111A.'], ['acc_code' => 'nomor perkiraan', 'acc_desc' => 'nama perkiraan', 'GroupRpt' => 'kelompok']);

        return ['begBal' => $data['begBal'] ?? 0, 'LogBank' => $request->boolean('LogBank'), 'LogCaraBayar' => $request->boolean('LogCaraBayar')] + $data;
    }
}
