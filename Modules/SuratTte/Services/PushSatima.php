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

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request as Psr7Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\SuratTte\Models\ApiPerangkat;
use Modules\SuratTte\Models\ApiStaf;
use Modules\SuratTte\Models\ApiWarga;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Notifikasi push ke aplikasi Android Satima lewat Firebase Cloud Messaging HTTP v1.
 *
 * Kredensial = berkas kunci akun layanan (service account) project Firebase milik desa/Satima, diletakkan di
 * desa/config/firebase-satima.json (di luar folder public/ dan ditolak .htaccess root). Tanpa berkas itu push
 * tidak aktif dan tidak ada yang dikirim. FCM bawaan OpenSID (kunci server lama milik OpenDesa) tidak dipakai.
 *
 * Pesan dikumpulkan selama permintaan dan dikirim sekali saat skrip selesai, paralel dengan batas waktu pendek,
 * supaya tindakan admin/warga tidak ikut gagal atau lambat karena Firebase.
 */
class PushSatima
{
    public const SALURAN = 'satima';

    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const KUNCI_CACHE = 'satima_fcm_akses';

    /** @var list<array{token: string, judul: string, isi: string, data: array<string, string>}> */
    private static array $antrean = [];

    private static bool $terdaftar = false;

    /** Untuk uji: ganti klien HTTP & lokasi kredensial. */
    public static ?ClientInterface $klien = null;

    public static ?string $lokasiKredensial = null;

    public static function lokasiKredensial(): string
    {
        if (self::$lokasiKredensial !== null) {
            return self::$lokasiKredensial;
        }

        $env = getenv('SATIMA_FCM_KREDENSIAL');
        if (is_string($env) && $env !== '') {
            return $env;
        }

        return (defined('DESAPATH') ? DESAPATH : base_path('desa') . DIRECTORY_SEPARATOR) . 'config' . DIRECTORY_SEPARATOR . 'firebase-satima.json';
    }

    /**
     * @return array{project_id: string, client_email: string, private_key: string, token_uri: string}|null
     */
    public static function kredensial(): ?array
    {
        $berkas = self::lokasiKredensial();
        if (! is_file($berkas) || ! is_readable($berkas)) {
            return null;
        }

        $json = json_decode((string) file_get_contents($berkas), true);
        if (! is_array($json) || ($json['type'] ?? '') !== 'service_account' || empty($json['project_id']) || empty($json['client_email']) || empty($json['private_key'])) {
            return null;
        }

        return [
            'project_id'   => (string) $json['project_id'],
            'client_email' => (string) $json['client_email'],
            'private_key'  => (string) $json['private_key'],
            'token_uri'    => (string) ($json['token_uri'] ?? 'https://oauth2.googleapis.com/token'),
        ];
    }

    public static function aktif(): bool
    {
        return self::kredensial() !== null;
    }

    /**
     * Ke semua perangkat warga (akun Layanan Mandiri milik penduduk ini).
     *
     * @param array<string, scalar|null> $data
     */
    public static function keWarga(int $idPend, string $judul, string $isi, array $data = []): int
    {
        if ($idPend <= 0 || ! self::aktif()) {
            return 0;
        }

        $akun = DB::table('tweb_penduduk_mandiri')->where('id_pend', $idPend)->pluck('id')->all();

        return self::antre(self::tokenFcm((new ApiWarga())->getMorphClass(), $akun), $judul, $isi, $data + ['peran' => 'warga']);
    }

    /**
     * Ke semua perangkat akun staf (tabel user).
     *
     * @param list<int>                  $userId
     * @param array<string, scalar|null> $data
     */
    public static function keStaf(array $userId, string $judul, string $isi, array $data = []): int
    {
        $userId = array_values(array_filter(array_map('intval', $userId)));
        if ($userId === [] || ! self::aktif()) {
            return 0;
        }

        return self::antre(self::tokenFcm((new ApiStaf())->getMorphClass(), $userId), $judul, $isi, $data + ['peran' => 'staf']);
    }

    /**
     * Akun staf aktif yang punya aplikasi terpasang dengan token FCM (untuk menyaring penerima berdasar hak akses).
     *
     * @return \Illuminate\Support\Collection<int, ApiStaf>
     */
    public static function stafBerAplikasi(): \Illuminate\Support\Collection
    {
        $id = ApiPerangkat::query()
            ->join('personal_access_tokens as pat', 'pat.id', '=', 'satima_api_perangkat.token_id')
            ->where('pat.tokenable_type', (new ApiStaf())->getMorphClass())
            ->whereNotNull('satima_api_perangkat.fcm_token')
            ->distinct()
            ->pluck('pat.tokenable_id')
            ->all();

        return $id === [] ? collect() : ApiStaf::whereIn('id', $id)->where('active', 1)->get();
    }

