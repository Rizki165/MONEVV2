<?php

namespace App\Support;

use Illuminate\Support\Facades\Gate;

/**
 * Susunan modul dan menu, dipakai sidebar, tab modul, halaman modul, dan pencarian.
 * hint = penjelasan singkat di kotak menu, keywords = istilah lain (termasuk nama menu lama) yang bisa dicari.
 */
class Navigation
{
    /**
     * @return array<string, array{label: string, icon: string, description: string, items: list<array<string, mixed>>}>
     */
    public static function modules(): array
    {
        // Menu berbeda antara Konsolidasi dan satu cabang, dan antara hak akses
        $context = [Branch::isConsolidated(), auth()->id()];

        return once(function () {
            return static::build();
        });
    }

    private static function build(): array
    {
        $report = fn (string $label, string $slug, string $hint, string $icon = 'file-text'): array => ['label' => $label, 'icon' => $icon, 'hint' => $hint, 'route' => 'laporan.show', 'params' => ['laporan' => $slug]];

        $npl = ['label' => 'NPL', 'icon' => 'alert-circle', 'hint' => 'Kualitas pinjaman tiap kolektor (lancar sampai macet) dan rasio NPL', 'keywords' => 'non performing loan kwalitas kualitas kolektibilitas macet bermasalah', 'route' => 'keuangan.npl'];

        $modules = [
            'anggota' => ['label' => 'Anggota & Simpanan', 'icon' => 'users', 'description' => 'Data anggota, setoran, penarikan', 'items' => [
                ['label' => 'Daftar Anggota', 'icon' => 'users', 'hint' => 'Cari, tambah, atau ubah data anggota', 'route' => 'anggota.index', 'active' => 'anggota.*'],
                ['label' => 'Simpanan Anggota', 'icon' => 'landmark', 'hint' => 'Saldo, setoran, dan penarikan', 'keywords' => 'setor tarik tabungan', 'route' => 'simpanan.index', 'active' => 'simpanan.*'],
                ['label' => 'Rekening Anggota', 'icon' => 'book', 'hint' => 'Buka rekening simpanan baru', 'keywords' => 'buka rekening', 'route' => 'rekening.index', 'active' => 'rekening.*'],
            ]],
            'pinjaman' => ['label' => 'Pinjaman', 'icon' => 'wallet', 'description' => 'Tagihan, angsuran, pinjaman baru', 'items' => [
                ['label' => 'Tagihan Anggota', 'icon' => 'calendar', 'hint' => 'Siapa yang harus bayar minggu ini dan siapa yang terlambat', 'keywords' => 'jatuh tempo tunggakan terlambat whatsapp', 'route' => 'tagihan'],
                ['label' => 'Angsuran Anggota', 'icon' => 'receipt', 'hint' => 'Catat pembayaran angsuran', 'keywords' => 'bayar pembayaran cicilan', 'route' => 'angsuran.index', 'active' => 'angsuran.*'],
                ['label' => 'Pinjaman Anggota', 'icon' => 'wallet', 'hint' => 'Daftar pinjaman dan pinjaman baru', 'keywords' => 'kredit pencairan', 'route' => 'pinjaman.index', 'active' => 'pinjaman.*'],
            ]],
            'pembukuan' => ['label' => 'Pembukuan', 'icon' => 'book', 'description' => 'Pengeluaran, jurnal, tutup bulan', 'items' => [
                ['label' => 'Pengeluaran Kas', 'icon' => 'wallet', 'hint' => 'Uang tunai yang keluar, mis. bensin atau konsumsi', 'keywords' => 'bukti kas keluar bkk biaya beban', 'route' => 'jurnal.index', 'params' => ['jenis' => 'kas-keluar']],
                ['label' => 'Pengeluaran Bank', 'icon' => 'landmark', 'hint' => 'Uang yang keluar dari rekening bank', 'keywords' => 'bukti bank keluar bbk transfer', 'route' => 'jurnal.index', 'params' => ['jenis' => 'bank-keluar']],
                ['label' => 'Jurnal Umum', 'icon' => 'file-text', 'hint' => 'Catatan lain, mis. koreksi atau penyusutan', 'route' => 'jurnal.index', 'params' => ['jenis' => 'jurnal-umum']],
                ['label' => 'Daftar Akun', 'icon' => 'database', 'hint' => 'Nama akun dan saldo awalnya', 'keywords' => 'buku perkiraan', 'route' => 'perkiraan.index', 'active' => 'perkiraan.*'],
                ['label' => 'Tutup Bulan', 'icon' => 'lock', 'hint' => 'Bukukan transaksi dan buat tagihan bulan depan', 'keywords' => 'posting re-open reopen buka update jta jatuh tempo', 'route' => 'posting.index', 'active' => 'posting.*', 'can' => 'admin'],
            ]],
            'laporan' => ['label' => 'Laporan', 'icon' => 'file-bar-chart', 'description' => 'Kartu anggota, simpanan, pinjaman, kolektor', 'items' => [
                ['label' => 'Kartu Angsuran Anggota', 'icon' => 'file-text', 'hint' => 'Riwayat dan jadwal angsuran satu pinjaman', 'route' => 'kartuangsuran'],
                ['label' => 'Pinjaman Belum Bayar', 'icon' => 'alert-circle', 'hint' => 'Daftar tunggakan untuk dicetak', 'keywords' => 'nunggak tunggakan', 'route' => 'pinjaman-belum-bayar'],
                ['label' => 'Anggota Perkumpulan', 'icon' => 'users', 'hint' => 'Cetak kartu keanggotaan', 'keywords' => 'kartu anggota', 'route' => 'kartu.index', 'params' => ['jenis' => 'perkumpulan']],
                ['label' => 'Kartu Simpanan', 'icon' => 'file-text', 'hint' => 'Cetak buku simpanan satu anggota', 'route' => 'kartu.index', 'params' => ['jenis' => 'simpanan']],
                $report('Saldo Simpanan Wajib', 'saldo-simpanan-wajib', 'Saldo simpanan wajib tiap anggota'),
                $report('Saldo Simpanan', 'saldo-simpanan', 'Saldo semua jenis simpanan'),
                ['label' => 'Rincian NPL', 'icon' => 'file-bar-chart', 'hint' => 'Tagihan harian per kolektor: target, realisasi, tagihan terlambat, pinjaman baru', 'keywords' => 'tutup buku laporan tagihan harian per kolektor realisasi harian bulanan perpanjangan', 'route' => 'laporan.tagihan-harian-kolektor'],
                $npl,
                $report('Tagihan Kolektor', 'tagihan-kolektor', 'Yang harus ditagih tiap kolektor'),
                $report('Angsuran Kolektor', 'angsuran-kolektor', 'Angsuran yang sudah diterima kolektor'),
                $report('Pinjaman Lunas', 'pinjaman-lunas', 'Pinjaman yang sudah selesai', 'check-circle'),
                $report('Pencairan Pinjaman', 'pencairan-pinjaman', 'Pinjaman yang dicairkan'),
                $report('Rekap Simpanan - Tarikan', 'rekap-simpanan', 'Total setoran dan penarikan', 'file-bar-chart'),
                $report('Rekap Target & Realisasi', 'target-realisasi', 'Target, realisasi, tunggakan, dan status bayar tiap pinjaman', 'trending-up'),
                $report('Rekap Kolektibilitas', 'kolektibilitas', 'Pinjaman lancar sampai macet', 'file-bar-chart'),
                $report('Rekap Anggota Masuk', 'anggota-masuk', 'Anggota yang baru bergabung', 'users'),
                $report('Rekap Anggota Keluar', 'anggota-keluar', 'Anggota yang berhenti', 'users'),
            ]],
            'laporan-keuangan' => ['label' => 'Laporan Keuangan', 'icon' => 'landmark', 'description' => 'Transaksi harian, arus kas, SHU, neraca', 'items' => [
                ['label' => 'Arus Kas', 'icon' => 'trending-up', 'hint' => 'Uang masuk dan keluar', 'route' => 'keuangan.arus-kas'],
                ['label' => 'Arus Kas Bulanan', 'icon' => 'calendar', 'hint' => 'Kas masuk, kas keluar, angsuran LPDB, dan SHU tiap bulan', 'keywords' => 'lpdb matriks tahunan selisih', 'route' => 'keuangan.arus-kas-bulanan'],
                ['label' => 'Transaksi Harian', 'icon' => 'receipt', 'hint' => 'Semua uang masuk dan keluar kas/bank per hari, dengan saldonya', 'keywords' => 'laporan harian rekening harian mutasi kas bank', 'route' => 'keuangan.harian'],
                ['label' => 'SHU', 'icon' => 'wallet', 'hint' => 'Pendapatan dikurangi beban, bisa dibandingkan dengan bulan lain', 'keywords' => 'laba rugi sisa hasil usaha komparasi perbandingan', 'route' => 'keuangan.shu'],
                ['label' => 'Neraca', 'icon' => 'landmark', 'hint' => 'Harta, utang, dan modal, bisa dibandingkan dengan bulan lain', 'keywords' => 'komparasi perbandingan', 'route' => 'keuangan.neraca'],
                ['label' => 'SHU Bulanan', 'icon' => 'calendar', 'hint' => 'SHU setiap bulan sejak Januari dalam satu tabel', 'keywords' => 'laba rugi tahun berjalan matriks tahunan', 'route' => 'keuangan.shu-bulanan'],
                ['label' => 'Neraca Bulanan', 'icon' => 'calendar', 'hint' => 'Posisi neraca setiap akhir bulan sejak Januari', 'keywords' => 'tahun berjalan matriks tahunan', 'route' => 'keuangan.neraca-bulanan'],
            ]],
            'pengaturan' => ['label' => 'Pengaturan', 'icon' => 'settings', 'description' => 'Pengguna, kolektor, dan kasir', 'items' => [
                ['label' => 'Pengguna', 'icon' => 'users', 'hint' => 'Tambah pengguna atau ganti kata sandi', 'keywords' => 'user management akun password kata sandi', 'route' => 'pengguna.index', 'active' => 'pengguna.*', 'can' => 'kelola-pengguna'],
                ['label' => 'Kolektor & Kasir', 'icon' => 'wallet', 'hint' => 'Nama yang muncul di pilihan Kolektor dan Kasir', 'keywords' => 'colector penagih petugas', 'route' => 'kolektor.index', 'active' => 'kolektor.*', 'can' => 'admin'],
            ]],
        ];

        // Konsolidasi: hanya laporan keuangan gabungan dan pengaturan akun
        if (Branch::isConsolidated()) {
            $modules = collect($modules)->only(['laporan-keuangan', 'pengaturan'])->all();
            // NPL semua cabang ikut ditampilkan di Konsolidasi
            $modules['laporan-keuangan']['items'][] = $npl;
        }

        return collect($modules)
            ->map(function (array $module) {
                $module['items'] = collect($module['items'])
                    ->reject(fn (array $item) => isset($item['can']) && Gate::denies($item['can']))
                    ->map(fn (array $item) => $item + [
                        'url' => route($item['route'], $item['params'] ?? []),
                        'is_active' => static::isActive($item),
                    ])
                    ->values()
                    ->all();

                return $module;
            })
            ->filter(fn (array $module) => $module['items'] !== [])
            ->all();
    }

    private static function isActive(array $item): bool
    {
        if (! isset($item['params'])) {
            return request()->routeIs($item['active'] ?? $item['route']);
        }

        return request()->routeIs(str($item['route'])->before('.')->append('.*')->value())
            && collect($item['params'])->every(fn (string $value, string $name) => request()->route($name) === $value);
    }
}
