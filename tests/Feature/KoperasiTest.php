<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Support\Branch;
use App\Support\FinancialStatement;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreatesLegacySchema;
use Tests\TestCase;

class KoperasiTest extends TestCase
{
    use CreatesLegacySchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createLegacySchema();
    }

    public function test_guest_must_login_before_opening_any_page(): void
    {
        $pages = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => str_starts_with($route->getActionName(), 'App\\') || $route->getName() === 'simulasi-pinjaman')
            ->reject(fn (RoutingRoute $route) => str_starts_with((string) $route->getName(), 'login'));

        $this->assertNotEmpty($pages);
        $pages->each(fn (RoutingRoute $route) => $this->assertContains('auth', $route->gatherMiddleware(), $route->uri()));

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertDontSee('Daftar Anggota');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function legacyHashes(): array
    {
        return ['md5' => [md5('lama12345')], 'sha1' => [sha1('lama12345')]];
    }

    #[DataProvider('legacyHashes')]
    public function test_user_can_login_with_legacy_password(string $hash): void
    {
        $user = Pengguna::factory()->create(['password' => $hash]);

        $this->post(route('login.store'), ['username' => $user->username, 'password' => 'lama12345'])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = Pengguna::factory()->create(['status' => '0']);

        $this->post(route('login.store'), ['username' => $user->username, 'password' => 'rahasia123'])->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_first_user_form_is_closed_once_a_user_exists(): void
    {
        Pengguna::factory()->create();

        $this->post(route('login.first-user'), ['real_name' => 'X', 'username' => 'x', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123'])->assertForbidden();
    }

    public function test_only_admin_can_post_transactions(): void
    {
        $this->actingAs(Pengguna::factory()->create())
            ->post(route('posting.store', ['aksi' => 'posting', 'jenis' => 'simpanan']), ['bulan' => '2026-10'])
            ->assertForbidden();
    }

    public function test_withdrawal_cannot_exceed_savings_balance(): void
    {
        $this->createSavings(50000);

        $this->actingAs(Pengguna::factory()->create())
            ->post(route('simpanan.transaksi.store', 'RFS-00001'), ['transaksi' => [['tanggal' => '2026-10-06', 'kode' => 'T02', 'jumlah' => 60000, 'kasir' => 'Kantor']]])
            ->assertSessionHasErrors('transaksi');

        $this->assertDatabaseCount('tsimpandt', 1);
    }

    public function test_payment_reduces_balance_until_loan_is_paid_off(): void
    {
        $this->createLoan(1000000);
        $this->actingAs(Pengguna::factory()->create());

        $this->post(route('angsuran.store', '00001'), $this->payment(400000))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tpinjam', ['NoPinjam' => '00001', 'SisaP' => 600000, 'TglLunas' => null]);

        $this->post(route('angsuran.store', '00001'), $this->payment(600001))->assertSessionHasErrors('AngsuranPokok');

        $this->post(route('angsuran.store', '00001'), $this->payment(600000))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tpinjam', ['NoPinjam' => '00001', 'SisaP' => 0, 'AngsuranKe' => 2, 'TglLunas' => '2026-10-05']);
    }

    public function test_savings_paid_with_installment_are_recorded_together(): void
    {
        $this->createLoan(1000000);
        $this->createSavings(50000);

        $this->actingAs(Pengguna::factory()->create())
            ->post(route('angsuran.store', '00001'), $this->payment(400000) + ['SimpananWajib' => 50000, 'SimpananSukarela' => ''])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('tsimpandt', 2);
        $this->assertDatabaseHas('tsimpandt', ['NoSimpan' => 'RFS-00001', 'KdTrans' => 'S02', 'Jumlah' => 50000, 'Kasir' => 'Kantor']);
        $this->get(route('anggota.bukti', ['1', '2026-10-05']))->assertOk()->assertSeeInOrder(['Diterima dari anggota', 'Rp 510.000']);
    }

    public function test_payment_is_cancelled_when_member_has_no_savings_account(): void
    {
        $this->createLoan(1000000);

        $this->actingAs(Pengguna::factory()->create())
            ->post(route('angsuran.store', '00001'), $this->payment(400000) + ['SimpananWajib' => 50000])
            ->assertSessionHasErrors('SimpananWajib');

        $this->assertDatabaseHas('tpinjam', ['NoPinjam' => '00001', 'SisaP' => 1000000]);
        $this->assertDatabaseCount('tangsur', 0);
    }

    public function test_member_page_shows_savings_and_loan(): void
    {
        $this->createLoan(1000000);
        $this->createSavings(50000);
        $this->actingAs(Pengguna::factory()->create());

        $this->get(route('anggota.show', '1'))->assertOk()->assertSee(['Rp 1.000.000', 'Rp 50.000']);
        $this->get(route('anggota.show', ['anggota' => '1', 'aksi' => 'angsuran']))->assertRedirect(route('angsuran.show', '00001'));
    }

    public function test_sixteen_digit_id_number_is_stored_in_the_existing_format(): void
    {
        $this->actingAs(Pengguna::factory()->create())
            ->post(route('anggota.store'), ['NoKTP' => '3216061205880004', 'NmAnggota' => 'SITI', 'JnsKelamin' => 'P', 'TglGabung' => '2026-10-05'])
            ->assertRedirect(route('anggota.show', '32.1606.120588.0004'));

        $this->assertDatabaseHas('manggota', ['NoKTP' => '32.1606.120588.0004']);
    }

    public function test_bills_are_grouped_by_due_date(): void
    {
        $this->travelTo('2026-10-03');
        $this->createLoan(1000000);
        $this->actingAs(Pengguna::factory()->create());

        $this->get(route('tagihan'))->assertOk()->assertSee(['BUDI', '2 hari lagi', 'wa.me/6281234567890']);

        $this->travelTo('2026-10-08');
        $this->get(route('tagihan'))->assertDontSee('BUDI');
        $this->get(route('tagihan', ['status' => 'terlambat']))->assertSee(['BUDI', 'Terlambat 3 hari']);
    }

    public function test_closing_month_posts_every_kind_of_transaction(): void
    {
        $this->createLoan(1000000);
        $this->createSavings(50000);
        $this->actingAs(Pengguna::factory()->create())->post(route('posting.close'), ['bulan' => '2026-10'])->assertForbidden();

        $this->actingAs(Pengguna::factory()->admin()->create());
        $this->post(route('angsuran.store', '00001'), $this->payment(400000));
        $this->get(route('posting.index', ['bulan' => '2026-10']))->assertOk()->assertSee('Bukukan Semua');
        $this->post(route('posting.close'), ['bulan' => '2026-10'])->assertSessionHas('sukses', '2 transaksi Oktober 2026 dibukukan.');

        $this->assertDatabaseHas('tblgl_jnl', ['jnl_type' => 'AGS', 'acc_code' => '1-1116', 'cramt' => 400000]);
        $this->assertDatabaseHas('tblgl_jnl', ['jnl_type' => 'SIM', 'acc_code' => '3-1112', 'cramt' => 50000]);
    }

    public function test_posted_transaction_is_locked_until_reopened(): void
    {
        $this->createSavings(50000);
        $this->actingAs(Pengguna::factory()->admin()->create());

        $this->post(route('posting.store', ['aksi' => 'posting', 'jenis' => 'simpanan']), ['bulan' => '2026-10']);
        $this->assertDatabaseHas('tblgl_jnl', ['jnl_no' => 'SIM-1', 'acc_code' => '1-1111', 'dbamt' => 50000]);
        $this->assertDatabaseHas('tblgl_jnl', ['jnl_no' => 'SIM-1', 'acc_code' => '3-1112', 'cramt' => 50000]);
        $this->delete(route('simpanan.transaksi.destroy', 1))->assertForbidden();

        $this->post(route('posting.store', ['aksi' => 'buka', 'jenis' => 'simpanan']), ['bulan' => '2026-10']);
        $this->assertDatabaseCount('tblgl_jnl', 0);
        $this->delete(route('simpanan.transaksi.destroy', 1))->assertRedirect();
        $this->assertDatabaseCount('tsimpandt', 0);
    }

    public function test_unbalanced_journal_is_rejected(): void
    {
        $this->actingAs(Pengguna::factory()->create())
            ->post(route('jurnal.store', 'jurnal-umum'), ['tanggal' => '2026-10-05', 'keterangan' => 'Uji', 'baris' => [
                ['akun' => '5-2127', 'debet' => 1000],
                ['akun' => '1-1111', 'kredit' => 900],
            ]])
            ->assertSessionHasErrors('baris');

        $this->assertDatabaseCount('tblgl_jnl', 0);
    }

    public function test_journal_list_shows_the_debited_account_before_the_credited_one(): void
    {
        $this->createJournal('2026-10-10', '5-2127', '1-1111', 50000);

        $this->actingAs(Pengguna::factory()->create())
            ->get(route('jurnal.index', 'jurnal-umum'))
            ->assertOk()
            ->assertSeeInOrder(['2026-10-10', 'Beban Bensin', '50.000', 'Kas', '50.000']);
    }

    public function test_financial_statements_can_be_compared_with_another_month(): void
    {
        $this->createJournal('2026-09-10', '1-1111', '4-1111', 300000);
        $this->createJournal('2026-10-10', '1-1111', '4-1111', 500000);
        $this->actingAs(Pengguna::factory()->create());

        $this->get(route('keuangan.shu', ['bulan' => '2026-10', 'banding' => 'bulan-lalu']))
            ->assertOk()
            ->assertSeeInOrder(['September 2026', 'Oktober 2026', 'Naik / Turun', 'Pendapatan Jasa Pinjaman', '300.000', '500.000', '200.000']);

        $this->get(route('keuangan.neraca', ['bulan' => '2026-10', 'banding' => 'lain', 'banding_bulan' => '2026-09']))
            ->assertOk()
            ->assertSeeInOrder(['September 2026', 'Oktober 2026', 'Kas', '1.300.000', '1.800.000', '500.000']);

        $this->get(route('keuangan.shu', ['bulan' => '2026-10']))->assertOk()->assertDontSee('Naik / Turun');
    }

    public function test_balance_sheet_stays_balanced_and_separates_current_profit(): void
    {
        $this->createJournal('2026-09-10', '1-1111', '4-1111', 300000);
        $this->createJournal('2026-10-10', '5-2127', '1-1111', 50000);

        $report = FinancialStatement::balanceSheet(Carbon::parse('2026-10-01'));
        $equity = $report['liabilities']['EKUITAS']->pluck('amount', 'code');

        $this->assertEqualsWithDelta(1250000, $report['total_assets'], 0.01);
        $this->assertEqualsWithDelta($report['total_assets'], $report['total_liabilities'], 0.01);
        $this->assertEqualsWithDelta(300000, $equity['3-4111'], 0.01);
        $this->assertEqualsWithDelta(-50000, $equity['3-4112'], 0.01);
    }

    public function test_daily_transactions_show_each_journal_with_cash_balances_and_summary(): void
    {
        DB::table('tblgl_jnl')->insert([
            ['jnl_no' => 'AGS-1', 'jnl_type' => 'AGS', 'jnl_date' => '2026-10-31 00:00:00', 'TglUpdate' => '2026-11-02 09:21:42', 'jnl_desc' => 'Angsuran a/n BUDI', 'acc_code' => '1-1111', 'dbamt' => 600000, 'cramt' => 0],
            ['jnl_no' => 'AGS-1', 'jnl_type' => 'AGS', 'jnl_date' => '2026-10-31 00:00:00', 'TglUpdate' => '2026-11-02 09:21:42', 'jnl_desc' => 'Angsuran Pokok a/n BUDI', 'acc_code' => '1-1116', 'dbamt' => 0, 'cramt' => 360000],
            ['jnl_no' => 'AGS-1', 'jnl_type' => 'AGS', 'jnl_date' => '2026-10-31 00:00:00', 'TglUpdate' => '2026-11-02 09:21:42', 'jnl_desc' => 'Angsuran Bunga a/n BUDI', 'acc_code' => '4-1111', 'dbamt' => 0, 'cramt' => 240000],
        ]);
        $this->actingAs(Pengguna::factory()->create());

        $this->get(route('keuangan.harian', ['dari' => '2026-11-02']))
            ->assertOk()
            ->assertSeeInOrder(['SALDO AWAL', '1.000.000', 'AGS-1', 'Angsuran a/n BUDI', '600.000', 'Angsuran Pokok', '360.000', 'Angsuran Bunga', '240.000'])
            ->assertSeeInOrder(['SALDO AKHIR 02-11-2026', '1.600.000'])
            ->assertSeeInOrder(['Rincian Angsuran', 'Angsuran Pokok', '360.000', 'Angsuran Bunga', '240.000', 'Total Angsuran', '600.000']);

        // Menurut tanggal pembukuan, transaksi yang sama tercatat 31 Oktober
        $this->get(route('keuangan.harian', ['dari' => '2026-11-02', 'menurut' => 'pembukuan']))->assertOk()->assertDontSee('AGS-1');
        $this->get(route('keuangan.harian', ['dari' => '2026-10-31', 'menurut' => 'pembukuan']))->assertOk()->assertSee('AGS-1');
    }

    public function test_monthly_cash_summary_follows_the_old_cash_flow_columns(): void
    {
        DB::table('tblgl_acc')->insert([
            ['acc_code' => '2-2113', 'acc_desc' => 'Hutang Pokok LPDB', 'GroupRpt' => 'KEWAJIBAN JANGKA PANJANG', 'begBal' => 0],
            ['acc_code' => '5-1117', 'acc_desc' => 'Beban Bunga Pinjaman LPDB', 'GroupRpt' => 'BEBAN USAHA', 'begBal' => 0],
        ]);
        $this->createJournal('2026-10-05', '1-1111', '4-1111', 500000);
        $this->createJournal('2026-10-06', '2-2113', '1-1111', 200000);
        $this->createJournal('2026-10-07', '5-1117', '1-1111', 100000);
        $this->createJournal('2026-10-08', '5-2127', '1-1111', 50000);

        $october = FinancialStatement::monthlyCashSummary(2026, Carbon::parse('2026-10-31'))->last();

        $this->assertEqualsWithDelta(1150000, $october['cash'], 0.01);
        $this->assertEqualsWithDelta(200000, $october['debt_principal'], 0.01);
        $this->assertEqualsWithDelta(100000, $october['debt_interest'], 0.01);
        $this->assertEqualsWithDelta(50000, $october['operating'], 0.01);
        $this->assertEqualsWithDelta(350000, $october['profit'], 0.01);
        $this->assertEqualsWithDelta(400000, $october['income_after_interest'], 0.01);
        $this->assertEqualsWithDelta(200000, $october['surplus'], 0.01);
        $this->assertEqualsWithDelta(350000, $october['total_out'], 0.01);
    }

    public function test_collector_in_use_can_be_deactivated_but_not_deleted(): void
    {
        $this->createLoan(1000000);
        DB::table('tpinjam')->update(['Penagih' => 'Kantor']);
        DB::table('mcolector')->insert(['Colector' => 'Baru', 'Aktif' => 1]);
        $admin = Pengguna::factory()->admin()->create();

        $this->actingAs($admin)->delete(route('kolektor.destroy', 'Kantor'))->assertSessionHas('gagal');
        $this->assertDatabaseHas('mcolector', ['Colector' => 'Kantor']);

        $this->put(route('kolektor.update', 'Kantor'), ['KetColector' => 'Admin', 'Aktif' => '0'])->assertRedirect(route('kolektor.index'));
        $this->assertDatabaseHas('mcolector', ['Colector' => 'Kantor', 'KetColector' => 'Admin', 'Aktif' => 0]);

        $this->delete(route('kolektor.destroy', 'Baru'))->assertSessionHas('sukses');
        $this->assertDatabaseMissing('mcolector', ['Colector' => 'Baru']);

        $this->post(route('kolektor.store'), ['Colector' => 'Dina', 'KetColector' => 'Kolektor', 'Aktif' => '1'])->assertRedirect(route('kolektor.index'));
        $this->get(route('kolektor.index'))->assertOk()->assertSeeInOrder(['Dina', 'Kolektor', 'Aktif', 'Kantor', '1', 'Nonaktif']);

        $this->actingAs(Pengguna::factory()->create())->get(route('kolektor.index'))->assertForbidden();
    }

    public function test_account_only_opens_the_branch_database_it_belongs_to(): void
    {
        $this->createBranch('GWA', 'superuserGWA');
        DB::table('t_user')->insert(['id' => 1, 'username' => 'superuserRFS', 'password' => Hash::make('RFS123456'), 'real_name' => 'Superuser RFS', 'hak' => 'superadmin', 'status' => '1']);

        $this->post(route('login.store'), ['username' => 'superuserGWA', 'password' => 'GWA123456'])->assertRedirect(route('dashboard'));
        $this->assertSame('GWA', session('cabang'));

        // Daftar pengguna diambil dari database GWA, jadi akun RFS tidak terlihat
        $this->get(route('pengguna.index'))->assertOk()->assertSee('superuserGWA')->assertDontSee('superuserRFS');
        $this->get(route('dashboard'))->assertOk()->assertSee('KSA ROYAL PARK');

        // Akun RFS tidak bisa dipakai untuk masuk ke cabang GWA
        $this->post(route('logout'));
        $this->post(route('login.store'), ['username' => 'superuserRFS', 'password' => 'RFS123456', 'cabang' => 'GWA'])->assertSessionHasErrors('username');
    }

    public function test_same_account_in_two_branches_must_choose_a_branch(): void
    {
        $this->createBranch('GWA', 'superuser');
        DB::table('t_user')->insert(['id' => 1, 'username' => 'superuser', 'password' => Hash::make('GWA123456'), 'real_name' => 'Superuser', 'hak' => 'superadmin', 'status' => '1']);

        $this->post(route('login.store'), ['username' => 'superuser', 'password' => 'GWA123456'])
            ->assertSessionHasErrors('cabang')
            ->assertSessionHas('pilihan_cabang', ['RFS', 'GWA']);
        $this->assertGuest();

        $this->post(route('login.store'), ['username' => 'superuser', 'password' => 'GWA123456', 'cabang' => 'GWA'])->assertRedirect(route('dashboard'));
        $this->assertSame('GWA', session('cabang'));
    }

    public function test_executive_views_every_branch_and_manages_accounts_but_cannot_input_data(): void
    {
        $this->createBranch('GWA', 'superuserGWA');
        DB::table('t_user')->insert([
            ['id' => 1, 'username' => 'superuser', 'password' => Hash::make('superuser'), 'real_name' => 'Pimpinan', 'hak' => Pengguna::EXECUTIVE, 'status' => '1'],
            ['id' => 2, 'username' => 'adminRFS', 'password' => Hash::make('rahasia123'), 'real_name' => 'Admin RFS', 'hak' => 'superadmin', 'status' => '1'],
        ]);

        $this->post(route('login.store'), ['username' => 'superuser', 'password' => 'superuser'])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk()->assertSee('Lihat cabang')->assertDontSee('Mau mengerjakan apa?');

        // Pindah ke cabang GWA lalu mengatur akun di sana
        $this->post(route('cabang.ganti'), ['cabang' => 'GWA'])->assertRedirect();
        $this->get(route('pengguna.index'))->assertOk()->assertSee('superuserGWA')->assertDontSee('adminRFS');
        $this->put(route('pengguna.update', 1), ['username' => 'superuserGWA', 'real_name' => 'Superuser GWA', 'hak' => 'admin', 'status' => '0'])->assertRedirect(route('pengguna.index'));
        $this->assertSame('0', Branch::run('GWA', fn () => DB::table('t_user')->where('id', 1)->value('status')));

        // Laporan boleh dilihat, input data ditolak
        $this->get(route('keuangan.neraca'))->assertOk();
        $this->get(route('anggota.create'))->assertForbidden();
        $this->post(route('anggota.store'), ['NmAnggota' => 'BUDI'])->assertForbidden();
        $this->post(route('logout'));

        // Admin cabang tidak melihat dan tidak bisa mengubah akun pimpinan, juga tidak bisa pindah cabang
        $this->post(route('login.store'), ['username' => 'adminRFS', 'password' => 'rahasia123'])->assertRedirect(route('dashboard'));
        $this->get(route('pengguna.index'))->assertOk()->assertSee('adminRFS')->assertDontSee('Pimpinan');
        $this->get(route('pengguna.edit', 1))->assertForbidden();
        $this->post(route('cabang.ganti'), ['cabang' => 'GWA'])->assertForbidden();
        $this->assertSame('RFS', session('cabang'));
    }

    public function test_executive_dashboard_and_financial_reports_put_every_branch_side_by_side(): void
    {
        $this->createBranch('GWA', 'superuserGWA');
        DB::table('t_user')->insert(['id' => 1, 'username' => 'superuser', 'password' => Hash::make('superuser'), 'real_name' => 'Pimpinan', 'hak' => Pengguna::EXECUTIVE, 'status' => '1']);
        $this->createJournal('2026-10-10', '1-1111', '4-1111', 300000);
        Branch::run('GWA', fn () => $this->createJournal('2026-10-10', '1-1111', '4-1111', 500000));
        $this->post(route('login.store'), ['username' => 'superuser', 'password' => 'superuser']);

        $this->get(route('dashboard', ['bulan' => '2026-10']))
            ->assertOk()
            ->assertSee('Kinerja Semua Cabang')
            ->assertSeeInOrder(['Perbandingan Cabang', 'Taman Rafflesia', '300.000', 'Royal Park', '500.000', 'Jumlah', '800.000'])
            // SHU Royal Park lebih besar dan ukuran lain sama, jadi Royal Park peringkat pertama
            ->assertSeeInOrder(['Peringkat Kinerja Cabang', 'Royal Park', '500.000', 'Taman Rafflesia', '300.000', 'SHU per Bulan']);

        $this->get(route('keuangan.shu', ['bulan' => '2026-10']))
            ->assertOk()
            ->assertSeeInOrder(['SEMUA CABANG', 'Taman Rafflesia', 'Royal Park', 'JUMLAH', 'Pendapatan Jasa Pinjaman', '300.000', '500.000', '800.000']);

        $this->get(route('keuangan.neraca', ['bulan' => '2026-10']))
            ->assertOk()
            ->assertSeeInOrder(['Taman Rafflesia', 'Royal Park', 'JUMLAH', 'Kas', '1.300.000', '1.500.000', '2.800.000']);

        $this->get(route('keuangan.arus-kas', ['bulan' => '2026-10']))->assertOk()->assertSeeInOrder(['Taman Rafflesia', 'Royal Park', 'JUMLAH', 'PENERIMAAN', '300.000', '500.000', '800.000']);
        $this->get(route('keuangan.arus-kas-bulanan', ['tahun' => 2026]))->assertOk()->assertSeeInOrder(['Oktober', '800.000']);
        $this->get(route('keuangan.harian', ['dari' => '2026-10-10', 'menurut' => 'pembukuan']))->assertOk()->assertSeeInOrder(['Ringkasan Transaksi Harian', 'Uang masuk', '300.000', '500.000', '800.000']);

        // Memilih satu cabang menampilkan laporan cabang itu saja
        $this->post(route('cabang.ganti'), ['cabang' => 'RFS']);
        $this->get(route('keuangan.shu', ['bulan' => '2026-10']))
            ->assertOk()
            ->assertSee('300.000')
            ->assertDontSee('SEMUA CABANG');
    }

    public function test_consolidated_view_manages_accounts_of_every_branch_and_hides_branch_pages(): void
    {
        $this->createBranch('GWA', 'superuserGWA');
        DB::table('t_user')->insert(['id' => 1, 'username' => 'superuser', 'password' => Hash::make('superuser'), 'real_name' => 'Pimpinan', 'hak' => Pengguna::EXECUTIVE, 'status' => '1']);
        $this->post(route('login.store'), ['username' => 'superuser', 'password' => 'superuser']);
        $this->assertSame(Branch::CONSOLIDATED, session('cabang'));

        $this->get(route('pengguna.index'))->assertOk()->assertSeeInOrder(['Taman Rafflesia', 'superuser', 'Royal Park', 'superuserGWA']);
        $this->get(route('pengguna.edit', [1, 'cabang' => 'GWA']))->assertOk()->assertSee('superuserGWA');

        $this->post(route('pengguna.store'), ['cabang' => 'GWA', 'username' => 'kasirGWA', 'real_name' => 'Kasir GWA', 'hak' => 'User', 'status' => '1', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123'])
            ->assertRedirect(route('pengguna.index'));
        $this->assertTrue(Branch::run('GWA', fn () => DB::table('t_user')->where('username', 'kasirGWA')->exists()));
        $this->assertFalse(DB::table('t_user')->where('username', 'kasirGWA')->exists());

        // Halaman satu cabang (anggota, pinjaman, ...) tidak ada di Konsolidasi
        $this->get(route('anggota.index'))->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk()->assertSee('Kinerja Semua Cabang')->assertDontSee('Anggota &amp; Simpanan', false);
    }

    /**
     * Cabang kedua dengan database SQLite sendiri, berisi satu akun superadmin berkata sandi GWA123456.
     */
    private function createBranch(string $code, string $username): void
    {
        config(['database.connections.cabang_kedua' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
        config(['cabang.daftar.'.$code => ['nama' => 'Royal Park', 'connection' => 'cabang_kedua']]);

        Branch::run($code, function () use ($username) {
            $this->createLegacySchema();
            DB::table('mcabang')->insert(['Cabang' => 'GWA', 'NAMACAB' => 'KSA ROYAL PARK']);
            DB::table('t_user')->insert(['id' => 1, 'username' => $username, 'password' => Hash::make('GWA123456'), 'real_name' => 'Superuser GWA', 'hak' => 'superadmin', 'status' => '1']);
        });
    }

    private function createSavings(int $amount): void
    {
        DB::table('tsimpanhd')->insert(['NoSimpan' => 'RFS-00001', 'NoKTP' => '1', 'NmDebitur' => 'BUDI', 'TglBuka' => '2026-10-05']);
        DB::table('tsimpandt')->insert(['Id' => 1, 'NoSimpan' => 'RFS-00001', 'TglTrans' => '2026-10-05 09:00:00', 'KdTrans' => 'S02', 'Jumlah' => $amount, 'Closed' => 0]);
    }

    private function createLoan(int $amount): void
    {
        DB::table('manggota')->insert(['NoKTP' => '1', 'NoAnggota' => 'RFS-1', 'NmAnggota' => 'BUDI']);
        DB::table('tpinjam')->insert(['Cabang' => 'RFS', 'NoPinjam' => '00001', 'NoKTP' => '1', 'Telp' => '0812-3456-7890', 'NmPeminjam' => 'BUDI', 'TglPinjam' => '2026-09-05 00:00:00', 'JmlPinjaman' => $amount, 'LamaAngsur' => 2, 'SisaP' => $amount]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payment(int $principal): array
    {
        return ['TglBayar' => '2026-10-05', 'AngsuranPokok' => $principal, 'AngsuranBunga' => 10000, 'Terima' => 'Kantor', 'CaraBayar' => '1-1111'];
    }

    private function createJournal(string $date, string $debit, string $credit, int $amount): void
    {
        DB::table('tblgl_jnl')->insert([
            ['jnl_no' => $date, 'jnl_type' => 'JUM', 'jnl_date' => $date.' 00:00:00', 'acc_code' => $debit, 'dbamt' => $amount, 'cramt' => 0],
            ['jnl_no' => $date, 'jnl_type' => 'JUM', 'jnl_date' => $date.' 00:00:00', 'acc_code' => $credit, 'dbamt' => 0, 'cramt' => $amount],
        ]);
    }
}
