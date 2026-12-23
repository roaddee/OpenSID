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

namespace Modules\SuratTte\Http\Controllers\Api;

use App\Events\Surat\PermohonanSuratSubmitted;
use App\Models\Dokumen;
use App\Models\FormatSurat;
use App\Models\LogSurat;
use App\Models\Penduduk;
use App\Models\PermohonanSurat;
use App\Models\SyaratSurat;
use App\Models\Wilayah;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\SuratTte\Enums\Tahap;
use Modules\SuratTte\Models\ApiWarga;
use Modules\SuratTte\Models\SuratTte;
use Modules\SuratTte\Models\SuratTteFormat;
use Modules\SuratTte\Services\AlurSurat;
use Modules\SuratTte\Services\IsianFormat;
use Modules\SuratTte\Services\TitikSuratModul;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * API warga: ajukan, pantau, perbaiki, batalkan permohonan surat (semua format Layanan Mandiri; jalur e-Surat lewat
 * kadus + TTE kabupaten, jalur biasa lewat permohonan bawaan), dan unduh surat ber-TTE.
 * Hanya data milik warga yang login (pemohon atau subjek surat).
 */
class WargaController extends ApiController
{
    /**
     * Semua format surat Layanan Mandiri (sama dengan menu Buat Surat di web), beserta isian form dan syarat.
     * `jalur` = tte (alur kadus + e-Surat kabupaten) atau biasa (alur permohonan bawaan OpenSID).
     */
    public function format(Request $request): JsonResponse
    {
        $this->akunWarga($request);

        $tte    = $this->idFormatTte();
        $daftar = FormatSurat::kunci(0)->siapCetak()->mandiri()->orderBy('nama')->get(['id', 'nama', 'url_surat', 'kode_isian', 'syarat_surat']);

        return $this->ok($daftar->map(fn (FormatSurat $format): array => [
            'id'        => $format->id,
            'nama'      => $format->nama,
            'url_surat' => $format->url_surat,
            'jalur'     => in_array((int) $format->id, $tte, true) ? 'tte' : 'biasa',
            'isian'     => $this->isianWarga($format),
            'syarat'    => $this->daftarSyarat($format),
        ])->values());
    }

    /**
     * Semua permohonan surat warga (jalur e-Surat maupun biasa), terbaru dulu.
     */
    public function daftarPermohonan(Request $request): JsonResponse
    {
        $warga = $this->akunWarga($request);

        $daftar = PermohonanSurat::withoutGlobalScopes()->without(['penduduk', 'surat'])
            ->where('config_id', identitas('id'))
            ->where('id_pemohon', $warga->id_pend)
            ->orderByDesc('id')
            ->get();
        // Desa beralur standar: semua permohonan mengikuti status bawaan.
        $tte = TitikSuratModul::bolehAktif()
            ? SuratTte::where('jalur', SuratTte::ONLINE)->whereIn('permohonan_id', $daftar->pluck('id'))->get()->keyBy('permohonan_id')
            : collect();

        return $this->ok($daftar->map(fn (PermohonanSurat $p): array => $this->ringkasPermohonan($p, $tte->get($p->id)))->values());
    }

    public function permohonan(Request $request, int $id): JsonResponse
    {
        [$permohonan, $surat] = $this->permohonanMilik($request, $id);

        return $this->ok($this->ringkasPermohonan($permohonan, $surat) + [
            'isian'      => $this->isianTersimpan($permohonan),
            'syarat'     => $this->syaratTersimpan($permohonan),
            'keterangan' => $permohonan->keterangan,
            'riwayat'    => $surat ? $surat->jejak()->get()->map(fn ($log): array => [
                'aksi'  => $log->aksi,
                'ke'    => $log->ke,
                'waktu' => $this->waktu($log->created_at),
            ])->values() : [],
        ]);
    }

