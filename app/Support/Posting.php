<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Posting transaksi ke jurnal (tblgl_jnl) dan membukanya kembali. Data yang sudah diposting tidak bisa diubah.
 */
class Posting
{
    public const KINDS = [
        'pinjaman' => 'Pinjaman',
        'angsuran' => 'Angsuran',
        'simpanan' => 'Simpanan',
    ];

    private const CASH = '1-1111';

    private const RECEIVABLE = '1-1116';

    /**
     * Transaksi bulan terpilih yang belum diposting.
     *
     * @return Collection<int, array{key: string|int, number: string, type: string, date: string, name: string, amount: float, lines: list<array{0: string, 1: string, 2: float, 3: float}>}>
     */
    public static function pending(string $kind, Carbon $month): Collection
    {
        $entries = static::entries($kind, $month, onlyOpen: true);
        $posted = static::postedNumbers($entries->pluck('number')->all());

        return $entries->reject(fn (array $entry) => isset($posted[$entry['number']]))->values();
    }

    /**
     * @return Collection<int, array<string, mixed>> transaksi yang diposting
     */
    public static function post(string $kind, Carbon $month): Collection
    {
        return DB::transaction(function () use ($kind, $month) {
            $entries = static::pending($kind, $month);
            $id = LegacyTable::nextId('tblgl_jnl');

            $journals = $entries->flatMap(fn (array $entry) => collect($entry['lines'])->map(fn (array $line) => [
                'Cabang' => Branch::code(),
                'jnl_no' => $entry['number'],
                'jnl_type' => $entry['type'],
                'jnl_date' => $entry['date'],
                'jnl_desc' => Str::limit($line[1], 100, ''),
                'acc_code' => $line[0],
                'dbamt' => $line[2],
                'cramt' => $line[3],
                'TglUpdate' => now(),
            ]))->values()->map(fn (array $row, int $index) => ['Id' => $id + $index] + $row);

            $journals->chunk(500)->each(fn (Collection $chunk) => DB::table('tblgl_jnl')->insert($chunk->all()));
            static::mark($kind, $entries->pluck('key'), true);

            return $entries;
        });
    }

    /**
     * Hapus jurnal hasil posting bulan terpilih supaya transaksinya bisa diubah lagi.
     */
    public static function reopen(string $kind, Carbon $month): int
    {
        return DB::transaction(function () use ($kind, $month) {
            $entries = static::entries($kind, $month, onlyOpen: false);
            $posted = static::postedNumbers($entries->pluck('number')->all());
            $entries = $entries->filter(fn (array $entry) => isset($posted[$entry['number']]));

            $entries->pluck('number')->chunk(500)->each(
                fn (Collection $numbers) => DB::table('tblgl_jnl')->whereIn('jnl_no', $numbers)->whereIn('jnl_type', ['PJM', 'AGS', 'SIM', 'TRK'])->delete()
            );
            static::mark($kind, $entries->pluck('key'), false);

            return $entries->count();
        });
    }

    /**
     * Transaksi sebelum jurnal pertama sudah termasuk saldo awal, jadi tidak boleh diposting lagi.
     */
    public static function isBeforeFirstJournal(Carbon $month): bool
    {
        $first = DB::table('tblgl_jnl')->whereIn('jnl_type', ['PJM', 'AGS', 'SIM', 'TRK'])->min('jnl_date');

        return $first !== null && $month->copy()->endOfMonth()->lt(Carbon::parse($first)->startOfMonth());
    }

    /**
     * @param  list<string>  $numbers
     * @return array<string, int>
     */
    public static function postedNumbers(array $numbers): array
    {
        return collect($numbers)->chunk(1000)
            ->flatMap(fn (Collection $chunk) => DB::table('tblgl_jnl')
                ->whereIn('jnl_no', $chunk)
                ->whereIn('jnl_type', ['PJM', 'AGS', 'SIM', 'TRK'])
                ->distinct()
                ->pluck('jnl_no'))
            ->flip()
            ->all();
    }

