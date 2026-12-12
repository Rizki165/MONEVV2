@extends('layouts.app')

@section('title', 'Rekening Anggota')

@section('content')
<div class="space-y-6">
    <x-page-header title="Daftar Rekening Anggota" description="Klik No. Rekening untuk melihat rincian transaksinya.">
        @can('input')
        <a href="{{ route('rekening.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Buka Rekening</a>
        @endcan
    </x-page-header>

    <x-data-table :rows="$rows" placeholder="Cari nama, No. KTP, atau No. Rekening..." :columns="[
        ['key' => 'NoSimpan', 'label' => 'No. Rekening'],
        ['key' => 'NoKTP', 'label' => 'No. KTP'],
        ['key' => 'NmDebitur', 'label' => 'Nama'],
        ['key' => 'TglBuka', 'label' => 'Tanggal Buka'],
        ['label' => 'Transaksi', 'align' => 'right'],
        ['label' => 'Aksi', 'align' => 'right'],
    ]">
        @foreach ($rows as $row)
        @php($count = $transactionCounts[$row->NoSimpan] ?? 0)
        <tr>
            <td><a href="{{ route('simpanan.show', $row->NoSimpan) }}" class="font-medium text-brand-700 hover:underline">{{ $row->NoSimpan }}</a></td>
            <td class="tabular-nums">{{ $row->NoKTP }}</td>
            <td class="font-medium text-slate-900">{{ $row->NmDebitur }}</td>
            <td>{{ \App\Support\Format::date($row->TglBuka) }}</td>
            <td class="text-right tabular-nums">{{ $count }}</td>
            <td><x-row-actions :delete="$count ? null : route('rekening.destroy', $row->NoSimpan)" :confirm="'Hapus rekening ' . $row->NoSimpan . '?'" /></td>
        </tr>
        @endforeach
    </x-data-table>
</div>
@endsection
