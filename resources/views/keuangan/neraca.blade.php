@extends('layouts.app')

@section('title', 'Neraca')

@php
    use App\Support\Format;

    // Kolom = bulan (perbandingan) atau cabang (gabungan pimpinan). Kolom terakhir: naik/turun atau jumlah semua cabang.
    // Laporan bulanan (Januari s/d bulan terpilih) mengirim $summaryMode sendiri: SHU dijumlah, neraca tanpa kolom ringkasan
    $monthly ??= false;
    $summaryMode ??= $isConsolidated ? 'jumlah' : (count($columns) > 1 ? 'selisih' : null);
    $hasSummary = ! in_array($summaryMode, [null, 'tanpa'], true);
    $hasHeader = $hasSummary || count($columns) > 1;
    $sides = ['AKTIVA' => ['assets', 'total_assets'], 'PASIVA' => ['liabilities', 'total_liabilities']];
    $width = count($columns) + ($hasSummary ? 2 : 1);
    $summary = fn ($amounts) => $summaryMode === 'jumlah' ? $amounts->sum() : $amounts->last() - $amounts->first();
    $summaryClass = fn ($value) => $summaryMode === 'jumlah' ? 'font-semibold text-slate-900' : ($value < 0 ? 'text-rose-600' : ($value > 0 ? 'text-emerald-700' : 'text-slate-400'));
    // Gabungan akun dari semua kolom, karena daftar akun tiap cabang bisa sedikit berbeda
    $linesOf = fn (string $key, string $section) => collect($columns)->flatMap(fn ($report) => $report[$key][$section] ?? collect())->unique('code')->sortBy('code');
    $unbalanced = collect($columns)->filter(fn ($report) => abs($report['total_assets'] - $report['total_liabilities']) >= 1);
@endphp

@section('content')
<x-statement :title="$monthly ? 'Neraca Bulanan' : 'Neraca'" :period="$monthly ? 'Januari s/d ' . \App\Support\Format::period($month) : null" :wide="$monthly" :month="$month" :comparable="! $monthly" :compare="$compare" :choice="$choice" :consolidated="$isConsolidated" :unavailable="$unavailable">
    <table class="w-full text-sm tabular-nums [&_td]:px-5 [&_td]:py-1.5 [&_th]:px-5 [&_th]:py-2.5">
        @if ($hasHeader)
        <thead class="border-b border-slate-200 text-right text-xs text-slate-500">
            <tr>
                <th class="min-w-64 text-left font-semibold">Uraian</th>
                @foreach (array_keys($columns) as $label)<th class="font-semibold">{{ $label }}</th>@endforeach
                @if ($hasSummary)<th class="font-semibold {{ $summaryMode === 'jumlah' ? 'bg-slate-50 text-slate-900' : '' }}">{{ $summaryMode === 'jumlah' ? 'JUMLAH' : 'Naik / Turun' }}</th>@endif
            </tr>
        </thead>
        @endif

        @foreach ($sides as $side => [$key, $totalKey])
        <tr><td colspan="{{ $width }}" class="pt-5! text-base font-bold text-slate-900">{{ $side }}</td></tr>

            @foreach (array_keys(collect($columns)->first()[$key] ?? []) as $section)
            <tr><td colspan="{{ $width }}" class="pt-3! font-semibold text-slate-900">{{ $section }}</td></tr>
                @foreach ($linesOf($key, $section) as $line)
                @php($amounts = collect($columns)->map(fn ($report) => ($report[$key][$section] ?? collect())->firstWhere('code', $line['code'])['amount'] ?? 0))
                @continue($amounts->every(fn ($amount) => $amount == 0))
                <tr>
                    <td class="pl-9!">{{ $line['label'] }}</td>
                    @foreach ($amounts as $amount)<td class="text-right whitespace-nowrap">{{ Format::money($amount) }}</td>@endforeach
                    @if ($hasSummary)<td class="text-right whitespace-nowrap {{ $summaryClass($summary($amounts)) }}">{{ Format::money($summary($amounts)) }}</td>@endif
                </tr>
                @endforeach
            @php($subtotals = collect($columns)->map(fn ($report) => ($report[$key][$section] ?? collect())->sum('amount')))
            <tr class="font-semibold text-slate-900">
                <td class="text-right">Sub Total</td>
                @foreach ($subtotals as $amount)<td class="border-t border-slate-300 text-right whitespace-nowrap">{{ Format::money($amount) }}</td>@endforeach
                @if ($hasSummary)<td class="border-t border-slate-300 text-right whitespace-nowrap {{ $summaryClass($summary($subtotals)) }}">{{ Format::money($summary($subtotals)) }}</td>@endif
            </tr>
            @endforeach

        @php($totals = collect($columns)->pluck($totalKey))
        <tr class="bg-brand-50 font-bold text-brand-900">
            <td class="py-3!">TOTAL {{ $side }}</td>
            @foreach ($totals as $amount)<td class="text-right whitespace-nowrap">{{ Format::money($amount) }}</td>@endforeach
            @if ($hasSummary)<td class="text-right whitespace-nowrap">{{ Format::money($summary($totals)) }}</td>@endif
        </tr>
        @endforeach
    </table>

    @foreach ($unbalanced as $label => $report)
    <p class="border-t border-rose-100 bg-rose-50 px-5 py-3 text-sm font-medium text-rose-700">
        Neraca{{ $isConsolidated ? ' cabang ' . $label : '' }} belum seimbang, selisih Rp {{ Format::money($report['total_assets'] - $report['total_liabilities']) }}. Periksa jurnal yang debet dan kreditnya tidak sama.
    </p>
    @endforeach
</x-statement>
@endsection
