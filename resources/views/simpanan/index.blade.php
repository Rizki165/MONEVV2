@extends('layouts.app')

@section('title', 'Simpanan Anggota')

@section('content')
<div class="space-y-6">
    <x-page-header title="Simpanan Anggota" description="Klik No. Simpanan untuk menambah setoran atau penarikan." />

    <x-data-table :rows="$rows" placeholder="Cari nama, No. KTP, atau No. Simpanan..." :columns="[
        ['key' => 'h.NoSimpan', 'label' => 'No. Simpanan'],
        ['key' => 'h.TglBuka', 'label' => 'Tgl. Buka'],
        ['key' => 'h.NmDebitur', 'label' => 'Nama'],
        ['key' => 's.total_setor', 'label' => 'Jlh. Simpanan', 'align' => 'right'],
        ['key' => 's.total_tarik', 'label' => 'Jlh. Tarikan', 'align' => 'right'],
        ['key' => 's.saldo', 'label' => 'Saldo', 'align' => 'right'],
    ]">
        @foreach ($rows as $row)
        <tr>
            <td><a href="{{ route('simpanan.show', $row->NoSimpan) }}" class="font-medium text-brand-700 hover:underline">{{ $row->NoSimpan }}</a></td>
            <td>{{ \App\Support\Format::date($row->TglBuka) }}</td>
            <td class="font-medium text-slate-900">{{ $row->NmDebitur }}</td>
            <td class="text-right tabular-nums">{{ \App\Support\Format::money($row->total_setor) }}</td>
            <td class="text-right tabular-nums">{{ \App\Support\Format::money($row->total_tarik) }}</td>
            <td class="text-right font-semibold text-slate-900 tabular-nums">{{ \App\Support\Format::money($row->saldo) }}</td>
        </tr>
        @endforeach
    </x-data-table>
</div>
@endsection
