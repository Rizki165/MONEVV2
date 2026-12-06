@extends('layouts.app')

@section('title', 'Kartu Angsuran Anggota')

@php
    // Data asli dikirim KartuController; data contoh dipakai selama tabel pinjaman masih kosong
    $date ??= today();
    $members ??= [
        'A001' => [
            'name' => 'Budi Santoso',
            'member_no' => 'RFS-2025.05.12-02911',
            'ktp' => '32.1606.120588.0004',
            'phone' => '0812-3456-7890',
            'job' => 'KARYAWAN SWASTA',
            'address' => 'Taman Rafflesia Blok A No. 12',
            'loan_no' => 'PJ-2025-0001',
            'loan_date' => '2025-06-01',
            'principal' => 6000000,
            'tenor' => 12,
            'rate' => 1.5,
            'provision_rate' => 0,
            'admin_rate' => 1,
            'collector' => 'Hendra',
            'collateral' => 'BPKB MOTOR YAMAHA NMAX THN 2020',
            'paid' => 12,
        ],
        'A002' => [
            'name' => 'Siti Aminah',
            'member_no' => 'RFS-2026.02.20-02875',
            'ktp' => '32.1606.250791.0013',
            'phone' => '0857-1122-3344',
            'job' => 'PEDAGANG',
            'address' => 'Taman Rafflesia Blok C No. 7',
            'loan_no' => 'PJ-2026-0002',
            'loan_date' => '2026-03-15',
            'principal' => 9000000,
            'tenor' => 10,
            'rate' => 1.25,
            'provision_rate' => 0,
            'admin_rate' => 1,
            'collector' => 'Yusuf',
            'collateral' => 'SERTIFIKAT TANAH SHM NO. 1123',
            'paid' => 7,
        ],
        'A003' => [
            'name' => 'Andi Wijaya',
            'member_no' => 'RFS-2026.10.15-03140',
            'ktp' => '32.1606.030395.0021',
            'phone' => '0821-9988-7766',
            'job' => 'WIRASWASTA',
            'address' => 'Taman Rafflesia Blok F No. 3',
            'loan_no' => 'PJ-2026-0003',
            'loan_date' => '2026-10-31',
            'principal' => 5000000,
            'tenor' => 6,
            'rate' => 1.5,
            'provision_rate' => 0,
            'admin_rate' => 1,
            'collector' => 'Kantor',
            'collateral' => 'BPKB MOTOR HONDA BEAT THN 2019',
            'paid' => 0,
        ],
        'A004' => [
            'name' => 'Fazriani Agustin',
            'member_no' => 'RFS-2025.08.28-02950',
            'ktp' => '32.1606.170893.0008',
            'phone' => '0813-5566-7788',
            'job' => 'IBU RUMAH TANGGA',
            'address' => 'Taman Rafflesia Blok D No. 21',
            'loan_no' => 'PJ-2025-0012',
            'loan_date' => '2025-09-05',
            'principal' => 7000000,
            'tenor' => 12,
            'rate' => 1.5,
            'provision_rate' => 0,
            'admin_rate' => 1,
            'collector' => 'Slamet',
            'collateral' => 'BPKB MOTOR HONDA SCOOPY THN 2018',
            'paid' => 6,
        ],
        'A005' => [
            'name' => 'Tri Sudarmanto',
            'member_no' => 'RFS-2023.01.21-02763',
            'ktp' => '32.1606.160875.0026',
            'phone' => '0853-5377-6029',
            'job' => 'WIRASWASTA',
            'address' => 'Perum Villa Permata Blok CD4 NO.37 RT.002/050 Sumberjaya - Tambun Selatan',
            'loan_no' => '00002',
            'loan_date' => '2025-02-25',
            'principal' => 10000000,
            'tenor' => 12,
            'rate' => 2,
            'provision_rate' => 0,
            'admin_rate' => 1,
            'collector' => 'Kantor',
            'collateral' => 'BPKB MOTOR HONDA VARIO THN 2017',
            'paid' => 12,
        ],
    ];

    $selectedId = array_key_exists(request('anggota'), $members) ? request('anggota') : array_key_first($members);
    $member = $members[$selectedId];

    $rupiah = fn ($value) => 'Rp ' . number_format($value, 0, ',', '.');

    $principalPerMonth = $member['principal'] / $member['tenor'];
    $interestPerMonth = $member['principal'] * $member['rate'] / 100;
    $installment = $principalPerMonth + $interestPerMonth;

    $loanDate = \Illuminate\Support\Carbon::parse($member['loan_date']);
    $provisionFee = $member['principal'] * $member['provision_rate'] / 100;
    $adminFee = $member['principal'] * $member['admin_rate'] / 100;
    $percentLabel = fn ($value) => number_format($value, 2, ',', '.') . '%';

    // Jadwal sesuai tenor. Kalau sudah lewat tenor tapi masih ada angsuran yang belum dibayar,
    // jadwal terus bertambah tiap bulan sampai bulan berjalan dengan tagihan bunga saja,
    // karena pokoknya sudah jatuh tempo semua di dalam tenor.
    $schedule = [];
    $paidPrincipal = 0;
    $remaining = $member['principal'];
    $balance = $member['balance'] ?? null;
    $payments = $member['payments'] ?? [];
    $currentMonthEnd = $date->copy()->endOfMonth();
    for ($i = 1; ; $i++) {
        $dueDate = \Illuminate\Support\Carbon::parse($member['loan_date'])->addMonthsNoOverflow($i);
        $isExtension = $i > $member['tenor'];
        $hasUnpaid = $member['paid'] < $i - 1 || $balance > 0;

        // Lunas lebih cepat dari jangka waktu
        if ($balance !== null && $balance <= 0 && $i > $member['paid']) {
            break;
        }

        if ($isExtension && (! $hasUnpaid || $dueDate->gt($currentMonthEnd))) {
            break;
        }

        $isPaid = $i <= $member['paid'];
        $payment = $payments[$i - 1] ?? null;
        $principalDue = $payment['principal'] ?? ($isExtension ? 0 : min($principalPerMonth, $remaining));
        $interestDue = $payment['interest'] ?? $interestPerMonth;
        $remaining = max($remaining - $principalDue, 0);
        $paidPrincipal += $isPaid ? $principalDue : 0;

        $schedule[] = [
            'number' => $i,
            'due_date' => $dueDate,
            'principal' => $principalDue,
            'interest' => $interestDue,
            'total' => $principalDue + $interestDue,
            'paid_date' => $payment['date'] ?? ($isPaid ? $dueDate->copy()->subDays(2) : null),
            'status' => match (true) {
                $isPaid => 'Lunas',
                $dueDate->lt($date) => 'Terlambat',
                $dueDate->isSameDay($date) => 'Belum Bayar',
                default => 'Belum Jatuh Tempo',
            },
            'is_extension' => $isExtension,
            'remaining' => $remaining,
        ];
    }

    $installmentCount = count($schedule);
    $totalPaid = collect($schedule)->where('status', 'Lunas')->sum('total');
    $outstanding = $member['principal'] - $paidPrincipal;
    $overdueCount = collect($schedule)->where('status', 'Terlambat')->count();

    // Kolektibilitas anggota, aturannya sama dengan laporan Pinjaman Belum Bayar
    $overdue = collect($schedule)->where('status', 'Terlambat');
    $arrearsTotal = $overdue->sum('principal') + $overdue->sum('interest'); // tidak ada denda
    $collectibility = \App\Support\LoanPortfolio::quality($overdue->count());

    $collectibilityClasses = [
        'Lancar' => 'bg-emerald-50 text-emerald-700',
        'Kurang Lancar' => 'bg-amber-50 text-amber-700',
        'Diragukan' => 'bg-orange-50 text-orange-700',
        'Macet' => 'bg-rose-50 text-rose-700',
    ];

    // Pilihan untuk kotak pencarian anggota
    $searchOptions = collect($members)->map(fn ($item, $id) => [
        'id' => (string) $id,
        'label' => $item['loan_no'] . ' - ' . strtoupper($item['name'])
            . ' , Jml.Pinj : ' . number_format($item['principal'], 0, ',', '.')
            . ', Sisa Pinj. : ' . number_format($item['balance'] ?? $item['principal'] - $item['principal'] / $item['tenor'] * $item['paid'], 0, ',', '.')
            . ', Tgl.Pinj : ' . \Illuminate\Support\Carbon::parse($item['loan_date'])->format('d/m/Y'),
    ])->values();

    $statusClasses = [
        'Lunas' => 'bg-emerald-50 text-emerald-700',
        'Terlambat' => 'bg-rose-50 text-rose-700',
        'Belum Bayar' => 'bg-amber-50 text-amber-700',
        'Belum Jatuh Tempo' => 'bg-slate-100 text-slate-500',
    ];

    $endDate = $loanDate->copy()->addMonthsNoOverflow($member['tenor']);
    $loanStatus = match (true) {
        collect($schedule)->every(fn ($row) => $row['status'] === 'Lunas') => $payments ? 'Lunas ' . end($payments)['date']->format('d/m/Y') : 'Lunas pada akhir tenor ' . $endDate->format('d/m/Y'),
        $installmentCount > $member['tenor'] => 'Lewat jangka waktu, belum lunas',
        default => 'Berjalan, perkiraan lunas ' . $endDate->format('d/m/Y'),
    };

    $initials = collect(explode(' ', $member['name']))->filter()->map(fn ($word) => $word[0])->take(2)->implode('');
    $paidPercent = min($member['paid'] / max($installmentCount, 1) * 100, 100);
