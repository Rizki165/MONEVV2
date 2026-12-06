@props(['title', 'hint' => null, 'open' => false])

{{-- Bagian yang jarang dipakai, tertutup sampai diklik --}}
<details {{ $attributes->merge(['class' => 'card group']) }} @if ($open) open @endif>
    <summary class="flex cursor-pointer list-none items-center gap-3 p-5 [&::-webkit-details-marker]:hidden">
        <span class="min-w-0 flex-1">
            <span class="card-title block">{{ $title }}</span>
            @if ($hint)
            <span class="mt-0.5 block text-sm text-slate-500">{{ $hint }}</span>
            @endif
        </span>
        <x-icon name="chevron-down" class="size-5 text-slate-400 transition-transform group-open:rotate-180" />
    </summary>
    <div class="border-t border-slate-100 p-5">
        {{ $slot }}
    </div>
</details>
