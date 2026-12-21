<?php

namespace App\Satima\Versi;

/**
 * Satima: kode commit git yang sedang terpasang, untuk ditampilkan kecil di halaman masuk admin.
 * Dibaca langsung dari folder .git (tanpa menjalankan perintah git), jadi aman di hosting tanpa shell.
 * Mengembalikan null bila situs tidak dipasang lewat git atau .git tidak terbaca.
 */
class Commit
{
    private static ?string $pendek = null;
    private static bool $sudah     = false;

    public static function pendek(int $panjang = 7): ?string
    {
        if (! self::$sudah) {
            self::$sudah = true;

            try {
                $penuh        = self::baca(base_path('.git'));
                self::$pendek = $penuh ? substr($penuh, 0, 40) : null;
            } catch (\Throwable $e) {
                self::$pendek = null;
            }
        }

        return self::$pendek ? substr(self::$pendek, 0, $panjang) : null;
    }

    private static function baca(string $git): ?string
    {
        // Worktree / submodule: .git berupa berkas "gitdir: <jalur>"
        if (is_file($git)) {
            $isi = trim((string) @file_get_contents($git));
            if (! str_starts_with($isi, 'gitdir:')) {
                return null;
            }
            $git = trim(substr($isi, 7));
            if (! str_starts_with($git, '/') && ! preg_match('/^[A-Za-z]:[\\\\\/]/', $git)) {
                $git = base_path($git);
            }
        }

        $head = is_file($git . '/HEAD') ? trim((string) @file_get_contents($git . '/HEAD')) : '';
        if ($head === '') {
            return null;
        }

        // HEAD terlepas: langsung berisi hash
        if (! str_starts_with($head, 'ref:')) {
            return self::hash($head);
        }

        $ref = trim(substr($head, 4));
        if (is_file($git . '/' . $ref)) {
            return self::hash(trim((string) @file_get_contents($git . '/' . $ref)));
        }

        // Ref yang sudah dipadatkan (packed-refs)
        $packed = $git . '/packed-refs';
        if (is_file($packed)) {
            foreach (file($packed, FILE_IGNORE_NEW_LINES) ?: [] as $baris) {
                if ($baris !== '' && $baris[0] !== '#' && $baris[0] !== '^' && str_ends_with($baris, ' ' . $ref)) {
                    return self::hash(strtok($baris, ' '));
                }
            }
        }

        return null;
    }

    private static function hash(string $nilai): ?string
    {
        return preg_match('/^[0-9a-f]{40,64}$/', $nilai) ? $nilai : null;
    }
}
