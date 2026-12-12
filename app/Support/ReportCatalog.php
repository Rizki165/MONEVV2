<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Laporan berbentuk tabel. Setiap laporan mengembalikan susunan kolom dan baris data.
 */
class ReportCatalog
{
    public const REPORTS = [
        'saldo-simpanan-wajib' => ['title' => 'Saldo Simpanan Wajib', 'filter' => 'tanggal', 'method' => 'mandatorySavings'],
        'saldo-simpanan' => ['title' => 'Saldo Simpanan', 'filter' => 'tanggal', 'method' => 'savings'],
        'tagihan-kolektor' => ['title' => 'Tagihan Bulanan per Kolektor', 'filter' => 'bulan', 'method' => 'collectorBills'],
        'angsuran-kolektor' => ['title' => 'Realisasi Angsuran per Kolektor', 'filter' => 'rentang', 'method' => 'collectorPayments'],
        'pinjaman-lunas' => ['title' => 'Daftar Pinjaman Lunas', 'filter' => 'bulan', 'method' => 'paidOffLoans'],
        'pencairan-pinjaman' => ['title' => 'Pencairan Pinjaman', 'filter' => 'rentang', 'method' => 'disbursements'],
        'rekap-simpanan' => ['title' => 'Rekapitulasi Simpanan - Tarikan', 'filter' => 'rentang', 'method' => 'savingsSummary'],
        'target-realisasi' => ['title' => 'Target dan Realisasi Angsuran Pinjaman', 'filter' => 'bulan', 'method' => 'targets'],
        'kolektibilitas' => ['title' => 'Kolektibilitas Pinjaman', 'filter' => 'tahun', 'method' => 'collectibility'],
        'anggota-masuk' => ['title' => 'Rekapitulasi Anggota Masuk', 'filter' => 'bulan', 'method' => 'newMembers'],
        'anggota-keluar' => ['title' => 'Rekapitulasi Anggota Keluar', 'filter' => 'bulan', 'method' => 'formerMembers'],
    ];

    /**
     * @return array{columns: list<array<string, mixed>>, rows: Collection<int, array<string, mixed>>}
     */
    public static function run(string $slug, Carbon $from, Carbon $until, ?string $collector): array
    {
        [$columns, $rows] = static::{self::REPORTS[$slug]['method']}($from, $until, $collector);

        return ['columns' => $columns, 'rows' => $rows->values()];
    }

