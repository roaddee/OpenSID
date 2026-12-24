<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 * Modul Surat TTE: alur surat ber-TTE lewat e-Surat kabupaten (pilot Desa Kekeran).
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */


namespace Modules\SuratTte\Services;

use App\Models\FormatSurat;
use App\Models\LogNotifikasiMandiri;
use App\Models\LogSurat;
use App\Models\PendudukMandiri;
use App\Models\PermohonanSurat;
use App\Models\PesanMandiri;
use App\Models\User;
use App\Models\Wilayah;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\SuratTte\Database\Seeders\ModulSeeder;
use Modules\SuratTte\Enums\Tahap;
use Modules\SuratTte\Exceptions\AlurSuratException;
use Modules\SuratTte\Models\SuratKadus;
use Modules\SuratTte\Models\SuratTte;
use Modules\SuratTte\Models\SuratTteFormat;
use Modules\SuratTte\Models\SuratTteLog;
use Modules\SuratTte\Notifications\PermohonanMenungguKadus;
use Modules\SuratTte\Services\Notifikasi\PesanSatima;
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Aturan transisi alur surat TTE. Dipakai halaman web dan (nanti) API, supaya aturan tahap dan
 * otorisasi per dusun hanya ditulis sekali.
 */
class AlurSurat
{
    public function __construct(private readonly AksesKadus $akses = new AksesKadus())
    {
    }

    /**
     * Permohonan warga baru (Layanan Mandiri, Anjungan, atau API) untuk format jalur e-Surat.
     */
    public function permohonanMasuk(PermohonanSurat $permohonan): ?SuratTte
    {
        $setelan = $this->setelanFormat($permohonan->id_surat);
        if (! $setelan instanceof SuratTteFormat || SuratTte::where('permohonan_id', $permohonan->id)->exists()) {
            return null;
        }

        [$wilayahId, $dusun] = $this->dusunPenentu($permohonan, $setelan);

        $tahap = $setelan->pakai_kadus ? Tahap::MENUNGGU_KADUS : Tahap::ANTREAN_ADMIN;

        $surat = DB::transaction(function () use ($permohonan, $wilayahId, $dusun, $tahap, $setelan): SuratTte {
            $surat = SuratTte::create([
                'jalur'           => SuratTte::ONLINE,
                'permohonan_id'   => $permohonan->id,
                'format_surat_id' => $permohonan->id_surat,
                'id_pend'         => $permohonan->id_pemohon,
                'wilayah_id'      => $wilayahId,
                'dusun'           => $dusun,
                'tahap'           => $tahap,
            ]);

            if ($setelan->pakai_kadus) {
                $this->bukaPutaran($surat, 1);
            }

            $this->catat($surat, 'ajukan', null, $tahap, null, null, $permohonan->id_pemohon);

            return $surat;
        });

        if ($tahap === Tahap::MENUNGGU_KADUS) {
            $this->beriTahuKadus($surat);
        } else {
            $this->beriTahuAdmin($surat);
        }

        return $surat;
    }

    /**
     * Warga mengajukan ulang setelah ditolak kadus (status permohonan 0 -> 1): putaran kadus baru.
     */
    public function ajukanUlang(PermohonanSurat $permohonan): ?SuratTte
    {
        $surat = SuratTte::where('permohonan_id', $permohonan->id)->first();
        if (! $surat instanceof SuratTte) {
            return $this->permohonanMasuk($permohonan);
        }

        if ($surat->tahap !== Tahap::DITOLAK_KADUS) {
            return $surat; // dikembalikan admin (bukan kadus): tetap di antrean admin
        }

        $setelan = $this->setelanFormat($permohonan->id_surat);
        if ($setelan instanceof SuratTteFormat) {
            // Dusun dihitung ulang: warga bisa saja memperbaiki isian dusun lokasi usaha.
            [$surat->wilayah_id, $surat->dusun] = $this->dusunPenentu($permohonan, $setelan);
        }

        DB::transaction(function () use ($surat, $permohonan): void {
            $putaran = (int) $surat->putaranKadus()->max('putaran') + 1;
            $this->pindah($surat, Tahap::MENUNGGU_KADUS);
            $this->bukaPutaran($surat, $putaran);
            $this->catat($surat, 'ajukan_ulang', Tahap::DITOLAK_KADUS, Tahap::MENUNGGU_KADUS, 'Putaran ' . $putaran, null, $permohonan->id_pemohon);
        });

        $this->beriTahuKadus($surat);

        return $surat;
    }

