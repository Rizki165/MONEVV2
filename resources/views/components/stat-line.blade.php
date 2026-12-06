@props(['label', 'value', 'strong' => false])

{{-- Nominal tidak pernah dipotong; kalau tempat sempit, labelnya yang turun ke baris berikutnya --}}
<div {{ $attributes->merge(['class' => 'flex items-baseline justify-between gap-3' . ($strong ? ' border-t border-slate-100 pt-1.5' : '')]) }}>
    <dt class="min-w-0 {{ $strong ? 'font-semibold text-slate-700' : 'text-slate-500' }}">{{ $label }}</dt>
    <dd class="shrink-0 text-right whitespace-nowrap {{ $strong ? 'font-bold text-slate-900' : 'font-medium text-slate-900' }}">{{ $value }}</dd>
</div>
