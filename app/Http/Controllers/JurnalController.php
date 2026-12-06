<?php

namespace App\Http\Controllers;

use App\Support\Branch;
use App\Support\LegacyTable;
use App\Support\LoanPortfolio;
use App\Support\TableBrowser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Jurnal umum, bukti kas keluar, dan bukti bank keluar. Ketiganya langsung masuk ke tblgl_jnl.
 */
class JurnalController extends Controller
{
    private const TYPES = [
        'jurnal-umum' => ['code' => 'JUM', 'label' => 'Jurnal Umum'],
        'kas-keluar' => ['code' => 'BKK', 'label' => 'Pengeluaran Kas'],
        'bank-keluar' => ['code' => 'BBK', 'label' => 'Pengeluaran Bank'],
    ];

    private const CASH = '1-1111';

    public function index(string $jenis): View
    {
        $journals = DB::table('tblgl_jnl')
            ->where('jnl_type', self::TYPES[$jenis]['code'])
            ->where('jnl_no', '<>', '')
            ->groupBy('jnl_no')
            ->selectRaw('jnl_no, max(jnl_date) as tanggal, min(jnl_desc) as keterangan, sum(dbamt) as debet, sum(cramt) as kredit');

        $rows = TableBrowser::paginate(
            DB::query()->fromSub($journals, 'j'),
            ['jnl_no', 'keterangan'],
            ['jnl_no', 'tanggal', 'keterangan', 'debet'],
            'tanggal',
            'desc',
        );

        return view('jurnal.index', [
            'type' => self::TYPES[$jenis],
            'jenis' => $jenis,
            'rows' => $rows,
            'lines' => $this->lines(self::TYPES[$jenis]['code'], $rows->pluck('jnl_no')),
        ]);
    }

    /**
     * Akun tiap jurnal, yang didebet lebih dulu.
     *
     * @param  Collection<int, string>  $numbers
     * @return Collection<string, Collection<int, object>>
     */
    private function lines(string $type, Collection $numbers): Collection
    {
        return DB::table('tblgl_jnl as j')
            ->leftJoin('tblgl_acc as a', 'a.acc_code', '=', 'j.acc_code')
            ->where('j.jnl_type', $type)
            ->whereIn('j.jnl_no', $numbers)
            ->orderByRaw('j.cramt > 0')
            ->orderBy('j.Id')
            ->get(['j.jnl_no', 'j.acc_code', 'a.acc_desc', 'j.jnl_desc', 'j.dbamt', 'j.cramt'])
            ->groupBy('jnl_no');
    }

    public function create(string $jenis): View
    {
        return view('jurnal.form', $this->formData($jenis) + [
            'number' => null,
            'date' => today()->toDateString(),
            'description' => '',
            'creditAccount' => null,
            'lines' => [],
        ]);
    }

    public function store(Request $request, string $jenis): RedirectResponse
    {
        [$header, $lines] = $this->validated($request, $jenis);

        $number = DB::transaction(function () use ($jenis, $header, $lines) {
            $type = self::TYPES[$jenis]['code'];
            $prefix = Branch::code().'-'.Carbon::parse($header['tanggal'])->format('Y').'-';
            $number = LegacyTable::nextCode('tblgl_jnl', 'jnl_no', $prefix, 4, ['jnl_type' => $type]);
            $this->insertLines($type, $number, $header['tanggal'], $lines);

            return $number;
        });

        return redirect()->route('jurnal.index', $jenis)->with('sukses', self::TYPES[$jenis]['label']." {$number} disimpan.");
    }

    public function edit(string $jenis, string $nomor): View
    {
        $journal = $this->find($jenis, $nomor);
        $credit = $jenis === 'jurnal-umum' ? null : $journal->firstWhere(fn (object $line) => $line->cramt > 0);

        return view('jurnal.form', $this->formData($jenis) + [
            'number' => $nomor,
            'date' => Carbon::parse($journal->first()->jnl_date)->toDateString(),
            'description' => $journal->first()->jnl_desc,
            'creditAccount' => $credit?->acc_code,
            'lines' => $journal
                ->filter(fn (object $line) => $jenis === 'jurnal-umum' || $line->dbamt > 0)
                ->map(fn (object $line) => ['akun' => $line->acc_code, 'uraian' => $line->jnl_desc, 'debet' => (float) $line->dbamt ?: '', 'kredit' => (float) $line->cramt ?: ''])
                ->values()
                ->all(),
        ]);
    }

