@props(['label', 'href' => null, 'icon', 'detail' => null, 'figure' => null])

{{-- Tanpa href menjadi tombol --}}
<{{ $href ? 'a' : 'button' }} {{ $attributes->merge(($href ? ['href' => $href] : ['type' => 'button']) + ['class' => 'card group flex min-h-32 flex-col p-4 text-left transition hover:border-brand-300 hover:shadow-md focus-visible:ring-4 focus-visible:ring-brand-500/20 focus-visible:outline-none']) }}>
    <span class="grid size-9 place-items-center rounded-xl bg-brand-50 text-brand-600 transition group-hover:bg-brand-600 group-hover:text-white">
        <x-icon :name="$icon" class="size-[18px]" />
    </span>
    <span class="mt-3 text-sm font-semibold text-slate-900">{{ $label }}</span>
    @if ($detail)
    <span class="mt-0.5 text-xs text-slate-500">{{ $detail }}</span>
    @endif
    @if ($figure)
    <span class="mt-auto pt-2 text-sm font-bold text-brand-700 tabular-nums">{{ $figure }}</span>
    @endif
</{{ $href ? 'a' : 'button' }}>
