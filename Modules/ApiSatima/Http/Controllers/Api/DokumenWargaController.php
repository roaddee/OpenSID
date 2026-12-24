<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 * API Satima untuk aplikasi Android (Tahap 1): dokumen warga (syarat surat).
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

namespace Modules\ApiSatima\Http\Controllers\Api;

use App\Enums\StatusEnum;
use App\Models\Dokumen;
use App\Models\Penduduk;
use App\Models\SyaratSurat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Modules\ApiSatima\Models\ApiWarga;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Dokumen warga = tabel `dokumen` inti dengan id_pend milik warga (menu Layanan Mandiri > Dokumen). Dokumen yang
 * diunggah admin (dok_warga = 0) hanya bisa dilihat. Kepala keluarga bisa membagikan dokumen ke anggota KK (baris
 * anak dengan id_parent), sama dengan web.
 */
class DokumenWargaController extends ApiController
{
    public const JENIS_BERKAS = ['jpg', 'jpeg', 'png', 'pdf'];

    public const MAKS_MB = 5;

    /**
     * Jenis syarat surat (ref_syarat_surat).
     */
    public function syarat(Request $request): JsonResponse
    {
        $this->akunWarga($request);

        return $this->ok(SyaratSurat::orderBy('ref_syarat_id')->get()->map(static fn ($s): array => [
            'id'   => (int) $s->ref_syarat_id,
            'nama' => $s->ref_syarat_nama,
        ])->values());
    }

    public function daftar(Request $request): JsonResponse
    {
        $warga = $this->akunWarga($request);
        $query = Dokumen::where('id_pend', $warga->id_pend)->where('enabled', 1)->hidup();

        if ($request->filled('syarat')) {
            $query->where('id_syarat', (int) $request->query('syarat'));
        }

        return $this->ok($query->orderByDesc('tgl_upload')->get()->map(fn (Dokumen $d): array => $this->ringkas($d))->values());
    }

    public function detail(Request $request, int $id): JsonResponse
    {
        $warga   = $this->akunWarga($request);
        $dokumen = $this->milik($warga, $id);

        return $this->ok($this->ringkas($dokumen) + [
            'dibagikan_ke' => $dokumen->id_parent ? [] : $this->anggotaBerbagi($dokumen),
        ]);
    }

    public function tambah(Request $request): JsonResponse
    {
        $warga = $this->akunWarga($request);
        $data    = $this->validasi($request, true);
        $anggota = $this->anggotaValid($warga, $data['anggota_kk'] ?? []);
        $nama    = $this->simpanBerkas($data['berkas'], $data['nama']);

        $isian = [
            'nama'       => $data['nama'],
            'id_syarat'  => (int) $data['id_syarat'],
            'id_pend'    => (int) $warga->id_pend,
            'satuan'     => $nama,
            'kategori'   => 1,
            'tipe'       => 1,
            'attr'       => [],
            'tahun'      => (int) date('Y'),
            'dok_warga'  => StatusEnum::YA,
            'enabled'    => 1,
            'status'     => StatusEnum::YA,
            'keterangan' => null,
        ];

        $dokumen = Dokumen::create($isian + ['created_by' => $warga->id_pend, 'updated_by' => $warga->id_pend]);

        foreach ($anggota as $idPend) {
            Dokumen::create(['id_parent' => $dokumen->id, 'id_pend' => $idPend] + $isian + ['created_by' => $warga->id_pend, 'updated_by' => $warga->id_pend]);
        }

        return $this->ok($this->ringkas($dokumen->fresh()), 201);
    }

