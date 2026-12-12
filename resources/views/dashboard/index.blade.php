@extends('layouts.app')

@php
    $typeClasses = [
        'Simpanan' => 'bg-emerald-50 text-emerald-700',
        'Angsuran' => 'bg-brand-50 text-brand-700',
        'Pinjaman' => 'bg-amber-50 text-amber-700',
    ];

    // Monitoring pinjaman per tanggal posisi data, perhitungannya sama dengan laporan Pinjaman Belum Bayar
    $loans = \App\Support\LoanPortfolio::rows($date);
    $loanCount = $loans->count();
    $rupiah = fn ($value) => 'Rp ' . number_format($value, 0, ',', '.');
    $percent = fn ($part, $whole) => $whole ? round($part / $whole * 100) : 0;

    $bills = $loans->where('has_bill', true);
    $unpaidBills = $bills->where('bill_paid', false);
    $paidBills = $bills->where('bill_paid', true);

    $overdueLoans = $loans->where('is_overdue', true);

    // Realisasi pinjaman tahun berjalan: pinjaman yang cair dari Januari sampai tanggal posisi data
    $yearPeriod = 'Januari s.d ' . $date->copy()->locale('id')->translatedFormat('F Y');
    $monthLabel = $date->copy()->locale('id')->translatedFormat('F Y');

    $collectibility = collect([
        'Lancar' => ['bar' => 'bg-emerald-500', 'badge' => 'bg-emerald-50 text-emerald-700'],
        'Kurang Lancar' => ['bar' => 'bg-amber-400', 'badge' => 'bg-amber-50 text-amber-700'],
        'Diragukan' => ['bar' => 'bg-orange-500', 'badge' => 'bg-orange-50 text-orange-700'],
        'Macet' => ['bar' => 'bg-rose-600', 'badge' => 'bg-rose-50 text-rose-700'],
    ])->map(fn ($style, $status) => $style + ['count' => $loans->where('status', $status)->count()]);
@endphp

