@extends('layouts.app')

@section('title', 'NPL')

@php
    use App\Support\CollectorDailyReport;
    use App\Support\Format;
    use App\Support\LoanPortfolio;

    $money = fn ($value) => $value == 0 ? '-' : Format::money($value);
    $count = fn ($value) => $value ?: '-';
    $th = 'border border-slate-200 px-2.5 py-2 font-medium text-slate-600';
    $num = 'border border-slate-100 px-2.5 py-2 text-right whitespace-nowrap';
    $foot = 'border border-brand-100 px-2.5 py-2 text-right whitespace-nowrap';
    $total = CollectorDailyReport::sumQuality($rows->values());
    $ratio = fn (array $row) => $row['balance'] > 0 ? str_replace('.', ',', number_format($row['npl_balance'] / $row['balance'] * 100, 2)) . '%' : '-';
    $period = 'Tutup buku bulan ' . Format::period($date) . ' · posisi ' . $date->format('d/m/Y');
@endphp

@section('content')
<div class="space-y-6">
    <x-page-header title="NPL (Kualitas Pinjaman)" :description="$isConsolidated ? 'Kualitas pinjaman setiap cabang pada tanggal yang sama.' : 'Kualitas pinjaman tiap kolektor menurut lama terlambat sejak angsuran tertua yang belum dibayar.'" class="print:hidden">
        @unless ($isConsolidated)
        <a href="{{ route('laporan.tagihan-harian-kolektor', ['tanggal' => $date->toDateString()]) }}" class="btn btn-secondary"><x-icon name="file-bar-chart" class="size-4" /> Rincian NPL</a>
        @endunless
        <x-export-button />
        <button type="button" onclick="window.print()" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Cetak</button>
    </x-page-header>

    <form method="GET" class="card flex flex-wrap items-end gap-3 p-5 print:hidden">
        <label><span class="field-label">Per Tanggal</span><input type="date" name="tanggal" value="{{ $date->toDateString() }}" class="input"></label>
        <button type="submit" class="btn btn-primary">Proses</button>
    </form>

    @if ($unavailable->isNotEmpty())
    <p class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 print:hidden">Database cabang {{ $unavailable->map(fn ($code) => \App\Support\Branch::name($code))->implode(', ') }} tidak bisa dibuka, jadi tidak ikut dalam laporan ini.</p>
    @endif

    <div class="grid gap-4 sm:grid-cols-3 print:hidden">
        <x-stat-card label="Saldo Pinjaman" :subtitle="$total['people'] . ' pinjaman'" :value="'Rp ' . Format::money($total['balance'])" icon="wallet" />
        <x-stat-card label="Pinjaman Bermasalah" :subtitle="$total['npl_people'] . ' pinjaman · kurang lancar, diragukan, macet'" :value="'Rp ' . Format::money($total['npl_balance'])" icon="alert-circle" />
        <x-stat-card label="Rasio NPL" subtitle="Pinjaman bermasalah ÷ saldo pinjaman" :value="$ratio($total)" icon="trending-up" />
    </div>

    <div data-export class="card overflow-hidden print:rounded-none print:border-0 print:shadow-none">
        @if ($isConsolidated)
        <div class="border-b border-slate-100 px-5 py-4 text-center">
            <p data-export-text class="text-xs font-semibold text-slate-700">KOPERASI SIMPAN PINJAM SEJAHTERA ABADI &middot; SEMUA CABANG</p>
            <p data-export-text class="mt-2 text-sm font-semibold tracking-wide text-slate-900 uppercase">Laporan Tagihan Harian per Kolektor</p>
            <p data-export-text class="mt-0.5 text-xs text-slate-500">{{ $period }}</p>
        </div>
        @else
        <x-report-heading title="Laporan Tagihan Harian per Kolektor" :period="$period" />
        @endif

        <div class="p-5">
            <h2 data-export-text class="mb-2 text-sm font-semibold text-slate-900 uppercase">Kwalitas Pinjaman</h2>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-xs tabular-nums">
                    <thead class="bg-slate-50 text-center">
                        <tr>
                            <th rowspan="2" class="{{ $th }}">{{ $isConsolidated ? 'Cabang' : 'Kolektor' }}</th>
                            <th colspan="3" class="{{ $th }} bg-brand-50 text-brand-900">Total Pinjaman</th>
                            @foreach (LoanPortfolio::QUALITY_BY_DAYS as $qualityName => $range)
                            <th colspan="2" class="{{ $th }} bg-brand-50 text-brand-900">{{ $qualityName }} ({{ $range }})</th>
                            @endforeach
                            <th colspan="2" class="{{ $th }} bg-brand-50 text-brand-900">Tidak Tertagih</th>
                            <th colspan="2" class="{{ $th }} bg-brand-50 text-brand-900">Saldo Pinjaman</th>
                        </tr>
                        <tr>
                            <th class="{{ $th }}">Org</th>
                            <th class="{{ $th }}">Jumlah Pinjaman</th>
                            <th class="{{ $th }}">Sisa Pinjaman</th>
                            @for ($i = 0; $i < count(LoanPortfolio::QUALITY_BY_DAYS) + 2; $i++)
                            <th class="{{ $th }}">Org</th>
                            <th class="{{ $th }}">Pinjaman</th>
                            @endfor
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $name => $row)
                        <tr class="hover:bg-brand-50/40">
                            <td class="border border-slate-100 px-2.5 py-2 font-medium whitespace-nowrap">{{ $name }}</td>
                            <td class="{{ $num }}">{{ $count($row['people']) }}</td>
                            <td class="{{ $num }}">{{ $money($row['amount']) }}</td>
                            <td class="{{ $num }}">{{ $money($row['opening']) }}</td>
                            @foreach ($row['qualities'] as $quality)
                            <td class="{{ $num }}">{{ $count($quality['people']) }}</td>
                            <td class="{{ $num }}">{{ $money($quality['balance']) }}</td>
                            @endforeach
                            <td class="{{ $num }}">-</td>
                            <td class="{{ $num }}">-</td>
                            <td class="{{ $num }}">{{ $count($row['people']) }}</td>
                            <td class="{{ $num }} font-semibold text-slate-900">{{ $money($row['balance']) }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="bg-brand-50 font-semibold text-brand-900">
                            <td class="border border-brand-100 px-2.5 py-2 text-center">JUMLAH</td>
                            <td class="{{ $foot }}">{{ $count($total['people']) }}</td>
                            <td class="{{ $foot }}">{{ $money($total['amount']) }}</td>
                            <td class="{{ $foot }}">{{ $money($total['opening']) }}</td>
                            @foreach ($total['qualities'] as $quality)
                            <td class="{{ $foot }}">{{ $count($quality['people']) }}</td>
                            <td class="{{ $foot }}">{{ $money($quality['balance']) }}</td>
                            @endforeach
                            <td class="{{ $foot }}">-</td>
                            <td class="{{ $foot }}">-</td>
                            <td class="{{ $foot }}">{{ $count($total['people']) }}</td>
                            <td class="{{ $foot }}">{{ $money($total['balance']) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <h2 data-export-text class="mt-8 mb-2 text-sm font-semibold text-slate-900 uppercase">Rasio NPL</h2>
            <div class="overflow-x-auto">
                <table class="w-full max-w-3xl border-collapse text-xs tabular-nums">
                    <thead class="bg-slate-50 text-center">
                        <tr>
                            <th class="{{ $th }}">{{ $isConsolidated ? 'Cabang' : 'Kolektor' }}</th>
                            <th class="{{ $th }}">Saldo Pinjaman</th>
                            <th class="{{ $th }}">Org Bermasalah</th>
                            <th class="{{ $th }}">Pinjaman Bermasalah</th>
                            <th class="{{ $th }}">NPL</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $name => $row)
                        <tr class="hover:bg-brand-50/40">
                            <td class="border border-slate-100 px-2.5 py-2 font-medium whitespace-nowrap">{{ $name }}</td>
                            <td class="{{ $num }}">{{ $money($row['balance']) }}</td>
                            <td class="{{ $num }}">{{ $count($row['npl_people']) }}</td>
                            <td class="{{ $num }}">{{ $money($row['npl_balance']) }}</td>
                            <td class="{{ $num }} font-semibold text-slate-900">{{ $ratio($row) }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="bg-brand-50 font-semibold text-brand-900">
                            <td class="border border-brand-100 px-2.5 py-2 text-center">JUMLAH</td>
                            <td class="{{ $foot }}">{{ $money($total['balance']) }}</td>
                            <td class="{{ $foot }}">{{ $count($total['npl_people']) }}</td>
                            <td class="{{ $foot }}">{{ $money($total['npl_balance']) }}</td>
                            <td class="{{ $foot }}">{{ $ratio($total) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <p class="mt-2 text-xs text-slate-500">Pinjaman bermasalah = Kurang Lancar + Diragukan + Macet. Kolom Tidak Tertagih kosong karena pinjaman hapus buku belum dicatat di aplikasi.</p>
        </div>
    </div>
</div>
@endsection
