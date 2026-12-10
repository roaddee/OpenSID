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
use App\Models\PendudukMandiri;
use App\Models\PermohonanSurat;
use App\Models\PesanMandiri;
use App\Models\User;
use App\Models\Wilayah;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\SuratTte\Enums\Tahap;
use Modules\SuratTte\Exceptions\AlurSuratException;
use Modules\SuratTte\Models\SuratKadus;
use Modules\SuratTte\Models\SuratTte;
use Modules\SuratTte\Models\SuratTteFormat;
use Modules\SuratTte\Models\SuratTteLog;
use Modules\SuratTte\Notifications\PermohonanMenungguKadus;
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
        $nama = null;

        if ($setelan->isian_dusun) {
            $kunci = $this->kunciIsian($permohonan->id_surat, $setelan->isian_dusun);
            $nilai = $kunci !== null ? ($permohonan->isian_form[$kunci] ?? null) : null;
            $nama  = is_scalar($nilai) && trim((string) $nilai) !== '' ? trim((string) $nilai) : null;
        }

        if ($nama === null) {
            // Tanpa global scope wilayah: pemohon bisa saja di luar dusun pengguna yang sedang login.
            $idCluster = DB::table('tweb_penduduk')->where('id', $permohonan->id_pemohon)->value('id_cluster');
            $nama      = $idCluster ? Wilayah::withoutGlobalScopes()->where('id', $idCluster)->value('dusun') : null;
        }

        if ($nama === null || $nama === '') {
            return [null, null];
        }

        $dusun = Wilayah::dusun()->where('dusun', $nama)->first();

        return [$dusun?->id, $dusun->dusun ?? $nama];
    }

    /**
     * Kunci isian_form (mis. "dusun_lokasi_usaha") dari kode isian (mis. "[form_dusun_lokasi_usaha]").
     */
    public function kunciIsian(?int $formatSuratId, string $kode): ?string
    {
        $format = $formatSuratId ? FormatSurat::withoutGlobalScopes()->find($formatSuratId) : null;

        foreach ((array) ($format?->kode_isian ?? []) as $isian) {
            if (($isian->kode ?? null) === $kode && ! empty($isian->nama)) {
                return underscore($isian->nama, true, true);
            }
        }

        return null;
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
            'ip'               => function_exists('get_instance') && get_instance() ? get_instance()->input->ip_address() : null,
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

    private function tanggal(string $tanggal): Carbon
    {
        $tanggal = trim($tanggal);

        foreach (['d-m-Y', 'Y-m-d', 'd/m/Y'] as $format) {
            try {
                $hasil = Carbon::createFromFormat('!' . $format, $tanggal);
                if ($hasil !== false && $hasil->format($format) === $tanggal) {
                    if ($hasil->isFuture()) {
                        throw new AlurSuratException('Tanggal surat pengantar tidak boleh melewati hari ini.');
                    }

                    return $hasil;
                }
            } catch (AlurSuratException $e) {
                throw $e;
            } catch (Throwable) {
                // coba format berikutnya
            }
        }

        throw new AlurSuratException('Tanggal surat pengantar wajib diisi dengan format dd-mm-yyyy.');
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
            $this->akses->kadusUntukDusun($surat->dusun)->each(static fn (User $user) => $user->notify($notifikasi));
        } catch (Throwable $e) {
            log_message('error', 'SuratTte: notifikasi kadus gagal: ' . $e->getMessage());
        }
    }

    /**
     * Pesan di kotak masuk Layanan Mandiri + notifikasi aplikasi warga. Tanpa FCM bawaan OpenSID
     * (kuncinya milik OpenDesa); push lewat Firebase Satima menyusul di M6.
     */
    private function beriTahuWargaDitolak(PermohonanSurat $permohonan, string $alasan): void
    {
        try {
            $namaSurat = FormatSurat::withoutGlobalScopes()->where('id', $permohonan->id_surat)->value('nama');
            $subjek    = 'Permohonan Surat ' . $namaSurat . ' Ditolak Kepala Dusun';
            $owner     = DB::table('tweb_penduduk')->where('id', $permohonan->id_pemohon)->value('nama');

            PesanMandiri::create([
                'owner'       => $owner,
                'penduduk_id' => $permohonan->id_pemohon,
                'subjek'      => $subjek,
                'komentar'    => 'Alasan: ' . $alasan . '. Silakan perbaiki permohonan Anda lalu ajukan kembali.',
                'status'      => 2,
                'tipe'        => 2,
            ]);

            if (PendudukMandiri::where('id_pend', $permohonan->id_pemohon)->exists()) {
                LogNotifikasiMandiri::create([
                    'judul'           => $subjek,
                    'isi'             => $alasan,
                    'payload'         => '/layanan',
                    'read'            => 0,
                    'id_user_mandiri' => $permohonan->id_pemohon,
                    'created_at'      => date('Y-m-d H:i:s'),
                ]);
            }
        } catch (Throwable $e) {
            log_message('error', 'SuratTte: pemberitahuan penolakan ke warga gagal: ' . $e->getMessage());
        }
    }
}
