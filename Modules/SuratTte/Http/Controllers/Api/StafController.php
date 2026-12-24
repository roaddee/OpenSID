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

use App\Models\LogSurat;
use App\Models\PermohonanSurat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\ApiSatima\Http\Controllers\Api\ApiController;
use Modules\ApiSatima\Models\ApiStaf;
use Modules\SuratTte\Database\Seeders\ModulSeeder;
use Modules\SuratTte\Enums\Tahap;
use Modules\SuratTte\Exceptions\AlurSuratException;
use Modules\SuratTte\Models\SuratTte;
use Modules\SuratTte\Services\AlurSurat;
use Modules\SuratTte\Services\RincianPermohonan;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * API perangkat desa. Hak akses mengikuti grup pengguna (menu modul), dusun mengikuti akses wilayah akun:
 * - kadus  (menu Antrean Kepala Dusun): antrean, setujui/tolak, register pengantar;
 * - admin  (menu Daftar Surat TTE)    : daftar surat, unduh, tandai dikirim, unggah PDF ber-TTE, batal cetak;
 * - arsip  (menu Arsip Surat TTE)     : arsip ber-TTE (dusun penentu + domisili warga), unduh.
 * Cetak surat (penyuntingan isi) tetap lewat halaman web.
 */
class StafController extends ApiController
{
    private AlurSurat $alur;

    public function __construct()
    {
        $this->alur = new AlurSurat();
    }

    // ---------------------------------------------------------------- kadus

    public function antrean(Request $request): JsonResponse
    {
        $user  = $this->stafBoleh($request, ModulSeeder::SLUG_KADUS);
        $tahap = Tahap::tryFrom((string) $request->query('tahap', Tahap::MENUNGGU_KADUS->value));

        $query = $this->dasar()
            ->where('satima_surat_tte.jalur', SuratTte::ONLINE)
            ->when($tahap, static fn ($q) => $q->where('satima_surat_tte.tahap', $tahap->value));
        $this->alur->akses()->saring($query, $user);

        return $this->ok($this->halaman($request, $query));
    }

    public function antreanDetail(Request $request, int $id): JsonResponse
    {
        $user  = $this->stafBoleh($request, ModulSeeder::SLUG_KADUS);
        $surat = $this->suratKadus($user, $id);

        $permohonan = PermohonanSurat::withoutGlobalScopes()->without(['penduduk', 'surat'])->find($surat->permohonan_id);
        $format     = DB::table('tweb_surat_format')->where('id', $surat->format_surat_id)->first(['nama', 'kode_isian']);
        [$boleh, $atasNama, $alasan] = $this->alur->akses()->bolehPutus($user, $surat);

        return $this->ok($this->ringkas($surat) + [
            'pemohon'     => RincianPermohonan::pemohon($surat),
            'isian'       => RincianPermohonan::isianTerbaca($format->kode_isian ?? null, (array) ($permohonan->isian_form ?? [])),
            'syarat'      => RincianPermohonan::syarat($permohonan),
            'keterangan'  => $permohonan?->keterangan,
            'no_hp_aktif' => $permohonan?->no_hp_aktif,
            'putaran'     => $surat->putaranKadus()->get()->map(fn ($p): array => [
                'putaran'           => $p->putaran,
                'status'            => $p->status,
                'nomor_pengantar'   => $p->nomor_pengantar,
                'tanggal_pengantar' => $this->tanggal($p->tanggal_pengantar),
                'alasan'            => $p->alasan,
                'atas_nama_kadus'   => (bool) $p->atas_nama_kadus,
                'diputus_pada'      => $this->waktu($p->diputus_pada),
            ])->values(),
            'boleh_putus' => $boleh && can('u', ModulSeeder::SLUG_KADUS, user: $user),
            'atas_nama'   => $atasNama,
            'alasan_tidak_boleh' => $boleh ? null : $alasan,
        ]);
    }

    /**
     * Unduh dokumen syarat yang diunggah warga untuk permohonan di antrean kadus.
     */
    public function antreanSyarat(Request $request, int $id, int $dokumen): BinaryFileResponse
    {
        $user       = $this->stafBoleh($request, ModulSeeder::SLUG_KADUS);
        $surat      = $this->suratKadus($user, $id);
        $permohonan = PermohonanSurat::withoutGlobalScopes()->without(['penduduk', 'surat'])->find($surat->permohonan_id);
        $berkas     = RincianPermohonan::dokumenSyarat($permohonan, $dokumen);

        if (! $berkas) {
            $this->gagal('Dokumen syarat tidak ditemukan.', 404);
        }

        return response()->download($berkas, basename($berkas));
    }

