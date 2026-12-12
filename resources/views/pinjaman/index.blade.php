@extends('layouts.app')

@section('title', 'Pinjaman Anggota')

@php
    use App\Support\Format;
@endphp

@section('content')
<div class="space-y-6">
    <x-page-header title="Pinjaman Anggota" description="Pinjaman yang sudah dibukukan atau diangsur tidak bisa diubah.">
        @can('input')
        <a href="{{ route('pinjaman.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah Pinjaman</a>
        @endcan
    </x-page-header>

    <x-data-table :rows="$rows" placeholder="Cari nama, No. KTP, No. Pinjaman, atau No. Kontrak..." :columns="[
        ['key' => 'NoPinjam', 'label' => 'No. Pinjaman'],
        ['key' => 'NmPeminjam', 'label' => 'Nama Peminjam'],
        ['key' => 'NoKTP', 'label' => 'No. KTP'],
        ['label' => 'No. Kontrak'],
        ['key' => 'TglPinjam', 'label' => 'Tanggal'],
        ['key' => 'JmlPinjaman', 'label' => 'Jumlah', 'align' => 'right'],
        ['key' => 'SisaP', 'label' => 'Saldo Pinjaman', 'align' => 'right'],
        ['label' => 'Aksi', 'align' => 'right'],
    ]">
        @foreach ($rows as $row)
        <tr>
            <td><a href="{{ route('angsuran.show', $row->NoPinjam) }}" class="font-medium text-brand-700 hover:underline">{{ $row->NoPinjam }}</a></td>
            <td><a href="{{ route('anggota.show', $row->NoKTP) }}" class="font-medium text-brand-700 hover:underline">{{ $row->NmPeminjam }}</a></td>
            <td class="whitespace-nowrap tabular-nums">{{ $row->NoKTP }}</td>
            <td class="text-xs whitespace-nowrap text-slate-500">
                @can('input')
                <a href="{{ route('perjanjian.index', ['pinjaman' => $row->NoPinjam]) }}" class="inline-flex items-center gap-1 hover:text-brand-700 hover:underline" title="Buat surat perjanjian (PK)"><x-icon name="file-text" class="size-3.5" /> {{ $row->NoKontrak }}</a>
                @else
                {{ $row->NoKontrak }}
                @endcan
            </td>
            <td>{{ Format::date($row->TglPinjam) }}</td>
            <td class="text-right tabular-nums">{{ Format::money($row->JmlPinjaman) }}</td>
            <td class="text-right font-semibold text-slate-900 tabular-nums">{{ Format::money($row->SisaP) }}</td>
            <td>
                @if ($row->posting === '1' || $row->AngsuranKe > 0 || isset($posted['PJM' . $row->NoPinjam]))
                <span class="flex justify-end text-slate-300" title="Terkunci: sudah dibukukan atau diangsur"><x-icon name="lock" class="size-4" /></span>
                @else
                <x-row-actions :edit="route('pinjaman.edit', $row->NoPinjam)" :delete="route('pinjaman.destroy', $row->NoPinjam)" :confirm="'Hapus pinjaman ' . $row->NoPinjam . '?'" />
                @endif
            </td>
        </tr>
        @endforeach
    </x-data-table>
</div>
@endsection
