@props(['label', 'value', 'icon' => null, 'subtitle' => null])

<div {{ $attributes->merge(['class' => 'card p-5']) }}>
    <div class="flex items-start justify-between gap-3">
        <div>
            <p class="text-sm font-medium text-slate-500">{{ $label }}</p>
            @if ($subtitle)
            <p class="text-xs text-slate-400">{{ $subtitle }}</p>
            @endif
        </div>

        @if ($icon)
        <span class="grid size-9 place-items-center rounded-xl bg-brand-50 text-brand-600">
            <x-icon :name="$icon" class="size-[18px]" />
        </span>
        @endif
    </div>

    <p class="mt-3 text-2xl font-bold tracking-tight text-slate-900">{{ $value }}</p>

    {{-- Rincian tambahan, mis. <x-stat-card ...><x-stat-line label="Pokok" value="..." /></x-stat-card> --}}
    @if ($slot->isNotEmpty())
    <dl class="mt-3 space-y-1.5 border-t border-slate-100 pt-3 text-[13px] tabular-nums">
        {{ $slot }}
    </dl>
    @endif
</div>
