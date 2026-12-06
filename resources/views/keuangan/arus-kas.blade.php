@extends('layouts.app')

@section('title', 'Arus Kas')

@php
    use App\Support\Format;

    $opening = $report['opening']->sum('amount');
    $closing = $report['closing']->sum('amount');
@endphp

@section('content')
<x-statement title="Arus Kas" heading="Laporan Arus Kas (Bulanan)" :month="$month">
    <table class="w-full text-sm tabular-nums [&_td]:px-5 [&_td]:py-1.5">
        @foreach ([
            ['SALDO AWAL KAS DAN SETARA KAS', collect(['' => $report['opening']]), $opening],
            ['PENERIMAAN', $report['receipts'], $report['total_receipts']],
            ['PENGELUARAN', $report['payments'], $report['total_payments']],
            ['SALDO AKHIR KAS DAN SETARA KAS', collect(['' => $report['closing']]), $closing],
        ] as [$heading, $sections, $total])
        <tr><td colspan="2" class="pt-5! text-base font-bold text-slate-900">{{ $heading }}</td></tr>
            @foreach ($sections as $section => $lines)
                @if ($section)
                <tr class="font-semibold text-slate-700"><td class="pt-3!">{{ substr($section, 3) }}</td><td class="pt-3! text-right">{{ Format::money($lines->sum('amount')) }}</td></tr>
                @endif
                @foreach ($lines as $line)
                <tr><td class="pl-9! text-slate-600">{{ $line['label'] }}</td><td class="text-right text-slate-600">{{ Format::money($line['amount']) }}</td></tr>
                @endforeach
            @endforeach
        <tr class="border-t border-slate-200 bg-slate-50 font-semibold text-slate-900"><td>JUMLAH {{ $heading }}</td><td class="text-right">{{ Format::money($total) }}</td></tr>
        @endforeach
        <tr class="bg-brand-50 text-base font-bold text-brand-900"><td class="py-3!">NAIK / TURUN</td><td class="text-right">{{ Format::money($closing - $opening) }}</td></tr>
    </table>
</x-statement>
@endsection
