@extends('layouts.app')

@section('title', 'Transaksi Harian')

@php
    use App\Support\Format;

    $accounts = $report['accounts'];
    $isSingleDay = $from->isSameDay($until);
    $period = 'Tanggal ' . $from->format('d/m/Y') . ($isSingleDay ? '' : ' s/d ' . $until->format('d/m/Y')) . ' · menurut tanggal ' . ($byInputDate ? 'input' : 'pembukuan');
    $money = fn (float $value): string => abs($value) >= 0.5 ? Format::money($value) : '-';
    $totals = $accounts->keys()->mapWithKeys(fn (string $code) => [$code => [
        'debit' => $report['days']->sum(fn (array $day) => $day['movements'][$code]['debit']),
        'credit' => $report['days']->sum(fn (array $day) => $day['movements'][$code]['credit']),
    ]]);
    $closing = $report['days']->isNotEmpty() ? $report['days']->last()['closing'] : $report['opening'];
@endphp

@section('content')
<x-statement title="Transaksi Harian" heading="Laporan Transaksi Harian" :period="$period" wide>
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

    <table class="w-full border-collapse text-xs tabular-nums [&_td]:border [&_td]:border-slate-100 [&_td]:px-2 [&_td]:py-1.5 [&_th]:border [&_th]:border-slate-200 [&_th]:px-2 [&_th]:py-2 [&_th]:font-medium">
        <thead class="bg-slate-50 text-center text-slate-600">
            <tr>
                <th rowspan="2">No</th>
                <th colspan="2">Diinput</th>
                <th rowspan="2">Tanggal Pembukuan</th>
                <th rowspan="2">Nomor Bukti</th>
                <th rowspan="2">No. Akun</th>
                <th rowspan="2" class="min-w-56">Keterangan</th>
                <th rowspan="2">Rincian</th>
                <th rowspan="2">Jumlah</th>
                <th rowspan="2">Lewat</th>
                @foreach ($accounts as $name)
                <th colspan="2">{{ $name }}</th>
                @endforeach
            </tr>
            <tr>
                <th>Tanggal</th><th>Jam</th>
                @foreach ($accounts as $name)
                <th class="min-w-24">Debit</th><th class="min-w-24">Kredit</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            <tr class="font-semibold text-slate-900">
                <td colspan="10" class="text-right">SALDO AWAL</td>
                @foreach ($accounts->keys() as $code)
                <td class="bg-amber-100 text-right">{{ $report['opening'][$code] >= 0 ? $money($report['opening'][$code]) : '-' }}</td>
                <td class="bg-amber-100 text-right">{{ $report['opening'][$code] < 0 ? $money(-$report['opening'][$code]) : '-' }}</td>
                @endforeach
            </tr>

            @php($number = 0)
            @forelse ($report['days'] as $day)
                @foreach ($day['journals'] as $journal)
                <tr class="border-t-2 border-slate-200">
                    <td class="text-center">{{ ++$number }}</td>
                    <td class="text-center whitespace-nowrap">{{ $journal['input_at']?->format('d/m/Y') }}</td>
                    <td class="text-center">{{ $journal['input_at']?->format('H.i.s') }}</td>
                    <td class="text-center whitespace-nowrap">{{ $journal['booked_at']->format('d/m/Y') }}</td>
                    <td class="text-center whitespace-nowrap">{{ $journal['number'] }}</td>
                    <td class="text-center whitespace-nowrap">{{ $journal['account'] }}</td>
                    <td class="font-medium text-slate-900">{{ $journal['description'] }}</td>
                    <td></td>
                    <td class="text-right font-medium text-slate-900">{{ $money($journal['amount']) }}</td>
                    <td class="text-center">{{ $journal['via'] }}</td>
                    @foreach ($accounts->keys() as $code)
                    <td class="text-right">{{ ($journal['cash'][$code]['debit'] ?? 0) > 0 ? Format::money($journal['cash'][$code]['debit']) : '' }}</td>
                    <td class="text-right">{{ ($journal['cash'][$code]['credit'] ?? 0) > 0 ? Format::money($journal['cash'][$code]['credit']) : '' }}</td>
                    @endforeach
                </tr>
                    @foreach ($journal['details'] as $detail)
                    <tr class="text-slate-600">
                        <td colspan="5"></td>
                        <td class="text-center whitespace-nowrap">{{ $detail['account'] }}</td>
                        <td class="pl-5!">{{ $detail['description'] }}</td>
                        <td class="text-right">{{ $money($detail['amount']) }}</td>
                        <td colspan="{{ 2 + $accounts->count() * 2 }}"></td>
                    </tr>
                    @endforeach
                @endforeach

                @foreach ([
                    ['Saldo Awal', fn (string $code) => [$day['opening'][$code], null]],
                    ['Mutasi Debit / Kredit', fn (string $code) => [$day['movements'][$code]['debit'], $day['movements'][$code]['credit']]],
                    ['Saldo Akhir', fn (string $code) => [$day['closing'][$code], null]],
                ] as [$label, $values])
                <tr class="bg-emerald-50 font-semibold text-slate-900">
                    <td colspan="10" class="text-right">{{ strtoupper($label) }} {{ $day['date']->format('d-m-Y') }}</td>
                    @foreach ($accounts->keys() as $code)
                        @php([$debit, $credit] = $values($code))
                        @if ($credit === null)
                        <td class="text-right">{{ $debit >= 0 ? $money($debit) : '-' }}</td>
                        <td class="text-right">{{ $debit < 0 ? $money(-$debit) : '-' }}</td>
                        @else
                        <td class="text-right">{{ $money($debit) }}</td>
                        <td class="text-right">{{ $money($credit) }}</td>
                        @endif
                    @endforeach
                </tr>
                @endforeach
            @empty
            <tr><td colspan="{{ 10 + $accounts->count() * 2 }}" class="py-10! text-center text-slate-400">Tidak ada transaksi pada tanggal ini.</td></tr>
            @endforelse

            @if ($report['days']->count() > 1)
            <tr class="bg-slate-100 font-semibold text-slate-900">
                <td colspan="10" class="text-right">MUTASI DEBIT / KREDIT SELURUH PERIODE</td>
                @foreach ($accounts->keys() as $code)
                <td class="text-right">{{ $money($totals[$code]['debit']) }}</td>
                <td class="text-right">{{ $money($totals[$code]['credit']) }}</td>
                @endforeach
            </tr>
            <tr class="bg-slate-100 font-semibold text-slate-900">
                <td colspan="10" class="text-right">SALDO AKHIR PERIODE</td>
                @foreach ($accounts->keys() as $code)
                <td class="text-right">{{ $closing[$code] >= 0 ? $money($closing[$code]) : '-' }}</td>
                <td class="text-right">{{ $closing[$code] < 0 ? $money(-$closing[$code]) : '-' }}</td>
                @endforeach
            </tr>
            @endif
        </tbody>
    </table>

    {{-- Rekap di bawah laporan --}}
    <div class="grid gap-4 border-t border-slate-100 p-5 text-xs md:grid-cols-3 print:grid-cols-3">
        <section class="rounded-xl border border-slate-200">
            <h3 class="border-b border-slate-200 bg-sky-50 px-3 py-2 text-center font-semibold text-slate-900">Rincian Angsuran</h3>
            <dl class="divide-y divide-slate-100 [&>div]:flex [&>div]:justify-between [&>div]:px-3 [&>div]:py-1.5">
                @foreach ($report['installments'] as $line)
                <div><dt>{{ $line['label'] }}</dt><dd class="tabular-nums">{{ $money($line['amount']) }}</dd></div>
                @endforeach
                <div class="font-semibold text-slate-900"><dt>Total Angsuran</dt><dd class="tabular-nums">{{ $money($report['installments']->sum('amount')) }}</dd></div>
            </dl>
        </section>

        <section class="rounded-xl border border-slate-200">
            <h3 class="border-b border-slate-200 bg-sky-50 px-3 py-2 text-center font-semibold text-slate-900">Rincian Simpanan &amp; Penarikan</h3>
            <table class="w-full tabular-nums [&_td]:px-3 [&_td]:py-1.5 [&_th]:px-3 [&_th]:py-1.5">
                <thead class="text-slate-500"><tr><th></th><th class="text-right font-medium">Setor</th><th class="text-right font-medium">Tarik</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($report['savings'] as $line)
                    <tr><td>{{ $line['label'] }}</td><td class="text-right">{{ $money($line['in']) }}</td><td class="text-right">{{ $money($line['out']) }}</td></tr>
                    @endforeach
                    <tr class="font-semibold text-slate-900"><td>Total</td><td class="text-right">{{ $money($report['savings']->sum('in')) }}</td><td class="text-right">{{ $money($report['savings']->sum('out')) }}</td></tr>
                </tbody>
            </table>
        </section>

        <section class="rounded-xl border border-slate-200">
            <h3 class="border-b border-slate-200 bg-sky-50 px-3 py-2 text-center font-semibold text-slate-900">Pinjaman &amp; Pendapatan</h3>
            <dl class="divide-y divide-slate-100 [&>div]:flex [&>div]:justify-between [&>div]:px-3 [&>div]:py-1.5">
                @foreach ($report['loans'] as $line)
                <div><dt>{{ $line['label'] }}</dt><dd class="tabular-nums">{{ $money($line['amount']) }}</dd></div>
                @endforeach
            </dl>
        </section>
    </div>
</x-statement>
@endsection
