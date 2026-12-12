<?php

namespace App\Http\Middleware;

use App\Support\Branch;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pakai database cabang yang sedang dibuka. Harus jalan sebelum route model binding.
 *
 * Akun dibaca dulu dari database cabang tempat akun itu tersimpan (cabang_akun). Setelah itu baru pindah ke
 * cabang yang dibuka (cabang), yang hanya boleh berbeda untuk akun pimpinan. Pimpinan juga bisa memilih
 * Konsolidasi: database tetap cabang akunnya, dan halaman gabungan membaca semua cabang sendiri.
 */
class UseBranchDatabase
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();
        $accountBranch = $session->get('cabang_akun', $session->get('cabang'));
        $openedBranch = $session->get('cabang');

        if (Branch::exists($accountBranch)) {
            Branch::use($accountBranch);
            Auth::user();
        }

        $isExecutive = Gate::allows('semua-cabang');
        Branch::setConsolidated($openedBranch === Branch::CONSOLIDATED && $isExecutive);

        // Di Konsolidasi database tetap cabang akun; halaman gabungan membaca setiap cabang sendiri
        if (! Branch::isConsolidated() && $openedBranch !== $accountBranch) {
            if (Branch::exists($openedBranch) && $isExecutive) {
                Branch::use($openedBranch);
            } else {
                $session->put('cabang', $accountBranch);
            }
        }

        return $next($request);
    }
}