    private static function entries(string $kind, Carbon $month, bool $onlyOpen): Collection
    {
        $period = [$month->copy()->startOfMonth()->toDateTimeString(), $month->copy()->endOfMonth()->toDateTimeString()];

        return match ($kind) {
            'pinjaman' => DB::table('tpinjam')
                ->whereBetween('TglPinjam', $period)
                ->when($onlyOpen, fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNull('posting')->orWhere('posting', '<>', '1')))
                ->orderBy('TglPinjam')->get()
                ->map(static::loanEntry(...)),
            'angsuran' => DB::table('tangsur as a')
                ->join('tpinjam as p', 'p.NoPinjam', '=', 'a.NoPinjam')
                ->whereBetween('a.TglBayar', $period)
                ->when($onlyOpen, fn (Builder $query) => $query->where('a.Closed', 0))
                ->orderBy('a.TglBayar')->get(['a.*', 'p.NmPeminjam'])
                ->map(static::installmentEntry(...)),
            'simpanan' => DB::table('tsimpandt as d')
                ->join('tsimpanhd as h', 'h.NoSimpan', '=', 'd.NoSimpan')
                ->join('mkdtrans as k', 'k.KdTrans', '=', 'd.KdTrans')
                ->whereBetween('d.TglTrans', $period)
                ->when($onlyOpen, fn (Builder $query) => $query->where('d.Closed', 0))
                ->orderBy('d.TglTrans')->get(['d.*', 'h.NmDebitur', 'k.NmTrans', 'k.NoCount'])
                ->map(static::savingsEntry(...)),
        };
    }

    private static function loanEntry(object $loan): array
    {
        $name = $loan->NmPeminjam;
        $lines = [
            [self::RECEIVABLE, "Pinjaman a/n {$name}", $loan->JmlPinjaman, 0],
            [self::CASH, "Pinjaman a/n {$name}", 0, $loan->JmlPinjaman],
        ];

        foreach ([
            ['Pendapatan Admin Pinjaman', '4-1112', $loan->ByAdmin],
            ['Pendapatan Provisi', '4-9113', $loan->ByProvisi],
            ['Pendapatan Survey', '4-9116', $loan->BySurvey],
        ] as [$label, $account, $amount]) {
            if ($amount > 0) {
                $lines[] = [self::CASH, "{$label} a/n {$name}", $amount, 0];
                $lines[] = [$account, "{$label} a/n {$name}", 0, $amount];
            }
        }

        return ['key' => $loan->NoPinjam, 'number' => 'PJM'.$loan->NoPinjam, 'type' => 'PJM', 'date' => $loan->TglPinjam, 'name' => (string) $name, 'amount' => (float) $loan->JmlPinjaman, 'lines' => $lines];
    }

    private static function installmentEntry(object $payment): array
    {
        $name = $payment->NmPeminjam;
        $total = $payment->AngsuranPokok + $payment->AngsuranBunga + $payment->Denda;
        $lines = [[$payment->CaraBayar ?: self::CASH, "Angsuran a/n {$name}", $total, 0]];

        foreach ([
            ['Angsuran Pokok', self::RECEIVABLE, $payment->AngsuranPokok],
            ['Angsuran Bunga', '4-1111', $payment->AngsuranBunga],
            ['Denda', '4-9112', $payment->Denda],
        ] as [$label, $account, $amount]) {
            if ($amount != 0) {
                $lines[] = [$account, "{$label} a/n {$name}", 0, $amount];
            }
        }

        return ['key' => $payment->Id, 'number' => 'AGS-'.$payment->Id, 'type' => 'AGS', 'date' => $payment->TglBayar, 'name' => (string) $name, 'amount' => (float) $total, 'lines' => $lines];
    }

    private static function savingsEntry(object $row): array
    {
        $isWithdrawal = str_starts_with($row->KdTrans, 'T');
        $type = $isWithdrawal ? 'TRK' : 'SIM';
        $description = "{$row->NmTrans} a/n {$row->NmDebitur}";
        [$debit, $credit] = $isWithdrawal ? [$row->NoCount, self::CASH] : [self::CASH, $row->NoCount];

        return [
            'key' => $row->Id,
            'number' => "{$type}-{$row->Id}",
            'type' => $type,
            'date' => $row->TglTrans,
            'name' => $description,
            'amount' => (float) $row->Jumlah,
            'lines' => [[$debit, $description, $row->Jumlah, 0], [$credit, $description, 0, $row->Jumlah]],
        ];
    }

    private static function mark(string $kind, Collection $keys, bool $posted): void
    {
        [$table, $key, $column, $value] = match ($kind) {
            'pinjaman' => ['tpinjam', 'NoPinjam', 'posting', $posted ? '1' : ''],
            'angsuran' => ['tangsur', 'Id', 'Closed', (int) $posted],
            'simpanan' => ['tsimpandt', 'Id', 'Closed', (int) $posted],
        };

        $keys->chunk(500)->each(fn (Collection $chunk) => DB::table($table)->whereIn($key, $chunk)->update([$column => $value]));
    }
}