    public function setujui(Request $request, int $id): JsonResponse
    {
        $user  = $this->stafBoleh($request, ModulSeeder::SLUG_KADUS, 'u');
        $surat = $this->suratKadus($user, $id);
        $data  = $request->validate([
            'nomor_pengantar'   => ['required', 'string', 'max:100'],
            'tanggal_pengantar' => ['required', 'string', 'max:10'],
        ]);

        $peringatan = $this->jalankan(fn () => $this->alur->setujui($surat, $user, $data['nomor_pengantar'], $data['tanggal_pengantar']));

        return $this->ok($this->ringkas($surat->fresh()) + ['peringatan' => $peringatan ?: null]);
    }

    public function tolak(Request $request, int $id): JsonResponse
    {
        $user  = $this->stafBoleh($request, ModulSeeder::SLUG_KADUS, 'u');
        $surat = $this->suratKadus($user, $id);
        $data  = $request->validate(['alasan' => ['required', 'string', 'max:500']]);

        $this->jalankan(fn () => $this->alur->tolak($surat, $user, $data['alasan']));

        return $this->ok($this->ringkas($surat->fresh()));
    }

    public function register(Request $request): JsonResponse
    {
        $user  = $this->stafBoleh($request, ModulSeeder::SLUG_PENGANTAR);
        $tahun = (int) $request->query('tahun');
        $cari  = trim((string) $request->query('nomor_pengantar'));

        $query = $this->dasar()
            ->whereNotNull('satima_surat_tte.nomor_pengantar')
            ->when($tahun > 0, static fn ($q) => $q->whereYear('satima_surat_tte.tanggal_pengantar', $tahun))
            ->when($cari !== '', static fn ($q) => $q->where('satima_surat_tte.nomor_pengantar', 'like', '%' . $cari . '%'));
        $this->alur->akses()->saring($query, $user);

        return $this->ok($this->halaman($request, $query, 'satima_surat_tte.tanggal_pengantar'));
    }

    // ---------------------------------------------------------------- admin

    public function daftar(Request $request): JsonResponse
    {
        $user  = $this->stafBoleh($request, ModulSeeder::SLUG_DAFTAR);
        $tahap = Tahap::tryFrom((string) $request->query('tahap'));
        $jalur = (string) $request->query('jalur');

        $query = $this->dasar()
            ->whereNotIn('satima_surat_tte.tahap', [Tahap::MENUNGGU_KADUS->value, Tahap::DITOLAK_KADUS->value])
            ->when($tahap, static fn ($q) => $q->where('satima_surat_tte.tahap', $tahap->value))
            ->when(in_array($jalur, [SuratTte::ONLINE, SuratTte::OFFLINE], true), static fn ($q) => $q->where('satima_surat_tte.jalur', $jalur));
        $this->alur->akses()->saring($query, $user);

        return $this->ok($this->halaman($request, $query, 'satima_surat_tte.updated_at'));
    }

    public function detail(Request $request, int $id): JsonResponse
    {
        $user  = $this->stafBoleh($request, ModulSeeder::SLUG_DAFTAR);
        $surat = $this->suratAdmin($user, $id);

        return $this->ok($this->ringkas($surat) + [
            'pemohon' => RincianPermohonan::pemohon($surat),
            'riwayat' => $surat->jejak()->get()->map(fn ($log): array => [
                'aksi'    => $log->aksi,
                'dari'    => $log->dari,
                'ke'      => $log->ke,
                'catatan' => $log->catatan,
                'waktu'   => $this->waktu($log->created_at),
            ])->values(),
        ]);
    }

