<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Laporan keuangan dari saldo awal perkiraan (tblgl_acc) dan jurnal (tblgl_jnl).
 * Kode perkiraan: 1 aktiva, 2 kewajiban, 3 ekuitas, 4 pendapatan, 5 beban.
 */
class FinancialStatement
{
    private const RETAINED_EARNINGS = '3-4111';

    private const CURRENT_EARNINGS = '3-4112';

    private const SAVINGS_ACCOUNTS = ['2-1116', '2-2114', '3-1111', '3-1112', '3-1113'];

    public static function accounts(): Collection
    {
        // Disimpan per koneksi, karena laporan gabungan membaca beberapa database cabang dalam satu permintaan
        $connection = DB::getDefaultConnection();

        return once(function () use ($connection) {
            return DB::connection($connection)->table('tblgl_acc')->whereNotNull('acc_code')->orderBy('acc_code')->get()->keyBy('acc_code');
        });
    }

    /**
     * @return array{assets: array<string, Collection>, liabilities: array<string, Collection>, total_assets: float, total_liabilities: float}
     */
    public static function balanceSheet(Carbon $month): array
    {
        $movements = static::movements(null, $month->copy()->endOfMonth());
        $balances = static::accounts()
            ->filter(fn (object $account) => in_array($account->acc_code[0], ['1', '2', '3'], true))
            ->map(function (object $account) use ($movements) {
                $movement = $movements[$account->acc_code] ?? 0;

                return (float) $account->begBal + ($account->acc_code[0] === '1' ? $movement : -$movement);
            });

        $currentProfit = static::profit(static::movements($month->copy()->startOfMonth(), $month->copy()->endOfMonth()));
        $balances[self::CURRENT_EARNINGS] = ($balances[self::CURRENT_EARNINGS] ?? 0) + $currentProfit;
        $balances[self::RETAINED_EARNINGS] = ($balances[self::RETAINED_EARNINGS] ?? 0) + static::profit($movements) - $currentProfit;

        $sections = $balances
            ->map(fn (float $amount, string $code) => [
                'code' => $code,
                'label' => static::accounts()[$code]->acc_desc ?? ($code === self::CURRENT_EARNINGS ? 'SHU Periode Berjalan' : 'SHU'),
                'amount' => $amount,
                'section' => static::balanceSection($code),
            ])
            ->sortBy('code')
            ->groupBy('section');

        $pick = fn (array $names): array => collect($names)->mapWithKeys(fn (string $name) => [$name => $sections->get($name, collect())])->all();

        return [
            'assets' => $pick(['AKTIVA LANCAR', 'AKTIVA TETAP']),
            'liabilities' => $pick(['KEWAJIBAN LANCAR', 'KEWAJIBAN JANGKA PANJANG', 'EKUITAS']),
            'total_assets' => $balances->filter(fn (float $amount, string $code) => $code[0] === '1')->sum(),
            'total_liabilities' => $balances->filter(fn (float $amount, string $code) => $code[0] !== '1')->sum(),
        ];
    }

    /**
     * @return array{income: Collection, expenses: Collection, total_income: float, total_expense: float, profit: float}
     */
    public static function profitAndLoss(Carbon $month): array
    {
        $movements = static::movements($month->copy()->startOfMonth(), $month->copy()->endOfMonth());

        $lines = static::accounts()
            ->filter(fn (object $account) => in_array($account->acc_code[0], ['4', '5'], true) && ! $account->Header || ($movements[$account->acc_code] ?? 0) != 0)
            ->filter(fn (object $account) => in_array($account->acc_code[0], ['4', '5'], true))
            ->map(fn (object $account) => [
                'code' => $account->acc_code,
                'label' => trim($account->acc_desc),
                'amount' => ($movements[$account->acc_code] ?? 0) * ($account->acc_code[0] === '4' ? -1 : 1),
                'section' => static::expenseSection($account->acc_code),
            ]);

        $income = $lines->filter(fn (array $line) => $line['code'][0] === '4')->values();
        $expenses = $lines->filter(fn (array $line) => $line['code'][0] === '5');

        return [
            'income' => $income,
            'expenses' => $expenses->groupBy('section'),
            'total_income' => $income->sum('amount'),
            'total_expense' => $expenses->sum('amount'),
            'profit' => $income->sum('amount') - $expenses->sum('amount'),
        ];
    }

