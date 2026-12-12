<?php

/*
|--------------------------------------------------------------------------
| Cabang dan database-nya
|--------------------------------------------------------------------------
|
| Setiap cabang punya database sendiri dengan susunan tabel yang sama. Kunci array
| adalah kode cabang di kolom Cabang (tabel mcabang dan semua transaksi). Pengguna
| login ke cabang tempat akunnya berada, dan hanya bisa membuka data cabang itu.
| Koneksi memakai pengaturan DB_HOST, DB_USERNAME, dst. dari koneksi "dasar".
|
*/

return [

    // Koneksi yang juga menyimpan session, cache, dan antrean aplikasi
    'koneksi_dasar' => env('DB_CONNECTION', 'mysql'),

    'daftar' => [
        'RFS' => ['nama' => 'Taman Rafflesia', 'database' => env('DB_DATABASE_RFS', 'u734574376_rfs')],
        'GWA' => ['nama' => 'Royal Park', 'database' => env('DB_DATABASE_GWA', 'u734574376_gwa')],
        'MGT' => ['nama' => 'Mutiara Gading Timur', 'database' => env('DB_DATABASE_MGT', 'u734574376_ksp')],
        'PTI' => ['nama' => 'Pondok Timur Indah', 'database' => env('DB_DATABASE_PTI', 'u734574376_pti')],
        'LPDB' => ['nama' => 'LPDB', 'database' => env('DB_DATABASE_LPDB', 'u734574376_lpdb')],
    ],

    // Urutan kolom cabang di dashboard dan laporan gabungan pimpinan
    'urutan_laporan' => ['MGT', 'PTI', 'RFS', 'GWA', 'LPDB'],

];
