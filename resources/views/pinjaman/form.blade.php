@extends('layouts.app')

@section('title', $loan ? 'Ubah Pinjaman' : 'Tambah Pinjaman')

@php
    $date = fn ($value) => $value ? substr($value, 0, 10) : null;
    $same = fn ($items) => $items->combine($items);
    $initial = [
        'amount' => old('JmlPinjaman', $loan?->JmlPinjaman),
        'tenor' => old('LamaAngsur', $loan?->LamaAngsur ?? 12),
        'rate' => old('KdBunga', $loan?->KdBunga),
        'category' => old('Kategori', $loan?->Kategori ?? ''),
        'purpose' => old('Tujuan', $loan?->Tujuan ?? ''),
    ];
@endphp

@section('content')
<form
    method="POST"
    action="{{ $loan ? route('pinjaman.update', $loan->NoPinjam) : route('pinjaman.store') }}"
    x-data="{
        ...@js($initial),
        rates: @js($rates),
        purposes: @js($purposes),
        get principal() { return this.tenor > 0 ? this.amount / this.tenor : 0; },
        get interest() { return this.amount * (this.rates[this.rate] ?? 0) / 100; },
        money(value) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(value || 0)); },
        fill({ address, phone, reference }) {
            this.$root.querySelector('[name=AlamatP]').value = address ?? '';
            this.$root.querySelector('[name=Telp]').value = phone ?? '';
            this.$root.querySelector('[name=Refrensi]').value = reference ?? '';
        },
    }"
    @anggota-dipilih="fill($event.detail)"
    class="space-y-6">
    @csrf
    @if ($loan) @method('PUT') @endif

    <x-page-header :title="$loan ? 'Ubah Pinjaman ' . $loan->NoPinjam : 'Tambah Pinjaman'" :description="$loan ? $loan->NmPeminjam : 'Nomor kontrak dibuat otomatis dari nomor dan tanggal pinjaman.'" />

    <div class="card grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
        @unless ($loan)
        <x-member-picker :member="$member" class="sm:col-span-2" />
        <x-field label="No. Pinjaman" name="NoPinjam" :value="$nextNumber" required />
        @endunless
        <x-field label="Tanggal Pinjam" name="TglPinjam" type="date" :value="$date($loan?->TglPinjam) ?? today()->toDateString()" required />
        <x-field label="Kolektor" name="Penagih" :value="$loan?->Penagih" :options="$same($collectors)" required />
        <x-field label="Kategori Pinjaman" name="JenisPinjaman" :value="$loan?->JenisPinjaman ?? 'BARU'" :options="['BARU' => 'BARU', 'PERPANJANG' => 'PERPANJANG']" required />
        <x-field label="Jenis Pinjaman" name="Kategori" x-model="category" :value="$initial['category']" :options="$same($purposes->keys())" required />
        <label>
            <span class="field-label">Tujuan Pinjaman <span class="text-rose-500">*</span></span>
            <select name="Tujuan" x-model="purpose" class="input" required>
                <option value="">- Pilih -</option>
                <template x-for="option in purposes[category] ?? []" :key="option">
                    <option :value="option" :selected="option === purpose" x-text="option"></option>
                </template>
            </select>
        </label>
        <x-field label="Alamat" name="AlamatP" :value="$loan?->AlamatP ?? $member?->AlamatTinggal" class="sm:col-span-2" />
        <x-field label="No. Telp" name="Telp" :value="$loan?->Telp ?? $member?->NoTelp" />
        <x-field label="Referensi" name="Refrensi" :value="$loan?->Refrensi ?? $member?->Refrensi" />
        <x-field label="Jaminan" name="Jaminan" :value="$loan?->Jaminan" class="sm:col-span-2 lg:col-span-4" />
    </div>

    <div class="card grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
        <x-field label="Jumlah Pinjaman" name="JmlPinjaman" type="money" x-model="amount" required />
        <x-field label="Lama Angsuran (bulan)" name="LamaAngsur" type="number" min="1" x-model.number="tenor" :value="$initial['tenor']" required />
        <x-field label="Bunga Flat per Bulan" name="KdBunga" x-model="rate" :value="$initial['rate']" :options="$rates->map(fn ($rate) => str_replace('.', ',', $rate) . '%')" required />
        <x-field label="Mulai Angsur" name="MulaiAng" type="date" :value="$date($loan?->MulaiAng) ?? today()->addMonthNoOverflow()->toDateString()" required />

        <dl class="grid gap-3 rounded-xl bg-brand-50 p-4 text-sm sm:col-span-2 sm:grid-cols-3 lg:col-span-4">
            <div><dt class="text-xs text-slate-500">Pokok per bulan</dt><dd class="font-semibold text-slate-900" x-text="money(principal)"></dd></div>
            <div><dt class="text-xs text-slate-500">Bunga per bulan</dt><dd class="font-semibold text-slate-900" x-text="money(interest)"></dd></div>
            <div><dt class="text-xs text-slate-500">Total angsuran</dt><dd class="font-bold text-brand-700" x-text="money(principal + interest)"></dd></div>
        </dl>
    </div>

    <x-disclosure title="Biaya, Denda, dan Penyerahan" hint="Sudah terisi dengan nilai yang biasa dipakai. Buka kalau perlu diubah." :open="$errors->any()">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-field label="By. Admin (%)" name="Admin" type="number" step="any" min="0" :value="$loan?->Admin ?? 2" />
        <x-field label="By. Provisi (%)" name="Provisi" type="number" step="any" min="0" :value="$loan?->Provisi ?? 0" />
        <x-field label="By. Survey (%)" name="Survey" type="number" step="any" min="0" :value="$loan?->Survey ?? 0.5" />
        <div class="grid grid-cols-2 gap-2">
            <x-field label="Denda/hari (%)" name="Persen_Denda" type="number" step="any" min="0" :value="$loan?->Persen_Denda ?? 0" />
            <x-field label="Toleransi (hari)" name="Toleransi_Denda" type="number" min="0" :value="$loan?->Toleransi_Denda ?? 0" />
        </div>
        <x-field label="Simpanan Pokok" name="SimpananPokok" type="money" :value="$loan?->SimpananPokok ?? 0" />
        <x-field label="Simpanan Wajib" name="SimpananWajib" type="money" :value="$loan?->SimpananWajib ?? 0" />
        <x-field label="Simpanan Sukarela" name="Tabungan" type="money" :value="$loan?->Tabungan ?? 0" />
        <x-field label="Tanggal Penyerahan" name="Tgl_Penyerahan" type="date" :value="$date($loan?->Tgl_Penyerahan) ?? today()->toDateString()" />
        <x-field label="Yang Menyerahkan" name="Yang_Menyerahkan" :value="$loan?->Yang_Menyerahkan" />
        <x-field label="Yang Menerima" name="Yang_Menerima" :value="$loan?->Yang_Menerima" />
        <x-field label="Keterangan" name="Keterangan" :value="$loan?->Keterangan" class="sm:col-span-2" />
        <p class="text-xs text-slate-500 sm:col-span-2 lg:col-span-4">Potongan simpanan di sini hanya untuk rincian pencairan. Setorannya tetap dicatat di menu Simpanan Anggota.</p>
        </div>
    </x-disclosure>

    <div class="flex gap-2">
        <button type="submit" class="btn btn-primary">Simpan</button>
        <a href="{{ route('pinjaman.index') }}" class="btn btn-secondary">Lihat Data</a>
    </div>
</form>
@endsection
