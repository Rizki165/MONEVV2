<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Laporan transaksi harian: setiap jurnal beserta uang yang masuk/keluar di kas dan bank, saldo per hari, dan rekap di bawahnya.
 * Tanggal bisa memakai tanggal input (TglUpdate, saat dicatat) atau tanggal pembukuan (jnl_date).
 */
class DailyTransactions
{
    private const RECEIVABLE = '1-1116';

    private const INSTALLMENT_ACCOUNTS = ['1-1116' => 'Angsuran Pokok', '4-1111' => 'Angsuran Bunga', '4-9112' => 'Denda'];

    private const SAVINGS_ACCOUNTS = ['3-1111' => 'Simpanan Pokok', '3-1112' => 'Simpanan Wajib', '2-1116' => 'Simpanan Sukarela', '2-2114' => 'Simpanan Berjangka'];

    private const LOAN_FEE_ACCOUNTS = ['4-1112' => 'Pendapatan Administrasi', '4-9113' => 'Pendapatan Provisi', '4-9116' => 'Pendapatan Survey'];

    /**
     * Hari terakhir yang punya transaksi, untuk tanggal bawaan laporan.
     */
    public static function lastDate(bool $byInputDate): Carbon
    {
        $last = DB::table('tblgl_jnl')->where(DB::raw(static::dateColumn($byInputDate)), '<', today()->addDay()->toDateTimeString())->max(DB::raw(static::dateColumn($byInputDate)));

        return $last ? Carbon::parse($last)->startOfDay() : today();
    }

    /**
     * @return array{accounts: Collection, opening: array<string, float>, days: Collection, installments: Collection, savings: Collection, loans: Collection}
     */
    public static function report(Carbon $from, Carbon $until, bool $byInputDate): array
    {
        $date = static::dateColumn($byInputDate);
        $lines = DB::table('tblgl_jnl')
            ->whereNotNull('acc_code')
            ->where(DB::raw($date), '>=', $from->copy()->startOfDay()->toDateTimeString())
            ->where(DB::raw($date), '<', $until->copy()->addDay()->startOfDay()->toDateTimeString())
            // Per hari dulu, lalu urut jam input (tanggal pembukuan kadang ikut menyimpan jam)
            ->orderBy(DB::raw("substr({$date}, 1, 10)"))
            ->orderBy('TglUpdate')
            ->orderBy('jnl_type')
            ->orderBy('jnl_no')
            ->orderByDesc('dbamt')
            ->get(['jnl_no', 'jnl_type', 'jnl_date', 'TglUpdate', 'jnl_desc', 'acc_code', 'dbamt', 'cramt'])
            ->each(function (object $line) {
                $line->acc_code = trim($line->acc_code);
                $line->jnl_type = strtoupper(trim((string) $line->jnl_type));
            });

        $opening = static::openingBalances($from, $date);
        $movedAccounts = $lines->pluck('acc_code')->unique();
        // Kas selalu tampil, bank hanya kalau ada saldo atau ada transaksi di periode ini
        $accounts = FinancialStatement::cashAccounts()
            ->filter(fn (object $account, string $code) => $code === '1-1111' || abs($opening[$code] ?? 0) >= 0.5 || $movedAccounts->contains($code))
            ->map(fn (object $account) => trim($account->acc_desc));

        $journals = $lines
            ->groupBy(fn (object $line) => $line->jnl_type.'|'.trim($line->jnl_no))
            ->map(fn (Collection $journalLines) => static::journal($journalLines, $accounts, $byInputDate))
            ->values();

        $balances = $accounts->keys()->mapWithKeys(fn (string $code) => [$code => $opening[$code] ?? 0])->all();
        $days = $journals->groupBy(fn (array $journal) => $journal['day']->toDateString())->map(function (Collection $dayJournals) use ($accounts, &$balances) {
            $movements = $accounts->keys()->mapWithKeys(fn (string $code) => [$code => [
                'debit' => $dayJournals->sum(fn (array $journal) => $journal['cash'][$code]['debit'] ?? 0),
                'credit' => $dayJournals->sum(fn (array $journal) => $journal['cash'][$code]['credit'] ?? 0),
            ]])->all();
            $dayOpening = $balances;

            foreach ($movements as $code => $movement) {
                $balances[$code] += $movement['debit'] - $movement['credit'];
            }

            return ['date' => $dayJournals->first()['day'], 'journals' => $dayJournals, 'opening' => $dayOpening, 'movements' => $movements, 'closing' => $balances];
        })->values();

        $sum = fn (string $side, string $code, string $type): float => (float) $lines->where('acc_code', $code)->where('jnl_type', $type)->sum($side);

        return [
            'accounts' => $accounts,
            'opening' => $accounts->keys()->mapWithKeys(fn (string $code) => [$code => $opening[$code] ?? 0])->all(),
            'days' => $days,
            'installments' => collect(self::INSTALLMENT_ACCOUNTS)->map(fn (string $label, string $code) => ['label' => $label, 'amount' => $sum('cramt', $code, 'AGS')])->values(),
            'savings' => collect(self::SAVINGS_ACCOUNTS)->map(fn (string $label, string $code) => ['label' => $label, 'in' => $sum('cramt', $code, 'SIM'), 'out' => $sum('dbamt', $code, 'TRK')])->values(),
            'loans' => collect([['label' => 'Pinjaman Dicairkan', 'amount' => $sum('dbamt', self::RECEIVABLE, 'PJM')]])
                ->concat(collect(self::LOAN_FEE_ACCOUNTS)->map(fn (string $label, string $code) => ['label' => $label, 'amount' => $sum('cramt', $code, 'PJM')])->values()),
        ];
    }