    /**
     * Permohonan dibatalkan warga atau admin lewat jalur bawaan.
     */
    public function permohonanDibatalkan(PermohonanSurat $permohonan): void
    {
        $surat = SuratTte::where('permohonan_id', $permohonan->id)->first();
        if (! $surat instanceof SuratTte || $surat->tahap->berTte() || $surat->tahap === Tahap::DIBATALKAN) {
            return;
        }

        $dari = $surat->tahap;
        $this->pindah($surat, Tahap::DIBATALKAN);
        SuratKadus::where(['surat_tte_id' => $surat->id, 'status' => SuratKadus::MENUNGGU])->delete();
        $this->catat($surat, 'batal_permohonan', $dari, Tahap::DIBATALKAN, null, auth('admin')->id(), auth('admin')->check() ? null : $permohonan->id_pemohon);
    }

    /**
     * Kadus (atau admin atas nama kadus) menyetujui; nomor dan tanggal pengantar wajib.
     *
     * @return string|null peringatan (mis. nomor pengantar ganda), null bila tidak ada
     */
    public function setujui(SuratTte $surat, User $user, string $nomorPengantar, string $tanggalPengantar): ?string
    {
        [$atasNama, $putaran] = $this->siapPutus($surat, $user);

        $nomorPengantar = trim(strip_tags($nomorPengantar));
        if ($nomorPengantar === '' || mb_strlen($nomorPengantar) > 100) {
            throw new AlurSuratException('Nomor surat pengantar wajib diisi (maksimal 100 karakter).');
        }

        $tanggal = $this->tanggal($tanggalPengantar);
        $ganda   = $this->pengantarGanda($surat, $nomorPengantar, $tanggal);

        DB::transaction(function () use ($surat, $user, $nomorPengantar, $tanggal, $atasNama, $putaran): void {
            $putaran->update([
                'status'            => SuratKadus::SETUJU,
                'nomor_pengantar'   => $nomorPengantar,
                'tanggal_pengantar' => $tanggal->toDateString(),
                'diputus_oleh'      => $user->id,
                'atas_nama_kadus'   => $atasNama,
                'diputus_pada'      => Carbon::now(),
            ]);

            $surat->fill([
                'nomor_pengantar'   => $nomorPengantar,
                'tanggal_pengantar' => $tanggal->toDateString(),
                'pengantar_diisi'   => SuratTte::PENGANTAR_KADUS,
            ]);
            $this->pindah($surat, Tahap::ANTREAN_ADMIN);

            // Isi kode isian [form_nomor_pengantar]/[form_tanggal_pengantar] supaya form periksa admin sudah terisi.
            $permohonan = $surat->permohonan()->first();
            if ($permohonan instanceof PermohonanSurat) {
                $isian                      = (array) $permohonan->isian_form;
                $isian['nomor_pengantar']   = $nomorPengantar;
                $isian['tanggal_pengantar'] = $tanggal->format('d-m-Y');
                $permohonan->isian_form     = $isian;
                $permohonan->saveQuietly();
            }

            $this->catat($surat, $atasNama ? 'setuju_atas_nama_kadus' : 'setuju_kadus', Tahap::MENUNGGU_KADUS, Tahap::ANTREAN_ADMIN, 'Pengantar ' . $nomorPengantar . ' tanggal ' . $tanggal->format('d-m-Y'), $user->id);
        });

        $this->beriTahuAdmin($surat);
        $this->beriTahuWargaDisetujui($surat);

        return $ganda ? "Nomor pengantar {$nomorPengantar} sudah dipakai surat lain di dusun {$surat->dusun} tahun {$tanggal->year}. Periksa kembali surat pengantar kertasnya." : null;
    }

    /**
     * Kadus (atau admin atas nama kadus) menolak; alasan wajib. Permohonan kembali ke warga (BELUM_LENGKAP).
     */
    public function tolak(SuratTte $surat, User $user, string $alasan): void
    {
        [$atasNama, $putaran] = $this->siapPutus($surat, $user);

        $alasan = trim(strip_tags($alasan));
        if ($alasan === '') {
            throw new AlurSuratException('Alasan penolakan wajib diisi.');
        }

        $permohonan = $surat->permohonan()->first();

        DB::transaction(function () use ($surat, $user, $alasan, $atasNama, $putaran, $permohonan): void {
            $putaran->update([
                'status'          => SuratKadus::TOLAK,
                'alasan'          => $alasan,
                'diputus_oleh'    => $user->id,
                'atas_nama_kadus' => $atasNama,
                'diputus_pada'    => Carbon::now(),
            ]);

            $this->pindah($surat, Tahap::DITOLAK_KADUS);

            if ($permohonan instanceof PermohonanSurat) {
                $permohonan->status = PermohonanSurat::BELUM_LENGKAP;
                $permohonan->alasan = $alasan;
                $permohonan->saveQuietly();
            }

            $this->catat($surat, $atasNama ? 'tolak_atas_nama_kadus' : 'tolak_kadus', Tahap::MENUNGGU_KADUS, Tahap::DITOLAK_KADUS, $alasan, $user->id);
        });

        if ($permohonan instanceof PermohonanSurat) {
            $this->beriTahuWargaDitolak($permohonan, $alasan);
        }
    }

