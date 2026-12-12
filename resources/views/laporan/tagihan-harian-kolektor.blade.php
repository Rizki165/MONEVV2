@extends('layouts.app')

@section('title', 'Rincian NPL')

@php
    use App\Support\Format;

    // Angka minus (realisasi kurang dari target) ditulis dalam kurung seperti di Excel
    $money = fn ($value) => $value == 0 ? '-' : ($value < 0 ? '(' . Format::money(abs($value)) . ')' : Format::money($value));
    $th = 'border border-slate-200 px-2.5 py-2 font-medium text-slate-600';
    $td = 'border border-slate-100 px-2.5 py-2';
    $num = $td . ' text-right whitespace-nowrap';
    $foot = 'border border-brand-100 px-2.5 py-2 text-right whitespace-nowrap';
    $monthName = strtoupper($date->copy()->locale('id')->translatedFormat('F'));

    // Lima tabel berbentuk sama, urutan seperti lembar RINCIAN NPL
    $amountTables = [
        [$target, 'Target Penerimaan', 'Total Pinjaman', 'Tagihan bulan ini untuk pinjaman yang sudah berjalan sebelum bulan ini.'],
        [$daily, 'Realisasi Harian', 'Pinjaman Lancar', 'Angsuran yang masuk tanggal ' . $date->format('d/m/Y') . '.'],
        [$monthly, 'Realisasi Bulanan', 'Pinjaman Lancar', 'Angsuran yang masuk 1 - ' . $date->format('d/m/Y') . '.'],
        [$lateToDate, 'Tagihan Terlambat s/d. Jatuh Tempo', 'Tagihan Terlambat Bulan ' . $monthName . ' Belum Bayar', 'Sudah lewat tanggal jatuh tempo bulan ini tetapi belum membayar.'],
        [$overdue, 'Tagihan Terlambat', 'Tagihan Terlambat Bulan ' . $monthName . ' Belum Bayar', 'Semua yang belum membayar bulan ini. Pokok dan bunga = realisasi bulanan dikurangi target; angka dalam kurung berarti kurang dari target.'],
    ];
@endphp

@section('content')
<div class="space-y-6">
    <x-page-header title="Rincian NPL" description="Lembar tutup buku per kolektor: target, realisasi, tagihan terlambat, dan pinjaman baru." class="print:hidden">
        <a href="{{ route('keuangan.npl', ['tanggal' => $date->toDateString()]) }}" class="btn btn-secondary"><x-icon name="alert-circle" class="size-4" /> NPL</a>
        <x-export-button />
        <button type="button" onclick="window.print()" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Cetak</button>
    </x-page-header>

    <form method="GET" class="card flex flex-wrap items-end gap-3 p-5 print:hidden">
        <label><span class="field-label">Per Tanggal</span><input type="date" name="tanggal" value="{{ $date->toDateString() }}" class="input"></label>
        <button type="submit" class="btn btn-primary">Proses</button>
    </form>

    <div data-export class="card overflow-hidden print:rounded-none print:border-0 print:shadow-none">
        <x-report-heading title="Laporan Tagihan Harian per Kolektor" :period="'Tutup buku bulan ' . Format::period($date) . ' · posisi ' . $date->format('d/m/Y')" />

        <div class="space-y-8 p-5">
            @foreach ($amountTables as [$rows, $title, $group, $hint])
            <section>
                <h2 data-export-text class="text-sm font-semibold text-slate-900 uppercase">{{ $title }}</h2>
                <p class="mb-2 text-xs text-slate-500">{{ $hint }}</p>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-xs tabular-nums">
                        <thead class="bg-slate-50 text-center">
                            <tr>
                                <th rowspan="2" class="{{ $th }}">Kolektor</th>
                                <th colspan="6" class="{{ $th }} bg-brand-50 text-brand-900">{{ $group }}</th>
                                <th rowspan="2" class="{{ $th }}">Saldo Pinjaman</th>
                            </tr>
                            <tr>
                                @foreach (['Org', 'Jumlah Pinjaman', 'Sisa Pinjaman', 'Pokok', 'Bunga', 'Jumlah'] as $label)
                                <th class="{{ $th }}">{{ $label }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $collector => $row)
                            <tr class="hover:bg-brand-50/40 {{ $row['people'] === 0 ? 'text-slate-400' : '' }}">
                                <td class="{{ $td }} font-medium">{{ $collector }}</td>
                                <td class="{{ $num }}">{{ $row['people'] ?: '-' }}</td>
                                @foreach (['amount', 'opening', 'principal', 'interest', 'total'] as $field)
                                <td class="{{ $num }}">{{ $money($row[$field]) }}</td>
                                @endforeach
                                <td class="{{ $num }} font-semibold text-slate-900">{{ $money($row['closing']) }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="bg-brand-50 font-semibold text-brand-900">
                                <td class="border border-brand-100 px-2.5 py-2 text-center">JUMLAH</td>
                                <td class="{{ $foot }}">{{ $rows->sum('people') ?: '-' }}</td>
                                @foreach (['amount', 'opening', 'principal', 'interest', 'total', 'closing'] as $field)
                                <td class="{{ $foot }}">{{ $money($rows->sum($field)) }}</td>
                                @endforeach
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>
            @endforeach

            <section>
                <h2 data-export-text class="text-sm font-semibold text-slate-900 uppercase">Pinjaman</h2>
                <p class="mb-2 text-xs text-slate-500">Pinjaman yang dicairkan 1 - {{ $date->format('d/m/Y') }}.</p>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-xs tabular-nums">
                        <thead class="bg-slate-50 text-center">
                            <tr>
                                <th rowspan="2" class="{{ $th }}">Kolektor</th>
                                <th colspan="4" class="{{ $th }} bg-brand-50 text-brand-900">Pinjaman Bulan {{ $monthName }} {{ $date->year }}</th>
                                <th colspan="2" class="{{ $th }}">Jumlah</th>
                            </tr>
                            <tr>
                                @foreach (['Org', 'Baru', 'Org', 'Perpanjangan', 'Org', 'Jumlah Pinjaman'] as $label)
                                <th class="{{ $th }}">{{ $label }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($newLoans as $collector => $row)
                            <tr class="hover:bg-brand-50/40 {{ $row['people'] === 0 ? 'text-slate-400' : '' }}">
                                <td class="{{ $td }} font-medium">{{ $collector }}</td>
                                @foreach (['new_', 'extension_', ''] as $prefix)
                                <td class="{{ $num }}">{{ $row[$prefix . 'people'] ?: '-' }}</td>
                                <td class="{{ $num }}">{{ $money($row[$prefix . 'amount']) }}</td>
                                @endforeach
                            </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="bg-brand-50 font-semibold text-brand-900">
                                <td class="border border-brand-100 px-2.5 py-2 text-center">JUMLAH</td>
                                @foreach (['new_', 'extension_', ''] as $prefix)
                                <td class="{{ $foot }}">{{ $newLoans->sum($prefix . 'people') ?: '-' }}</td>
                                <td class="{{ $foot }}">{{ $money($newLoans->sum($prefix . 'amount')) }}</td>
                                @endforeach
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>
        </div>
    </div>
</div>
@endsection
