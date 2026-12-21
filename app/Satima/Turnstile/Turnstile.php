<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

namespace App\Satima\Turnstile;

use App\Rules\CaptchaRule;
use GuzzleHttp\Client;
use Throwable;

/*
 * Cloudflare Turnstile sebagai pemeriksa utama "Anda bukan robot" di form masuk & lupa sandi admin, dengan captcha
 * gambar 6 huruf sebagai cadangan otomatis bila Cloudflare tidak bisa dijangkau (internet desa putus, Cloudflare
 * gangguan, peramban memblokir skripnya).
 *
 * Cadangan terjadi di dua tempat:
 * - peramban: skrip/widget Turnstile gagal dimuat atau galat -> form langsung menampilkan captcha gambar;
 * - server: token Turnstile ada tetapi server tidak bisa menghubungi Cloudflare -> sesi ditandai cadangan selama
 *   CADANGAN_DETIK, form dimuat ulang dengan captcha gambar.
 * Captcha gambar memang selalu diterima sebagai ganti Turnstile; tingkat pengamanannya sama dengan sebelum Turnstile
 * ada, ditambah batas salah masuk bawaan.
 */
class Turnstile
{
    public const VERIFY_URL     = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    public const SCRIPT_URL     = 'https://challenges.cloudflare.com/turnstile/v0/api.js';
    public const FIELD          = 'cf-turnstile-response';
    public const SESI_CADANGAN  = 'satima_turnstile_cadangan_sampai';
    public const CADANGAN_DETIK = 600;

    /**
     * Turnstile aktif bila setelannya dinyalakan dan kedua kunci terisi.
     */
    public static function aktif(): bool
    {
        return (bool) setting(Setelan::AKTIF)
            && static::siteKey() !== ''
            && static::secretKey() !== '';
    }

    /**
     * Turnstile dipakai pada permintaan ini: aktif dan sesi tidak sedang dialihkan ke captcha cadangan.
     */
    public static function dipakai(): bool
    {
        return static::aktif() && ! static::sedangCadangan();
    }

    /**
     * Aturan validasi pemeriksa manusia untuk form admin: token Turnstile, atau kode captcha bila peramban sudah
     * beralih ke cadangan (isian captcha_code terisi) atau Turnstile tidak dipakai.
     *
     * @return array<string, array>
     */
    public static function aturan(): array
    {
        if (static::dipakai() && blank(request('captcha_code'))) {
            return [self::FIELD => [new TurnstileRule()]];
        }

        return ['captcha_code' => ['required', new CaptchaRule()]];
    }

    public static function siteKey(): string
    {
        return trim((string) setting(Setelan::SITE));
    }

    public static function sedangCadangan(): bool
    {
        $sampai = (int) session(self::SESI_CADANGAN);

        if ($sampai > 0 && $sampai <= time()) {
            session()->forget(self::SESI_CADANGAN);

            return false;
        }

        return $sampai > 0;
    }

    public static function aturCadangan(): void
    {
        session([self::SESI_CADANGAN => time() + self::CADANGAN_DETIK]);
    }

    /**
     * Periksa token ke Cloudflare.
     *
     * @return bool|null true = lolos, false = ditolak Cloudflare, null = Cloudflare tidak bisa dihubungi / galat internal
     */
    public static function verifikasi(?string $token, ?string $ip = null): ?bool
    {
        $token = trim((string) $token);

        if ($token === '' || strlen($token) > 2048) {
            return false;
        }

        $form = [
            'secret'   => static::secretKey(),
            'response' => $token,
        ];

        if ($ip) {
            $form['remoteip'] = $ip;
        }

        try {
            $respon = (new Client(['timeout' => 6, 'connect_timeout' => 4]))
                ->post(self::VERIFY_URL, ['form_params' => $form, 'http_errors' => false]);
        } catch (Throwable $e) {
            logger()->warning('Turnstile: Cloudflare tidak bisa dihubungi, beralih ke captcha. ' . $e->getMessage());

            return null;
        }

        $data = json_decode((string) $respon->getBody(), true);

        if ($respon->getStatusCode() >= 500 || ! is_array($data) || ! array_key_exists('success', $data)) {
            logger()->warning('Turnstile: jawaban Cloudflare tidak terbaca (HTTP ' . $respon->getStatusCode() . '), beralih ke captcha.');

            return null;
        }

        if ($data['success'] === true) {
            return true;
        }

        $kode = (array) ($data['error-codes'] ?? []);

        if (in_array('internal-error', $kode, true)) {
            return null;
        }

        if (array_intersect($kode, ['missing-input-secret', 'invalid-input-secret'])) {
            // Salah setelan di sisi desa: jangan kunci admin di luar, pakai captcha.
            logger()->error('Turnstile: Secret Key ditolak Cloudflare (' . implode(', ', $kode) . '). Periksa Pengaturan Aplikasi.');

            return null;
        }

        return false;
    }

    protected static function secretKey(): string
    {
        return trim((string) setting(Setelan::SECRET));
    }
}
