@props(['labels', 'series', 'title' => null])

{{--
    Grafik garis beberapa seri tanpa library. labels = teks sumbu X, series = [['name' => ..., 'color' => ..., 'values' => [...]], ...].
    Tingginya mengikuti wadah (minimal 18rem): garis dan kisi digambar di SVG yang ikut melar, ketebalannya tetap 2px/1px;
    teks, titik ujung, dan tooltip memakai HTML supaya tidak ikut gepeng. Arahkan kursor (atau Tab) ke satu bulan
    untuk melihat angka semua seri. Angka yang sama juga ada di tabel di bawah grafik.
--}}
@php
    $values = collect($series)->flatMap(fn ($item) => $item['values']);
    $min = min(0, $values->min() ?? 0);
    $max = max(0, $values->max() ?? 0);
    // Jarak garis kisi yang bulat: 1, 2, atau 5 kali pangkat sepuluh
    $raw = max(($max - $min) / 4, 1);
    $magnitude = 10 ** floor(log10($raw));
    $step = collect([1, 2, 5, 10])->first(fn ($factor) => $raw <= $factor * $magnitude) * $magnitude;
    $yMin = floor($min / $step) * $step;
    $yMax = max(ceil($max / $step) * $step, $yMin + $step);
    $count = count($labels);
    // Posisi dalam persen dari area gambar
    $x = fn (int $index) => $count > 1 ? $index / ($count - 1) * 100 : 50;
    $y = fn (float $value) => ($yMax - $value) / ($yMax - $yMin) * 100;
    $compact = fn (float $value) => $value == 0 ? '0' : (abs($value) >= 1e9 ? number_format($value / 1e9, 1, ',', '.') . ' M' : number_format($value / 1e6, 0, ',', '.') . ' jt');
    $ticks = collect(range(0, (int) round(($yMax - $yMin) / $step)))->map(fn ($index) => $yMin + $index * $step);
    $columnWidth = $count > 1 ? 100 / ($count - 1) : 100;
    $tooltips = collect($labels)->map(fn ($label, $index) => [
        'label' => $label,
        'items' => collect($series)->map(fn ($item) => ['name' => $item['name'], 'color' => $item['color'], 'value' => \App\Support\Format::money($item['values'][$index] ?? 0)])->values()->all(),
    ])->all();
    $xs = collect(range(0, max($count - 1, 0)))->map($x)->all();
@endphp

<figure {{ $attributes->merge(['class' => 'flex flex-col gap-3']) }} x-data="{ active: null, xs: @js($xs), tips: @js($tooltips) }">
    {{-- Legenda: garis pendek berwarna di samping nama, teks tetap warna teks --}}
    <figcaption class="flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-600">
        @foreach ($series as $item)
        <span class="inline-flex items-center gap-2"><span class="h-0.5 w-4 rounded-full" style="background: {{ $item['color'] }}"></span>{{ $item['name'] }}</span>
        @endforeach
    </figcaption>

    <div class="relative min-h-72 flex-1" role="img" aria-label="{{ $title }}" @mouseleave="active = null">
        {{-- Label sumbu Y --}}
        <div class="absolute top-2 bottom-7 left-0 w-14">
            @foreach ($ticks as $tick)
            <span class="absolute right-2 -translate-y-1/2 text-[11px] text-slate-500 tabular-nums" style="top: {{ $y($tick) }}%">{{ $compact($tick) }}</span>
            @endforeach
        </div>

        {{-- Area gambar --}}
        <div class="absolute top-2 right-4 bottom-7 left-16">
            <svg viewBox="0 0 1000 1000" preserveAspectRatio="none" class="absolute inset-0 size-full overflow-visible" aria-hidden="true">
                @foreach ($ticks as $tick)
                <line x1="0" x2="1000" y1="{{ $y($tick) * 10 }}" y2="{{ $y($tick) * 10 }}" stroke="{{ $tick == 0 ? '#c2c2c2' : '#e7e7e7' }}" stroke-width="1" vector-effect="non-scaling-stroke" />
                @endforeach
                @foreach ($series as $item)
                <polyline fill="none" stroke="{{ $item['color'] }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"
                    points="{{ collect($item['values'])->map(fn ($value, $index) => round($x($index) * 10, 1) . ',' . round($y($value) * 10, 1))->implode(' ') }}" />
                @endforeach
            </svg>

            <span x-cloak x-show="active !== null" class="absolute inset-y-0 w-px bg-slate-300" :style="'left:' + xs[active] + '%'"></span>

            {{-- Titik ujung 8px dengan cincin putih --}}
            @foreach ($series as $item)
            @php($last = count($item['values']) - 1)
            @if ($last >= 0)
            <span class="absolute size-2 -translate-1/2 rounded-full ring-2 ring-white" style="left: {{ $x($last) }}%; top: {{ $y($item['values'][$last]) }}%; background: {{ $item['color'] }}"></span>
            @endif
            @endforeach

            {{-- Area sentuh selebar satu bulan, lebih besar dari garisnya --}}
            @foreach ($labels as $index => $label)
            <span tabindex="0" aria-label="{{ $label }}" class="absolute inset-y-0 cursor-crosshair outline-none"
                style="left: {{ max($x($index) - $columnWidth / 2, 0) }}%; width: {{ $count > 1 && in_array($index, [0, $count - 1], true) ? $columnWidth / 2 : $columnWidth }}%"
                @mouseenter="active = {{ $index }}" @focus="active = {{ $index }}" @blur="active = null"></span>
            @endforeach

            {{-- Satu tooltip berisi semua seri pada bulan itu: angka tebal, nama di belakang --}}
            <template x-if="active !== null">
                <div class="pointer-events-none absolute top-2 z-10 min-w-52 rounded-xl border border-slate-200 bg-white p-3 text-xs shadow-lg shadow-slate-900/10"
                    :style="xs[active] > 50 ? 'right:' + (100 - xs[active] + 2) + '%' : 'left:' + (xs[active] + 2) + '%'">
                    <p class="mb-1.5 font-semibold text-slate-900" x-text="tips[active].label"></p>
                    <template x-for="item in tips[active].items" :key="item.name">
                        <p class="flex items-center gap-2 py-0.5">
                            <span class="h-0.5 w-3 shrink-0 rounded-full" :style="'background:' + item.color"></span>
                            <span class="font-semibold text-slate-900 tabular-nums" x-text="item.value"></span>
                            <span class="text-slate-500" x-text="item.name"></span>
                        </p>
                    </template>
                </div>
            </template>
        </div>

        {{-- Label sumbu X --}}
        <div class="absolute right-4 bottom-0 left-16 h-5">
            @foreach ($labels as $index => $label)
            <span class="absolute -translate-x-1/2 text-[11px] text-slate-500" style="left: {{ $x($index) }}%">{{ $label }}</span>
            @endforeach
        </div>
    </div>
</figure>