    /**
     * Pendapatan, beban, dan SHU untuk rentang tanggal mana pun (mis. awal tahun sampai bulan terpilih).
     *
     * @return array{income: float, expense: float, profit: float}
     */
    public static function profitBetween(Carbon $from, Carbon $until): array
    {
        $totals = DB::table('tblgl_jnl')
            ->whereBetween('jnl_date', [$from->copy()->startOfDay()->toDateTimeString(), $until->copy()->endOfDay()->toDateTimeString()])
            ->where(fn ($query) => $query->where('acc_code', 'like', '4%')->orWhere('acc_code', 'like', '5%'))
            ->groupByRaw('substr(acc_code, 1, 1)')
            ->selectRaw('substr(acc_code, 1, 1) as class, sum(dbamt) - sum(cramt) as movement')
            ->pluck('movement', 'class');
        $income = -(float) ($totals['4'] ?? 0);
        $expense = (float) ($totals['5'] ?? 0);

        return ['income' => $income, 'expense' => $expense, 'profit' => $income - $expense];
    }

    /**
     * SHU tiap bulan (pendapatan dikurangi beban) dalam satu query, untuk tren di dashboard pimpinan.
     *
     * @return array<string, float> kunci 'Y-m'
     */
    public static function monthlyProfit(Carbon $from, Carbon $until): array
    {
        return DB::table('tblgl_jnl')
            ->whereBetween('jnl_date', [$from->copy()->startOfMonth()->toDateTimeString(), $until->copy()->endOfMonth()->toDateTimeString()])
            ->where(fn ($query) => $query->where('acc_code', 'like', '4%')->orWhere('acc_code', 'like', '5%'))
            ->groupByRaw('substr(jnl_date, 1, 7)')
            ->selectRaw('substr(jnl_date, 1, 7) as month, sum(cramt) - sum(dbamt) as profit')
            ->pluck('profit', 'month')
            ->map(fn ($profit) => (float) $profit)
            ->all();
    }

    /**
     * Arus kas disusun dari lawan perkiraan kas/bank, jadi saldo awal + kenaikan selalu sama dengan saldo akhir.
     *
     * @return array{opening: Collection, closing: Collection, receipts: Collection, payments: Collection, total_receipts: float, total_payments: float}
     */
    public static function cashFlow(Carbon $month): array
    {
        $cashAccounts = static::cashAccounts();
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();

        $flows = DB::table('tblgl_jnl')
            ->whereBetween('jnl_date', [$start->toDateTimeString(), $end->toDateTimeString()])
            ->get(['jnl_no', 'jnl_type', 'jnl_date', 'acc_code', 'dbamt', 'cramt'])
            ->groupBy(fn (object $line) => "{$line->jnl_type}|{$line->jnl_no}|{$line->jnl_date}")
            ->filter(fn (Collection $lines) => $lines->contains(fn (object $line) => $cashAccounts->has($line->acc_code)))
            ->flatten(1)
            ->reject(fn (object $line) => $cashAccounts->has($line->acc_code));

        $summarize = fn (string $column): Collection => $flows
            ->filter(fn (object $line) => $line->{$column} != 0)
            ->groupBy('acc_code')
            ->map(fn (Collection $lines, string $code) => [
                'code' => $code,
                'label' => trim(static::accounts()[$code]->acc_desc ?? $code),
                'amount' => (float) $lines->sum($column),
                'section' => static::cashSection($code, $column === 'cramt'),
            ])
            ->sortBy('code')
            ->groupBy('section')
            ->sortKeys();

        $receipts = $summarize('cramt');
        $payments = $summarize('dbamt');

        return [
            'opening' => static::cashBalances($start->copy()->subSecond()),
            'closing' => static::cashBalances($end),
            'receipts' => $receipts,
            'payments' => $payments,
            'total_receipts' => $receipts->flatten(1)->sum('amount'),
            'total_payments' => $payments->flatten(1)->sum('amount'),
        ];
    }

