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

use App\Models\FormatSurat;
use App\Models\Modul;
use App\Models\SettingAplikasi;
use App\Repositories\SettingAplikasiRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\SuratTte\Database\Seeders\ModulSeeder;
use Modules\SuratTte\Exceptions\AlurSuratException;
use Modules\SuratTte\Models\SuratTteFormat;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Alur surat desa, dipilih SEKALI per desa oleh super admin (Pengaturan Surat > tab Alur Surat):
 * - standar: alur bawaan OpenSID, admin langsung memproses (bawaan instalasi baru);
 * - kadus  : verifikasi kepala dusun + e-Surat kabupaten (desa di Bali).
 *
 * Alur yang berlaku = setelan `satima_surat_tte_aktif` (1 = kadus). Kunci pilihan = `satima_alur_surat_kunci`
 * (JSON: alur, waktu, oleh). Keduanya tidak bisa diubah lewat form pengaturan biasa.
 */
class AlurDesa
{
    public const STANDAR = 'standar';
    public const KADUS   = 'kadus';

    public const SETELAN_AKTIF = 'satima_surat_tte_aktif';
    public const SETELAN_KUNCI = 'satima_alur_surat_kunci';

    public const LABEL = [
        self::STANDAR => 'Standar OpenSID',
        self::KADUS   => 'Verifikasi Kepala Dusun + e-Surat',
    ];

    /**
     * Kode provinsi yang memakai alur kadus (Bali).
     */
    private const PROVINSI_KADUS = '51';

    /**
     * Menu yang hanya berguna di alur kadus.
     */
    public const MENU_KADUS = [
        ModulSeeder::SLUG_KADUS,
        ModulSeeder::SLUG_PENGANTAR,
        ModulSeeder::SLUG_DAFTAR,
        ModulSeeder::SLUG_ARSIP,
        ModulSeeder::SLUG_FORMAT,
    ];

    private const NAMA_INDUK = [
        self::STANDAR => 'Layanan Satima',
        self::KADUS   => 'Surat TTE Kabupaten',
    ];

    public static function pakaiKadus(): bool
    {
        return (bool) setting(self::SETELAN_AKTIF);
    }

    public static function berlaku(): string
    {
        return self::pakaiKadus() ? self::KADUS : self::STANDAR;
    }

    /**
     * @return array{alur: string, waktu: ?string, oleh: ?string}|null null = desa belum memilih
     */
    public static function kunci(): ?array
    {
        $kunci = json_decode((string) SettingAplikasi::where('key', self::SETELAN_KUNCI)->value('value'), true);

        return is_array($kunci) && isset(self::LABEL[$kunci['alur'] ?? '']) ? $kunci + ['waktu' => null, 'oleh' => null] : null;
    }

    /**
     * Pilihan super admin. Hanya sekali: setelah terkunci ditolak.
     */
    public static function pilih(string $alur, string $oleh): void
    {
        self::pastikanAlur($alur);

        DB::transaction(static function () use ($alur, $oleh): void {
            // Kunci baris: dua permintaan bersamaan tidak boleh sama-sama berhasil.
            SettingAplikasi::where('key', self::SETELAN_KUNCI)->lockForUpdate()->first();
            if (self::kunci() !== null) {
                throw new AlurSuratException('Alur surat desa sudah dikunci dan tidak bisa diubah.');
            }

            self::simpan($alur, $oleh);
        });

        self::terapkan($alur);
    }

    /**
     * Koreksi salah pilih oleh pengelola server (artisan satima:alur-surat). Kembali ke standar ditolak bila sudah ada
     * surat di alur kadus, kecuali dipaksa (mis. situs demo hasil salinan data desa lain).
     */
    public static function koreksi(string $alur, bool $paksa = false): void
    {
        self::pastikanAlur($alur);

        $jumlah = self::jumlahSuratKadus();
        if ($alur === self::STANDAR && $jumlah > 0 && ! $paksa) {
            throw new AlurSuratException("Sudah ada {$jumlah} surat di alur kepala dusun + e-Surat, jadi alur tidak bisa dikembalikan ke standar.");
        }

        DB::transaction(static fn () => self::simpan($alur, 'pengelola server'));
        self::terapkan($alur);
    }

    /**
     * Dipanggil seeder pada setiap migrasi. Desa yang sudah memakai alur kadus tetap memakainya; di Bali langsung
     * terkunci. Desa lain memakai alur standar sampai super admin memilih.
     */
    public static function selaraskan(): void
    {
        $aktif = (bool) SettingAplikasi::where('key', self::SETELAN_AKTIF)->value('value');
        $kunci = self::kunci();
        $alur  = $kunci['alur'] ?? ($aktif ? self::KADUS : self::STANDAR);

        if ($kunci === null && $aktif && self::diBali()) {
            self::simpan(self::KADUS, 'otomatis saat pembaruan');
        }

        self::terapkan($alur);
    }

    public static function jumlahSuratKadus(): int
    {
        return Schema::hasTable('satima_surat_tte') ? DB::table('satima_surat_tte')->where('config_id', identitas('id'))->count() : 0;
    }

    private static function diBali(): bool
    {
        return str_starts_with((string) bilangan((string) identitas('kode_propinsi')), self::PROVINSI_KADUS);
    }

    private static function pastikanAlur(string $alur): void
    {
        if (! isset(self::LABEL[$alur])) {
            throw new AlurSuratException('Pilihan alur surat tidak dikenal.');
        }
    }

    private static function simpan(string $alur, string $oleh): void
    {
        // Zona waktu desa: perintah artisan berjalan di zona bawaan server.
        $waktu = now(setting('timezone') ?: config('app.timezone'))->format('Y-m-d H:i:s');
        $kunci = json_encode(['alur' => $alur, 'waktu' => $waktu, 'oleh' => $oleh], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        SettingAplikasi::where('key', self::SETELAN_AKTIF)->update(['value' => $alur === self::KADUS ? '1' : '0']);
        SettingAplikasi::where('key', self::SETELAN_KUNCI)->update(['value' => $kunci]);
    }

    /**
     * Sesuaikan menu dan isian form surat dengan alur (idempoten).
     */
    private static function terapkan(string $alur): void
    {
        $kadus = $alur === self::KADUS;

        Modul::whereIn('slug', self::MENU_KADUS)->update(['hidden' => $kadus ? Modul::SHOW : Modul::HIDDEN]);
        // Nama buatan desa sendiri tidak ditimpa.
        Modul::where('slug', ModulSeeder::SLUG_INDUK)->whereIn('modul', self::NAMA_INDUK)->update(['modul' => self::NAMA_INDUK[$alur]]);

        self::sesuaikanIsian($kadus);

        (new SettingAplikasiRepository())->flushCache();
        cache()->flush();
    }

    private static function sesuaikanIsian(bool $kadus): void
    {
        if ($kadus) {
            $usaha = FormatSurat::withoutGlobalScopes()->where('config_id', identitas('id'))->where('url_surat', 'sistem-surat-keterangan-usaha')->value('id');
            if ($usaha) {
                IsianFormat::pastikan((int) $usaha, [IsianFormat::isianDusunUsaha()]);
            }
            SuratTteFormat::aktif()->pluck('format_surat_id')->each(static fn ($id) => IsianFormat::pastikan((int) $id, IsianFormat::isianPengantar()));

            return;
        }

        IsianFormat::lepaskan([IsianFormat::KODE_DUSUN_USAHA, ...IsianFormat::KODE_TANPA_WARGA]);
    }
}