    public function akses(): AksesKadus
    {
        return $this->akses;
    }

    /**
     * Setelan format bila format ini lewat e-Surat kabupaten.
     */
    public function setelanFormat(?int $formatSuratId): ?SuratTteFormat
    {
        if (! $formatSuratId) {
            return null;
        }

        return SuratTteFormat::aktif()->where('format_surat_id', $formatSuratId)->first();
    }

    /**
     * Dusun penentu kadus: isian form yang dipilih di setelan format (mis. Dusun Lokasi Usaha), atau
     * dusun domisili pemohon.
     *
     * @return array{0: int|null, 1: string|null} [id baris dusun di tweb_wil_clusterdesa, nama dusun]
     */
    public function dusunPenentu(PermohonanSurat $permohonan, SuratTteFormat $setelan): array
    {
        return $this->dusunDari($setelan, (array) $permohonan->isian_form, $permohonan->id_pemohon);
    }

    /**
     * Dusun penentu dari data isian (form admin atau permohonan) dan penduduk subjek.
     *
     * @param array<string, mixed> $isian
     *
     * @return array{0: int|null, 1: string|null}
     */
    public function dusunDari(SuratTteFormat $setelan, array $isian, ?int $idPend): array
    {
        $nama = null;

        if ($setelan->isian_dusun) {
            $nama = IsianFormat::nilai($isian, $setelan->isian_dusun, $this->namaIsian($setelan->format_surat_id, $setelan->isian_dusun));
        }

        if ($nama === null && $idPend) {
            // Tanpa global scope wilayah: pemohon bisa saja di luar dusun pengguna yang sedang login.
            $idCluster = DB::table('tweb_penduduk')->where('id', $idPend)->value('id_cluster');
            $nama      = $idCluster ? Wilayah::withoutGlobalScopes()->where('id', $idCluster)->value('dusun') : null;
        }

        if ($nama === null || $nama === '') {
            return [null, null];
        }

        $dusun = Wilayah::dusun()->where('dusun', $nama)->first();

        return [$dusun?->id, $dusun->dusun ?? $nama];
    }

    /**
     * Nama isian (mis. "Dusun Lokasi Usaha") dari kode isian (mis. "[form_dusun_lokasi_usaha]").
     */
    public function namaIsian(?int $formatSuratId, string $kode): ?string
    {
        $format = $formatSuratId ? FormatSurat::withoutGlobalScopes()->find($formatSuratId) : null;

        foreach ((array) ($format?->kode_isian ?? []) as $isian) {
            if (strtolower((string) ($isian->kode ?? '')) === strtolower($kode) && ! empty($isian->nama)) {
                return $isian->nama;
            }
        }

        return null;
    }