    /**
     * Ringkasan arus kas tiap bulan dalam setahun, kolomnya mengikuti laporan arus kas lama (termasuk angsuran pinjaman LPDB).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function monthlyCashSummary(int $year, Carbon $until): Collection
    {
        $start = Carbon::create($year, 1, 1);
        $cashAccounts = static::cashAccounts();
        $movementsBefore = static::movements(null, $start->copy()->subSecond());
        $balances = $cashAccounts->map(fn (object $account, string $code) => (float) $account->begBal + ($movementsBefore[$code] ?? 0))->all();

        $linesByMonth = DB::table('tblgl_jnl')
            ->whereBetween('jnl_date', [$start->toDateTimeString(), $start->copy()->endOfYear()->toDateTimeString()])
            ->whereNotNull('acc_code')
            ->groupByRaw('substr(jnl_date, 6, 2), acc_code, jnl_type')
            ->selectRaw('substr(jnl_date, 6, 2) as month, acc_code, jnl_type, sum(dbamt) as debit, sum(cramt) as credit')
            ->get()
            ->each(function (object $line) {
                $line->acc_code = trim($line->acc_code);
                $line->jnl_type = strtoupper(trim((string) $line->jnl_type));
            })
            ->groupBy(fn (object $line) => (int) $line->month);

        return collect(range(1, 12))
            ->map(fn (int $month) => Carbon::create($year, $month))
            ->filter(fn (Carbon $month) => $month->lte($until))
            ->map(function (Carbon $month) use ($linesByMonth, $cashAccounts, &$balances) {
                $lines = $linesByMonth->get($month->month, collect());
                $sum = fn (string $side, callable $filter): float => (float) $lines->filter($filter)->sum($side);
                $isExpense = fn (object $line, string $keyword): bool => $line->acc_code[0] === '5' && str_contains(strtolower(static::accounts()[$line->acc_code]->acc_desc ?? ''), $keyword);

                foreach ($cashAccounts->keys() as $code) {
                    $balances[$code] += $sum('debit', fn (object $line) => $line->acc_code === $code) - $sum('credit', fn (object $line) => $line->acc_code === $code);
                }

                $row = [
                    'month' => $month,
                    'cash' => $balances['1-1111'] ?? 0,
                    'bank' => collect($balances)->except('1-1111')->sum(),
                    'principal' => $sum('credit', fn (object $line) => $line->acc_code === '1-1116' && $line->jnl_type === 'AGS'),
                    'savings_in' => $sum('credit', fn (object $line) => in_array($line->acc_code, self::SAVINGS_ACCOUNTS, true) && $line->jnl_type === 'SIM'),
                    'loans_received' => $sum('credit', fn (object $line) => static::isLongTermDebt($line->acc_code)),
                    'income' => $sum('credit', fn (object $line) => $line->acc_code[0] === '4') - $sum('debit', fn (object $line) => $line->acc_code[0] === '4'),
                    'disbursed' => $sum('debit', fn (object $line) => $line->acc_code === '1-1116' && $line->jnl_type === 'PJM'),
                    'withdrawals' => $sum('debit', fn (object $line) => in_array($line->acc_code, self::SAVINGS_ACCOUNTS, true) && $line->jnl_type === 'TRK'),
                    'debt_principal' => $sum('debit', fn (object $line) => static::isLongTermDebt($line->acc_code)),
                    'debt_interest' => $sum('debit', fn (object $line) => $isExpense($line, 'bunga pinjaman')) - $sum('credit', fn (object $line) => $isExpense($line, 'bunga pinjaman')),
                    'savings_interest' => $sum('debit', fn (object $line) => $isExpense($line, 'bunga simpanan')) - $sum('credit', fn (object $line) => $isExpense($line, 'bunga simpanan')),
                    'expenses' => $sum('debit', fn (object $line) => $line->acc_code[0] === '5') - $sum('credit', fn (object $line) => $line->acc_code[0] === '5'),
                ];

                return $row + [
                    'principal_and_income' => $row['principal'] + $row['income'],
                    'total_in' => $row['principal'] + $row['income'] + $row['savings_in'] + $row['loans_received'],
                    'debt_service' => $row['debt_principal'] + $row['debt_interest'],
                    'operating' => $row['expenses'] - $row['debt_interest'] - $row['savings_interest'],
                    'total_out' => $row['disbursed'] + $row['withdrawals'] + $row['debt_principal'] + $row['expenses'],
                    'profit' => $row['income'] - $row['expenses'],
                    'income_after_interest' => $row['income'] - $row['debt_interest'],
                    'surplus' => $row['principal'] + $row['income'] - $row['debt_principal'] - $row['debt_interest'],
                ];
            })
            ->values();
    }

    /**
     * Hutang jangka panjang (pinjaman dari LPDB, bank, kendaraan) tanpa simpanan berjangka.
     */
    private static function isLongTermDebt(string $code): bool
    {
        return str_starts_with($code, '2-2') && ! in_array($code, self::SAVINGS_ACCOUNTS, true) && static::balanceSection($code) === 'KEWAJIBAN JANGKA PANJANG';
    }

