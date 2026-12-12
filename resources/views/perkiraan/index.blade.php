@extends('layouts.app')

@section('title', 'Daftar Akun')

@section('content')
<div class="space-y-6">
    <x-page-header title="Daftar Akun" description="Nama akun pembukuan dan saldo awalnya.">
        @can('input')
        <a href="{{ route('perkiraan.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah Akun</a>
        @endcan
    </x-page-header>

    <x-data-table :rows="$rows" placeholder="Cari nomor, nama, atau kelompok..." :columns="[
        ['key' => 'acc_code', 'label' => 'Kode Akun'],
        ['key' => 'acc_desc', 'label' => 'Nama Akun'],
        ['key' => 'GroupRpt', 'label' => 'Kelompok'],
        ['label' => 'Sub Akun'],
        ['key' => 'begBal', 'label' => 'Saldo Awal', 'align' => 'right'],
        ['label' => 'Aksi', 'align' => 'right'],
    ]">
        @foreach ($rows as $row)
        <tr>
            <td class="font-medium whitespace-nowrap text-slate-900">{{ $row->acc_code }}</td>
            <td>{{ $row->acc_desc }}</td>
            <td class="text-xs text-slate-500">{{ $row->GroupRpt }}</td>
            <td>{{ $row->Sub_Acc }}</td>
            <td class="text-right tabular-nums">{{ \App\Support\Format::money($row->begBal) }}</td>
            <td>
                @if ($row->acc_code)
                <x-row-actions :edit="route('perkiraan.edit', $row->acc_code)" :delete="route('perkiraan.destroy', $row->acc_code)" :confirm="'Hapus akun ' . $row->acc_code . '?'" />
                @endif
            </td>
        </tr>
        @endforeach
    </x-data-table>
</div>
@endsection
