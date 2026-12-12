@extends('layouts.app')

@section('title', 'Angsuran ' . $loan->NoPinjam)

@php
    use App\Support\Format;
    use App\Support\LoanPayments;

    $same = fn ($items) => $items->combine($items);
    // Anggota biasanya membayar jumlah yang sama dengan bulan sebelumnya
    $previous = $payments->last();
    $suggestedPrincipal = min((int) ($previous->AngsuranPokok ?? ceil($loan->JmlAngsur / 1000) * 1000), $balance);
@endphp

@section('content')
<div class="space-y-6">
    <x-page-header :title="$loan->NmPeminjam" :description="'Pinjaman ' . $loan->NoPinjam . ' · ' . $loan->NoKontrak">
        <x-export-button />
        <a href="{{ route('anggota.show', $loan->NoKTP) }}" class="btn btn-secondary"><x-icon name="user" class="size-4" /> Halaman Anggota</a>
        <a href="{{ route('kartuangsuran', ['anggota' => $loan->NoPinjam]) }}" class="btn btn-secondary"><x-icon name="file-text" class="size-4" /> Kartu Angsuran</a>
    </x-page-header>

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-stat-card label="Jumlah Pinjaman" :value="Format::money($loan->JmlPinjaman)" :subtitle="Format::date($loan->TglPinjam) . ' · ' . (int) $loan->LamaAngsur . ' bulan'" />
        <x-stat-card label="Sisa Pinjaman" :value="Format::money($loan->SisaP)" :subtitle="$loan->SisaP > 0 ? 'Belum lunas' : 'Lunas ' . Format::date($loan->TglLunas)" />
        <x-stat-card label="Angsuran per Bulan" :value="Format::money($loan->JmlAngsur + $loan->JmlBunga)" :subtitle="'Pokok ' . Format::money($loan->JmlAngsur) . ' + bunga ' . Format::money($loan->JmlBunga)" />
        <x-stat-card label="Kolektor" :value="$loan->Penagih ?: '-'" :subtitle="$payments->count() . ' angsuran sudah dibayar'" />
    </div>

    @if (($loan->SisaP > 0 || $editing) && auth()->user()->can('input'))
    <form
        method="POST"
        action="{{ $editing ? route('angsuran.update', (int) $editing->Id) : route('angsuran.store', $loan->NoPinjam) }}"
        x-data="{
            date: @js(old('TglBayar', $editing ? substr($editing->TglBayar, 0, 10) : today()->toDateString())),
            interest: @js((int) old('AngsuranBunga', $editing->AngsuranBunga ?? $previous->AngsuranBunga ?? $loan->JmlBunga)),
            withSavings: @js(! $editing && (old('SimpananWajib') || old('SimpananSukarela'))),
            mandatory: @js($editing ? '' : old('SimpananWajib', '')),
            voluntary: @js($editing ? '' : old('SimpananSukarela', '')),
            toggleSavings() {
                this.mandatory = this.withSavings ? @js($usualDeposit ?: '') : '';
                this.voluntary = '';
            },
            get total() { return [this.principal, this.interest, this.penalty, this.mandatory, this.voluntary].reduce((sum, value) => sum + (Number(value) || 0), 0); },
            money(value) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(value); },
            principal: @js((int) old('AngsuranPokok', $editing->AngsuranPokok ?? $suggestedPrincipal)),
            penalty: @js((int) old('Denda', $editing->Denda ?? 0)),
            balance: @js($balance),
            updatePenalty() {
                const days = Math.round((new Date(this.date) - new Date('{{ $dueDate->toDateString() }}')) / 86400000) - {{ (int) $loan->Toleransi_Denda }};
                this.penalty = Math.round(Math.max(days, 0) * {{ LoanPayments::penaltyPerDay($loan) }});
            },
        }"
        @unless ($editing || old('TglBayar')) x-init="updatePenalty()" @endunless
        class="card p-5">
        @csrf
        @if ($editing) @method('PUT') @endif

        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="card-title">{{ $editing ? 'Ubah Pembayaran Terakhir' : 'Pembayaran Angsuran ke-' . $next['number'] }}</h2>
            <span class="badge bg-amber-50 text-amber-700">Jatuh tempo {{ $dueDate->format('d/m/Y') }}</span>
        </div>

        <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-field label="Tanggal Bayar" name="TglBayar" type="date" x-model="date" @change="updatePenalty()" required />
            <x-field label="Angsuran Pokok" name="AngsuranPokok" type="money" x-model="principal" :hint="$previous && ! $editing ? 'Sama dengan pembayaran terakhir.' : null" required />
            <x-field label="Angsuran Bunga" name="AngsuranBunga" type="money" x-model="interest" required />
            <x-field label="Denda" name="Denda" type="money" x-model="penalty" :hint="$loan->Persen_Denda > 0 ? 'Otomatis kalau terlambat, bisa diubah.' : 'Pinjaman ini tanpa denda.'" />
            <x-field label="Diterima / Kolektor" name="Terima" :value="$editing?->Terima ?? session('kasir')" :options="$same($editing ? $collectors->push($editing->Terima)->unique() : $collectors)" required />
            <x-field label="Cara Bayar" name="CaraBayar" :value="$editing?->CaraBayar ?? '1-1111'" :options="$accounts" required />
        </div>

        @if ($savingsAccount && ! $editing)
        {{-- Simpanan tidak wajib, jadi baru tercatat kalau dicentang --}}
        <div class="mt-5 rounded-xl border p-4 transition" :class="withSavings ? 'border-brand-300 bg-brand-50/40' : 'border-slate-200'">
            <label class="flex cursor-pointer items-center gap-3">
                <input type="checkbox" x-model="withSavings" @change="toggleSavings()" class="size-5 accent-brand-700">
                <span>
                    <span class="block text-sm font-semibold text-slate-900">Sekalian setor simpanan</span>
                    <span class="block text-xs text-slate-500">Tidak wajib. Centang kalau anggota juga menyetor simpanan, langsung masuk ke rekening {{ $savingsAccount }}.</span>
                </span>
            </label>
            <div x-cloak x-show="withSavings" class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field label="Simpanan Wajib" name="SimpananWajib" type="money" x-model="mandatory" />
                <x-field label="Simpanan Sukarela" name="SimpananSukarela" type="money" x-model="voluntary" />
            </div>
        </div>
        @elseif (! $editing)
        <p class="mt-5 rounded-xl border border-slate-200 p-4 text-sm text-slate-500">
            Anggota ini belum punya rekening simpanan.
            <a href="{{ route('rekening.create', ['anggota' => $loan->NoKTP]) }}" class="font-semibold text-brand-700 hover:underline">Buka rekening</a> kalau mau sekalian menyetor simpanan.
        </p>
        @endif

        <div class="mt-5 flex flex-wrap items-center gap-x-8 gap-y-3 rounded-xl bg-brand-50 p-4">
            <div>
                <p class="text-xs text-slate-500">Uang yang diterima</p>
                <p class="text-2xl font-bold text-brand-700 tabular-nums" x-text="money(total)"></p>
            </div>
            <div>
                <p class="text-xs text-slate-500">Sisa pinjaman setelah dibayar</p>
                <p class="text-lg font-semibold text-slate-900 tabular-nums" x-text="money(balance - (principal || 0))"></p>
            </div>
            <button type="submit" class="btn btn-primary ml-auto py-3">Simpan Pembayaran</button>
            @if ($editing)
            <a href="{{ route('angsuran.show', $loan->NoPinjam) }}" class="btn btn-secondary">Batal</a>
            @endif
        </div>
    </form>
    @endif

    <div data-export class="card overflow-hidden">
        <h2 class="card-title px-5 pt-5">Riwayat Pembayaran</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-left text-sm tabular-nums">
                <thead class="border-y border-slate-100 bg-slate-50/60 text-xs text-slate-500">
                    <tr class="[&_th]:px-4 [&_th]:py-2.5 [&_th]:font-medium">
                        <th>Ke</th><th>Jatuh Tempo</th><th>Tgl. Bayar</th>
                        <th class="text-right">Pokok</th><th class="text-right">Bunga</th><th class="text-right">Denda</th><th class="text-right">Jumlah</th><th class="text-right">Sisa</th>
                        <th>Diterima</th><th>Cara Bayar</th><th class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 [&_td]:px-4 [&_td]:py-2.5">
                    @forelse ($payments as $payment)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td>{{ Format::date($payment->TglJTA) }}</td>
                        <td>{{ Format::date($payment->TglBayar) }}</td>
                        <td class="text-right">{{ Format::money($payment->AngsuranPokok) }}</td>
                        <td class="text-right">{{ Format::money($payment->AngsuranBunga) }}</td>
                        <td class="text-right">{{ Format::money($payment->Denda) }}</td>
                        <td class="text-right font-semibold text-slate-900">{{ Format::money($payment->AngsuranPokok + $payment->AngsuranBunga + $payment->Denda) }}</td>
                        <td class="text-right">{{ Format::money($payment->SisaNow) }}</td>
                        <td>{{ $payment->Terima }}</td>
                        <td>{{ $accounts[$payment->CaraBayar] ?? $payment->CaraBayar }}</td>
                        <td>
                            @if ($lastOpenId === (int) $payment->Id)
                            <x-row-actions :edit="route('angsuran.show', ['pinjaman' => $loan->NoPinjam, 'ubah' => $lastOpenId])" :delete="route('angsuran.destroy', $lastOpenId)" confirm="Batalkan pembayaran ini? Simpanan yang disetor bersamanya tidak ikut dibatalkan, hapus lewat Buku Simpanan." />
                            @else
                            <span class="flex justify-end text-slate-300" title="Terkunci: sudah dibukukan atau bukan pembayaran terakhir"><x-icon name="lock" class="size-4" /></span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="11" class="py-10! text-center text-slate-400">Belum ada pembayaran.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
