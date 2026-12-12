<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Throwable;

/**
 * Surat Perjanjian Pinjam Meminjam (PK) dengan jaminan BPKB kendaraan, beserta lampirannya.
 * Isian diambil dari data pinjaman dan anggota, lalu bisa diubah admin sebelum diunduh.
 *
 * Teks memakai tanda sederhana: **tebal**, //miring//, __garis bawah__, ~~coret~~, dan {isian}.
 */
class LoanAgreement
{
    public const ATTACHMENTS = [
        'jual_beli' => 'Surat Perjanjian Jual Beli Kendaraan',
        'permohonan' => 'Surat Permohonan Peminjaman Kendaraan',
        'jadwal' => 'Lampiran I: Jadwal Angsuran',
        'formulir' => 'Formulir Pendaftaran Anggota',
    ];

    public const RELATIONS = ['ISTRI', 'SUAMI', 'ANAK', 'ORANG TUA', 'SAUDARA KANDUNG'];

    public const MARITAL_STATUSES = ['belum' => 'Belum Kawin', 'kawin' => 'Kawin', 'cerai' => 'Cerai'];

    public const PURPOSES_TO_JOIN = ['simpan' => 'Simpan', 'pinjam' => 'Pinjam', 'keduanya' => 'Keduanya'];

    /** Isian yang tidak diisi dicetak sebagai titik-titik supaya bisa ditulis tangan */
    private const BLANK = '....................';

    /**
     * @return array<string, list<string>|string>
     */
    public static function rules(): array
    {
        $text = ['nullable', 'string', 'max:200'];
        $date = ['nullable', 'date'];
        $number = ['nullable', 'numeric', 'min:0', 'max:100000000000'];

        return [
            ...array_fill_keys([
                'nomor', 'tempat', 'ketua_nama', 'ketua_nik', 'ketua_alamat_1', 'ketua_alamat_2', 'ketua_alamat_3',
                'nama', 'no_anggota', 'nik', 'tempat_lahir', 'pekerjaan', 'alamat_1', 'alamat_2', 'alamat_domisili', 'telepon',
                'penyetuju_nama', 'penyetuju_nik', 'penyetuju_tempat_lahir', 'penyetuju_pekerjaan', 'penyetuju_alamat_1', 'penyetuju_alamat_2',
                'tujuan', 'bank', 'no_rekening', 'atas_nama_rekening', 'jenis_kendaraan', 'kendaraan', 'merk_type', 'model_jenis', 'tahun', 'warna',
                'no_rangka', 'no_mesin', 'no_polisi', 'atas_nama_bpkb', 'instansi', 'email', 'ahli_waris', 'hubungan_ahli_waris',
            ], $text),
            ...array_fill_keys(['tanggal', 'tanggal_lahir', 'penyetuju_tanggal_lahir', 'mulai'], $date),
            ...array_fill_keys(['jumlah', 'angsuran', 'denda_harian', 'harga_jual', 'simpanan_wajib', 'simpanan_pokok', 'penghasilan'], $number),
            ...array_fill_keys(['bunga', 'admin_persen', 'survey_persen', 'denda_persen'], ['nullable', 'numeric', 'min:0', 'max:100']),
            'tenor' => ['nullable', 'integer', 'between:1,120'],
            'batas_bayar' => ['nullable', 'integer', 'between:1,31'],
            'jenis_kelamin' => ['nullable', 'in:L,P'],
            'status_kawin' => ['nullable', 'in:'.implode(',', array_keys(self::MARITAL_STATUSES))],
            'penyetuju_hubungan' => ['nullable', 'in:'.implode(',', self::RELATIONS)],
            'pencairan' => ['nullable', 'in:tunai,transfer'],
            'tujuan_bergabung' => ['nullable', 'in:'.implode(',', array_keys(self::PURPOSES_TO_JOIN))],
            // Pilihan lampiran yang tidak dikenal diabaikan di blocks(), tanpa membuang pilihan lainnya
            'lampiran' => ['nullable', 'array'],
        ];
    }

    /**
     * @param  array<string, mixed>  $values  isian form yang sudah lolos rules()
     */
    public function __construct(private array $values) {}

    /**
     * Isian awal dari data pinjaman dan anggota; yang tidak ada di data diisi angka bawaan koperasi.
     *
     * @return array<string, mixed>
     */
    public static function defaults(?object $loan, ?object $member, string $number = ''): array
    {
        $settings = config('koperasi.pinjaman');
        $chief = config('koperasi.ketua');
        $text = fn (mixed $value) => in_array(trim((string) $value), ['-', '0'], true) ? '' : trim((string) $value);
        $date = fn (mixed $value) => blank($value) || str_starts_with((string) $value, '0000') ? '' : substr((string) $value, 0, 10);
        $percent = fn (mixed $value, float $fallback) => (float) $value > 0 ? (float) $value : $fallback;

        $signedOn = $date($loan?->TglPinjam ?? null) ?: today()->toDateString();
        $start = $date($loan?->MulaiAng ?? null) ?: Carbon::parse($signedOn)->addMonthNoOverflow()->toDateString();
        [$address1, $address2] = static::splitAddress($text($member->AlamatKTP ?? null) ?: $text($loan?->AlamatP ?? null));

        // Pasangan yang tercatat di data anggota menjadi pihak yang menyetujui
        $spouse = ($member->StsKawin ?? '') === '2' ? $text($member->NmAnggota2 ?? null) : '';
        $relation = $spouse === '' ? '' : (($member->JnsKelamin ?? '') === 'P' ? 'SUAMI' : 'ISTRI');
        $joinedRecently = filled($member->TglGabung ?? null) && Carbon::parse($member->TglGabung)->gte(Carbon::parse($signedOn)->subDays(31));

        return [
            'nomor' => $number,
            'tanggal' => $signedOn,
            'tempat' => config('koperasi.tempat'),
            'ketua_nama' => $chief['nama'],
            'ketua_nik' => $chief['nik'],
            'ketua_alamat_1' => $chief['alamat'][0] ?? '',
            'ketua_alamat_2' => $chief['alamat'][1] ?? '',
            'ketua_alamat_3' => $chief['alamat'][2] ?? '',

            'nama' => $text($member->NmAnggota ?? $loan?->NmPeminjam ?? null),
            'no_anggota' => $text($member->NoAnggota ?? null),
            'nik' => preg_replace('/\D/', '', (string) ($member->NoKTP ?? $loan?->NoKTP ?? '')),
            'tempat_lahir' => $text($member->TmpLahir ?? null),
            'tanggal_lahir' => $date($member->TglLahir ?? null),
            'pekerjaan' => $text($member->Pekerjaan ?? null),
            'alamat_1' => $address1,
            'alamat_2' => $address2,
            'alamat_domisili' => $text($member->AlamatTinggal ?? null) ?: trim($address1.' '.$address2),
            'telepon' => $text($member->NoTelp ?? $loan?->Telp ?? null),
            'jenis_kelamin' => in_array($member->JnsKelamin ?? null, ['L', 'P'], true) ? $member->JnsKelamin : '',
            'status_kawin' => match ($member->StsKawin ?? null) {
                '1' => 'belum',
                '2' => 'kawin',
                '3', '4' => 'cerai',
                default => '',
            },

            'penyetuju_hubungan' => $relation,
            'penyetuju_nama' => $spouse,
            'penyetuju_nik' => '',
            'penyetuju_tempat_lahir' => '',
            'penyetuju_tanggal_lahir' => '',
            'penyetuju_pekerjaan' => $spouse === '' ? '' : $text($member->Pekerjaan2 ?? null),
            'penyetuju_alamat_1' => $spouse === '' ? '' : $address1,
            'penyetuju_alamat_2' => $spouse === '' ? '' : $address2,

            'jumlah' => (float) ($loan?->JmlPinjaman ?? 0) ?: '',
            'tujuan' => match ($loan?->Kategori ?? null) {
                'PRODUKTIF' => 'Modal Usaha',
                'KONSUMTIF' => 'Konsumtif',
                null => '',
                default => Str::title((string) ($loan->Tujuan ?? '')),
            },
            'bunga' => (float) ($loan?->Bunga ?? 0) ?: '',
            'tenor' => (int) ($loan?->LamaAngsur ?? 0) ?: '',
            'mulai' => $start,
            'batas_bayar' => static::dueDay(Carbon::parse($start)->day + $settings['tenggang_hari']),
            'admin_persen' => $percent($loan?->Admin ?? 0, $settings['admin_persen']),
            'survey_persen' => $percent($loan?->Survey ?? 0, $settings['survey_persen']),
            'simpanan_wajib' => $settings['simpanan_wajib'],
            'denda_persen' => $settings['denda_persen'],
            'angsuran' => '',
            'denda_harian' => '',
            'harga_jual' => '',

            'pencairan' => 'tunai',
            'bank' => '',
            'no_rekening' => '',
            'atas_nama_rekening' => $text($member->NmAnggota ?? $loan?->NmPeminjam ?? null),

            'jenis_kendaraan' => 'Motor',
            'kendaraan' => '',
            'merk_type' => '',
            'model_jenis' => '',
            'tahun' => '',
            'warna' => '',
            'no_rangka' => '',
            'no_mesin' => '',
            'no_polisi' => '',
            'atas_nama_bpkb' => '',

            'instansi' => '',
            'email' => '',
            'penghasilan' => (float) ($member->Omset1 ?? 0) ?: '',
            'ahli_waris' => $spouse,
            'hubungan_ahli_waris' => Str::title($relation),
            'simpanan_pokok' => $settings['simpanan_pokok'],
            'tujuan_bergabung' => 'pinjam',

            'lampiran' => array_values(array_filter(['jual_beli', 'permohonan', 'jadwal', $joinedRecently ? 'formulir' : null])),
        ];
    }

