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

use Admin_Controller;
use Closure;
use App\Models\LogSurat;
use App\Models\PermohonanSurat;
use App\Satima\SuratTte\TitikSurat;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\SuratTte\Enums\Tahap;
use Modules\SuratTte\Models\SuratTte;
use Modules\SuratTte\Models\SuratTteFormat;
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Implementasi TitikSurat milik modul, dipasang lewat container hanya bila alur surat TTE aktif.
 *
 * Terisi: penentuan jalur per format surat (M1), saringan antrean admin C5 (M2). Titik lain (cetak,
 * permohonan, nomor, arsip warga) masih mewarisi perilaku bawaan sampai tahap M3–M5.
 */
class TitikSuratModul extends TitikSurat
{
    /**
     * @var array<int, bool>
     */
    private array $jalur = [];

    /**
     * @var array<int, string|null> nomor e-Surat per log_surat.id (C7 dipanggil berulang di daftar arsip)
     */
    private array $nomor = [];

    /**
     * Apakah modul boleh mengganti titik bawaan: setelan aktif dan tabel modul sudah dimigrasi.
     */
    public static function bolehAktif(): bool
    {
        try {
            return (bool) setting('satima_surat_tte_aktif') && Schema::hasTable('satima_surat_tte_format');
        } catch (Throwable) {
            return false; // sebelum instalasi / koneksi DB belum siap
        }
    }

    public function aktif(): bool
    {
        return true;
    }

    public function jalurTte(?int $formatSuratId): bool
    {
        if (! $formatSuratId) {
            return false;
        }

        return $this->jalur[$formatSuratId] ??= SuratTteFormat::aktif()->where('format_surat_id', $formatSuratId)->exists();
    }

    /**
     * C5: permohonan yang masih menunggu keputusan kepala dusun tidak tampil di antrean admin.
     */
    public function saringAntreanAdmin(Builder $query): Builder
    {
        return $query->whereNotExists(static function ($sub): void {
            $sub->selectRaw('1')
                ->from('satima_surat_tte')
                ->whereColumn('satima_surat_tte.permohonan_id', 'permohonan_surat.id')
                ->where('satima_surat_tte.tahap', Tahap::MENUNGGU_KADUS->value);
        });
    }

    /**
     * C1/C2/C3: kode [format_nomor_surat] menjadi nomor e-Surat apa adanya; placeholder bila nomor belum diisi.
     */
    public function siapkanCetak(array $logSurat, ?int $permohonanId = null): array
    {
        $surat    = $logSurat['surat'] ?? null;
        $formatId = (int) ($surat['id'] ?? ($logSurat['id_format_surat'] ?? 0));
        if (! $this->jalurTte($formatId)) {
            return $logSurat;
        }

        if (is_object($surat)) {
            // Salinan di memori saja (tidak disimpan): format nomor = nomor e-Surat utuh, tanpa format register desa.
            $surat                      = clone $surat;
            $surat->format_nomor_global = 0;
            $surat->format_nomor        = '[nomor_surat]';
            $logSurat['surat']          = $surat;
        }

        $input = (array) ($logSurat['input'] ?? []);
        if ($permohonanId) {
            $input['satima_permohonan_id'] = $permohonanId;
        }
        $input['nomor']    = trim(strip_tags((string) ($input['nomor'] ?? '')));
        $logSurat['input'] = $input;

        $setelan              = SuratTteFormat::aktif()->where('format_surat_id', $formatId)->first();
        $logSurat['no_surat'] = $input['nomor'] !== '' ? $input['nomor'] : ($setelan?->placeholder() ?? (string) setting('satima_surat_tte_placeholder'));

        return $logSurat;
    }

    /**
     * C2: nomor e-Surat dan pengantar wajib sebelum cetak final.
     */
    public function tolakCetak(array $cetak): ?string
    {
        return app(AlurSurat::class)->periksaCetak($cetak);
    }

