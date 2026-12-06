@props(['title', 'heading' => null, 'month' => null, 'period' => null])

{{-- Kerangka laporan keuangan: filter bulan, kop, dan tombol cetak --}}
<div class="max-w-5xl space-y-6">
    <x-page-header :title="$title" class="print:hidden">
        <x-export-button />
        <button type="button" onclick="window.print()" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Cetak</button>
    </x-page-header>

    <form method="GET" class="card flex flex-wrap items-end gap-3 p-5 print:hidden">
        @isset($filter)
        {{ $filter }}
        @else
        <label><span class="field-label">Bulan</span><input type="month" name="bulan" value="{{ $month->format('Y-m') }}" class="input"></label>
        @endisset
        <button type="submit" class="btn btn-primary">Proses</button>
    </form>

    <div data-export class="card overflow-hidden print:rounded-none print:border-0 print:shadow-none">
        <x-report-heading :title="$heading ?? $title" :period="$period ?? 'Periode ' . \App\Support\Format::period($month)" />
        <div class="overflow-x-auto">{{ $slot }}</div>
    </div>
</div>
