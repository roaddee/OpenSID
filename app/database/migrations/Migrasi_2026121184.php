<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa). Lisensi GPL V3.
 */

use App\Traits\Migrator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/*
 * Satima: lanjutan Migrasi_2026121183. Di database lama (Kekeran, MySQL 8 mode ketat) kolom
 * log_notifikasi_mandiri.device masih NOT NULL tanpa nilai bawaan sehingga simpan notifikasi
 * (MY_Controller::kirim_notifikasi_penduduk, mis. saat admin membuka Periksa) tetap gagal galat 1364.
 *
 * Migrasi ini memeriksa SEMUA kolom tabel tersebut: setiap kolom NOT NULL tanpa nilai bawaan yang
 * tidak diisi oleh inti saat menyimpan notifikasi dijadikan boleh NULL, dengan tipe kolom aslinya.
 * Nama kolom information_schema diberi alias eksplisit karena MySQL 8 mengembalikan nama kolom
 * berhuruf besar (COLUMN_NAME), yang membuat pluck('column_name') pada migrasi sebelumnya kosong.
 */
return new class () extends Migration {
    use Migrator;

    /**
     * Kolom yang selalu diisi inti saat menyimpan notifikasi, jadi tidak perlu diubah.
     */
    private const KOLOM_DIISI_INTI = ['id', 'id_user_mandiri', 'config_id', 'judul', 'isi', 'payload', 'read', 'created_at', 'updated_at'];

    public function up(): void
    {
        $tabel = 'log_notifikasi_mandiri';

        if (! Schema::hasTable($tabel)) {
            return;
        }

        $kolom = DB::select(
            'SELECT COLUMN_NAME AS nama, COLUMN_TYPE AS tipe, EXTRA AS ekstra, COLUMN_COMMENT AS komentar
               FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
                AND IS_NULLABLE = ? AND COLUMN_DEFAULT IS NULL',
            [DB::getDatabaseName(), $tabel, 'NO']
        );

        foreach ($kolom as $baris) {
            $nama = (string) $baris->nama;

            if (in_array(strtolower($nama), self::KOLOM_DIISI_INTI, true) || stripos((string) $baris->ekstra, 'auto_increment') !== false) {
                continue;
            }

            $komentar = (string) $baris->komentar !== '' ? ' COMMENT ' . DB::getPdo()->quote((string) $baris->komentar) : '';

            try {
                DB::statement("ALTER TABLE `{$tabel}` MODIFY `{$nama}` {$baris->tipe} NULL DEFAULT NULL{$komentar}");
            } catch (Throwable $e) {
                Log::error("Satima: gagal mengubah {$tabel}.{$nama} menjadi boleh NULL: " . $e->getMessage());
            }
        }
    }
};