    /**
     * Alasan surat jalur e-Surat belum boleh dicetak final, atau null bila boleh.
     *
     * @param array<string, mixed> $cetak data surat di sesi (log_surat): memuat 'input', 'id' (konsep), 'id_format_surat'
     */
    public function periksaCetak(array $cetak): ?string
    {
        $input = (array) ($cetak['input'] ?? []);
        $nomor = trim(strip_tags((string) ($input['nomor'] ?? '')));

        if ($nomor === '') {
            return 'Nomor dari e-Surat kabupaten belum diisi. Tekan Kembali ke form surat, isi nomornya, lalu Lanjut dan Cetak PDF lagi.';
        }
        if (mb_strlen($nomor) > 100) {
            return 'Nomor e-Surat terlalu panjang (maksimal 100 karakter).';
        }

        $permohonanId = (int) ($input['satima_permohonan_id'] ?? 0) ?: null;
        $surat        = $permohonanId ? SuratTte::where('permohonan_id', $permohonanId)->first() : null;

        if ($surat instanceof SuratTte && ! in_array($surat->tahap, [Tahap::ANTREAN_ADMIN], true)) {
            return $surat->tahap === Tahap::SIAP_TTE || $surat->tahap === Tahap::DIKIRIM_TTE
                ? 'Permohonan ini sudah dicetak. Batalkan cetak dulu di menu Daftar Surat TTE bila ingin mencetak ulang.'
                : 'Permohonan ini tidak bisa dicetak (tahap: ' . $surat->tahap->label() . ').';
        }

        $dipakai = SuratTte::where('nomor', $nomor)
            ->whereNotIn('tahap', [Tahap::DIBATALKAN->value])
            ->when($surat instanceof SuratTte, static fn ($query) => $query->where('id', '!=', $surat->id))
            ->exists();
        if ($dipakai) {
            return "Nomor e-Surat {$nomor} sudah dipakai surat lain. Periksa kembali nomor dari e-Surat kabupaten.";
        }

        if (IsianFormat::nilai($input, IsianFormat::KODE_NOMOR_PENGANTAR, 'Nomor Pengantar') === null) {
            return 'Nomor surat pengantar kepala dusun wajib diisi.';
        }

        try {
            $this->tanggal((string) IsianFormat::nilai($input, IsianFormat::KODE_TANGGAL_PENGANTAR, 'Tanggal Pengantar'));
        } catch (AlurSuratException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /**
     * Surat jalur e-Surat selesai dicetak dengan nomor e-Surat: tahap SIAP_TTE. Jalur online memakai baris
     * permohonan yang sudah ada; jalur offline (admin langsung dari Cetak Surat) membuat baris baru.
     *
     * @param array<string, mixed> $cetak
     */
    public function dicetak(LogSurat $logSurat, array $cetak, ?int $userId = null): SuratTte
    {
        $input          = (array) ($cetak['input'] ?? []);
        $nomor          = trim(strip_tags((string) ($input['nomor'] ?? '')));
        $permohonanId   = (int) ($input['satima_permohonan_id'] ?? 0) ?: null;
        $nomorPengantar = mb_substr(trim(strip_tags((string) IsianFormat::nilai($input, IsianFormat::KODE_NOMOR_PENGANTAR, 'Nomor Pengantar'))), 0, 100);
        $tanggal        = $this->tanggal((string) IsianFormat::nilai($input, IsianFormat::KODE_TANGGAL_PENGANTAR, 'Tanggal Pengantar'));
        $pemohon        = json_decode((string) ($logSurat->pemohon ?? ''), true);
        $idPemohon      = is_array($pemohon) && ! empty($pemohon['id_pend']) ? (int) $pemohon['id_pend'] : null;

        $dari  = null;
        $surat = DB::transaction(function () use ($logSurat, $input, $nomor, $permohonanId, $nomorPengantar, $tanggal, $idPemohon, $userId, &$dari): SuratTte {
            $surat = $permohonanId ? SuratTte::where('permohonan_id', $permohonanId)->lockForUpdate()->first() : null;
            $dari  = $surat?->tahap;

            if (! $surat instanceof SuratTte) {
                $setelan             = $this->setelanFormat((int) $logSurat->id_format_surat);
                [$wilayahId, $dusun] = $setelan instanceof SuratTteFormat ? $this->dusunDari($setelan, $input, $logSurat->id_pend ? (int) $logSurat->id_pend : null) : [null, null];

                $surat = new SuratTte([
                    'jalur'           => $permohonanId ? SuratTte::ONLINE : SuratTte::OFFLINE,
                    'permohonan_id'   => $permohonanId,
                    'format_surat_id' => $logSurat->id_format_surat,
                    'wilayah_id'      => $wilayahId,
                    'dusun'           => $dusun,
                    'pengantar_diisi' => SuratTte::PENGANTAR_ADMIN,
                ]);
            } elseif ($surat->nomor_pengantar !== $nomorPengantar || $surat->tanggal_pengantar?->toDateString() !== $tanggal->toDateString()) {
                $this->catat($surat, 'koreksi_pengantar', null, null, 'Pengantar ' . ($surat->nomor_pengantar ?? '-') . ' → ' . $nomorPengantar . ' tanggal ' . $tanggal->format('d-m-Y'), $userId);
            }

            $surat->fill([
                'log_surat_id'      => $logSurat->id,
                'id_pend'           => $logSurat->id_pend ?: $surat->id_pend,
                'id_pend_pemohon'   => $idPemohon ?? $surat->id_pend_pemohon,
                'nomor'             => $nomor,
                'nomor_pengantar'   => $nomorPengantar,
                'tanggal_pengantar' => $tanggal->toDateString(),
                'tahap'             => Tahap::SIAP_TTE,
            ]);
            $surat->save();

            $this->catat($surat, 'cetak', $dari, Tahap::SIAP_TTE, 'Nomor e-Surat ' . $nomor, $userId);

            return $surat;
        });

        if ($dari !== Tahap::SIAP_TTE) {
            $this->beriTahuKades($surat);
        }

        return $surat;
    }

    /**
     * Admin/kades menandai PDF bernomor sudah diunggah ke e-Surat kabupaten (opsional): SIAP_TTE → DIKIRIM_TTE.
     */
    public function tandaiDikirim(SuratTte $surat, User $user): void
    {
        if ($surat->tahap !== Tahap::SIAP_TTE) {
            throw new AlurSuratException('Hanya surat berstatus Siap TTE yang bisa ditandai dikirim.');
        }

        DB::transaction(function () use ($surat, $user): void {
            $surat->dikirim_pada = Carbon::now();
            $surat->dikirim_oleh = $user->id;
            $this->pindah($surat, Tahap::DIKIRIM_TTE);
            $this->catat($surat, 'tandai_dikirim', Tahap::SIAP_TTE, Tahap::DIKIRIM_TTE, null, $user->id);
        });
    }

    /**
     * Unggah PDF ber-TTE dari e-Surat: arsip OpenSID (log_surat.nama_surat) diarahkan ke berkas ber-TTE sehingga
     * semua jalur unduh bawaan menyajikan versi ber-TTE. Surat yang sudah ber-TTE boleh diganti berkasnya
     * (alasan wajib; berkas lama tetap disimpan dan tercatat).
     *
     * @param string $berkasSementara path berkas unggahan (tmp)
     *
     * @return list<string> peringatan (tidak menolak unggahan)
     */
    public function unggahTte(SuratTte $surat, User $user, string $berkasSementara, string $tanggalTte, ?string $alasanGanti = null): array
    {
        $ganti = $surat->tahap->berTte();
        if (! $ganti && ! in_array($surat->tahap, [Tahap::SIAP_TTE, Tahap::DIKIRIM_TTE], true)) {
            throw new AlurSuratException('Surat ini belum dicetak dengan nomor e-Surat, jadi belum bisa diunggah PDF ber-TTE-nya.');
        }

        $alasanGanti = trim(strip_tags((string) $alasanGanti));
        if ($ganti && $alasanGanti === '') {
            throw new AlurSuratException('Surat ini sudah ber-TTE. Isi alasan penggantian berkas.');
        }

        if (trim((string) $surat->nomor) === '') {
            throw new AlurSuratException('Nomor e-Surat surat ini kosong. Batalkan cetak lalu cetak ulang dengan nomor e-Surat.');
        }

        $ganda = SuratTte::where('nomor', $surat->nomor)->where('id', '!=', $surat->id)->where('tahap', '!=', Tahap::DIBATALKAN->value)->exists();
        if ($ganda) {
            throw new AlurSuratException("Nomor e-Surat {$surat->nomor} sudah dipakai surat lain.");
        }

        $log = $surat->log_surat_id ? LogSurat::whereNull('deleted_at')->find($surat->log_surat_id) : null;
        if (! $log instanceof LogSurat) {
            throw new AlurSuratException('Arsip cetakan surat ini tidak ditemukan. Cetak ulang surat bila perlu.');
        }

        $tanggal = $this->tanggal($tanggalTte, 'Tanggal TTE');
        if ($surat->tanggal_pengantar && $tanggal->lt($surat->tanggal_pengantar)) {
            throw new AlurSuratException('Tanggal TTE tidak boleh sebelum tanggal pengantar.');
        }

        $berkasAsli = $surat->berkas_asli ?: (string) $log->nama_surat;
        $hasil      = (new PeriksaPdf())->periksa(
            $berkasSementara,
            $surat->nomor,
            FCPATH . LOKASI_ARSIP . basename($berkasAsli),
            (int) setting('satima_surat_tte_maks_mb') ?: 5
        );

        $peringatan = $hasil['peringatan'];
        if ($hasil['sama_dengan_asli'] === false) {
            $peringatan[] = 'Isi awal PDF ber-TTE tidak sama dengan PDF cetakan OpenSID (wajar bila e-Surat menyusun ulang PDF). Pastikan berkasnya benar.';
        }

        $namaBaru = preg_replace('/(_tte-[a-z0-9]+)?(_bertte-[a-z0-9]+)?\.pdf$/i', '', basename($berkasAsli)) . '_bertte-' . strtolower(bin2hex(random_bytes(4))) . '.pdf';
        $tujuan   = FCPATH . LOKASI_ARSIP . $namaBaru;
        if (! @copy($berkasSementara, $tujuan)) {
            throw new AlurSuratException('Berkas gagal disimpan ke folder arsip. Periksa izin tulis folder desa/arsip.');
        }

        try {
            DB::transaction(function () use ($surat, $user, $log, $berkasAsli, $namaBaru, $hasil, $tanggal, $ganti, $alasanGanti, $peringatan): void {
                $dari      = $surat->tahap;
                $berkasLama = $surat->berkas_tte;

                $surat->fill([
                    'berkas_asli'       => $berkasAsli,
                    'berkas_tte'        => $namaBaru,
                    'hash_tte'          => $hasil['hash'],
                    'tanggal_tte'       => $tanggal->toDateString(),
                    'tautan_verifikasi' => $hasil['tautan'] ?? $surat->tautan_verifikasi,
                    'diunggah_pada'     => Carbon::now(),
                    'diunggah_oleh'     => $user->id,
                ]);

                // Arsip bawaan menyajikan versi ber-TTE; tte = 1 supaya tidak lagi tampil di antrean TTE bawaan kades.
                $log->nama_surat     = $namaBaru;
                $log->tte            = 1;
                $log->log_verifikasi = null;
                $log->save();

                if ($ganti) {
                    $surat->save();
                    $this->catat($surat, 'ganti_berkas_tte', null, null, 'Berkas lama ' . ($berkasLama ?? '-') . '. Alasan: ' . $alasanGanti, $user->id);

                    return;
                }

                $this->pindah($surat, Tahap::BER_TTE);
                $this->catat($surat, 'unggah_tte', $dari, Tahap::BER_TTE, 'Tanggal TTE ' . $tanggal->format('d-m-Y') . ($peringatan === [] ? '' : '. Peringatan: ' . implode(' ', $peringatan)), $user->id);

                $permohonan = $surat->permohonan()->first();
                if ($permohonan instanceof PermohonanSurat) {
                    $permohonan->status = PermohonanSurat::SIAP_DIAMBIL;
                    $permohonan->saveQuietly();
                }
            });
        } catch (Throwable $e) {
            @unlink($tujuan);

            throw $e;
        }

        if (! $ganti) {
            $namaSurat = FormatSurat::withoutGlobalScopes()->where('id', $surat->format_surat_id)->value('nama');
            $this->beriTahuKadusSelesai($surat, (string) $namaSurat);
            $this->beriTahuWarga(
                (int) ($surat->id_pend_pemohon ?: $surat->id_pend),
                'Surat ' . $namaSurat . ' Sudah Ber-TTE',
                'Surat ' . $namaSurat . ' nomor ' . $surat->nomor . ' sudah ditandatangani secara elektronik dan bisa diunduh di menu Arsip Surat Layanan Mandiri.',
                '/layanan-mandiri/arsip-surat'
            );
        }

        return $peringatan;
    }

    /**
     * Warga mengunduh PDF ber-TTE dari Layanan Mandiri: unduhan pertama mencatat DIAMBIL.
     */
    public function diunduhWarga(SuratTte $surat, ?int $idPend): void
    {
        if ($surat->tahap !== Tahap::BER_TTE) {
            return;
        }

        DB::transaction(function () use ($surat, $idPend): void {
            $surat->diambil_pada = Carbon::now();
            $this->pindah($surat, Tahap::DIAMBIL);
            $this->catat($surat, 'diunduh_warga', Tahap::BER_TTE, Tahap::DIAMBIL, null, null, $idPend);

            $permohonan = $surat->permohonan()->first();
            if ($permohonan instanceof PermohonanSurat) {
                $permohonan->status = PermohonanSurat::SUDAH_DIAMBIL;
                $permohonan->saveQuietly();
            }
        });
    }

    /**
     * Batal cetak (mis. ada salah isi): arsip log_surat dihapus lunak. Jalur online kembali ke antrean admin
     * (permohonan Sedang Diperiksa) supaya bisa dicetak ulang; jalur offline dibatalkan (buat surat baru).
     */
    public function batalCetak(SuratTte $surat, User $user, string $alasan): void
    {
        if (! in_array($surat->tahap, [Tahap::SIAP_TTE, Tahap::DIKIRIM_TTE], true)) {
            throw new AlurSuratException('Hanya surat yang sudah dicetak dan belum ber-TTE yang bisa dibatalkan cetaknya.');
        }

        $alasan = trim(strip_tags($alasan));
        if ($alasan === '') {
            throw new AlurSuratException('Alasan batal cetak wajib diisi.');
        }

        DB::transaction(function () use ($surat, $user, $alasan): void {
            $dari = $surat->tahap;
            $ke   = $surat->jalur === SuratTte::ONLINE ? Tahap::ANTREAN_ADMIN : Tahap::DIBATALKAN;

            if ($surat->log_surat_id) {
                // Sama dengan hapus arsip bawaan (Keluar::delete) untuk surat yang sudah dicetak.
                LogSurat::where('id', $surat->log_surat_id)->update(['deleted_at' => date('Y-m-d')]);
            }

            $catatan = 'Nomor e-Surat ' . ($surat->nomor ?? '-') . '. Alasan: ' . $alasan;

            $surat->log_surat_id = null;
            $surat->nomor        = null;
            $this->pindah($surat, $ke);

            if ($ke === Tahap::ANTREAN_ADMIN) {
                $permohonan = $surat->permohonan()->first();
                if ($permohonan instanceof PermohonanSurat) {
                    $permohonan->status = PermohonanSurat::SEDANG_DIPERIKSA;
                    $permohonan->saveQuietly();
                }
            }

            $this->catat($surat, 'batal_cetak', $dari, $ke, $catatan, $user->id);
        });
    }

    public function catat(SuratTte $surat, string $aksi, ?Tahap $dari, ?Tahap $ke, ?string $catatan = null, ?int $userId = null, ?int $pendudukId = null): void
    {
        SuratTteLog::create([
            'config_id'        => $surat->config_id,
            'surat_tte_id'     => $surat->id,
            'dari'             => $dari?->value,
            'ke'               => $ke?->value,
            'aksi'             => $aksi,
            'oleh_user_id'     => $userId,
            'oleh_penduduk_id' => $pendudukId,
            'catatan'          => $catatan,
            'ip'               => request()?->ip(),
        ]);
    }

    /**
     * @return array{0: bool, 1: SuratKadus} [atas nama kadus, putaran yang menunggu]
     */
    private function siapPutus(SuratTte $surat, User $user): array
    {
        if ($surat->tahap !== Tahap::MENUNGGU_KADUS) {
            throw new AlurSuratException('Permohonan ini tidak sedang menunggu keputusan kepala dusun (tahap: ' . $surat->tahap->label() . ').');
        }

        [$boleh, $atasNama, $alasan] = $this->akses->bolehPutus($user, $surat);
        if (! $boleh) {
            throw new AlurSuratException($alasan);
        }

        $putaran = SuratKadus::where(['surat_tte_id' => $surat->id, 'status' => SuratKadus::MENUNGGU])->orderByDesc('putaran')->first()
            ?? $this->bukaPutaran($surat, (int) $surat->putaranKadus()->max('putaran') + 1);

        return [$atasNama, $putaran];
    }

    private function bukaPutaran(SuratTte $surat, int $putaran): SuratKadus
    {
        return SuratKadus::create([
            'config_id'    => $surat->config_id,
            'surat_tte_id' => $surat->id,
            'putaran'      => $putaran,
            'wilayah_id'   => $surat->wilayah_id,
            'dusun'        => $surat->dusun,
            'status'       => SuratKadus::MENUNGGU,
        ]);
    }

    private function pindah(SuratTte $surat, Tahap $ke): void
    {
        $surat->tahap = $ke;
        $surat->save();
    }

    private function tanggal(string $tanggal, string $label = 'Tanggal surat pengantar'): Carbon
    {
        $tanggal = trim($tanggal);

        foreach (['d-m-Y', 'Y-m-d', 'd/m/Y'] as $format) {
            try {
                $hasil = Carbon::createFromFormat('!' . $format, $tanggal);
                if ($hasil !== false && $hasil->format($format) === $tanggal) {
                    if ($hasil->isFuture()) {
                        throw new AlurSuratException($label . ' tidak boleh melewati hari ini.');
                    }

                    return $hasil;
                }
            } catch (AlurSuratException $e) {
                throw $e;
            } catch (Throwable) {
                // coba format berikutnya
            }
        }

        throw new AlurSuratException($label . ' wajib diisi dengan format dd-mm-yyyy.');
    }

    private function pengantarGanda(SuratTte $surat, string $nomor, Carbon $tanggal): bool
    {
        return SuratTte::where('id', '!=', $surat->id)
            ->where('dusun', $surat->dusun)
            ->where('nomor_pengantar', $nomor)
            ->whereYear('tanggal_pengantar', $tanggal->year)
            ->exists();
    }

    private function beriTahuKadus(SuratTte $surat): void
    {
        try {
            $notifikasi = new PermohonanMenungguKadus($surat);
            $kadus      = $this->akses->kadusUntukDusun($surat->dusun);
            $kadus->each(static fn (User $user) => $user->notify($notifikasi));

            KabarStaf::kirim($kadus->pluck('id')->all(), $notifikasi->getTitle(), $notifikasi->getMessage(), ['tujuan' => 'surat', 'surat_tte_id' => $surat->id], $notifikasi->getUrl());
        } catch (Throwable $e) {
            log_message('error', 'SuratTte: notifikasi kadus gagal: ' . $e->getMessage());
        }
    }

    /**
     * Petugas yang memegang menu Daftar Surat TTE (push + WA/email): surat masuk antrean admin (cetak + nomor e-Surat).
     */
    private function beriTahuAdmin(SuratTte $surat): void
    {
        try {
            if (! PushAplikasi::aktif() && ! PesanSatima::aktif()) {
                return;
            }

            [$namaSurat, $namaPemohon] = $this->namaSuratPemohon($surat);

            KabarStaf::kirim(
                KabarStaf::tanpaKadus(KabarStaf::pemegangMenu(ModulSeeder::SLUG_DAFTAR)),
                'Surat Masuk Antrean Admin',
                "Permohonan surat {$namaSurat} dari {$namaPemohon} siap dicetak dan didaftarkan ke e-Surat",
                ['tujuan' => 'surat', 'surat_tte_id' => $surat->id],
                KabarStaf::tautan('surat_tte')
            );
        } catch (Throwable $e) {
            log_message('error', 'SuratTte: kabar admin gagal: ' . $e->getMessage());
        }
    }

    /**
     * Kepala desa (perbekel): surat sudah dicetak dengan nomor e-Surat dan menunggu tanda tangan elektronik.
     */
    private function beriTahuKades(SuratTte $surat): void
    {
        try {
            if (! PushAplikasi::aktif() && ! PesanSatima::aktif()) {
                return;
            }

            [$namaSurat, $namaPemohon] = $this->namaSuratPemohon($surat);

            KabarStaf::kirim(
                KabarStaf::kades(),
                'Surat Siap TTE',
                "Surat {$namaSurat} nomor {$surat->nomor} untuk {$namaPemohon} sudah dicetak dan siap ditandatangani secara elektronik di e-Surat",
                ['tujuan' => 'surat', 'surat_tte_id' => $surat->id],
                KabarStaf::tautan('surat_tte')
            );
        } catch (Throwable $e) {
            log_message('error', 'SuratTte: kabar kades gagal: ' . $e->getMessage());
        }
    }

    /**
     * Kepala dusun penentu: surat warga dusunnya selesai ber-TTE (informasi; warga diberi tahu terpisah).
     */
    private function beriTahuKadusSelesai(SuratTte $surat, string $namaSurat): void
    {
        try {
            if ((! PushAplikasi::aktif() && ! PesanSatima::aktif()) || ! $surat->dusun) {
                return;
            }

            [, $namaPemohon] = $this->namaSuratPemohon($surat);

            KabarStaf::kirim(
                $this->akses->kadusUntukDusun($surat->dusun)->pluck('id')->all(),
                'Surat Selesai Ber-TTE',
                "Surat {$namaSurat} nomor {$surat->nomor} untuk {$namaPemohon} (dusun {$surat->dusun}) sudah ber-TTE dan bisa diunduh warga",
                ['tujuan' => 'surat', 'surat_tte_id' => $surat->id],
                KabarStaf::tautan('surat_tte_arsip')
            );
        } catch (Throwable $e) {
            log_message('error', 'SuratTte: kabar kadus (selesai) gagal: ' . $e->getMessage());
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function namaSuratPemohon(SuratTte $surat): array
    {
        return [
            (string) DB::table('tweb_surat_format')->where('id', $surat->format_surat_id)->value('nama'),
            (string) DB::table('tweb_penduduk')->where('id', $surat->id_pend)->value('nama'),
        ];
    }

    /**
     * Pesan di kotak masuk Layanan Mandiri + notifikasi aplikasi warga. Tanpa FCM bawaan OpenSID
     * (kuncinya milik OpenDesa); push ke aplikasi Satima lewat NotifikasiPushObserver (log_notifikasi_mandiri).
     */
    private function beriTahuWargaDitolak(PermohonanSurat $permohonan, string $alasan): void
    {
        $namaSurat = FormatSurat::withoutGlobalScopes()->where('id', $permohonan->id_surat)->value('nama');

        $this->beriTahuWarga(
            (int) $permohonan->id_pemohon,
            'Permohonan Surat ' . $namaSurat . ' Ditolak Kepala Dusun',
            'Alasan: ' . $alasan . '. Silakan perbaiki permohonan Anda lalu ajukan kembali.',
            '/layanan',
            $alasan
        );
    }

    /**
     * Kadus menyetujui: warga tahu permohonannya sudah diteruskan ke kantor desa (push aplikasi / WA, tanpa pesan
     * kotak masuk agar tidak menumpuk).
     */
    private function beriTahuWargaDisetujui(SuratTte $surat): void
    {
        [$namaSurat] = $this->namaSuratPemohon($surat);

        $this->beriTahuWarga(
            (int) ($surat->id_pend_pemohon ?: $surat->id_pend),
            'Permohonan Surat ' . $namaSurat . ' Disetujui Kepala Dusun',
            'Permohonan surat ' . $namaSurat . ' sudah disetujui kepala dusun dan diteruskan ke kantor desa untuk diproses.',
            '/layanan',
            null,
            false
        );
    }

    /**
     * Pesan Layanan Mandiri + notifikasi aplikasi/WA (bila warga punya akun). Kegagalan hanya dicatat di log.
     */
    private function beriTahuWarga(int $idPend, string $subjek, string $pesan, string $payload, ?string $isiNotifikasi = null, bool $kotakMasuk = true): void
    {
        if ($idPend <= 0) {
            return;
        }

        try {
            if ($kotakMasuk) {
                PesanMandiri::create([
                    'owner'       => DB::table('tweb_penduduk')->where('id', $idPend)->value('nama'),
                    'penduduk_id' => $idPend,
                    'subjek'      => $subjek,
                    'komentar'    => $pesan,
                    'status'      => 2,
                    'tipe'        => 2,
                ]);
            }

            if (PendudukMandiri::where('id_pend', $idPend)->exists()) {
                LogNotifikasiMandiri::create([
                    'judul'           => $subjek,
                    'isi'             => $isiNotifikasi ?? $pesan,
                    'payload'         => $payload,
                    'read'            => 0,
                    'id_user_mandiri' => $idPend,
                    'created_at'      => date('Y-m-d H:i:s'),
                ]);
            }
        } catch (Throwable $e) {
            log_message('error', 'SuratTte: pemberitahuan ke warga gagal: ' . $e->getMessage());
        }
    }
}
