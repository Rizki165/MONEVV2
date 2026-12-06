@extends('layouts.app')

@section('title', 'Arus Kas Bulanan')

@php
    use App\Support\Format;

    $receipts = ['1. Penerimaan Pokok Pinjaman' => 'Angsuran Pokok', '2. Pendapatan' => 'Pendapatan', '3. Penerimaan Simpanan' => 'Simpanan', '4. Penerimaan Lainnya' => 'Lainnya'];
    $payments = ['1. Penyaluran Pinjaman' => 'Pencairan', '2. Beban' => 'Beban', '3. Penarikan Simpanan' => 'Simpanan', '4. Pengeluaran Lainnya' => 'Lainnya'];
    $amount = fn ($groups, $section) => $groups->get($section, collect())->sum('amount');
@endphp

@section('content')
<x-statement title="Arus Kas Bulanan" heading="Laporan Arus Kas" :period="'Tahun ' . $year">
    <x-slot:filter>
        <label><span class="field-label">Tahun</span><input type="number" name="tahun" min="2000" max="2100" value="{{ $year }}" class="input w-28"></label>
    </x-slot:filter>

    <table class="w-full border-collapse text-xs tabular-nums [&_td]:border [&_td]:border-slate-100 [&_td]:px-2.5 [&_td]:py-2 [&_th]:border [&_th]:border-slate-200 [&_th]:px-2.5 [&_th]:py-2 [&_th]:font-medium">
        <thead class="bg-slate-50 text-center text-slate-600">
            <tr><th rowspan="2">Bulan</th><th colspan="5">Kas Masuk</th><th colspan="5">Kas Keluar</th><th rowspan="2">Naik / Turun</th><th rowspan="2">SHU</th></tr>
            <tr>@foreach ([...$receipts, 'Jumlah', ...$payments, 'Jumlah'] as $label)<th>{{ $label }}</th>@endforeach</tr>
        </thead>
        <tbody class="text-right">
            @forelse ($months as $row)
            <tr>
                <td class="text-left font-medium text-slate-900">{{ $row['month']->copy()->locale('id')->translatedFormat('F') }}</td>
                @foreach (array_keys($receipts) as $section)<td>{{ Format::money($amount($row['cash']['receipts'], $section)) }}</td>@endforeach
                <td class="font-semibold text-slate-900">{{ Format::money($row['cash']['total_receipts']) }}</td>
                @foreach (array_keys($payments) as $section)<td>{{ Format::money($amount($row['cash']['payments'], $section)) }}</td>@endforeach
                <td class="font-semibold text-slate-900">{{ Format::money($row['cash']['total_payments']) }}</td>
                <td>{{ Format::money($row['cash']['total_receipts'] - $row['cash']['total_payments']) }}</td>
                <td class="font-semibold text-brand-700">{{ Format::money($row['profit']) }}</td>
            </tr>
            @empty
            <tr><td colspan="13" class="py-10! text-center text-slate-400">Tidak ada data.</td></tr>
            @endforelse
        </tbody>
    </table>
</x-statement>
@endsection
