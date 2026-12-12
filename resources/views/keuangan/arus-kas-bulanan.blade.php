@extends('layouts.app')

@section('title', 'Arus Kas Bulanan')

@php
    use App\Support\Format;

    // [kunci, judul kolom, warna]. Kolom hijau = jumlah, kuning = selisih, seperti laporan arus kas lama.
    $groups = [
        'Saldo Akhir Bulan' => [['cash', 'Saldo Kas'], ['bank', 'Saldo Bank']],
        'Kas Masuk' => [
            ['principal', 'Angsuran Pokok'], ['savings_in', 'Penerimaan Simpanan'], ['loans_received', 'Pinjaman Diterima'], ['income', 'Pendapatan'],
            ['principal_and_income', 'Jumlah Angs. Pokok & Pendapatan', 'sum'], ['total_in', 'Total Kas Masuk', 'total'],
        ],
        'Kas Keluar' => [
            ['disbursed', 'Pencairan Pinjaman'], ['withdrawals', 'Penarikan Simpanan'], ['debt_principal', 'Angsuran Pinjaman LPDB'], ['debt_interest', 'Bunga Pinjaman LPDB'],
            ['debt_service', 'Angs. LPDB Pokok & Bunga', 'sum'], ['operating', 'By. Operasional & Gaji'], ['savings_interest', 'Bunga Simpanan'], ['expenses', 'Biaya'], ['total_out', 'Jumlah Kas Keluar', 'total'],
        ],
        '' => [['profit', 'SHU', 'total'], ['income_after_interest', 'Selisih Pendapatan & Bunga LPDB', 'difference'], ['surplus', 'Selisih Angs. Pokok, Pendapatan & Bayar LPDB', 'difference']],
    ];
    $columns = collect($groups)->flatten(1);
    $tone = fn (?string $kind) => match ($kind) {
        'sum' => 'bg-emerald-50',
        'total' => 'bg-emerald-50 font-semibold text-slate-900',
        'difference' => 'bg-amber-50 font-semibold text-slate-900',
        default => '',
    };
@endphp

@section('content')
<x-statement title="Arus Kas Bulanan" heading="Laporan Arus Kas" :period="'Tahun ' . $year . ($isConsolidated ? ' · jumlah ' . implode(', ', $branchNames) : '')" wide :consolidated="$isConsolidated" :unavailable="$unavailable">
    <x-slot:filter>
        <label><span class="field-label">Tahun</span><input type="number" name="tahun" min="2000" max="2100" value="{{ $year }}" class="input w-28"></label>
    </x-slot:filter>

    <table class="w-full border-collapse text-xs tabular-nums [&_td]:border [&_td]:border-slate-100 [&_td]:px-2.5 [&_td]:py-2 [&_th]:border [&_th]:border-slate-200 [&_th]:px-2.5 [&_th]:py-2 [&_th]:font-medium">
        <thead class="bg-slate-50 text-center text-slate-600">
            <tr>
                <th rowspan="2" class="sticky left-0 bg-slate-50">Bulan</th>
                @foreach ($groups as $label => $items)
                    @if ($label)
                    <th colspan="{{ count($items) }}">{{ $label }}</th>
                    @else
                        @foreach ($items as [$key, $title, $kind])
                        <th rowspan="2" class="min-w-28 {{ $tone($kind) }}">{{ $title }}</th>
                        @endforeach
                    @endif
                @endforeach
            </tr>
            <tr>
                @foreach (collect($groups)->except('')->flatten(1) as $column)
                <th class="min-w-28 {{ $tone($column[2] ?? null) }}">{{ $column[1] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="text-right">
            @forelse ($months as $row)
            <tr>
                <td class="sticky left-0 bg-white text-left font-medium text-slate-900">{{ $row['month']->copy()->locale('id')->translatedFormat('F') }}</td>
                @foreach ($columns as $column)
                <td class="{{ $tone($column[2] ?? null) }}">{{ Format::money($row[$column[0]]) }}</td>
                @endforeach
            </tr>
            @empty
            <tr><td colspan="{{ $columns->count() + 1 }}" class="py-10! text-center text-slate-400">Tidak ada data.</td></tr>
            @endforelse
        </tbody>
        @if ($months->isNotEmpty())
        <tfoot class="bg-slate-50 text-right font-semibold text-slate-900">
            <tr>
                <td class="sticky left-0 bg-slate-50 text-left">Jumlah</td>
                @foreach ($columns as $column)
                {{-- Saldo tidak dijumlahkan, yang ditampilkan saldo bulan terakhir --}}
                <td class="{{ $tone($column[2] ?? null) }}">{{ Format::money(in_array($column[0], ['cash', 'bank'], true) ? $months->last()[$column[0]] : $months->sum($column[0])) }}</td>
                @endforeach
            </tr>
        </tfoot>
        @endif
    </table>
</x-statement>
@endsection
