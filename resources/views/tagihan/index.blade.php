@extends('layouts.app')

@section('title', 'Tagihan Anggota')

@php
    use App\Support\Billing;
    use App\Support\Format;
@endphp

@section('content')
<div class="space-y-6">
    <x-page-header title="Tagihan Anggota" description="Hubungi anggota lewat WhatsApp, atau klik Bayar kalau sudah menerima uangnya.">
        <x-export-button />
    </x-page-header>

    @if ($staleSince)
    <div class="flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <x-icon name="alert-circle" class="mt-0.5 size-4" />
        <p>Angsuran terakhir yang dicatat tanggal {{ $staleSince->format('d/m/Y') }}. Catat dulu pembayaran yang sudah diterima, karena daftar ini menganggapnya belum bayar.</p>
    </div>
    @endif

    <div class="flex flex-wrap items-center gap-3">
        <nav class="flex flex-wrap gap-2" aria-label="Status tagihan">
            @foreach ($groups as $key => $group)
            <a href="{{ route('tagihan', array_filter(['status' => $key, 'kolektor' => $collector])) }}" class="btn {{ $key === $status ? 'btn-primary' : 'btn-secondary' }}" @if ($key === $status) aria-current="page" @endif>
                {{ $group['label'] }} <span class="opacity-70">{{ $group['rows']->count() }}</span>
            </a>
            @endforeach
        </nav>

        <form method="GET" class="ml-auto">
            <input type="hidden" name="status" value="{{ $status }}">
            <select name="kolektor" onchange="this.form.submit()" class="input" aria-label="Kolektor">
                <option value="">Semua kolektor</option>
                @foreach ($collectors as $name)
                <option @selected($name === $collector)>{{ $name }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <div data-export class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-slate-100 bg-slate-50/60 text-xs text-slate-500">
                    <tr class="[&_th]:px-4 [&_th]:py-2.5 [&_th]:font-medium">
                        <th>Anggota</th><th>Jatuh Tempo</th><th>Keterangan</th>
                        <th class="text-right">Angsuran / Bulan</th><th class="text-right">Sisa Pinjaman</th><th>Kolektor</th><th class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 [&_td]:px-4 [&_td]:py-3">
                    @forelse ($rows as $loan)
                    @php($reminder = Billing::reminderUrl($loan))
                    <tr class="hover:bg-slate-50/60">
                        <td><a href="{{ route('anggota.show', $loan->NoKTP) }}" class="font-medium text-brand-700 hover:underline">{{ $loan->NmPeminjam }}</a></td>
                        <td class="whitespace-nowrap">{{ $loan->due_date->format('d/m/Y') }}</td>
                        <td class="whitespace-nowrap">
                            @if ($loan->days_left < 0)
                            <span class="badge bg-rose-50 text-rose-700">{{ $loan->overdue_months > 1 ? $loan->overdue_months . ' angsuran terlambat' : 'Terlambat ' . abs($loan->days_left) . ' hari' }}</span>
                            @else
                            <span class="badge {{ $loan->days_left <= 7 ? 'bg-amber-50 text-amber-700' : 'bg-slate-100 text-slate-600' }}">{{ $loan->days_left === 0 ? 'Hari ini' : $loan->days_left . ' hari lagi' }}</span>
                            @endif
                        </td>
                        <td class="text-right tabular-nums">{{ Format::money($loan->installment) }}</td>
                        <td class="text-right font-semibold text-slate-900 tabular-nums">{{ Format::money($loan->balance) }}</td>
                        <td>{{ $loan->Penagih }}</td>
                        <td data-no-export>
                            <div class="flex justify-end gap-2">
                                @if ($reminder)
                                <a href="{{ $reminder }}" target="_blank" rel="noopener" class="btn btn-secondary px-3 py-1.5"><x-icon name="message" class="size-4" /> Ingatkan</a>
                                @endif
                                <a href="{{ route('angsuran.show', $loan->NoPinjam) }}" class="btn btn-primary px-3 py-1.5">Bayar</a>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="py-10! text-center text-slate-400">Tidak ada tagihan di daftar ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