    /**
     * Ubah nama/jenis/berkas/anggota KK. Dikirim sebagai POST multipart (PHP tidak membaca berkas pada PUT).
     */
    public function ubah(Request $request, int $id): JsonResponse
    {
        $warga   = $this->akunWarga($request);
        $dokumen = $this->milik($warga, $id);
        if ((int) $dokumen->dok_warga !== StatusEnum::YA || $dokumen->id_parent) {
            $this->gagal('Dokumen ini tidak dapat diubah oleh warga.', 403);
        }

        $data  = $this->validasi($request, false);
        $baru  = $request->has('anggota_kk') ? $this->anggotaValid($warga, $data['anggota_kk'] ?? []) : null;
        $ubah  = [
            'nama'       => $data['nama'],
            'id_syarat'  => (int) $data['id_syarat'],
            'updated_by' => $warga->id_pend,
        ];
        if (($data['berkas'] ?? null) instanceof UploadedFile) {
            $ubah['satuan'] = $this->simpanBerkas($data['berkas'], $data['nama']);
        }

        // Model inti menghapus berkas lama saat 'satuan' berubah (boot updating).
        $dokumen->update($ubah);

        if ($baru !== null) {
            $lama = Dokumen::where('id_parent', $dokumen->id)->pluck('id_pend')->map(static fn ($v): int => (int) $v)->all();

            Dokumen::where('id_parent', $dokumen->id)->whereIn('id_pend', array_diff($lama, $baru))->get()->each->delete();
            Dokumen::where('id_parent', $dokumen->id)->whereIn('id_pend', array_intersect($lama, $baru))->update([
                'nama' => $dokumen->nama, 'id_syarat' => $dokumen->id_syarat, 'satuan' => $dokumen->satuan, 'updated_by' => $warga->id_pend,
            ]);
            foreach (array_diff($baru, $lama) as $idPend) {
                Dokumen::create([
                    'id_parent' => $dokumen->id, 'id_pend' => $idPend, 'nama' => $dokumen->nama, 'id_syarat' => $dokumen->id_syarat,
                    'satuan'    => $dokumen->satuan, 'kategori' => 1, 'tipe' => 1, 'attr' => [], 'tahun' => (int) date('Y'),
                    'dok_warga' => StatusEnum::YA, 'enabled' => 1, 'status' => StatusEnum::YA, 'created_by' => $warga->id_pend, 'updated_by' => $warga->id_pend,
                ]);
            }
        } else {
            Dokumen::where('id_parent', $dokumen->id)->update(['nama' => $dokumen->nama, 'id_syarat' => $dokumen->id_syarat, 'satuan' => $dokumen->satuan]);
        }

        return $this->ok($this->ringkas($dokumen->fresh()));
    }

    public function hapus(Request $request, int $id): JsonResponse
    {
        $warga   = $this->akunWarga($request);
        $dokumen = $this->milik($warga, $id);
        if ((int) $dokumen->dok_warga !== StatusEnum::YA) {
            $this->gagal('Dokumen ini tidak dapat dihapus oleh warga.', 403);
        }

        if ($dokumen->id_parent) {
            // Salinan dari kepala keluarga: hanya baris milik warga ini yang dihapus, berkas tetap.
            Dokumen::where('id', $dokumen->id)->delete();
        } else {
            Dokumen::where('id_parent', $dokumen->id)->delete();
            $dokumen->delete();
        }

        return $this->pesan('Dokumen dihapus.');
    }

    public function unduh(Request $request, int $id): BinaryFileResponse
    {
        $warga   = $this->akunWarga($request);
        $dokumen = $this->milik($warga, $id);
        $berkas  = $dokumen->satuan ? FCPATH . LOKASI_DOKUMEN . basename((string) $dokumen->satuan) : null;

        if (! $berkas || ! is_file($berkas)) {
            $this->gagal('Berkas dokumen tidak ditemukan.', 404);
        }

        return response()->download($berkas, basename($berkas), ['Content-Type' => $this->mime($berkas)]);
    }

    /**
     * @return array<string, mixed>
     */
    public function ringkas(Dokumen $dokumen): array
    {
        static $syarat = null;
        $syarat ??= SyaratSurat::pluck('ref_syarat_nama', 'ref_syarat_id')->all();

        return [
            'id'          => (int) $dokumen->id,
            'nama'        => $dokumen->nama,
            'syarat_id'   => $dokumen->id_syarat ? (int) $dokumen->id_syarat : null,
            'syarat'      => $syarat[$dokumen->id_syarat] ?? null,
            'jenis_berkas' => strtolower(pathinfo((string) $dokumen->satuan, PATHINFO_EXTENSION)) ?: null,
            'diunggah'    => $this->waktu($dokumen->tgl_upload),
            'bisa_diubah' => (int) $dokumen->dok_warga === StatusEnum::YA && ! $dokumen->id_parent,
            'dari_kepala_keluarga' => (bool) $dokumen->id_parent,
        ];
    }

