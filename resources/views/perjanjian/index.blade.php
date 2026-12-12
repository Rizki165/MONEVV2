@extends('layouts.app')

@section('title', 'Surat Perjanjian (PK)')

@php
    use App\Support\Format;
    use App\Support\LoanAgreement;

    $same = fn (array $items) => array_combine($items, $items);
@endphp

@section('content')
<div class="space-y-6">
    <x-page-header title="Surat Perjanjian Pinjaman (PK)" description="Pilih anggota atau pinjaman, periksa isiannya, lalu unduh sebagai Word atau cetak.">
        <button type="submit" form="form-pk" formaction="{{ route('perjanjian.cetak') }}" formtarget="_blank" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Cetak / PDF</button>
        <button type="submit" form="form-pk" class="btn btn-primary"><x-icon name="download" class="size-4" /> Unduh Word (.docx)</button>
    </x-page-header>

    {{-- Sumber data: anggota lalu salah satu pinjamannya --}}
    <div class="card grid items-start gap-5 p-5 lg:grid-cols-[minmax(0,24rem)_minmax(0,1fr)]">
        <div @anggota-dipilih="window.location = @js(route('perjanjian.index')) + '?anggota=' + encodeURIComponent($event.detail.ktp)">
            <x-member-picker :member="$member" />
        </div>

        <div>
            @if ($member)
            <span class="field-label">Pinjaman {{ $member->NmAnggota }}</span>
            <div class="flex flex-wrap gap-2">
                @forelse ($memberLoans as $item)
                <a href="{{ route('perjanjian.index', ['pinjaman' => $item->NoPinjam]) }}" @class([
                    'rounded-lg border px-3 py-2 text-sm transition',
                    'border-brand-500 bg-brand-50 text-brand-800' => $loan?->NoPinjam === $item->NoPinjam,
                    'border-slate-200 text-slate-700 hover:border-brand-300 hover:bg-brand-50/50' => $loan?->NoPinjam !== $item->NoPinjam,
                ])>
                    <strong>{{ $item->NoPinjam }}</strong> &middot; {{ Format::date($item->TglPinjam) }} &middot; Rp {{ Format::money($item->JmlPinjaman) }}
                    @if ($item->SisaP <= 0) <span class="text-xs text-slate-400">(lunas)</span> @endif
                </a>
                @empty
                <p class="py-2 text-sm text-slate-500">Belum ada pinjaman tercatat. Isian pinjaman diisi manual di bawah.</p>
                @endforelse

                @if ($loan)
                <a href="{{ route('perjanjian.index', ['anggota' => $member->NoKTP]) }}" class="px-2 py-2 text-sm font-semibold text-brand-700 hover:underline">Tanpa data pinjaman</a>
                @endif
            </div>
            @else
            <span class="field-label">Atau pilih pinjaman terbaru</span>
            <div class="flex flex-wrap gap-2">
                @forelse ($recentLoans as $item)
                <a href="{{ route('perjanjian.index', ['pinjaman' => $item->NoPinjam]) }}" class="rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-700 transition hover:border-brand-300 hover:bg-brand-50/50">
                    <strong>{{ $item->NmPeminjam }}</strong> &middot; {{ $item->NoPinjam }} &middot; Rp {{ Format::money($item->JmlPinjaman) }}
                </a>
                @empty
                <p class="py-2 text-sm text-slate-500">Belum ada pinjaman. Semua isian bisa diketik manual.</p>
                @endforelse
            </div>
            @endif
        </div>
    </div>

    <form
        id="form-pk"
        method="POST"
        action="{{ route('perjanjian.unduh') }}"
        x-data="{
            relation: @js($values['penyetuju_hubungan']),
            disbursement: @js($values['pencairan']),
            attachments: @js($values['lampiran']),
            marked: true,
            loading: false,
            scale: 1,
            timer: null,
            request: null,
            init() {
                new ResizeObserver(() => this.scale = Math.min(1, (this.$refs.frame.clientWidth - 32) / 794)).observe(this.$refs.frame);
            },
            refresh() {
                clearTimeout(this.timer);
                this.timer = setTimeout(() => this.load(), 350);
            },
            async load() {
                this.request?.abort();
                this.request = new AbortController();
                this.loading = true;

                try {
                    const response = await fetch(@js(route('perjanjian.pratinjau')), { method: 'POST', body: new FormData(this.$root), headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: this.request.signal });

                    if (response.ok) this.$refs.preview.innerHTML = await response.text();
                    this.loading = false;
                } catch (error) {
                    if (error.name !== 'AbortError') this.loading = false;
                }
            },
            copyAddress() {
                for (const line of [1, 2]) {
                    this.$root.querySelector(`[name=penyetuju_alamat_${line}]`).value = this.$root.querySelector(`[name=alamat_${line}]`).value;
                }
                this.refresh();
            },
        }"
        @input="refresh()"
        @change="refresh()"
        class="grid items-start gap-6 xl:grid-cols-[minmax(0,30rem)_minmax(0,1fr)]">
        @csrf

        <div class="space-y-4">
            <x-disclosure title="Perjanjian" hint="Nomor PK dan tanggal tanda tangan" open>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field label="Nomor PK" name="nomor" :value="$values['nomor']" placeholder="00001/PK/KSA/RFS/01/01/2027" class="sm:col-span-2" />
                    <x-field label="Tanggal Perjanjian" name="tanggal" type="date" :value="$values['tanggal']" />
                    <x-field label="Tempat" name="tempat" :value="$values['tempat']" />
                </div>
            </x-disclosure>

            <x-disclosure title="Peminjam (Pihak Kedua)" :hint="$member ? 'Diambil dari data anggota ' . $member->NoAnggota : 'Pilih anggota di atas supaya terisi otomatis'" open>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field label="Nama" name="nama" :value="$values['nama']" class="sm:col-span-2" />
                    <x-field label="Nomor Anggota" name="no_anggota" :value="$values['no_anggota']" />
                    <x-field label="Nomor KTP" name="nik" :value="$values['nik']" inputmode="numeric" />
                    <x-field label="Tempat Lahir" name="tempat_lahir" :value="$values['tempat_lahir']" />
                    <x-field label="Tanggal Lahir" name="tanggal_lahir" type="date" :value="$values['tanggal_lahir']" />
                    <x-field label="Pekerjaan" name="pekerjaan" :value="$values['pekerjaan']" />
                    <x-field label="Jenis Kelamin" name="jenis_kelamin" :value="$values['jenis_kelamin']" :options="['L' => 'Laki-laki', 'P' => 'Perempuan']" />
                    <x-field label="Alamat KTP (baris 1)" name="alamat_1" :value="$values['alamat_1']" class="sm:col-span-2" />
                    <x-field label="Alamat KTP (baris 2)" name="alamat_2" :value="$values['alamat_2']" placeholder="Kel. ... Kec. ..." class="sm:col-span-2" />
                </div>
            </x-disclosure>

            <x-disclosure title="Persetujuan Keluarga" hint="Suami/istri atau keluarga yang ikut menandatangani" open>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field label="Disetujui oleh" name="penyetuju_hubungan" x-model="relation" :value="$values['penyetuju_hubungan']" :options="$same(LoanAgreement::RELATIONS)" placeholder="Tanpa persetujuan keluarga" class="sm:col-span-2" />
                    <template x-if="relation">
                        <div class="grid gap-4 sm:col-span-2 sm:grid-cols-2">
                            <x-field label="Nama" name="penyetuju_nama" :value="$values['penyetuju_nama']" class="sm:col-span-2" />
                            <x-field label="Nomor KTP" name="penyetuju_nik" :value="$values['penyetuju_nik']" inputmode="numeric" />
                            <x-field label="Pekerjaan" name="penyetuju_pekerjaan" :value="$values['penyetuju_pekerjaan']" />
                            <x-field label="Tempat Lahir" name="penyetuju_tempat_lahir" :value="$values['penyetuju_tempat_lahir']" />
                            <x-field label="Tanggal Lahir" name="penyetuju_tanggal_lahir" type="date" :value="$values['penyetuju_tanggal_lahir']" />
                            <x-field label="Alamat (baris 1)" name="penyetuju_alamat_1" :value="$values['penyetuju_alamat_1']" class="sm:col-span-2" />
                            <x-field label="Alamat (baris 2)" name="penyetuju_alamat_2" :value="$values['penyetuju_alamat_2']" class="sm:col-span-2" />
                            <button type="button" @click="copyAddress()" class="justify-self-start text-sm font-semibold text-brand-700 hover:underline sm:col-span-2">Samakan dengan alamat peminjam</button>
                        </div>
                    </template>
                </div>
            </x-disclosure>

            <x-disclosure title="Pinjaman & Angsuran" :hint="$loan ? 'Diambil dari pinjaman ' . $loan->NoPinjam : 'Isi sesuai pinjaman yang disetujui'" open>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field label="Jumlah Pinjaman" name="jumlah" type="money" :value="$values['jumlah']" />
                    <x-field label="Dipakai untuk" name="tujuan" :value="$values['tujuan']" placeholder="Modal Usaha / Konsumtif" />
                    <x-field label="Jasa per Bulan (%)" name="bunga" type="number" step="any" min="0" :value="$values['bunga']" />
                    <x-field label="Lama Angsuran (bulan)" name="tenor" type="number" min="1" :value="$values['tenor']" />
                    <x-field label="Angsuran Pertama" name="mulai" type="date" :value="$values['mulai']" />
                    <x-field label="Batas Bayar Tiap Tanggal" name="batas_bayar" type="number" min="1" max="31" :value="$values['batas_bayar']" />
                    <x-field label="Biaya Admin (%)" name="admin_persen" type="number" step="any" min="0" :value="$values['admin_persen']" />
                    <x-field label="Biaya Survey (%)" name="survey_persen" type="number" step="any" min="0" :value="$values['survey_persen']" />
                    <x-field label="Simpanan Wajib per Bulan" name="simpanan_wajib" type="money" :value="$values['simpanan_wajib']" hint="Ikut ditambahkan ke angsuran" />
                    <x-field label="Denda per Hari (%)" name="denda_persen" type="number" step="any" min="0" :value="$values['denda_persen']" />
                </div>

                <div class="mt-5 rounded-xl bg-slate-50 p-4">
                    <p class="text-xs text-slate-500">Dihitung otomatis seperti Simulasi Pinjaman: pokok dibulatkan ke atas, ditambah jasa dan simpanan wajib. Isi di bawah hanya kalau angkanya berbeda.</p>
                    <div class="mt-3 grid gap-4 sm:grid-cols-3">
                        <x-field label="Angsuran per Bulan" name="angsuran" type="money" :value="$values['angsuran']" placeholder="Otomatis" />
                        <x-field label="Denda per Hari" name="denda_harian" type="money" :value="$values['denda_harian']" placeholder="Otomatis" />
                        <x-field label="Harga Jual Beli" name="harga_jual" type="money" :value="$values['harga_jual']" placeholder="Otomatis" />
                    </div>
                </div>
            </x-disclosure>

            <x-disclosure title="Cara Pencairan" hint="Tunai atau transfer ke rekening peminjam" open>
                <div class="grid grid-cols-2 gap-1 rounded-xl border border-slate-200 bg-slate-50 p-1 text-sm font-semibold">
                    @foreach (['tunai' => 'Tunai (Cash)', 'transfer' => 'Transfer'] as $option => $label)
                    <label class="cursor-pointer rounded-lg px-4 py-2 text-center transition" :class="disbursement === @js($option) ? 'bg-white text-brand-700 shadow-sm' : 'text-slate-500 hover:text-slate-700'">
                        <input type="radio" name="pencairan" value="{{ $option }}" x-model="disbursement" class="sr-only">
                        {{ $label }}
                    </label>
                    @endforeach
                </div>
                <div x-show="disbursement === 'transfer'" x-cloak class="mt-4 grid gap-4 sm:grid-cols-2">
                    <x-field label="Nama Bank" name="bank" :value="$values['bank']" placeholder="BRI" />
                    <x-field label="Nomor Rekening" name="no_rekening" :value="$values['no_rekening']" inputmode="numeric" />
                    <x-field label="Atas Nama" name="atas_nama_rekening" :value="$values['atas_nama_rekening']" class="sm:col-span-2" />
                </div>
            </x-disclosure>

            <x-disclosure title="Jaminan Kendaraan (BPKB)" hint="Dicetak di Pasal 10, jual beli, dan surat permohonan" open>
                @if (filled($loan?->Jaminan))
                <p class="mb-4 rounded-lg bg-brand-50 px-3 py-2 text-sm text-brand-800">Tercatat di pinjaman: <strong>{{ $loan->Jaminan }}</strong></p>
                @endif
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field label="Jenis" name="jenis_kendaraan" :value="$values['jenis_kendaraan']" :options="['Motor' => 'Motor', 'Mobil' => 'Mobil']" />
                    <x-field label="Nama Kendaraan" name="kendaraan" :value="$values['kendaraan']" placeholder="Yamaha Aerox" />
                    <x-field label="Merk/Type" name="merk_type" :value="$values['merk_type']" placeholder="YAMAHA AEROX" />
                    <x-field label="Model/Jenis" name="model_jenis" :value="$values['model_jenis']" placeholder="B65/SEPEDA MOTOR" />
                    <x-field label="Tahun" name="tahun" :value="$values['tahun']" inputmode="numeric" />
                    <x-field label="Warna" name="warna" :value="$values['warna']" />
                    <x-field label="No. Rangka" name="no_rangka" :value="$values['no_rangka']" />
                    <x-field label="No. Mesin" name="no_mesin" :value="$values['no_mesin']" />
                    <x-field label="No. Polisi" name="no_polisi" :value="$values['no_polisi']" placeholder="B 1234 ABC" />
                    <x-field label="Atas Nama BPKB" name="atas_nama_bpkb" :value="$values['atas_nama_bpkb']" />
                </div>
            </x-disclosure>

            <x-disclosure title="Lampiran" hint="Halaman tambahan setelah PK" open>
                <div class="space-y-2">
                    @foreach (LoanAgreement::ATTACHMENTS as $key => $label)
                    <label class="flex items-center gap-3 text-sm text-slate-700">
                        <input type="checkbox" name="lampiran[]" value="{{ $key }}" x-model="attachments" class="size-4 rounded border-slate-300 text-brand-700 focus:ring-brand-500">
                        {{ $label }}
                    </label>
                    @endforeach
                </div>
                <div x-show="attachments.includes('formulir')" x-cloak class="mt-5 grid gap-4 border-t border-slate-100 pt-5 sm:grid-cols-2">
                    <p class="text-xs font-semibold text-slate-500 sm:col-span-2">Isian formulir pendaftaran anggota</p>
                    <x-field label="No. HP/WA" name="telepon" :value="$values['telepon']" />
                    <x-field label="Email" name="email" type="email" :value="$values['email']" />
                    <x-field label="Alamat Domisili" name="alamat_domisili" :value="$values['alamat_domisili']" class="sm:col-span-2" />
                    <x-field label="Status Pernikahan" name="status_kawin" :value="$values['status_kawin']" :options="LoanAgreement::MARITAL_STATUSES" />
                    <x-field label="Nama Instansi/Usaha" name="instansi" :value="$values['instansi']" />
                    <x-field label="Penghasilan per Bulan" name="penghasilan" type="money" :value="$values['penghasilan']" />
                    <x-field label="Tujuan Bergabung" name="tujuan_bergabung" :value="$values['tujuan_bergabung']" :options="LoanAgreement::PURPOSES_TO_JOIN" />
                    <x-field label="Nama Ahli Waris" name="ahli_waris" :value="$values['ahli_waris']" />
                    <x-field label="Hubungan Ahli Waris" name="hubungan_ahli_waris" :value="$values['hubungan_ahli_waris']" placeholder="Istri" />
                    <x-field label="Simpanan Pokok" name="simpanan_pokok" type="money" :value="$values['simpanan_pokok']" />
                </div>
            </x-disclosure>

            <x-disclosure title="Pihak Pertama (Ketua)" hint="Bawaan: {{ config('koperasi.ketua.nama') }}. Buka kalau penandatangan berbeda.">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field label="Nama" name="ketua_nama" :value="$values['ketua_nama']" />
                    <x-field label="NIK" name="ketua_nik" :value="$values['ketua_nik']" inputmode="numeric" />
                    <x-field label="Alamat (baris 1)" name="ketua_alamat_1" :value="$values['ketua_alamat_1']" class="sm:col-span-2" />
                    <x-field label="Alamat (baris 2)" name="ketua_alamat_2" :value="$values['ketua_alamat_2']" class="sm:col-span-2" />
                    <x-field label="Alamat (baris 3)" name="ketua_alamat_3" :value="$values['ketua_alamat_3']" class="sm:col-span-2" />
                </div>
            </x-disclosure>
        </div>

        <section class="card overflow-hidden xl:sticky xl:top-6" aria-label="Pratinjau dokumen">
            <div class="flex items-center justify-between gap-4 border-b border-slate-100 px-5 py-3">
                <span class="card-title">Pratinjau</span>
                <div class="flex items-center gap-4">
                    <span x-show="loading" x-cloak class="text-xs text-slate-400">Memperbarui...</span>
                    <label class="flex items-center gap-2 text-xs text-slate-600">
                        <input type="checkbox" x-model="marked" @change.stop class="size-4 rounded border-slate-300 text-brand-700 focus:ring-brand-500">
                        Tandai isian
                    </label>
                </div>
            </div>
            <div x-ref="frame" class="max-h-[calc(100vh-11rem)] overflow-y-auto bg-slate-100 p-4">
                <div x-ref="preview" :class="marked && 'pk-marked'" :style="`zoom: ${scale}`" class="pk-marked flex flex-col items-center gap-4">
                    @include('perjanjian.dokumen')
                </div>
            </div>
            <p class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">
                <span class="rounded bg-amber-100 px-1">Kuning</span> = isian dari form.
                <span class="rounded bg-rose-100 px-1 text-rose-700">Merah</span> = belum diisi, dicetak titik-titik untuk ditulis tangan.
                Pemisah halaman di Word bisa sedikit berbeda dari pratinjau.
            </p>
        </section>
    </form>
</div>
@endsection
