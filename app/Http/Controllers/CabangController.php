<?php

namespace App\Http\Controllers;

use App\Support\Branch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Akun pimpinan pindah ke cabang lain untuk melihat data dan laporannya.
 */
class CabangController extends Controller
{
    /**
     * Halaman daftar dan laporan dibuka lagi di cabang baru. Halaman satu data (mis. satu anggota) belum tentu ada di cabang lain, jadi ke dashboard.
     */
    private const PARAMETERS_KEPT = ['laporan', 'jenis', 'modul'];

    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'cabang' => ['required', Rule::in([Branch::CONSOLIDATED, ...array_keys(Branch::all())])],
            'ke' => ['nullable', Rule::in(['laporan'])],
        ]);
        $request->session()->put('cabang', $data['cabang']);
        $message = $data['cabang'] === Branch::CONSOLIDATED ? 'Sekarang melihat gabungan semua cabang.' : 'Sekarang melihat data cabang '.Branch::name($data['cabang']).'.';

        // Dari dashboard pimpinan: langsung ke daftar laporan cabang itu
        if (($data['ke'] ?? null) === 'laporan') {
            return redirect()->route('modul.show', 'laporan')->with('sukses', $message);
        }

        $previous = url()->previous();
        $route = rescue(fn () => Route::getRoutes()->match(Request::create($previous)), null, false);
        $canReopen = $route
            && $route->getName() !== 'login'
            && collect($route->parameterNames())->diff(self::PARAMETERS_KEPT)->isEmpty()
            // Saat ke Konsolidasi, hanya halaman gabungan yang dibuka lagi
            && ($data['cabang'] !== Branch::CONSOLIDATED || Str::is(['dashboard', 'keuangan.*', 'pengguna.index'], (string) $route->getName()));

        return ($canReopen ? redirect()->to($previous) : redirect()->route('dashboard'))->with('sukses', $message);
    }
}
