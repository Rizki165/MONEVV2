<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Support\Branch;
use App\Support\LoanPortfolio;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\CreatesLegacySchema;
use Tests\TestCase;

class LaporanTutupBukuTest extends TestCase
{
    use CreatesLegacySchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createLegacySchema();
    }

    public function test_daily_collector_report_splits_target_realisation_arrears_new_loans_and_quality(): void
    {
        $this->createLoans();

        $this->actingAs(Pengguna::factory()->create())
            ->get(route('laporan.tagihan-harian-kolektor', ['tanggal' => '2026-10-15']))
            ->assertOk()
            ->assertSeeText('Laporan Tagihan Harian per Kolektor')
            ->assertViewHas('collectors', ['KANTOR', 'TUMINGAN'])
            ->assertViewHas('target', fn ($rows) => $rows['KANTOR']['people'] === 1 && $rows['KANTOR']['opening'] == 1100000 && $rows['KANTOR']['principal'] == 100000
                && $rows['KANTOR']['interest'] == 20000 && $rows['KANTOR']['closing'] == 1000000 && $rows['TUMINGAN']['total'] == 60000)
            ->assertViewHas('daily', fn ($rows) => $rows['KANTOR']['people'] === 1 && $rows['KANTOR']['principal'] == 100000 && $rows['KANTOR']['opening'] == 1100000 && $rows['TUMINGAN']['people'] === 0)
            // Jatuh tempo TUMINGAN tanggal 1 sudah lewat dan belum dibayar: saldo tetap sebesar sisa pinjaman
            ->assertViewHas('lateToDate', fn ($rows) => $rows['KANTOR']['people'] === 0 && $rows['TUMINGAN']['people'] === 1
                && $rows['TUMINGAN']['principal'] == 50000 && $rows['TUMINGAN']['closing'] == 600000)
            // Tagihan terlambat: pokok/bunga = realisasi bulanan dikurangi target
            ->assertViewHas('overdue', fn ($rows) => $rows['KANTOR']['people'] === 0 && $rows['KANTOR']['principal'] == 0
                && $rows['TUMINGAN']['people'] === 1 && $rows['TUMINGAN']['principal'] == -50000 && $rows['TUMINGAN']['total'] == -60000)
            ->assertSeeText('(50.000)')
            ->assertViewHas('newLoans', fn ($rows) => $rows['KANTOR']['new_people'] === 1 && $rows['KANTOR']['new_amount'] == 2000000
                && $rows['KANTOR']['extension_people'] === 1 && $rows['KANTOR']['amount'] == 3000000)
            // Kualitas hanya untuk pinjaman yang sudah ditagih bulan ini; TUMINGAN belum pernah diangsur sejak 1 Juli (106 hari)
            ->assertViewHas('quality', fn ($rows) => $rows['KANTOR']['people'] === 1 && $rows['KANTOR']['opening'] == 1100000
                && $rows['KANTOR']['qualities']['Lancar']['balance'] == 1000000 && $rows['TUMINGAN']['qualities']['Diragukan']['balance'] == 600000);
    }

    public function test_npl_sheet_shows_quality_per_collector_and_the_npl_ratio(): void
    {
        $this->createLoans();

        $this->actingAs(Pengguna::factory()->create())
            ->get(route('keuangan.npl', ['tanggal' => '2026-10-15']))
            ->assertOk()
            ->assertSeeText('Kwalitas Pinjaman')
            ->assertSeeText('Tidak Tertagih')
            ->assertViewHas('rows', fn ($rows) => $rows->keys()->all() === ['KANTOR', 'TUMINGAN'] && $rows['TUMINGAN']['npl_balance'] == 600000)
            // 600.000 bermasalah dari saldo 1.600.000
            ->assertSeeText('37,50%');
    }

    public function test_target_report_adds_arrears_quality_savings_and_monthly_payment_marks(): void
    {
        $this->createLoans();
        DB::table('tsimpanhd')->insert(['NoSimpan' => 'RFS-00001', 'NoKTP' => '1', 'NmDebitur' => 'BUDI', 'TglBuka' => '2026-01-05']);
        DB::table('tsimpandt')->insert(['Id' => 1, 'NoSimpan' => 'RFS-00001', 'TglTrans' => '2026-02-01 09:00:00', 'KdTrans' => 'S02', 'Jumlah' => 300000, 'Closed' => 0]);

        $response = $this->actingAs(Pengguna::factory()->create())
            ->get(route('laporan.show', ['laporan' => 'target-realisasi', 'bulan' => '2026-10']))
            ->assertOk()
            ->assertSeeText('Status Bayar 2026')
            ->assertSeeText('Belum Dibayar');

        $rows = $response->viewData('rows')->keyBy('NoPinjam');
        $this->assertSame(['LANCAR', 300000.0, 'BYR', 'BYR', '', 'KAS', 0.0], [
            $rows['00001']['kualitas'], $rows['00001']['simpanan'], $rows['00001']['bulan_9'], $rows['00001']['bulan_10'], $rows['00001']['bulan_8'], $rows['00001']['cara_bayar'], $rows['00001']['belum_pokok'],
        ]);
        $this->assertSame(['DIRAGUKAN', 50000.0, 10000.0, '2027-06-01'], [$rows['00002']['kualitas'], $rows['00002']['belum_pokok'], $rows['00002']['belum_bunga'], $rows['00002']['jatuh_tempo']]);
    }

    public function test_monthly_profit_and_balance_sheet_put_every_month_since_january_side_by_side(): void
    {
        $this->createJournal('2026-01-10', '1-1111', '4-1111', 500000);
        $this->createJournal('2026-03-05', '1-1111', '4-1111', 200000);
        $this->createJournal('2026-03-06', '5-2127', '1-1111', 100000);
        $this->actingAs(Pengguna::factory()->create());

        $this->get(route('keuangan.shu-bulanan', ['bulan' => '2026-03']))
            ->assertOk()
            ->assertSeeText('Sisa Hasil Usaha (SHU) Bulanan')
            ->assertSeeText('Januari s/d Maret 2026')
            ->assertSeeText('JUMLAH')
            ->assertViewHas('columns', fn (array $columns) => array_keys($columns) === ['JANUARI', 'FEBRUARI', 'MARET']
                && $columns['JANUARI']['profit'] == 500000 && $columns['FEBRUARI']['profit'] == 0 && $columns['MARET']['profit'] == 100000);

        $this->get(route('keuangan.neraca-bulanan', ['bulan' => '2026-03']))
            ->assertOk()
            ->assertSeeText('Neraca Bulanan')
            ->assertDontSeeText('Naik / Turun')
            ->assertViewHas('columns', fn (array $columns) => count($columns) === 3
                && $columns['JANUARI']['total_assets'] == 1500000 && $columns['MARET']['total_assets'] == 1600000);
    }

    public function test_consolidated_monthly_profit_adds_up_every_branch(): void
    {
        config(['database.connections.cabang_kedua' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
        config(['cabang.daftar.GWA' => ['nama' => 'Royal Park', 'connection' => 'cabang_kedua']]);
        Branch::run('GWA', function () {
            $this->createLegacySchema();
            $this->createJournal('2026-01-10', '1-1111', '4-1111', 300000);
        });
        $this->createJournal('2026-01-10', '1-1111', '4-1111', 500000);
        DB::table('t_user')->insert(['id' => 1, 'username' => 'superuser', 'password' => Hash::make('superuser'), 'real_name' => 'Pimpinan', 'hak' => Pengguna::EXECUTIVE, 'status' => '1']);

        $this->post(route('login.store'), ['username' => 'superuser', 'password' => 'superuser']);

        $this->get(route('keuangan.shu-bulanan', ['bulan' => '2026-02']))
            ->assertOk()
            ->assertSeeText('SEMUA CABANG')
            ->assertViewHas('columns', fn (array $columns) => $columns['JANUARI']['profit'] == 800000
                && collect($columns['JANUARI']['income'])->firstWhere('code', '4-1111')['amount'] == 800000);

        // NPL di Konsolidasi: satu baris per cabang
        $this->get(route('keuangan.npl'))
            ->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->keys()->all() === ['Taman Rafflesia', 'Royal Park']);
    }

    public function test_quality_follows_days_since_the_oldest_unpaid_installment(): void
    {
        $loan = (object) ['balance' => 100, 'MulaiAng' => '2026-07-01', 'TglPinjam' => '2026-06-01', 'paid_count' => 1];

        $this->assertSame(14, LoanPortfolio::daysLate($loan, Carbon::parse('2026-08-15')));
        $this->assertSame('Lancar', LoanPortfolio::qualityByDays(30));
        $this->assertSame('Kurang Lancar', LoanPortfolio::qualityByDays(31));
        $this->assertSame('Macet', LoanPortfolio::qualityByDays(181));
        $this->assertSame(0, LoanPortfolio::daysLate((object) ['balance' => 0, 'MulaiAng' => null, 'TglPinjam' => '2020-01-01', 'paid_count' => 0], Carbon::parse('2026-08-15')));
    }

    /**
     * KANTOR: satu pinjaman berjalan yang membayar hari ini, satu pinjaman baru, dan satu perpanjangan.
     * TUMINGAN: satu pinjaman yang belum pernah diangsur.
     */
    private function createLoans(): void
    {
        DB::table('manggota')->insert([['NoKTP' => '1', 'NoAnggota' => 'RFS-1', 'NmAnggota' => 'BUDI'], ['NoKTP' => '2', 'NoAnggota' => 'RFS-2', 'NmAnggota' => 'SITI']]);
        $loan = fn (array $data) => $data + ['Cabang' => 'RFS', 'JenisPinjaman' => 'BARU', 'MulaiAng' => null, 'NoKTP' => '1', 'NmPeminjam' => 'BUDI', 'JmlBunga' => 0, 'JmlAngsur' => 0, 'LamaAngsur' => 12];
        DB::table('tpinjam')->insert([
            $loan(['NoPinjam' => '00001', 'Penagih' => 'Kantor', 'TglPinjam' => '2026-08-05 00:00:00', 'MulaiAng' => '2026-09-05 00:00:00', 'JmlPinjaman' => 1200000, 'JmlAngsur' => 100000, 'JmlBunga' => 20000, 'SisaP' => 1000000]),
            $loan(['NoPinjam' => '00002', 'NoKTP' => '2', 'NmPeminjam' => 'SITI', 'Penagih' => 'Tumingan', 'TglPinjam' => '2026-06-01 00:00:00', 'MulaiAng' => '2026-07-01 00:00:00', 'JmlPinjaman' => 600000, 'JmlAngsur' => 50000, 'JmlBunga' => 10000, 'SisaP' => 600000]),
            $loan(['NoPinjam' => '00003', 'Penagih' => 'Kantor', 'TglPinjam' => '2026-10-03 00:00:00', 'JenisPinjaman' => 'BARU', 'JmlPinjaman' => 2000000, 'SisaP' => 2000000]),
            $loan(['NoPinjam' => '00004', 'Penagih' => 'Kantor', 'TglPinjam' => '2026-10-10 00:00:00', 'JenisPinjaman' => 'PERPANJANG', 'JmlPinjaman' => 1000000, 'SisaP' => 1000000]),
        ]);
        DB::table('mcolector')->insert(['Colector' => 'Tumingan', 'Aktif' => 1]);
        DB::table('tangsur')->insert([
            ['Id' => 1, 'NoPinjam' => '00001', 'AngsuranKe' => 1, 'TglBayar' => '2026-09-05 10:00:00', 'AngsuranPokok' => 100000, 'AngsuranBunga' => 20000, 'Denda' => 0, 'CaraBayar' => '1-1111'],
            ['Id' => 2, 'NoPinjam' => '00001', 'AngsuranKe' => 2, 'TglBayar' => '2026-10-15 10:00:00', 'AngsuranPokok' => 100000, 'AngsuranBunga' => 20000, 'Denda' => 0, 'CaraBayar' => '1-1111'],
        ]);
    }

    private function createJournal(string $date, string $debit, string $credit, int $amount): void
    {
        DB::table('tblgl_jnl')->insert([
            ['jnl_no' => $date, 'jnl_type' => 'JUM', 'jnl_date' => $date.' 00:00:00', 'acc_code' => $debit, 'dbamt' => $amount, 'cramt' => 0],
            ['jnl_no' => $date, 'jnl_type' => 'JUM', 'jnl_date' => $date.' 00:00:00', 'acc_code' => $credit, 'dbamt' => 0, 'cramt' => $amount],
        ]);
    }
}
