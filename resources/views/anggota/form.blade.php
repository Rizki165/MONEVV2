@extends('layouts.app')

@section('title', $member ? 'Ubah Anggota' : 'Tambah Anggota')

@php
    use App\Http\Controllers\AnggotaController;

    $date = fn ($value) => $value && ! str_starts_with($value, '0000') ? substr($value, 0, 10) : null;
@endphp

@section('content')
<form method="POST" action="{{ $member ? route('anggota.update', $member->NoKTP) : route('anggota.store') }}" enctype="multipart/form-data" class="space-y-6">
    @csrf
    @if ($member) @method('PUT') @endif

    <x-page-header :title="$member ? 'Ubah Anggota' : 'Tambah Anggota'" :description="$member ? $member->NoAnggota : 'Nomor anggota dibuat otomatis saat disimpan.'" />

    <div class="card grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-3">
        @if ($member)
        <label><span class="field-label">Nomor KTP</span><input value="{{ $member->NoKTP }}" class="input bg-slate-50" disabled></label>
        @else
        <x-field label="Nomor KTP" name="NoKTP" inputmode="numeric" required placeholder="16 angka, titik ditambahkan otomatis" />
        @endif
        <x-field label="Nama Anggota" name="NmAnggota" :value="$member?->NmAnggota" required />
        <x-field label="Jenis Kelamin" name="JnsKelamin" :value="$member?->JnsKelamin" :options="['L' => 'Laki-laki', 'P' => 'Perempuan']" required />
        <x-field label="No. HP / WhatsApp" name="NoTelp" :value="$member?->NoTelp" inputmode="tel" />
        <x-field label="Alamat Tinggal" name="AlamatTinggal" :value="$member?->AlamatTinggal" class="lg:col-span-2" />
        <x-field label="Tempat Lahir" name="TmpLahir" :value="$member?->TmpLahir" />
        <x-field label="Tanggal Lahir" name="TglLahir" type="date" :value="$date($member?->TglLahir)" />
        <x-field label="Tanggal Gabung" name="TglGabung" type="date" :value="$date($member?->TglGabung) ?? today()->toDateString()" required />
    </div>

    <x-disclosure title="Data Tambahan" hint="Pekerjaan, alamat KTP, dan referensi. Boleh diisi nanti." :open="$errors->any()">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <x-field label="Pekerjaan" name="Pekerjaan" :value="$member?->Pekerjaan" />
            <x-field label="Alamat KTP" name="AlamatKTP" :value="$member?->AlamatKTP" class="lg:col-span-2" />
            <x-field label="Agama" name="MAgama" :value="$member?->MAgama" :options="AnggotaController::RELIGIONS" />
            <x-field label="Status Perkawinan" name="StsKawin" :value="$member?->StsKawin" :options="AnggotaController::MARITAL_STATUSES" />
            <x-field label="Pendidikan" name="Pendidikan" :value="$member?->Pendidikan" />
            <x-field label="Referensi" name="Refrensi" :value="$member?->Refrensi" />
            <x-field label="Keterangan" name="Keterangan" :value="$member?->Keterangan" class="lg:col-span-2" />
        </div>
    </x-disclosure>

    <x-disclosure title="Foto dan Lokasi" hint="Ambil foto dengan kamera atau pilih file.">
    <div class="grid gap-6 lg:grid-cols-2">
        <div  x-data="cameraInput()">
            <h2 class="card-title">Foto Anggota</h2>
            <div class="mt-4 flex flex-wrap items-start gap-4">
                <div class="grid size-40 place-items-center overflow-hidden rounded-xl bg-slate-100 text-slate-400">
                    <video x-show="stream" x-ref="video" autoplay playsinline class="size-full object-cover"></video>
                    <img x-cloak x-show="!stream && preview" :src="preview" alt="Foto baru" class="size-full object-cover">
                    <span x-show="!stream && !preview" class="size-full">
                        @if ($member?->foto)
                        <img src="{{ route('anggota.foto', $member->NoKTP) }}" alt="Foto anggota" class="size-full object-cover">
                        @endif
                    </span>
                </div>
                <div class="min-w-0 flex-1 space-y-2">
                    <button type="button" x-show="!stream" @click="start()" class="btn btn-secondary">Buka Kamera</button>
                    <button type="button" x-cloak x-show="stream" @click="capture()" class="btn btn-primary">Ambil Foto</button>
                    <input type="file" name="foto" x-ref="file" @change="show()" accept="image/*" class="block w-full text-xs text-slate-500">
                    <p x-show="error" x-text="error" class="text-xs text-rose-600"></p>
                </div>
            </div>
        </div>

        <div  x-data="{ message: '', locate() { navigator.geolocation.getCurrentPosition(({ coords }) => { this.$refs.lat.value = coords.latitude.toFixed(6); this.$refs.long.value = coords.longitude.toFixed(6); this.message = ''; }, () => this.message = 'Lokasi tidak bisa dibaca. Izinkan akses lokasi di browser.'); } }">
            <h2 class="card-title">Lokasi</h2>
            <div class="mt-4 grid grid-cols-2 gap-4">
                <label><span class="field-label">Lintang</span><input x-ref="lat" name="lat" value="{{ old('lat', $member?->lat) }}" class="input"></label>
                <label><span class="field-label">Bujur</span><input x-ref="long" name="long" value="{{ old('long', $member?->long) }}" class="input"></label>
            </div>
            <button type="button" @click="locate()" class="btn btn-secondary mt-3">Pakai Lokasi Sekarang</button>
            <p x-show="message" x-text="message" class="mt-2 text-xs text-rose-600"></p>
        </div>
    </div>
    </x-disclosure>

    @if ($member)
    <x-disclosure title="Anggota Keluar" hint="Isi kalau anggota sudah berhenti." :open="$date($member->TglKeluar) !== null">
        <div class="grid gap-4 sm:grid-cols-3">
            <x-field label="Tanggal Keluar" name="TglKeluar" type="date" :value="$date($member->TglKeluar)" />
            <x-field label="Alasan Keluar" name="AlasanKeluar" :value="$member->AlasanKeluar" class="sm:col-span-2" />
        </div>
    </x-disclosure>
    @endif

    <div class="flex gap-2">
        <button type="submit" class="btn btn-primary">Simpan</button>
        <a href="{{ $member ? route('anggota.show', $member->NoKTP) : route('anggota.index') }}" class="btn btn-secondary">Batal</a>
    </div>
</form>
@endsection