    /**
     * Kas (1-1111) dan semua rekening bank.
     */
    public static function cashAccounts(): Collection
    {
        return static::accounts()->filter(fn (object $account) => $account->acc_code === '1-1111' || ($account->LogBank && str_starts_with($account->acc_code, '1-1')));
    }

    private static function cashBalances(Carbon $until): Collection
    {
        $movements = static::movements(null, $until);

        return static::cashAccounts()->map(fn (object $account) => [
            'label' => $account->acc_desc,
            'amount' => (float) $account->begBal + ($movements[$account->acc_code] ?? 0),
        ])->values();
    }

    /**
     * Debet dikurangi kredit per perkiraan.
     *
     * @return array<string, float>
     */
    private static function movements(?Carbon $from, Carbon $until): array
    {
        return DB::table('tblgl_jnl')
            ->when($from, fn ($query) => $query->where('jnl_date', '>=', $from->toDateTimeString()))
            ->where('jnl_date', '<=', $until->toDateTimeString())
            ->whereNotNull('acc_code')
            ->groupBy('acc_code')
            ->selectRaw('acc_code, sum(dbamt) - sum(cramt) as mutasi')
            ->pluck('mutasi', 'acc_code')
            ->map(fn ($value) => (float) $value)
            ->all();
    }

    /**
     * @param  array<string, float>  $movements
     */
    private static function profit(array $movements): float
    {
        return -collect($movements)->filter(fn (float $amount, string $code) => in_array($code[0], ['4', '5'], true))->sum();
    }

    private static function balanceSection(string $code): string
    {
        $group = static::accounts()[$code]->GroupRpt ?? null;
        $allowed = match ($code[0]) {
            '1' => ['AKTIVA LANCAR', 'AKTIVA TETAP'],
            default => ['KEWAJIBAN LANCAR', 'KEWAJIBAN JANGKA PANJANG', 'EKUITAS'],
        };

        if (in_array($group, $allowed, true)) {
            return $group;
        }

        return match (true) {
            $code[0] === '1' => str_starts_with($code, '1-2') ? 'AKTIVA TETAP' : 'AKTIVA LANCAR',
            $code[0] === '2' => str_starts_with($code, '2-2') ? 'KEWAJIBAN JANGKA PANJANG' : 'KEWAJIBAN LANCAR',
            default => 'EKUITAS',
        };
    }

    private static function expenseSection(string $code): string
    {
        $group = static::accounts()[$code]->GroupRpt ?? null;

        return $group && str_starts_with($group, 'BEBAN') ? $group : (str_starts_with($code, '5-1') ? 'BEBAN USAHA' : 'BEBAN LAINNYA');
    }

    private static function cashSection(string $code, bool $isReceipt): string
    {
        return match (true) {
            $code === '1-1116' => $isReceipt ? '1. Penerimaan Pokok Pinjaman' : '1. Penyaluran Pinjaman',
            $code[0] === '4' => '2. Pendapatan',
            $code[0] === '5' => '2. Beban',
            in_array($code, self::SAVINGS_ACCOUNTS, true) => $isReceipt ? '3. Penerimaan Simpanan' : '3. Penarikan Simpanan',
            default => $isReceipt ? '4. Penerimaan Lainnya' : '4. Pengeluaran Lainnya',
        };
    }
}