    /**
     * C2: no_surat register desa tetap kosong (keputusan 1A); nama berkas arsip diberi penanda unik supaya dua
     * surat untuk warga yang sama di hari yang sama tidak saling timpa.
     */
    public function sebelumSimpan(array $logSurat, array $cetak): array
    {
        if (! $this->jalurTte(isset($cetak['id_format_surat']) ? (int) $cetak['id_format_surat'] : null)) {
            return $logSurat;
        }

        $logSurat['no_surat']   = '';
        $logSurat['nama_surat'] = preg_replace('/\\.pdf$/i', '', (string) $logSurat['nama_surat']) . '_tte-' . Str::lower(Str::random(8)) . '.pdf';

        return $logSurat;
    }

    /**
     * C2: lewati verifikasi sekdes/kades (keputusan 3A) dan catat tahap SIAP_TTE.
     */
    public function dicetak(LogSurat $logSurat, array $cetak): void
    {
        $logSurat->verifikasi_operator = LogSurat::TERIMA;
        $logSurat->verifikasi_sekdes   = 1;
        $logSurat->verifikasi_kades    = 1;

        $surat = app(AlurSurat::class)->dicetak($logSurat, $cetak, ci_auth()?->id);

        $this->nomor[$logSurat->id] = $surat->nomor;
    }

    /**
     * C4: kolom nomor e-Surat di form admin (bukan di Layanan Mandiri).
     */
    public function viewNomorSurat(mixed $surat): ?string
    {
        $formatId = (int) ($surat['id'] ?? 0);
        if (! $this->jalurTte($formatId) || ! (get_instance() instanceof Admin_Controller)) {
            return null;
        }

        return 'surattte::backend.cetak.nomor_surat';
    }

    /**
     * C7: nomor e-Surat untuk daftar arsip, halaman verifikasi, dan notifikasi.
     */
    public function nomorSurat(LogSurat $surat): ?string
    {
        if (! $surat->id || ! $this->jalurTte((int) $surat->id_format_surat)) {
            return null;
        }

        if (! array_key_exists($surat->id, $this->nomor)) {
            $this->nomor[$surat->id] = SuratTte::where('log_surat_id', $surat->id)->value('nomor');
        }

        return $this->nomor[$surat->id];
    }

    /**
     * C6: permohonan surat jalur TTE diambil dari kaitan modul (offline: tidak ada); surat lain memakai bawaan.
     */
    public function permohonanUntuk(LogSurat $surat, Closure $bawaan): ?PermohonanSurat
    {
        $tte = $this->suratTte($surat);
        if (! $tte instanceof SuratTte) {
            return $bawaan();
        }

        return $tte->permohonan_id ? PermohonanSurat::find($tte->permohonan_id) : null;
    }

    /**
     * C8: arsip warga = surat bawaan miliknya, tanpa surat jalur TTE yang belum ber-TTE, ditambah surat ber-TTE
     * yang ia mohonkan untuk orang lain (pemohon bukan subjek).
     */
    public function saringArsipWarga(Builder $query, int $idPend): Builder
    {
        $berTte = [Tahap::BER_TTE->value, Tahap::DIAMBIL->value];

        return $query
            ->where(static function ($q) use ($idPend, $berTte): void {
                $q->where('log_surat.id_pend', $idPend)
                    ->orWhereIn('log_surat.id', static fn ($sub) => $sub->select('log_surat_id')
                        ->from('satima_surat_tte')
                        ->where('id_pend_pemohon', $idPend)
                        ->whereIn('tahap', $berTte)
                        ->whereNotNull('log_surat_id'));
            })
            ->whereNotIn('log_surat.id', static fn ($sub) => $sub->select('log_surat_id')
                ->from('satima_surat_tte')
                ->whereNotIn('tahap', $berTte)
                ->whereNotNull('log_surat_id'));
    }

    /**
     * C8: pemohon (bukan subjek) boleh mengunduh surat ber-TTE yang ia mohonkan.
     */
    public function suratWarga(int $id, int $idPend): ?LogSurat
    {
        $tte = SuratTte::where('log_surat_id', $id)
            ->where(static fn ($q) => $q->where('id_pend', $idPend)->orWhere('id_pend_pemohon', $idPend))
            ->first();

        return $tte instanceof SuratTte ? LogSurat::whereNull('deleted_at')->find($id) : null;
    }

