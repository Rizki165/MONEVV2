@extends('layouts.app')

@section('title', 'Pengguna')

@section('content')
<div class="space-y-6">
    <x-page-header title="Pengguna" description="Admin bisa menutup bulan dan mengatur pengguna.">
        <a href="{{ route('pengguna.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah Pengguna</a>
    </x-page-header>

    <x-data-table :rows="$rows" placeholder="Cari username atau nama..." :columns="[
        ['key' => 'username', 'label' => 'Username'],
        ['key' => 'real_name', 'label' => 'Nama'],
        ['key' => 'hak', 'label' => 'Hak Akses'],
        ['key' => 'user_lastlogin', 'label' => 'Login Terakhir'],
        ['label' => 'Status'],
        ['label' => 'Aksi', 'align' => 'right'],
    ]">
        @foreach ($rows as $row)
        <tr>
            <td class="font-medium text-slate-900">{{ $row->username }}</td>
            <td>{{ $row->real_name }}</td>
            <td>{{ $row->hak ?: '-' }}</td>
            <td>{{ \App\Support\Format::date($row->user_lastlogin) }}</td>
            <td><span class="badge {{ $row->status === '1' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $row->status === '1' ? 'Aktif' : 'Nonaktif' }}</span></td>
            <td><x-row-actions :edit="route('pengguna.edit', (int) $row->id)" /></td>
        </tr>
        @endforeach
    </x-data-table>
</div>
@endsection