    /**
     * Ajukan permohonan baru (status bawaan 1). Format jalur e-Surat langsung masuk tahap kadus/admin lewat observer
     * modul; format lain masuk antrean Permohonan Surat admin bawaan, sama dengan Layanan Mandiri web.
     */
    public function ajukan(Request $request): JsonResponse
    {
        $warga = $this->akunWarga($request);
        $data  = $request->validate([
            'format_surat_id' => ['required', 'integer'],
            'isian'           => ['nullable', 'array'],
            'keterangan'      => ['nullable', 'string', 'max:500'],
            'no_hp_aktif'     => ['required', 'string', 'max:20'],
            'syarat'          => ['nullable', 'array'],
        ]);

        $format = $this->formatMandiri((int) $data['format_surat_id']);
        $isian  = $this->isianValid($format, (array) ($data['isian'] ?? []));

        $permohonan = PermohonanSurat::create([
            'config_id'   => identitas('id'),
            'id_pemohon'  => $warga->id_pend,
            'id_surat'    => $format->id,
            'isian_form'  => ['url_surat' => $format->url_surat, 'id_surat' => (string) $format->id, 'nik' => $warga->id_pend] + $isian,
            'status'      => PermohonanSurat::SEDANG_DIPERIKSA,
            'keterangan'  => strip_tags((string) ($data['keterangan'] ?? '')),
            'no_hp_aktif' => (string) (bilangan($data['no_hp_aktif']) ?? ''),
            'syarat'      => $this->syaratPermohonan($format, (array) ($data['syarat'] ?? []), (int) $warga->id_pend),
            'created_at'  => date('Y-m-d H:i:s'),
            'updated_at'  => date('Y-m-d H:i:s'),
        ]);

        // Notifikasi admin bawaan; kegagalannya tidak membatalkan permohonan.
        try {
            $penduduk = Penduduk::withoutGlobalScopes()->find($warga->id_pend);
            if ($penduduk) {
                event(new PermohonanSuratSubmitted($permohonan, $penduduk, $format));
            }
        } catch (Throwable $e) {
            log_message('error', 'SuratTte API: notifikasi permohonan gagal: ' . $e->getMessage());
        }

        $surat = SuratTte::where('permohonan_id', $permohonan->id)->first();
        if ($this->jalurTte($format->id) && ! $surat instanceof SuratTte) {
            $this->gagal('Permohonan tersimpan, tetapi belum masuk alur e-Surat. Hubungi admin desa.', 500);
        }

        return $this->ok($this->ringkasPermohonan($permohonan, $surat), 201);
    }

    /**
     * Perbaiki permohonan yang perlu dilengkapi (ditolak kepala dusun, atau ditandai Belum Lengkap oleh admin), lalu
     * ajukan ulang.
     */
    public function perbaiki(Request $request, int $id): JsonResponse
    {
        [$permohonan, $surat] = $this->permohonanMilik($request, $id);
        if ((int) $permohonan->status !== PermohonanSurat::BELUM_LENGKAP) {
            $this->gagal('Hanya permohonan yang perlu dilengkapi yang bisa diperbaiki.');
        }

        $data = $request->validate([
            'isian'       => ['nullable', 'array'],
            'keterangan'  => ['nullable', 'string', 'max:500'],
            'no_hp_aktif' => ['nullable', 'string', 'max:20'],
            'syarat'      => ['nullable', 'array'],
        ]);

        $format = FormatSurat::find($permohonan->id_surat);
        if (! $format instanceof FormatSurat) {
            $this->gagal('Format surat permohonan ini tidak ada lagi. Hubungi admin desa.', 404);
        }
        $isian = $this->isianValid($format, (array) ($data['isian'] ?? []));

        $permohonan->update([
            'isian_form'  => array_merge((array) $permohonan->isian_form, $isian),
            'keterangan'  => array_key_exists('keterangan', $data) ? strip_tags((string) $data['keterangan']) : $permohonan->keterangan,
            'no_hp_aktif' => array_key_exists('no_hp_aktif', $data) ? (string) (bilangan((string) $data['no_hp_aktif']) ?? '') : $permohonan->no_hp_aktif,
            'syarat'      => array_key_exists('syarat', $data)
                ? $this->syaratPermohonan($format, (array) $data['syarat'], (int) $permohonan->id_pemohon)
                : $permohonan->syarat,
            'status'      => PermohonanSurat::SEDANG_DIPERIKSA,
            'updated_at'  => date('Y-m-d H:i:s'),
        ]);

        return $this->ok($this->ringkasPermohonan($permohonan->fresh(), $surat?->fresh()));
    }

