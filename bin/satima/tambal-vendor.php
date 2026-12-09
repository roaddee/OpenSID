<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 *
 * Tambal peringatan "Deprecated" PHP 8.2 – 8.5 di kode pihak ketiga (vendor/ dan overlay
 * storage/app/vendor/, yang disalin ke vendor/ oleh composer lewat extra.copy-file).
 *
 * Tambalan vendor hilang setiap kali `composer install/update`, jadi skrip ini idempoten dan
 * WAJIB dijalankan ulang sesudahnya, lalu hasilnya di-commit bersama vendor/:
 *
 *   php bin/satima/tambal-vendor.php          # terapkan
 *   php bin/satima/tambal-vendor.php --cek    # hanya laporkan, tidak menulis berkas
 *
 * Yang ditambal (semua lewat tokenizer PHP, bukan regex teks):
 *   1. #[\AllowDynamicProperties] pada kelas CodeIgniter 3 (properti dinamis: deprecated 8.2, Error di PHP 9)
 *   2. Parameter implicitly nullable `Tipe $x = null` → `?Tipe $x = null`        (deprecated 8.4)
 *   3. Interpolasi `"${var}"` → `"{$var}"`                                        (deprecated 8.2)
 *   4. Konstanta E_STRICT → 2048                                                  (deprecated 8.4)
 *   5. Cast (boolean)/(integer)/(double)/(binary) → (bool)/(int)/(float)/(string) (deprecated 8.5)
 *
 * Fungsi yang deprecated saat dipanggil (mis. imagedestroy(), curl_close() di 8.5) tidak diubah
 * di vendor; lihat SATIMA.md.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$akar    = dirname(__DIR__, 2);
$cekSaja = in_array('--cek', $argv, true);

$folderVendor = [$akar . '/vendor', $akar . '/storage/app/vendor'];
$folderCi3    = [$akar . '/vendor/codeigniter/framework/system', $akar . '/storage/app/vendor/codeigniter/framework/system'];

$jumlah = ['kelas_ci3' => 0, 'nullable' => 0, 'interpolasi' => 0, 'e_strict' => 0, 'cast' => 0];
$berkasBerubah = [];

foreach ($folderVendor as $folder) {
    if (! is_dir($folder)) {
        continue;
    }

    $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS));

    foreach ($iter as $berkas) {
        if ($berkas->getExtension() !== 'php') {
            continue;
        }

        $jalur = $berkas->getPathname();
        $asli  = file_get_contents($jalur);

        if ($asli === false || $asli === '') {
            continue;
        }

        $baru = tambalToken($asli, $jumlah);

        foreach ($folderCi3 as $ci3) {
            if (str_starts_with($jalur, $ci3 . '/')) {
                $baru = tambalKelasCi3($baru, $jumlah);
            }
        }

        if ($baru !== $asli) {
            $berkasBerubah[] = substr($jalur, strlen($akar) + 1);
            if (! $cekSaja) {
                file_put_contents($jalur, $baru);
            }
        }
    }
}

foreach ($jumlah as $jenis => $n) {
    printf("%-12s %d\n", $jenis, $n);
}
printf("%s %d berkas\n", $cekSaja ? 'Perlu ditambal:' : 'Ditambal:', count($berkasBerubah));

exit($cekSaja && $berkasBerubah !== [] ? 2 : 0);

/**
 * Tambalan 2–5 berbasis token. Hanya menyusun ulang teks token, tidak mengubah apa pun selain pola deprecated.
 */
