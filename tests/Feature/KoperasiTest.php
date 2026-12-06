<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Support\FinancialStatement;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
