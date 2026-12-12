@extends('layouts.app')

@section('title', $exists ? 'Ubah Kolektor' : 'Tambah Kolektor')

@section('content')
<form method="POST" action="{{ $exists ? route('kolektor.update', $collector->Colector) : route('kolektor.store') }}" class="max-w-3xl space-y-6">
    @csrf
    @if ($exists) @method('PUT') @endif

    <x-page-header :title="$exists ? 'Ubah ' . trim($collector->Colector) : 'Tambah Kolektor'" />

    <div class="card grid gap-4 p-5 sm:grid-cols-2">
        @if ($exists)
        <div>
            <span class="field-label">Nama</span>
            <p class="input bg-slate-50 text-slate-500">{{ $collector->Colector }}</p>
            <p class="mt-1 text-xs text-slate-500">Nama tidak bisa diubah karena sudah tercatat di transaksi.</p>
        </div>
        @else
        <x-field label="Nama" name="Colector" required maxlength="50" autofocus hint="Nama ini yang muncul di pilihan Kolektor dan Kasir." />
        @endif
        <x-field label="Keterangan" name="KetColector" :value="$collector->KetColector" list="jabatan" maxlength="50" hint="Misalnya Kolektor atau Admin." />
        <datalist id="jabatan"><option value="Kolektor"><option value="Admin"></datalist>
        <x-field label="Status" name="Aktif" :value="(int) $collector->Aktif === 1 ? '1' : '0'" :options="['1' => 'Aktif', '0' => 'Nonaktif (tidak muncul di pilihan)']" required />
    </div>

    <div class="flex gap-2">
        <button type="submit" class="btn btn-primary">Simpan</button>
        <a href="{{ route('kolektor.index') }}" class="btn btn-secondary">Lihat Data</a>
    </div>
</form>
@endsection
