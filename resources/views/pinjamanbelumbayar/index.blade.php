@extends('layouts.app')

@section('title', 'Pinjaman Belum Bayar')

@php
    use App\Support\LoanPortfolio;
    use Illuminate\Support\Carbon;

    $dateTo = Carbon::parse(request('sampai', LoanPortfolio::reportDate()->toDateString()))->startOfDay();
    $dateFrom = Carbon::parse(request('dari', $dateTo->copy()->startOfMonth()->toDateString()))->startOfDay();

    $rows = LoanPortfolio::rows($dateTo)->filter(fn ($row) => $row['is_overdue'])->values();

    // Kolom tabel sesuai urutan laporan; group = header gabungan di atasnya
    $columns = [
        ['key' => 'no_pk', 'label' => 'No PK', 'type' => 'text'],
        ['key' => 'loan_date', 'label' => 'Tgl Pinjam', 'type' => 'date'],
        ['key' => 'tenor', 'label' => 'JW', 'type' => 'number'],
        ['key' => 'paid_off_date', 'label' => 'Tgl. Lunas', 'type' => 'date'],
        ['key' => 'name', 'label' => 'Nama Peminjam', 'type' => 'text'],
        ['key' => 'collector', 'label' => 'Kolektor', 'type' => 'text'],
        ['key' => 'rate', 'label' => 'Jasa', 'type' => 'percent'],
        ['key' => 'principal', 'label' => 'Pinjaman', 'type' => 'money', 'total' => true],
        ['key' => 'last_month_balance', 'label' => 'Sisa Pinjaman Bulan Lalu', 'type' => 'money', 'total' => true],
        ['key' => 'late_days', 'label' => 'Nunggak (Hr)', 'type' => 'number', 'group' => 'late'],
        ['key' => 'late_principal', 'label' => 'Pokok', 'type' => 'money', 'group' => 'late', 'total' => true],
        ['key' => 'late_interest', 'label' => 'Bunga', 'type' => 'money', 'group' => 'late', 'total' => true],
        ['key' => 'arrears_months', 'label' => 'Nunggak (Bln)', 'type' => 'number', 'group' => 'arrears'],
        ['key' => 'arrears_principal', 'label' => 'Pokok', 'type' => 'money', 'group' => 'arrears', 'total' => true],
        ['key' => 'arrears_interest', 'label' => 'Bunga', 'type' => 'money', 'group' => 'arrears', 'total' => true],
        ['key' => 'arrears_total', 'label' => 'Jumlah', 'type' => 'money', 'group' => 'arrears', 'total' => true],
        ['key' => 'balance', 'label' => 'Sisa Pinjaman Bln Ini', 'type' => 'money', 'total' => true],
        ['key' => 'savings', 'label' => 'Saldo Simpanan', 'type' => 'money', 'total' => true],
        ['key' => 'status', 'label' => 'Ket', 'type' => 'text'],
    ];

    $groups = [
        'late' => ['label' => 'Terlambat Bulan Ini', 'class' => 'bg-amber-50 text-amber-800'],
        'arrears' => ['label' => 'Tunggakkan Bulan Lalu', 'class' => 'bg-rose-50 text-rose-800'],
    ];

    $statusClasses = [
        'Kurang Lancar' => 'bg-amber-50 text-amber-700',
        'Diragukan' => 'bg-orange-50 text-orange-700',
        'Macet' => 'bg-rose-50 text-rose-700',
    ];

    $headerClass = 'border border-slate-200 px-2.5 py-2 font-medium text-slate-600';
@endphp