    /**
     * Tanggal lewat 28 tidak ada di setiap bulan, jadi batas bayar pindah ke awal bulan berikutnya (29 -> 01).
     */
    public static function dueDay(int $day): int
    {
        return $day > 28 ? max(1, $day - 30) : $day;
    }

    /**
     * Alamat KTP dipecah dua baris sebelum kelurahan/desa, seperti di PK.
     *
     * @return array{string, string}
     */
    public static function splitAddress(string $address): array
    {
        $parts = preg_split('/[\s,]+(?=(?:kel\.|kelurahan|desa|ds\.)\s*)/i', trim($address), 2);

        return [trim($parts[0] ?? '', ' ,'), trim($parts[1] ?? '', ' ,')];
    }

    /**
     * Angka hasil hitungan. Angsuran, denda per hari, dan harga jual bisa diisi manual.
     *
     * @return array{amount: int, interest: int, principal: int, installment: int, admin: int, survey: int, penalty: int, sale: int, tenor: int, start: ?Carbon, end: ?Carbon}
     */
    public function calculation(): array
    {
        $rounding = (int) config('koperasi.pinjaman.pembulatan');
        $roundUp = fn (float $value) => (int) (ceil($value / $rounding - 1e-9) * $rounding);
        $override = fn (string $key) => (float) ($this->values[$key] ?? 0) > 0 ? (int) round((float) $this->values[$key]) : null;

        $amount = (int) round((float) ($this->values['jumlah'] ?? 0));
        $tenor = (int) ($this->values['tenor'] ?? 0);
        $interest = (int) round($amount * (float) ($this->values['bunga'] ?? 0) / 100);
        $principal = $tenor > 0 ? $roundUp($amount / $tenor) : 0;
        $installment = $override('angsuran') ?? ($tenor > 0 && $amount > 0 ? $roundUp($principal + $interest + (float) ($this->values['simpanan_wajib'] ?? 0)) : 0);
        $start = $this->date('mulai');

        return [
            'amount' => $amount,
            'interest' => $interest,
            'principal' => $principal,
            'installment' => $installment,
            'admin' => (int) round($amount * (float) ($this->values['admin_persen'] ?? 0) / 100),
            'survey' => (int) round($amount * (float) ($this->values['survey_persen'] ?? 0) / 100),
            'penalty' => $override('denda_harian') ?? (int) round($installment * (float) ($this->values['denda_persen'] ?? 0) / 100),
            'sale' => $override('harga_jual') ?? ($amount > 0 ? $amount + $interest * $tenor : 0),
            'tenor' => $tenor,
            'start' => $start,
            'end' => $start && $tenor > 0 ? $start->copy()->addMonthsNoOverflow($tenor - 1) : null,
        ];
    }

    public function title(): string
    {
        return 'Perjanjian Pinjam Meminjam '.trim(($this->values['nomor'] ?? '').' '.($this->values['nama'] ?? ''));
    }

    /**
     * Mis. "PK 00970 NOER HAIDA.docx".
     */
    public function fileName(): string
    {
        $number = Str::before((string) ($this->values['nomor'] ?? ''), '/');
        $name = trim(preg_replace('/[^\pL\pN .,\'-]+/u', ' ', 'PK '.$number.' '.Str::upper((string) ($this->values['nama'] ?? ''))));

        return preg_replace('/\s+/', ' ', $name).'.docx';
    }

    /**
     * Susunan dokumen: PK, lalu lampiran yang dipilih, masing-masing di halaman baru.
     *
     * @return list<array<string, mixed>>
     */
    public function blocks(): array
    {
        $fields = $this->fieldValues();
        $attachments = (array) ($this->values['lampiran'] ?? []);
        $blocks = $this->agreementBlocks();

        foreach (array_keys(self::ATTACHMENTS) as $attachment) {
            if (in_array($attachment, $attachments, true)) {
                $blocks[] = ['type' => 'pagebreak'];
                array_push($blocks, ...match ($attachment) {
                    'jual_beli' => $this->saleBlocks(),
                    'permohonan' => $this->requestBlocks(),
                    'jadwal' => $this->scheduleBlocks(),
                    'formulir' => $this->registrationBlocks(),
                });
            }
        }

        // Ubah teks bertanda menjadi potongan (run) siap cetak
        return array_map(fn (array $block) => $this->resolve($block, $fields), $blocks);
    }

