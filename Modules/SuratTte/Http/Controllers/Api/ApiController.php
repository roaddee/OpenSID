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

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\SuratTte\Database\Seeders\ModulSeeder;
use Modules\SuratTte\Models\ApiStaf;
use Modules\SuratTte\Models\ApiWarga;
use Modules\SuratTte\Services\AksesKadus;
use Modules\SuratTte\Services\AlurDesa;
use Symfony\Component\HttpKernel\Exception\HttpException;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Dasar controller API Surat TTE (/api/satima/v1). Jawaban selalu JSON: {"data": ...} atau {"message": ...}.
 */
abstract class ApiController extends Controller
{
    public const MASA_TOKEN_HARI = 180;

    protected function ok(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status);
    }

    protected function pesan(string $pesan, int $status = 200, array $tambahan = []): JsonResponse
    {
        return response()->json(['message' => $pesan] + $tambahan, $status);
    }

    protected function gagal(string $pesan, int $status = 422): never
    {
        throw new HttpException($status, $pesan);
    }

    protected function akunWarga(Request $request): ApiWarga
    {
        $user = $request->user();
        if ($user instanceof ApiWarga && ! $user->tokenCan('warga') && $user->tokenCan('ganti-pin')) {
            abort(response()->json(['message' => 'PIN Anda harus diganti dulu.', 'wajib_ganti_pin' => true], 403));
        }
        if (! $user instanceof ApiWarga || ! $user->tokenCan('warga') || (int) $user->aktif !== 1) {
            $this->gagal('Hanya untuk akun warga (Layanan Mandiri).', 403);
        }

        return $user;
    }

    /**
     * Akun warga, termasuk token terbatas 'ganti-pin' (akun yang wajib mengganti PIN sebelum memakai aplikasi).
     */
    protected function akunWargaGantiPin(Request $request): ApiWarga
    {
        $user = $request->user();
        if (! $user instanceof ApiWarga || ! ($user->tokenCan('warga') || $user->tokenCan('ganti-pin')) || (int) $user->aktif !== 1) {
            $this->gagal('Hanya untuk akun warga (Layanan Mandiri).', 403);
        }

        return $user;
    }

    /**
     * Batas ukuran unggahan (KB) untuk validasi Laravel: ukuran terkecil dari batas server dan batas modul.
     */
    protected function batasUnggahKb(int $maksMb = 5): int
    {
        $server = function_exists('max_upload') ? (int) max_upload() : 0;
        $modul  = $maksMb * 1024 * 1024;

        return (int) floor(($server > 0 ? min($server, $modul) : $modul) / 1024);
    }

    protected function akunStaf(Request $request): ApiStaf
    {
        $user = $request->user();
        if (! $user instanceof ApiStaf || ! $user->tokenCan('staf') || (int) $user->active !== 1) {
            $this->gagal('Hanya untuk akun perangkat desa.', 403);
        }

        return $user;
    }

    /**
     * Akses staf dihitung ulang setiap permintaan dari hak akses grup (bukan dari token), jadi perubahan hak akses
     * langsung berlaku tanpa menerbitkan token baru.
     */
    protected function stafBoleh(Request $request, string $slug, string $akses = 'b'): ApiStaf
    {
        $user = $this->akunStaf($request);
        if (! can('b', $slug, user: $user) || ($akses !== 'b' && ! can($akses, $slug, user: $user))) {
            $this->gagal('Akun Anda tidak punya hak akses untuk ini.', 403);
        }

        return $user;
    }

    /**
     * @return list<string>
     */
    protected function peranStaf(ApiStaf $user): array
    {
        $peran = [];
        // Peran persuratan hanya ada di alur kadus + e-Surat; di alur standar surat diproses lewat web.
        if (AlurDesa::pakaiKadus()) {
            if (can('b', ModulSeeder::SLUG_KADUS, user: $user)) {
                $peran[] = 'kadus';
            }
            if (can('b', ModulSeeder::SLUG_DAFTAR, user: $user)) {
                $peran[] = 'admin';
            }
            if (can('b', ModulSeeder::SLUG_ARSIP, user: $user)) {
                $peran[] = 'arsip';
            }
        }
        // Tahap 4: akun yang terhubung ke perangkat desa aktif boleh masuk aplikasi untuk absen dan profil,
        // walau tidak punya hak akses menu Surat TTE.
        if ($user->pamong_id && \App\Models\Pamong::where('pamong_id', $user->pamong_id)->where('pamong_status', 1)->exists()) {
            $peran[] = 'perangkat';
        }

        return $peran;
    }

    protected function akses(): AksesKadus
    {
        return new AksesKadus();
    }

    /**
     * Halaman hasil: {item, halaman, per_halaman, total}. Parameter query: halaman (bawaan 1), per_halaman (1–100,
     * bawaan 20). Urutan diatur pemanggil.
     *
     * @return array<string, mixed>
     */
    protected function paginasi(Request $request, mixed $query, callable $peta): array
    {
        $per   = min(100, max(1, (int) $request->query('per_halaman', 20)));
        $hasil = $query->paginate($per, ['*'], 'halaman', max(1, (int) $request->query('halaman', 1)));

        return [
            'item'        => collect($hasil->items())->map($peta)->values()->all(),
            'halaman'     => $hasil->currentPage(),
            'per_halaman' => $hasil->perPage(),
            'total'       => $hasil->total(),
        ];
    }

    /**
     * Simpan gambar unggahan ke folder publik desa sebagai webp (seperti unggahan web inti), kembalikan nama berkas.
     * Bila GD tidak ada, berkas asli disimpan apa adanya.
     */
    protected function simpanGambar(\Illuminate\Http\UploadedFile $berkas, string $lokasi, string $nama): string
    {
        $folder = FCPATH . $lokasi;
        if (! is_dir($folder)) {
            mkdir($folder, 0755, true);
        }

        $dasar    = (namafile($nama) ?: 'gambar') . '_' . \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6));
        $ekstensi = strtolower($berkas->getClientOriginalExtension() ?: (string) $berkas->extension()) ?: 'jpg';
        $asli     = $dasar . '.' . $ekstensi;
        $berkas->move($folder, $asli);

        if ($ekstensi === 'webp' || ! extension_loaded('gd')) {
            return $asli;
        }

        try {
            \Spatie\Image\Image::useImageDriver('gd')->loadFile($folder . $asli)->format('webp')->save($folder . $dasar . '.webp');
            @unlink($folder . $asli);

            return $dasar . '.webp';
        } catch (\Throwable) {
            return $asli;
        }
    }

    protected function tanggal(mixed $nilai): ?string
    {
        return $nilai ? \Carbon\Carbon::parse($nilai)->format('Y-m-d') : null;
    }

    protected function waktu(mixed $nilai): ?string
    {
        return $nilai ? \Carbon\Carbon::parse($nilai)->toIso8601String() : null;
    }

    /**
     * @param list<string>         $kemampuan
     * @param array<string, mixed> $profil
     */
    protected function terbitkan(ApiStaf|ApiWarga $user, array $kemampuan, string $perangkat, array $profil, int $masaHari = self::MASA_TOKEN_HARI): JsonResponse
    {
        $token = $user->createToken(mb_substr(strip_tags($perangkat), 0, 100), $kemampuan, now()->addDays($masaHari));

        return $this->ok([
            'token'   => $token->plainTextToken,
            'berlaku' => $this->waktu($token->accessToken->expires_at),
        ] + $profil, 201);
    }
}
