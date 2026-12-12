@extends('layouts.app')

@section('title', 'Kartu Simpanan')

@php
    use App\Support\Format;

    $isClosed = $account->TglKeluar && ! str_starts_with($account->TglKeluar, '0000');
@endphp

@section('content')
<div class="space-y-6">
    <x-page-header :title="$account->NmDebitur" :description="'Rekening ' . $account->NoSimpan" class="print:hidden">
        <x-export-button />
        <a href="{{ route('anggota.show', $account->NoKTP) }}" class="btn btn-secondary"><x-icon name="user" class="size-4" /> Halaman Anggota</a>
        <button type="button" onclick="window.print()" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Cetak Kartu</button>
    </x-page-header>

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-5 print:hidden">
        @foreach (\App\Support\Savings::TYPES as $type)
        <x-stat-card :label="$type['label']" :value="Format::money($balances[$type['key']])" class="p-4!" />
        @endforeach
        <x-stat-card label="Saldo Anggota" :value="Format::money($balances['saldo'])" class="border-brand-200! bg-brand-50! p-4!" />
    </div>

    @if (! $isClosed && auth()->user()->can('input'))
    <form method="POST" action="{{ route('simpanan.transaksi.store', $account->NoSimpan) }}" class="card p-5 print:hidden">
        @csrf
        <h2 class="card-title mb-4">Tambah Transaksi</h2>
        <x-savings-rows :types="$types" :cashiers="$cashiers" />
        <button type="submit" class="btn btn-primary mt-4">Simpan Transaksi</button>
    </form>
    @endif

    <div data-export class="card overflow-hidden print:border-0 print:shadow-none">
        <x-report-heading title="Kartu Simpanan Anggota" />

        <dl class="grid gap-x-8 gap-y-1.5 border-b border-slate-100 px-5 py-4 text-sm sm:grid-cols-2">
            @foreach ([
                'No. Rekening' => $account->NoSimpan,
                'Simpanan Pokok' => Format::money($balances['pokok']),
                'Nama Anggota' => $account->NmDebitur,
                'Simpanan Wajib' => Format::money($balances['wajib']),
                'Tgl. Gabung / Buka' => Format::date($account->TglGabung) . ' / ' . Format::date($account->TglBuka),
                'Simpanan Sukarela' => Format::money($balances['sukarela']),
                'Alamat' => $account->AlamatTinggal ?: '-',
                'Simpanan Berjangka' => Format::money($balances['berjangka']),
            ] as $label => $value)
            <div class="grid grid-cols-[150px_1fr] gap-3"><dt class="text-slate-500">{{ $label }}</dt><dd class="font-medium text-slate-900">{{ $value }}</dd></div>
            @endforeach
        </dl>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm tabular-nums">
                <thead class="border-b border-slate-100 bg-slate-50/60 text-xs text-slate-500">
                    <tr class="[&_th]:px-4 [&_th]:py-2.5 [&_th]:font-medium">
                        <th>No.</th><th>Tanggal</th><th>Kode</th>
                        <th class="text-right">Simpanan</th><th class="text-right">Tarik</th><th class="text-right">Saldo</th>
                        <th>Kasir</th><th class="text-right print:hidden">Aksi</th>
                    </tr>
                </thead>
                @forelse ($transactions as $row)
                <tbody x-data="{ editing: false }" class="border-b border-slate-100">
                    <tr class="[&_td]:px-4 [&_td]:py-2.5">
                        <td class="text-slate-500">{{ $loop->iteration }}</td>
                        <td>{{ Format::date($row->TglTrans) }}</td>
                        <td title="{{ $types[$row->KdTrans] ?? '' }}">{{ $row->KdTrans }}</td>
                        <td class="text-right">{{ $row->is_withdrawal ? '-' : Format::money($row->Jumlah) }}</td>
                        <td class="text-right">{{ $row->is_withdrawal ? Format::money($row->Jumlah) : '-' }}</td>
                        <td class="text-right font-semibold text-slate-900">{{ Format::money($row->running_balance) }}</td>
                        <td>{{ $row->Kasir }}</td>
                        <td class="print:hidden">
                            @if ($row->is_locked)
                            <span class="flex justify-end text-slate-300" title="Terkunci: sudah dibukukan"><x-icon name="lock" class="size-4" /></span>
                            @else
                            <x-row-actions :delete="route('simpanan.transaksi.destroy', $row->Id)" confirm="Hapus transaksi ini?">
                                <button type="button" @click="editing = !editing" class="rounded-lg p-1.5 text-slate-400 hover:bg-brand-50 hover:text-brand-700" aria-label="Ubah"><x-icon name="pencil" class="size-4" /></button>
                            </x-row-actions>
                            @endif
                        </td>
                    </tr>
                    @unless ($row->is_locked)
                    <tr x-cloak x-show="editing" class="bg-brand-50/40 print:hidden">
                        <td colspan="8" class="px-4 py-3">
                            <form method="POST" action="{{ route('simpanan.transaksi.update', $row->Id) }}" class="flex flex-wrap items-end gap-3">
                                @csrf
                                @method('PUT')
                                <label><span class="field-label">Tanggal</span><input type="datetime-local" name="tanggal" value="{{ Format::date($row->TglTrans, 'Y-m-d\TH:i') }}" class="input" required></label>
                                <label><span class="field-label">Jenis</span>
                                    <select name="kode" class="input">@foreach ($types as $code => $name)<option value="{{ $code }}" @selected($code === $row->KdTrans)>{{ $name }}</option>@endforeach</select>
                                </label>
                                <label><span class="field-label">Jumlah</span><x-money name="jumlah" :value="$row->Jumlah" required /></label>
                                <label><span class="field-label">Kasir</span>
                                    <select name="kasir" class="input">@foreach ($cashiers->push($row->Kasir)->filter()->unique() as $cashier)<option @selected($cashier === $row->Kasir)>{{ $cashier }}</option>@endforeach</select>
                                </label>
                                <button type="submit" class="btn btn-primary">Simpan</button>
                            </form>
                        </td>
                    </tr>
                    @endunless
                </tbody>
                @empty
                <tbody><tr><td colspan="8" class="px-4 py-10 text-center text-slate-400">Belum ada transaksi.</td></tr></tbody>
                @endforelse
            </table>
        </div>

        <p class="px-5 py-3 text-xs text-slate-500">S01 Simpanan Pokok &middot; S02 Simpanan Wajib &middot; S03 Simpanan Sukarela &middot; S04 Simpanan Berjangka &middot; T = penarikan</p>
    </div>
</div>
@endsection