@endphp

@section('content')
<div data-export class="space-y-6">
    <x-page-header title="Kartu Angsuran Anggota" description="Riwayat dan jadwal angsuran pinjaman per anggota." class="w-full lg:w-auto print:hidden">
        {{-- Member search --}}
        <div
            x-data="{
                open: false,
                query: '',
                active: 0,
                options: @js($searchOptions),
                selected: @js($selectedId),
                get filtered() {
                    const q = this.query.toLowerCase();
                    return this.options.filter(o => o.label.toLowerCase().includes(q));
                },
                get selectedLabel() {
                    return this.options.find(o => o.id === this.selected)?.label ?? '';
                },
                toggle() {
                    this.open = !this.open;
                    if (this.open) {
                        this.query = '';
                        this.active = 0;
                        this.$nextTick(() => this.$refs.search.focus());
                    }
                },
                choose(option) {
                    if (!option) return;
                    this.open = false;
                    window.location = '{{ route('kartuangsuran') }}?anggota=' + encodeURIComponent(option.id);
                },
                move(step) {
                    const max = this.filtered.length - 1;
                    this.active = Math.min(Math.max(this.active + step, 0), max);
                    this.$nextTick(() => this.$refs.list.children[this.active]?.scrollIntoView({ block: 'nearest' }));
                },
            }"
            @click.outside="open = false"
            @keydown.escape="open = false"
            class="relative min-w-0 flex-1 lg:w-[520px] lg:flex-none">
            <button
                type="button"
                @click="toggle()"
                class="input flex items-center gap-2 text-left">
                <x-icon name="search" class="size-4 text-slate-400" />
                <span class="truncate" :class="selected ? 'text-slate-900' : 'text-slate-400'" x-text="selectedLabel || 'Cari No. PK / Nama...'"></span>
                <x-icon name="chevron-down" class="ml-auto size-4 text-slate-400" />
            </button>

            <div
                x-cloak
                x-show="open"
                x-transition.origin.top
                class="absolute z-20 mt-2 w-full overflow-hidden rounded-xl border border-slate-200 bg-white shadow-lg shadow-slate-900/5">
                <div class="border-b border-slate-100 p-2">
                    <input
                        x-ref="search"
                        x-model="query"
                        @input="active = 0"
                        @keydown.arrow-down.prevent="move(1)"
                        @keydown.arrow-up.prevent="move(-1)"
                        @keydown.enter.prevent="choose(filtered[active])"
                        type="text"
                        placeholder="Ketik No. PK atau nama..."
                        class="input">
                </div>

                <ul x-ref="list" class="max-h-60 overflow-y-auto p-1 text-sm">
                    <template x-for="(option, index) in filtered" :key="option.id">
                        <li
                            @click="choose(option)"
                            @mouseenter="active = index"
                            :class="index === active ? 'bg-brand-50 text-brand-700' : 'text-slate-700'"
                            class="cursor-pointer rounded-lg px-3 py-2"
                            x-text="option.label"></li>
                    </template>

                    <li x-show="filtered.length === 0" class="px-3 py-2 text-slate-400">
                        Data tidak ditemukan
                    </li>
                </ul>
            </div>
        </div>

        <x-export-button />
        <button type="button" onclick="window.print()" class="btn btn-primary">
            <x-icon name="printer" class="size-4" /> Cetak
        </button>
    </x-page-header>

    {{-- Data anggota --}}
    <div class="card p-5">
        <div class="flex items-center gap-3">
            <span class="grid size-11 place-items-center rounded-full bg-brand-50 text-sm font-bold text-brand-700">{{ $initials }}</span>
            <div>
                <h2 class="card-title">{{ $member['name'] }}</h2>
                <p class="text-xs text-slate-500">Data Anggota</p>
            </div>
        </div>

        <div class="mt-5 grid grid-cols-1 gap-x-10 border-t border-slate-100 pt-4 text-sm lg:grid-cols-2">
            @foreach ([
                [
                    'No. Pinjam' => $member['loan_no'],
                    'Nama Anggota' => strtoupper($member['name']),
                    'Pekerjaan / Usaha' => $member['job'],
                    'Alamat' => $member['address'],
                ],
                [
                    'No. Anggota' => $member['member_no'],
                    'No. KTP Anggota' => $member['ktp'],
                    'No. Telp / HP' => $member['phone'],
                ],
            ] as $fields)
            <dl class="space-y-2.5">
                @foreach ($fields as $label => $value)
                <div class="grid grid-cols-[150px_1fr] gap-3">
                    <dt class="text-slate-500">{{ $label }}</dt>
                    <dd class="font-medium text-slate-900">{{ $value }}</dd>
                </div>
                @endforeach
            </dl>
            @endforeach
        </div>
    </div>

    {{-- Data pinjaman --}}
    <div class="card p-5">
        <h2 class="card-title">Data Pinjaman</h2>

        <div class="mt-4 grid grid-cols-1 gap-x-10 border-t border-slate-100 pt-4 text-sm lg:grid-cols-2">
            @foreach ([
                [
                    'Jml. Pinjaman' => $rupiah($member['principal']),
                    'By. Provisi' => $percentLabel($member['provision_rate']) . ' · ' . $rupiah($provisionFee),
                    'By. Provisi / Admin' => $percentLabel($member['admin_rate']) . ' · ' . $rupiah($adminFee),
                    'Bunga Per Bulan' => $percentLabel($member['rate']) . ' · ' . $rupiah($interestPerMonth),
                    'Bunga Selama ' . $member['tenor'] . ' Bln' => $rupiah($interestPerMonth * $member['tenor']),
                    'Pokok Per Bulan' => $rupiah($principalPerMonth),
                    'Jml. Angsuran' => $rupiah($installment),
                    'Jaminan' => $member['collateral'],
                ],
                [
                    'Jml. Kewajiban' => $rupiah($member['principal'] + $interestPerMonth * $member['tenor']),
                    'Tgl. Pinjam' => $loanDate->format('d/m/Y'),
                    'Jangka Waktu Pinjaman' => $member['tenor'] . ' bulan',
                    'Tgl. Mulai Angsur' => $loanDate->copy()->addMonthsNoOverflow(1)->format('d/m/Y'),
                    'Tgl. Selesai Angsur' => $endDate->format('d/m/Y'),
                    'Status Pinjaman' => $loanStatus,
                    'Collector' => $member['collector'],
                    'Kualitas Pinjaman' => null,
                ],
            ] as $fields)
            <dl class="space-y-2.5">
                @foreach ($fields as $label => $value)
                <div class="grid grid-cols-[170px_1fr] gap-3">
                    <dt class="text-slate-500">{{ $label }}</dt>
                    <dd class="font-medium text-slate-900 tabular-nums">
                        @if ($label === 'Kualitas Pinjaman')
                        <span class="badge {{ $collectibilityClasses[$collectibility] }}">{{ $collectibility }}</span>
                        <span class="ml-1 text-xs font-normal text-slate-500">(menunggak {{ $overdue->count() }} bulan)</span>
                        @else
                        {{ $value }}
                        @endif
                    </dd>
                </div>
                @endforeach
            </dl>
            @endforeach
        </div>
    </div>

    {{-- Summary cards --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card p-5">
            <div class="flex items-center justify-between gap-3">
                <p class="text-sm font-medium text-slate-500">Angsuran Dibayar</p>
                <p class="text-sm font-semibold text-brand-700">{{ round($paidPercent) }}%</p>
            </div>
            <p class="mt-3 text-2xl font-bold tracking-tight text-slate-900">{{ $member['paid'] }} / {{ $installmentCount }}</p>
            <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-slate-100">
                <div class="h-full rounded-full bg-brand-500" style="width: {{ $paidPercent }}%"></div>
            </div>
            @if ($overdueCount > 0)
            <p class="mt-2 text-xs font-medium text-rose-600">
                {{ $overdueCount }} angsuran terlambat{{ $installmentCount > $member['tenor'] ? ', lewat jangka waktu ' . ($installmentCount - $member['tenor']) . ' bulan' : '' }}
            </p>
            @endif
        </div>

        <x-stat-card label="Total Dibayar" :value="$rupiah($totalPaid)" icon="check-circle" />
        <x-stat-card label="Sisa Pokok" :value="$rupiah($outstanding)" icon="wallet" />

        {{-- Tunggakan: angsuran yang sudah jatuh tempo tapi belum dibayar --}}
        <div class="card p-5">
            <div class="flex items-start justify-between gap-3">
                <p class="text-sm font-medium text-slate-500">Tunggakan</p>
                <span class="grid size-9 place-items-center rounded-xl {{ $arrearsTotal > 0 ? 'bg-rose-50 text-rose-600' : 'bg-emerald-50 text-emerald-600' }}">
                    <x-icon name="alert-circle" class="size-[18px]" />
                </span>
            </div>

            <dl class="mt-3 space-y-1.5 text-[13px] tabular-nums">
                @foreach ([
                'Tunggakan Pokok' => $overdue->sum('principal'),
                'Tunggakan Bunga' => $overdue->sum('interest'),
                'Tunggakan Denda' => 0,
                ] as $label => $value)
                <div class="flex items-baseline justify-between gap-2 whitespace-nowrap">
                    <dt class="text-slate-500">{{ $label }}</dt>
                    <dd class="font-medium text-slate-900">{{ $rupiah($value) }}</dd>
                </div>
                @endforeach
                <div class="flex items-baseline justify-between gap-2 border-t border-slate-100 pt-1.5 whitespace-nowrap">
                    <dt class="font-semibold text-slate-700">Total Tunggakan</dt>
                    <dd class="font-bold {{ $arrearsTotal > 0 ? 'text-rose-600' : 'text-slate-900' }}">{{ $rupiah($arrearsTotal) }}</dd>
                </div>
            </dl>
        </div>
    </div>

    {{-- Installment schedule --}}
    <div class="card">
        <h2 class="card-title px-5 pt-5">Rincian Angsuran</h2>

        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-y border-slate-100 bg-slate-50/60 text-xs text-slate-500">
                    <tr>
                        <th class="px-5 py-2.5 font-medium">Ke</th>
                        <th class="px-5 py-2.5 font-medium">Jatuh Tempo</th>
                        <th class="px-5 py-2.5 text-right font-medium">Pokok</th>
                        <th class="px-5 py-2.5 text-right font-medium">Bunga</th>
                        <th class="px-5 py-2.5 text-right font-medium">Total</th>
                        <th class="px-5 py-2.5 font-medium">Tgl Bayar</th>
                        <th class="px-5 py-2.5 font-medium">Status</th>
                        <th class="px-5 py-2.5 text-right font-medium">Sisa Pokok</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-100 tabular-nums">
                    @foreach ($schedule as $row)
                    @if ($row['is_extension'] && ! $schedule[$loop->index - 1]['is_extension'])
                    <tr class="bg-rose-50/60">
                        <td colspan="8" class="px-5 py-2 text-xs font-medium text-rose-700">
                            Lewat jangka waktu {{ $member['tenor'] }} bulan, angsuran belum lunas
                        </td>
                    </tr>
                    @endif
                    <tr class="transition hover:bg-slate-50/60 {{ $row['is_extension'] ? 'bg-rose-50/30' : '' }}">
                        <td class="px-5 py-3.5 font-medium text-slate-900">{{ $row['number'] }}</td>
                        <td class="px-5 py-3.5 whitespace-nowrap text-slate-600">{{ $row['due_date']->translatedFormat('d M Y') }}</td>
                        <td class="px-5 py-3.5 text-right text-slate-600">{{ $row['principal'] ? $rupiah($row['principal']) : '-' }}</td>
                        <td class="px-5 py-3.5 text-right text-slate-600">{{ $rupiah($row['interest']) }}</td>
                        <td class="px-5 py-3.5 text-right font-semibold text-slate-900">{{ $rupiah($row['total']) }}</td>
                        <td class="px-5 py-3.5 whitespace-nowrap text-slate-600">{{ $row['paid_date']?->translatedFormat('d M Y') ?? '-' }}</td>
                        <td class="px-5 py-3.5">
                            <span class="badge {{ $statusClasses[$row['status']] }}">{{ $row['status'] }}</span>
                        </td>
                        <td class="px-5 py-3.5 text-right font-medium text-slate-900">{{ $rupiah($row['remaining']) }}</td>
                    </tr>
                    @endforeach
                </tbody>

                <tfoot class="tabular-nums">
                    @foreach ([
                    ['label' => 'Sudah Dibayar', 'rows' => collect($schedule)->where('status', 'Lunas'), 'class' => 'text-slate-600'],
                    ['label' => 'Belum Dibayar', 'rows' => collect($schedule)->where('status', '!=', 'Lunas'), 'class' => 'text-slate-600'],
                    ['label' => 'JUMLAH', 'rows' => collect($schedule), 'class' => 'bg-brand-50 font-semibold text-brand-900'],
                    ] as $summary)
                    <tr class="border-t border-slate-200 {{ $summary['class'] }}">
                        <td colspan="2" class="px-5 py-3 font-semibold">
                            {{ $summary['label'] }}
                            <span class="ml-1 text-xs font-normal opacity-75">({{ $summary['rows']->count() }} angsuran)</span>
                        </td>
                        <td class="px-5 py-3 text-right">{{ $rupiah($summary['rows']->sum('principal')) }}</td>
                        <td class="px-5 py-3 text-right">{{ $rupiah($summary['rows']->sum('interest')) }}</td>
                        <td class="px-5 py-3 text-right font-bold">{{ $rupiah($summary['rows']->sum('total')) }}</td>
                        <td colspan="3"></td>
                    </tr>
                    @endforeach
                </tfoot>
            </table>
        </div>

        {{-- Keterangan --}}
        <x-quality-legend :current="$collectibility" />
    </div>
</div>
@endsection

