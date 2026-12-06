@extends('layouts.app')

@section('title', $isComparison ? 'Neraca Komparasi' : 'Neraca')

@php
    use App\Support\Format;

    $current = collect($columns)->last();
    $sides = ['AKTIVA' => ['assets', 'total_assets'], 'PASIVA' => ['liabilities', 'total_liabilities']];
    $width = count($columns) + ($isComparison ? 2 : 1);
    $change = fn ($amounts) => $amounts->last() - $amounts->first();
    $changeClass = fn ($value) => $value < 0 ? 'text-rose-600' : ($value > 0 ? 'text-emerald-700' : 'text-slate-400');
@endphp

@section('content')
<x-statement :title="$isComparison ? 'Neraca Komparasi' : 'Neraca'" :month="$month" :period="$isYearly ? 'Tahun ' . $month->year : null">
    @if ($isComparison)
    <x-slot:filter>
        <div x-data="{ period: @js($isYearly ? 'tahun' : 'bulan') }" class="flex flex-wrap items-end gap-3">
            <label><span class="field-label">Periode</span>
                <select name="periode" x-model="period" class="input"><option value="bulan">Bulan</option><option value="tahun">Tahun</option></select>
            </label>
            <label x-show="period === 'bulan'"><span class="field-label">Bulan</span><input type="month" name="bulan" value="{{ $month->format('Y-m') }}" class="input"></label>
            <label x-show="period === 'tahun'"><span class="field-label">Tahun</span><input type="number" name="tahun" min="2000" max="2100" value="{{ $month->year }}" class="input w-28"></label>
        </div>
    </x-slot:filter>
    @endif

    <table class="w-full text-sm tabular-nums [&_td]:px-5 [&_td]:py-1.5 [&_th]:px-5 [&_th]:py-2.5">
        @if ($isComparison)
        <thead class="border-b border-slate-200 text-right text-xs text-slate-500">
            <tr><th></th>@foreach (array_keys($columns) as $label)<th class="font-semibold">{{ $label }}</th>@endforeach<th class="font-semibold">Naik / Turun</th></tr>
        </thead>
        @endif

        @foreach ($sides as $side => [$key, $totalKey])
        <tr><td colspan="{{ $width }}" class="pt-5! text-base font-bold text-slate-900">{{ $side }}</td></tr>

            @foreach ($current[$key] as $section => $lines)
            <tr><td colspan="{{ $width }}" class="pt-3! font-semibold text-slate-900">{{ $section }}</td></tr>
                @foreach ($lines as $line)
                @php($amounts = collect($columns)->map(fn ($report) => $report[$key][$section]->firstWhere('code', $line['code'])['amount'] ?? 0))
                @continue($amounts->every(fn ($amount) => $amount == 0))
                <tr>
                    <td class="pl-9!">{{ $line['label'] }}</td>
                    @foreach ($amounts as $amount)<td class="text-right">{{ Format::money($amount) }}</td>@endforeach
                    @if ($isComparison)<td class="text-right {{ $changeClass($change($amounts)) }}">{{ Format::money($change($amounts)) }}</td>@endif
                </tr>
                @endforeach
            @php($subtotals = collect($columns)->map(fn ($report) => $report[$key][$section]->sum('amount')))
            <tr class="font-semibold text-slate-900">
                <td class="text-right">Sub Total</td>
                @foreach ($subtotals as $amount)<td class="border-t border-slate-300 text-right">{{ Format::money($amount) }}</td>@endforeach
                @if ($isComparison)<td class="border-t border-slate-300 text-right {{ $changeClass($change($subtotals)) }}">{{ Format::money($change($subtotals)) }}</td>@endif
            </tr>
            @endforeach

        @php($totals = collect($columns)->pluck($totalKey))
        <tr class="bg-brand-50 font-bold text-brand-900">
            <td class="py-3!">TOTAL {{ $side }}</td>
            @foreach ($totals as $amount)<td class="text-right">{{ Format::money($amount) }}</td>@endforeach
            @if ($isComparison)<td class="text-right">{{ Format::money($change($totals)) }}</td>@endif
        </tr>
        @endforeach
    </table>

    @if (abs($current['total_assets'] - $current['total_liabilities']) >= 1)
    <p class="border-t border-rose-100 bg-rose-50 px-5 py-3 text-sm font-medium text-rose-700">
        Neraca belum seimbang, selisih Rp {{ Format::money($current['total_assets'] - $current['total_liabilities']) }}. Periksa jurnal yang debet dan kreditnya tidak sama.
    </p>
    @endif
</x-statement>
@endsection
