<?php

namespace App\Http\Controllers;

use App\Support\Format;
use App\Support\Navigation;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PencarianController extends Controller
{
    /**
     * Pencarian di bar atas: anggota, pinjaman, lalu menu.
     */
    public function index(Request $request): JsonResponse
    {
        $keyword = $request->string('q')->trim()->value();

        if (mb_strlen($keyword) < 2) {
            return response()->json([]);
        }

        $menus = collect(Navigation::modules())
            ->flatMap(fn (array $module) => collect($module['items'])->map(fn (array $item) => [
                'group' => 'Menu',
                'label' => $item['label'],
                'detail' => $item['hint'],
                'url' => $item['url'],
                'text' => mb_strtolower($item['label'].' '.$item['hint'].' '.($item['keywords'] ?? '')),
            ]))
            ->filter(fn (array $item) => str_contains($item['text'], mb_strtolower($keyword)))
            ->take(5)
            ->map(fn (array $item) => Arr::except($item, 'text'))
            ->values();

        return response()->json($this->memberResults($keyword)->concat($this->loanResults($keyword))->concat($menus));
    }

    /**
     * Pilihan anggota untuk form transaksi.
     */
    public function members(Request $request): JsonResponse
    {
        return response()->json(
            $this->findMembers($request->string('q')->trim()->value())
                ->get(['NoKTP as ktp', 'NmAnggota as name', 'AlamatTinggal as address', 'NoTelp as phone', 'Refrensi as reference', 'TglKeluar as left_at', 'loan_balance'])
                ->each(function (object $member) {
                    $member->url = route('anggota.show', $member->ktp);
                    $member->status = match (true) {
                        $member->left_at !== null => 'Sudah keluar',
                        $member->loan_balance > 0 => 'Sisa pinjaman Rp '.Format::money($member->loan_balance),
                        default => null,
                    };
                })
        );
    }

    private function memberResults(string $keyword): Collection
    {
        return $this->findMembers($keyword)->get(['NoKTP', 'NoAnggota', 'NmAnggota', 'AlamatTinggal'])->map(fn (object $member) => [
            'group' => 'Anggota',
            'label' => $member->NmAnggota,
            'detail' => collect([$member->NoAnggota, $member->AlamatTinggal])->filter()->implode(' · '),
            'url' => route('anggota.show', $member->NoKTP),
        ]);
    }

    private function loanResults(string $keyword): Collection
    {
        return DB::table('tpinjam')
            ->where(fn (Builder $query) => $query->where('NmPeminjam', 'like', "%{$keyword}%")->orWhere('NoPinjam', 'like', "%{$keyword}%"))
            ->orderByDesc('TglPinjam')
            ->limit(5)
            ->get(['NoPinjam', 'NmPeminjam', 'SisaP'])
            ->map(fn (object $loan) => [
                'group' => 'Pinjaman',
                'label' => "{$loan->NoPinjam} - {$loan->NmPeminjam}",
                'detail' => $loan->SisaP > 0 ? 'Sisa Rp '.Format::money($loan->SisaP) : 'Lunas',
                'url' => route('angsuran.show', $loan->NoPinjam),
            ]);
    }

    /**
     * Nama anggota banyak yang sama, jadi anggota aktif yang punya pinjaman berjalan ditaruh di atas.
     */
    private function findMembers(string $keyword): Builder
    {
        $loans = DB::table('tpinjam')->where('SisaP', '>', 0)->groupBy('NoKTP')->selectRaw('NoKTP as loan_ktp, sum(SisaP) as loan_balance');

        return DB::table('manggota')
            ->leftJoinSub($loans, 'loans', 'loan_ktp', '=', 'NoKTP')
            ->where(fn (Builder $query) => $query
                ->where('NmAnggota', 'like', "%{$keyword}%")
                ->orWhere('NoKTP', 'like', "%{$keyword}%")
                ->orWhereRaw("replace(NoKTP, '.', '') like ?", ["%{$keyword}%"])
                ->orWhere('NoAnggota', 'like', "%{$keyword}%"))
            ->orderByRaw('TglKeluar is not null')
            ->orderByRaw('loan_balance is null')
            ->orderBy('NmAnggota')
            ->limit(8);
    }
}