function tambalToken(string $kode, array &$jumlah): string
{
    if (! preg_match('/null|\$\{|E_STRICT|\((?:boolean|integer|double|binary)\)/i', $kode)) {
        return $kode;
    }

    try {
        $token = token_get_all($kode);
    } catch (Throwable) {
        return $kode;
    }

    $teks = array_map(static fn ($t) => is_array($t) ? $t[1] : $t, $token);
    $n    = count($token);

    $jenis  = static fn (int $i) => is_array($token[$i]) ? $token[$i][0] : $token[$i];
    $abaikan = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];

    // --- 2. implicitly nullable: lacak daftar parameter function/fn ---
    for ($i = 0; $i < $n; $i++) {
        if (! in_array($jenis($i), [T_FUNCTION, T_FN], true)) {
            continue;
        }
        // cari '(' pembuka daftar parameter
        $j = $i + 1;
        while ($j < $n && $jenis($j) !== '(') {
            if ($jenis($j) === '{' || $jenis($j) === ';') {
                continue 2;
            }
            $j++;
        }
        $kedalaman = 0;
        $awalParam = $j + 1;
        for ($k = $j; $k < $n; $k++) {
            $t = $jenis($k);
            if ($t === '(' || $t === '[' || $t === '{' || $t === T_CURLY_OPEN || $t === T_DOLLAR_OPEN_CURLY_BRACES) {
                $kedalaman++;
            } elseif ($t === ')' || $t === ']' || $t === '}') {
                $kedalaman--;
            }
            if (($t === ',' && $kedalaman === 1) || $kedalaman === 0) {
                tambalParamNullable($token, $teks, $awalParam, $k, $abaikan, $jumlah);
                $awalParam = $k + 1;
            }
            if ($kedalaman === 0) {
                break;
            }
        }
    }

    // --- 3, 4, 5 ---
    for ($i = 0; $i < $n; $i++) {
        $t = $jenis($i);

        if ($t === T_DOLLAR_OPEN_CURLY_BRACES && isset($token[$i + 2]) && $jenis($i + 1) === T_STRING_VARNAME && $jenis($i + 2) === '}') {
            $teks[$i]     = '{$';
            $teks[$i + 1] = $token[$i + 1][1];
            $teks[$i + 2] = '}';
            $jumlah['interpolasi']++;
        } elseif ($t === T_STRING && $token[$i][1] === 'E_STRICT') {
            $sebelum = $i - 1;
            while ($sebelum >= 0 && in_array($jenis($sebelum), $abaikan, true)) {
                $sebelum--;
            }
            // bukan nama method/properti/konstanta kelas
            if ($sebelum < 0 || ! in_array($jenis($sebelum), [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_CONST, T_FUNCTION], true)) {
                $teks[$i] = '2048 /* E_STRICT */';
                $jumlah['e_strict']++;
            }
        } elseif (in_array($t, [T_BOOL_CAST, T_INT_CAST, T_DOUBLE_CAST, T_STRING_CAST], true)) {
            $bersih = strtolower(preg_replace('/\s+/', '', $token[$i][1]));
            $ganti  = ['(boolean)' => '(bool)', '(integer)' => '(int)', '(double)' => '(float)', '(binary)' => '(string)'][$bersih] ?? null;
            if ($ganti !== null) {
                $teks[$i] = $ganti;
                $jumlah['cast']++;
            }
        }
    }

    return implode('', $teks);
}

/**
 * Satu parameter (token $dari..$sampai, tanpa pemisah): `Tipe $x = null` → `?Tipe $x = null`.
 */
function tambalParamNullable(array $token, array &$teks, int $dari, int $sampai, array $abaikan, array &$jumlah): void
{
    $isi = [];
    for ($i = $dari; $i < $sampai; $i++) {
        $t = is_array($token[$i]) ? $token[$i][0] : $token[$i];
        if (! in_array($t, $abaikan, true)) {
            $isi[] = $i;
        }
    }

    // [modifier/atribut...] Tipe [&] [...] $var = null
    $posVar = null;
    foreach ($isi as $p => $i) {
        if (is_array($token[$i]) && $token[$i][0] === T_VARIABLE) {
            $posVar = $p;
            break;
        }
    }
    if ($posVar === null || ! isset($isi[$posVar + 2])) {
        return;
    }
    if ($token[$isi[$posVar + 1]] !== '=' || ! is_array($token[$isi[$posVar + 2]]) || strtolower($token[$isi[$posVar + 2]][1]) !== 'null' || isset($isi[$posVar + 3])) {
        return;
    }

    // mundur melewati & dan ... ke token tipe
    $p = $posVar - 1;
    while ($p >= 0 && (in_array($token[$isi[$p]], ['&'], true) || (is_array($token[$isi[$p]]) && in_array($token[$isi[$p]][0], [T_ELLIPSIS, T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG, T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG], true)))) {
        $p--;
    }
    if ($p < 0) {
        return;
    }

    $tipe = $token[$isi[$p]];
    if (! is_array($tipe) || ! in_array($tipe[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE, T_ARRAY, T_CALLABLE, T_STATIC], true)) {
        return;
    }
    if (in_array(strtolower($tipe[1]), ['mixed', 'null'], true)) {
        return;
    }

    // tipe gabungan / sudah nullable / interseksi → biarkan
    $sebelum = $p - 1 >= 0 ? $token[$isi[$p - 1]] : null;
    if (in_array($sebelum, ['?', '|', '&', ')'], true) || (is_array($sebelum) && in_array($sebelum[0], [T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG], true))) {
        return;
    }
    $sesudah = $token[$isi[$p + 1]] ?? null;
    if (in_array($sesudah, ['|'], true) || (is_array($sesudah) && $sesudah[0] === T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG)) {
        return;
    }

    $teks[$isi[$p]] = '?' . $teks[$isi[$p]];
    $jumlah['nullable']++;
}

/**
 * Tambalan 1: atribut AllowDynamicProperties di depan setiap deklarasi kelas CI3 (bukan trait/interface/enum).
 */
function tambalKelasCi3(string $kode, array &$jumlah): string
{
    $baris = explode("\n", $kode);

    foreach ($baris as $i => $isi) {
        if (! preg_match('/^(\s*)(?:(?:abstract|final)\s+)*class\s+[A-Za-z_]\w*/', $isi, $m)) {
            continue;
        }
        $j = $i - 1;
        while ($j >= 0 && trim($baris[$j]) === '') {
            $j--;
        }
        if ($j >= 0 && str_contains($baris[$j], 'AllowDynamicProperties')) {
            continue;
        }
        $baris[$i] = $m[1] . "#[\\AllowDynamicProperties]\n" . $isi;
        $jumlah['kelas_ci3']++;
    }

    return implode("\n", $baris);
}