    public function update(Request $request, string $jenis, string $nomor): RedirectResponse
    {
        $this->find($jenis, $nomor);
        [$header, $lines] = $this->validated($request, $jenis);
        $type = self::TYPES[$jenis]['code'];

        DB::transaction(function () use ($type, $nomor, $header, $lines) {
            DB::table('tblgl_jnl')->where('jnl_type', $type)->where('jnl_no', $nomor)->delete();
            $this->insertLines($type, $nomor, $header['tanggal'], $lines);
        });

        return redirect()->route('jurnal.index', $jenis)->with('sukses', self::TYPES[$jenis]['label']." {$nomor} diperbarui.");
    }

    public function destroy(string $jenis, string $nomor): RedirectResponse
    {
        $this->find($jenis, $nomor);
        DB::table('tblgl_jnl')->where('jnl_type', self::TYPES[$jenis]['code'])->where('jnl_no', $nomor)->delete();

        return redirect()->route('jurnal.index', $jenis)->with('sukses', self::TYPES[$jenis]['label']." {$nomor} dihapus.");
    }

    private function find(string $jenis, string $number): Collection
    {
        $lines = DB::table('tblgl_jnl')->where('jnl_type', self::TYPES[$jenis]['code'])->where('jnl_no', $number)->orderBy('Id')->get();
        abort_if($lines->isEmpty(), 404);

        return $lines;
    }

    /**
     * @param  list<array{acc_code: string, jnl_desc: string, dbamt: float, cramt: float}>  $lines
     */
    private function insertLines(string $type, string $number, string $date, array $lines): void
    {
        $id = LegacyTable::nextId('tblgl_jnl');

        DB::table('tblgl_jnl')->insert(array_map(fn (array $line, int $index) => $line + [
            'Id' => $id + $index,
            'Cabang' => Branch::code(),
            'jnl_no' => $number,
            'jnl_type' => $type,
            'jnl_date' => $date,
            'TglUpdate' => now(),
        ], $lines, array_keys($lines)));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(string $jenis): array
    {
        $accounts = DB::table('tblgl_acc')->whereNotNull('acc_code')->where('Header', 0)->orderBy('acc_code')->get(['acc_code', 'acc_desc', 'LogBank']);

        return [
            'jenis' => $jenis,
            'type' => self::TYPES[$jenis],
            'accounts' => $accounts->pluck('acc_desc', 'acc_code'),
            'frequentAccounts' => DB::table('tblgl_jnl')
                ->where('jnl_type', self::TYPES[$jenis]['code'])
                ->where('dbamt', '>', 0)
                ->where('jnl_date', '>=', LoanPortfolio::reportDate()->subMonths(6)->toDateTimeString())
                ->groupBy('acc_code')
                ->orderByRaw('count(*) desc')
                ->limit(8)
                ->pluck('acc_code'),
            'banks' => $accounts->filter(fn (object $account) => $account->LogBank && str_starts_with($account->acc_code, '1-'))->pluck('acc_desc', 'acc_code'),
        ];
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
     */
    private function validated(Request $request, string $jenis): array
    {
        $isGeneral = $jenis === 'jurnal-umum';

        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'keterangan' => ['required', 'string', 'max:100'],
            'akun_kredit' => $jenis === 'bank-keluar' ? ['required', Rule::in($this->formData($jenis)['banks']->keys())] : ['exclude'],
            'baris' => ['required', 'array', 'min:'.($isGeneral ? 2 : 1)],
            'baris.*.akun' => ['required', Rule::exists('tblgl_acc', 'acc_code')],
            'baris.*.uraian' => ['nullable', 'string', 'max:100'],
            'baris.*.debet' => $isGeneral ? ['nullable', 'numeric', 'min:0'] : ['required', 'numeric', 'min:1'],
            'baris.*.kredit' => $isGeneral ? ['nullable', 'numeric', 'min:0'] : ['exclude'],
        ], attributes: ['akun_kredit' => 'bank', 'baris.*.akun' => 'perkiraan', 'baris.*.debet' => 'jumlah']);

        $lines = collect($data['baris'])->values()->map(fn (array $row) => [
            'acc_code' => $row['akun'],
            'jnl_desc' => filled($row['uraian'] ?? null) ? $row['uraian'] : $data['keterangan'],
            'dbamt' => (float) ($row['debet'] ?? 0),
            'cramt' => (float) ($row['kredit'] ?? 0),
        ]);

        if (! $isGeneral) {
            $lines->push([
                'acc_code' => $data['akun_kredit'] ?? self::CASH,
                'jnl_desc' => $data['keterangan'],
                'dbamt' => 0.0,
                'cramt' => $lines->sum('dbamt'),
            ]);
        }

        if ($lines->sum('dbamt') <= 0 || abs($lines->sum('dbamt') - $lines->sum('cramt')) > 0.001) {
            throw ValidationException::withMessages(['baris' => 'Total debet dan kredit harus sama dan tidak boleh nol.']);
        }

        return [$data, $lines->all()];
    }
}
