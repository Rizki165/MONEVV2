@extends('layouts.app')

@section('title', 'Transaksi Harian')

@php
    use App\Support\Format;

    // Ringkasan per cabang. Rincian tiap transaksi dilihat dengan memilih satu cabang.
    $period = 'Tanggal ' . $from->format('d/m/Y') . ($from->isSameDay($until) ? '' : ' s/d ' . $until->format('d/m/Y')) . ' · menurut tanggal ' . ($byInputDate ? 'input' : 'pembukuan');
    $cash = fn ($report, string $key) => collect($report['days'])->isEmpty() && $key === 'closing'
        ? array_sum($report['opening'])
        : match ($key) {
            'opening' => array_sum($report['opening']),
            'debit' => collect($report['days'])->sum(fn ($day) => collect($day['movements'])->sum('debit')),
            'credit' => collect($report['days'])->sum(fn ($day) => collect($day['movements'])->sum('credit')),
            'closing' => array_sum(collect($report['days'])->last()['closing']),
            'count' => collect($report['days'])->sum(fn ($day) => $day['journals']->count()),
        };
    $summaryRows = [
        'Saldo awal kas dan bank' => fn ($report) => $cash($report, 'opening'),
        'Uang masuk' => fn ($report) => $cash($report, 'debit'),
        'Uang keluar' => fn ($report) => $cash($report, 'credit'),
        'Saldo akhir kas dan bank' => fn ($report) => $cash($report, 'closing'),
    ];
    // Rekap yang sama dengan kotak di bawah laporan satu cabang
    $recapRows = collect()
        ->merge(collect(collect($columns)->first()['installments'] ?? [])->map(fn ($line, $index) => ['Angsuran', $line['label'], fn ($report) => $report['installments'][$index]['amount']]))
        ->merge(collect(collect($columns)->first()['savings'] ?? [])->flatMap(fn ($line, $index) => [
            ['Simpanan', 'Setoran ' . $line['label'], fn ($report) => $report['savings'][$index]['in']],
            ['Simpanan', 'Penarikan ' . $line['label'], fn ($report) => $report['savings'][$index]['out']],
        ]))
        ->merge(collect(collect($columns)->first()['loans'] ?? [])->map(fn ($line, $index) => ['Pinjaman', $line['label'], fn ($report) => $report['loans'][$index]['amount']]));
    $width = count($columns) + 2;
@endphp

@section('content')
<x-statement title="Transaksi Harian" heading="Ringkasan Transaksi Harian" :period="$period" :consolidated="true" :unavailable="$unavailable">
    <x-slot:filter>
        <label><span class="field-label">Dari Tanggal</span><input type="date" name="dari" value="{{ $from->toDateString() }}" class="input"></label>
        <label><span class="field-label">Sampai Tanggal</span><input type="date" name="sampai" value="{{ $until->toDateString() }}" class="input"></label>
        <label><span class="field-label">Menurut Tanggal</span>
            <select name="menurut" class="input">
                <option value="input" @selected($byInputDate)>Input (saat dicatat)</option>
                <option value="pembukuan" @selected(! $byInputDate)>Pembukuan</option>
            </select>
        </label>
    </x-slot:filter>

    @if ($isShortened)
    <p class="border-b border-amber-100 bg-amber-50 px-5 py-2 text-xs text-amber-800 print:hidden">Laporan ini paling lama 31 hari sekali tampil, jadi dipotong sampai {{ $until->format('d/m/Y') }}.</p>
    @endif

    <table class="w-full text-sm tabular-nums [&_td]:px-5 [&_td]:py-1.5 [&_th]:px-5 [&_th]:py-2.5">
        <thead class="border-b border-slate-200 text-right text-xs text-slate-500">
            <tr>
                <th class="text-left font-semibold">Uraian</th>
                @foreach (array_keys($columns) as $label)<th class="font-semibold">{{ $label }}</th>@endforeach
                <th class="bg-slate-50 font-semibold text-slate-900">JUMLAH</th>
            </tr>
        </thead>

        <tr><td colspan="{{ $width }}" class="pt-4! font-semibold text-slate-900">KAS DAN BANK</td></tr>
        @foreach ($summaryRows as $label => $value)
        @php($amounts = collect($columns)->map($value)->values())
        <tr class="{{ str_starts_with($label, 'Saldo akhir') ? 'border-t border-slate-200 font-semibold text-slate-900' : '' }}">
            <td class="pl-9!">{{ $label }}</td>
            @foreach ($amounts as $amount)<td class="text-right whitespace-nowrap">{{ Format::money($amount) }}</td>@endforeach
            <td class="text-right font-semibold whitespace-nowrap text-slate-900">{{ Format::money($amounts->sum()) }}</td>
        </tr>
        @endforeach
        @php($counts = collect($columns)->map(fn ($report) => $cash($report, 'count'))->values())
        <tr class="text-slate-500">
            <td class="pl-9!">Jumlah transaksi</td>
            @foreach ($counts as $count)<td class="text-right">{{ number_format($count, 0, ',', '.') }}</td>@endforeach
            <td class="text-right font-semibold text-slate-900">{{ number_format($counts->sum(), 0, ',', '.') }}</td>
        </tr>

        @foreach ($recapRows->groupBy(0) as $group => $rows)
        <tr><td colspan="{{ $width }}" class="pt-4! font-semibold text-slate-900">{{ strtoupper($group) }}</td></tr>
            @foreach ($rows as [$groupName, $label, $value])
            @php($amounts = collect($columns)->map($value)->values())
            <tr class="{{ $amounts->every(fn ($amount) => $amount == 0) ? 'text-slate-400' : '' }}">
                <td class="pl-9!">{{ $label }}</td>
                @foreach ($amounts as $amount)<td class="text-right whitespace-nowrap">{{ Format::money($amount) }}</td>@endforeach
                <td class="text-right font-semibold whitespace-nowrap">{{ Format::money($amounts->sum()) }}</td>
            </tr>
            @endforeach
        @endforeach
    </table>
    <p class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500 print:hidden">Untuk melihat setiap transaksi, pilih cabangnya di bagian atas.</p>
</x-statement>
@endsection
