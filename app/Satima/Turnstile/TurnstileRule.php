<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

namespace App\Satima\Turnstile;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class TurnstileRule implements ValidationRule
{
    /**
     * Tetap dijalankan walau isian kosong, supaya pesannya jelas.
     */
    public bool $implicit = true;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            $fail('Verifikasi keamanan belum selesai. Tunggu tanda centang Cloudflare muncul, lalu tekan tombol lagi.');

            return;
        }

        $hasil = Turnstile::verifikasi(is_string($value) ? $value : null, request()->ip());

        if ($hasil === true) {
            return;
        }

        if ($hasil === null) {
            Turnstile::aturCadangan();
            $fail('Verifikasi Cloudflare sedang tidak bisa dihubungi. Silakan isi kode captcha di bawah, lalu coba lagi.');

            return;
        }

        $fail('Verifikasi keamanan Cloudflare gagal atau kedaluwarsa. Silakan coba lagi.');
    }
}
