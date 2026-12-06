@extends('layouts.app')

@php($title = $isSavings ? 'Kartu Simpanan' : 'Anggota Perkumpulan')

@section('title', $title)

@section('content')
<div class="space-y-6">
    <x-page-header :title="$title" description="Cari anggota, lalu klik nomornya untuk menampilkan kartu." />

    <x-data-table :rows="$rows" placeholder="Cari nama, No. KTP, atau nomor..." :columns="[
        ['key' => 'nomor', 'label' => $isSavings ? 'No. Rekening' : 'No. Anggota'],
        ['key' => 'ktp', 'label' => 'No. KTP'],
        ['key' => 'nama', 'label' => 'Nama Anggota'],
        ['key' => 'tanggal', 'label' => $isSavings ? 'Tanggal Buka' : 'Tanggal Gabung'],
    ]">
        @foreach ($rows as $row)
        <tr>
            <td><a href="{{ $isSavings ? route('simpanan.show', $row->nomor) : route('kartu.perkumpulan', $row->ktp) }}" class="font-medium text-brand-700 hover:underline">{{ $row->nomor }}</a></td>
            <td class="tabular-nums">{{ $row->ktp }}</td>
            <td class="font-medium text-slate-900">{{ $row->nama }}</td>
            <td>{{ \App\Support\Format::date($row->tanggal) }}</td>
        </tr>
        @endforeach
    </x-data-table>
</div>
@endsection