    /**
     * Batalkan permohonan yang belum diproses (aturan sama dengan Layanan Mandiri: status Belum Lengkap atau Sedang
     * Diperiksa; jalur e-Surat juga belum dicetak).
     */
    public function batal(Request $request, int $id): JsonResponse
    {
        [$permohonan, $surat] = $this->permohonanMilik($request, $id);
        $bolehStatus = in_array((int) $permohonan->status, [PermohonanSurat::BELUM_LENGKAP, PermohonanSurat::SEDANG_DIPERIKSA], true);
        $bolehTahap  = ! $surat || in_array($surat->tahap, [Tahap::MENUNGGU_KADUS, Tahap::DITOLAK_KADUS, Tahap::ANTREAN_ADMIN], true);
        if (! $bolehStatus || ! $bolehTahap) {
            $this->gagal('Permohonan yang sudah diproses tidak bisa dibatalkan dari aplikasi. Hubungi admin desa.');
        }

        $permohonan->status = PermohonanSurat::DIBATALKAN;
        $permohonan->save();

        return $this->ok($this->ringkasPermohonan($permohonan, $surat?->fresh()));
    }

    /**
     * Arsip surat ber-TTE milik warga (sebagai subjek atau pemohon), jalur online maupun offline.
     */
    public function daftarSurat(Request $request): JsonResponse
    {
        $warga = $this->akunWarga($request);

        $daftar = SuratTte::tahap(Tahap::BER_TTE, Tahap::DIAMBIL)
            ->where(static fn ($q) => $q->where('id_pend', $warga->id_pend)->orWhere('id_pend_pemohon', $warga->id_pend))
            ->orderByDesc('tanggal_tte')
            ->get();

        return $this->ok($daftar->map(fn (SuratTte $surat): array => [
            'id'          => $surat->id,
            'surat'       => $this->namaFormat($surat->format_surat_id),
            'nomor'       => $surat->nomor,
            'tanggal_tte' => $this->tanggal($surat->tanggal_tte),
            'tahap'       => $surat->tahap->value,
            'diunduh'     => $surat->tahap === Tahap::DIAMBIL,
        ])->values());
    }

    public function unduh(Request $request, int $id): BinaryFileResponse
    {
        $warga = $this->akunWarga($request);
        $surat = SuratTte::where('id', $id)
            ->where(static fn ($q) => $q->where('id_pend', $warga->id_pend)->orWhere('id_pend_pemohon', $warga->id_pend))
            ->first();

        if (! $surat instanceof SuratTte || ! $surat->tahap->berTte()) {
            $this->gagal('Surat tidak ditemukan atau belum ber-TTE.', 404);
        }

        $nama   = $surat->berkas_tte ?: LogSurat::whereNull('deleted_at')->where('id', $surat->log_surat_id)->value('nama_surat');
        $berkas = $nama ? FCPATH . LOKASI_ARSIP . basename((string) $nama) : null;
        if (! $berkas || ! is_file($berkas)) {
            $this->gagal('Berkas surat tidak ditemukan. Hubungi admin desa.', 404);
        }

        (new AlurSurat())->diunduhWarga($surat, (int) $warga->id_pend);

        return response()->download($berkas, basename($berkas), ['Content-Type' => 'application/pdf']);
    }

