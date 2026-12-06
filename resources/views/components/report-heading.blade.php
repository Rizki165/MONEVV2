@props(['title', 'period' => null])

@php($branch = \App\Support\Branch::current())

<div {{ $attributes->merge(['class' => 'border-b border-slate-100 px-5 py-4 text-center']) }}>
    <p data-export-text class="text-xs font-semibold text-slate-700">KOPERASI SIMPAN PINJAM SEJAHTERA ABADI &middot; {{ $branch['name'] }}</p>
    @if ($branch['address'] || $branch['phone'])
    <p data-export-text class="text-[11px] text-slate-500">{{ $branch['address'] }}{{ $branch['phone'] ? ' · Telp. ' . $branch['phone'] : '' }}</p>
    @endif
    <p data-export-text class="mt-2 text-sm font-semibold tracking-wide text-slate-900 uppercase">{{ $title }}</p>
    @if ($period)
    <p data-export-text class="mt-0.5 text-xs text-slate-500">{{ $period }}</p>
    @endif
</div>
