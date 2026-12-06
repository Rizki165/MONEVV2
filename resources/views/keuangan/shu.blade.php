@extends('layouts.app')

@section('title', 'SHU')

@php
    use App\Support\Format;
@endphp

@section('content')
<x-statement title="Sisa Hasil Usaha (SHU)" :month="$month">
    <table class="w-full text-sm tabular-nums [&_td]:px-5 [&_td]:py-1.5">
        @foreach (collect(['PENDAPATAN' => $report['income']])->merge($report['expenses']) as $section => $lines)
        <tr><td colspan="2" class="pt-4! font-semibold text-slate-900">{{ $section }}</td></tr>
            @foreach ($lines as $line)
            <tr class="{{ $line['amount'] == 0 ? 'text-slate-400' : '' }}"><td class="pl-9!">{{ $line['label'] }}</td><td class="text-right">{{ Format::money($line['amount']) }}</td></tr>
            @endforeach
        <tr class="font-semibold text-slate-900"><td>JUMLAH {{ $section }}</td><td class="border-t border-slate-300 text-right">{{ Format::money($lines->sum('amount')) }}</td></tr>
        @endforeach
        <tr class="border-t border-slate-200 font-semibold text-slate-900"><td class="py-3!">TOTAL BEBAN</td><td class="text-right">{{ Format::money($report['total_expense']) }}</td></tr>
        <tr class="bg-brand-50 text-base font-bold text-brand-900"><td class="py-3!">SHU</td><td class="text-right">{{ Format::money($report['profit']) }}</td></tr>
    </table>
</x-statement>
@endsection
