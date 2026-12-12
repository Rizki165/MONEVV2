<?php

namespace Database\Seeders;

use App\Models\Pengguna;
use App\Support\Branch;
use App\Support\LegacyTable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Satu akun superadmin per cabang, disimpan di database cabang itu sendiri sehingga hanya bisa membuka cabang tersebut,
 * ditambah satu akun pimpinan (direksi) yang tersimpan di cabang pertama dan bisa melihat semua cabang.
 * Kalau akunnya sudah ada, kata sandi dan hak aksesnya dikembalikan ke nilai di bawah.
 */
class BranchAccountSeeder extends Seeder
{
    /**
     * Kode cabang => nama akun (mengikuti nama database: MGT ada di database ksp).
     */
    private const ACCOUNTS = ['RFS' => 'RFS', 'GWA' => 'GWA', 'MGT' => 'KSP', 'PTI' => 'PTI', 'LPDB' => 'LPDB'];

    public function run(): void
    {
        foreach (self::ACCOUNTS as $branch => $name) {
            $this->saveAccount($branch, 'superuser'.$name, $name.'123456', 'Superuser '.Branch::all()[$branch]['nama'], 'superadmin');
        }

        $this->saveAccount(array_key_first(Branch::all()), 'superuser', 'superuser', 'Pimpinan', Pengguna::EXECUTIVE);
    }

    private function saveAccount(string $branch, string $username, string $password, string $name, string $role): void
    {
        Branch::run($branch, function () use ($branch, $username, $password, $name, $role) {
            $values = [
                'password' => Hash::make($password),
                'real_name' => $name,
                'hak' => $role,
                'status' => '1',
                'tgl_update' => now(),
                'user_update' => 'sistem',
            ];

            DB::transaction(function () use ($username, $values) {
                if (DB::table('t_user')->where('username', $username)->exists()) {
                    DB::table('t_user')->where('username', $username)->update($values);
                } else {
                    DB::table('t_user')->insert(['id' => LegacyTable::nextId('t_user', 'id'), 'username' => $username] + $values);
                }
            });

            $this->command?->info("{$username} ({$role}) siap di cabang {$branch} (".DB::connection()->getDatabaseName().')');
        });
    }
}
