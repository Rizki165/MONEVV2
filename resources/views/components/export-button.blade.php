@props(['paginated' => false])

{{-- Unduh isi elemen [data-export] sebagai Excel (resources/js/excel.js) --}}
<button type="button" {{ $attributes->merge(['class' => 'btn btn-secondary', 'onclick' => 'exportExcel(this, ' . ($paginated ? 'true' : 'false') . ')']) }}>
    <x-icon name="download" class="size-4" /> Excel
</button>
