@props(['current' => null])

@php
    $qualityClasses = [
        'Lancar' => 'bg-emerald-50 text-emerald-700',
        'Kurang Lancar' => 'bg-amber-50 text-amber-700',
        'Diragukan' => 'bg-orange-50 text-orange-700',
        'Macet' => 'bg-rose-50 text-rose-700',
    ];
@endphp

<div {{ $attributes->merge(['class' => 'border-t border-slate-100 px-5 py-4 text-xs text-slate-600']) }}>
    <p class="flex flex-wrap items-center gap-2 font-semibold text-slate-900">
        Keterangan Kualitas Pinjaman
        @if ($current)
        <span class="font-normal text-slate-600">· status anggota ini</span>
        <span class="badge {{ $qualityClasses[$current] }}">{{ $current }}</span>
        @endif
    </p>

    <table class="mt-2 w-full max-w-md border-collapse">
        <thead class="bg-slate-50 text-slate-500">
            <tr>
                <th class="border border-slate-200 px-3 py-1.5 text-left font-medium">No.</th>
                <th class="border border-slate-200 px-3 py-1.5 text-left font-medium">Kolektabilitas (menunggak)</th>
                <th class="border border-slate-200 px-3 py-1.5 text-left font-medium">Kualitas</th>
            </tr>
        </thead>
        <tbody>
            @foreach (\App\Support\LoanPortfolio::QUALITY_RULES as $quality => $range)
            <tr class="{{ $quality === $current ? 'bg-slate-50 font-semibold' : '' }}">
                <td class="border border-slate-200 px-3 py-1.5">{{ $loop->iteration }}.</td>
                <td class="border border-slate-200 px-3 py-1.5 tabular-nums">{{ $range }}</td>
                <td class="border border-slate-200 px-3 py-1.5">
                    <span class="badge {{ $qualityClasses[$quality] }}">{{ $quality }}</span>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <p class="mt-3">
        Jumlah bulan menunggak = banyaknya angsuran yang sudah jatuh tempo tapi belum dibayar.
        Selama belum lunas, tunggakan terus bertambah tiap bulan walaupun sudah lewat jangka waktu
        (bulan setelah jangka waktu hanya ditagih bunga). Tidak ada denda keterlambatan.
    </p>
</div>
