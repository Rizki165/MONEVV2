@props(['label', 'name', 'type' => 'text', 'value' => null, 'options' => null, 'hint' => null, 'placeholder' => null])

{{-- Satu isian form lengkap dengan label dan pesan kesalahan. options = pilihan [nilai => teks]. --}}
@php
    $current = old($name, $value);
    $inputClass = 'input' . ($errors->has($name) ? ' border-rose-400' : '');
@endphp

<label {{ $attributes->only('class')->merge(['class' => 'block']) }}>
    <span class="field-label">
        {{ $label }}
        @if ($attributes->get('required')) <span class="text-rose-500">*</span> @endif
    </span>

    @if ($options !== null)
    <select name="{{ $name }}" {{ $attributes->except('class') }} class="{{ $inputClass }}">
        <option value="">{{ $placeholder ?? '- Pilih -' }}</option>
        @foreach ($options as $key => $text)
        <option value="{{ $key }}" @selected((string) $current === (string) $key)>{{ $text }}</option>
        @endforeach
    </select>
    @elseif ($type === 'money')
    <x-money :name="$name" :value="$current" {{ $attributes->except('class') }} :class="$errors->has($name) ? 'border-rose-400' : ''" />
    @elseif ($type === 'textarea')
    <textarea name="{{ $name }}" rows="2" {{ $attributes->except('class') }} class="{{ $inputClass }}">{{ $current }}</textarea>
    @else
    <input type="{{ $type }}" name="{{ $name }}" @if ($placeholder) placeholder="{{ $placeholder }}" @endif value="{{ $type === 'password' ? '' : $current }}" {{ $attributes->except('class') }} class="{{ $inputClass }}">
    @endif

    @if ($hint)
    <span class="mt-1 block text-xs text-slate-400">{{ $hint }}</span>
    @endif
    @error($name)
    <span class="mt-1 block text-xs font-medium text-rose-600">{{ $message }}</span>
    @enderror
</label>
