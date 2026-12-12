@extends('layouts.app')

@section('title', 'Kinerja Semua Cabang')

@php
    use App\Support\Branch;
    use App\Support\Format;

    $sum = fn (string $key) => $branches->sum($key);
    $percent = fn (float $part, float $whole) => $whole > 0 ? number_format($part / $whole * 100, 1, ',', '.') . '%' : '-';
    $profitClass = fn (float $value) => $value < 0 ? 'text-rose-600' : 'text-slate-900';
    $count = fn (float $amount) => number_format($amount, 0, ',', '.');
    // [judul kolom, isi dari angka satu cabang atau jumlah semua cabang]. SHU dan aset di depan supaya terlihat tanpa menggeser tabel.
    $columns = [
        ['SHU', fn ($figures) => Format::money($figures['profit'])],
        ['Pendapatan', fn ($figures) => Format::money($figures['income'])],
        ['Beban', fn ($figures) => Format::money($figures['expense'])],
        ['Total Aset', fn ($figures) => Format::money($figures['assets'])],
        ['Sisa Pinjaman', fn ($figures) => Format::money($figures['outstanding'])],
        ['Terlambat', fn ($figures) => Format::money($figures['overdue_balance'])],
        ['% Terlambat', fn ($figures) => $percent($figures['overdue_balance'], $figures['outstanding'])],
        ['Simpanan', fn ($figures) => Format::money($figures['savings'])],
        ['Pencairan', fn ($figures) => Format::money($figures['disbursed'])],
        ['Angsuran Masuk', fn ($figures) => Format::money($figures['collected'])],
        ['Pinjaman Berjalan', fn ($figures) => $count($figures['loan_count'])],
        ['Anggota Aktif', fn ($figures) => $count($figures['members'])],
    ];
    $totals = collect(['profit', 'income', 'expense', 'assets', 'outstanding', 'overdue_balance', 'savings', 'disbursed', 'collected', 'loan_count', 'members'])->mapWithKeys(fn ($key) => [$key => $sum($key)])->all();

    // Warna mengikuti cabang (urutan tetap, diuji aman untuk buta warna), bukan peringkatnya
    $palette = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];
    $colorOf = collect(config('cabang.urutan_laporan'))->merge(array_keys(Branch::all()))->unique()->values()->mapWithKeys(fn ($code, $index) => [$code => $palette[$index % count($palette)]]);
    $ytdLabel = 'Januari–' . $month->copy()->locale('id')->translatedFormat('F Y');
    $signedPercent = fn (?float $value) => $value === null ? '-' : ($value > 0 ? '+' : '') . number_format($value * 100, 1, ',', '.') . '%';
    $plainPercent = fn (?float $value) => $value === null ? '-' : number_format($value * 100, 1, ',', '.') . '%';
    $measureLabels = [
        'profit' => ['SHU', fn ($value) => Format::money($value)],
        'margin' => ['Margin SHU', $plainPercent],
        'overdue' => ['Pinjaman Terlambat', $plainPercent],
        'growth' => ['Pertumbuhan Pinjaman', $signedPercent],
    ];
    $compact = fn (float $value) => abs($value) >= 1e9 ? number_format($value / 1e9, 2, ',', '.') . ' M' : number_format($value / 1e6, 1, ',', '.') . ' jt';
@endphp

