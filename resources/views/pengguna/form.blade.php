@extends('layouts.app')

@section('title', $user->exists ? 'Ubah Pengguna' : 'Tambah Pengguna')

@section('content')
<form method="POST" action="{{ $user->exists ? route('pengguna.update', $user) : route('pengguna.store') }}" class="max-w-3xl space-y-6">
    @csrf
    @if ($user->exists) @method('PUT') @endif

    <x-page-header :title="$user->exists ? 'Ubah Pengguna' : 'Tambah Pengguna'" />

    <div class="card grid gap-4 p-5 sm:grid-cols-2">
        {{-- Di Konsolidasi pimpinan memilih cabang akun; akun hanya bisa membuka cabang itu --}}
        @if ($isConsolidated)
            @if ($user->exists)
            <input type="hidden" name="cabang" value="{{ $branch }}">
            <div class="sm:col-span-2">
                <span class="field-label">Cabang</span>
                <p class="input bg-slate-50 text-slate-500">{{ \App\Support\Branch::name($branch) }}</p>
            </div>
            @else
            <x-field label="Cabang" name="cabang" :value="$branch" :options="collect(\App\Support\Branch::all())->map(fn ($item) => $item['nama'])->all()" required class="sm:col-span-2" hint="Akun hanya bisa membuka data cabang ini." />
            @endif
        @endif
        <x-field label="Username" name="username" :value="$user->username" required autocomplete="off" />
        <x-field label="Nama Lengkap" name="real_name" :value="$user->real_name" required />
        <x-field label="Hak Akses" name="hak" :value="$user->hak" :options="$roles" required />
        <x-field label="Status" name="status" :value="$user->status" :options="['1' => 'Aktif', '0' => 'Nonaktif']" required />
        <x-field label="Kata Sandi" name="password" type="password" :required="! $user->exists" autocomplete="new-password" :hint="$user->exists ? 'Kosongkan kalau tidak diganti.' : 'Minimal 8 karakter.'" />
        <x-field label="Ulangi Kata Sandi" name="password_confirmation" type="password" :required="! $user->exists" autocomplete="new-password" />
    </div>

    <div class="flex gap-2">
        <button type="submit" class="btn btn-primary">Simpan</button>
        <a href="{{ route('pengguna.index') }}" class="btn btn-secondary">Lihat Data</a>
    </div>
</form>
@endsection
