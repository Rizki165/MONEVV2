<?php

namespace App\Http\Controllers;

use App\Support\Billing;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Daftar kerja penagihan: siapa yang jatuh tempo, siapa yang terlambat, dan cara menghubunginya.
 */
class TagihanController extends Controller
{
    public function __invoke(Request $request): View
    {
        $bills = Billing::due(today());
        $collectors = $bills->pluck('Penagih')->map(fn (?string $name) => trim((string) $name))->filter()->unique()->sort()->values();
        $collector = $request->string('kolektor')->value();

        if ($collector !== '') {
            $bills = $bills->filter(fn (object $loan) => trim((string) $loan->Penagih) === $collector);
        }

        $groups = [
            'minggu-ini' => ['label' => '7 Hari ke Depan', 'rows' => $bills->whereBetween('days_left', [0, 7])],
            // Yang baru terlambat di atas, karena paling mudah ditagih
            'terlambat' => ['label' => 'Terlambat', 'rows' => $bills->where('days_left', '<', 0)->sortByDesc('due_date')],
            'nanti' => ['label' => 'Belum Waktunya', 'rows' => $bills->where('days_left', '>', 7)],
        ];
        $status = array_key_exists($request->string('status')->value(), $groups) ? $request->string('status')->value() : 'minggu-ini';

        return view('tagihan.index', [
            'groups' => $groups,
            'status' => $status,
            'rows' => $groups[$status]['rows']->values(),
            'collectors' => $collectors,
            'collector' => $collector,
            'staleSince' => Billing::staleSince(),
        ]);
    }
}
