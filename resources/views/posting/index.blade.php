@extends('layouts.app')

@section('title', 'Tutup Bulan')

@php
    use App\Support\Format;
    use App\Support\Posting;

    $pendingCount = $pending->sum->count();
    $isRunning = $month->isSameMonth(today());
    $stepClass = fn ($isDone) => $isDone ? 'bg-emerald-50 text-emerald-600' : 'bg-brand-600 text-white';
@endphp

@section('content')
<div class="max-w-3xl space-y-6">
    <x-page-header title="Tutup Bulan" description="Dikerjakan sekali setiap akhir bulan, urut dari atas ke bawah.">
        <form method="GET">
            <input type="month" name="bulan" value="{{ $month->format('Y-m') }}" onchange="this.form.submit()" class="input" aria-label="Bulan">
        </form>
    </x-page-header>

    {{-- Langkah 1 --}}
    <section class="card p-5">
        <div class="flex items-start gap-4">
            <span class="grid size-10 shrink-0 place-items-center rounded-full font-bold {{ $stepClass($pendingCount === 0) }}">@if ($pendingCount === 0) <x-icon name="check-circle" /> @else 1 @endif</span>
            <div class="min-w-0 flex-1">
                <h2 class="card-title">Bukukan transaksi {{ Format::period($month) }}</h2>
                <p class="mt-1 text-sm text-slate-500">
                    @if ($isBeforeFirstJournal)
                    Bulan ini sudah termasuk saldo awal, jadi tidak perlu dibukukan.
                    @elseif ($pendingCount === 0)
                    Selesai. Semua transaksi sudah masuk ke laporan keuangan.
                    @else
                    Transaksi dimasukkan ke laporan keuangan, lalu dikunci supaya tidak berubah.
                    @endif
                </p>

                @if ($pendingCount > 0)
                <dl class="mt-4 divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm">
                    @foreach ($pending as $kind => $entries)
                    <div class="flex items-center gap-3 px-4 py-2.5">
                        <dt class="flex-1">{{ Posting::KINDS[$kind] }}</dt>
                        <dd class="text-slate-500">{{ $entries->count() }} transaksi</dd>
                        <dd class="w-32 text-right font-semibold text-slate-900 tabular-nums">{{ Format::money($entries->sum('amount')) }}</dd>
                        <dd class="w-12 text-right">
                            @if ($entries->isNotEmpty())
                            <a href="{{ route('posting.show', ['aksi' => 'posting', 'jenis' => $kind, 'bulan' => $month->format('Y-m')]) }}" class="font-semibold text-brand-700 hover:underline">Cek</a>
                            @endif
                        </dd>
                    </div>
                    @endforeach
                </dl>

                @if ($isRunning)
                <p class="mt-3 text-sm font-medium text-amber-700">Bulan ini belum selesai. Transaksi yang dibukukan sekarang tidak bisa diubah lagi.</p>
                @endif

                <form method="POST" action="{{ route('posting.close') }}" onsubmit="return confirm(@js('Bukukan ' . $pendingCount . ' transaksi ' . Format::period($month) . '?'))" class="mt-4">
                    @csrf
                    <input type="hidden" name="bulan" value="{{ $month->format('Y-m') }}">
                    <button type="submit" class="btn btn-primary"><x-icon name="lock" class="size-4" /> Bukukan Semua</button>
                </form>
                @endif
            </div>
        </div>
    </section>

    {{-- Langkah 2 --}}
    <section class="card p-5">
        <div class="flex items-start gap-4">
            <span class="grid size-10 shrink-0 place-items-center rounded-full font-bold {{ $stepClass($unbilledCount === 0) }}">@if ($unbilledCount === 0) <x-icon name="check-circle" /> @else 2 @endif</span>
            <div class="min-w-0 flex-1">
                <h2 class="card-title">Buat tagihan {{ Format::period($nextMonth) }}</h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $unbilledCount === 0 ? 'Selesai. Semua pinjaman berjalan sudah punya tagihan.' : $unbilledCount . ' pinjaman berjalan belum punya tagihan untuk bulan itu.' }}
                </p>

                @if ($unbilledCount > 0)
                <form method="POST" action="{{ route('posting.due-dates') }}" class="mt-4">
                    @csrf
                    <input type="hidden" name="bulan" value="{{ $month->format('Y-m') }}">
                    <button type="submit" class="btn btn-primary"><x-icon name="calendar" class="size-4" /> Buat {{ $unbilledCount }} Tagihan</button>
                </form>
                @endif
            </div>
        </div>
    </section>

    {{-- Langkah 3 --}}
    <section class="card p-5">
        <div class="flex items-start gap-4">
            <span class="grid size-10 shrink-0 place-items-center rounded-full bg-slate-100 font-bold text-slate-600">3</span>
            <div class="min-w-0 flex-1">
                <h2 class="card-title">Periksa laporan keuangan</h2>
                <p class="mt-1 text-sm text-slate-500">Cetak atau simpan ke Excel untuk arsip.</p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <a href="{{ route('keuangan.arus-kas') }}" class="btn btn-secondary">Arus Kas</a>
                    <a href="{{ route('keuangan.shu') }}" class="btn btn-secondary">SHU</a>
                    <a href="{{ route('keuangan.neraca') }}" class="btn btn-secondary">Neraca</a>
                </div>
            </div>
        </div>
    </section>

    @unless ($isBeforeFirstJournal)
    <x-disclosure title="Ada transaksi yang salah?" :hint="'Buka kembali ' . Format::period($month) . ', perbaiki, lalu bukukan lagi.'">
        <div class="flex flex-wrap gap-2">
            @foreach (Posting::KINDS as $kind => $label)
            <a href="{{ route('posting.show', ['aksi' => 'buka', 'jenis' => $kind, 'bulan' => $month->format('Y-m')]) }}" class="btn btn-secondary"><x-icon name="unlock" class="size-4" /> Buka {{ $label }}</a>
            @endforeach
        </div>
    </x-disclosure>
    @endunless
</div>
@endsection
