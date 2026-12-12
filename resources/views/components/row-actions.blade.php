@props(['edit' => null, 'delete' => null, 'confirm' => 'Hapus data ini?', 'always' => false])

{{-- Akun pimpinan hanya melihat, jadi tombol ubah/hapus disembunyikan kecuali di halaman yang memang boleh (always) --}}
@cannot('input')
    @unless ($always)
        @php([$edit, $delete] = [null, null])
    @endunless
@endcannot

{{-- Tombol tidak diperlukan saat seluruh data diminta untuk Excel --}}
@unless (request()->boolean('ekspor'))
<div {{ $attributes->merge(['class' => 'flex items-center justify-end gap-1']) }}>
    {{ $slot }}

    @if ($edit)
    <a href="{{ $edit }}" class="rounded-lg p-1.5 text-slate-400 hover:bg-brand-50 hover:text-brand-700" title="Ubah" aria-label="Ubah">
        <x-icon name="pencil" class="size-4" />
    </a>
    @endif

    @if ($delete)
    <form method="POST" action="{{ $delete }}" onsubmit="return confirm(@js($confirm))">
        @csrf
        @method('DELETE')
        <button type="submit" class="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600" title="Hapus" aria-label="Hapus">
            <x-icon name="trash" class="size-4" />
        </button>
    </form>
    @endif
</div>
@endunless
