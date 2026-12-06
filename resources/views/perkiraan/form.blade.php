@extends('layouts.app')

@section('title', $account ? 'Ubah Akun' : 'Tambah Akun')

@php($groups = array_combine(\App\Http\Controllers\PerkiraanController::GROUPS, \App\Http\Controllers\PerkiraanController::GROUPS))

@section('content')
<form method="POST" action="{{ $account ? route('perkiraan.update', $account->acc_code) : route('perkiraan.store') }}" class="max-w-3xl space-y-6">
    @csrf
    @if ($account) @method('PUT') @endif

    <x-page-header :title="$account ? 'Ubah Akun ' . $account->acc_code : 'Tambah Akun'" description="Angka depan: 1 aktiva, 2 kewajiban, 3 ekuitas, 4 pendapatan, 5 beban." />

    <div class="card grid gap-4 p-5 sm:grid-cols-2">
        @unless ($account)
        <x-field label="Kode Akun" name="acc_code" required placeholder="5-2142" />
        @endunless
        <x-field label="Nama Akun" name="acc_desc" :value="$account?->acc_desc" required />
        <x-field label="Kelompok" name="GroupRpt" :value="$account?->GroupRpt" :options="$groups" required />
        <x-field label="Saldo Awal" name="begBal" type="number" step="any" :value="$account?->begBal ?? 0" />
        <div class="flex flex-wrap gap-5 text-sm sm:col-span-2">
            @foreach (['LogBank' => 'Rekening bank', 'LogCaraBayar' => 'Bisa dipakai sebagai cara bayar'] as $name => $label)
            <label class="flex items-center gap-2"><input type="checkbox" name="{{ $name }}" value="1" @checked(old($name, $account?->{$name})) class="size-4 accent-brand-600"> {{ $label }}</label>
            @endforeach
        </div>
    </div>

    <div class="flex gap-2">
        <button type="submit" class="btn btn-primary">Simpan</button>
        <a href="{{ route('perkiraan.index') }}" class="btn btn-secondary">Lihat Data</a>
    </div>
</form>
@endsection
