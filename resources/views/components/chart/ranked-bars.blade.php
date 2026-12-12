@props(['title', 'subtitle' => null, 'rows', 'format'])

{{--
    Batang mendatar berurutan dari yang terbesar, satu warna (satu ukuran, bukan per seri).
    rows = [['label' => ..., 'value' => ...], ...]; format = fn (float) => teks angka. Nilai minus tumbuh ke kiri dari garis nol.
--}}
@php
    $rows = collect($rows)->sortByDesc('value')->values();
    $min = min(0, $rows->min('value') ?? 0);
    $max = max(0, $rows->max('value') ?? 0);
    $range = ($max - $min) ?: 1;
    $zero = -$min / $range * 100;
@endphp

<section {{ $attributes->merge(['class' => 'space-y-3']) }}>
    <div>
        <h3 class="text-sm font-semibold text-slate-900">{{ $title }}</h3>
        @if ($subtitle)<p class="text-xs text-slate-500">{{ $subtitle }}</p>@endif
    </div>
    <ul class="space-y-2">
        @foreach ($rows as $row)
        @php($share = abs($row['value']) / $range * 100)
        <li class="grid grid-cols-[8.5rem_1fr_6.5rem] items-center gap-3 text-xs" title="{{ $row['label'] }}: {{ $format($row['value']) }}">
            <span class="truncate text-slate-600">{{ $row['label'] }}</span>
            <span class="relative h-4">
                @if ($min < 0)<span class="absolute inset-y-[-3px] w-px bg-slate-300" style="left: {{ $zero }}%"></span>@endif
                <span @class(['absolute inset-y-0 bg-[#257de0]', 'rounded-r' => $row['value'] >= 0, 'rounded-l' => $row['value'] < 0])
                    style="left: {{ $row['value'] >= 0 ? $zero : $zero - $share }}%; width: {{ max($share, $row['value'] != 0 ? 0.5 : 0) }}%"></span>
            </span>
            <span class="text-right font-medium text-slate-900 tabular-nums">{{ $format($row['value']) }}</span>
        </li>
        @endforeach
    </ul>
</section>