    /**
     * Permohonan milik warga (id = permohonan_surat.id) dan baris alur e-Surat-nya bila ada.
     *
     * @return array{0: PermohonanSurat, 1: SuratTte|null}
     */
    private function permohonanMilik(Request $request, int $id): array
    {
        $warga      = $this->akunWarga($request);
        $permohonan = PermohonanSurat::withoutGlobalScopes()->without(['penduduk', 'surat'])->find($id);

        if (! $permohonan instanceof PermohonanSurat || (int) $permohonan->id_pemohon !== (int) $warga->id_pend) {
            $this->gagal('Permohonan tidak ditemukan.', 404);
        }

        return [$permohonan, TitikSuratModul::bolehAktif() ? SuratTte::where('jalur', SuratTte::ONLINE)->where('permohonan_id', $permohonan->id)->first() : null];
    }

    /**
     * @return array<string, mixed>
     */
    private function ringkasPermohonan(PermohonanSurat $permohonan, ?SuratTte $surat = null): array
    {
        $status = (int) $permohonan->status;

        return [
            'id'              => (int) $permohonan->id,
            'jalur'           => $surat ? 'tte' : 'biasa',
            'surat_tte_id'    => $surat?->id,
            'surat'           => $this->namaFormat((int) $permohonan->id_surat),
            'format_surat_id' => (int) $permohonan->id_surat,
            'status'          => $status,
            'status_label'    => PermohonanSurat::STATUS_PERMOHONAN[$status] ?? null,
            'tahap'           => $surat?->tahap->value,
            'posisi'          => $surat ? $surat->tahap->posisiWarga($surat->dusun, $permohonan->alasan) : $this->posisiBiasa($permohonan),
            'dusun'           => $surat?->dusun,
            'nomor'           => $surat?->nomor,
            'tanggal_tte'     => $this->tanggal($surat?->tanggal_tte),
            'bisa_diperbaiki' => $status === PermohonanSurat::BELUM_LENGKAP,
            'bisa_dibatalkan' => in_array($status, [PermohonanSurat::BELUM_LENGKAP, PermohonanSurat::SEDANG_DIPERIKSA], true)
                && (! $surat || in_array($surat->tahap, [Tahap::MENUNGGU_KADUS, Tahap::DITOLAK_KADUS, Tahap::ANTREAN_ADMIN], true)),
            'bisa_diunduh'    => (bool) $surat?->tahap->berTte(),
            'diajukan'        => $this->waktu($permohonan->created_at),
        ];
    }

    /**
     * Posisi surat jalur biasa, memakai status permohonan bawaan (langkah sama dengan jalur e-Surat: 2 admin, 3 tanda
     * tangan, 4 selesai, 0 dibatalkan/perlu dilengkapi).
     *
     * @return array{label: string, langkah: int, keterangan: string}
     */
    private function posisiBiasa(PermohonanSurat $permohonan): array
    {
        return match ((int) $permohonan->status) {
            PermohonanSurat::BELUM_LENGKAP         => ['label' => 'Perlu Dilengkapi', 'langkah' => 0, 'keterangan' => trim('Admin desa meminta permohonan dilengkapi. ' . (string) $permohonan->keterangan)],
            PermohonanSurat::SEDANG_DIPERIKSA      => ['label' => 'Diperiksa Admin', 'langkah' => 2, 'keterangan' => 'Permohonan sedang diperiksa admin desa.'],
            PermohonanSurat::MENUNGGU_TANDA_TANGAN => ['label' => 'Menunggu Tanda Tangan', 'langkah' => 3, 'keterangan' => 'Surat sudah dibuat dan menunggu tanda tangan.'],
            PermohonanSurat::SIAP_DIAMBIL          => ['label' => 'Siap Diambil', 'langkah' => 4, 'keterangan' => 'Surat siap diambil di kantor desa.'],
            PermohonanSurat::SUDAH_DIAMBIL         => ['label' => 'Sudah Diambil', 'langkah' => 4, 'keterangan' => 'Surat sudah diambil.'],
            default                                => ['label' => 'Dibatalkan', 'langkah' => 0, 'keterangan' => 'Permohonan dibatalkan.'],
        };
    }

