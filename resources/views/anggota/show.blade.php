@extends('layouts.app')

@section('title', $member->NmAnggota)

@php
    use App\Support\Billing;
    use App\Support\Format;
    use App\Support\Savings;

    $hasLeft = Format::date($member->TglKeluar) !== '-';
    $whatsapp = Format::whatsapp($member->NoTelp);
    $totalSavings = $accounts->sum('saldo');
    $late = $loans->where('days_left', '<', 0);
    $savingsKeys = collect(Savings::TYPES)->map(fn ($type) => $type['key']);
@endphp

@section('content')
<div class="space-y-6">
    {{-- Identitas --}}
    <div class="card flex flex-wrap items-center gap-4 p-5">
        @if (filled($member->foto))
        <img src="{{ route('anggota.foto', $member->NoKTP) }}" alt="" class="size-16 rounded-2xl object-cover">
        @else
        <span class="grid size-16 place-items-center rounded-2xl bg-brand-50 text-brand-600"><x-icon name="user" class="size-7" /></span>
        @endif

        <div class="min-w-0 flex-1 basis-64">
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                {{ $member->NmAnggota }}
                @if ($hasLeft) <span class="badge bg-slate-100 align-middle text-slate-500">Keluar {{ Format::date($member->TglKeluar) }}</span> @endif
            </h1>
            <p class="mt-1 text-sm text-slate-500">{{ $member->NoAnggota }} &middot; KTP {{ $member->NoKTP }}</p>
            <p class="text-sm text-slate-500">{{ collect([$member->AlamatTinggal, $member->NoTelp])->filter()->implode(' · ') ?: 'Alamat dan nomor telepon belum diisi' }}</p>
        </div>

        <div class="flex flex-wrap gap-2">
            @if ($whatsapp)
            <a href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener" class="btn btn-secondary"><x-icon name="message" class="size-4" /> WhatsApp</a>
            @endif
            <a href="{{ route('kartu.perkumpulan', $member->NoKTP) }}" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Kartu Anggota</a>
            @can('input')
            <a href="{{ route('anggota.edit', $member->NoKTP) }}" class="btn btn-secondary"><x-icon name="pencil" class="size-4" /> Ubah Data</a>
            @endcan
        </div>
    </div>

    @if ($late->isNotEmpty())
    <div class="flex items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">
        <x-icon name="alert-circle" class="size-4" />
        Angsuran terlambat {{ $late->max('overdue_months') }} bulan. Tagihan paling lama jatuh tempo {{ $late->first()->due_date->format('d/m/Y') }}.
    </div>
    @endif

    <div class="grid items-start gap-6 xl:grid-cols-2">
        {{-- Pinjaman --}}
        <section class="card p-5">
            <div class="flex items-center justify-between gap-3">
                <h2 class="card-title">Pinjaman</h2>
                @can('input')
                <a href="{{ route('pinjaman.create', ['anggota' => $member->NoKTP]) }}" class="text-sm font-semibold text-brand-700 hover:underline">+ Pinjaman Baru</a>
                @endcan
            </div>

            @forelse ($loans as $loan)
            <div class="mt-4 rounded-xl border border-slate-200 p-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs text-slate-500">Sisa pinjaman {{ $loan->NoPinjam }}</p>
                        <p class="text-2xl font-bold whitespace-nowrap text-slate-900 tabular-nums max-sm:text-xl">Rp {{ Format::money($loan->balance) }}</p>
                    </div>
                    <span class="badge {{ $loan->days_left < 0 ? 'bg-rose-50 text-rose-700' : ($loan->days_left <= 7 ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700') }}">
                        Jatuh tempo {{ $loan->due_date->format('d/m/Y') }}
                    </span>
                </div>
                <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100">
                    <div class="h-full rounded-full bg-brand-500" style="width: {{ round(($loan->JmlPinjaman - $loan->balance) / max($loan->JmlPinjaman, 1) * 100) }}%"></div>
                </div>
                <p class="mt-2 text-xs text-slate-500">
                    {{ (int) $loan->paid_count }} dari {{ (int) $loan->LamaAngsur }} angsuran sudah dibayar &middot; pinjaman awal Rp {{ Format::money($loan->JmlPinjaman) }}
                </p>
                <a href="{{ route('angsuran.show', $loan->NoPinjam) }}" class="btn btn-primary mt-4 w-full py-3">
                    <x-icon name="receipt" class="size-4" /> Terima Angsuran Rp {{ Format::money($loan->installment) }}
                </a>
            </div>
            @empty
            <p class="mt-4 rounded-xl bg-slate-50 px-4 py-6 text-center text-sm text-slate-500">Tidak ada pinjaman berjalan.</p>
            @endforelse

            @if ($paidOffLoans->isNotEmpty())
            <details class="mt-4 text-sm">
                <summary class="cursor-pointer font-medium text-slate-600 hover:text-slate-900">{{ $paidOffLoans->count() }} pinjaman sudah lunas</summary>
                <ul class="mt-2 divide-y divide-slate-100">
                    @foreach ($paidOffLoans as $loan)
                    <li class="flex justify-between gap-3 py-2">
                        <a href="{{ route('angsuran.show', $loan->NoPinjam) }}" class="font-medium text-brand-700 hover:underline">{{ $loan->NoPinjam }}</a>
                        <span class="text-slate-500">lunas {{ Format::date($loan->TglLunas) }}</span>
                        <span class="tabular-nums">{{ Format::money($loan->JmlPinjaman) }}</span>
                    </li>
                    @endforeach
                </ul>
            </details>
            @endif
        </section>

        {{-- Simpanan --}}
        <section class="card p-5">
            <div class="flex items-center justify-between gap-3">
                <h2 class="card-title">Simpanan</h2>
                @if ($accounts->isNotEmpty())
                <a href="{{ route('simpanan.show', $mainAccount) }}" class="text-sm font-semibold text-brand-700 hover:underline">Buku Simpanan</a>
                @endif
            </div>

            @if ($accounts->isEmpty())
            <div class="mt-4 rounded-xl bg-slate-50 px-4 py-6 text-center text-sm text-slate-500">
                <p>Anggota ini belum punya rekening simpanan.</p>
                @can('input')
                <a href="{{ route('rekening.create', ['anggota' => $member->NoKTP]) }}" class="btn btn-primary mt-3">Buka Rekening</a>
                @endcan
            </div>
            @else
            <p class="mt-3 text-2xl font-bold text-slate-900 tabular-nums">Rp {{ Format::money($totalSavings) }}</p>
            @can('input')

            <form
                method="POST"
                :action="@js(route('simpanan.transaksi.store', '__')).replace('__', account)"
                x-data="{
                    account: @js($mainAccount),
                    accounts: @js($accounts),
                    keys: @js($savingsKeys),
                    direction: @js(request('aksi') === 'tarik' ? 'T' : 'S'),
                    type: '02',
                    amount: @js(old('transaksi.0.jumlah', '')),
                    get balance() { return this.accounts[this.account][this.keys[this.type]]; },
                    get remaining() { return this.balance + (this.direction === 'S' ? 1 : -1) * (this.amount || 0); },
                    money(value) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(value); },
                }"
                @if (in_array(request('aksi'), ['setor', 'tarik'], true)) x-init="$nextTick(() => { $root.scrollIntoView({ block: 'center' }); $root.querySelector('[inputmode=numeric]').focus(); })" @endif
                class="mt-4 space-y-4">
                @csrf
                <input type="hidden" name="transaksi[0][kode]" :value="direction + type">

                <div class="grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 text-sm font-semibold">
                    @foreach (['S' => ['Setor', 'money-in'], 'T' => ['Tarik', 'money-out']] as $value => [$label, $icon])
                    <button type="button" @click="direction = '{{ $value }}'" :aria-pressed="direction === '{{ $value }}'" :class="direction === '{{ $value }}' ? 'bg-white text-brand-700 shadow-sm' : 'text-slate-500'" class="flex items-center justify-center gap-2 rounded-lg py-2 transition">
                        <x-icon :name="$icon" class="size-4" /> {{ $label }}
                    </button>
                    @endforeach
                </div>

                @if ($accounts->count() > 1)
                <label class="block">
                    <span class="field-label">Rekening</span>
                    <select x-model="account" class="input">
                        @foreach ($accounts as $number => $balance)
                        <option value="{{ $number }}">{{ $number }} (Rp {{ Format::money($balance['saldo']) }})</option>
                        @endforeach
                    </select>
                </label>
                @endif

                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    @foreach (Savings::TYPES as $code => $type)
                    <button type="button" @click="type = '{{ $code }}'" :aria-pressed="type === '{{ $code }}'" :class="type === '{{ $code }}' ? 'border-brand-500 bg-brand-50' : 'border-slate-200 hover:border-slate-300'" class="rounded-xl border p-3 text-left transition">
                        <span class="block text-xs text-slate-500">{{ str_replace('Simpanan ', '', $type['label']) }}</span>
                        <span class="block text-sm font-semibold text-slate-900 tabular-nums" x-text="money(accounts[account]['{{ $type['key'] }}'])"></span>
                    </button>
                    @endforeach
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="sm:col-span-2">
                        <span class="field-label">Jumlah</span>
                        <x-money name="transaksi[0][jumlah]" x-model="amount" required />
                    </label>
                    <label>
                        <span class="field-label">Tanggal</span>
                        <input type="datetime-local" name="transaksi[0][tanggal]" value="{{ old('transaksi.0.tanggal', now()->format('Y-m-d\TH:i')) }}" class="input" required>
                    </label>
                    <label>
                        <span class="field-label">Kasir</span>
                        <select name="transaksi[0][kasir]" class="input" required>
                            <option value="">- Pilih -</option>
                            @foreach ($cashiers as $cashier)
                            <option @selected($cashier === old('transaksi.0.kasir', session('kasir')))>{{ $cashier }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>

                <button type="submit" class="btn btn-primary w-full py-3" :disabled="!amount || remaining < 0 && direction === 'T'">
                    <span x-text="direction === 'S' ? 'Simpan Setoran' : 'Simpan Penarikan'"></span>
                </button>
                <p class="text-center text-xs" :class="remaining < 0 && direction === 'T' ? 'font-semibold text-rose-600' : 'text-slate-500'" x-text="remaining < 0 && direction === 'T' ? 'Saldo tidak cukup' : 'Saldo setelah transaksi ' + money(remaining)"></p>
            </form>
            @endcan
            @endif
        </section>
    </div>

    {{-- Riwayat --}}
    <section class="card overflow-hidden">
        <h2 class="card-title px-5 pt-5">Transaksi Terakhir</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <tbody class="divide-y divide-slate-100 border-t border-slate-100 [&_td]:py-3 [&_td]:pr-3 [&_td]:pl-5 max-sm:[&_td]:pl-3">
                    @forelse ($activities as $activity)
                    <tr>
                        <td class="whitespace-nowrap text-slate-500">{{ Format::date($activity->date) }}</td>
                        <td class="font-medium text-slate-900">{{ $activity->label }}</td>
                        <td class="text-slate-500 max-sm:hidden">{{ $activity->cashier }}</td>
                        <td class="text-right font-semibold whitespace-nowrap tabular-nums {{ $activity->is_withdrawal ? 'text-rose-600' : 'text-emerald-700' }}">{{ $activity->is_withdrawal ? '−' : '+' }} {{ Format::money($activity->amount) }}</td>
                        <td class="w-12 text-right">
                            <a href="{{ route('anggota.bukti', [$member->NoKTP, Format::date($activity->date, 'Y-m-d')]) }}" target="_blank" class="inline-block rounded-lg p-1.5 text-slate-400 hover:bg-brand-50 hover:text-brand-700" title="Cetak bukti" aria-label="Cetak bukti"><x-icon name="printer" class="size-4" /></a>
                        </td>
                    </tr>
                    @empty
                    <tr><td class="py-10! text-center text-slate-400">Belum ada transaksi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