    /**
     * Kolom uang dijumlahkan di baris terakhir.
     *
     * @return array{key: string, label: string, type: string, group: string|null, total: bool}
     */
    private static function column(string $key, string $label, string $type = 'text', ?string $group = null): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type, 'group' => $group, 'total' => in_array($type, ['money', 'count'], true)];
    }

    private static function accounts(Carbon $until): Collection
    {
        return DB::table('tsimpanhd as h')
            ->joinSub(Savings::perAccount(until: $until), 's', 's.NoSimpan', '=', 'h.NoSimpan')
            ->leftJoin('manggota as m', 'm.NoKTP', '=', 'h.NoKTP')
            ->orderBy('h.NmDebitur')
            ->get(['s.*', 'h.NmDebitur', 'm.NoAnggota', 'm.JnsKelamin', 'm.TglGabung'])
            ->map(fn (object $row) => (array) $row);
    }

    private static function mandatorySavings(Carbon $from, Carbon $until): array
    {
        return [[
            static::column('NoAnggota', 'Nomor Anggota'),
            static::column('NoSimpan', 'Nomor Rekening'),
            static::column('NmDebitur', 'Nama Anggota'),
            static::column('TglGabung', 'Tanggal Gabung', 'date'),
            static::column('setor_pokok', 'Setor', 'money', 'Simpanan Pokok'),
            static::column('tarik_pokok', 'Tarik', 'money', 'Simpanan Pokok'),
            static::column('setor_wajib', 'Setor', 'money', 'Simpanan Wajib'),
            static::column('tarik_wajib', 'Tarik', 'money', 'Simpanan Wajib'),
            static::column('jumlah', 'Saldo Simpanan', 'money'),
        ], static::accounts($until)
            ->map(fn (array $row) => ['jumlah' => $row['pokok'] + $row['wajib']] + $row)
            ->filter(fn (array $row) => $row['jumlah'] != 0)];
    }

    private static function savings(Carbon $from, Carbon $until): array
    {
        return [[
            static::column('NoAnggota', 'Nomor Anggota'),
            static::column('NoSimpan', 'Nomor Rekening'),
            static::column('NmDebitur', 'Nama Anggota'),
            static::column('JnsKelamin', 'L/P'),
            static::column('TglGabung', 'Tanggal Gabung', 'date'),
            static::column('pokok', 'Simpanan Pokok', 'money'),
            static::column('wajib', 'Simpanan Wajib', 'money'),
            static::column('sukarela', 'Simpanan Sukarela', 'money'),
            static::column('berjangka', 'Simpanan Berjangka', 'money'),
            static::column('saldo', 'Saldo Simpanan', 'money'),
        ], static::accounts($until)->filter(fn (array $row) => $row['saldo'] != 0)];
    }

    /**
     * Tagihan bulan terpilih untuk pinjaman yang belum lunas di awal bulan.
     */
    private static function bills(Carbon $until): Collection
    {
        $monthStart = $until->copy()->startOfMonth();
        // Lama terlambat dihitung sampai hari data terakhir, bukan akhir bulan yang belum terjadi
        $lateAsOf = $until->copy()->min(LoanPortfolio::reportDate());

        return LoanPortfolio::positions($until)
            ->map(function (object $loan) use ($monthStart, $lateAsOf) {
                $opening = $loan->balance + (float) $loan->month_principal;
                $isDue = Carbon::parse($loan->TglPinjam)->lt($monthStart) && $opening > 0;
                $principal = $isDue ? min((float) $loan->JmlAngsur, $opening) : 0;
                $interest = $isDue ? (float) $loan->JmlBunga : 0;

                return [
                    'NoPinjam' => $loan->NoPinjam,
                    'NmPeminjam' => $loan->NmPeminjam,
                    'TglPinjam' => $loan->TglPinjam,
                    'LamaAngsur' => (int) $loan->LamaAngsur,
                    'Bunga' => (float) $loan->Bunga,
                    'Telp' => $loan->Telp,
                    'AlamatP' => $loan->AlamatP,
                    'kolektor' => strtoupper((string) $loan->Penagih) ?: '-',
                    'JmlPinjaman' => (float) $loan->JmlPinjaman,
                    'saldo_awal' => $opening,
                    'target_pokok' => $principal,
                    'target_bunga' => $interest,
                    'target' => $principal + $interest,
                    'bayar_pokok' => (float) $loan->month_principal,
                    'bayar_bunga' => (float) $loan->month_interest,
                    'bayar_denda' => (float) $loan->month_penalty,
                    'bayar' => $loan->month_principal + $loan->month_interest + $loan->month_penalty,
                    'saldo_akhir' => $loan->balance,
                    'nunggak' => $loan->overdue_months,
                    'NoKTP' => trim((string) $loan->NoKTP),
                    'Jaminan' => $loan->Jaminan,
                    'jatuh_tempo' => Carbon::parse($loan->TglPinjam)->addMonthsNoOverflow((int) $loan->LamaAngsur)->toDateString(),
                    'kualitas' => strtoupper(LoanPortfolio::qualityByDays(LoanPortfolio::daysLate($loan, $lateAsOf))),
                    'belum_pokok' => max($principal - (float) $loan->month_principal, 0),
                    'belum_bunga' => max($interest - (float) $loan->month_interest, 0),
                ];
            })
            ->filter(fn (array $row) => $row['target'] > 0 || $row['bayar'] > 0);
    }

    private static function collectorBills(Carbon $from, Carbon $until, ?string $collector): array
    {
        $bills = static::bills($until)->filter(fn (array $row) => $row['target'] > 0);

        if ($collector) {
            return [[
                static::column('NoPinjam', 'No. PK'),
                static::column('NmPeminjam', 'Nama Peminjam'),
                static::column('TglPinjam', 'Tgl. Pinjam', 'date'),
                static::column('LamaAngsur', 'JW', 'number'),
                static::column('JmlPinjaman', 'Pinjaman', 'money'),
                static::column('saldo_awal', 'Sisa Pinjaman', 'money'),
                static::column('target_pokok', 'Pokok', 'money', 'Target'),
                static::column('target_bunga', 'Bunga', 'money', 'Target'),
                static::column('target', 'Jumlah', 'money', 'Target'),
                static::column('nunggak', 'Nunggak (Bln)', 'number'),
                static::column('Telp', 'No. Telp'),
                static::column('AlamatP', 'Alamat'),
            ], $bills->where('kolektor', $collector)];
        }

        return [[
            static::column('kolektor', 'Kolektor', 'collector'),
            static::column('orang', 'Orang', 'count'),
            static::column('JmlPinjaman', 'Jumlah Pinjaman', 'money'),
            static::column('saldo_awal', 'Sisa Pinjaman', 'money'),
            static::column('target_pokok', 'Pokok', 'money', 'Target'),
            static::column('target_bunga', 'Bunga', 'money', 'Target'),
            static::column('target', 'Jumlah', 'money', 'Target'),
            static::column('saldo', 'Saldo', 'money'),
        ], $bills->groupBy('kolektor')->map(fn (Collection $rows, string $name) => [
            'kolektor' => $name,
            'orang' => $rows->count(),
            'JmlPinjaman' => $rows->sum('JmlPinjaman'),
            'saldo_awal' => $rows->sum('saldo_awal'),
            'target_pokok' => $rows->sum('target_pokok'),
            'target_bunga' => $rows->sum('target_bunga'),
            'target' => $rows->sum('target'),
            'saldo' => $rows->sum('saldo_awal') - $rows->sum('target_pokok'),
        ])->sortByDesc('orang')];
    }

    private static function collectorPayments(Carbon $from, Carbon $until, ?string $collector): array
    {
        $payments = DB::table('tangsur as a')
            ->join('tpinjam as p', 'p.NoPinjam', '=', 'a.NoPinjam')
            ->whereBetween('a.TglBayar', [$from->copy()->startOfDay()->toDateTimeString(), $until->copy()->endOfDay()->toDateTimeString()])
            ->orderBy('a.TglBayar')
            ->get(['a.NoPinjam', 'p.NmPeminjam', 'p.Penagih', 'p.JmlPinjaman', 'a.TglBayar', 'a.AngsuranPokok', 'a.AngsuranBunga', 'a.Denda', 'a.SisaNow', 'a.Terima'])
            ->map(fn (object $row) => [
                'kolektor' => strtoupper((string) $row->Penagih) ?: '-',
                'jumlah' => $row->AngsuranPokok + $row->AngsuranBunga + $row->Denda,
            ] + (array) $row);

        $amounts = [
            static::column('AngsuranPokok', 'Pokok', 'money', 'Realisasi'),
            static::column('AngsuranBunga', 'Bunga', 'money', 'Realisasi'),
            static::column('Denda', 'Denda', 'money', 'Realisasi'),
            static::column('jumlah', 'Jumlah', 'money', 'Realisasi'),
        ];

        if ($collector) {
            return [[
                static::column('NoPinjam', 'No. PK'),
                static::column('NmPeminjam', 'Nama Peminjam'),
                static::column('TglBayar', 'Tgl. Bayar', 'date'),
                ...$amounts,
                static::column('SisaNow', 'Sisa Pinjaman', 'money'),
                static::column('Terima', 'Diterima'),
            ], $payments->where('kolektor', $collector)];
        }

        return [[
            static::column('kolektor', 'Kolektor', 'collector'),
            static::column('orang', 'Orang', 'count'),
            static::column('JmlPinjaman', 'Jumlah Pinjaman', 'money'),
            ...$amounts,
        ], $payments->groupBy('kolektor')->map(fn (Collection $rows, string $name) => [
            'kolektor' => $name,
            'orang' => $rows->unique('NoPinjam')->count(),
            'JmlPinjaman' => $rows->unique('NoPinjam')->sum('JmlPinjaman'),
            'AngsuranPokok' => $rows->sum('AngsuranPokok'),
            'AngsuranBunga' => $rows->sum('AngsuranBunga'),
            'Denda' => $rows->sum('Denda'),
            'jumlah' => $rows->sum('jumlah'),
        ])->sortByDesc('orang')];
    }

    private static function paidOffLoans(Carbon $from, Carbon $until): array
    {
        return [[
            static::column('NoPinjam', 'No. Pinjam'),
            static::column('TglPinjam', 'Tgl. Pinjam', 'date'),
            static::column('NmPeminjam', 'Nama Peminjam'),
            static::column('Jaminan', 'Jaminan'),
            static::column('JmlPinjaman', 'Jumlah Pinjaman', 'money'),
            static::column('ByAdmin', 'By. Admin', 'money'),
            static::column('LamaAngsur', 'Rencana', 'number', 'Jangka Waktu (Bln)'),
            static::column('aktual', 'Aktual', 'number', 'Jangka Waktu (Bln)'),
            static::column('MulaiAng', 'Mulai', 'date', 'Pengangsuran'),
            static::column('TglLunas', 'Lunas', 'date', 'Pengangsuran'),
            static::column('TotalPokok', 'Pokok', 'money', 'Jumlah Angsuran'),
            static::column('TotalBunga', 'Bunga', 'money', 'Jumlah Angsuran'),
        ], DB::table('tpinjam')
            ->where('SisaP', '<=', 0)
            ->whereBetween('TglLunas', [$from->toDateTimeString(), $until->toDateTimeString()])
            ->orderBy('TglLunas')
            ->get()
            ->map(fn (object $loan) => ['aktual' => LoanPortfolio::monthsBetween(Carbon::parse($loan->TglPinjam), Carbon::parse($loan->TglLunas))] + (array) $loan)];
    }

    private static function disbursements(Carbon $from, Carbon $until): array
    {
        return [[
            static::column('NoPinjam', 'No. Pinjaman'),
            static::column('TglPinjam', 'Tgl. Pinjam', 'date'),
            static::column('LamaAngsur', 'JW', 'number'),
            static::column('NmPeminjam', 'Nama Peminjam'),
            static::column('Penagih', 'Kolektor'),
            static::column('JenisPinjaman', 'Jenis'),
            static::column('JmlPinjaman', 'Jumlah Pinjaman', 'money'),
            static::column('ByAdmin', 'Admin', 'money', 'Potongan Pinjaman'),
            static::column('ByProvisi', 'Provisi', 'money', 'Potongan Pinjaman'),
            static::column('BySurvey', 'Survey', 'money', 'Potongan Pinjaman'),
            static::column('SimpananPokok', 'S. Pokok', 'money', 'Potongan Simpanan'),
            static::column('SimpananWajib', 'S. Wajib', 'money', 'Potongan Simpanan'),
            static::column('Tabungan', 'Sukarela', 'money', 'Potongan Simpanan'),
            static::column('potongan', 'Jml. Potongan', 'money'),
            static::column('diterima', 'Jml. Diterima', 'money'),
        ], DB::table('tpinjam')
            ->whereBetween('TglPinjam', [$from->copy()->startOfDay()->toDateTimeString(), $until->copy()->endOfDay()->toDateTimeString()])
            ->orderBy('TglPinjam')->orderBy('NoPinjam')
            ->get()
            ->map(function (object $loan) {
                $deduction = $loan->ByAdmin + $loan->ByProvisi + $loan->BySurvey + $loan->SimpananPokok + $loan->SimpananWajib + $loan->Tabungan;

                return ['potongan' => $deduction, 'diterima' => $loan->JmlPinjaman - $deduction] + (array) $loan;
            })];
    }

    private static function savingsSummary(Carbon $from, Carbon $until): array
    {
        $opening = Savings::perAccount(until: $from->copy()->subDay())->get();
        $movements = Savings::perAccount($from, $until)->get();
        $closing = Savings::perAccount(until: $until)->get();
        $summarize = fn (Collection $accounts, string $column): array => [$accounts->where($column, '<>', 0)->count(), (float) $accounts->sum($column)];

        $columns = [static::column('jenis', 'Jenis Simpanan')];

        foreach (['awal' => 'Saldo Awal', 'setor' => 'Penerimaan Simpanan', 'tarik' => 'Penarikan Simpanan', 'akhir' => 'Saldo Akhir'] as $key => $group) {
            $columns[] = static::column("{$key}_orang", 'Orang', 'number', $group);
            $columns[] = static::column("{$key}_rupiah", 'Rupiah', 'money', $group);
        }

        return [$columns, collect(Savings::TYPES)->map(function (array $type) use ($opening, $movements, $closing, $summarize) {
            $row = ['jenis' => $type['label']];
            [$row['awal_orang'], $row['awal_rupiah']] = $summarize($opening, $type['key']);
            [$row['setor_orang'], $row['setor_rupiah']] = $summarize($movements, 'setor_'.$type['key']);
            [$row['tarik_orang'], $row['tarik_rupiah']] = $summarize($movements, 'tarik_'.$type['key']);
            [$row['akhir_orang'], $row['akhir_rupiah']] = $summarize($closing, $type['key']);

            return $row;
        })];
    }

    /**
     * Rekap dan realisasi angsuran per pinjaman, seperti lembar tutup buku cabang: target, realisasi, tunggakan,
     * saldo simpanan, cara bayar terakhir, dan tanda bayar setiap bulan sejak Januari.
     */
    private static function targets(Carbon $from, Carbon $until): array
    {
        $bills = static::bills($until);
        $savings = DB::table('tsimpanhd as h')
            ->joinSub(Savings::perAccount(until: $until), 's', 's.NoSimpan', '=', 'h.NoSimpan')
            ->groupBy('h.NoKTP')
            ->selectRaw('trim(h.NoKTP) as ktp, sum(s.saldo) as saldo')
            ->pluck('saldo', 'ktp');
        $payments = DB::table('tangsur')
            ->whereIn('NoPinjam', $bills->pluck('NoPinjam'))
            ->whereBetween('TglBayar', [$until->copy()->startOfYear()->toDateTimeString(), $until->copy()->endOfDay()->toDateTimeString()])
            ->orderBy('TglBayar')
            ->get(['NoPinjam', 'TglBayar', 'CaraBayar'])
            ->groupBy('NoPinjam');
        $accounts = FinancialStatement::accounts();
        $paymentMethod = function (?string $code) use ($accounts): string {
            $name = trim((string) ($accounts[$code]->acc_desc ?? $code));

            return str_contains(strtolower($name), 'kas') ? 'KAS' : strtoupper((string) str($name)->afterLast(' '));
        };
        $months = range(1, $until->month);

        $monthColumns = array_map(
            fn (int $month) => static::column("bulan_{$month}", Carbon::create($until->year, $month)->locale('id')->translatedFormat('M'), 'text', 'Status Bayar '.$until->year),
            $months,
        );

        return [[
            static::column('NoPinjam', 'No. PK'),
            static::column('TglPinjam', 'Tgl. Pinjam', 'date'),
            static::column('LamaAngsur', 'JW', 'number'),
            static::column('jatuh_tempo', 'Tgl. Lunas', 'date'),
            static::column('NmPeminjam', 'Nama Peminjam'),
            static::column('kolektor', 'Kolektor'),
            static::column('Bunga', 'Jasa (%)', 'number'),
            static::column('JmlPinjaman', 'Pinjaman', 'money'),
            static::column('saldo_awal', 'Saldo Bln Lalu', 'money'),
            static::column('kualitas', 'Kualitas'),
            static::column('target_pokok', 'Pokok', 'money', 'Target'),
            static::column('target_bunga', 'Bunga', 'money', 'Target'),
            static::column('target', 'Jumlah', 'money', 'Target'),
            static::column('bayar_pokok', 'Pokok', 'money', 'Realisasi'),
            static::column('bayar_bunga', 'Bunga', 'money', 'Realisasi'),
            static::column('bayar_denda', 'Denda', 'money', 'Realisasi'),
            static::column('bayar', 'Jumlah', 'money', 'Realisasi'),
            static::column('belum_pokok', 'Pokok', 'money', 'Belum Dibayar'),
            static::column('belum_bunga', 'Bunga', 'money', 'Belum Dibayar'),
            static::column('saldo_akhir', 'Sisa Bln Ini', 'money'),
            static::column('simpanan', 'Saldo Simpanan', 'money'),
            static::column('tgl_bayar', 'Tgl. Bayar', 'date'),
            static::column('cara_bayar', 'Cara Bayar'),
            ...$monthColumns,
            static::column('Jaminan', 'Jaminan', 'longtext'),
            static::column('Telp', 'No. Telp'),
            static::column('NoKTP', 'No. KTP'),
            static::column('AlamatP', 'Alamat', 'longtext'),
        ], $bills->map(function (array $row) use ($savings, $payments, $paymentMethod, $months, $until) {
            $loanPayments = $payments->get($row['NoPinjam'], collect());
            $paidMonths = $loanPayments->map(fn (object $payment) => Carbon::parse($payment->TglBayar)->month)->unique();
            $lastThisMonth = $loanPayments->filter(fn (object $payment) => Carbon::parse($payment->TglBayar)->isSameMonth($until))->last();

            foreach ($months as $month) {
                $row["bulan_{$month}"] = $paidMonths->contains($month) ? 'BYR' : '';
            }

            return $row + [
                'simpanan' => (float) ($savings[$row['NoKTP']] ?? 0),
                'tgl_bayar' => $lastThisMonth?->TglBayar,
                'cara_bayar' => $lastThisMonth ? $paymentMethod($lastThisMonth->CaraBayar) : '',
            ];
        })];
    }

    private static function collectibility(Carbon $from, Carbon $until): array
    {
        $columns = [static::column('bulan', 'Bulan')];

        foreach (LoanPortfolio::QUALITY_RULES as $quality => $range) {
            $group = "{$quality} ({$range})";
            $columns[] = static::column("{$quality}_rupiah", 'Rp', 'amount', $group);
            $columns[] = static::column("{$quality}_persen", '%', 'number', $group);
            $columns[] = static::column("{$quality}_orang", 'Org', 'number', $group);
        }

        array_push($columns,
            static::column('bermasalah_rupiah', 'Rp', 'amount', 'Bermasalah'),
            static::column('bermasalah_orang', 'Org', 'number', 'Bermasalah'),
            static::column('total_rupiah', 'Rp', 'amount', 'Total'),
            static::column('total_orang', 'Org', 'number', 'Total'),
        );

        $lastDate = LoanPortfolio::reportDate();

        return [$columns, collect(range(0, 11))
            ->map(fn (int $index) => $from->copy()->addMonths($index))
            ->filter(fn (Carbon $month) => $month->lte($lastDate))
            ->map(function (Carbon $month) use ($lastDate) {
                $loans = LoanPortfolio::positions($month->copy()->endOfMonth()->startOfDay()->min($lastDate))->filter(fn (object $loan) => $loan->balance > 0);
                $total = $loans->sum('balance');
                $groups = $loans->groupBy(fn (object $loan) => LoanPortfolio::quality($loan->overdue_months));
                $row = ['bulan' => $month->copy()->locale('id')->translatedFormat('F')];

                foreach (array_keys(LoanPortfolio::QUALITY_RULES) as $quality) {
                    $members = $groups->get($quality, collect());
                    $row["{$quality}_rupiah"] = $members->sum('balance');
                    $row["{$quality}_persen"] = $total > 0 ? round($members->sum('balance') / $total * 100) : 0;
                    $row["{$quality}_orang"] = $members->count();
                }

                return $row + [
                    'bermasalah_rupiah' => $total - $row['Lancar_rupiah'],
                    'bermasalah_orang' => $loans->count() - $row['Lancar_orang'],
                    'total_rupiah' => $total,
                    'total_orang' => $loans->count(),
                ];
            })];
    }

    private static function memberSavings(?Carbon $from, Carbon $until): Collection
    {
        return DB::table('tsimpanhd as h')
            ->joinSub(Savings::perAccount($from, $until), 's', 's.NoSimpan', '=', 'h.NoSimpan')
            ->get(['s.*', 'h.NoKTP'])
            ->groupBy('NoKTP');
    }

    private static function newMembers(Carbon $from, Carbon $until): array
    {
        $savings = static::memberSavings($from, $until);

        return [[
            static::column('TglGabung', 'Tanggal Gabung', 'date'),
            static::column('NoAnggota', 'No. Anggota'),
            static::column('rekening', 'No. Rekening'),
            static::column('NmAnggota', 'Nama Anggota'),
            static::column('JnsKelamin', 'L/P'),
            static::column('pokok', 'S. Pokok', 'money', 'Setoran Simpanan'),
            static::column('wajib', 'S. Wajib', 'money', 'Setoran Simpanan'),
            static::column('sukarela', 'Sukarela', 'money', 'Setoran Simpanan'),
            static::column('jumlah', 'Jumlah Simpanan', 'money'),
        ], DB::table('manggota')
            ->whereBetween('TglGabung', [$from->toDateTimeString(), $until->toDateTimeString()])
            ->orderBy('TglGabung')
            ->get(['NoKTP', 'NoAnggota', 'NmAnggota', 'JnsKelamin', 'TglGabung'])
            ->map(function (object $member) use ($savings) {
                $accounts = $savings->get($member->NoKTP, collect());

                return (array) $member + [
                    'rekening' => $accounts->pluck('NoSimpan')->implode(', ') ?: '-',
                    'pokok' => $accounts->sum('setor_pokok'),
                    'wajib' => $accounts->sum('setor_wajib'),
                    'sukarela' => $accounts->sum('setor_sukarela'),
                    'jumlah' => $accounts->sum('total_setor'),
                ];
            })];
    }

    private static function formerMembers(Carbon $from, Carbon $until): array
    {
        $savings = static::memberSavings(null, $until);

        return [[
            static::column('TglGabung', 'Tanggal Gabung', 'date'),
            static::column('TglKeluar', 'Tanggal Keluar', 'date'),
            static::column('NoAnggota', 'No. Anggota'),
            static::column('NmAnggota', 'Nama Anggota'),
            static::column('JnsKelamin', 'L/P'),
            static::column('AlasanKeluar', 'Alasan'),
            static::column('setor', 'Setoran', 'money', 'Simpanan'),
            static::column('tarik', 'Tarikan', 'money', 'Simpanan'),
            static::column('saldo', 'Saldo', 'money', 'Simpanan'),
        ], DB::table('manggota')
            ->whereBetween('TglKeluar', [$from->toDateTimeString(), $until->toDateTimeString()])
            ->orderBy('TglKeluar')
            ->get(['NoKTP', 'NoAnggota', 'NmAnggota', 'JnsKelamin', 'TglGabung', 'TglKeluar', 'AlasanKeluar'])
            ->map(function (object $member) use ($savings) {
                $accounts = $savings->get($member->NoKTP, collect());

                return (array) $member + [
                    'setor' => $accounts->sum('total_setor'),
                    'tarik' => $accounts->sum('total_tarik'),
                    'saldo' => $accounts->sum('saldo'),
                ];
            })];
    }
}