    /**
     * Satu jurnal jadi satu baris utama (baris kas/bank) dan baris rincian untuk perkiraan lawannya.
     *
     * @return array<string, mixed>
     */
    private static function journal(Collection $lines, Collection $accounts, bool $byInputDate): array
    {
        $cashLines = $lines->filter(fn (object $line) => $accounts->has($line->acc_code));
        $header = $cashLines->first() ?? $lines->first();
        $inputAt = $header->TglUpdate ? Carbon::parse($header->TglUpdate) : null;
        $bookedAt = Carbon::parse($header->jnl_date);
        $cash = $cashLines->groupBy('acc_code')->map(fn (Collection $accountLines) => [
            'debit' => (float) $accountLines->sum('dbamt'),
            'credit' => (float) $accountLines->sum('cramt'),
        ])->all();

        return [
            'number' => trim($header->jnl_no),
            'day' => ($byInputDate ? ($inputAt ?? $bookedAt) : $bookedAt)->copy()->startOfDay(),
            'input_at' => $inputAt,
            'booked_at' => $bookedAt,
            'account' => $header->acc_code,
            'description' => trim((string) $header->jnl_desc),
            'amount' => $cashLines->isNotEmpty()
                ? max((float) $cashLines->sum('dbamt'), (float) $cashLines->sum('cramt'))
                : (float) $lines->sum('dbamt'),
            'via' => collect($cash)->keys()->map(fn (string $code) => $accounts[$code])->implode(', '),
            'cash' => $cash,
            'details' => $lines->reject(fn (object $line) => $accounts->has($line->acc_code))->map(fn (object $line) => [
                'account' => $line->acc_code,
                'description' => static::shortDescription((string) $line->jnl_desc),
                'amount' => max((float) $line->dbamt, (float) $line->cramt),
            ])->values(),
        ];
    }

    /**
     * Saldo kas dan bank sebelum tanggal awal laporan.
     *
     * @return array<string, float>
     */
    private static function openingBalances(Carbon $from, string $date): array
    {
        $movements = DB::table('tblgl_jnl')
            ->whereIn('acc_code', FinancialStatement::cashAccounts()->keys())
            ->where(DB::raw($date), '<', $from->copy()->startOfDay()->toDateTimeString())
            ->groupBy('acc_code')
            ->selectRaw('acc_code, sum(dbamt) - sum(cramt) as movement')
            ->pluck('movement', 'acc_code');

        return FinancialStatement::cashAccounts()->map(fn (object $account, string $code) => (float) $account->begBal + (float) ($movements[$code] ?? 0))->all();
    }

    private static function shortDescription(string $description): string
    {
        foreach (['Angsuran Pokok', 'Angsuran Bunga'] as $label) {
            if (stripos($description, $label) !== false) {
                return $label;
            }
        }

        return trim($description);
    }

    private static function dateColumn(bool $byInputDate): string
    {
        return $byInputDate ? 'coalesce(TglUpdate, jnl_date)' : 'jnl_date';
    }
}
