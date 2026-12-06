@extends('layouts.app')

@php
    use App\Support\Format;

    $isPosting = $aksi === 'posting';
    $title = ($isPosting ? 'Bukukan ' : 'Buka Kembali ') . $label;
@endphp

@section('title', $title)

@section('content')
<div class="space-y-6">
    <x-page-header :title="$title" :description="$isPosting ? 'Transaksi yang dibukukan masuk ke laporan keuangan dan dikunci.' : 'Kunci dibuka supaya transaksinya bisa diperbaiki. Setelah selesai, bukukan lagi.'">
        <a href="{{ route('posting.index', ['bulan' => $month->format('Y-m')]) }}" class="btn btn-secondary">Kembali ke Tutup Bulan</a>
    </x-page-header>

    <div class="card flex flex-wrap items-end gap-3 p-5">
        <form method="GET">
            <x-field label="Bulan" name="bulan" type="month" :value="$month->format('Y-m')" onchange="this.form.submit()" />
        </form>

        <form method="POST" action="{{ route('posting.store', [$aksi, $jenis]) }}" onsubmit="return confirm(@js($title . ' ' . Format::period($month) . '?'))">
            @csrf
            <input type="hidden" name="bulan" value="{{ $month->format('Y-m') }}">
            <button type="submit" class="btn {{ $isPosting ? 'btn-primary' : 'btn-danger' }}" @disabled($isPosting && $entries->isEmpty())>
                <x-icon :name="$isPosting ? 'lock' : 'unlock'" class="size-4" /> {{ $title }} {{ Format::period($month) }}
            </button>
        </form>
    </div>

    @if ($isPosting)
    <div class="card overflow-hidden">
        <p class="card-title px-5 py-4">{{ $entries->count() }} transaksi belum dibukukan</p>
        @if ($entries->isNotEmpty())
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-y border-slate-100 bg-slate-50/60 text-xs text-slate-500">
                    <tr class="[&_th]:px-5 [&_th]:py-2.5 [&_th]:font-medium"><th>No. Jurnal</th><th>Tanggal</th><th>Uraian</th><th class="text-right">Jumlah</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100 [&_td]:px-5 [&_td]:py-2.5">
                    @foreach ($entries as $entry)
                    <tr>
                        <td class="font-medium text-slate-900">{{ $entry['number'] }}</td>
                        <td>{{ Format::date($entry['date']) }}</td>
                        <td>{{ $entry['name'] }}</td>
                        <td class="text-right tabular-nums">{{ Format::money($entry['amount']) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>
    @endif
</div>
@endsection
