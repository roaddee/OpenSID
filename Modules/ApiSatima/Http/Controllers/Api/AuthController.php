<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 * Modul API Satima: API /api/satima/v1 untuk aplikasi Android (Pintu Desa).
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

namespace Modules\ApiSatima\Http\Controllers\Api;

use App\Models\Wilayah;
use App\Services\MasaAktifAkunService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Modules\ApiSatima\Models\ApiPerangkat;
use Modules\ApiSatima\Models\ApiStaf;
use Modules\ApiSatima\Models\ApiWarga;
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

class AuthController extends ApiController
{
    /**
     * Batas percobaan masuk per IP + identitas sebelum 429.
     */
    public const MAKS_PERCOBAAN = 5;

    public const JEDA_DETIK = 60;

    /**
     * Masuk warga dengan NIK + PIN Layanan Mandiri.
     */
    public function warga(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nik'       => ['required', 'digits:16'],
            'pin'       => ['required', 'string', 'max:100'],
            'perangkat' => ['required', 'string', 'max:100'],
        ]);

        $kunci = $this->batasi($request, 'warga|' . $data['nik']);

        $user = ApiWarga::query()->whereRelation('penduduk', 'nik', $data['nik'])->first();
        if (! $user instanceof ApiWarga || (int) $user->aktif !== 1 || ! Auth::guard('penduduk')->getProvider()->validateCredentials($user, ['password' => $data['pin']])) {
            return $this->salah($kunci, 'NIK atau PIN salah, atau akun belum aktif.');
        }

        RateLimiter::clear($kunci);

        // Akun yang wajib ganti PIN mendapat token terbatas: hanya boleh POST warga/pin (lalu menerima token penuh).
        if ((int) $user->ganti_pin === 1) {
            return $this->terbitkan($user, ['ganti-pin'], $data['perangkat'], ['tipe' => 'warga', 'wajib_ganti_pin' => true], 1);
        }

        return $this->terbitkan($user, ['warga'], $data['perangkat'], ['tipe' => 'warga', 'wajib_ganti_pin' => false]);
    }

    /**
     * Masuk semua akun pengguna OpenSID yang aktif dengan nama pengguna + kata sandi. Absen hanya untuk akun yang
     * terhubung ke perangkat desa aktif (peran 'perangkat').
     */
    public function staf(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username'  => ['required', 'string', 'max:100'],
            'password'  => ['required', 'string', 'max:255'],
            'perangkat' => ['required', 'string', 'max:100'],
        ]);

        $kunci = $this->batasi($request, 'staf|' . Str::lower($data['username']));

        $user = ApiStaf::where('username', $data['username'])->first();
        if (! $user instanceof ApiStaf || ! Auth::guard('admin')->getProvider()->validateCredentials($user, ['password' => $data['password']])) {
            return $this->salah($kunci, 'Nama pengguna atau kata sandi salah.');
        }

        try {
            $pesanMasaAktif = (new MasaAktifAkunService())->checkAndDeactivateIfInactive($user);
        } catch (Throwable) {
            $pesanMasaAktif = null;
        }

        if ($pesanMasaAktif || (int) $user->fresh()->active !== 1) {
            return $this->salah($kunci, $pesanMasaAktif ?: 'Nama pengguna atau kata sandi salah.');
        }

        RateLimiter::clear($kunci);

        if ($user->two_factor_enabled) {
            return $this->pesan('Akun dengan verifikasi dua langkah (2FA) belum bisa masuk lewat aplikasi. Gunakan akun lain atau web.', 403);
        }

        // Peran boleh kosong: semua akun aktif boleh masuk, hak tiap fitur (surat, absen) diperiksa di endpoint-nya.
        return $this->terbitkan($user, ['staf'], $data['perangkat'], ['tipe' => 'staf', 'peran' => $this->peranStaf($user)]);
    }

    public function saya(Request $request): JsonResponse
    {
        $user  = $request->user();
        $token = $user->currentAccessToken();

        if ($user instanceof ApiWarga) {
            $this->akunWargaGantiPin($request);

            return $this->ok([
                'tipe'      => 'warga',
                'nama'      => $user->penduduk?->nama,
                'nik'       => $user->penduduk?->nik,
                'peran'     => ['warga'],
                'wajib_ganti_pin' => ! $user->tokenCan('warga'),
                'perangkat' => $token?->name,
                'berlaku'   => $this->waktu($token?->expires_at),
            ]);
        }

        $staf = $this->akunStaf($request);

        return $this->ok([
            'tipe'      => 'staf',
            'nama'      => $staf->nama,
            'username'  => $staf->username,
            'grup'      => $staf->userGrup?->nama,
            'peran'     => $this->peranStaf($staf),
            'dusun'     => $this->dusunStaf($staf),
            'perangkat' => $token?->name,
            'berlaku'   => $this->waktu($token?->expires_at),
        ]);
    }

    /**
     * Keluar: cabut token perangkat ini.
     */
    public function keluar(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        if ($token) {
            ApiPerangkat::where('token_id', $token->id)->delete();
            $token->delete();
        }

        return $this->pesan('Token perangkat ini sudah dicabut.');
    }

    /**
     * Daftarkan / perbarui token FCM perangkat ini (notifikasi push).
     */
    public function fcm(Request $request): JsonResponse
    {
        $data = $request->validate([
            'fcm_token' => ['required', 'string', 'max:255'],
            'platform'  => ['nullable', 'string', 'max:20'],
        ]);

        $token = $request->user()->currentAccessToken();
        ApiPerangkat::updateOrCreate(['token_id' => $token->id], ['fcm_token' => $data['fcm_token'], 'platform' => $data['platform'] ?? 'android']);

        return $this->pesan('Token notifikasi tersimpan.');
    }

    /**
     * Nama dusun yang boleh dilihat akun berwilayah terbatas; null = semua dusun.
     *
     * @return list<string>|null
     */
    private function dusunStaf(ApiStaf $staf): ?array
    {
        if (! $staf->batasi_wilayah) {
            return null;
        }

        $id = array_filter(array_map('intval', (array) ($staf->akses_wilayah ?? [])));

        return $id === [] ? [] : Wilayah::whereIn('id', $id)->pluck('dusun')->filter()->unique()->values()->all();
    }

    private function batasi(Request $request, string $identitas): string
    {
        $kunci = 'satima-api-masuk|' . $request->ip() . '|' . $identitas;

        if (RateLimiter::tooManyAttempts($kunci, self::MAKS_PERCOBAAN)) {
            $detik = RateLimiter::availableIn($kunci);
            abort(response()->json(['message' => "Terlalu banyak percobaan masuk. Coba lagi dalam {$detik} detik.", 'retry_after' => $detik], 429, ['Retry-After' => $detik]));
        }

        return $kunci;
    }

    private function salah(string $kunci, string $pesan): JsonResponse
    {
        RateLimiter::hit($kunci, self::JEDA_DETIK);

        return $this->pesan($pesan, 401);
    }
}
