<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migrasi tabel lama memakai SQL khusus MySQL, jadi tes membuat kolom yang dibutuhkan saja di SQLite.
 */
trait CreatesLegacySchema
{
    protected function createLegacySchema(): void
    {
        $tables = [
            't_user' => ['id', 'username', 'password', 'real_name', 'hak', 'status', 'user_lastlogin', 'tgl_update', 'user_update'],
            'mcabang' => ['Cabang', 'NAMACAB', 'Alamat', 'telp'],
            'mcolector' => ['Colector', 'KetColector', 'Cabang', 'Aktif'],
            'mkdtrans' => ['KdTrans', 'NmTrans', 'NoCount'],
            'manggota' => ['Cabang', 'NoKTP', 'NoAnggota', 'NmAnggota', 'JnsKelamin', 'TmpLahir', 'TglLahir', 'StsKawin', 'Pekerjaan', 'AlamatKTP', 'NmAnggota2', 'Pekerjaan2', 'AlamatTinggal', 'NoTelp', 'Refrensi', 'TglGabung', 'TglKeluar', 'lat', 'long', 'foto'],
            'tsimpanhd' => ['NoSimpan', 'NoKTP', 'NmDebitur', 'TglBuka', 'TglKeluar'],
            'tsimpandt' => ['Id', 'Cabang', 'NoSimpan', 'TglTrans', 'JamSimp', 'KdTrans', 'Jumlah', 'Kasir', 'Closed', 'TglUpdate', 'UpdateBy'],
            'tpinjam' => ['Cabang', 'NoPinjam', 'NoKTP', 'NoKontrak', 'NmPeminjam', 'AlamatP', 'Telp', 'Penagih', 'Bunga', 'Persen_Denda', 'Toleransi_Denda', 'TglPinjam', 'MulaiAng', 'JenisPinjaman', 'Kategori', 'Tujuan', 'Jaminan', 'JmlPinjaman', 'JmlBunga', 'JmlAngsur', 'LamaAngsur', 'Admin', 'Survey', 'ByAdmin', 'ByProvisi', 'BySurvey', 'SisaP', 'AngsuranKe', 'TotalPokok', 'TotalBunga', 'TglLunas', 'posting'],
            'tangsur' => ['Id', 'Cabang', 'NoPinjam', 'AngsuranKe', 'TglJTA', 'TglBayar', 'TglAkByr', 'JamByr', 'AngsuranPokok', 'AngsuranBunga', 'Denda', 'SisaNow', 'Terima', 'CaraBayar', 'Closed', 'TglUpdate', 'UpdateBy'],
            'tblgl_acc' => ['acc_code', 'acc_desc', 'GroupRpt', 'begBal', 'LogBank', 'LogCaraBayar', 'Header'],
            'tblgl_jnl' => ['Id', 'Cabang', 'jnl_no', 'jnl_type', 'jnl_date', 'jnl_desc', 'acc_code', 'dbamt', 'cramt', 'TglUpdate'],
        ];
        $numeric = ['Bunga', 'Persen_Denda', 'Toleransi_Denda', 'id', 'Id', 'Aktif', 'Jumlah', 'Closed', 'JmlPinjaman', 'JmlBunga', 'JmlAngsur', 'LamaAngsur', 'Admin', 'Survey', 'ByAdmin', 'ByProvisi', 'BySurvey', 'SisaP', 'AngsuranKe', 'TotalPokok', 'TotalBunga', 'AngsuranPokok', 'AngsuranBunga', 'Denda', 'SisaNow', 'begBal', 'LogBank', 'LogCaraBayar', 'Header', 'dbamt', 'cramt'];

        foreach ($tables as $table => $columns) {
            Schema::create($table, function (Blueprint $blueprint) use ($columns, $numeric) {
                foreach ($columns as $column) {
                    in_array($column, $numeric, true) ? $blueprint->double($column)->nullable()->default(0) : $blueprint->string($column)->nullable();
                }
            });
        }

        DB::table('mcolector')->insert(['Colector' => 'Kantor', 'Aktif' => 1]);
        DB::table('mkdtrans')->insert([
            ['KdTrans' => 'S02', 'NmTrans' => 'Simpanan Wajib', 'NoCount' => '3-1112'],
            ['KdTrans' => 'S03', 'NmTrans' => 'Simpanan Sukarela', 'NoCount' => '2-1116'],
            ['KdTrans' => 'T02', 'NmTrans' => 'Penarikan Simpanan Wajib', 'NoCount' => '3-1112'],
        ]);
        DB::table('tblgl_acc')->insert(collect([
            ['1-1111', 'Kas', 'AKTIVA LANCAR', 1000000, 1],
            ['1-1116', 'Piutang', 'AKTIVA LANCAR', 0, 0],
            ['3-1112', 'Simpanan Wajib', 'EKUITAS', 1000000, 0],
            ['4-1111', 'Pendapatan Jasa Pinjaman', 'PENDAPATAN', 0, 0],
            ['5-2127', 'Beban Bensin', 'BEBAN ADMINISTRASI DAN UMUM', 0, 0],
        ])->map(fn (array $row) => array_combine(['acc_code', 'acc_desc', 'GroupRpt', 'begBal', 'LogCaraBayar'], $row))->all());
    }
}
