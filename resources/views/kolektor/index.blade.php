@extends('layouts.app')

@section('title', 'Kolektor & Kasir')

@section('content')
<div class="space-y-6">
    <x-page-header title="Kolektor & Kasir" description="Nama di sini muncul di pilihan Kolektor dan Kasir saat mencatat pinjaman, angsuran, dan simpanan.">
        <a href="{{ route('kolektor.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah Kolektor</a>
    </x-page-header>

    <x-data-table :rows="$rows" placeholder="Cari nama atau keterangan..." :columns="[
        ['key' => 'Colector', 'label' => 'Nama'],
        ['key' => 'KetColector', 'label' => 'Keterangan'],
        ['key' => 'active_loans', 'label' => 'Pinjaman Berjalan', 'align' => 'right'],
        ['key' => 'Aktif', 'label' => 'Status'],
        ['label' => 'Aksi', 'align' => 'right'],
    ]">
        @foreach ($rows as $row)
        <tr>
            <td class="font-medium text-slate-900">{{ $row->Colector }}</td>
            <td>{{ $row->KetColector ?: '-' }}</td>
            <td class="text-right tabular-nums">{{ $row->active_loans ?: '-' }}</td>
            <td><span class="badge {{ (int) $row->Aktif === 1 ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ (int) $row->Aktif === 1 ? 'Aktif' : 'Nonaktif' }}</span></td>
            <td><x-row-actions :edit="route('kolektor.edit', $row->Colector)" :delete="route('kolektor.destroy', $row->Colector)" :confirm="'Hapus ' . trim($row->Colector) . '?'" /></td>
        </tr>
        @endforeach
    </x-data-table>
</div>
@endsection
