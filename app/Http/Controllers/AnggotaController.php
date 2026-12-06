<?php

namespace App\Http\Controllers;

use App\Support\Billing;
use App\Support\Branch;
use App\Support\LegacyTable;
use App\Support\Savings;
use App\Support\TableBrowser;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnggotaController extends Controller
{
    public const RELIGIONS = ['1' => 'Islam', '2' => 'Kristen', '3' => 'Katolik', '4' => 'Hindu', '5' => 'Buddha', '6' => 'Konghucu'];

    public const MARITAL_STATUSES = ['1' => 'Belum Kawin', '2' => 'Kawin', '3' => 'Duda', '4' => 'Janda'];

    private const PHOTO_DIRECTORY = 'anggota';

    public function index(): View
    {
        return view('anggota.index', [
            'rows' => TableBrowser::paginate(
                DB::table('manggota')->select(['NoKTP', 'NoAnggota', 'NmAnggota', 'TmpLahir', 'TglLahir', 'Refrensi', 'TglKeluar']),
                ['NoKTP', 'NoAnggota', 'NmAnggota', 'Refrensi'],
                ['NoKTP', 'NoAnggota', 'NmAnggota', 'TmpLahir', 'TglLahir', 'Refrensi'],
                'NmAnggota',
            ),
        ]);
    }

    public function create(): View
    {
        return view('anggota.form', ['member' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($data) {
            $lastNumber = DB::table('manggota')->lockForUpdate()->pluck('NoAnggota')
                ->map(fn (?string $number) => (int) substr((string) $number, -5))
                ->max();

            LegacyTable::insert('manggota', $data + [
                'Cabang' => Branch::code(),
                'NoAnggota' => Branch::code().'-'.Carbon::parse($data['TglGabung'])->format('Y.m.d').'-'.str_pad((string) ($lastNumber + 1), 5, '0', STR_PAD_LEFT),
                'foto' => '',
            ]);
        });

        return redirect()->route('anggota.show', $data['NoKTP'])->with('sukses', 'Anggota '.$data['NmAnggota'].' ditambahkan. Berikutnya, buka rekening simpanannya.');
    }

    /**
     * Semua urusan satu anggota: simpanan, pinjaman, dan riwayatnya. aksi = kotak yang dipilih di dashboard.
     */
    public function show(Request $request, string $anggota): View|RedirectResponse
    {
        $member = $this->find($anggota);
        $loans = Billing::due(today(), $member->NoKTP);

        if ($request->query('aksi') === 'angsuran' && $loans->count() === 1) {
            return redirect()->route('angsuran.show', $loans->first()->NoPinjam);
        }

        return view('anggota.show', [
            'member' => $member,
            'loans' => $loans,
            'paidOffLoans' => DB::table('tpinjam')->where('NoKTP', $member->NoKTP)->where('SisaP', '<=', 0)->orderByDesc('TglPinjam')->get(['NoPinjam', 'TglPinjam', 'TglLunas', 'JmlPinjaman']),
            'accounts' => DB::table('tsimpanhd')->where('NoKTP', $member->NoKTP)->whereNull('TglKeluar')->orderByDesc('NoSimpan')->pluck('NoSimpan')
                ->mapWithKeys(fn (string $account) => [$account => Savings::balance($account)]),
            'mainAccount' => Savings::mainAccount($member->NoKTP),
            'cashiers' => DB::table('mcolector')->where('Aktif', 1)->orderBy('Colector')->pluck('Colector'),
            'activities' => $this->activities($member->NoKTP),
        ]);
    }

    /**
     * Bukti semua transaksi anggota di satu tanggal, supaya angsuran dan simpanan cukup satu lembar.
     */
    public function receipt(string $anggota, string $tanggal): View
    {
        abort_unless(Carbon::canBeCreatedFromFormat($tanggal, 'Y-m-d'), 404);

        $activities = $this->activities($anggota, Carbon::createFromFormat('!Y-m-d', $tanggal));
        abort_if($activities->isEmpty(), 404);

        return view('anggota.bukti', [
            'member' => $this->find($anggota),
            'date' => $tanggal,
            'activities' => $activities,
            'received' => $activities->where('is_withdrawal', false)->sum('amount'),
            'withdrawn' => $activities->where('is_withdrawal', true)->sum('amount'),
        ]);
    }

    public function edit(string $anggota): View
    {
        return view('anggota.form', ['member' => $this->find($anggota)]);
    }

    public function update(Request $request, string $anggota): RedirectResponse
    {
        $member = $this->find($anggota);
        $data = $this->validated($request, $member);

        DB::table('manggota')->where('NoKTP', $member->NoKTP)->update($data);

        if (isset($data['foto']) && filled($member->foto)) {
            Storage::disk('local')->delete(self::PHOTO_DIRECTORY.'/'.basename($member->foto));
        }

        return redirect()->route('anggota.show', $member->NoKTP)->with('sukses', 'Data anggota diperbarui.');
    }

    public function destroy(string $anggota): RedirectResponse
    {
        $member = $this->find($anggota);

        if (DB::table('tsimpanhd')->where('NoKTP', $member->NoKTP)->exists() || DB::table('tpinjam')->where('NoKTP', $member->NoKTP)->exists()) {
            return back()->with('gagal', 'Anggota tidak bisa dihapus karena sudah punya rekening atau pinjaman.');
        }

        DB::table('manggota')->where('NoKTP', $member->NoKTP)->delete();

        return redirect()->route('anggota.index')->with('sukses', 'Anggota '.$member->NmAnggota.' dihapus.');
    }

    public function photo(string $anggota): StreamedResponse
    {
        $path = self::PHOTO_DIRECTORY.'/'.basename((string) $this->find($anggota)->foto);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    /**
     * Transaksi terakhir anggota, atau semua transaksinya di satu tanggal.
     *
     * @return Collection<int, object{date: string, label: string, amount: float, is_withdrawal: bool, cashier: ?string, balance: ?float}>
     */
    private function activities(string $ktp, ?Carbon $date = null): Collection
    {
        $limit = fn (Builder $query, string $column): Builder => $date
            ? $query->whereDate($column, $date)
            : $query->limit(10);

        $savings = $limit(DB::table('tsimpandt as d')->join('tsimpanhd as h', 'h.NoSimpan', '=', 'd.NoSimpan')->leftJoin('mkdtrans as k', 'k.KdTrans', '=', 'd.KdTrans')
            ->where('h.NoKTP', $ktp)->orderByDesc('d.TglTrans')->orderByDesc('d.Id'), 'd.TglTrans')
            ->get(['d.TglTrans', 'd.KdTrans', 'd.NoSimpan', 'd.Jumlah', 'd.Kasir', 'k.NmTrans'])
            ->map(fn (object $row) => (object) [
                'date' => $row->TglTrans,
                'label' => ($row->NmTrans ?? $row->KdTrans).' '.$row->NoSimpan,
                'amount' => (float) $row->Jumlah,
                'is_withdrawal' => str_starts_with((string) $row->KdTrans, 'T'),
                'cashier' => $row->Kasir,
                'balance' => null,
            ]);

        $payments = $limit(DB::table('tangsur as a')->join('tpinjam as p', 'p.NoPinjam', '=', 'a.NoPinjam')
            ->where('p.NoKTP', $ktp)->whereNotNull('a.TglBayar')->orderByDesc('a.TglBayar')->orderByDesc('a.Id'), 'a.TglBayar')
            ->select(['a.TglBayar', 'a.NoPinjam', 'a.AngsuranPokok', 'a.AngsuranBunga', 'a.Denda', 'a.SisaNow', 'a.Terima'])
            // Kolom AngsuranKe di data lama tidak selalu urut, jadi nomornya dihitung dari pembayaran sebelumnya
            ->selectSub(DB::table('tangsur as b')->whereColumn('b.NoPinjam', 'a.NoPinjam')->whereNotNull('b.TglBayar')
                ->whereRaw('(b.TglBayar < a.TglBayar or (b.TglBayar = a.TglBayar and b.Id <= a.Id))')->selectRaw('count(*)'), 'nomor')
            ->get()
            ->map(fn (object $row) => (object) [
                'date' => $row->TglBayar,
                'label' => 'Angsuran ke-'.$row->nomor.' pinjaman '.$row->NoPinjam,
                'amount' => $row->AngsuranPokok + $row->AngsuranBunga + $row->Denda,
                'is_withdrawal' => false,
                'cashier' => $row->Terima,
                'balance' => (float) $row->SisaNow,
            ]);

        return $savings->concat($payments)->sortByDesc('date')->values()->when(! $date, fn (Collection $rows) => $rows->take(10));
    }

    private function find(string $ktp): object
    {
        return DB::table('manggota')->where('NoKTP', $ktp)->first() ?? abort(404);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?object $member = null): array
    {
        // Nomor KTP di data lama ditulis 32.1606.120588.0004, jadi 16 angka tanpa titik disamakan bentuknya
        $request->merge(['NoKTP' => preg_replace('/^([0-9]{2})([0-9]{4})([0-9]{6})([0-9]{4})$/', '$1.$2.$3.$4', trim($request->string('NoKTP')->value()))]);

        $data = $request->validate([
            'NoKTP' => $member ? ['exclude'] : ['required', 'string', 'max:30', 'regex:/^[0-9.]+$/', Rule::unique('manggota', 'NoKTP')],
            'NmAnggota' => ['required', 'string', 'max:50'],
            'TmpLahir' => ['nullable', 'string', 'max:50'],
            'TglLahir' => ['nullable', 'date', 'before:today'],
            'JnsKelamin' => ['required', Rule::in(['L', 'P'])],
            'MAgama' => ['nullable', Rule::in(array_keys(self::RELIGIONS))],
            'StsKawin' => ['nullable', Rule::in(array_keys(self::MARITAL_STATUSES))],
            'Pekerjaan' => ['nullable', 'string', 'max:50'],
            'Pendidikan' => ['nullable', 'string', 'max:50'],
            'AlamatKTP' => ['nullable', 'string', 'max:100'],
            'AlamatTinggal' => ['nullable', 'string', 'max:100'],
            'NoTelp' => ['nullable', 'string', 'max:50'],
            'TglGabung' => ['required', 'date'],
            'Refrensi' => ['nullable', 'string', 'max:50'],
            'Keterangan' => ['nullable', 'string', 'max:100'],
            'TglKeluar' => ['nullable', 'date', 'after_or_equal:TglGabung'],
            'AlasanKeluar' => ['nullable', 'string', 'max:50'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'long' => ['nullable', 'numeric', 'between:-180,180'],
            'foto' => ['nullable', 'image', 'max:4096'],
        ], attributes: ['NoKTP' => 'nomor KTP', 'NmAnggota' => 'nama anggota', 'JnsKelamin' => 'jenis kelamin', 'TglGabung' => 'tanggal gabung']);

        $data['lat'] ??= 0;
        $data['long'] ??= 0;

        if ($request->hasFile('foto')) {
            $data['foto'] = basename($request->file('foto')->store(self::PHOTO_DIRECTORY, 'local'));
        } else {
            unset($data['foto']);
        }

        return $data;
    }
}
