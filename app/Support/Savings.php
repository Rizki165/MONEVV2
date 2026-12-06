<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Saldo simpanan = setoran (S01-S04) dikurangi penarikan (T01-T04).
 */
class Savings
{
    public const TYPES = [
        '01' => ['key' => 'pokok', 'label' => 'Simpanan Pokok'],
        '02' => ['key' => 'wajib', 'label' => 'Simpanan Wajib'],
        '03' => ['key' => 'sukarela', 'label' => 'Simpanan Sukarela'],
        '04' => ['key' => 'berjangka', 'label' => 'Simpanan Berjangka'],
    ];

    /**
     * Setoran, tarikan, dan saldo tiap jenis simpanan per rekening.
     */
    public static function perAccount(?Carbon $from = null, ?Carbon $until = null): Builder
    {
        $query = DB::table('tsimpandt')
            ->select('NoSimpan')
            ->when($from, fn (Builder $query) => $query->where('TglTrans', '>=', $from->copy()->startOfDay()->toDateTimeString()))
            ->when($until, fn (Builder $query) => $query->where('TglTrans', '<=', $until->copy()->endOfDay()->toDateTimeString()))
            ->groupBy('NoSimpan');

        $deposits = [];
        $withdrawals = [];

        foreach (self::TYPES as $code => $type) {
            $deposit = "sum(case when KdTrans = 'S{$code}' then Jumlah else 0 end)";
            $withdrawal = "sum(case when KdTrans = 'T{$code}' then Jumlah else 0 end)";

            $query->selectRaw("{$deposit} as setor_{$type['key']}")
                ->selectRaw("{$withdrawal} as tarik_{$type['key']}")
                ->selectRaw("{$deposit} - {$withdrawal} as {$type['key']}");

            $deposits[] = $deposit;
            $withdrawals[] = $withdrawal;
        }

        return $query
            ->selectRaw(implode(' + ', $deposits).' as total_setor')
            ->selectRaw(implode(' + ', $withdrawals).' as total_tarik')
            ->selectRaw(implode(' + ', $deposits).' - ('.implode(' + ', $withdrawals).') as saldo');
    }

    /**
     * @return array{pokok: float, wajib: float, sukarela: float, berjangka: float, saldo: float}
     */
    public static function balance(string $account): array
    {
        $row = (array) static::perAccount()->where('NoSimpan', $account)->first();

        return collect(['pokok', 'wajib', 'sukarela', 'berjangka', 'saldo'])
            ->mapWithKeys(fn (string $key) => [$key => (float) ($row[$key] ?? 0)])
            ->all();
    }

    /**
     * Rekening anggota yang paling akhir dipakai, untuk setoran yang dibayar bersama angsuran.
     */
    public static function mainAccount(string $ktp): ?string
    {
        return DB::table('tsimpanhd as h')
            ->leftJoin('tsimpandt as d', 'd.NoSimpan', '=', 'h.NoSimpan')
            ->where('h.NoKTP', $ktp)
            ->whereNull('h.TglKeluar')
            ->groupBy('h.NoSimpan')
            ->orderByRaw('max(d.TglTrans) desc')
            ->value('h.NoSimpan');
    }

    /**
     * Simpanan wajib yang biasa disetor anggota, atau 0 kalau bulan ini sudah setor atau sudah lama berhenti menyetor.
     */
    public static function usualDeposit(string $account): int
    {
        $last = DB::table('tsimpandt')->where('NoSimpan', $account)->where('KdTrans', 'S02')->orderByDesc('TglTrans')->first(['TglTrans', 'Jumlah']);
        $isUsual = $last && Carbon::parse($last->TglTrans)->between(today()->subMonths(3)->startOfMonth(), today()->startOfMonth()->subSecond());

        return $isUsual ? (int) $last->Jumlah : 0;
    }

    /**
     * Saldo seluruh rekening per nomor KTP.
     *
     * @return array<string, float>
     */
    public static function perMember(Carbon $until): array
    {
        return DB::table('tsimpanhd as h')
            ->joinSub(static::perAccount(until: $until), 's', 's.NoSimpan', '=', 'h.NoSimpan')
            ->groupBy('h.NoKTP')
            ->selectRaw('h.NoKTP as ktp, sum(s.saldo) as saldo')
            ->pluck('saldo', 'ktp')
            ->map(fn ($value) => (float) $value)
            ->all();
    }
}
