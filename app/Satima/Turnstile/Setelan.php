<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

namespace App\Satima\Turnstile;

/*
 * Setelan Cloudflare Turnstile (Pengaturan Aplikasi > Sistem). Dipakai migrasi Migrasi_2026122181 dan data awal
 * instalasi baru.
 */
class Setelan
{
    public const AKTIF  = 'cloudflare_turnstile';
    public const SITE   = 'cloudflare_turnstile_site_key';
    public const SECRET = 'cloudflare_turnstile_secret_key';

    /**
     * Kolom keterangan setting_aplikasi = varchar(200): jaga tiap keterangan di bawahnya.
     *
     * @return list<array<string, mixed>>
     */
    public static function daftar(): array
    {
        return [
            [
                'judul'      => 'Cloudflare Turnstile',
                'key'        => self::AKTIF,
                'value'      => 0,
                'keterangan' => 'Turnstile di form masuk & lupa sandi admin, menggantikan reCAPTCHA. Bila Cloudflare/internet bermasalah, otomatis kembali ke captcha 6 huruf.',
                'jenis'      => 'select-array',
                'option'     => json_encode(['1' => 'Ya', '0' => 'Tidak']),
                'attribute'  => json_encode(['class' => 'required']),
                'kategori'   => 'sistem',
            ],
            [
                'judul'      => 'Cloudflare Turnstile Site Key',
                'key'        => self::SITE,
                'value'      => '',
                'keterangan' => 'Site key widget Turnstile dari dasbor Cloudflare (Turnstile > Add widget), dengan domain situs desa terdaftar.',
                'jenis'      => 'text',
                'option'     => null,
                'attribute'  => json_encode(['maxlength' => 100, 'autocomplete' => 'off']),
                'kategori'   => 'sistem',
            ],
            [
                'judul'      => 'Cloudflare Turnstile Secret Key',
                'key'        => self::SECRET,
                'value'      => '',
                'keterangan' => 'Secret key widget Turnstile. Hanya disimpan di server desa.',
                'jenis'      => 'input-password',
                'option'     => null,
                'attribute'  => json_encode(['maxlength' => 100, 'autocomplete' => 'new-password']),
                'kategori'   => 'sistem',
            ],
        ];
    }
}
