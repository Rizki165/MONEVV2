@extends('layouts.app')

@section('title', 'Bukti Transaksi')

@php
    use App\Support\Format;
@endphp

@section('content')
<div class="mx-auto max-w-xl space-y-4">
    <div class="flex justify-end gap-2 print:hidden">
        <a href="{{ route('anggota.show', $member->NoKTP) }}" class="btn btn-secondary">Halaman Anggota</a>
        <button type="button" onclick="window.print()" class="btn btn-primary"><x-icon name="printer" class="size-4" /> Cetak</button>
    </div>

    <div class="card overflow-hidden print:border-0 print:shadow-none">
        <x-report-heading title="Bukti Transaksi" />

        <dl class="grid grid-cols-[110px_1fr] gap-y-1 px-5 py-4 text-sm">
            <dt class="text-slate-500">Tanggal</dt><dd class="font-medium text-slate-900">{{ Format::date($date) }}</dd>
            <dt class="text-slate-500">Nama</dt><dd class="font-medium text-slate-900">{{ $member->NmAnggota }}</dd>
            <dt class="text-slate-500">No. Anggota</dt><dd class="font-medium text-slate-900">{{ $member->NoAnggota }}</dd>
        </dl>

        <table class="w-full border-t border-slate-200 text-left text-sm tabular-nums">
            <tbody class="divide-y divide-slate-100 [&_td]:px-5 [&_td]:py-2.5">
                @foreach ($activities as $activity)
                <tr>
                    <td>
                        {{ $activity->label }}
                        @if ($activity->balance !== null)
                        <span class="block text-xs text-slate-500">Sisa pinjaman Rp {{ Format::money($activity->balance) }}</span>
                        @endif
                    </td>
                    <td class="text-right font-medium whitespace-nowrap text-slate-900">{{ $activity->is_withdrawal ? '−' : '' }} {{ Format::money($activity->amount) }}</td>
                </tr>
                @endforeach
            </tbody>
            <tfoot class="border-t border-slate-300 font-bold text-slate-900 [&_td]:px-5 [&_td]:pt-3 [&_tr:last-child_td]:pb-3">
                @if ($received > 0)
                <tr><td>Diterima dari anggota</td><td class="text-right whitespace-nowrap">Rp {{ Format::money($received) }}</td></tr>
                @endif
                @if ($withdrawn > 0)
                <tr><td>Dibayarkan ke anggota</td><td class="text-right whitespace-nowrap">Rp {{ Format::money($withdrawn) }}</td></tr>
                @endif
            </tfoot>
        </table>

        <div class="grid grid-cols-2 gap-6 border-t border-slate-100 px-5 pt-4 pb-5 text-center text-sm">
            <p>Anggota<span class="mt-16 block border-t border-slate-300 pt-1">{{ $member->NmAnggota }}</span></p>
            <p>Petugas<span class="mt-16 block border-t border-slate-300 pt-1">{{ $activities->pluck('cashier')->filter()->unique()->implode(', ') ?: ' ' }}</span></p>
        </div>
    </div>
</div>
@endsection
