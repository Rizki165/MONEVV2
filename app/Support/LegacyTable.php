<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel lama tidak memakai auto increment, jadi nomor berikutnya dihitung dari nomor terbesar.
 * Panggil di dalam transaksi supaya dua pengguna tidak mendapat nomor yang sama.
 */
class LegacyTable
{
    public static function nextId(string $table, string $column = 'Id'): int
    {
        return (int) DB::table($table)->lockForUpdate()->max($column) + 1;
    }

    /**
     * Skema tiap cabang sedikit berbeda, jadi kolom wajib yang hanya ada di sebagian cabang dilengkapi di sini.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $optional  kolom yang hanya diisi kalau ada di tabel
     */
    public static function insert(string $table, array $values, array $optional = []): void
    {
        $columns = Schema::getColumnListing($table);

        if (in_array('id', $columns, true) && ! array_key_exists('id', $values)) {
            $values['id'] = static::nextId($table, 'id');
        }

        DB::table($table)->insert($values + array_intersect_key($optional, array_flip($columns)));
    }

    /**
     * Nomor urut berikutnya untuk kode berawalan tetap, mis. RFS-02941 menjadi RFS-02942.
     *
     * @param  array<string, mixed>  $conditions
     */
    public static function nextCode(string $table, string $column, string $prefix, int $digits, array $conditions = []): string
    {
        $last = DB::table($table)
            ->where($conditions)
            ->where($column, 'like', $prefix.str_repeat('_', $digits))
            ->lockForUpdate()
            ->pluck($column)
            ->map(fn (string $code) => substr($code, strlen($prefix)))
            ->filter(fn (string $number) => ctype_digit($number))
            ->max();

        return $prefix.str_pad((string) ((int) $last + 1), $digits, '0', STR_PAD_LEFT);
    }
}
