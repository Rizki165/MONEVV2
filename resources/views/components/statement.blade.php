@props(['title', 'heading' => null, 'month' => null, 'period' => null, 'comparable' => false, 'compare' => null, 'choice' => '', 'wide' => false, 'consolidated' => false, 'unavailable' => []])

{{-- consolidated: pimpinan sedang di Konsolidasi, satu kolom per cabang --}}

{{-- Kerangka laporan keuangan: filter bulan, kop, dan tombol cetak --}}
<div @class(['space-y-6', 'max-w-5xl' => ! $wide && ! $consolidated])>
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
        @if ($comparable && ! $consolidated)
        <div x-data="{ choice: @js($choice) }" class="flex flex-wrap items-end gap-3">
            <label><span class="field-label">Bandingkan dengan</span>
                <select name="banding" x-model="choice" class="input">
                    @foreach (['' => 'Tidak dibandingkan', 'bulan-lalu' => 'Bulan sebelumnya', 'tahun-lalu' => 'Bulan yang sama tahun lalu', 'lain' => 'Pilih bulan lain'] as $value => $label)
                    <option value="{{ $value }}" @selected($value === $choice)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label x-cloak x-show="choice === 'lain'"><span class="field-label">Bulan pembanding</span>
                <input type="month" name="banding_bulan" value="{{ $compare?->format('Y-m') }}" class="input" :disabled="choice !== 'lain'">
            </label>
        </div>
        @endif
        <button type="submit" class="btn btn-primary">Proses</button>
    </form>

    @if (collect($unavailable)->isNotEmpty())
    <p class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 print:hidden">Database cabang {{ collect($unavailable)->map(fn ($code) => \App\Support\Branch::name($code))->implode(', ') }} tidak bisa dibuka, jadi tidak ikut dalam laporan ini.</p>
    @endif

    <div data-export class="card overflow-hidden print:rounded-none print:border-0 print:shadow-none">
        @if ($consolidated)
        <div class="border-b border-slate-100 px-5 py-4 text-center">
            <p data-export-text class="text-xs font-semibold text-slate-700">KOPERASI SIMPAN PINJAM SEJAHTERA ABADI &middot; SEMUA CABANG</p>
            <p data-export-text class="mt-2 text-sm font-semibold tracking-wide text-slate-900 uppercase">{{ $heading ?? $title }}</p>
            <p data-export-text class="mt-0.5 text-xs text-slate-500">{{ $period ?? 'Periode ' . \App\Support\Format::period($month) }}</p>
        </div>
        @else
        <x-report-heading :title="$heading ?? $title" :period="$period ?? 'Periode ' . \App\Support\Format::period($month) . ($compare ? ' dibanding ' . \App\Support\Format::period($compare) : '')" />
        @endif
        <div class="overflow-x-auto">{{ $slot }}</div>
    </div>
</div>
