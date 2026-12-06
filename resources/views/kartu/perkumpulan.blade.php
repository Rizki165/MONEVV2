@extends('layouts.app')

@section('title', 'Anggota Perkumpulan')

@php
    use App\Support\Format;

    $birthDate = Format::date($member->TglLahir, 'Y-m-d');
    $sections = [
        'Diterima Sebagai Anggota' => [
            'No. Urut' => '',
            'No. Anggota' => $member->NoAnggota,
            'Nama Lengkap' => $member->NmAnggota,
            'Umur' => $birthDate === '-' ? '-' : \Illuminate\Support\Carbon::parse($birthDate)->age,
            'Jenis Kelamin' => ['L' => 'Laki-laki', 'P' => 'Perempuan'][$member->JnsKelamin] ?? '-',
            'Pekerjaan' => $member->Pekerjaan,
            'Alamat' => $member->AlamatTinggal ?: $member->AlamatKTP,
            'Tgl. Masuk Menjadi Anggota' => Format::date($member->TglGabung),
            'Cap Ibu Jari Kiri Anggota' => null,
            'Tanda Tangan Anggota' => null,
            'Tanda Tangan Ketua dan Tanggal' => null,
        ],
        'Berhenti Sebagai Anggota' => [
            'Tanggal Minta Berhenti' => str_replace('-', '', Format::date($member->TglMinta_Keluar)),
            'Tanggal Berhenti / Dipecat' => str_replace('-', '', Format::date($member->TglKeluar)),
            'Sebab-sebab Berhenti / Dipecat' => $member->AlasanKeluar,
            'Tanda Tangan Ketua dan Tanggal ' => null,
        ],
    ];
    $number = 0;
@endphp

@section('content')
<div class="max-w-3xl space-y-6">
    <x-page-header title="Anggota Perkumpulan" :description="$member->NmAnggota" class="print:hidden">
        <x-export-button />
        <button type="button" onclick="window.print()" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Cetak</button>
    </x-page-header>

    <div data-export class="card overflow-hidden print:border-0 print:shadow-none">
        <x-report-heading title="Anggota Perkumpulan Koperasi" />
        <table class="w-full border-collapse text-sm [&_td]:border [&_td]:border-slate-200 [&_td]:px-4 [&_td]:py-2">
            @foreach ($sections as $heading => $fields)
            <tr><td colspan="3" class="bg-slate-50 text-center font-semibold text-slate-900 uppercase">{{ $heading }}</td></tr>
                @foreach ($fields as $label => $value)
                <tr class="{{ $value === null && ! str_starts_with($label, 'Sebab') ? 'h-20' : '' }}">
                    <td class="w-12 text-center text-slate-500">{{ ++$number }}</td>
                    <td class="w-64 text-slate-600">{{ $label }}</td>
                    <td class="font-medium text-slate-900">{{ $value }}</td>
                </tr>
                @endforeach
            @endforeach
        </table>
    </div>
</div>
@endsection