@section('content')
<div class="space-y-6">
    {{-- Welcome banner --}}
    <div class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-brand-500 to-brand-700 p-6 text-white sm:p-8">
        <img src="{{ asset('images/logo-mark.png') }}" alt="" class="pointer-events-none absolute -top-6 -right-6 h-48 opacity-15 brightness-0 invert sm:h-56">

        <div class="relative max-w-xl">
            <p class="text-sm font-medium text-white/80">{{ now()->locale('id')->translatedFormat('l, d F Y') }}</p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">Selamat datang, {{ auth()->user()->real_name ?: auth()->user()->username }}</h1>
            <p class="mt-2 text-sm text-white/80">
                Ringkasan kegiatan KSP Sejahtera Abadi cabang {{ \App\Support\Branch::current()['name'] }}.
            </p>
            <p class="mt-3 inline-block rounded-full bg-white/15 px-3 py-1 text-xs font-medium">
                {{ $usesSampleData ? 'Data contoh, database masih kosong' : 'Posisi data ' . $date->format('d/m/Y') }}
            </p>
        </div>
    </div>

    {{-- Pekerjaan sehari-hari, tidak untuk akun pimpinan yang hanya melihat --}}
    @can('input')
    <section>
        <h2 class="card-title mb-3">Mau mengerjakan apa?</h2>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
            @foreach ([
                ['Terima Angsuran', 'angsuran', 'receipt', 'Anggota membayar cicilan'],
                ['Setor Simpanan', 'setor', 'money-in', 'Anggota menabung'],
                ['Tarik Simpanan', 'tarik', 'money-out', 'Anggota mengambil tabungan'],
            ] as [$label, $action, $icon, $detail])
            <x-module-tile x-data :label="$label" :icon="$icon" :detail="$detail" @click="$dispatch('layani', {{ Js::from(['title' => $label, 'action' => $action]) }})" />
            @endforeach
            <x-module-tile :href="route('pinjaman.create')" label="Pinjaman Baru" icon="wallet" detail="Anggota meminjam uang" />
            <x-module-tile :href="route('anggota.create')" label="Anggota Baru" icon="user-plus" detail="Daftarkan orang baru" />
            <x-module-tile :href="route('jurnal.create', 'kas-keluar')" label="Catat Pengeluaran" icon="book" detail="Bensin, konsumsi, ATK" />
        </div>
    </section>
    <x-member-dialog />
    @endcan

    @unless ($usesSampleData)
    <section class="card overflow-hidden">
        <h2 class="card-title px-5 py-4">Perlu dikerjakan</h2>
        <ul class="divide-y divide-slate-100 border-t border-slate-100">
            @forelse ($tasks as $task)
            <li class="flex items-center gap-4 px-5 py-3.5">
                <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-amber-50 text-amber-600"><x-icon :name="$task['icon']" class="size-[18px]" /></span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold text-slate-900">{{ number_format($task['count'], 0, ',', '.') }} {{ $task['title'] }}</p>
                    <p class="text-xs text-slate-500">{{ $task['detail'] }}</p>
                </div>
                <a href="{{ $task['url'] }}" class="btn btn-secondary">{{ $task['action'] }}</a>
            </li>
            @empty
            <li class="flex items-center gap-2 px-5 py-4 text-sm font-medium text-emerald-700"><x-icon name="check-circle" class="size-4" /> Semua sudah beres.</li>
            @endforelse
        </ul>
    </section>
    @endunless

    {{-- Summary cards --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Total Anggota" :subtitle="'Target angsuran ' . $monthLabel" :value="number_format($memberCount, 0, ',', '.')" icon="users">
            <x-stat-line label="Target Angs. Bln Ini" :value="$bills->count() . ' angsuran'" />
            <x-stat-line label="Jlh Orang" :value="$bills->count()" />
            <x-stat-line label="Pokok" :value="$rupiah($bills->sum('bill_principal'))" />
            <x-stat-line label="Bunga" :value="$rupiah($bills->sum('bill_interest'))" />
        </x-stat-card>

        <x-stat-card label="Total Pinjaman" :subtitle="'Realisasi ' . $yearPeriod" :value="$rupiah($disbursed->total)" icon="wallet">
            <x-stat-line label="Jlh Pinjaman" :value="$disbursed->jumlah . ' pinjaman'" />
            <x-stat-line label="Sisa Pinjaman" :value="$rupiah($loans->sum('balance'))" />
            <x-stat-line label="Pinjaman Aktif" :value="$loanCount . ' pinjaman'" />
        </x-stat-card>

        <x-stat-card label="Total Simpanan" subtitle="Saldo simpanan" :value="$rupiah(array_sum($savings))" icon="landmark">
            @foreach ($savings as $label => $amount)
            <x-stat-line :label="$label" :value="$rupiah($amount)" />
            @endforeach
            <x-stat-line label="Jumlah" :value="$rupiah(array_sum($savings))" strong />
        </x-stat-card>

        <x-stat-card label="Realisasi Angsuran" :subtitle="'Angsuran masuk ' . $monthLabel" :value="$rupiah($collected->pokok + $collected->bunga)" icon="trending-up">
            <x-stat-line label="Realisasi Angs. Bln Ini" :value="$collected->jumlah . ' angsuran'" />
            <x-stat-line label="Jlh Orang" :value="$collected->orang" />
            <x-stat-line label="Angs. Pokok" :value="$rupiah($collected->pokok)" />
            <x-stat-line label="Angs. Bunga" :value="$rupiah($collected->bunga)" />
        </x-stat-card>
    </div>

    {{-- Monitoring pinjaman --}}
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2 xl:grid-cols-3">
        {{-- Tagihan bulan ini --}}
        <div class="card p-5">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-sm font-medium text-slate-500">Tagihan Belum Bayar</p>
                    <p class="text-xs text-slate-400">{{ $monthLabel }}</p>
                </div>
                <span class="grid size-9 place-items-center rounded-xl bg-brand-50 text-brand-600">
                    <x-icon name="wallet" class="size-[18px]" />
                </span>
            </div>

            <p class="mt-3 text-2xl font-bold tracking-tight text-slate-900">
                {{ $unpaidBills->count() }} <span class="text-base font-semibold text-slate-500">orang</span>
            </p>
            <p class="text-sm font-semibold text-slate-700 tabular-nums">{{ $rupiah($unpaidBills->sum('bill_amount')) }}</p>

            <dl class="mt-3 space-y-1.5 border-t border-slate-100 pt-3 text-[13px] tabular-nums">
                <x-stat-line label="Orang" :value="$unpaidBills->count()" />
                <x-stat-line label="Angsuran Pokok" :value="$rupiah($unpaidBills->sum('bill_principal'))" />
                <x-stat-line label="Angsuran Bunga" :value="$rupiah($unpaidBills->sum('bill_interest'))" />
            </dl>

            <div class="mt-4 flex h-2 gap-0.5 overflow-hidden rounded-full bg-slate-100">
                <div class="h-full rounded-full bg-brand-500" style="width: {{ $percent($paidBills->count(), $bills->count()) }}%" title="Sudah bayar: {{ $paidBills->count() }} orang"></div>
            </div>
            <p class="mt-2 text-xs text-slate-500">
                <span class="font-semibold text-slate-700">{{ $paidBills->count() }}</span> dari {{ $bills->count() }} tagihan sudah bayar
                ({{ $percent($paidBills->count(), $bills->count()) }}%) &middot; {{ $rupiah($paidBills->sum('bill_amount')) }}
            </p>
        </div>

        {{-- Pinjaman nunggak --}}
        <div class="card p-5">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-sm font-medium text-slate-500">Pinjaman Nunggak</p>
                    <p class="text-xs text-slate-400">per {{ $date->format('d/m/Y') }}</p>
                </div>
                <span class="grid size-9 place-items-center rounded-xl bg-rose-50 text-rose-600">
                    <x-icon name="alert-circle" class="size-[18px]" />
                </span>
            </div>

            <p class="mt-3 text-2xl font-bold tracking-tight text-slate-900">
                {{ $overdueLoans->count() }} <span class="text-base font-semibold text-slate-500">orang</span>
            </p>
            <p class="text-sm font-semibold text-slate-700 tabular-nums">
                {{ $rupiah($overdueLoans->sum(fn ($row) => $row['arrears_total'] + $row['late_principal'] + $row['late_interest'])) }}
            </p>

            <div class="mt-4 flex h-2 gap-0.5 overflow-hidden rounded-full bg-slate-100">
                <div class="h-full rounded-full bg-rose-500" style="width: {{ $percent($overdueLoans->count(), $loanCount) }}%" title="Nunggak: {{ $overdueLoans->count() }} orang"></div>
            </div>
            <p class="mt-2 text-xs text-slate-500">
                <span class="font-semibold text-slate-700">{{ $overdueLoans->count() }}</span> dari {{ $loanCount }} pinjaman nunggak
                ({{ $percent($overdueLoans->count(), $loanCount) }}%) &middot;
                <span class="font-semibold text-slate-700">{{ $loanCount - $overdueLoans->count() }}</span> tidak nunggak
            </p>
        </div>

        {{-- Kolektibilitas --}}
        <div class="card p-5 lg:col-span-2 xl:col-span-1">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-sm font-medium text-slate-500">Kolektibilitas Pinjaman</p>
                    <p class="text-xs text-slate-400">{{ $loanCount }} pinjaman aktif</p>
                </div>
                <a href="{{ route('pinjaman-belum-bayar') }}" class="text-xs font-semibold text-brand-700 hover:underline">Lihat laporan</a>
            </div>

            <div class="mt-4 flex h-3 gap-0.5">
                @foreach ($collectibility as $status => $item)
                    @if ($item['count'] > 0)
                    <div class="h-full rounded {{ $item['bar'] }}" style="width: {{ $item['count'] / $loanCount * 100 }}%" title="{{ $status }}: {{ $item['count'] }} pinjaman"></div>
                    @endif
                @endforeach
            </div>

            <ul class="mt-4 space-y-2 text-sm">
                @foreach ($collectibility as $status => $item)
                <li class="flex items-center gap-2">
                    <span class="size-2.5 shrink-0 rounded-sm {{ $item['bar'] }}"></span>
                    <span class="text-slate-600">{{ $status }}</span>
                    <span class="ml-auto font-semibold text-slate-900 tabular-nums">{{ $item['count'] }}</span>
                    <span class="w-10 text-right text-xs text-slate-400 tabular-nums">{{ $percent($item['count'], $loanCount) }}%</span>
                </li>
                @endforeach
            </ul>

            <p class="mt-4 border-t border-slate-100 pt-3 text-xs text-slate-500">
                Bermasalah (kurang lancar, diragukan, macet):
                <span class="font-semibold text-slate-700">{{ $overdueLoans->count() }}</span>
                &middot; Lancar:
                <span class="font-semibold text-slate-700">{{ $collectibility['Lancar']['count'] }}</span>
                dari {{ $loanCount }} pinjaman
            </p>
        </div>
    </div>

    {{-- Main dashboard content --}}
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="flex items-center justify-between px-5 pt-5">
                <h2 class="card-title">Transaksi Terbaru</h2>
            </div>

            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-y border-slate-100 bg-slate-50/60 text-xs text-slate-500">
                        <tr>
                            <th class="px-5 py-2.5 font-medium">Anggota</th>
                            <th class="px-5 py-2.5 font-medium">Jenis</th>
                            <th class="px-5 py-2.5 font-medium">Tanggal</th>
                            <th class="px-5 py-2.5 text-right font-medium">Nominal</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-slate-100">
                        @forelse ($transactions as $transaction)
                        <tr class="transition hover:bg-slate-50/60">
                            <td class="px-5 py-3.5">
                                <div class="flex items-center gap-3">
                                    <span class="grid size-8 place-items-center rounded-full bg-slate-100 text-xs font-semibold text-slate-600">
                                        {{ collect(explode(' ', $transaction['name']))->filter()->map(fn ($word) => $word[0])->take(2)->implode('') }}
                                    </span>
                                    <span class="font-medium text-slate-900">{{ $transaction['name'] }}</span>
                                </div>
                            </td>
                            <td class="px-5 py-3.5">
                                <span class="badge {{ $typeClasses[$transaction['type']] }}">{{ $transaction['type'] }}</span>
                            </td>
                            <td class="px-5 py-3.5 text-slate-500">
                                {{ $transaction['date'] }}
                            </td>
                            <td class="px-5 py-3.5 text-right font-semibold text-slate-900 tabular-nums">
                                {{ $transaction['amount'] }}
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="4" class="px-5 py-10 text-center text-slate-400">
                                Belum ada transaksi.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card p-5">
            <h2 class="card-title">Periode Aktif</h2>

            <div class="mt-5 flex items-center gap-3">
                <span class="grid size-11 place-items-center rounded-xl bg-brand-50 text-brand-600">
                    <x-icon name="calendar" />
                </span>
                <div>
                    <p class="text-xs text-slate-500">Periode berjalan</p>
                    <p class="text-lg font-bold text-slate-900">{{ $monthLabel }}</p>
                </div>
            </div>

            <div class="mt-5 flex items-center gap-2 rounded-xl bg-emerald-50 px-3 py-2.5 text-sm font-medium text-emerald-700">
                <x-icon name="check-circle" class="size-4" />
                Status: Aktif
            </div>
        </div>
    </div>
</div>
@endsection
