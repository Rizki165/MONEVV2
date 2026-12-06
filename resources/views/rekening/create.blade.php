@extends('layouts.app')

@section('title', 'Buka Rekening')

@section('content')
<form method="POST" action="{{ route('rekening.store') }}" class="space-y-6">
    @csrf
    <x-page-header title="Buka Rekening Anggota" description="Nomor rekening dibuat otomatis saat disimpan." />

    <div class="card grid gap-4 p-5 sm:grid-cols-2">
        <x-member-picker :member="$member" />
        <x-field label="Tanggal Buka" name="TglBuka" type="date" :value="today()->toDateString()" required />
        <x-field label="Keterangan" name="Keterangan" class="sm:col-span-2" />
    </div>

    <div class="card p-5">
        <h2 class="card-title mb-4">Setoran Awal</h2>
        <x-savings-rows :types="$types->filter(fn ($name, $code) => str_starts_with($code, 'S'))" :cashiers="$cashiers" />
    </div>

    <div class="flex gap-2">
        <button type="submit" class="btn btn-primary">Simpan</button>
        <a href="{{ route('rekening.index') }}" class="btn btn-secondary">Lihat Data</a>
    </div>
</form>
@endsection