    /**
     * C8: surat jalur TTE hanya boleh diunduh warga setelah ber-TTE (walau setelan tte bawaan mati).
     */
    public function bolehUnduhWarga(LogSurat $surat): ?bool
    {
        $tte = $this->suratTte($surat);

        return $tte instanceof SuratTte ? $tte->tahap->berTte() : null;
    }

    /**
     * C8: unduhan pertama warga mencatat tahap DIAMBIL.
     */
    public function diunduhWarga(LogSurat $surat, int $idPend): void
    {
        $tte = $this->suratTte($surat);
        if ($tte instanceof SuratTte) {
            app(AlurSurat::class)->diunduhWarga($tte, $idPend);
        }
    }

    /**
     * C8: daftar Permohonan Surat warga untuk surat jalur e-Surat. Status menunjukkan posisi surat
     * (kepala dusun → admin → e-Surat → siap diunduh) dan tombol unduh tampil begitu PDF ber-TTE tersedia.
     */
    public function aksiPermohonanWarga(PermohonanSurat $permohonan): ?string
    {
        $tte = $permohonan->id ? SuratTte::where('permohonan_id', $permohonan->id)->first() : null;
        if (! $tte instanceof SuratTte || $tte->tahap === Tahap::DIBATALKAN) {
            return null;
        }

        $posisi = $tte->tahap->posisiWarga($tte->dusun, $permohonan->alasan);
        [$kelas, $ikon] = match ($tte->tahap) {
            Tahap::DITOLAK_KADUS                => ['bg-navy', 'fa-info-circle'],
            Tahap::SIAP_TTE, Tahap::DIKIRIM_TTE => ['bg-purple', 'fa-edit'],
            Tahap::BER_TTE                      => ['bg-orange', 'fa-thumbs-o-up'],
            Tahap::DIAMBIL                      => ['btn-success', 'fa-check'],
            default                             => ['btn-info', 'fa-spinner'],
        };
        $label      = e($posisi['label']);
        $langkah    = $posisi['langkah'];
        $keterangan = $posisi['keterangan'];

        $judul = e('Langkah ' . $langkah . ' dari 4: ' . $keterangan);

        if ($tte->tahap === Tahap::DITOLAK_KADUS) {
            $aksi = "<a href='" . e(site_url("layanan-mandiri/surat/buat/{$permohonan->id}")) . "' class='btn btn-social {$kelas} btn-sm' title='{$judul}' style='width: 170px'><i class='fa {$ikon}'></i>{$label}</a> ";
        } else {
            $aksi = "<a class='btn btn-social {$kelas} btn-sm btn-proses' title='{$judul}' style='width: 170px'><i class='fa {$ikon}'></i>{$label}</a> ";
        }

        $aksi .= "<button type='button' title='Posisi surat' class='btn bg-gray btn-sm keterangan' data-toggle='popover' data-trigger='focus' data-content='{$judul}'><i class='fa fa-map-marker'></i></button> ";

        if ($tte->tahap->berTte() && $tte->log_surat_id) {
            $aksi .= "<a href='" . e(site_url("layanan-mandiri/surat/cetak/{$tte->log_surat_id}")) . "' class='btn btn-social bg-fuchsia btn-sm' title='Unduh surat ber-TTE (PDF)' target='_blank'><i class='fa fa-file-pdf-o'></i>Unduh</a> ";
        }

        return $aksi;
    }

    public function posisiPermohonanWarga(PermohonanSurat $permohonan): ?array
    {
        $tte = $permohonan->id ? SuratTte::where('permohonan_id', $permohonan->id)->first() : null;
        if (! $tte instanceof SuratTte) {
            return null;
        }

        $posisi          = $tte->tahap->posisiWarga($tte->dusun, $permohonan->alasan);
        $posisi['unduh'] = $tte->tahap->berTte() && $tte->log_surat_id
            ? site_url("layanan-mandiri/surat/cetak/{$tte->log_surat_id}")
            : null;

        return $posisi;
    }

    /**
     * Baris modul untuk log_surat ini (tidak bergantung pada format yang masih aktif).
     */
    private function suratTte(LogSurat $surat): ?SuratTte
    {
        return $surat->id ? SuratTte::where('log_surat_id', $surat->id)->first() : null;
    }
}
