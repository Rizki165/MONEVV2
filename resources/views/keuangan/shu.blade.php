@extends('layouts.app')

@section('title', 'SHU')

@php
    use App\Support\Format;

    // Kolom = bulan (perbandingan) atau cabang (gabungan pimpinan). Kolom terakhir: naik/turun atau jumlah semua cabang.
    // Laporan bulanan (Januari s/d bulan terpilih) mengirim $summaryMode sendiri: SHU dijumlah, neraca tanpa kolom ringkasan
    $monthly ??= false;
    $summaryMode ??= $isConsolidated ? 'jumlah' : (count($columns) > 1 ? 'selisih' : null);
    $hasSummary = ! in_array($summaryMode, [null, 'tanpa'], true);
    $hasHeader = $hasSummary || count($columns) > 1;
    $width = count($columns) + ($hasSummary ? 2 : 1);
    $summary = fn ($amounts) => $summaryMode === 'jumlah' ? $amounts->sum() : $amounts->last() - $amounts->first();
    // Pendapatan naik itu baik (hijau), beban naik itu buruk (merah)
    $summaryClass = fn ($value, $isExpense = false) => $summaryMode === 'jumlah'
        ? 'font-semibold text-slate-900'
        : ($value == 0 ? 'text-slate-400' : (($value > 0) !== $isExpense ? 'text-emerald-700' : 'text-rose-600'));

    // Gabungan akun dari semua kolom, supaya akun yang hanya terisi di salah satu kolom tetap muncul
    $sections = collect($columns)
        ->map(fn ($report) => collect(['PENDAPATAN' => $report['income']])->merge($report['expenses']))
        ->reduce(fn ($all, $report) => $report->map(fn ($lines, $name) => $lines->keyBy('code')->union($all[$name] ?? []))->union($all), collect())
        ->map(fn ($lines) => collect($lines)->sortBy('code'));
    $amount = fn ($report, $section, $code) => collect(['PENDAPATAN' => $report['income']])->merge($report['expenses'])->get($section, collect())->firstWhere('code', $code)['amount'] ?? 0;
@endphp

@section('content')
<x-statement :title="$monthly ? 'Sisa Hasil Usaha (SHU) Bulanan' : 'Sisa Hasil Usaha (SHU)'" :period="$monthly ? 'Januari s/d ' . \App\Support\Format::period($month) : null" :wide="$monthly" :month="$month" :comparable="! $monthly" :compare="$compare" :choice="$choice" :consolidated="$isConsolidated" :unavailable="$unavailable">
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

        @foreach ($sections as $section => $lines)
        @php($isExpense = $section !== 'PENDAPATAN')
        <tr><td colspan="{{ $width }}" class="pt-4! font-semibold text-slate-900">{{ $section }}</td></tr>
            @foreach ($lines as $code => $line)
            @php($amounts = collect($columns)->map(fn ($report) => $amount($report, $section, $code)))
            <tr class="{{ $amounts->every(fn ($value) => $value == 0) ? 'text-slate-400' : '' }}">
                <td class="pl-9!">{{ $line['label'] }}</td>
                @foreach ($amounts as $value)<td class="text-right whitespace-nowrap">{{ Format::money($value) }}</td>@endforeach
                @if ($hasSummary)<td class="text-right whitespace-nowrap {{ $summaryClass($summary($amounts), $isExpense) }}">{{ Format::money($summary($amounts)) }}</td>@endif
            </tr>
            @endforeach
        @php($subtotals = collect($columns)->map(fn ($report) => collect(['PENDAPATAN' => $report['income']])->merge($report['expenses'])->get($section, collect())->sum('amount')))
        <tr class="font-semibold text-slate-900">
            <td>JUMLAH {{ $section }}</td>
            @foreach ($subtotals as $value)<td class="border-t border-slate-300 text-right whitespace-nowrap">{{ Format::money($value) }}</td>@endforeach
            @if ($hasSummary)<td class="border-t border-slate-300 text-right whitespace-nowrap {{ $summaryClass($summary($subtotals), $isExpense) }}">{{ Format::money($summary($subtotals)) }}</td>@endif
        </tr>
        @endforeach

        @foreach ([['TOTAL BEBAN', 'total_expense', 'border-t border-slate-200 font-semibold text-slate-900'], ['SHU', 'profit', 'bg-brand-50 text-base font-bold text-brand-900']] as [$label, $key, $class])
        @php($totals = collect($columns)->pluck($key))
        <tr class="{{ $class }}">
            <td class="py-3!">{{ $label }}</td>
            @foreach ($totals as $value)<td class="text-right whitespace-nowrap">{{ Format::money($value) }}</td>@endforeach
            @if ($hasSummary)<td class="text-right whitespace-nowrap {{ $isConsolidated ? '' : $summaryClass($summary($totals), $key === 'total_expense') }}">{{ Format::money($summary($totals)) }}</td>@endif
        </tr>
        @endforeach
    </table>
</x-statement>
@endsection