    /**
     * Dari daftar akun staf ini, mana yang benar-benar bisa menerima push (push aktif + aplikasi terpasang dengan token
     * FCM yang masih berlaku). Dipakai notifikasi WA/email untuk melewati penerima yang sudah mendapat push.
     *
     * @param list<int> $userId
     *
     * @return list<int>
     */
    public static function stafBerToken(array $userId): array
    {
        $userId = array_values(array_filter(array_map('intval', $userId)));
        if ($userId === [] || ! self::aktif()) {
            return [];
        }

        return ApiPerangkat::query()
            ->join('personal_access_tokens as pat', 'pat.id', '=', 'satima_api_perangkat.token_id')
            ->where('pat.tokenable_type', (new ApiStaf())->getMorphClass())
            ->whereIn('pat.tokenable_id', $userId)
            ->where(static fn ($q) => $q->whereNull('pat.expires_at')->orWhere('pat.expires_at', '>', now()))
            ->whereNotNull('satima_api_perangkat.fcm_token')
            ->distinct()
            ->pluck('pat.tokenable_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Apakah warga ini benar-benar bisa menerima push (push aktif + aplikasi warga terpasang dengan token FCM yang
     * masih berlaku). Dipakai notifikasi WA warga untuk melewati yang sudah mendapat push.
     */
    public static function wargaBerToken(int $idPend): bool
    {
        if ($idPend <= 0 || ! self::aktif()) {
            return false;
        }

        $akun = DB::table('tweb_penduduk_mandiri')->where('id_pend', $idPend)->pluck('id')->all();

        return self::tokenFcm((new ApiWarga())->getMorphClass(), $akun) !== [];
    }

    /**
     * Kirim sekarang juga (dipakai perintah uji); pesan antrean ikut terkirim.
     *
     * @return array{terkirim: int, gagal: list<string>}
     */
    public static function kirimSekarang(): array
    {
        $antrean      = self::$antrean;
        self::$antrean = [];

        return self::kirim($antrean);
    }

    /**
     * @param list<int> $id
     *
     * @return list<string>
     */
    private static function tokenFcm(string $tipe, array $id): array
    {
        if ($id === []) {
            return [];
        }

        return ApiPerangkat::query()
            ->join('personal_access_tokens as pat', 'pat.id', '=', 'satima_api_perangkat.token_id')
            ->where('pat.tokenable_type', $tipe)
            ->whereIn('pat.tokenable_id', $id)
            ->where(static fn ($q) => $q->whereNull('pat.expires_at')->orWhere('pat.expires_at', '>', now()))
            ->whereNotNull('satima_api_perangkat.fcm_token')
            ->distinct()
            ->pluck('satima_api_perangkat.fcm_token')
            ->all();
    }

    /**
     * @param list<string>               $token
     * @param array<string, scalar|null> $data
     */
    private static function antre(array $token, string $judul, string $isi, array $data): int
    {
        $judul = mb_substr(trim(strip_tags($judul)), 0, 100);
        $isi   = mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($isi))), 0, 400);
        $data  = array_map(static fn ($v): string => (string) $v, array_filter($data, static fn ($v): bool => $v !== null));

        foreach (array_unique($token) as $t) {
            self::$antrean[] = ['token' => $t, 'judul' => $judul, 'isi' => $isi, 'data' => $data];
        }

        if (self::$antrean !== [] && ! self::$terdaftar) {
            self::$terdaftar = true;
            register_shutdown_function(static function (): void {
                try {
                    self::kirimSekarang();
                } catch (Throwable $e) {
                    self::catat('pengiriman gagal: ' . $e->getMessage());
                }
            });
        }

        return count($token);
    }

    /**
     * @param list<array{token: string, judul: string, isi: string, data: array<string, string>}> $antrean
     *
     * @return array{terkirim: int, gagal: list<string>}
     */
    private static function kirim(array $antrean): array
    {
        $hasil = ['terkirim' => 0, 'gagal' => []];
        $kred  = self::kredensial();
        if ($antrean === [] || $kred === null) {
            return $hasil;
        }

        $akses = self::tokenAkses($kred);
        $url   = 'https://fcm.googleapis.com/v1/projects/' . rawurlencode($kred['project_id']) . '/messages:send';

        $permintaan = static function () use ($antrean, $akses, $url) {
            foreach ($antrean as $i => $p) {
                $body = json_encode(['message' => self::pesan($p)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                yield $i => new Psr7Request('POST', $url, ['Authorization' => 'Bearer ' . $akses, 'Content-Type' => 'application/json; charset=UTF-8'], $body);
            }
        };

        $kadaluwarsa = [];
        $pool        = new Pool(self::klien(), $permintaan(), [
            'concurrency' => 5,
            'fulfilled'   => static function (ResponseInterface $r) use (&$hasil): void {
                $hasil['terkirim']++;
            },
            'rejected' => static function ($alasan, $i) use (&$hasil, &$kadaluwarsa, $antrean): void {
                $respon = method_exists($alasan, 'getResponse') ? $alasan->getResponse() : null;
                $isi    = $respon ? (string) $respon->getBody() : '';
                if ($respon && in_array($respon->getStatusCode(), [400, 404], true) && preg_match('/UNREGISTERED|registration token is not a valid|Requested entity was not found/i', $isi)) {
                    $kadaluwarsa[] = $antrean[$i]['token'];
                }
                if ($respon && $respon->getStatusCode() === 401) {
                    Cache::forget(self::KUNCI_CACHE);
                }
                $hasil['gagal'][] = ($respon ? $respon->getStatusCode() . ' ' : '') . mb_substr($isi !== '' ? $isi : (string) $alasan->getMessage(), 0, 300);
            },
        ]);
        $pool->promise()->wait();

        if ($kadaluwarsa !== []) {
            ApiPerangkat::whereIn('fcm_token', array_unique($kadaluwarsa))->update(['fcm_token' => null]);
        }
        foreach ($hasil['gagal'] as $g) {
            self::catat($g);
        }

        return $hasil;
    }

    /**
     * @param array{token: string, judul: string, isi: string, data: array<string, string>} $p
     */
    private static function pesan(array $p): array
    {
        $pesan = [
            'token'        => $p['token'],
            'notification' => ['title' => $p['judul'], 'body' => $p['isi']],
            'android'      => [
                'priority'     => 'HIGH',
                'notification' => ['channel_id' => self::SALURAN, 'color' => '#047857', 'icon' => 'ic_notifikasi'],
            ],
        ];
        if ($p['data'] !== []) {
            $pesan['data'] = $p['data'];
        }

        return $pesan;
    }

    /**
     * Token akses OAuth2 dari JWT akun layanan (berlaku 1 jam; disimpan 50 menit).
     */
    private static function tokenAkses(array $kred): string
    {
        $simpan = Cache::get(self::KUNCI_CACHE);
        if (is_array($simpan) && ($simpan['email'] ?? '') === $kred['client_email'] && ! empty($simpan['token'])) {
            return $simpan['token'];
        }

        $respon = self::klien()->request('POST', $kred['token_uri'], [
            'form_params' => [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => self::jwt($kred),
            ],
        ]);
        $json  = json_decode((string) $respon->getBody(), true);
        $token = is_array($json) ? ($json['access_token'] ?? null) : null;
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Firebase tidak memberi token akses.');
        }

        Cache::put(self::KUNCI_CACHE, ['email' => $kred['client_email'], 'token' => $token], now()->addMinutes(50));

        return $token;
    }

    public static function jwt(array $kred, ?int $sekarang = null): string
    {
        $sekarang ??= time();
        $b64 = static fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');

        $kepala = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $klaim  = $b64(json_encode([
            'iss'   => $kred['client_email'],
            'scope' => self::SCOPE,
            'aud'   => $kred['token_uri'],
            'iat'   => $sekarang,
            'exp'   => $sekarang + 3600,
        ], JSON_UNESCAPED_SLASHES));

        $kunci = openssl_pkey_get_private($kred['private_key']);
        if ($kunci === false || ! openssl_sign($kepala . '.' . $klaim, $tanda, $kunci, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Kunci privat akun layanan Firebase tidak valid.');
        }

        return $kepala . '.' . $klaim . '.' . $b64($tanda);
    }

    private static function klien(): ClientInterface
    {
        return self::$klien ??= new Client(['timeout' => 6, 'connect_timeout' => 4, 'http_errors' => true]);
    }

    private static function catat(string $pesan): void
    {
        $pesan = 'SuratTte push: ' . $pesan;
        if (function_exists('log_message')) {
            log_message('error', $pesan);
        } else {
            error_log($pesan);
        }
    }
}
