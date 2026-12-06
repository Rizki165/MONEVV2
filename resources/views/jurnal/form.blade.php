@extends('layouts.app')

@section('title', $type['label'])

@php($isGeneral = $jenis === 'jurnal-umum')

@section('content')
<form
    method="POST"
    action="{{ $number ? route('jurnal.update', [$jenis, $number]) : route('jurnal.store', $jenis) }}"
    x-data="rowForm(@js(array_values(old('baris', $lines))), { akun: '', uraian: '', debet: '', kredit: '' })"
    class="space-y-6">
    @csrf
    @if ($number) @method('PUT') @endif

    <x-page-header :title="($number ? 'Ubah ' : 'Tambah ') . $type['label']" :description="$number ?? 'Nomor dibuat otomatis saat disimpan.'" />

    <div class="card grid gap-4 p-5 sm:grid-cols-3">
        <x-field label="Tanggal" name="tanggal" type="date" :value="$date" required />
        <x-field label="Keterangan" name="keterangan" :value="$description" required :class="$jenis === 'bank-keluar' ? '' : 'sm:col-span-2'" />
        @if ($jenis === 'bank-keluar')
        <x-field label="Dikeluarkan dari Bank" name="akun_kredit" :value="$creditAccount" :options="$banks" required />
        @endif
    </div>

    <div class="card p-5">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="text-xs text-slate-500">
                    <tr class="[&_th]:pb-2 [&_th]:font-medium">
                        <th class="w-2/5">{{ $isGeneral ? 'Akun' : 'Untuk Keperluan' }}</th>
                        <th>Uraian</th>
                        <th class="w-40">{{ $isGeneral ? 'Debet' : 'Jumlah' }}</th>
                        @if ($isGeneral) <th class="w-40">Kredit</th> @endif
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="(row, index) in rows" :key="index">
                        <tr class="[&_td]:pr-2 [&_td]:pb-2">
                            <td>
                                <select :name="`baris[${index}][akun]`" x-model="row.akun" class="input" required>
                                    <option value="">- Pilih -</option>
                                    @foreach (['Sering dipakai' => $accounts->only($frequentAccounts), 'Semua akun' => $accounts->except($frequentAccounts)] as $group => $options)
                                    @if ($options->isNotEmpty())
                                    <optgroup label="{{ $group }}">
                                        @foreach ($options as $code => $name)
                                        <option value="{{ $code }}">{{ $name }} ({{ $code }})</option>
                                        @endforeach
                                    </optgroup>
                                    @endif
                                    @endforeach
                                </select>
                            </td>
                            <td><input :name="`baris[${index}][uraian]`" x-model="row.uraian" maxlength="100" placeholder="Sama dengan keterangan" class="input"></td>
                            <td><x-money decimals x-bind:name="`baris[${index}][debet]`" x-model="row.debet" /></td>
                            @if ($isGeneral)
                            <td><x-money decimals x-bind:name="`baris[${index}][kredit]`" x-model="row.kredit" /></td>
                            @endif
                            <td><button type="button" x-show="rows.length > 1" @click="remove(index)" class="rounded-lg p-2 text-slate-400 hover:bg-rose-50 hover:text-rose-600" aria-label="Hapus baris"><x-icon name="trash" class="size-4" /></button></td>
                        </tr>
                    </template>
                </tbody>
                <tfoot class="text-right font-semibold text-slate-900 tabular-nums">
                    <tr>
                        <td colspan="2" class="pt-1 pr-4">Total</td>
                        <td class="pt-1 pr-5" x-text="money(sum('debet'))"></td>
                        @if ($isGeneral) <td class="pt-1 pr-5" :class="sum('debet') !== sum('kredit') && 'text-rose-600'" x-text="money(sum('kredit'))"></td> @endif
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <button type="button" @click="add()" class="btn btn-secondary mt-2"><x-icon name="plus" class="size-4" /> Tambah Baris</button>
    </div>

    <div class="flex gap-2">
        <button type="submit" class="btn btn-primary">Simpan</button>
        <a href="{{ route('jurnal.index', $jenis) }}" class="btn btn-secondary">Lihat Data</a>
    </div>
</form>
@endsection
