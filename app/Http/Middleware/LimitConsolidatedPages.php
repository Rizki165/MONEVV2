<?php

namespace App\Http\Middleware;

use App\Support\Branch;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Saat Konsolidasi dipilih, hanya halaman yang memang menggabungkan semua cabang yang dibuka.
 * Halaman lain (anggota, pinjaman, dst.) butuh satu cabang, jadi pimpinan diminta memilih cabang dulu.
 */
class LimitConsolidatedPages
{
    private const CONSOLIDATED_ROUTES = ['dashboard', 'keuangan.*', 'pengguna.*', 'cabang.ganti', 'logout'];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Branch::isConsolidated() || Str::is(self::CONSOLIDATED_ROUTES, (string) $request->route()?->getName())) {
            return $next($request);
        }

        abort_unless($request->isMethodSafe() && ! $request->expectsJson(), 403, 'Pilih satu cabang di bagian atas untuk membuka halaman ini.');

        return redirect()->route('dashboard')->with('gagal', 'Halaman itu berisi data satu cabang. Pilih cabangnya di bagian atas, lalu buka lagi.');
    }
}
