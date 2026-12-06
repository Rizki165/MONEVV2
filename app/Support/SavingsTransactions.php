<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Setoran dan penarikan simpanan. Penarikan tidak boleh melebihi saldo jenis simpanannya.
 */
class SavingsTransactions
{
    /**
     * @return Collection<string, string> kode transaksi => nama
     */
    public static function types(): Collection
    {
        return DB::table('mkdtrans')->whereIn('KdTrans', ['S01', 'S02', 'S03', 'S04', 'T01', 'T02', 'T03', 'T04'])->orderBy('KdTrans')->pluck('NmTrans', 'KdTrans');
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(string $prefix = ''): array
    {
        return [
            $prefix.'tanggal' => ['required', 'date'],
            $prefix.'kode' => ['required', Rule::in(static::types()->keys())],
            $prefix.'jumlah' => ['required', 'integer', 'min:1', 'max:2000000000'],
            $prefix.'kasir' => ['required', 'string', Rule::exists('mcolector', 'Colector')],
        ];
    }

    /**
     * @param  list<array{tanggal: string, kode: string, jumlah: int|string, kasir: string}>  $rows
     */
    public static function record(string $account, array $rows): void
    {
        static::guardBalance($account, function () use ($account, $rows) {
            $id = LegacyTable::nextId('tsimpandt');

            foreach (array_values($rows) as $index => $row) {
                DB::table('tsimpandt')->insert(['Id' => $id + $index, 'Cabang' => Branch::code(), 'NoSimpan' => $account, 'Closed' => 0] + static::values($row));
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public static function values(array $row): array
    {
        $date = Carbon::parse($row['tanggal']);

        return [
            'TglTrans' => $date->toDateTimeString(),
            'JamSimp' => $date->format('H:i'),
            'KdTrans' => $row['kode'],
            'Jumlah' => $row['jumlah'],
            'Kasir' => $row['kasir'],
            'TglUpdate' => now()->toDateTimeString(),
            'UpdateBy' => auth()->user()?->username,
        ];
    }

    /**
     * Batalkan perubahan kalau membuat salah satu saldo simpanan menjadi minus.
     */
    public static function guardBalance(string $account, Closure $change): void
    {
        DB::transaction(function () use ($account, $change) {
            $before = Savings::balance($account);
            $change();
            $after = Savings::balance($account);

            foreach (Savings::TYPES as $type) {
                if ($after[$type['key']] < 0 && $after[$type['key']] < $before[$type['key']]) {
                    throw ValidationException::withMessages([
                        'transaksi' => "Saldo {$type['label']} tidak cukup. Saldo sekarang Rp ".Format::money($before[$type['key']]).'.',
                    ]);
                }
            }
        });
    }
}
