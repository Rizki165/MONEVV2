@extends('layouts.app')

@section('title', $type['label'])

@php
    use App\Support\Format;
@endphp

@section('content')
<div class="space-y-6">
    <x-page-header :title="$type['label']" description="Klik No. Jurnal untuk melihat dan mengubah rinciannya.">
        @can('input')
        <a href="{{ route('jurnal.create', $jenis) }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah</a>
        @endcan
    </x-page-header>

    <x-data-table :rows="$rows" placeholder="Cari No. Jurnal atau keterangan..." :columns="[
        ['key' => 'jnl_no', 'label' => 'No. Jurnal'],
        ['key' => 'tanggal', 'label' => 'Tanggal'],
        ['key' => 'keterangan', 'label' => 'Keterangan'],
        ['label' => 'Akun'],
        ['key' => 'debet', 'label' => 'Debet', 'align' => 'right'],
        ['label' => 'Kredit', 'align' => 'right'],
        ['label' => 'Aksi', 'align' => 'right'],
    ]">
        @foreach ($rows as $row)
        @foreach ($lines[$row->jnl_no] as $line)
        {{-- Nomor dan tanggal cukup sekali di layar, tetapi diulang di Excel supaya bisa disaring --}}
        @php($showsHeader = $loop->first || request()->boolean('ekspor'))
        <tr @class(['border-b-0!' => ! $loop->last, '[&_td]:pt-0!' => ! $loop->first])>
            <td class="whitespace-nowrap">
                @if ($showsHeader)
                <a href="{{ route('jurnal.edit', [$jenis, $row->jnl_no]) }}" class="font-medium text-brand-700 hover:underline">{{ $row->jnl_no }}</a>
                @endif
            </td>
            <td>{{ $showsHeader ? Format::date($row->tanggal) : '' }}</td>
            <td>{{ $showsHeader || $line->jnl_desc !== $row->keterangan ? $line->jnl_desc : '' }}</td>
            <td class="{{ $line->cramt > 0 ? 'pl-10!' : 'font-medium text-slate-900' }}">{{ $line->acc_desc ?? $line->acc_code }}</td>
            <td class="text-right tabular-nums">{{ $line->dbamt > 0 ? Format::money($line->dbamt) : '' }}</td>
            <td class="text-right tabular-nums">{{ $line->cramt > 0 ? Format::money($line->cramt) : '' }}</td>
            <td>
                @if ($loop->first)
                <x-row-actions :edit="route('jurnal.edit', [$jenis, $row->jnl_no])" :delete="route('jurnal.destroy', [$jenis, $row->jnl_no])" :confirm="'Hapus ' . $type['label'] . ' ' . $row->jnl_no . '?'" />
                @endif
            </td>
        </tr>
        @endforeach
        @endforeach
    </x-data-table>
</div>
@endsection