    /**
     * Teks bertanda menjadi potongan: [['text' => ..., 'bold' => true, 'field' => true], ...].
     *
     * @param  array<string, string>  $fields
     * @return list<array<string, mixed>>
     */
    public static function runs(string $template, array $fields): array
    {
        $style = ['bold' => false, 'italic' => false, 'underline' => false, 'strike' => false];
        $markers = ['**' => 'bold', '//' => 'italic', '__' => 'underline', '~~' => 'strike'];
        $runs = [];

        foreach (preg_split('/(\*\*|\/\/|__|~~|\{\w+\})/', $template, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $token) {
            if (isset($markers[$token])) {
                $style[$markers[$token]] = ! $style[$markers[$token]];

                continue;
            }

            if (preg_match('/^\{(\w+)\}$/', $token, $match)) {
                $value = trim((string) ($fields[$match[1]] ?? ''));
                $runs[] = $style + ['text' => $value === '' ? self::BLANK : $value, 'field' => true, 'missing' => $value === ''];

                continue;
            }

            $runs[] = $style + ['text' => $token];
        }

        return $runs;
    }

    /**
     * Semua isian dalam bentuk siap cetak (angka bertitik, tanggal berbulan, terbilang).
     *
     * @return array<string, string>
     */
    private function fieldValues(): array
    {
        $calc = $this->calculation();
        $value = fn (string $key) => trim((string) ($this->values[$key] ?? ''));
        $money = fn (int $amount) => $amount > 0 ? Format::money($amount) : '';
        $words = fn (int $amount) => $amount > 0 ? Format::inWords($amount) : '';
        $longDate = fn (?Carbon $date) => $date?->locale('id')->translatedFormat('d F Y') ?? '';
        $birth = fn (string $place, ?Carbon $date) => trim($place.($place !== '' && $date ? ', ' : '').($date?->format('d-m-Y') ?? ''));
        $signedOn = $this->date('tanggal');
        $dueDay = (int) $value('batas_bayar');

        return [
            'nomor' => $value('nomor'),
            'tempat' => $value('tempat'),
            'hari' => $signedOn?->locale('id')->translatedFormat('l') ?? '',
            'tanggal' => $longDate($signedOn),
            'kedudukan' => config('koperasi.kedudukan'),
            'rekening_koperasi' => config('koperasi.rekening'),
            'ketua_nama' => $value('ketua_nama'),
            'ketua_nik' => $value('ketua_nik'),
            'ketua_alamat_1' => $value('ketua_alamat_1'),
            'ketua_alamat_2' => $value('ketua_alamat_2'),
            'ketua_alamat_3' => $value('ketua_alamat_3'),

            'nama' => Str::upper($value('nama')),
            'no_anggota' => $value('no_anggota'),
            'nik' => $value('nik'),
            'ttl' => $birth($value('tempat_lahir'), $this->date('tanggal_lahir')),
            'pekerjaan' => $value('pekerjaan'),
            'alamat_1' => $value('alamat_1'),
            'alamat_2' => $value('alamat_2'),
            'alamat_ktp' => trim($value('alamat_1').' '.$value('alamat_2')),
            'alamat_domisili' => $value('alamat_domisili'),
            'telepon' => $value('telepon'),
            'email' => $value('email'),

            'penyetuju_hubungan' => $value('penyetuju_hubungan'),
            'penyetuju_nama' => Str::upper($value('penyetuju_nama')),
            'penyetuju_nik' => $value('penyetuju_nik'),
            'penyetuju_ttl' => $birth($value('penyetuju_tempat_lahir'), $this->date('penyetuju_tanggal_lahir')),
            'penyetuju_pekerjaan' => $value('penyetuju_pekerjaan'),
            'penyetuju_alamat_1' => $value('penyetuju_alamat_1'),
            'penyetuju_alamat_2' => $value('penyetuju_alamat_2'),

            'jumlah' => $money($calc['amount']),
            'jumlah_terbilang' => $words($calc['amount']),
            'tujuan' => $value('tujuan'),
            'bunga' => $value('bunga') === '' ? '' : Format::percent($value('bunga')),
            'tenor' => $calc['tenor'] > 0 ? (string) $calc['tenor'] : '',
            'tenor_terbilang' => $words($calc['tenor']),
            'mulai' => $longDate($calc['start']),
            'selesai' => $longDate($calc['end']),
            'angsuran' => $money($calc['installment']),
            'angsuran_terbilang' => $words($calc['installment']),
            'batas_bayar' => $dueDay > 0 ? sprintf('%02d', $dueDay) : '',
            'batas_bayar_terbilang' => $words($dueDay),
            'admin' => Format::money($calc['admin']),
            'admin_terbilang' => $calc['admin'] > 0 ? Format::inWords($calc['admin']) : 'nol',
            'admin_persen' => Format::percent($value('admin_persen')),
            'survey' => Format::money($calc['survey']),
            'survey_terbilang' => $calc['survey'] > 0 ? Format::inWords($calc['survey']) : 'nol',
            'survey_persen' => Format::percent($value('survey_persen')),
            'denda_persen' => Format::percent($value('denda_persen')),
            'denda_persen_terbilang' => static::percentInWords((float) $value('denda_persen')),
            'denda_harian' => Format::money($calc['penalty']),
            'harga_jual' => $money($calc['sale']),
            'harga_jual_terbilang' => $words($calc['sale']),

            'bank' => $value('bank'),
            'no_rekening' => $value('no_rekening'),
            'atas_nama_rekening' => Str::upper($value('atas_nama_rekening')),

            'jenis_kendaraan' => $value('jenis_kendaraan'),
            'kendaraan' => $value('kendaraan'),
            'merk_type' => Str::upper($value('merk_type')),
            'model_jenis' => Str::upper($value('model_jenis')),
            'tahun' => $value('tahun'),
            'warna' => Str::upper($value('warna')),
            'no_rangka' => Str::upper($value('no_rangka')),
            'no_mesin' => Str::upper($value('no_mesin')),
            'no_polisi' => Str::upper($value('no_polisi')),
            'atas_nama_bpkb' => Str::upper($value('atas_nama_bpkb')),

            'instansi' => $value('instansi') ?: '-',
            'penghasilan' => (float) $value('penghasilan') > 0 ? 'Rp '.Format::money($value('penghasilan')) : '',
            'ahli_waris' => Str::upper($value('ahli_waris')),
            'hubungan_ahli_waris' => $value('hubungan_ahli_waris'),
            'simpanan_pokok' => 'Rp '.Format::money($value('simpanan_pokok')).',-',
            'simpanan_wajib' => 'Rp '.Format::money($value('simpanan_wajib')).',-',
        ];
    }

    /**
     * Halaman 1-6: perjanjian pinjam meminjam.
     *
     * @return list<array<string, mixed>>
     */
    private function agreementBlocks(): array
    {
        $hasConsent = filled($this->values['penyetuju_hubungan'] ?? null);
        $byTransfer = ($this->values['pencairan'] ?? 'tunai') === 'transfer';

        $blocks = [
            ['type' => 'letterhead', 'lines' => config('koperasi.badan_hukum')],
            $this->centered('PERJANJIAN PINJAM MEMINJAM'),
            $this->centered('Nomor : {nomor}', after: 12),
            $this->paragraph('Pada hari ini, **{hari}** tanggal **{tanggal}**, bertempat di {tempat}, kami yang bertanda tangan di bawah ini:'),
            $this->fields([
                ['1.', 'Nama', '{ketua_nama}'],
                ['', 'Jabatan', 'Ketua Koperasi Simpan Pinjam Sejahtera Abadi'],
                ['', 'NIK', '{ketua_nik}'],
                ['', 'Alamat', '{ketua_alamat_1}'],
                ['', '', '{ketua_alamat_2}'],
                ['', '', '{ketua_alamat_3}'],
            ], left: 0.6, markerWidth: 0.6),
            $this->paragraph('Dalam hal ini bertindak untuk dan atas nama Koperasi Simpan Pinjam Sejahtera Abadi dengan Badan Hukum No. 4/BH/PRAKOP/XII/2005 Tanggal 05 Desember 2005 dan Akta Perubahan No. 267/PAD/M.KUKM.2/XII/2016 Tanggal 20 Desember 2016, berkedudukan di {kedudukan}, yang selanjutnya disebut sebagai **PIHAK PERTAMA (Pihak yang Memberikan Pinjaman)**.', left: 1.2, before: 4, after: 8),
            $this->fields([
                ['2.', 'Nama', '{nama}'],
                ['', 'Nomor Anggota', '{no_anggota}'],
                ['', 'Nomor KTP', '{nik}'],
                ['', 'Tempat/Tgl. Lahir', '{ttl}'],
                ['', 'Pekerjaan', '{pekerjaan}'],
                ['', 'Alamat', '{alamat_1}'],
                ['', '', '{alamat_2}'],
            ], left: 0.6, markerWidth: 0.6),
        ];

        if ($hasConsent) {
            $blocks[] = $this->paragraph('Untuk melakukan tindakan dalam perjanjian ini telah mendapat persetujuan dari **{penyetuju_hubungan}**', left: 0.2, before: 2);
            $blocks[] = $this->fields([
                ['', 'Nama', '{penyetuju_nama}'],
                ['', 'Nomor KTP', '{penyetuju_nik}'],
                ['', 'Tempat/Tgl. Lahir', '{penyetuju_ttl}'],
                ['', 'Pekerjaan', '{penyetuju_pekerjaan}'],
                ['', 'Alamat', '{penyetuju_alamat_1}'],
                ['', '', '{penyetuju_alamat_2}'],
            ], left: 1.0, labelWidth: 4.8);
        }

        $blocks = [
            ...$blocks,
            $this->paragraph('Dalam hal ini bertindak untuk dan atas nama diri sendiri, yang selanjutnya disebut sebagai **PIHAK KEDUA** (**Pihak yang menerima Pinjaman**)', before: 2),
            $this->paragraph('Pihak Pertama dan Pihak Kedua selanjutnya secara bersama-sama akan disebut juga sebagai “Para Pihak” sedangkan secara sendiri-sendiri akan disebut juga sebagai “Pihak”.'),
            $this->paragraph('Para Pihak dalam kedudukannya tersebut diatas terlebih dahulu menerangkan sebagai berikut :'),
            $this->item('-', 'Bahwa atas permohonan Pihak Kedua, Pihak Pertama menyetujui untuk memberikan pinjaman uang kepada Pihak Kedua yang selanjutnya diakui Pihak Kedua sebagai hutang Pihak Kedua kepada Pihak Pertama.'),
            $this->item('-', 'Bahwa berhubung dengan hal tersebut diatas, Para Pihak telah setuju untuk dan dengan ini membuat suatu Perjanjian Pinjam Meminjam, selanjutnya disebut “Perjanjian” dengan ini menggunakan ketentuan-ketentuan dan syarat-syarat sebagai berikut:'),

            ...$this->article(1, 'DEFINISI', [
                '**Koperasi** adalah Koperasi Simpan Pinjam Sejahtera Abadi selanjutnya disingkat KSP Sejahtera Abadi, berbadan hukum berdasarkan Surat Keputusan Menteri Negara Koperasi Dan Usaha Kecil dan Menengah Republik Indonesia Nomor 4/BH/PRAKOP/XII/2005 tanggal 05 Desember 2005, yang berkedudukan di Ruko Mutiara Gading Timur Blok R1 No. 21 Kelurahan Mustikajaya, Kecamatan Mustika Jaya, Kota Bekasi.',
                '**Anggota** adalah orang perseorangan atau badan hukum koperasi yang telah memenuhi persyaratan keanggotaan, terdaftar dalam buku daftar anggota, dan telah melunasi simpanan pokok sesuai Anggaran Dasar Koperasi.',
                '**Peminjam** adalah Anggota yang menerima fasilitas pinjaman dari Koperasi berdasarkan Perjanjian ini.',
                '**Pinjaman** adalah sejumlah uang yang diberikan Koperasi kepada Peminjam dengan kewajiban mengembalikan dalam jangka waktu tertentu disertai jasa pinjaman.',
                '**Pokok Pinjaman** adalah jumlah uang yang diterima Peminjam dari Koperasi, tidak termasuk jasa, denda, dan biaya lainnya.',
                '**Jasa Pinjaman** adalah imbalan atas penggunaan dana pinjaman yang wajib dibayar Peminjam kepada Koperasi, sebesar {bunga}% per bulan secara flat.',
                '**Simpanan Pokok** adalah sejumlah uang yang wajib dibayarkan Anggota kepada Koperasi pada saat masuk menjadi Anggota, dan tidak dapat diambil selama yang bersangkutan masih menjadi Anggota.',
                '**Simpanan Wajib** adalah sejumlah uang tertentu yang wajib dibayarkan Anggota kepada Koperasi secara berkala dalam waktu dan kesempatan tertentu, dan tidak dapat diambil selama yang bersangkutan masih menjadi Anggota.',
                '**Simpanan Sukarela** adalah simpanan Anggota yang disetorkan atas kehendak sendiri dan dapat diambil sewaktu-waktu sesuai ketentuan Koperasi.',
                '**Jangka Waktu Pinjaman** adalah periode sejak tanggal pencairan Pinjaman sampai dengan tanggal jatuh tempo pelunasan, yaitu selama {tenor} bulan.',
                '**Angsuran** adalah pembayaran berkala yang dilakukan Peminjam kepada Koperasi, terdiri atas pokok pinjaman dan jasa pinjaman.',
                '**Jatuh Tempo** adalah tanggal berakhirnya kewajiban pembayaran angsuran atau pelunasan Pinjaman sebagaimana ditentukan dalam Perjanjian ini.',
                '**Denda Keterlambatan** adalah sanksi finansial sebesar {denda_persen}% per hari dari jumlah angsuran yang tertunggak, yang dikenakan apabila Peminjam terlambat memenuhi kewajiban pembayaran.',
                '**Wanprestasi** adalah keadaan di mana Peminjam tidak memenuhi kewajibannya sebagaimana diatur dalam Perjanjian ini, termasuk keterlambatan pembayaran angsuran melebihi 90 hari sejak Jatuh Tempo.',
                '**Jaminan** adalah barang bergerak atau tidak bergerak, atau penjaminan lain yang diserahkan Peminjam kepada Koperasi sebagai pengaman pelunasan Pinjaman.',
                '**Anggaran Dasar (AD) dan Anggaran Rumah Tangga (ART)** adalah ketentuan dasar dan pelaksana yang mengatur organisasi, hak, kewajiban, dan kegiatan usaha Koperasi.',
                '**Pengurus** adalah perangkat organisasi Koperasi yang bertanggung jawab penuh atas kepengurusan Koperasi untuk kepentingan dan tujuan Koperasi.',
                '**Hari Kerja** adalah hari selain hari Sabtu, Minggu, termasuk hari libur nasional dan cuti bersama. Penyebutan istilah hari tanpa penyebutan Hari Kerja, merupakan hari kalender, Senin sampai dengan Minggu.',
                '**Para Pihak** adalah Koperasi dan Peminjam secara bersama-sama.',
            ]),

            ...$this->article(2, 'JUMLAH PINJAMAN', [
                'Dengan memperhatikan serta tunduk pada seluruh syarat yang diuraikan dalam Perjanjian ini, Pihak Pertama menyetujui untuk memberikan kepada Pihak Kedua, Pinjaman dalam bentuk uang sejumlah Rp. {jumlah},- ({jumlah_terbilang} rupiah), selanjutnya disebut "Pinjaman".',
                'Pihak Kedua dengan ini menyatakan bahwa Pinjaman yang diterimanya berdasarkan Perjanjian ini dipergunakan untuk **//{tujuan}//**.',
            ]),

            $this->heading(3, 'CARA PENCAIRAN'),
        ];

        if ($byTransfer) {
            $blocks[] = $this->paragraph('Para Pihak setuju dan sepakat bahwa Pihak Pertama mencairkan Pinjaman kepada pihak Kedua dengan Cara Ditransfer ke Rekening Pihak kedua:', after: 0);
            $blocks[] = $this->fields([['', 'Nama Bank', '{bank}'], ['', 'Nomor Rekening', '{no_rekening}'], ['', 'Atas Nama', '{atas_nama_rekening}']], labelWidth: 3.6);
        } else {
            $blocks[] = $this->paragraph('Para Pihak setuju dan sepakat bahwa Pihak Pertama mencairkan Pinjaman kepada pihak Kedua dengan Cara diterima Cash.', after: 6);
        }

        $blocks = [
            ...$blocks,
            $this->paragraph('Pihak kedua mengakui telah menerima uang tersebut dan Perjanjian ini menjadi bukti sah penerimaan uang tersebut.'),

            ...$this->article(4, 'JANGKA WAKTU', [
                'Pihak Kedua berjanji dan karena itu, mengikat diri untuk membayar kembali hutang Pokok berikut jasa untuk jangka waktu selama {tenor} ({tenor_terbilang}) bulan terhitung dari tanggal {mulai} sampai dengan tanggal {selesai}.',
                'Apabila Pihak Kedua membayar seluruh Hutang Pokok berikut Jasa sebelum Tanggal {selesai} maka perjanjian ini batal dengan sendirinya / berakhir.',
            ]),

            ...$this->article(5, 'PEMBAYARAN ANGSURAN', [
                'Pihak Kedua membayar pokok dan jasa pinjaman secara angsuran sebanyak {tenor} ({tenor_terbilang}) kali, sebesar Rp. {angsuran},- ({angsuran_terbilang} rupiah), paling lambat setiap tanggal {batas_bayar} ({batas_bayar_terbilang}) setiap bulan.',
                'Jadwal angsuran tercantum dalam Lampiran I yang merupakan bagian tidak terpisahkan dari perjanjian ini.',
                'Pembayaran dapat dilakukan secara tunai di Kantor KSP Sejahtera Abadi atau transfer ke rekening {rekening_koperasi} dan dibuktikan dengan kuitansi atau bukti transfer yang sah.',
            ]),

            ...$this->article(6, 'JASA PINJAMAN DAN BIAYA', [
                'Pihak Kedua wajib membayar jasa pinjaman sebesar {bunga}% per bulan yang dihitung secara flat dari Pokok Pinjaman.',
                'Biaya administrasi sebesar Rp. {admin},- ({admin_terbilang} rupiah) atau {admin_persen}% dari Pokok Pinjaman,',
                'Biaya Survey sebesar Rp. {survey},- ({survey_terbilang} rupiah) atau {survey_persen} % dari Pokok Pinjaman',
                'Seluruh biaya dan jasa dalam pasal ini telah dijelaskan kepada Pihak Kedua sebelum perjanjian ditandatangani, dan Pihak Kedua menyatakan memahami serta menyetujuinya. Pihak Pertama tidak membebankan biaya lain di luar yang tertulis dalam perjanjian ini.',
            ]),

            ...$this->article(7, 'KETERLAMBATAN DAN DENDA.', [
                'Batas waktu pembayaran angsuran wajib dilaksanakan selambat-lambatnya pada tanggal {batas_bayar} setiap bulannya. Keterlambatan yang melewati batas tanggal tersebut menempatkan Pihak Kedua dalam status lalai atau wanprestasi.',
                'Atas keterlambatan pembayaran sebagaimana dimaksud pada ayat (1), Pihak Kedua dikenakan denda keterlambatan sebesar {denda_persen}% ({denda_persen_terbilang} persen) per hari atau sebesar Rp. {denda_harian},- per hari dari jumlah angsuran. Denda dihitung berdasarkan jumlah angsuran untuk setiap hari kalender keterlambatan, termasuk hari libur akhir pekan dan libur nasional.',
                'Seluruh biaya yang timbul dari proses penagihan dan biaya eksekusi Jaminan sepenuhnya menjadi tanggung jawab dan beban Pihak Kedua.',
            ]),

            ...$this->article(8, 'PELUNASAN DIPERCEPAT', [
                'Pihak Kedua dapat melunasi pinjaman sebelum jatuh tempo dengan memberitahukan Pihak Pertama secara tertulis paling lambat 3 (tiga) hari sebelumnya.',
                'Pelunasan dipercepat dikenakan biaya pinalti sebesar 5% (lima persen) dari Sisa Pokok Pinjaman ditambah 1 bunga berjalan dibulan tersebut.',
            ]),

            ...$this->article(9, 'TAHAPAN PENAGIHAN', [
                ['Penagihan setelah jatuh tempo ( 1 hari s/d 7 hari)', 'Menghubungi pihak kedua melalui telepon / Whatsapps, menayakan alasan keterlambatan pembayaran, meminta Pihak Kedua segera melakukan pembayaran.'],
                ['Teguran Pertama/Somasi pertama (8 hari s/d 30 hari)', 'Memberikan teguran secara tertulis, menanyakan kondisi dan kendala pembayaran, meminta pihak kedua segera menyelesaikan tunggakannya dan meminta komitmen tanggal pembayaran (janji bayar)'],
                ['Teguran Kedua/Somasi Kedua (31 hari s/d 60 hari)', 'Memberikan teguran lanjutan apabila belum ada penyelesaian, meminta kesanggutan pembayaran secara tertulis'],
                ['Teguran ketiga/Somasi Ketiga (61 hari s/d 90 hari)', 'Memberikan surat peringatan terakhir, menyampaikan konsekuensi yang akan diterima sesuai perjanjian pinjaman, memberikan kesempatan terakhir untuk menyelesaikan kewajiban, Pihak Pertama berhak untuk melakukan:', 'sub' => [
                    'Eksekusi penguasaan atas Objek Jaminan dan/atau',
                    'Mengajukan pendaftaran perkara melalui perdata umum pada Pengadilan Negeri setempat untuk menuntut sita atas aset-aset milik Pihak Kedua.',
                ]],
            ]),

            $this->heading(10, 'JAMINAN'),
            $this->item('1.', 'Bahwa untuk menjamin kepastian pembayaran kembali pinjaman yang dipergunakan dengan tertib, sebagaimana mesti nya yang wajib dibayar oleh Pihak Kedua kepada Pihak Pertama, maka Pihak Kedua menyerahkan kepada Pihak Pertama berupa BPKB asli Kendaraan bermotor {kendaraan} dengan identitas kendaraan sebagai berikut ;', after: 0),
            $this->vehicle(),
            $this->item('2.', 'Pihak kedua dilarang menjual, menggadaikan, atau memindahkan jaminan tanpa izin tertulis dari Pihak Pertama.'),

            $this->heading(11, 'KEWAJIBAN PIHAK KEDUA'),
            $this->paragraph('Pihak Kedua berkewajiban untuk:'),
            ...$this->numbered([
                ['Pihak Kedua menyatakan dan menjamin bahwa:', 'sub' => [
                    'Kendaraan dan BPKB yang dijaminkan adalah miliknya yang sah, bukan hasil kejahatan, dan tidak sedang dijaminkan, disewakan, disengketakan, atau disita pihak lain;',
                    'Seluruh dokumen dan keterangan yang diberikan kepada Pihak Pertama adalah benar dan lengkap; dan',
                    match ($this->values['penyetuju_hubungan'] ?? null) {
                        'ISTRI' => 'telah memperoleh persetujuan ~~suami~~/istri atas perjanjian ini.',
                        'SUAMI' => 'telah memperoleh persetujuan suami/~~istri~~ atas perjanjian ini.',
                        default => 'telah memperoleh persetujuan suami/istri atas perjanjian ini.',
                    },
                ]],
                ['Selama pinjaman belum lunas, Pihak Kedua dilarang:', 'sub' => [
                    'menjual, mengalihkan, menyewakan, atau menjaminkan kembali kendaraan kepada pihak lain;',
                    'mengubah bentuk atau spesifikasi kendaraan secara signifikan; dan',
                    'memindahkan kendaraan ke luar wilayah Kota/Provinsi tanpa pemberitahuan tertulis kepada Pihak Pertama.',
                ]],
                'Pihak Kedua wajib membayar pajak kendaraan dan perpanjangan STNK tepat waktu, serta mengizinkan Pihak Pertama memeriksa kondisi dan keberadaan kendaraan dengan pemberitahuan yang wajar.',
                'Pihak Kedua wajib segera memberitahu Pihak Pertama jika kendaraan hilang, rusak berat, atau mengalami kecelakaan, dan jika terjadi perubahan alamat atau nomor telepon.',
                'Apabila Pihak Kedua meninggal dunia, maka kewajiban dalam perjanjian ini beralih kepada ahli waris yang sah untuk bertanggung jawab agar membayar sisa hutang kepada Pihak Koperasi.',
                'Pihak Kedua menyatakan bahwa benar seluruh data, dokumen dan keterangan yang diberikan kepada Koperasi adalah benar, sah, dan tidak dipalsukan. Apabila di kemudian hari ditemukan adanya pemalsuan atau keterangan palsu yang merugikan Koperasi, Saya bersedia dituntut secara perdata maupun pidana sesuai hukum yang berlaku di Republik Indonesia.',
            ]),

            ...$this->article(12, 'WANPRESTASI', [
                ['Pihak Kedua dianggap lalai (wanprestasi) apabila:', 'sub' => [
                    'Tidak membayar angsuran selama 3 (tiga) bulan berturut-turut setelah diberi peringatan tertulis;',
                    'Memberikan keterangan atau dokumen yang tidak benar, atau kendaraan hilang/rusak tanpa diasuransikan sehingga jaminan tidak lagi memadai.',
                ]],
                'Pihak Pertama menyampaikan peringatan tertulis (somasi) sebanyak (3) kali dengan tenggang waktu (30) hari kerja untuk setiap peringatan.',
                'Jika Pihak Kedua tetap lalai setelah peringatan, Pihak Pertama berhak menyatakan seluruh sisa kewajiban jatuh tempo dan wajib dibayar seketika.',
            ]),

            ...$this->article(13, 'PENYELESAIAN PERSELISIHAN', [
                'Apabila timbul perselisihan, PARA PIHAK menyelesaikannya secara musyawarah untuk mufakat.',
                'Jika musyawarah tidak tercapai dalam 30 (tiga puluh) hari, PARA PIHAK dapat menempuh mediasi melalui Dinas Koperasi setempat/lembaga mediasi yang disepakati atau menyelesaikan melalui Pengadilan Negeri Kota/Kabupaten Bekasi',
                'Jika mediasi tidak berhasil, PARA PIHAK memilih domisili hukum di Kepaniteraan Pengadilan Negeri Bekasi',
            ]),

            ...$this->article(14, 'KETENTUAN PENUTUP', [
                'Perubahan perjanjian ini hanya sah jika dibuat tertulis dan ditandatangani Para Pihak.',
                'Pihak Kedua menyatakan telah membaca, memahami, dan menyetujui seluruh isi perjanjian ini tanpa paksaan dari pihak mana pun, serta telah menerima salinan perjanjian ini.',
                'Perjanjian ini dibuat dalam rangkap 2 (dua) bermaterai cukup, masing-masing mempunyai kekuatan hukum yang sama dan mengikat Para Pihak. Perjanjian ini mulai berlaku sejak tanggal ditandatangani oleh Para Pihak dan berakhir sesuai dengan jangka waktu sebagaimana dimaksud dalam Pasal 3 Perjanjian ini.',
            ]),

            ['type' => 'spacer', 'lines' => 1],
            $this->signatures([
                ['align' => 'left', 'top' => ['PIHAK PERTAMA'], 'name' => '({ketua_nama})'],
                ['align' => 'right', 'top' => ['PIHAK KEDUA'], 'name' => '({nama})'],
            ]),
        ];

        if ($hasConsent) {
            $blocks[] = $this->signatures([['align' => 'center', 'top' => ['MENGETAHUI/MENYETUJUI', '{penyetuju_hubungan}'], 'name' => '({penyetuju_nama})']]);
        }

        return $blocks;
    }

    /**
     * Halaman jual beli kendaraan (huruf 11 supaya muat satu halaman).
     *
     * @return list<array<string, mixed>>
     */
    private function saleBlocks(): array
    {
        $size = 11;

        return [
            $this->centered('__SURAT PERJANJIAN JUAL BELI KENDARAAN BERMOTOR__', after: 12, size: 13),
            $this->paragraph('Telah disepakati dan ditandatangani Perjanjian Jual Beli 1 Unit kendaraan bermotor (selanjutnya disebut “Perjanjian”) oleh dan antara para pihak sebagai berikut :', size: $size),
            $this->fields([
                ['I.', 'Nama', '{ketua_nama}'],
                ['', 'Jabatan', 'KETUA KOPERASI SIMPAN PINJAM SEJAHTERA ABADI'],
                ['', 'Alamat', '{ketua_alamat_1}'],
                ['', '', '{ketua_alamat_2}'],
            ], left: 0.6, markerWidth: 0.9, labelWidth: 4.2, size: $size),
            $this->paragraph('Selanjutnya disebut sebagai “PEMBELI”', left: 1.5, after: 6, size: $size),
            $this->fields([
                ['II.', 'Nama', '{nama}'],
                ['', 'Nomor KTP', '{nik}'],
                ['', 'Tempat/Tgl. Lahir', '{ttl}'],
                ['', 'Pekerjaan', '{pekerjaan}'],
                ['', 'Alamat', '{alamat_1}'],
                ['', '', '{alamat_2}'],
            ], left: 0.6, markerWidth: 0.9, labelWidth: 4.2, size: $size),
            $this->paragraph('Selanjutnya disebut sebagai “PENJUAL”', left: 1.5, after: 6, size: $size),
            $this->paragraph('PENJUAL dan PEMBELI secara Bersama – sama disebut sebagai “PARA PIHAK”, dengan ini sepakat untuk mengadakan Jual-Beli 1 Unit Kendaraan Bermotor dengan syarat dan ketentuan sebagai berikut :', size: $size),
            $this->item('1.', 'Bahwa PARA PIHAK dengan ini sepakat untuk mengadakan jual beli atas 1 unit kendaraan Bermotor dengan data kendaraan sebagai berikut :', after: 0, size: $size),
            $this->vehicle($size),
            $this->item('2.', 'PARA PIHAK menyepakati jual beli 1 unit kendaraan Bermotor tersebut seharga **Rp.{harga_jual},- ({harga_jual_terbilang} rupiah)** dan dibayarkan oleh Pembeli kepada Penjual **secara tunai dalam {tenor_terbilang} kali pembayaran** pada saat ditandatanganinya Perjanjian ini. Para Pihak akan membuat kwitansi pembayaran Harga Jual Beli tersebut dan menjadi satu kesatuan dengan Perjanjian ini;', size: $size),
            $this->item('3.', 'Pada saat yang bersamaan dengan dilakukannya penandatanganan Perjanjian ini, Para Pihak juga langsung melakukan serah terima atas 1 Unit Kendaraan Bermotor beserta dokumen kendaraan berupa BPKB dan STNK, perjanjian ini sekaligus menjadi berita acara serah terima kendaraan bermotor', size: $size),
            $this->item('4.', 'Setelah ditandatanganinya perjanjian ini, maka kepemilikan atas 1 unit kendaraan bermotor tersebut , selanjutnya telah beralih sepenuhnya dari PENJUAL kepada PEMBELI.', size: $size),
            $this->item('5.', 'Demikian dengan maksud untuk terikat oleh hukum, setelah dibaca, dimengerti, dan sepakati isinya, Perjanjian ini ditanda tangani oleh PARA PIHAK, serta dibuat dalam keadaan sehat jasmani dan Rohani, tanpa adanya tekanan dari pihak manapun', size: $size),
            $this->paragraph('{tempat}, {tanggal}', left: 1.2, align: 'left', before: 4, after: 0, size: $size),
            $this->signatures([
                ['align' => 'center', 'top' => ['PEMBELI,'], 'name' => '({ketua_nama})'],
                ['align' => 'center', 'top' => ['PENJUAL,'], 'name' => '({nama})'],
            ]),
        ];
    }

    /**
     * Surat permohonan peminjaman kendaraan dari anggota kepada ketua.
     *
     * @return list<array<string, mixed>>
     */
    private function requestBlocks(): array
    {
        $line = fn (string $text, float $after = 0) => $this->paragraph($text, align: 'left', after: $after);

        return [
            $line('{tempat}, {tanggal}'),
            $line('Kepada Yth. Bapak {ketua_nama}'),
            $line('Ketua Koperasi Simpan Pinjam'),
            $line('Sejahtera Abadi'),
            $line('Di Tempat', 18),
            $line('Dengan Hormat,', 12),
            $this->paragraph('Bersama surat ini, saya mengajukan permohonan peminjaman 1 (satu) unit {jenis_kendaraan} {kendaraan} Tahun {tahun} milik KSP Sejahtera Abadi pada hari {hari}, tanggal {tanggal} Sampai dengan {selesai} dengan spesifikasi kendaraan sebagai berikut:', after: 6),
            $this->vehicle(),
            $this->paragraph('Pinjaman kendaraan tersebut saya gunakan untuk keperluan operasional sehari-hari.', before: 6, after: 8),
            $this->paragraph('Saya bertanggungjawab sepenuhnya atas segala resiko akibat penggunaan kendaraan tersebut dan saya bersedia mengganti apabila kendaraan tersebut hilang atau rusak. Apabila Koperasi Simpan Pinjam Sejahtera Abadi meminta kendaraan tersebut sewaktu-waktu. saya bersedia mengembalikan.', after: 8),
            $this->paragraph('Demikian surat permohonan ini saya sampaikan, atas perhatiannya saya ucapkan terimakasih.', after: 12),
            $this->signatures([
                ['align' => 'center', 'top' => [''], 'name' => ''],
                ['align' => 'center', 'top' => ['Hormat saya'], 'name' => '({nama})'],
            ], gap: 5),
        ];
    }

    /**
     * Lampiran I: tanggal dan jumlah setiap angsuran, dengan kolom paraf untuk kasir.
     *
     * @return list<array<string, mixed>>
     */
    private function scheduleBlocks(): array
    {
        $calc = $this->calculation();
        $rows = [];

        for ($number = 1; $number <= $calc['tenor'] && $calc['start']; $number++) {
            $rows[] = [(string) $number, $calc['start']->copy()->addMonthsNoOverflow($number - 1)->locale('id')->translatedFormat('d F Y'), Format::money($calc['installment']), '', ''];
        }

        if ($rows !== []) {
            $rows[] = ['', 'JUMLAH', Format::money($calc['installment'] * $calc['tenor']), '', ''];
        }

        return [
            $this->centered('LAMPIRAN I'),
            $this->centered('JADWAL ANGSURAN', after: 12),
            $this->fields([
                ['', 'Nomor Perjanjian', '{nomor}'],
                ['', 'Nama Peminjam', '{nama}'],
                ['', 'Jumlah Pinjaman', 'Rp. {jumlah},-'],
                ['', 'Jangka Waktu', '{tenor} bulan ({mulai} s/d {selesai})'],
                ['', 'Angsuran per Bulan', 'Rp. {angsuran},-'],
                ['', 'Batas Pembayaran', 'setiap tanggal {batas_bayar}'],
            ], labelWidth: 4.2),
            ['type' => 'spacer', 'lines' => 1],
            [
                'type' => 'table',
                'headers' => ['Ke', 'Tanggal Angsuran', 'Jumlah Angsuran (Rp)', 'Tanggal Bayar', 'Paraf'],
                'widths' => [1.2, 4.4, 4.2, 3.8, 2.6],
                'align' => ['center', 'left', 'right', 'left', 'left'],
                'rows' => $rows ?: [['', 'Isi jumlah pinjaman, lama angsuran, dan mulai angsur', '', '', '']],
            ],
            ['type' => 'spacer', 'lines' => 1],
            $this->signatures([
                ['align' => 'center', 'top' => ['PIHAK PERTAMA'], 'name' => '({ketua_nama})'],
                ['align' => 'center', 'top' => ['PIHAK KEDUA'], 'name' => '({nama})'],
            ]),
        ];
    }

    /**
     * Formulir pendaftaran anggota, untuk peminjam yang baru bergabung.
     *
     * @return list<array<string, mixed>>
     */
    private function registrationBlocks(): array
    {
        $size = 11;
        $choices = function (array $options, ?string $selected) {
            return collect($options)->map(fn (string $label, string $key) => ($key === $selected ? '[X] ' : '[  ] ').$label)->implode('   ');
        };
        $section = fn (string $title) => $this->paragraph('**'.$title.'**', align: 'left', before: 8, after: 2, keepNext: true, size: $size);
        $list = fn (array $rows) => $this->fields(
            collect($rows)->map(fn (array $row, int $index) => [($index + 1).'.', $row[0], $row[1]])->all(),
            left: 0.4, markerWidth: 0.6, labelWidth: 4.6, size: $size,
        );

        return [
            $this->centered('FORMULIR PENDAFTARAN ANGGOTA', bold: false, after: 0),
            $this->centered('KOPERASI SIMPAN PINJAM “SEJAHTERA ABADI”', bold: false, after: 12),
            $section('A. Data Pribadi'),
            $list([
                ['Nama Lengkap', '{nama}'],
                ['NIK/KTP', '{nik}'],
                ['Tempat, Tanggal Lahir', '{ttl}'],
                ['Jenis Kelamin', $choices(['L' => 'Laki-laki', 'P' => 'Perempuan'], $this->values['jenis_kelamin'] ?? null)],
                ['Alamat KTP', '{alamat_ktp}'],
                ['Alamat Domisili', '{alamat_domisili}'],
                ['No. HP/WA', '{telepon}'],
                ['Email', '{email}'],
                ['Status Pernikahan', $choices(self::MARITAL_STATUSES, $this->values['status_kawin'] ?? null)],
            ]),
            $section('B. Data Pekerjaan & Ekonomi'),
            $list([
                ['Pekerjaan', '{pekerjaan}'],
                ['Nama Instansi/Usaha', '{instansi}'],
                ['Penghasilan per Bulan', '{penghasilan}'],
                ['Nama Ahli Waris', '**{ahli_waris}**'],
                ['Hubungan Ahli Waris', '{hubungan_ahli_waris}'],
            ]),
            $section('C. Keanggotaan'),
            $list([
                ['Simpanan Pokok', '{simpanan_pokok}'],
                ['Simpanan Wajib', '{simpanan_wajib} bulan'],
                ['Tujuan Bergabung', $choices(self::PURPOSES_TO_JOIN, $this->values['tujuan_bergabung'] ?? null)],
            ]),
            $section('D. Pernyataan'),
            $this->paragraph('**Saya menyatakan:**', left: 0.4, align: 'left', after: 2, size: $size),
            $this->item('1.', 'Bersedia mematuhi Anggaran Dasar dan Anggaran Rumah Tangga KSP Sejahtera Abadi. Data yang saya isi benar. Jika tidak benar, saya bersedia dikenai sanksi. Bersedia mengikuti RAT dan kegiatan koperasi.', left: 1.4, markerAt: 0.8, size: $size),
            $this->item('2.', 'Data yang saya berikan adalah benar. Jika terdapat ketidaksesuaian, saya bersedia menerima sanksi sesuai ketentuan koperasi.', left: 1.4, markerAt: 0.8, size: $size),
            $this->paragraph('Tempat, Tanggal : {tempat}, {tanggal}', align: 'left', before: 12, after: 0, size: $size),
            $this->signatures([
                ['align' => 'left', 'top' => ['Tanda Tangan Pemohon'], 'name' => '({nama})'],
                ['align' => 'right', 'top' => ['Tanda Tangan Petugas'], 'name' => '(..............................)'],
            ]),
            $this->paragraph('Lampiran: Fotokopi KTP, KK, Slip Gaji/SK Usaha, Dokumen Jaminan jika ada', align: 'left', size: $size),
        ];
    }

    /**
     * Identitas kendaraan berpoin, dipakai di PK, jual beli, dan surat permohonan.
     *
     * @return array<string, mixed>
     */
    private function vehicle(?float $size = null): array
    {
        return $this->fields([
            ['•', 'Merk/Type', '{merk_type}'],
            ['•', 'Model/Jenis', '{model_jenis}'],
            ['•', 'Tahun', '{tahun}'],
            ['•', 'Warna', '{warna}'],
            ['•', 'No. Rangka', '{no_rangka}'],
            ['•', 'No. Mesin', '{no_mesin}'],
            ['•', 'No. Polisi', '{no_polisi}'],
            ['•', 'Atas Nama', '{atas_nama_bpkb}'],
        ], left: 4.6, markerWidth: 0.5, labelWidth: 3.2, size: $size);
    }

    /**
     * Judul pasal lalu ayat-ayatnya.
     *
     * @param  list<string|array<int|string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function article(int $number, string $title, array $items): array
    {
        return [$this->heading($number, $title), ...$this->numbered($items)];
    }

    /**
     * Ayat bernomor. Ayat berbentuk array: [kalimat, keterangan di bawahnya..., 'sub' => [a., b., ...]].
     *
     * @param  list<string|array<int|string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function numbered(array $items): array
    {
        $blocks = [];

        foreach ($items as $index => $item) {
            $lines = is_array($item) ? array_values(array_filter($item, 'is_int', ARRAY_FILTER_USE_KEY)) : [$item];
            $sub = is_array($item) ? ($item['sub'] ?? []) : [];

            $blocks[] = $this->item(($index + 1).'.', array_shift($lines), after: $lines || $sub ? 0 : 3);

            foreach ($lines as $line) {
                $blocks[] = $this->paragraph($line, left: 0.6, after: $sub ? 0 : 3);
            }

            foreach (array_values($sub) as $subIndex => $subItem) {
                $blocks[] = $this->item(chr(97 + $subIndex).'.', $subItem, left: 1.2, markerAt: 0.6, after: $subIndex === count($sub) - 1 ? 3 : 0);
            }
        }

        return $blocks;
    }

    /**
     * @return array<string, mixed>
     */
    private function heading(int $number, string $title): array
    {
        return $this->paragraph("**Pasal {$number}**\n**{$title}**", align: 'center', before: 8, after: 2, keepNext: true);
    }

    /**
     * @return array<string, mixed>
     */
    private function centered(string $text, float $after = 0, ?float $size = 13, bool $bold = true): array
    {
        return $this->paragraph($bold ? '**'.$text.'**' : $text, align: 'center', after: $after, keepNext: true, size: $size);
    }

    /**
     * @return array<string, mixed>
     */
    private function paragraph(string $text, float $left = 0, string $align = 'both', float $before = 0, float $after = 3, bool $keepNext = false, ?float $size = null): array
    {
        return ['type' => 'paragraph', 'text' => $text, 'left' => $left, 'align' => $align, 'before' => $before, 'after' => $after, 'keepNext' => $keepNext, 'size' => $size];
    }

    /**
     * Paragraf dengan nomor/poin menggantung: nomor di markerAt, teks mulai di left (cm).
     *
     * @return array<string, mixed>
     */
    private function item(string $marker, string $text, float $left = 0.6, float $markerAt = 0, float $after = 3, ?float $size = null): array
    {
        return ['marker' => $marker, 'markerAt' => $markerAt] + $this->paragraph($text, left: $left, after: $after, size: $size);
    }

    /**
     * @param  list<array{string, string, string}>  $rows  [nomor, label, isi]
     * @return array<string, mixed>
     */
    private function fields(array $rows, float $left = 0, float $markerWidth = 0, float $labelWidth = 4.6, ?float $size = null): array
    {
        return [
            'type' => 'fields',
            'left' => $left,
            'markerWidth' => $markerWidth,
            'labelWidth' => $labelWidth,
            'size' => $size,
            'rows' => array_map(fn (array $row) => ['marker' => $row[0], 'label' => $row[1], 'value' => $row[2]], $rows),
        ];
    }

    /**
     * @param  list<array{align: string, top: list<string>, name: string}>  $columns
     * @return array<string, mixed>
     */
    private function signatures(array $columns, int $gap = 4): array
    {
        return ['type' => 'signatures', 'columns' => $columns, 'gap' => $gap];
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  array<string, string>  $fields
     * @return array<string, mixed>
     */
    private function resolve(array $block, array $fields): array
    {
        $runs = fn (string $text) => static::runs($text, $fields);

        return match ($block['type']) {
            'paragraph' => ['runs' => $runs($block['text'])] + $block,
            'fields' => ['rows' => array_map(fn (array $row) => ['marker' => $row['marker'], 'label' => $runs($row['label']), 'value' => $runs($row['value'])], $block['rows'])] + $block,
            'signatures' => ['columns' => array_map(fn (array $column) => [
                'align' => $column['align'],
                'top' => array_map($runs, $column['top']),
                'name' => $runs($column['name']),
            ], $block['columns'])] + $block,
            default => $block,
        };
    }

    private function date(string $key): ?Carbon
    {
        try {
            return filled($this->values[$key] ?? null) ? Carbon::parse($this->values[$key]) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * 0.2 -> "nol koma dua", 1.5 -> "satu koma lima".
     */
    private static function percentInWords(float $value): string
    {
        [$whole, $fraction] = array_pad(explode(',', Format::percent($value)), 2, '');
        $digits = array_map(fn (string $digit) => Format::inWords((int) $digit), str_split($fraction));

        return trim(Format::inWords((int) $whole).($fraction === '' ? '' : ' koma '.implode(' ', $digits)));
    }
}
