<?php

use App\Http\Controllers\AnggotaController;
use App\Http\Controllers\AngsuranController;
use App\Http\Controllers\CabangController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\JurnalController;
use App\Http\Controllers\KartuController;
use App\Http\Controllers\KolektorController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\LaporanKeuanganController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\ModulController;
use App\Http\Controllers\NplController;
use App\Http\Controllers\PencarianController;
use App\Http\Controllers\PenggunaController;
use App\Http\Controllers\PerjanjianController;
use App\Http\Controllers\PerkiraanController;
use App\Http\Controllers\PinjamanController;
use App\Http\Controllers\PostingController;
use App\Http\Controllers\RekeningController;
use App\Http\Controllers\SimpananController;
use App\Http\Controllers\TagihanController;
use App\Http\Controllers\TagihanHarianKolektorController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('dashboard');
});

Route::middleware('guest')->controller(LoginController::class)->group(function () {
    Route::get('/login', 'create')->name('login');
    Route::post('/login', 'store')->middleware('throttle:10,1')->name('login.store');
    Route::post('/login/pengguna-pertama', 'storeFirstUser')->name('login.first-user');
});

// Semua halaman selain login wajib login dulu
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::post('/cabang', CabangController::class)->middleware('can:semua-cabang')->name('cabang.ganti');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::view('/simulasi-pinjaman', 'simulasipinjaman.index')->name('simulasi-pinjaman');
    Route::get('/modul/{modul}', ModulController::class)->name('modul.show');
    Route::get('/cari', [PencarianController::class, 'index'])->name('cari');
    Route::get('/cari/anggota', [PencarianController::class, 'members'])->name('cari.anggota');

    // Data master
    Route::resource('anggota', AnggotaController::class)->parameters(['anggota' => 'anggota']);
    Route::get('/anggota/{anggota}/foto', [AnggotaController::class, 'photo'])->name('anggota.foto');
    Route::get('/anggota/{anggota}/bukti/{tanggal}', [AnggotaController::class, 'receipt'])->name('anggota.bukti');
    Route::resource('perkiraan', PerkiraanController::class)->except('show')->parameters(['perkiraan' => 'perkiraan']);

    // Data transaksi
    Route::resource('rekening', RekeningController::class)->only(['index', 'create', 'store', 'destroy'])->parameters(['rekening' => 'rekening']);
    Route::resource('simpanan', SimpananController::class)->only(['index', 'show'])->parameters(['simpanan' => 'simpanan']);
    Route::post('/simpanan/{simpanan}/transaksi', [SimpananController::class, 'store'])->name('simpanan.transaksi.store');
    Route::put('/simpanan/transaksi/{transaksi}', [SimpananController::class, 'update'])->name('simpanan.transaksi.update');
    Route::delete('/simpanan/transaksi/{transaksi}', [SimpananController::class, 'destroy'])->name('simpanan.transaksi.destroy');
    Route::resource('pinjaman', PinjamanController::class)->except('show')->parameters(['pinjaman' => 'pinjaman']);

    Route::get('/tagihan', TagihanController::class)->name('tagihan');
    Route::controller(AngsuranController::class)->name('angsuran.')->group(function () {
        Route::get('/angsuran', 'index')->name('index');
        Route::get('/angsuran/{pinjaman}', 'show')->name('show');
        Route::post('/angsuran/{pinjaman}', 'store')->name('store');
        Route::put('/angsuran/pembayaran/{angsuran}', 'update')->name('update');
        Route::delete('/angsuran/pembayaran/{angsuran}', 'destroy')->name('destroy');
    });

    // Surat perjanjian pinjaman (PK) dibuat admin cabang, bukan direksi
    Route::prefix('perjanjian-pinjaman')->middleware('can:input')->name('perjanjian.')->controller(PerjanjianController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/pratinjau', 'preview')->name('pratinjau');
        Route::post('/unduh', 'download')->name('unduh');
        Route::post('/cetak', 'print')->name('cetak');
    });

    // Data keuangan
    Route::prefix('keuangan/{jenis}')->whereIn('jenis', ['jurnal-umum', 'kas-keluar', 'bank-keluar'])->name('jurnal.')->controller(JurnalController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/tambah', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{nomor}/ubah', 'edit')->name('edit');
        Route::put('/{nomor}', 'update')->name('update');
        Route::delete('/{nomor}', 'destroy')->name('destroy');
    });

    // Laporan
    Route::get('/kartuangsuran', [KartuController::class, 'installments'])->name('kartuangsuran');
    Route::view('/laporan/pinjaman-belum-bayar', 'pinjamanbelumbayar.index')->name('pinjaman-belum-bayar');
    Route::get('/kartu/{jenis}', [KartuController::class, 'index'])->whereIn('jenis', ['perkumpulan', 'simpanan'])->name('kartu.index');
    Route::get('/kartu/perkumpulan/{anggota}', [KartuController::class, 'membership'])->name('kartu.perkumpulan');
    Route::get('/laporan/tagihan-harian-kolektor', TagihanHarianKolektorController::class)->name('laporan.tagihan-harian-kolektor');
    Route::get('/laporan/{laporan}', LaporanController::class)->name('laporan.show');

    Route::prefix('laporan-keuangan')->name('keuangan.')->controller(LaporanKeuanganController::class)->group(function () {
        Route::get('/arus-kas', 'cashFlow')->name('arus-kas');
        Route::get('/arus-kas-bulanan', 'monthlyCashFlow')->name('arus-kas-bulanan');
        Route::get('/transaksi-harian', 'dailyTransactions')->name('harian');
        Route::get('/shu', 'profitAndLoss')->name('shu');
        Route::get('/neraca', 'balanceSheet')->name('neraca');
        Route::get('/shu-bulanan', 'monthlyProfitAndLoss')->name('shu-bulanan');
        Route::get('/neraca-bulanan', 'monthlyBalanceSheet')->name('neraca-bulanan');
    });
    Route::get('/laporan-keuangan/npl', NplController::class)->name('keuangan.npl');

    // Akun diatur admin cabang atau pimpinan
    Route::resource('pengguna', PenggunaController::class)->except(['show', 'destroy'])->parameters(['pengguna' => 'pengguna'])->middleware('can:kelola-pengguna');

    // Posting dan data kolektor khusus admin
    Route::middleware('can:admin')->group(function () {
        Route::get('/tutup-bulan', [PostingController::class, 'index'])->name('posting.index');
        Route::post('/tutup-bulan', [PostingController::class, 'close'])->name('posting.close');
        Route::post('/tutup-bulan/tagihan', [PostingController::class, 'storeDueDates'])->name('posting.due-dates');

        Route::prefix('posting/{aksi}/{jenis}')->whereIn('aksi', ['posting', 'buka'])->whereIn('jenis', ['pinjaman', 'angsuran', 'simpanan'])->name('posting.')->controller(PostingController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/', 'store')->name('store');
        });

        Route::resource('kolektor', KolektorController::class)->except('show')->parameters(['kolektor' => 'kolektor']);
    });
});
