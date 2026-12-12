<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cabang yang sedang dibuka: database yang dipakai, identitas untuk kop laporan, dan awalan nomor transaksi.
 * Daftar cabang ada di config/cabang.php.
 */
class Branch
{
    /**
     * Pilihan khusus pimpinan: melihat gabungan semua cabang (dashboard pimpinan, laporan keuangan, pengguna).
     */
    public const CONSOLIDATED = 'KONSOLIDASI';

    /**
     * @return array<string, array{nama: string, database?: string, connection?: string}>
     */
    public static function all(): array
    {
        return config('cabang.daftar', []);
    }

    public static function exists(?string $code): bool
    {
        return $code !== null && array_key_exists($code, static::all());
    }

    /**
     * Pakai database cabang ini untuk semua query berikutnya.
     */
    public static function use(string $code): void
    {
        DB::setDefaultConnection(static::connection($code));
        app()->instance('cabang.aktif', $code);
    }

    /**
     * Pimpinan sedang memilih Konsolidasi. Database bawaan tetap cabang akunnya, untuk membaca akun dan session.
     */
    public static function isConsolidated(): bool
    {
        return app()->bound('cabang.konsolidasi') && app('cabang.konsolidasi');
    }

    public static function setConsolidated(bool $isConsolidated): void
    {
        app()->instance('cabang.konsolidasi', $isConsolidated);
    }

    /**
     * Nama yang tampil di header dan sidebar.
     */
    public static function label(): string
    {
        return static::isConsolidated() ? 'KONSOLIDASI · SEMUA CABANG' : static::current()['name'];
    }

    /**
     * Kode cabang yang sedang dibuka, atau null kalau belum login.
     */
    public static function active(): ?string
    {
        return app()->bound('cabang.aktif') ? app('cabang.aktif') : null;
    }

    /**
     * Jalankan sesuatu di database cabang lain, lalu kembali ke cabang semula.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $callback
     * @return TResult
     */
    public static function run(string $code, callable $callback): mixed
    {
        [$connection, $active] = [DB::getDefaultConnection(), static::active()];
        static::use($code);

        try {
            return $callback();
        } finally {
            DB::setDefaultConnection($connection);
            app()->instance('cabang.aktif', $active);
        }
    }

    /**
     * Jalankan sesuatu di setiap cabang (urutan laporan pimpinan). Cabang yang databasenya tidak bisa dibuka berisi null.
     *
     * @template TResult
     *
     * @param  callable(string): TResult  $callback
     * @return Collection<string, TResult|null>
     */
    public static function each(callable $callback): Collection
    {
        $order = collect(config('cabang.urutan_laporan', []))->intersect(array_keys(static::all()));

        return $order->merge(array_keys(static::all()))
            ->unique()
            ->values()
            ->mapWithKeys(fn (string $code) => [$code => rescue(fn () => static::run($code, fn () => $callback($code)))]);
    }

    public static function name(string $code): string
    {
        return static::all()[$code]['nama'] ?? $code;
    }

    /**
     * Nama koneksi database cabang. Koneksinya dibuat dari koneksi dasar dengan nama database cabang.
     */
    public static function connection(string $code): string
    {
        $branch = static::all()[$code];

        if (isset($branch['connection'])) {
            return $branch['connection'];
        }

        $name = 'cabang_'.strtolower($code);

        if (! config()->has("database.connections.{$name}")) {
            $base = config('database.connections.'.config('cabang.koneksi_dasar'));
            config()->set("database.connections.{$name}", ['database' => $branch['database']] + $base);
        }

        return $name;
    }

    /**
     * @return array{code: string, name: string, address: string, phone: string}
     */
    public static function current(): array
    {
        $active = static::active();

        return once(function () use ($active) {
            // Database cabang MGT berisi daftar semua cabang, jadi dicari sesuai kode cabang yang aktif
            $branch = ($active ? DB::table('mcabang')->where('Cabang', $active)->first() : null) ?? DB::table('mcabang')->first();

            return [
                'code' => $active ?? $branch->Cabang ?? 'RFS',
                'name' => $branch->NAMACAB ?? 'KSA '.strtoupper(static::all()[$active]['nama'] ?? 'TAMAN RAFFLESIA'),
                'address' => $branch->Alamat ?? '',
                'phone' => $branch->telp ?? '',
            ];
        });
    }

    public static function code(): string
    {
        return static::current()['code'];
    }
}
