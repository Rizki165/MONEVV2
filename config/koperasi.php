<?php

/**
 * Data tetap koperasi yang dicetak di surat perjanjian pinjaman (PK).
 * Ketua dan alamatnya masih bisa diganti di halaman PK sebelum diunduh.
 */
return [

    'nama' => 'Koperasi Simpan Pinjam Sejahtera Abadi',

    'badan_hukum' => [
        'Badan Hukum No.4/BH/PRAKOP/XII/2005 TGL. 05 DES. 2005',
        'PAD No. 267/PAD/M.KUKM.2/XII/2016 TGL. 20 DES. 2016',
        'Izin Usaha Simpan Pinjam No. 321/SISP/Dep.1/II/2017',
    ],

    'kedudukan' => 'Ruko Mutiara Gading Timur Blok R1 No. 21 Kota Bekasi',

    'ketua' => [
        'nama' => 'SISWANTO, SE.',
        'nik' => '3275111801670001',
        'alamat' => [
            'Pondok Timur Indah II Jl. Flamboyan II Blok F.33,',
            'Kelurahan Mustikasari Kecamatan Tambun Selatan',
            'Kota bekasi',
        ],
    ],

    'rekening' => 'Bank BCA Acc. 8415169767 a.n Koperasi Simpan Pinjam Sejahtera Abadi',

    'tempat' => 'Bekasi',

    /*
     * Angka bawaan PK, sama dengan halaman Simulasi Pinjaman.
     */
    'pinjaman' => [
        'admin_persen' => 2,
        'survey_persen' => 0.5,
        'denda_persen' => 0.2,
        'simpanan_pokok' => 100000,
        'simpanan_wajib' => 50000,
        'pembulatan' => 1000,
        'tenggang_hari' => 2,
    ],

];