    /**
     * PDF arsip: ber-TTE bila sudah diunggah; ?versi=asli = PDF cetakan OpenSID untuk diunggah ke e-Surat.
     */
    public function unduh(Request $request, int $id): BinaryFileResponse
    {
        $user  = $this->stafBoleh($request, ModulSeeder::SLUG_DAFTAR);
        $surat = $this->suratAdmin($user, $id);
        $log   = $surat->log_surat_id ? LogSurat::whereNull('deleted_at')->find($surat->log_surat_id) : null;
        $nama  = $request->query('versi') === 'asli' && $surat->berkas_asli ? $surat->berkas_asli : $log?->nama_surat;

        return $this->berkas($log ? $nama : null);
    }

    public function tandai(Request $request, int $id): JsonResponse
    {
        $user  = $this->stafBoleh($request, ModulSeeder::SLUG_DAFTAR, 'u');
        $surat = $this->suratAdmin($user, $id);

        $this->jalankan(fn () => $this->alur->tandaiDikirim($surat, $user));

        return $this->ok($this->ringkas($surat->fresh()));
    }

    /**
     * Unggah PDF ber-TTE (multipart: berkas, tanggal_tte, alasan bila mengganti berkas).
     */
    public function unggah(Request $request, int $id): JsonResponse
    {
        $user  = $this->stafBoleh($request, ModulSeeder::SLUG_DAFTAR, 'u');
        $surat = $this->suratAdmin($user, $id);
        $data  = $request->validate([
            'berkas'      => ['required', 'file'],
            'tanggal_tte' => ['required', 'string', 'max:10'],
            'alasan'      => ['nullable', 'string', 'max:500'],
        ]);

        $peringatan = $this->jalankan(fn () => $this->alur->unggahTte($surat, $user, $request->file('berkas')->getRealPath(), $data['tanggal_tte'], $data['alasan'] ?? null));

        return $this->ok($this->ringkas($surat->fresh()) + ['peringatan' => $peringatan]);
    }

    public function batal(Request $request, int $id): JsonResponse
    {
        $user  = $this->stafBoleh($request, ModulSeeder::SLUG_DAFTAR, 'u');
        $surat = $this->suratAdmin($user, $id);
        $data  = $request->validate(['alasan' => ['required', 'string', 'max:500']]);

        $this->jalankan(fn () => $this->alur->batalCetak($surat, $user, $data['alasan']));

        return $this->ok($this->ringkas($surat->fresh()));
    }

    // ---------------------------------------------------------------- arsip

    public function arsip(Request $request): JsonResponse
    {
        $user  = $this->stafBoleh($request, ModulSeeder::SLUG_ARSIP);
        $cari  = trim((string) $request->query('nomor_pengantar'));
        $tahun = (int) $request->query('tahun');

        $query = $this->dasar()
            ->whereIn('satima_surat_tte.tahap', [Tahap::BER_TTE->value, Tahap::DIAMBIL->value])
            ->when($cari !== '', static fn ($q) => $q->where('satima_surat_tte.nomor_pengantar', 'like', '%' . $cari . '%'))
            ->when($tahun > 0, static fn ($q) => $q->whereYear('satima_surat_tte.tanggal_tte', $tahun));
        $this->alur->akses()->saringArsip($query, $user);

        return $this->ok($this->halaman($request, $query, 'satima_surat_tte.tanggal_tte'));
    }

    public function arsipUnduh(Request $request, int $id): BinaryFileResponse
    {
        $user  = $this->stafBoleh($request, ModulSeeder::SLUG_ARSIP);
        $surat = SuratTte::find($id);

        if (! $surat instanceof SuratTte || ! $surat->tahap->berTte() || ! $this->alur->akses()->bolehLihatArsip($user, $surat)) {
            $this->gagal('Surat tidak ditemukan.', 404);
        }

        return $this->berkas($surat->berkas_tte ?: LogSurat::whereNull('deleted_at')->where('id', $surat->log_surat_id)->value('nama_surat'));
    }

    // ---------------------------------------------------------------- bantu

