{{-- Pesan hasil simpan/hapus dan ringkasan kesalahan isian --}}
@foreach (['sukses' => ['check-circle', 'border-emerald-200 bg-emerald-50 text-emerald-800'], 'gagal' => ['alert-circle', 'border-rose-200 bg-rose-50 text-rose-800']] as $key => [$icon, $class])
    @if (session($key))
    <div role="status" class="mb-6 flex items-center gap-2 rounded-xl border px-4 py-3 text-sm font-medium print:hidden {{ $class }}">
        <x-icon :name="$icon" class="size-4" /> {{ session($key) }}
        @if ($key === 'sukses' && session('bukti'))
        <a href="{{ session('bukti') }}" target="_blank" class="btn btn-secondary ml-auto py-1.5"><x-icon name="printer" class="size-4" /> Cetak Bukti</a>
        @endif
    </div>
    @endif
@endforeach

@if ($errors->any())
<div role="alert" class="mb-6 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 print:hidden">
    <p class="font-semibold">Data belum tersimpan:</p>
    <ul class="mt-1 list-inside list-disc">
        @foreach (array_unique($errors->all()) as $message)
        <li>{{ $message }}</li>
        @endforeach
    </ul>
</div>
@endif
