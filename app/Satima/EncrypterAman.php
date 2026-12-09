<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

namespace App\Satima;

use Illuminate\Encryption\Encrypter;

/**
 * Encrypter yang tidak pernah membuat objek dari data terenkripsi.
 *
 * Di 2607 pengaman ini ada di helper decrypt() (donjo-app/helpers/illuminate_helper.php).
 * Mulai 2709 helper decrypt() adalah milik Laravel dan memanggil Encrypter::decrypt() dengan
 * unserialize penuh, jadi pengamannya dipindah ke encrypter itu sendiri.
 *
 * Alasan: semua pemanggil encrypt() di OpenSID hanya mengenkripsi angka/teks/array. Bila APP_KEY
 * bocor (mis. situs pernah dibobol), unserialize biasa membuka jalan PHP object injection.
 * Data skalar & array tetap dikembalikan seperti biasa; payload berisi objek (O:/C:)
 * dikembalikan sebagai teks mentah, tidak pernah di-unserialize.
 *
 * Fitur Laravel yang memakai encrypter di 2709 tidak butuh objek: cookie (tanpa serialize),
 * cast `encrypted*` Eloquent (unserialize=false), dan sesi terenkripsi (yang di-unserialize di
 * sini hanya string payload sesi; isi sesi di-unserialize terpisah oleh Session\Store).
 */
class EncrypterAman extends Encrypter
{
    /**
     * Bungkus encrypter bawaan dengan kunci, cipher, dan kunci lama yang sama.
     */
    public static function dari(Encrypter $asal): self
    {
        $aman = new self($asal->getKey(), $asal->cipher);
        $aman->previousKeys($asal->getPreviousKeys());

        return $aman;
    }

    /**
     * {@inheritDoc}
     */
    public function decrypt($payload, $unserialize = true)
    {
        $raw = parent::decrypt($payload, false);

        return $unserialize ? self::unserializeAman($raw) : $raw;
    }

    /**
     * Unserialize hanya untuk skalar & array (tanpa kelas apa pun).
     */
    public static function unserializeAman(mixed $raw): mixed
    {
        if ($raw === 'N;') {
            return null;
        }

        // Hanya skalar & array yang di-unserialize; objek (O:/C:) dibiarkan sebagai teks mentah.
        if (! is_string($raw) || ! preg_match('/^(?:[idsb]:|a:\d+:\{)/', $raw)) {
            return $raw;
        }

        $hasil = @unserialize($raw, ['allowed_classes' => false]);

        return ($hasil === false && $raw !== 'b:0;') ? $raw : $hasil;
    }
}
