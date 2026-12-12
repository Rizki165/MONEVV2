@extends('layouts.app')

@section('title', 'Daftar Anggota')

@section('content')
<div class="space-y-6">
    <x-page-header title="Daftar Anggota" description="Klik nama untuk melihat simpanan dan pinjamannya, atau mencatat transaksi.">
        @can('input')
        <a href="{{ route('anggota.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah Anggota</a>
        @endcan
    </x-page-header>

    <x-data-table :rows="$rows" placeholder="Cari nama, No. KTP, No. Anggota, atau referensi..." :columns="[
        ['key' => 'NoKTP', 'label' => 'No. KTP'],
        ['key' => 'NoAnggota', 'label' => 'No. Anggota'],
        ['key' => 'NmAnggota', 'label' => 'Nama'],
        ['key' => 'TmpLahir', 'label' => 'Tempat Lahir'],
        ['key' => 'TglLahir', 'label' => 'Tanggal Lahir'],
        ['key' => 'Refrensi', 'label' => 'Referensi'],
        ['label' => 'Aksi', 'align' => 'right'],
    ]">
        @foreach ($rows as $row)
        <tr>
            <td class="whitespace-nowrap tabular-nums">{{ $row->NoKTP }}</td>
            <td class="whitespace-nowrap">{{ $row->NoAnggota }}</td>
            <td>
                <a href="{{ route('anggota.show', $row->NoKTP) }}" class="font-medium text-brand-700 hover:underline">{{ $row->NmAnggota }}</a>
                @if ($row->TglKeluar && ! str_starts_with($row->TglKeluar, '0000'))
                <span data-no-export class="badge ml-1 bg-slate-100 text-slate-500">Keluar</span>
                @endif
            </td>
            <td>{{ $row->TmpLahir }}</td>
            <td class="whitespace-nowrap">{{ \App\Support\Format::date($row->TglLahir) }}</td>
            <td>{{ $row->Refrensi }}</td>
            <td><x-row-actions :edit="route('anggota.edit', $row->NoKTP)" :delete="route('anggota.destroy', $row->NoKTP)" :confirm="'Hapus anggota ' . $row->NmAnggota . '?'" /></td>
        </tr>
        @endforeach
    </x-data-table>
</div>
@endsection
