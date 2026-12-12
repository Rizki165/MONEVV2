@extends('layouts.app')

@section('title', 'Arus Kas')

@php
    use App\Support\Format;

    // Satu kolom untuk cabang yang dibuka, atau satu kolom per cabang di Konsolidasi (ditambah kolom jumlah)
    $width = count($columns) + ($isConsolidated ? 2 : 1);
    $blocks = [
        ['SALDO AWAL KAS DAN SETARA KAS', fn ($report) => collect(['' => $report['opening']]), fn ($report) => $report['opening']->sum('amount')],
        ['PENERIMAAN', fn ($report) => $report['receipts'], fn ($report) => $report['total_receipts']],
        ['PENGELUARAN', fn ($report) => $report['payments'], fn ($report) => $report['total_payments']],
        ['SALDO AKHIR KAS DAN SETARA KAS', fn ($report) => collect(['' => $report['closing']]), fn ($report) => $report['closing']->sum('amount')],
    ];
    // Gabungan baris dari semua kolom, karena perkiraan yang terisi tiap cabang bisa berbeda
    $sectionsOf = fn ($sections) => collect($columns)
        ->flatMap(fn ($report) => $sections($report)->keys())
        ->unique()
        ->sort()
        ->mapWithKeys(fn ($section) => [$section => collect($columns)->flatMap(fn ($report) => $sections($report)->get($section, collect()))->pluck('label')->unique()->values()]);
    $amountOf = fn ($report, $sections, $section, $label) => $sections($report)->get($section, collect())->where('label', $label)->sum('amount');
    $cells = function ($amounts) use ($isConsolidated) {
        return $isConsolidated ? $amounts->push($amounts->sum()) : $amounts;
    };
@endphp

@section('content')
<x-statement title="Arus Kas" heading="Laporan Arus Kas (Bulanan)" :month="$month" :consolidated="$isConsolidated" :unavailable="$unavailable">
    <table class="w-full text-sm tabular-nums [&_td]:px-5 [&_td]:py-1.5 [&_th]:px-5 [&_th]:py-2.5">
        @if ($isConsolidated)
        <thead class="border-b border-slate-200 text-right text-xs text-slate-500">
            <tr>
                <th class="text-left font-semibold">Uraian</th>
                @foreach (array_keys($columns) as $label)<th class="font-semibold">{{ $label }}</th>@endforeach
                <th class="bg-slate-50 font-semibold text-slate-900">JUMLAH</th>
            </tr>
        </thead>
        @endif

        @foreach ($blocks as [$heading, $sections, $total])
        <tr><td colspan="{{ $width }}" class="pt-5! text-base font-bold text-slate-900">{{ $heading }}</td></tr>
            @foreach ($sectionsOf($sections) as $section => $labels)
                @if ($section)
                <tr class="font-semibold text-slate-700">
                    <td class="pt-3!">{{ substr($section, 3) }}</td>
                    @foreach ($cells(collect($columns)->map(fn ($report) => $sections($report)->get($section, collect())->sum('amount'))->values()) as $amount)<td class="pt-3! text-right whitespace-nowrap">{{ Format::money($amount) }}</td>@endforeach
                </tr>
                @endif
                @foreach ($labels as $label)
                <tr class="text-slate-600">
                    <td class="pl-9!">{{ $label }}</td>
                    @foreach ($cells(collect($columns)->map(fn ($report) => $amountOf($report, $sections, $section, $label))->values()) as $amount)<td class="text-right whitespace-nowrap">{{ Format::money($amount) }}</td>@endforeach
                </tr>
                @endforeach
            @endforeach
        <tr class="border-t border-slate-200 bg-slate-50 font-semibold text-slate-900">
            <td>JUMLAH {{ $heading }}</td>
            @foreach ($cells(collect($columns)->map($total)->values()) as $amount)<td class="text-right whitespace-nowrap">{{ Format::money($amount) }}</td>@endforeach
        </tr>
        @endforeach
        <tr class="bg-brand-50 text-base font-bold text-brand-900">
            <td class="py-3!">NAIK / TURUN</td>
            @foreach ($cells(collect($columns)->map(fn ($report) => $report['closing']->sum('amount') - $report['opening']->sum('amount'))->values()) as $amount)<td class="text-right whitespace-nowrap">{{ Format::money($amount) }}</td>@endforeach
        </tr>
    </table>
</x-statement>
@endsection
