<?php

namespace App\Http\Controllers;

use App\Support\Branch;
use App\Support\TableBrowser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Daftar kolektor dan kasir (mcolector). Namanya dipakai di pilihan Kolektor/Kasir pada pinjaman, angsuran, dan simpanan.
 */
class KolektorController extends Controller
{
    public function index(): View
    {
        $activeLoans = DB::table('tpinjam')->selectRaw('count(*)')->whereColumn('tpinjam.Penagih', 'mcolector.Colector')->where('SisaP', '>', 0);

        return view('kolektor.index', [
            'rows' => TableBrowser::paginate(
                DB::table('mcolector')->select(['Colector', 'KetColector', 'Aktif'])->selectSub($activeLoans, 'active_loans'),
                ['Colector', 'KetColector'],
                ['Colector', 'KetColector', 'Aktif', 'active_loans'],
                'Colector',
            ),
        ]);
    }

    public function create(): View
    {
        return view('kolektor.form', ['collector' => (object) ['Colector' => null, 'KetColector' => 'Kolektor', 'Aktif' => 1], 'exists' => false]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'Colector' => ['required', 'string', 'max:50', Rule::unique('mcolector', 'Colector')],
        ] + $this->rules());

        DB::table('mcolector')->insert($data + ['Cabang' => Branch::code()]);

        return redirect()->route('kolektor.index')->with('sukses', "{$data['Colector']} ditambahkan.");
    }

    public function edit(string $kolektor): View
    {
        return view('kolektor.form', ['collector' => $this->find($kolektor), 'exists' => true]);
    }

    /**
     * Nama tidak bisa diubah karena tersimpan di setiap pinjaman dan transaksi yang dicatat orang ini.
     */
    public function update(Request $request, string $kolektor): RedirectResponse
    {
        $collector = $this->find($kolektor);

        DB::table('mcolector')->where('Colector', $collector->Colector)->update($request->validate($this->rules()));

        return redirect()->route('kolektor.index')->with('sukses', "Data {$collector->Colector} diperbarui.");
    }

    public function destroy(string $kolektor): RedirectResponse
    {
        $collector = $this->find($kolektor);
        $isUsed = DB::table('tpinjam')->where('Penagih', $collector->Colector)->exists()
            || DB::table('tangsur')->where('Terima', $collector->Colector)->exists()
            || DB::table('tsimpandt')->where('Kasir', $collector->Colector)->exists();

        if ($isUsed) {
            return back()->with('gagal', "{$collector->Colector} tidak bisa dihapus karena sudah tercatat di transaksi. Ubah statusnya jadi Nonaktif supaya tidak muncul lagi di pilihan.");
        }

        DB::table('mcolector')->where('Colector', $collector->Colector)->delete();

        return redirect()->route('kolektor.index')->with('sukses', "{$collector->Colector} dihapus.");
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(): array
    {
        return [
            'KetColector' => ['nullable', 'string', 'max:50'],
            'Aktif' => ['required', Rule::in(['0', '1'])],
        ];
    }

    private function find(string $name): object
    {
        return DB::table('mcolector')->where('Colector', $name)->first() ?? abort(404);
    }
}
