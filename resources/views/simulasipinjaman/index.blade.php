@extends('layouts.app')

@section('title', 'Simulasi Pinjaman')

@php
    // Aturan potongan dan pilihan tenor; nanti bisa dipindah ke tabel pengaturan
    $settings = [
        'tenors' => [3, 6, 10, 12, 18, 24, 36],
        'admin_rate' => 2,          // % dari pinjaman
        'survey_rate' => 0.5,       // % dari pinjaman
        'principal_saving' => 100000,
        'mandatory_saving' => 50000, // dipotong di awal dan ditambahkan ke angsuran tiap bulan
        'rounding' => 1000,          // angsuran dibulatkan ke atas
    ];
@endphp

@section('content')
<div class="mx-auto max-w-3xl space-y-6" x-data="{ tab: 'koperasi' }">
    <x-page-header title="Simulasi Pinjaman" description="Hitung angsuran per bulan dan jumlah yang diterima anggota." />

    {{-- Tabs --}}
    <div class="grid grid-cols-2 gap-1 rounded-xl border border-slate-200/80 bg-white p-1 text-sm font-semibold shadow-[0_1px_2px_rgb(15_23_42/0.04)]">
        <button type="button" @click="tab = 'koperasi'"
            :class="tab === 'koperasi' ? 'bg-brand-700 text-white shadow-sm' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-700'"
            class="rounded-lg px-4 py-2.5 transition">
            Simulasi Koperasi
        </button>
        <button type="button" @click="tab = 'tenor'"
            :class="tab === 'tenor' ? 'bg-brand-700 text-white shadow-sm' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-700'"
            class="rounded-lg px-4 py-2.5 transition">
            Simulasi Tenor Bebas
        </button>
    </div>

    <div x-show="tab === 'koperasi'" x-data="loanSimulation(@js($settings))" class="space-y-6">

        {{-- Input form --}}
        <form @submit.prevent="simulate()" class="card p-5 sm:p-6">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-[2fr_1fr]">
                <label class="block">
                    <span class="field-label">Jumlah Pinjaman</span>
                    <span class="relative block">
                        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm font-medium text-slate-400">Rp</span>
                        <input
                            type="text"
                            inputmode="numeric"
                            :value="amountText"
                            @input="setAmount($event)"
                            placeholder="0"
                            class="input pl-10 text-base font-semibold">
                    </span>
                </label>

                <label class="block">
                    <span class="field-label">Bunga</span>
                    <span class="relative block">
                        <input
                            type="text"
                            inputmode="numeric"
                            maxlength="3"
                            :value="rateText"
                            @input="rateText = digitsOnly($event)"
                            class="input pr-9 text-base font-semibold">
                        <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm font-medium text-slate-400">%</span>
                    </span>
                </label>
            </div>

            <button type="submit" class="btn btn-primary mt-5 w-full py-2.5">
                <x-icon name="calculator" class="size-4" /> Simulasi
            </button>
        </form>

        {{-- Result --}}
        <div x-cloak x-show="result" x-transition class="space-y-4">
            <template x-if="result">
                <div class="space-y-4">
                    <div class="grid grid-cols-2 gap-4">
                        <div class="card p-5">
                            <p class="text-sm text-slate-500">Jumlah Pinjaman</p>
                            <p class="mt-1 text-xl font-bold tracking-tight text-slate-900" x-text="rupiah(result.amount)"></p>
                        </div>
                        <div class="card p-5">
                            <p class="text-sm text-slate-500">Jumlah Diterima</p>
                            <p class="mt-1 text-xl font-bold tracking-tight text-emerald-600" x-text="rupiah(result.received)"></p>
                        </div>
                    </div>

                    <div class="card overflow-hidden">
                        <div class="grid grid-cols-[1fr_auto] gap-4 border-b border-slate-100 bg-slate-50/60 px-5 py-2.5 text-xs font-medium text-slate-500">
                            <span>Tenor</span>
                            <span>Angsuran / Bulan</span>
                        </div>

                        <div class="divide-y divide-slate-100">
                            <template x-for="row in result.rows" :key="row.tenor">
                                <button type="button" @click="detail = row" class="group flex w-full items-center gap-4 px-5 py-3.5 text-left transition hover:bg-brand-50/50">
                                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand-50 text-sm font-bold text-brand-700 transition group-hover:bg-brand-100" x-text="row.tenor"></span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block font-semibold text-slate-900" x-text="row.tenor + ' bulan'"></span>
                                        <span class="block text-xs text-slate-500" x-text="'Bunga ' + result.rate + '% · Berakhir ' + row.endDate"></span>
                                    </span>
                                    <span class="text-right font-bold text-slate-900 tabular-nums" x-text="rupiah(row.rounded)"></span>
                                    <x-icon name="chevron-down" class="size-4 -rotate-90 text-slate-300 transition group-hover:text-brand-600" />
                                </button>
                            </template>
                        </div>
                    </div>

                    <p class="text-center text-xs text-slate-400">Klik salah satu tenor untuk melihat rincian.</p>

                    <button type="button" @click="reset()" class="btn btn-secondary w-full">
                        Selesai
                    </button>
                </div>
            </template>
        </div>

        {{-- Detail modal --}}
        <div
            x-cloak
            x-show="detail"
            x-transition.opacity
            @keydown.escape.window="detail = null"
            class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/50 p-4 backdrop-blur-sm">
            <template x-if="detail">
                <div @click.outside="detail = null" class="my-8 w-full max-w-md rounded-2xl bg-white shadow-xl">
                    <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                        <h2 class="card-title">Detail Simulasi</h2>
                        <button type="button" @click="detail = null" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="Tutup">
                            <x-icon name="x" />
                        </button>
                    </div>

                    <div class="p-5">
                        @include('simulasipinjaman.partials.rincian', [
                            'amount' => 'result.amount',
                            'rate' => 'result.rate',
                            'data' => 'result',
                            'row' => 'detail',
                        ])
                    </div>
                </div>
            </template>
        </div>
    </div>

    {{-- Simulasi tenor bebas: perhitungan flat sama seperti Simulasi Koperasi, tenor diisi sendiri --}}
    <div x-cloak x-show="tab === 'tenor'" x-data="customTenorSimulation(@js($settings))" class="space-y-6">
        <div class="card p-5 sm:p-6">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-[2fr_1fr_1fr]">
                <label class="block">
                    <span class="field-label">Jumlah Pinjaman</span>
                    <span class="relative block">
                        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm font-medium text-slate-400">Rp</span>
                        <input
                            type="text"
                            inputmode="numeric"
                            :value="amountText"
                            @input="setAmount($event)"
                            placeholder="0"
                            class="input pl-10 text-base font-semibold">
                    </span>
                </label>

                <label class="block">
                    <span class="field-label">Bunga</span>
                    <span class="relative block">
                        <input
                            type="text"
                            inputmode="numeric"
                            maxlength="3"
                            :value="rateText"
                            @input="rateText = digitsOnly($event)"
                            class="input pr-9 text-base font-semibold">
                        <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm font-medium text-slate-400">%</span>
                    </span>
                </label>

                <label class="block">
                    <span class="field-label">Jangka Waktu</span>
                    <span class="relative block">
                        <input
                            type="text"
                            inputmode="numeric"
                            maxlength="3"
                            :value="monthsText"
                            @input="monthsText = digitsOnly($event)"
                            class="input pr-14 text-base font-semibold">
                        <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm font-medium text-slate-400">bulan</span>
                    </span>
                </label>
            </div>

            <div class="mt-5 flex items-center justify-between gap-4 rounded-xl bg-brand-50 px-4 py-3.5">
                <span class="text-sm font-medium text-brand-800">Angsuran / Bulan</span>
                <span class="text-xl font-bold text-brand-700 tabular-nums" x-text="schedule ? rupiah(schedule.rounded) : '-'"></span>
            </div>
        </div>

        {{-- Rincian --}}
        <template x-if="schedule">
            <div class="card p-5 sm:p-6">
                @include('simulasipinjaman.partials.rincian', [
                    'amount' => 'amount',
                    'rate' => 'rate',
                    'data' => 'schedule',
                    'row' => 'schedule',
                ])
            </div>
        </template>

        <div x-show="schedule" class="card overflow-hidden">
            <h2 class="card-title px-5 pt-5 pb-3">Jadwal Angsuran</h2>

            <div class="max-h-[32rem] overflow-auto">
                <table class="w-full text-sm tabular-nums">
                    <thead class="sticky top-0 border-y border-slate-100 bg-slate-50 text-xs text-slate-500">
                        <tr>
                            <th class="px-4 py-2.5 text-center font-medium">Bulan</th>
                            <th class="px-4 py-2.5 text-right font-medium">Sisa Pokok</th>
                            <th class="px-4 py-2.5 text-right font-medium">Angsuran Pokok</th>
                            <th class="px-4 py-2.5 text-right font-medium">Bunga</th>
                            <th class="px-4 py-2.5 text-right font-medium">Simp. Wajib</th>
                            <th class="px-4 py-2.5 text-right font-medium">Angsuran</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="row in schedule?.rows ?? []" :key="row.month">
                            <tr class="transition hover:bg-slate-50/60">
                                <td class="px-4 py-2.5 text-center text-slate-500" x-text="row.month"></td>
                                <td class="px-4 py-2.5 text-right text-slate-700" x-text="number(row.balance)"></td>
                                <td class="px-4 py-2.5 text-right text-slate-700" x-text="number(schedule.principalRounded)"></td>
                                <td class="px-4 py-2.5 text-right text-slate-700" x-text="number(schedule.interest)"></td>
                                <td class="px-4 py-2.5 text-right text-slate-700" x-text="number(settings.mandatory_saving)"></td>
                                <td class="px-4 py-2.5 text-right font-semibold text-slate-900" x-text="number(schedule.rounded)"></td>
                            </tr>
                        </template>
                    </tbody>
                    <tfoot class="sticky bottom-0 bg-brand-50 font-semibold text-brand-900">
                        <tr>
                            <td colspan="2" class="px-4 py-2.5 text-center">Total</td>
                            <td class="px-4 py-2.5 text-right" x-text="number((schedule?.principalRounded ?? 0) * (schedule?.tenor ?? 0))"></td>
                            <td class="px-4 py-2.5 text-right" x-text="number((schedule?.interest ?? 0) * (schedule?.tenor ?? 0))"></td>
                            <td class="px-4 py-2.5 text-right" x-text="number(settings.mandatory_saving * (schedule?.tenor ?? 0))"></td>
                            <td class="px-4 py-2.5 text-right" x-text="number((schedule?.rounded ?? 0) * (schedule?.tenor ?? 0))"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    // Dipakai bersama oleh Simulasi Koperasi dan Simulasi Tenor Bebas
    function loanHelpers(settings) {
        return {
            settings,
            amount: 0,
            amountText: '',

            setAmount(event) {
                this.amount = Number(event.target.value.replace(/\D/g, '')) || 0;
                this.amountText = this.amount ? new Intl.NumberFormat('id-ID').format(this.amount) : '';
                event.target.value = this.amountText;
            },

            // Bunga dan jangka waktu hanya bilangan bulat: angka setelah koma/titik dibuang, selain angka dihapus
            digitsOnly(event) {
                const value = event.target.value.replace(/[.,].*/, '').replace(/\D/g, '');
                event.target.value = value;

                return value;
            },

            deductionsFor(amount) {
                const deductions = [
                    { label: 'Biaya Admin', value: Math.round(amount * this.settings.admin_rate / 100) },
                    { label: 'Biaya Survey', value: Math.round(amount * this.settings.survey_rate / 100) },
                    { label: 'Simpanan Pokok', value: this.settings.principal_saving },
                    { label: 'Simpanan Wajib', value: this.settings.mandatory_saving },
                ];
                const totalDeduction = deductions.reduce((sum, item) => sum + item.value, 0);

                return { deductions, totalDeduction, received: amount - totalDeduction };
            },

            // Bunga flat: dihitung dari pinjaman awal dan sama setiap bulan
            installmentFor(amount, interest, tenor) {
                // Angsuran pokok dibulatkan ke atas dulu (mis. 416.667 -> 417.000), baru ditambah bunga dan simpanan wajib
                const principal = amount / tenor;
                const principalRounded = this.roundUp(principal);
                const total = principalRounded + interest + this.settings.mandatory_saving;

                return {
                    tenor,
                    principal,
                    principalRounded,
                    total,
                    rounded: this.roundUp(total),
                    endDate: this.endDate(tenor),
                };
            },

            roundUp(value) {
                // Toleransi kecil supaya hasil bagi pas (mis. 5.550.000,0000001) tidak ikut naik
                return Math.ceil(value / this.settings.rounding - 1e-9) * this.settings.rounding;
            },

            endDate(tenor) {
                const date = new Date();
                const day = date.getDate();
                date.setDate(1);
                date.setMonth(date.getMonth() + tenor);
                date.setDate(Math.min(day, new Date(date.getFullYear(), date.getMonth() + 1, 0).getDate()));

                return [date.getDate(), date.getMonth() + 1].map(n => String(n).padStart(2, '0')).join('-') + '-' + date.getFullYear();
            },

            rupiah(value) {
                return 'Rp ' + new Intl.NumberFormat('id-ID').format(value);
            },
        };
    }

    function loanSimulation(settings) {
        return {
            ...loanHelpers(settings),
            rateText: '1',
            result: null,
            detail: null,

            get rate() {
                return Number(this.rateText) || 0;
            },

            simulate() {
                if (this.amount <= 0) return;

                const amount = this.amount;
                const interest = Math.round(amount * this.rate / 100);

                this.result = {
                    amount,
                    rate: this.rate,
                    interest,
                    ...this.deductionsFor(amount),
                    rows: this.settings.tenors.map(tenor => this.installmentFor(amount, interest, tenor)),
                };
            },

            reset() {
                this.amount = 0;
                this.amountText = '';
                this.rateText = '1';
                this.result = null;
                this.detail = null;
            },
        };
    }

    function customTenorSimulation(settings) {
        return {
            ...loanHelpers(settings),
            rateText: '1',
            monthsText: '12',

            get rate() {
                return Number(this.rateText) || 0;
            },

            get months() {
                return Number(this.monthsText) || 0;
            },

            // Dihitung ulang otomatis setiap input berubah
            get schedule() {
                const months = this.months;
                if (this.amount <= 0 || months <= 0) return null;

                const interest = Math.round(this.amount * this.rate / 100);
                const installment = this.installmentFor(this.amount, interest, months);

                return {
                    ...installment,
                    interest,
                    ...this.deductionsFor(this.amount),
                    rows: Array.from({ length: months }, (_, i) => ({
                        month: i + 1,
                        balance: Math.max(this.amount - installment.principalRounded * (i + 1), 0),
                    })),
                };
            },

            number(value, decimals = 0) {
                return new Intl.NumberFormat('id-ID', {
                    minimumFractionDigits: decimals,
                    maximumFractionDigits: decimals,
                }).format(value);
            },
        };
    }
</script>
@endpush
