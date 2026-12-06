@props(['value' => null, 'decimals' => false])

{{-- Isian Rupiah: yang terlihat memakai titik ribuan, yang dikirim angka biasa (moneyInput di resources/js/components.js) --}}
<span
    x-data="moneyInput(@js(is_numeric($value) ? (float) $value : ''), @js((bool) $decimals))"
    x-modelable="moneyValue"
    {{ $attributes->whereStartsWith('x-model') }}
    class="relative block">
    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-slate-400">Rp</span>
    <input
        type="text"
        inputmode="numeric"
        autocomplete="off"
        :value="moneyText"
        @input="typeMoney($event)"
        {{ $attributes->whereDoesntStartWith('x-model')->except(['name', 'x-bind:name'])->merge(['class' => 'input pl-9 text-right tabular-nums']) }}>
    <input type="hidden" {{ $attributes->only(['name', 'x-bind:name']) }} :value="moneyValue">
</span>