    /**
     * @return list<int>
     */
    private function idFormatTte(): array
    {
        if (! TitikSuratModul::bolehAktif()) {
            return [];
        }

        return SuratTteFormat::aktif()->pluck('format_surat_id')->map(static fn ($id): int => (int) $id)->all();
    }

    private function jalurTte(int $formatId): bool
    {
        return in_array($formatId, $this->idFormatTte(), true);
    }

    /**
     * Format yang boleh diajukan warga: sama dengan daftar Buat Surat di Layanan Mandiri.
     */
    private function formatMandiri(int $id): FormatSurat
    {
        $format = FormatSurat::kunci(0)->siapCetak()->mandiri()->find($id);
        if (! $format instanceof FormatSurat) {
            $this->gagal('Format surat ini tidak bisa diajukan lewat aplikasi.', 404);
        }

        return $format;
    }

    /**
     * Isian form yang diisi warga (tanpa isian pengantar yang diisi kadus/admin).
     *
     * @return list<array<string, mixed>>
     */
    private function isianWarga(FormatSurat $format): array
    {
        $kecuali = array_map('strtolower', IsianFormat::KODE_TANPA_WARGA);
        $hasil   = [];

        foreach ((array) json_decode(is_string($format->getRawOriginal('kode_isian')) ? $format->getRawOriginal('kode_isian') : json_encode($format->kode_isian)) as $item) {
            if (empty($item->nama) || in_array(strtolower((string) ($item->kode ?? '')), $kecuali, true)) {
                continue;
            }

            $pilihan = null;
            if (($item->tipe ?? '') === 'select-manual') {
                $pilihan = array_values(array_map('strval', (array) ($item->pilihan ?? [])));
            } elseif (($item->tipe ?? '') === 'select-otomatis' && ($item->refrensi ?? '') === 'tweb_wil_clusterdesa') {
                $pilihan = Wilayah::dusun()->orderBy('dusun')->pluck('dusun')->map(static fn ($d): string => (string) $d)->unique()->values()->all();
            }

            $hasil[] = [
                'kunci'     => IsianFormat::kunci((string) $item->nama),
                'label'     => $item->nama,
                'tipe'      => $item->tipe ?? 'text',
                'deskripsi' => $item->deskripsi ?? null,
                'wajib'     => (string) ($item->required ?? '0') === '1',
                'pilihan'   => $pilihan,
            ];
        }

        return $hasil;
    }

    /**
     * @return array<string, string>
     */
    private function isianValid(FormatSurat $format, array $masukan): array
    {
        $hasil  = [];
        $galat  = [];

        foreach ($this->isianWarga($format) as $isian) {
            $nilai = $masukan[$isian['kunci']] ?? null;
            $nilai = is_scalar($nilai) ? trim(strip_tags((string) $nilai)) : '';

            if ($isian['wajib'] && $nilai === '') {
                $galat[$isian['kunci']] = [$isian['label'] . ' wajib diisi.'];

                continue;
            }
            if (mb_strlen($nilai) > 1000) {
                $galat[$isian['kunci']] = [$isian['label'] . ' terlalu panjang.'];

                continue;
            }
            if ($nilai !== '' && is_array($isian['pilihan']) && $isian['pilihan'] !== [] && ! in_array($nilai, $isian['pilihan'], true)) {
                $galat[$isian['kunci']] = [$isian['label'] . ' harus salah satu pilihan yang tersedia.'];

                continue;
            }

            $hasil[$isian['kunci']] = $nilai;
        }

        if ($galat !== []) {
            abort(response()->json(['message' => 'Isian belum lengkap.', 'errors' => $galat], 422));
        }

        return $hasil;
    }

