<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun pimpinan hanya melihat data. Semua penyimpanan dan form tambah/ubah ditolak, kecuali mengatur akun dan pindah cabang.
 */
class EnsureCanInputData
{
    private const ALLOWED_ROUTES = ['logout', 'cabang.ganti', 'pengguna.*'];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || Gate::allows('input')) {
            return $next($request);
        }

        $route = (string) $request->route()?->getName();
        $isInput = ! $request->isMethodSafe() || Str::endsWith($route, ['.create', '.edit']);

        abort_if($isInput && ! Str::is(self::ALLOWED_ROUTES, $route), 403, 'Akun pimpinan hanya untuk melihat data dan laporan. Data dimasukkan oleh admin cabang.');

        return $next($request);
    }
}
