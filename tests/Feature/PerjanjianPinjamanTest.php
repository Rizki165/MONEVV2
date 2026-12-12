<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Support\Format;
use App\Support\LoanAgreement;
use DOMDocument;
use Illuminate\Support\Facades\DB;
use Tests\CreatesLegacySchema;
use Tests\TestCase;

class PerjanjianPinjamanTest extends TestCase
{
    use CreatesLegacySchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createLegacySchema();
    }

    public function test_agreement_is_filled_from_the_loan_and_member_data(): void
    {
        DB::table('manggota')->insert([
            'NoKTP' => '31.7410.190970.0009', 'NoAnggota' => 'RFS-2026.12.07-00062', 'NmAnggota' => 'SUHARDJO PRAMONO', 'JnsKelamin' => 'L',
            'TmpLahir' => 'Jakarta', 'TglLahir' => '1970-09-19 00:00:00', 'StsKawin' => '2', 'Pekerjaan' => 'Wiraswasta',
            'AlamatKTP' => 'Jalan H.Musa Rt 013 Rw 002 Petukangan Selatan Kel. Pesanggrahan Kec. Jakarta Selatan', 'NmAnggota2' => 'SITI ROHANI', 'Pekerjaan2' => 'Dagang',
            'TglGabung' => '2026-12-07',
        ]);
        DB::table('tpinjam')->insert([
            'NoPinjam' => '01082', 'NoKontrak' => '01082/PK/KSA/RFS/07/12/2026', 'NoKTP' => '31.7410.190970.0009', 'NmPeminjam' => 'SUHARDJO PRAMONO',
            'TglPinjam' => '2026-12-07 00:00:00', 'MulaiAng' => '2027-01-07 00:00:00', 'JmlPinjaman' => 13000000, 'Bunga' => 1.2, 'LamaAngsur' => 12,
            'Admin' => 2, 'Kategori' => 'PRODUKTIF', 'Tujuan' => 'PERDAGANGAN', 'Jaminan' => 'BPKB Motor Yamaha Aerox 2019', 'SisaP' => 13000000,
        ]);

        $this->actingAs(Pengguna::factory()->create())
            ->get(route('perjanjian.index', ['pinjaman' => '01082']))
            ->assertOk()
            ->assertSeeText('Nomor : 01082/PK/KSA/RFS/07/12/2026')
            ->assertSeeText('Senin')
            ->assertSeeText('3174101909700009')
            ->assertSeeText('Jakarta, 19-09-1970')
            ->assertSeeText('Kel. Pesanggrahan Kec. Jakarta Selatan')
            ->assertSeeText('persetujuan dari')
            ->assertSeeText('SITI ROHANI')
            // Angsuran = pokok 1.083.333 dibulatkan 1.084.000 + jasa 156.000 + simpanan wajib 50.000
            ->assertSeeText('Rp. 1.290.000,- (satu juta dua ratus sembilan puluh ribu rupiah)')
            ->assertSeeText('07 Januari 2027')
            ->assertSeeText('07 Desember 2027')
            ->assertSeeText('Modal Usaha')
            ->assertSeeText('BPKB Motor Yamaha Aerox 2019')
            ->assertSee('FORMULIR PENDAFTARAN ANGGOTA');
    }

    public function test_agreement_downloads_as_a_word_document_with_every_attachment(): void
    {
        $response = $this->actingAs(Pengguna::factory()->create())->post(route('perjanjian.unduh'), $this->agreement());

        $response->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        $this->assertStringContainsString('PK 01086 SRI KARTIKA SARI.docx', $response->headers->get('Content-Disposition'));

        $document = $this->documentXml($response->streamedContent());
        $text = strip_tags(str_replace('<w:tab/>', ' ', $document));

        $this->assertTrue((new DOMDocument)->loadXML($document));
        foreach ([
            'Nomor : 01086/PK/KSA/RFS/08/12/2026',
            'Selasa',
            'Rp. 13.000.000,- (tiga belas juta rupiah)',
            'Ditransfer ke Rekening Pihak kedua',
            '708801013804533',
            // 13.000.000 / 18 = 722.222 dibulatkan 723.000, + jasa 195.000 + simpanan wajib 50.000
            'Rp. 968.000,- (sembilan ratus enam puluh delapan ribu rupiah)',
            'tanggal 10 (sepuluh) setiap bulan',
            'dari tanggal 08 Januari 2027 sampai dengan tanggal 08 Juni 2028',
            '0,2% (nol koma dua persen) per hari atau sebesar Rp. 1.936,-',
            'B 5767 FIA',
            'SURAT PERJANJIAN JUAL BELI KENDARAAN BERMOTOR',
            'Rp.16.510.000,- (enam belas juta lima ratus sepuluh ribu rupiah)',
            'secara tunai dalam delapan belas kali pembayaran',
            '1 (satu) unit Motor Honda Vario 160 Tahun 2022',
            'JADWAL ANGSURAN',
            '08 Juni 2028',
            'FORMULIR PENDAFTARAN ANGGOTA',
            '[X] Perempuan',
            'MENGETAHUI/MENYETUJUI',
            'RIFQI RAMADHAN',
        ] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
    }

    public function test_preview_marks_missing_values_and_skips_invalid_ones(): void
    {
        $this->actingAs(Pengguna::factory()->create())
            ->post(route('perjanjian.pratinjau'), ['nama' => 'BUDI', 'jumlah' => 'banyak', 'tanggal' => 'besok', 'lampiran' => ['jual_beli', 'bukan-lampiran']])
            ->assertOk()
            ->assertSee('BUDI')
            ->assertSee('pk-missing')
            ->assertSee('SURAT PERJANJIAN JUAL BELI KENDARAAN BERMOTOR')
            ->assertDontSee('JADWAL ANGSURAN');
    }

    public function test_agreement_can_be_printed(): void
    {
        $this->actingAs(Pengguna::factory()->create())
            ->post(route('perjanjian.cetak'), $this->agreement())
            ->assertOk()
            ->assertSee('window.print()', false)
            ->assertSee('PERJANJIAN PINJAM MEMINJAM');
    }

    public function test_executive_cannot_create_agreements(): void
    {
        $this->actingAs(Pengguna::factory()->create(['hak' => Pengguna::EXECUTIVE]))
            ->get(route('perjanjian.index'))
            ->assertForbidden();
    }

    public function test_numbers_and_due_dates_follow_indonesian_contract_wording(): void
    {
        $this->assertSame('nol', Format::inWords(0));
        $this->assertSame('sebelas', Format::inWords(11));
        $this->assertSame('seratus sepuluh', Format::inWords(110));
        $this->assertSame('seribu satu', Format::inWords(1001));
        $this->assertSame('empat belas juta delapan ratus tujuh puluh dua ribu', Format::inWords(14872000));
        $this->assertSame('satu miliar dua ratus juta', Format::inWords(1200000000));
        $this->assertSame('1,2', Format::percent(1.2));
        $this->assertSame(9, LoanAgreement::dueDay(7 + 2));
        $this->assertSame(1, LoanAgreement::dueDay(29 + 2));
    }

    /**
     * Isian contoh dari PK versi transfer (Sri Kartika Sari, 18 bulan).
     *
     * @return array<string, mixed>
     */
    private function agreement(): array
    {
        return [
            'nomor' => '01086/PK/KSA/RFS/08/12/2026', 'tanggal' => '2026-12-08', 'tempat' => 'Bekasi',
            'ketua_nama' => 'SISWANTO, SE.', 'ketua_nik' => '3275111801670001',
            'nama' => 'Sri Kartika Sari', 'no_anggota' => 'RFS-2024.11.13-02856', 'nik' => '3216065107670003', 'tempat_lahir' => 'Pati', 'tanggal_lahir' => '1967-07-11',
            'pekerjaan' => 'Karyawan Swasta', 'alamat_1' => 'Jl. Kecapi 9 Blok C No 471 RT 010 RW 015', 'alamat_2' => 'Kel. Jatimulya Kec. Tambun Selatan', 'jenis_kelamin' => 'P',
            'penyetuju_hubungan' => 'ANAK', 'penyetuju_nama' => 'RIFQI RAMADHAN', 'penyetuju_nik' => '3216060811020013',
            'jumlah' => 13000000, 'tujuan' => 'Konsumtif', 'bunga' => 1.5, 'tenor' => 18, 'mulai' => '2027-01-08', 'batas_bayar' => 10,
            'admin_persen' => 2, 'survey_persen' => 0.5, 'simpanan_wajib' => 50000, 'denda_persen' => 0.2,
            'pencairan' => 'transfer', 'bank' => 'BRI', 'no_rekening' => '708801013804533', 'atas_nama_rekening' => 'SRI KARTIKA SARI',
            'jenis_kendaraan' => 'Motor', 'kendaraan' => 'Honda Vario 160', 'merk_type' => 'HONDA X1H02N32L1 A/T', 'model_jenis' => 'SOLO/SEPEDA MOTOR', 'tahun' => '2022',
            'warna' => 'HITAM', 'no_rangka' => 'MH1KF0110NK075611', 'no_mesin' => 'KF01E1075701', 'no_polisi' => 'B 5767 FIA', 'atas_nama_bpkb' => 'SRI KARTIKA SARI',
            'simpanan_pokok' => 100000, 'tujuan_bergabung' => 'pinjam',
            'lampiran' => array_keys(LoanAgreement::ATTACHMENTS),
        ];
    }

    private function documentXml(string $docx): string
    {
        $path = sys_get_temp_dir().'/pk-'.uniqid().'.zip';
        file_put_contents($path, $docx);

        try {
            return (string) file_get_contents('phar://'.$path.'/word/document.xml');
        } finally {
            @unlink($path);
        }
    }
}