    /**
     * @return list<int>
     */
    private function idSyarat(FormatSurat $format): array
    {
        $syarat = $format->syarat_surat;
        $syarat = is_string($syarat) ? json_decode($syarat, true) : $syarat;

        $hasil = [];
        foreach ((array) $syarat as $id) {
            if (is_scalar($id) && (int) $id > 0) {
                $hasil[] = (int) $id;
            }
        }

        return array_values(array_unique($hasil));
    }

    /**
     * Syarat format beserta dokumen warga yang cocok (untuk dipilih saat mengajukan).
     *
     * @return list<array<string, mixed>>
     */
    private function daftarSyarat(FormatSurat $format): array
    {
        $ids = $this->idSyarat($format);
        if ($ids === []) {
            return [];
        }

        $nama = SyaratSurat::whereIn('ref_syarat_id', $ids)->pluck('ref_syarat_nama', 'ref_syarat_id');

        return array_map(static fn (int $id): array => ['id' => $id, 'nama' => $nama[$id] ?? null], $ids);
    }

    /**
     * Syarat permohonan dalam format inti {id_syarat: id_dokumen}. Dokumen harus milik pemohon dan berjenis syarat
     * yang sama; syarat yang tidak diisi ditandai "bawa bukti fisik ke kantor desa" (-1), seperti sebelum Tahap 1.
     *
     * @param array<int|string, mixed> $masukan
     *
     * @return array<string, string>
     */
    private function syaratPermohonan(FormatSurat $format, array $masukan, int $idPend): array
    {
        $hasil = [];
        $galat = [];

        foreach ($this->idSyarat($format) as $id) {
            $dokumenId = $masukan[$id] ?? $masukan[(string) $id] ?? null;
            if ($dokumenId === null || $dokumenId === '' || (int) $dokumenId === -1) {
                $hasil[(string) $id] = '-1';

                continue;
            }

            $ada = Dokumen::where('id', (int) $dokumenId)->where('id_pend', $idPend)->where('id_syarat', $id)->where('enabled', 1)->hidup()->exists();
            if (! $ada) {
                $galat['syarat.' . $id] = ['Dokumen tidak ditemukan atau jenis syaratnya tidak sesuai.'];

                continue;
            }

            $hasil[(string) $id] = (string) (int) $dokumenId;
        }

        if ($galat !== []) {
            abort(response()->json(['message' => 'Dokumen syarat tidak valid.', 'errors' => $galat], 422));
        }

        return $hasil;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function syaratTersimpan(PermohonanSurat $permohonan): array
    {
        $tersimpan = $permohonan->syarat;
        $tersimpan = is_string($tersimpan) ? (json_decode($tersimpan, true) ?: []) : (array) $tersimpan;
        $format    = FormatSurat::find($permohonan->id_surat);
        $hasil     = [];

        foreach ($format ? $this->daftarSyarat($format) : [] as $item) {
            $nilai   = (string) ($tersimpan[(string) $item['id']] ?? '-1');
            $dokumen = (int) $nilai > 0 ? Dokumen::where('id', (int) $nilai)->where('id_pend', $permohonan->id_pemohon)->first() : null;

            $hasil[] = $item + [
                'dokumen_id'   => $dokumen ? (int) $dokumen->id : null,
                'dokumen'      => $dokumen?->nama,
                'bukti_fisik'  => $dokumen === null,
            ];
        }

        return $hasil;
    }

    /**
     * @return array<string, string>
     */
    private function isianTersimpan(PermohonanSurat $permohonan): array
    {
        $format = FormatSurat::find($permohonan->id_surat);
        $isian  = (array) $permohonan->isian_form;
        $hasil  = [];

        foreach ($format ? $this->isianWarga($format) : [] as $item) {
            if (array_key_exists($item['kunci'], $isian) && is_scalar($isian[$item['kunci']])) {
                $hasil[$item['kunci']] = (string) $isian[$item['kunci']];
            }
        }

        return $hasil;
    }

    private function namaFormat(?int $id): ?string
    {
        static $cache = [];

        return $id ? ($cache[$id] ??= DB::table('tweb_surat_format')->where('id', $id)->value('nama')) : null;
    }
}
