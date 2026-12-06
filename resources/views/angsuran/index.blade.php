@extends('layouts.app')

@section('title', 'Angsuran Anggota')

@php
    use App\Support\Format;
@endphp

@section('content')
<div class="space-y-6">
    <x-page-header title="Angsuran Anggota" description="Klik No. Pinjaman untuk mencatat pembayaran.">
        <a href="{{ route('angsuran.index') }}" class="btn {{ $showsPaidOff ? 'btn-secondary' : 'btn-primary' }}">Belum Lunas</a>
        <a href="{{ route('angsuran.index', ['status' => 'lunas']) }}" class="btn {{ $showsPaidOff ? 'btn-primary' : 'btn-secondary' }}">Lunas</a>
    </x-page-header>

    <x-data-table :rows="$rows" placeholder="Cari nama, No. Pinjaman, atau kolektor..." :columns="[
        ['key' => 'NoPinjam', 'label' => 'No. Pinjaman'],
        ['key' => 'TglPinjam', 'label' => 'Tgl. Pinjam'],
        ['key' => 'NmPeminjam', 'label' => 'Nama Peminjam'],
        ['key' => 'JmlPinjaman', 'label' => 'Jlh. Pinjaman', 'align' => 'right'],
        ['key' => 'SisaP', 'label' => 'Saldo Pinjaman', 'align' => 'right'],
        ['label' => 'Angsuran', 'align' => 'right'],
        ['key' => 'Penagih', 'label' => 'Kolektor'],
    ]">
        @foreach ($rows as $row)
        <tr>
            <td><a href="{{ route('angsuran.show', $row->NoPinjam) }}" class="font-medium text-brand-700 hover:underline">{{ $row->NoPinjam }}</a></td>
            <td>{{ Format::date($row->TglPinjam) }}</td>
            <td class="font-medium text-slate-900">{{ $row->NmPeminjam }}</td>
            <td class="text-right tabular-nums">{{ Format::money($row->JmlPinjaman) }}</td>
            <td class="text-right font-semibold text-slate-900 tabular-nums">{{ Format::money($row->SisaP) }}</td>
            <td class="text-right tabular-nums">{{ (int) $row->AngsuranKe }} / {{ (int) $row->LamaAngsur }}</td>
            <td>{{ $row->Penagih }}</td>
        </tr>
        @endforeach
    </x-data-table>
</div>
@endsection