    /**
     * Ringkasan beranda aplikasi perangkat (Tahap 4): jumlah surat yang menunggu tindakan sesuai peran akun.
     *
     * @return array<string, int>
     */
    public function ringkasanBeranda(ApiStaf $user): array
    {
        $hasil = [];
        if (can('b', ModulSeeder::SLUG_KADUS, user: $user)) {
            $q = $this->dasar()->where('satima_surat_tte.jalur', SuratTte::ONLINE)->where('satima_surat_tte.tahap', Tahap::MENUNGGU_KADUS->value);
            $this->alur->akses()->saring($q, $user);
            $hasil['antrean_kadus'] = $q->count();
        }
        if (can('b', ModulSeeder::SLUG_DAFTAR, user: $user)) {
            foreach ([Tahap::ANTREAN_ADMIN, Tahap::SIAP_TTE, Tahap::DIKIRIM_TTE] as $tahap) {
                $q = $this->dasar()->where('satima_surat_tte.tahap', $tahap->value);
                $this->alur->akses()->saring($q, $user);
                $hasil[$tahap->value] = $q->count();
            }
        }

        return $hasil;
    }

    private function dasar()
    {
        return SuratTte::query()
            ->select(['satima_surat_tte.*', 'p.nama as nama_penduduk', 'p.nik as nik_penduduk', 'f.nama as nama_surat'])
            ->leftJoin('tweb_penduduk as p', 'p.id', '=', 'satima_surat_tte.id_pend')
            ->leftJoin('tweb_surat_format as f', 'f.id', '=', 'satima_surat_tte.format_surat_id');
    }

    /**
     * @return array{item: list<array<string, mixed>>, halaman: int, per_halaman: int, total: int}
     */
    private function halaman(Request $request, $query, string $urut = 'satima_surat_tte.created_at'): array
    {
        $per  = min(100, max(1, (int) $request->query('per_halaman', 20)));
        $hasil = $query->orderByDesc($urut)->orderByDesc('satima_surat_tte.id')->paginate($per, ['*'], 'halaman', max(1, (int) $request->query('halaman', 1)));

        return [
            'item'        => collect($hasil->items())->map(fn (SuratTte $surat): array => $this->ringkas($surat))->values()->all(),
            'halaman'     => $hasil->currentPage(),
            'per_halaman' => $hasil->perPage(),
            'total'       => $hasil->total(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ringkas(SuratTte $surat): array
    {
        return [
            'id'                => $surat->id,
            'jalur'             => $surat->jalur,
            'tahap'             => $surat->tahap->value,
            'tahap_label'       => $surat->tahap->label(),
            'surat'             => $surat->nama_surat ?? DB::table('tweb_surat_format')->where('id', $surat->format_surat_id)->value('nama'),
            'penduduk'          => $surat->nama_penduduk ?? DB::table('tweb_penduduk')->where('id', $surat->id_pend)->value('nama'),
            'nik'               => $surat->nik_penduduk ?? DB::table('tweb_penduduk')->where('id', $surat->id_pend)->value('nik'),
            'dusun'             => $surat->dusun,
            'nomor'             => $surat->nomor,
            'nomor_pengantar'   => $surat->nomor_pengantar,
            'tanggal_pengantar' => $this->tanggal($surat->tanggal_pengantar),
            'tanggal_tte'       => $this->tanggal($surat->tanggal_tte),
            'tautan_verifikasi' => $surat->tautan_verifikasi,
            'diperbarui'        => $this->waktu($surat->updated_at),
        ];
    }

    private function suratKadus(ApiStaf $user, int $id): SuratTte
    {
        $surat = SuratTte::where('jalur', SuratTte::ONLINE)->find($id);
        if (! $surat instanceof SuratTte || ! $this->alur->akses()->bolehLihat($user, $surat)) {
            $this->gagal('Permohonan tidak ditemukan.', 404);
        }

        return $surat;
    }

    private function suratAdmin(ApiStaf $user, int $id): SuratTte
    {
        $surat = SuratTte::find($id);
        if (! $surat instanceof SuratTte || ! $this->alur->akses()->bolehLihat($user, $surat)) {
            $this->gagal('Surat tidak ditemukan.', 404);
        }

        return $surat;
    }

    private function jalankan(callable $aksi): mixed
    {
        try {
            return $aksi();
        } catch (AlurSuratException $e) {
            $this->gagal($e->getMessage(), 422);
        }
    }

    private function berkas(?string $nama): BinaryFileResponse
    {
        $berkas = $nama ? FCPATH . LOKASI_ARSIP . basename($nama) : null;
        if (! $berkas || ! is_file($berkas)) {
            $this->gagal('Berkas PDF tidak ditemukan.', 404);
        }

        return response()->download($berkas, basename($berkas), ['Content-Type' => 'application/pdf']);
    }
}