    private function milik(ApiWarga $warga, int $id): Dokumen
    {
        $dokumen = Dokumen::where('id', $id)->where('id_pend', $warga->id_pend)->where('enabled', 1)->hidup()->first();
        if (! $dokumen instanceof Dokumen) {
            $this->gagal('Dokumen tidak ditemukan.', 404);
        }

        return $dokumen;
    }

    /**
     * @return array<string, mixed>
     */
    private function validasi(Request $request, bool $baru): array
    {
        $data = $request->validate([
            'nama'         => ['required', 'string', 'max:200'],
            'id_syarat'    => ['required', 'integer'],
            'berkas'       => [$baru ? 'required' : 'nullable', 'file', 'mimes:' . implode(',', self::JENIS_BERKAS), 'max:' . $this->batasUnggahKb(self::MAKS_MB)],
            'anggota_kk'   => ['nullable', 'array'],
            'anggota_kk.*' => ['nullable', 'integer'],
        ], [
            'berkas.mimes' => 'Berkas harus JPG, PNG, atau PDF.',
            'berkas.max'   => 'Ukuran berkas terlalu besar.',
        ]);

        if (! SyaratSurat::where('ref_syarat_id', (int) $data['id_syarat'])->exists()) {
            abort(response()->json(['message' => 'Jenis syarat tidak dikenal.', 'errors' => ['id_syarat' => ['Jenis syarat tidak dikenal.']]], 422));
        }

        $data['nama'] = trim(strip_tags((string) $data['nama']));
        if ($data['nama'] === '') {
            abort(response()->json(['message' => 'Nama dokumen wajib diisi.', 'errors' => ['nama' => ['Nama dokumen wajib diisi.']]], 422));
        }

        return $data;
    }

    private function simpanBerkas(UploadedFile $berkas, string $nama): string
    {
        $ekstensi = strtolower($berkas->getClientOriginalExtension() ?: $berkas->extension());
        if (! in_array($ekstensi, self::JENIS_BERKAS, true)) {
            $ekstensi = $berkas->extension();
        }

        $dasar = namafile($nama) ?: 'dokumen';
        $file  = $dasar . '_' . Str::lower(Str::random(6)) . '.' . $ekstensi;
        $berkas->move(FCPATH . LOKASI_DOKUMEN, $file);

        return $file;
    }

    /**
     * Hanya kepala keluarga yang boleh membagikan dokumen, dan hanya ke anggota KK-nya sendiri.
     *
     * @param array<int, mixed> $masukan
     *
     * @return list<int>
     */
    private function anggotaValid(ApiWarga $warga, array $masukan): array
    {
        $masukan = array_values(array_unique(array_map('intval', $masukan)));
        $masukan = array_values(array_filter($masukan, static fn (int $id): bool => $id > 0 && $id !== (int) $warga->id_pend));
        if ($masukan === []) {
            return [];
        }

        $saya = Penduduk::withoutGlobalScopes()->find($warga->id_pend);
        if (! $saya || (int) $saya->kk_level !== 1 || ! $saya->id_kk) {
            $this->gagal('Hanya kepala keluarga yang dapat membagikan dokumen ke anggota keluarga.', 403);
        }

        $sah = Penduduk::withoutGlobalScopes()->where('id_kk', $saya->id_kk)->whereIn('id', $masukan)->pluck('id')->map(static fn ($v): int => (int) $v)->all();
        if (count($sah) !== count($masukan)) {
            $this->gagal('Sebagian anggota yang dipilih bukan anggota keluarga Anda.', 422);
        }

        return $sah;
    }

    /**
     * @return list<array{id_pend: int, nama: string|null}>
     */
    private function anggotaBerbagi(Dokumen $dokumen): array
    {
        $ids = Dokumen::where('id_parent', $dokumen->id)->pluck('id_pend')->all();

        return Penduduk::withoutGlobalScopes()->whereIn('id', $ids)->get(['id', 'nama'])
            ->map(static fn ($p): array => ['id_pend' => (int) $p->id, 'nama' => $p->nama])->values()->all();
    }

    private function mime(string $berkas): string
    {
        return match (strtolower(pathinfo($berkas, PATHINFO_EXTENSION))) {
            'pdf'         => 'application/pdf',
            'png'         => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            default       => 'application/octet-stream',
        };
    }
}
