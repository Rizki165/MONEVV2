{{--
    Rincian satu simulasi. Semua variabel berisi ekspresi Alpine:
    $amount  = jumlah pinjaman
    $rate    = bunga (%)
    $data    = objek dengan interest, deductions, totalDeduction, received
    $row     = objek dengan tenor, principal, principalRounded, total, rounded, endDate
--}}
@php
    $rowClass = 'flex items-center justify-between gap-4 py-2.5';
@endphp

<div class="space-y-5 text-sm">
    <div class="text-center">
        <p class="text-xs font-semibold tracking-wider text-brand-600 uppercase">Simulasi</p>
        <p class="mt-1 text-2xl font-bold tracking-tight text-slate-900" x-text="{{ $row }}.tenor + ' Bulan'"></p>
        <span class="badge mt-2 bg-slate-100 text-slate-600" x-text="'Bunga ' + {{ $rate }} + '%'"></span>
    </div>

    <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 px-4">
        <div class="{{ $rowClass }}">
            <span class="text-slate-500">Jumlah Pinjaman</span>
            <span class="font-bold text-slate-900" x-text="rupiah({{ $amount }})"></span>
        </div>
        <div class="{{ $rowClass }}">
            <span class="text-slate-500" x-text="'Bunga ' + {{ $rate }} + ' %'"></span>
            <span class="text-slate-900" x-text="rupiah({{ $data }}.interest)"></span>
        </div>
        <div class="{{ $rowClass }}">
            <span class="text-slate-500">Tenor</span>
            <span class="text-slate-900" x-text="{{ $row }}.tenor + ' bulan'"></span>
        </div>
    </div>

    <div>
        <h3 class="mb-2 text-xs font-semibold tracking-wider text-slate-400 uppercase">Rincian Potongan</h3>
        <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 px-4">
            <template x-for="item in {{ $data }}.deductions" :key="item.label">
                <div class="{{ $rowClass }}">
                    <span class="text-slate-500" x-text="item.label"></span>
                    <span class="text-slate-900" x-text="rupiah(item.value)"></span>
                </div>
            </template>
            <div class="{{ $rowClass }} font-semibold">
                <span class="text-slate-700">Total Potongan</span>
                <span class="text-rose-600" x-text="'- ' + rupiah({{ $data }}.totalDeduction)"></span>
            </div>
        </div>
    </div>

    <div class="flex items-center justify-between gap-4 rounded-xl bg-emerald-50 px-4 py-3.5">
        <span class="font-semibold text-emerald-800">Jumlah Diterima</span>
        <span class="text-lg font-bold text-emerald-700" x-text="rupiah({{ $data }}.received)"></span>
    </div>

    <div>
        <h3 class="mb-2 text-xs font-semibold tracking-wider text-slate-400 uppercase">Rincian Angsuran</h3>
        <div class="divide-y divide-slate-100 rounded-xl border border-slate-200 px-4">
            <div class="{{ $rowClass }}">
                <span class="text-slate-500">Pinjaman</span>
                <span class="text-slate-900" x-text="rupiah({{ $amount }})"></span>
            </div>
            <div class="{{ $rowClass }}">
                <span class="text-slate-500">Tenor</span>
                <span class="text-slate-900" x-text="{{ $row }}.tenor + ' bulan'"></span>
            </div>
            <div class="{{ $rowClass }}">
                <span class="text-slate-500">Angsuran Pokok</span>
                <span class="text-slate-900" x-text="rupiah(Math.round({{ $row }}.principal))"></span>
            </div>
            <div class="{{ $rowClass }}">
                <span class="text-slate-500">Pembulatan Angsuran Pokok</span>
                <span class="font-semibold text-slate-900" x-text="rupiah({{ $row }}.principalRounded)"></span>
            </div>
            <div class="{{ $rowClass }}">
                <span class="text-slate-500" x-text="'Bunga ' + {{ $rate }} + ' %'"></span>
                <span class="text-slate-900" x-text="rupiah({{ $data }}.interest)"></span>
            </div>
            <div class="{{ $rowClass }}">
                <span class="text-slate-500">Simp. Wajib per Bln</span>
                <span class="text-slate-900" x-text="rupiah(settings.mandatory_saving)"></span>
            </div>
            <div class="{{ $rowClass }}">
                <span class="text-slate-500">Jumlah Angsuran</span>
                <span class="text-slate-900" x-text="rupiah({{ $row }}.total)"></span>
            </div>
            <div class="{{ $rowClass }}">
                <span class="text-slate-500">Berakhir Pinjaman</span>
                <span class="text-slate-900" x-text="{{ $row }}.endDate"></span>
            </div>
        </div>
    </div>

    <div class="flex items-center justify-between gap-4 rounded-xl bg-brand-700 px-4 py-3.5 text-white">
        <span class="font-semibold">Angsuran / Bulan <span class="font-normal text-white/70">(pembulatan)</span></span>
        <span class="text-lg font-bold" x-text="rupiah({{ $row }}.rounded)"></span>
    </div>
</div>
