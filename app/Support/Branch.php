<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Identitas cabang untuk kop laporan dan awalan nomor transaksi.
 */
class Branch
{
    /**
     * @return array{code: string, name: string, address: string, phone: string}
     */
    public static function current(): array
    {
        return once(function () {
            $branch = DB::table('mcabang')->first();

            return [
                'code' => $branch->Cabang ?? 'RFS',
                'name' => $branch->NAMACAB ?? 'KSA TAMAN RAFFLESIA',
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
