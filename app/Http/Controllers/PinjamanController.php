<?php

namespace App\Http\Controllers;

use App\Support\Branch;
use App\Support\LegacyTable;
use App\Support\Posting;
use App\Support\TableBrowser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PinjamanController extends Controller
{
    public function index(): View
    {
        $rows = TableBrowser::paginate(
            DB::table('tpinjam')->select(['NoPinjam', 'NoKTP', 'NoKontrak', 'NmPeminjam', 'TglPinjam', 'JmlPinjaman', 'SisaP', 'posting', 'AngsuranKe']),
            ['NoPinjam', 'NmPeminjam', 'NoKTP', 'NoKontrak'],
            ['NoPinjam', 'NmPeminjam', 'NoKTP', 'TglPinjam', 'JmlPinjaman', 'SisaP'],
            'TglPinjam',
            'desc',
        );

        return view('pinjaman.index', [
            'rows' => $rows,
            'posted' => Posting::postedNumbers($rows->map(fn (object $loan) => 'PJM'.$loan->NoPinjam)->all()),
        ]);
    }

    public function create(Request $request): View
    {
        $member = DB::table('manggota')->where('NoKTP', $request->query('anggota'))->first();

        return view('pinjaman.form', ['loan' => null, 'member' => $member, 'nextNumber' => LegacyTable::nextCode('tpinjam', 'NoPinjam', '', 5)] + $this->options());
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($data, $request) {
            $date = Carbon::parse($data['TglPinjam']);

            DB::table('tpinjam')->insert($data + [
                'Cabang' => Branch::code(),
                'NmPeminjam' => DB::table('manggota')->where('NoKTP', $data['NoKTP'])->value('NmAnggota'),
                'NoKontrak' => $data['NoPinjam'].'/PK/KSA/'.Branch::code().'/'.$date->format('d/m/Y'),
                'TotalPokok' => 0,
                'TotalBunga' => 0,
                'AngsuranKe' => 0,
                'posting' => '',
            ]);

            DB::table('tangsur')->insert([
                'Id' => LegacyTable::nextId('tangsur'),
                'Cabang' => Branch::code(),
                'NoPinjam' => $data['NoPinjam'],
                'AngsuranKe' => 1,
                'TglJTA' => $data['MulaiAng'],
                'AngsuranPokok' => 0,
                'AngsuranBunga' => 0,
                'SisaNow' => $data['JmlPinjaman'],
                'Closed' => 0,
                'TglUpdate' => now(),
                'UpdateBy' => $request->user()->username,
            ]);
        });

        return redirect()->route('anggota.show', $data['NoKTP'])->with('sukses', 'Pinjaman '.$data['NoPinjam'].' disimpan.');
    }

    public function edit(string $pinjaman): View
    {
        return view('pinjaman.form', ['loan' => $this->findOpen($pinjaman), 'member' => null, 'nextNumber' => null] + $this->options());
    }

    public function update(Request $request, string $pinjaman): RedirectResponse
    {
        $loan = $this->findOpen($pinjaman);
        $data = $this->validated($request, $loan);

        DB::transaction(function () use ($loan, $data) {
            DB::table('tpinjam')->where('NoPinjam', $loan->NoPinjam)->update($data);
            DB::table('tangsur')->where('NoPinjam', $loan->NoPinjam)->where('AngsuranKe', 1)->whereNull('TglBayar')->update([
                'TglJTA' => $data['MulaiAng'],
                'SisaNow' => $data['JmlPinjaman'],
            ]);
        });

        return redirect()->route('pinjaman.index')->with('sukses', 'Pinjaman '.$loan->NoPinjam.' diperbarui.');
    }

    public function destroy(string $pinjaman): RedirectResponse
    {
        $loan = $this->findOpen($pinjaman);

        DB::transaction(function () use ($loan) {
            DB::table('tangsur')->where('NoPinjam', $loan->NoPinjam)->delete();
            DB::table('tpinjam')->where('NoPinjam', $loan->NoPinjam)->delete();
        });

        return redirect()->route('pinjaman.index')->with('sukses', 'Pinjaman '.$loan->NoPinjam.' dihapus.');
    }

    /**
     * Pinjaman hanya bisa diubah selama belum diposting dan belum ada angsuran masuk.
     */
    private function findOpen(string $number): object
    {
        $loan = DB::table('tpinjam')->where('NoPinjam', $number)->first() ?? abort(404);
        $hasPayments = DB::table('tangsur')->where('NoPinjam', $number)->whereNotNull('TglBayar')->exists();

        abort_if($loan->posting === '1' || $hasPayments || Posting::postedNumbers(['PJM'.$number]) !== [], 403, 'Pinjaman sudah dibukukan atau sudah diangsur.');

        return $loan;
    }

    /**
     * @return array<string, mixed>
     */
    private function options(): array
    {
        return [
            'collectors' => DB::table('mcolector')->where('Aktif', 1)->orderBy('Colector')->pluck('Colector'),
            'rates' => DB::table('mbunga')->orderBy('BungaFlat')->pluck('BungaFlat', 'KdBunga'),
            'purposes' => DB::table('mkategori_pinjaman')->orderBy('Id')->get()->groupBy('Kategori')->map->pluck('Tujuan'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?object $loan = null): array
    {
        $data = $request->validate([
            'NoPinjam' => $loan ? ['exclude'] : ['required', 'alpha_num', 'max:20', Rule::unique('tpinjam', 'NoPinjam')],
            'NoKTP' => $loan ? ['exclude'] : ['required', Rule::exists('manggota', 'NoKTP')],
            'TglPinjam' => ['required', 'date'],
            'Penagih' => ['required', Rule::exists('mcolector', 'Colector')],
            'JenisPinjaman' => ['required', Rule::in(['BARU', 'PERPANJANG'])],
            'Kategori' => ['required', Rule::exists('mkategori_pinjaman', 'Kategori')],
            'Tujuan' => ['required', Rule::exists('mkategori_pinjaman', 'Tujuan')->where('Kategori', $request->input('Kategori'))],
            'AlamatP' => ['nullable', 'string', 'max:100'],
            'Telp' => ['nullable', 'string', 'max:50'],
            'Jaminan' => ['nullable', 'string', 'max:100'],
            'JmlPinjaman' => ['required', 'integer', 'min:1', 'max:2000000000'],
            'KdBunga' => ['required', Rule::exists('mbunga', 'KdBunga')],
            'Admin' => ['nullable', 'numeric', 'between:0,100'],
            'Provisi' => ['nullable', 'numeric', 'between:0,100'],
            'Survey' => ['nullable', 'numeric', 'between:0,100'],
            'Persen_Denda' => ['nullable', 'numeric', 'between:0,100'],
            'Toleransi_Denda' => ['nullable', 'integer', 'between:0,60'],
            'LamaAngsur' => ['required', 'integer', 'between:1,120'],
            'MulaiAng' => ['required', 'date', 'after:TglPinjam'],
            'Tgl_Penyerahan' => ['nullable', 'date'],
            'Yang_Menyerahkan' => ['nullable', 'string', 'max:50'],
            'Yang_Menerima' => ['nullable', 'string', 'max:50'],
            'Refrensi' => ['nullable', 'string', 'max:50'],
            'SimpananPokok' => ['nullable', 'integer', 'min:0'],
            'SimpananWajib' => ['nullable', 'integer', 'min:0'],
            'Tabungan' => ['nullable', 'integer', 'min:0'],
            'Keterangan' => ['nullable', 'string', 'max:100'],
        ], attributes: ['NoKTP' => 'anggota', 'NoPinjam' => 'nomor pinjaman', 'JmlPinjaman' => 'jumlah pinjaman', 'LamaAngsur' => 'lama angsuran', 'MulaiAng' => 'mulai angsur']);

        foreach (['Admin', 'Provisi', 'Survey', 'Persen_Denda', 'Toleransi_Denda', 'SimpananPokok', 'SimpananWajib', 'Tabungan'] as $field) {
            $data[$field] ??= 0;
        }

        $amount = (int) $data['JmlPinjaman'];
        $rate = (float) DB::table('mbunga')->where('KdBunga', $data['KdBunga'])->value('BungaFlat');

        return $data + [
            'Bunga' => $rate,
            'JmlBunga' => $amount * $rate / 100,
            'ByAdmin' => $amount * $data['Admin'] / 100,
            'ByProvisi' => $amount * $data['Provisi'] / 100,
            'BySurvey' => $amount * $data['Survey'] / 100,
            'JmlAngsur' => round($amount / $data['LamaAngsur'], 2),
            'SelesaiAng' => Carbon::parse($data['MulaiAng'])->addMonthsNoOverflow($data['LamaAngsur'] - 1)->toDateString(),
            'SisaP' => $amount,
            'TglUpdate' => now(),
            'UpdateBy' => $request->user()->username,
        ];
    }
}