@section('content')
<div class="space-y-6" x-data="unpaidLoanTable(@js($rows), @js($columns), @js($statusClasses))">
    <x-page-header title="Pinjaman Belum Bayar" description="Klik judul kolom untuk mengurutkan data (ascending / descending)." class="print:hidden">
        {{-- Tabel ini hanya memuat baris di halaman aktif, jadi semua baris ditampilkan dulu --}}
        <x-export-button onclick="" @click="const button = $el, size = perPage; perPage = 0; $nextTick(() => exportExcel(button).finally(() => perPage = size))" />
        <button type="button" onclick="window.print()" class="btn btn-secondary">
            <x-icon name="printer" class="size-4" /> Cetak
        </button>
    </x-page-header>

    {{-- Ringkasan --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3 print:hidden">
        <div class="card p-5">
            <div class="flex items-start justify-between gap-3">
                <p class="text-sm font-medium text-slate-500">Pinjaman Nunggak</p>
                <span class="grid size-9 place-items-center rounded-xl bg-rose-50 text-rose-600">
                    <x-icon name="alert-circle" class="size-[18px]" />
                </span>
            </div>
            <p class="mt-3 text-2xl font-bold tracking-tight text-slate-900" x-text="filtered.length + ' pinjaman'"></p>
        </div>

        <div class="card p-5">
            <div class="flex items-start justify-between gap-3">
                <p class="text-sm font-medium text-slate-500">Total Tunggakan</p>
                <span class="grid size-9 place-items-center rounded-xl bg-brand-50 text-brand-600">
                    <x-icon name="wallet" class="size-[18px]" />
                </span>
            </div>
            <p class="mt-3 text-2xl font-bold tracking-tight text-slate-900" x-text="'Rp ' + format(total('arrears_total'), 'money')"></p>
        </div>

        <div class="card p-5">
            <div class="flex items-start justify-between gap-3">
                <p class="text-sm font-medium text-slate-500">Sisa Pinjaman Bulan Ini</p>
                <span class="grid size-9 place-items-center rounded-xl bg-brand-50 text-brand-600">
                    <x-icon name="landmark" class="size-[18px]" />
                </span>
            </div>
            <p class="mt-3 text-2xl font-bold tracking-tight text-slate-900" x-text="'Rp ' + format(total('balance'), 'money')"></p>
        </div>
    </div>

    {{-- Filters --}}
    <div class="card p-5 print:hidden">
        <div class="flex flex-wrap items-end gap-4">
            <form method="GET" action="{{ route('pinjaman-belum-bayar') }}" class="flex flex-wrap items-end gap-3">
                <label>
                    <span class="field-label">Dari</span>
                    <input type="date" name="dari" value="{{ $dateFrom->toDateString() }}" class="input">
                </label>

                <label>
                    <span class="field-label">Sampai</span>
                    <input type="date" name="sampai" value="{{ $dateTo->toDateString() }}" class="input">
                </label>

                <button type="submit" class="btn btn-primary">
                    Tampilkan
                </button>
            </form>

            <span class="hidden h-9 w-px bg-slate-200 lg:block"></span>

            <label class="min-w-48 flex-1">
                <span class="field-label">Cari</span>
                <span class="relative block">
                    <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                    <input x-model="query" type="text" placeholder="No PK / Nama..." class="input pl-9">
                </span>
            </label>

            <label>
                <span class="field-label">Kolektor</span>
                <select x-model="collector" class="input">
                    <option value="">Semua</option>
                    <template x-for="option in options('collector')" :key="option">
                        <option :value="option" x-text="option"></option>
                    </template>
                </select>
            </label>

            <label>
                <span class="field-label">Ket</span>
                <select x-model="status" class="input">
                    <option value="">Semua</option>
                    <template x-for="option in options('status')" :key="option">
                        <option :value="option" x-text="option"></option>
                    </template>
                </select>
            </label>

            <label>
                <span class="field-label">Urutkan</span>
                <span class="flex">
                    <select x-model="sortKey" class="input rounded-r-none">
                        @foreach ($columns as $column)
                        <option value="{{ $column['key'] }}">
                            {{ $column['label'] }}{{ isset($column['group']) ? ' (' . $groups[$column['group']]['label'] . ')' : '' }}
                        </option>
                        @endforeach
                    </select>
                    <select x-model="sortDir" class="input -ml-px w-auto rounded-l-none">
                        <option value="asc">Ascending</option>
                        <option value="desc">Descending</option>
                    </select>
                </span>
            </label>
        </div>
    </div>

    {{-- Report table --}}
    <div data-export class="card overflow-hidden print:rounded-none print:border-0 print:shadow-none">
        <div class="border-b border-slate-100 px-5 py-4 text-center">
            <p data-export-text class="text-sm font-semibold tracking-wide text-slate-900">
                REKAPITULASI DAFTAR PINJAMAN NUNGGAK CABANG : {{ \App\Support\Branch::current()['name'] }}
            </p>
            <p data-export-text class="mt-0.5 text-xs text-slate-500">
                PER TANGGAL : {{ $dateFrom->format('d/m/Y') }} s.d {{ $dateTo->format('d/m/Y') }}
            </p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-xs tabular-nums">
                <thead class="text-center">
                    <tr class="bg-slate-50">
                        <th rowspan="2" class="{{ $headerClass }} border-l-0">No.</th>
                        @foreach ($columns as $column)
                            @if (! isset($column['group']))
                            <th rowspan="2" class="{{ $headerClass }} {{ $loop->last ? 'border-r-0' : '' }} cursor-pointer select-none transition hover:bg-slate-100" @click="sortBy('{{ $column['key'] }}')">
                                {{ $column['label'] }}
                                <span class="text-[10px]" :class="sortKey === '{{ $column['key'] }}' ? 'text-brand-600' : 'text-slate-300'" x-text="arrow('{{ $column['key'] }}')"></span>
                            </th>
                            @elseif ($loop->first || ($columns[$loop->index - 1]['group'] ?? null) !== $column['group'])
                            <th colspan="{{ collect($columns)->where('group', $column['group'])->count() }}" class="{{ $headerClass }} {{ $groups[$column['group']]['class'] }}">
                                {{ $groups[$column['group']]['label'] }}
                            </th>
                            @endif
                        @endforeach
                    </tr>

                    <tr class="bg-slate-50">
                        @foreach ($columns as $column)
                            @isset($column['group'])
                            <th class="{{ $headerClass }} cursor-pointer select-none transition hover:bg-slate-100" @click="sortBy('{{ $column['key'] }}')">
                                {{ $column['label'] }}
                                <span class="text-[10px]" :class="sortKey === '{{ $column['key'] }}' ? 'text-brand-600' : 'text-slate-300'" x-text="arrow('{{ $column['key'] }}')"></span>
                            </th>
                            @endisset
                        @endforeach
                    </tr>
                </thead>

                <tbody>
                    <template x-for="(row, index) in paged" :key="row.no_pk">
                        <tr class="transition hover:bg-brand-50/40">
                            <td class="border border-l-0 border-slate-100 px-2.5 py-2.5 text-center text-slate-500" x-text="firstNumber + index"></td>
                            <template x-for="column in columns" :key="column.key">
                                <td
                                    class="border border-slate-100 px-2.5 py-2.5 whitespace-nowrap text-slate-700 last:border-r-0"
                                    :class="isNumeric(column) ? 'text-right' : ''">
                                    <span
                                        :class="column.key === 'status' ? 'badge ' + (statusClasses[row.status] ?? '') : (column.key === 'name' ? 'font-medium text-slate-900' : '')"
                                        x-text="format(row[column.key], column.type)"></span>
                                </td>
                            </template>
                        </tr>
                    </template>

                    <tr x-show="filtered.length === 0">
                        <td colspan="{{ count($columns) + 1 }}" class="px-2 py-10 text-center text-sm text-slate-400">
                            Tidak ada data pinjaman nunggak.
                        </td>
                    </tr>
                </tbody>

                <tfoot>
                    <tr class="bg-brand-50 font-semibold text-brand-900">
                        <td :colspan="firstTotalIndex + 1" class="border border-l-0 border-brand-100 px-2.5 py-2.5 text-center">JUMLAH</td>
                        <template x-for="column in columns.slice(firstTotalIndex)" :key="column.key">
                            <td class="border border-brand-100 px-2.5 py-2.5 text-right whitespace-nowrap last:border-r-0"
                                x-text="column.total ? format(total(column.key), 'money') : ''"></td>
                        </template>
                    </tr>
                </tfoot>
            </table>
        </div>

        {{-- Pagination --}}
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-3 text-xs text-slate-600 print:hidden">
            <div class="flex items-center gap-2">
                <span>Tampilkan</span>
                <select x-model.number="perPage" class="input w-auto py-1 text-xs">
                    <option value="10">10</option>
                    <option value="25">25</option>
                    <option value="50">50</option>
                    <option value="0">Semua</option>
                </select>
                <span x-text="filtered.length ? 'data ' + firstNumber + '–' + lastNumber + ' dari ' + filtered.length : 'Tidak ada data'"></span>
            </div>

            <div x-show="pageCount > 1" class="flex items-center gap-1">
                <button type="button" @click="page--" :disabled="page === 1"
                    class="rounded-lg border border-slate-200 px-2.5 py-1 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40">
                    &lsaquo; Sebelumnya
                </button>
                <template x-for="number in pageCount" :key="number">
                    <button type="button" @click="page = number"
                        :class="number === page ? 'border-brand-500 bg-brand-500 text-white' : 'border-slate-200 hover:bg-slate-50'"
                        class="min-w-8 rounded-lg border px-2.5 py-1"
                        x-text="number"></button>
                </template>
                <button type="button" @click="page++" :disabled="page === pageCount"
                    class="rounded-lg border border-slate-200 px-2.5 py-1 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40">
                    Berikutnya &rsaquo;
                </button>
            </div>
        </div>

        {{-- Keterangan --}}
        <x-quality-legend />
    </div>
</div>
@endsection

@push('scripts')
<script>
    function unpaidLoanTable(rows, columns, statusClasses) {
        return {
            rows,
            columns,
            statusClasses,
            query: '',
            collector: '',
            status: '',
            sortKey: 'no_pk',
            sortDir: 'asc',
            page: 1,
            perPage: 10, // 0 = tampilkan semua

            init() {
                // Kembali ke halaman 1 setiap filter, urutan, atau jumlah per halaman berubah
                ['query', 'collector', 'status', 'sortKey', 'sortDir', 'perPage']
                    .forEach(key => this.$watch(key, () => this.page = 1));
            },

            get pageCount() {
                return this.perPage ? Math.max(Math.ceil(this.filtered.length / this.perPage), 1) : 1;
            },

            get paged() {
                if (!this.perPage) return this.filtered;

                return this.filtered.slice((this.page - 1) * this.perPage, this.page * this.perPage);
            },

            get firstNumber() {
                return this.perPage ? (this.page - 1) * this.perPage + 1 : 1;
            },

            get lastNumber() {
                return this.firstNumber + this.paged.length - 1;
            },

            get firstTotalIndex() {
                return this.columns.findIndex(column => column.total);
            },

            get filtered() {
                const query = this.query.toLowerCase();
                const direction = this.sortDir === 'asc' ? 1 : -1;

                return this.rows
                    .filter(row => (row.no_pk + ' ' + row.name).toLowerCase().includes(query))
                    .filter(row => !this.collector || row.collector === this.collector)
                    .filter(row => !this.status || row.status === this.status)
                    .sort((a, b) => {
                        const x = a[this.sortKey];
                        const y = b[this.sortKey];
                        const result = typeof x === 'number' ? x - y : String(x).localeCompare(String(y));

                        return result * direction;
                    });
            },

            options(key) {
                return [...new Set(this.rows.map(row => row[key]))].sort();
            },

            sortBy(key) {
                this.sortDir = this.sortKey === key && this.sortDir === 'asc' ? 'desc' : 'asc';
                this.sortKey = key;
            },

            arrow(key) {
                if (this.sortKey !== key) return '↕';

                return this.sortDir === 'asc' ? '▲' : '▼';
            },

            total(key) {
                return this.filtered.reduce((sum, row) => sum + row[key], 0);
            },

            isNumeric(column) {
                return ['money', 'number', 'percent'].includes(column.type);
            },

            format(value, type) {
                if (type === 'money') return new Intl.NumberFormat('id-ID').format(Math.round(value));
                if (type === 'percent') return String(value).replace('.', ',') + '%';
                if (type === 'date') return value.split('-').reverse().join('/');

                return value;
            },
        };
    }
</script>
@endpush