@section('content')
<div class="space-y-6">
    <x-page-header title="Kinerja Semua Cabang" :description="'Posisi ' . Format::period($month) . '. Pilih cabang di bagian atas untuk melihat data dan laporan satu cabang.'">
        <form method="GET" class="flex items-end gap-2">
            <label><span class="field-label">Bulan</span><input type="month" name="bulan" value="{{ $month->format('Y-m') }}" class="input"></label>
            <button type="submit" class="btn btn-primary">Tampilkan</button>
        </form>
    </x-page-header>

    @if ($unavailable->isNotEmpty())
    <div class="flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <x-icon name="alert-circle" class="mt-0.5 size-4" />
        <p>Database cabang {{ $unavailable->map(fn ($code) => Branch::name($code))->implode(', ') }} tidak bisa dibuka, jadi tidak ikut dihitung.</p>
    </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat-card :label="'SHU ' . Format::period($month) . ' (Rp)'" icon="trending-up" :value="Format::money($sum('profit'))" :subtitle="'Pendapatan ' . Format::money($sum('income')) . ' − beban ' . Format::money($sum('expense'))" />
        <x-stat-card label="Total Aset (Rp)" icon="landmark" :value="Format::money($sum('assets'))" :subtitle="$branches->count() . ' cabang'" />
        <x-stat-card label="Sisa Pinjaman (Rp)" icon="wallet" :value="Format::money($sum('outstanding'))" :subtitle="$count($sum('loan_count')) . ' pinjaman berjalan'" />
        <x-stat-card label="Pinjaman Terlambat (Rp)" icon="alert-circle" :value="Format::money($sum('overdue_balance'))" :subtitle="$count($sum('overdue_count')) . ' pinjaman · ' . $percent($sum('overdue_balance'), $sum('outstanding')) . ' dari sisa pinjaman'" />
        <x-stat-card label="Total Simpanan (Rp)" icon="book" :value="Format::money($sum('savings'))" :subtitle="$count($sum('members')) . ' anggota aktif'" />
    </div>

    {{-- Peringkat sejak awal tahun --}}
    <section data-export class="card overflow-hidden">
        <div class="px-5 pt-5">
            <h2 class="card-title">Peringkat Kinerja Cabang · {{ $ytdLabel }}</h2>
            <p class="mt-1 text-xs text-slate-500">Setiap cabang diberi peringkat di empat ukuran, lalu diurutkan menurut rata-rata peringkatnya. Angka kecil di bawah nilai adalah peringkat cabang itu di ukuran tersebut.</p>
        </div>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-sm tabular-nums">
                <thead class="border-y border-slate-100 bg-slate-50/60 text-xs text-slate-500">
                    <tr class="[&_th]:px-4 [&_th]:py-2.5 [&_th]:font-medium">
                        <th class="text-left">Peringkat</th>
                        <th class="text-left">Cabang</th>
                        <th class="text-right">SHU sejak Januari</th>
                        <th class="text-right">Margin SHU<br><span class="font-normal">SHU ÷ pendapatan</span></th>
                        <th class="text-right">Pinjaman Terlambat<br><span class="font-normal">makin kecil makin baik</span></th>
                        <th class="text-right">Pertumbuhan Pinjaman<br><span class="font-normal">sisa pinjaman sejak akhir tahun lalu</span></th>
                        <th class="text-right">Rata-rata Peringkat</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 [&_td]:px-4 [&_td]:py-3">
                    @foreach ($ranking as $row)
                    <tr @class(['bg-brand-50/50' => $row['rank'] === 1])>
                        <td>
                            <span @class(['grid size-8 place-items-center rounded-full text-sm font-bold', 'bg-brand-600 text-white' => $row['rank'] === 1, 'bg-slate-100 text-slate-700' => $row['rank'] !== 1])>{{ $row['rank'] }}</span>
                        </td>
                        <td class="font-semibold whitespace-nowrap text-slate-900">
                            <span class="mr-2 inline-block size-2.5 rounded-full align-middle" style="background: {{ $colorOf[$row['code']] }}"></span>{{ Branch::name($row['code']) }}
                        </td>
                        @foreach ($measureLabels as $key => [$label, $show])
                        <td class="text-right whitespace-nowrap">
                            <span class="font-medium {{ $key === 'profit' ? $profitClass($row['metrics'][$key]['value']) : 'text-slate-900' }}">{{ $show($row['metrics'][$key]['value']) }}</span>
                            <span class="block text-[11px] text-slate-400">peringkat {{ $row['metrics'][$key]['rank'] }}</span>
                        </td>
                        @endforeach
                        <td class="text-right font-semibold text-slate-900">{{ number_format($row['score'], 2, ',', '.') }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    {{-- Grafik: tren SHU dan perbandingan ukuran utama --}}
    <div class="grid gap-6 xl:grid-cols-5">
        {{-- Kartu grafik garis setinggi kolom kanan, grafiknya mengisi sisa tinggi --}}
        <section class="card flex flex-col p-5 xl:col-span-3">
            <h2 class="card-title">SHU per Bulan · {{ $ytdLabel }}</h2>
            <p class="mb-4 text-xs text-slate-500">Arahkan kursor ke satu bulan untuk melihat angka setiap cabang. Angkanya juga ada di tabel di bawah.</p>
            <x-chart.line class="flex-1" title="SHU per bulan tiap cabang"
                :labels="$trendMonths->map(fn ($trendMonth) => $trendMonth->copy()->locale('id')->translatedFormat('M'))->all()"
                :series="$branches->map(fn ($figures, $code) => ['name' => Branch::name($code), 'color' => $colorOf[$code], 'values' => $trendMonths->map(fn ($trendMonth) => $figures['trend'][$trendMonth->format('Y-m')] ?? 0)->all()])->values()->all()" />
        </section>

        <section class="card grid gap-6 p-5 xl:col-span-2">
            <x-chart.ranked-bars title="SHU sejak Januari" :subtitle="$ytdLabel" :format="$compact"
                :rows="$branches->map(fn ($figures, $code) => ['label' => Branch::name($code), 'value' => $figures['ytd']['profit']])->all()" />
            <x-chart.ranked-bars title="Sisa Pinjaman" :subtitle="'Posisi akhir ' . Format::period($month)" :format="$compact"
                :rows="$branches->map(fn ($figures, $code) => ['label' => Branch::name($code), 'value' => $figures['outstanding']])->all()" />
            <x-chart.ranked-bars title="Pinjaman Terlambat" subtitle="Persen dari sisa pinjaman, makin pendek makin baik" :format="$plainPercent"
                :rows="$branches->map(fn ($figures, $code) => ['label' => Branch::name($code), 'value' => $figures['outstanding'] > 0 ? $figures['overdue_balance'] / $figures['outstanding'] : 0])->all()" />
        </section>
    </div>

    <section data-export class="card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 pt-5">
            <h2 class="card-title">Perbandingan Cabang · {{ Format::period($month) }}</h2>
            <x-export-button />
        </div>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-sm tabular-nums">
                <thead class="border-y border-slate-100 bg-slate-50/60 text-xs text-slate-500">
                    <tr class="[&_th]:px-3 [&_th]:py-2.5 [&_th]:font-medium">
                        <th class="text-left">Cabang</th>
                        <th class="text-left">Transaksi Terakhir</th>
                        @foreach ($columns as [$title])<th class="text-right">{{ $title }}</th>@endforeach
                        <th data-no-export></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 [&_td]:px-3 [&_td]:py-3">
                    @foreach ($branches as $code => $figures)
                    <tr class="hover:bg-slate-50/60">
                        <td class="font-semibold whitespace-nowrap text-slate-900">{{ Branch::name($code) }}</td>
                        <td class="whitespace-nowrap {{ $figures['last_entry']?->lt(today()->subWeek()) ? 'text-amber-700' : 'text-slate-500' }}">{{ $figures['last_entry']?->format('d/m/Y') ?? '-' }}</td>
                        @foreach ($columns as $index => [$title, $show])
                        <td class="text-right whitespace-nowrap {{ $index === 0 ? 'font-semibold ' . $profitClass($figures['profit']) : '' }}">{{ $show($figures) }}</td>
                        @endforeach
                        <td data-no-export class="text-right">
                            <form method="POST" action="{{ route('cabang.ganti') }}">
                                @csrf
                                <input type="hidden" name="cabang" value="{{ $code }}">
                                <input type="hidden" name="ke" value="laporan">
                                <button type="submit" class="btn btn-secondary px-3 py-1.5 whitespace-nowrap">Lihat Laporan</button>
                            </form>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot class="border-t-2 border-slate-200 bg-slate-50 font-semibold text-slate-900 [&_td]:px-3 [&_td]:py-3">
                    <tr>
                        <td colspan="2">Jumlah</td>
                        @foreach ($columns as $index => [$title, $show])
                        <td class="text-right whitespace-nowrap {{ $index === 0 ? $profitClass($totals['profit']) : '' }}">{{ $show($totals) }}</td>
                        @endforeach
                        <td data-no-export></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <p class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">Pencairan, angsuran masuk, pendapatan, beban, dan SHU dihitung untuk bulan {{ Format::period($month) }}. Sisa pinjaman, simpanan, dan aset adalah posisi akhir bulan. Tanggal transaksi terakhir berwarna kuning kalau sudah lebih dari seminggu, tandanya data cabang itu belum dicatat semua.</p>
    </section>

    <section data-export class="card overflow-hidden">
        <h2 class="card-title px-5 pt-5">SHU per Bulan · {{ $ytdLabel }}</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-sm tabular-nums">
                <thead class="border-y border-slate-100 bg-slate-50/60 text-xs text-slate-500">
                    <tr class="[&_th]:px-3 [&_th]:py-2.5 [&_th]:font-medium">
                        <th class="text-left">Cabang</th>
                        @foreach ($trendMonths as $trendMonth)<th class="text-right">{{ $trendMonth->copy()->locale('id')->translatedFormat('M Y') }}</th>@endforeach
                        <th class="text-right">Jumlah</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 [&_td]:px-3 [&_td]:py-2.5">
                    @foreach ($branches as $code => $figures)
                    @php($amounts = $trendMonths->map(fn ($trendMonth) => $figures['trend'][$trendMonth->format('Y-m')] ?? 0))
                    <tr>
                        <td class="font-medium text-slate-900">{{ Branch::name($code) }}</td>
                        @foreach ($amounts as $amount)<td class="text-right {{ $profitClass($amount) }}">{{ Format::money($amount) }}</td>@endforeach
                        <td class="text-right font-semibold {{ $profitClass($amounts->sum()) }}">{{ Format::money($amounts->sum()) }}</td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot class="border-t-2 border-slate-200 bg-slate-50 font-semibold text-slate-900 [&_td]:px-3 [&_td]:py-2.5">
                    @php($monthTotals = $trendMonths->map(fn ($trendMonth) => $branches->sum(fn ($figures) => $figures['trend'][$trendMonth->format('Y-m')] ?? 0)))
                    <tr>
                        <td>Jumlah</td>
                        @foreach ($monthTotals as $amount)<td class="text-right {{ $profitClass($amount) }}">{{ Format::money($amount) }}</td>@endforeach
                        <td class="text-right {{ $profitClass($monthTotals->sum()) }}">{{ Format::money($monthTotals->sum()) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>

    <section>
        <h2 class="card-title mb-3">Laporan Gabungan Semua Cabang</h2>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <x-module-tile :href="route('keuangan.shu', ['bulan' => $month->format('Y-m')])" label="SHU (Laba Rugi)" icon="wallet" detail="Pendapatan dan beban tiap cabang dalam satu tabel" />
            <x-module-tile :href="route('keuangan.neraca', ['bulan' => $month->format('Y-m')])" label="Neraca" icon="landmark" detail="Aset, kewajiban, dan modal tiap cabang" />
        </div>
    </section>
</div>
@endsection
