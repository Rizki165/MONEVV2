@extends('layouts.app')

@section('title', $title)

@php
    use App\Support\Format;

    $hasGroups = collect($columns)->contains(fn ($column) => $column['group'] !== null);
    $firstTotal = collect($columns)->search(fn ($column) => $column['total']);
    $isNumeric = fn ($column) => in_array($column['type'], ['money', 'amount', 'number', 'count'], true);
    $display = fn ($value, $column) => match ($column['type']) {
        'money', 'amount', 'count' => Format::money($value),
        'number' => str_replace('.', ',', (string) ($value ?? 0)),
        'date' => Format::date($value),
        default => $value,
    };
    $headerClass = 'border border-slate-200 px-2.5 py-2 font-medium text-slate-600';
    // Cari dan bagi halaman hanya perlu kalau datanya lebih dari satu halaman, bukan untuk rekap yang pendek
    $isLong = $rows->count() > 25;
@endphp

@section('content')
<div class="space-y-6" x-data="reportTable()">
    <x-page-header :title="$title . ($collector ? ' ' . $collector : '')" description="Klik judul kolom untuk mengurutkan data." class="print:hidden">
        @if ($collector)
        <a href="{{ request()->fullUrlWithQuery(['kolektor' => null]) }}" class="btn btn-secondary">Semua Kolektor</a>
        @endif
        <x-export-button />
        <button type="button" onclick="window.print()" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Cetak</button>
    </x-page-header>

    <div class="card flex flex-wrap items-end gap-4 p-5 print:hidden">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            @if ($collector) <input type="hidden" name="kolektor" value="{{ $collector }}"> @endif
            @if ($filter === 'bulan')
            <label><span class="field-label">Bulan</span><input type="month" name="bulan" value="{{ $from->format('Y-m') }}" class="input"></label>
            @elseif ($filter === 'tahun')
            <label><span class="field-label">Tahun</span><input type="number" name="tahun" min="2000" max="2100" value="{{ $from->year }}" class="input w-28"></label>
            @else
                @if ($filter === 'rentang')
                <label><span class="field-label">Dari</span><input type="date" name="dari" value="{{ $from->toDateString() }}" class="input"></label>
                @endif
                <label><span class="field-label">{{ $filter === 'rentang' ? 'Sampai' : 'Per Tanggal' }}</span><input type="date" name="sampai" value="{{ $until->toDateString() }}" class="input"></label>
            @endif
            <button type="submit" class="btn btn-primary">Proses</button>
        </form>

        @if ($isLong)
        <label class="min-w-48 flex-1">
            <span class="field-label">Cari</span>
            <input x-model.debounce.200ms="query" type="search" placeholder="Cari nama atau nomor di laporan ini..." class="input">
        </label>
        @endif
    </div>

    <div data-export class="card overflow-hidden print:rounded-none print:border-0 print:shadow-none">
        <x-report-heading :title="$title . ($collector ? ' ' . $collector : '')" :period="$periodLabel" />

        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-xs tabular-nums">
                <thead class="bg-slate-50 text-center">
                    <tr>
                        <th rowspan="{{ $hasGroups ? 2 : 1 }}" class="{{ $headerClass }}">No.</th>
                        @foreach ($columns as $index => $column)
                            @if ($column['group'] === null)
                            <th rowspan="{{ $hasGroups ? 2 : 1 }}" @click="sortBy({{ $index }})" class="{{ $headerClass }} cursor-pointer hover:bg-slate-100">{{ $column['label'] }}</th>
                            @elseif (($columns[$index - 1]['group'] ?? null) !== $column['group'])
                            <th colspan="{{ collect($columns)->where('group', $column['group'])->count() }}" class="{{ $headerClass }} bg-brand-50 text-brand-900">{{ $column['group'] }}</th>
                            @endif
                        @endforeach
                    </tr>
                    @if ($hasGroups)
                    <tr>
                        @foreach ($columns as $index => $column)
                            @if ($column['group'] !== null)
                            <th @click="sortBy({{ $index }})" class="{{ $headerClass }} cursor-pointer hover:bg-slate-100">{{ $column['label'] }}</th>
                            @endif
                        @endforeach
                    </tr>
                    @endif
                </thead>

                <tbody x-ref="body">
                    @foreach ($rows as $row)
                    <tr data-row class="hover:bg-brand-50/40">
                        <td data-number class="border border-slate-100 px-2.5 py-2 text-center text-slate-500">{{ $loop->iteration }}</td>
                        @foreach ($columns as $column)
                        <td data-value="{{ $row[$column['key']] }}" class="border border-slate-100 px-2.5 py-2 {{ $isNumeric($column) ? 'text-right whitespace-nowrap' : '' }} {{ $column['type'] === 'longtext' ? 'min-w-64' : '' }}">
                            @if ($column['type'] === 'collector')
                            <a href="{{ request()->fullUrlWithQuery(['kolektor' => $row[$column['key']]]) }}" class="font-medium text-brand-700 hover:underline">{{ $row[$column['key']] }}</a>
                            @else
                            {{ $display($row[$column['key']], $column) }}
                            @endif
                        </td>
                        @endforeach
                    </tr>
                    @endforeach
                </tbody>

                @if ($firstTotal !== false && $rows->isNotEmpty())
                <tfoot>
                    <tr class="bg-brand-50 font-semibold text-brand-900">
                        <td colspan="{{ $firstTotal + 1 }}" class="border border-brand-100 px-2.5 py-2 text-center">JUMLAH</td>
                        @foreach (array_slice($columns, $firstTotal, null, true) as $index => $column)
                        <td @if ($column['total']) data-total="{{ $index }}" @endif class="border border-brand-100 px-2.5 py-2 text-right whitespace-nowrap">{{ $column['total'] ? Format::money($rows->sum($column['key'])) : '' }}</td>
                        @endforeach
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>

        <p x-cloak x-show="count === 0" class="px-5 py-10 text-center text-sm text-slate-400">Tidak ada data untuk periode ini.</p>

        @if ($isLong)
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-3 text-xs text-slate-600 print:hidden">
            <label class="flex items-center gap-2">
                Tampilkan
                <select x-model.number="perPage" class="input w-auto py-1 text-xs">
                    <option value="25">25</option>
                    <option value="100">100</option>
                    <option value="0">Semua</option>
                </select>
                <span x-text="'dari ' + count + ' data. Saat dicetak semua data ikut.'"></span>
            </label>
            <div x-show="pageCount > 1" class="flex items-center gap-2">
                <button type="button" @click="page--" :disabled="page === 1" class="btn btn-secondary px-3 py-1 text-xs">Sebelumnya</button>
                <span x-text="page + ' / ' + pageCount"></span>
                <button type="button" @click="page++" :disabled="page === pageCount" class="btn btn-secondary px-3 py-1 text-xs">Berikutnya</button>
            </div>
        </div>
        @endif
    </div>
</div>
@endsection
