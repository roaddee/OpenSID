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

namespace Modules\SuratTte\Console;

use App\Models\FormatSurat;
use App\Models\Migrasi;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\SuratTte\Database\Seeders\ModulSeeder;
use Modules\SuratTte\Models\SuratTteFormat;
use Modules\SuratTte\Services\AksesKadus;
use Modules\SuratTte\Services\AlurDesa;
use Modules\SuratTte\Services\IsianFormat;
use Modules\SuratTte\Services\PushAplikasi;
use Throwable;

/**
 * M7 — pemeriksaan kesiapan sebelum pilot (mis. di salinan situs Kekeran yang sudah diacak).
 *
 *   php artisan satima:periksa-surat-tte
 *
 * Hanya membaca; tidak mengubah apa pun. Kode keluar 1 bila ada GALAT (alur pasti tersendat).
 */
class PeriksaKesiapan extends Command
{
    protected $signature = 'satima:periksa-surat-tte';

    protected $description = 'Periksa kesiapan alur Surat TTE (e-Surat kabupaten): setelan, format, akun kepala dusun, hak akses, folder arsip.';

    private int $galat = 0;

    private int $peringatan = 0;

    public function handle(): int
    {
        $this->siapkanCodeIgniter();

        $this->info('Pemeriksaan kesiapan Surat TTE — ' . now()->format('d-m-Y'));
        $this->line('PHP ' . PHP_VERSION . ', VERSI_DATABASE ' . VERSI_DATABASE);
        $this->newLine();

        foreach (['dasar', 'format', 'kadus', 'staf', 'folder', 'push', 'pesan'] as $bagian) {
            try {
                $this->{'periksa' . ucfirst($bagian)}();
            } catch (Throwable $e) {
                $this->catat('GALAT', 'Pemeriksaan ' . $bagian . ' gagal: ' . $e->getMessage());
            }
            $this->newLine();
        }

        $this->line("Selesai: {$this->galat} galat, {$this->peringatan} peringatan.");

        return $this->galat > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function periksaDasar(): void
    {
        $this->comment('1. Dasar');

        $migrasi = Migrasi::where('versi_database', VERSI_DATABASE)->exists();
        $this->catat($migrasi ? 'OK' : 'GALAT', $migrasi ? 'Migrasi ' . VERSI_DATABASE . ' sudah dijalankan.' : 'Migrasi ' . VERSI_DATABASE . ' belum dijalankan: buka halaman admin sekali agar migrasi berjalan.');

        foreach (['satima_surat_tte', 'satima_surat_tte_format', 'satima_surat_kadus', 'satima_surat_tte_log', 'personal_access_tokens', 'satima_api_perangkat'] as $tabel) {
            if (! Schema::hasTable($tabel)) {
                $this->catat('GALAT', "Tabel {$tabel} belum ada.");
            }
        }

        $aktif = AlurDesa::pakaiKadus();
        $this->catat($aktif ? 'OK' : 'GALAT', $aktif ? 'Alur Surat TTE aktif.' : 'Desa memakai alur standar OpenSID: pemeriksaan ini hanya untuk alur kepala dusun + e-Surat (Pengaturan Surat > tab Alur Surat).');

        if ((int) setting('tte') === 1) {
            $this->catat('PERINGATAN', 'TTE bawaan OpenSID (BSrE) aktif. Surat jalur e-Surat yang belum diunggah bisa ikut tampil di Permohonan Surat milik Kepala Desa. Matikan bila TTE desa hanya lewat e-Surat kabupaten.');
        }

        foreach (['verifikasi_sekdes', 'verifikasi_kades'] as $kunci) {
            if ((int) setting($kunci) === 1) {
                $this->catat('INFO', "{$kunci} aktif: hanya berlaku untuk surat di luar jalur e-Surat (jalur e-Surat melewatinya).");
            }
        }
    }

    private function periksaFormat(): void
    {
        $this->comment('2. Format surat jalur e-Surat');

        $daftar = SuratTteFormat::with('formatSurat')->where('aktif', 1)->get();
        if ($daftar->isEmpty()) {
            $this->catat('GALAT', 'Belum ada format surat yang diaktifkan untuk jalur e-Surat (menu Format Surat TTE).');

            return;
        }

        foreach ($daftar as $setelan) {
            $format = $setelan->formatSurat;
            if (! $format instanceof FormatSurat) {
                $this->catat('GALAT', "Format surat id {$setelan->format_surat_id} tidak ditemukan.");

                continue;
            }

            $nama     = $format->nama;
            $template = strtolower((string) ($format->template_desa ?: $format->template));
            $kode     = collect((array) ($format->kode_isian ?? []))->map(static fn ($isian) => strtolower((string) ($isian->kode ?? '')));

            $this->catat('OK', "{$nama}: aktif" . ($setelan->pakai_kadus ? ', lewat kepala dusun' : ', tanpa kepala dusun') . ($setelan->isian_dusun ? ', dusun penentu dari isian ' . $setelan->isian_dusun : ', dusun penentu = domisili pemohon') . '.');

            if (! str_contains($template, '[format_nomor_surat]')) {
                $this->catat('PERINGATAN', "{$nama}: templat tidak memuat [format_nomor_surat], nomor e-Surat tidak akan tercetak.");
            }

            foreach ([IsianFormat::KODE_NOMOR_PENGANTAR, IsianFormat::KODE_TANGGAL_PENGANTAR] as $isian) {
                if (! $kode->contains(strtolower($isian))) {
                    $this->catat('PERINGATAN', "{$nama}: isian {$isian} belum ada di Pengaturan Surat.");
                } elseif (! str_contains($template, strtolower($isian))) {
                    $this->catat('PERINGATAN', "{$nama}: isian {$isian} belum dipasang di templat, nomor/tanggal pengantar tidak tercetak.");
                }
            }

            if ($setelan->isian_dusun && ! $kode->contains(strtolower($setelan->isian_dusun))) {
                $this->catat('GALAT', "{$nama}: isian dusun penentu {$setelan->isian_dusun} tidak ada di Pengaturan Surat, permohonan akan jatuh ke domisili pemohon.");
            }

            if (str_contains((string) $format->url_surat, 'keterangan-usaha') && ! $setelan->isian_dusun) {
                $this->catat('PERINGATAN', "{$nama}: surat keterangan usaha mestinya diputus kadus dusun lokasi usaha (pilih isian {$this->kodeUsaha()}).");
            }
        }
    }

    private function periksaKadus(): void
    {
        $this->comment('3. Kepala dusun');

        $akses = new AksesKadus();
        $dusun = Wilayah::whereNotNull('dusun')->where('dusun', '!=', '')->distinct()->orderBy('dusun')->pluck('dusun');

        foreach ($dusun as $nama) {
            $kadus = $akses->kadusUntukDusun($nama);
            if ($kadus->isEmpty()) {
                $this->catat('PERINGATAN', "Dusun {$nama}: belum ada akun kepala dusun (aktif, Batasi Wilayah ke dusun ini, hak Ubah menu Antrean Kepala Dusun). Permohonan dari dusun ini diputus admin atas nama kadus.");

                continue;
            }

            $this->catat('OK', "Dusun {$nama}: " . $kadus->pluck('username')->implode(', ') . '.');
        }

        // Akun yang tampak seperti kadus tapi tidak bisa memutus (hak akses kurang)
        foreach (User::where('active', 1)->where('batasi_wilayah', 1)->get() as $user) {
            $wilayah = $akses->dusunPengguna($user);
            if ($wilayah === null || $wilayah->isEmpty()) {
                $this->catat('PERINGATAN', "Akun {$user->username}: Batasi Wilayah aktif tapi belum ada wilayah yang dipilih.");

                continue;
            }

            if (! can('u', ModulSeeder::SLUG_KADUS, user: $user)) {
                $this->catat('PERINGATAN', "Akun {$user->username} (dusun {$wilayah->implode(', ')}): grupnya belum punya hak Ubah menu Antrean Kepala Dusun.");
            }

            if (! can('b', ModulSeeder::SLUG_ARSIP, user: $user)) {
                $this->catat('PERINGATAN', "Akun {$user->username}: grupnya belum dicentang menu Arsip Surat TTE.");
            }

            if ($wilayah->count() > 1) {
                $this->catat('INFO', "Akun {$user->username} memegang lebih dari satu dusun: {$wilayah->implode(', ')}.");
            }
        }
    }

    private function periksaStaf(): void
    {
        $this->comment('4. Admin dan Kepala Desa');

        $admin = User::where('active', 1)->where(static fn ($q) => $q->where('batasi_wilayah', 0)->orWhereNull('batasi_wilayah'))->get()
            ->filter(static fn (User $user): bool => can('u', ModulSeeder::SLUG_DAFTAR, user: $user));

        if ($admin->isEmpty()) {
            $this->catat('GALAT', 'Tidak ada akun aktif yang boleh mengelola Daftar Surat TTE (unggah PDF ber-TTE).');
        } else {
            $this->catat('OK', 'Pengelola Daftar Surat TTE: ' . $admin->pluck('username')->implode(', ') . '.');
        }

        foreach ($admin as $user) {
            if (! can('b', ModulSeeder::SLUG_ARSIP, user: $user)) {
                $this->catat('PERINGATAN', "Akun {$user->username}: belum punya akses menu Arsip Surat TTE.");
            }
        }

        $idKades = DB::table('tweb_desa_pamong')->where('jabatan_id', kades()?->id)->where('pamong_status', 1)->pluck('pamong_id');
        $kades   = User::where('active', 1)->whereIn('pamong_id', $idKades)->get();
        if ($kades->isEmpty()) {
            $this->catat('INFO', 'Belum ada akun pengguna yang terhubung ke pamong Kepala Desa.');
        }

        foreach ($kades as $user) {
            $boleh = can('b', ModulSeeder::SLUG_ARSIP, user: $user) || can('b', ModulSeeder::SLUG_DAFTAR, user: $user);
            $this->catat($boleh ? 'OK' : 'PERINGATAN', "Kepala Desa ({$user->username}): " . ($boleh ? 'bisa membuka Daftar/Arsip Surat TTE.' : 'belum punya akses Daftar atau Arsip Surat TTE.'));
        }
    }

    private function periksaFolder(): void
    {
        $this->comment('5. Folder');

        foreach ([LOKASI_ARSIP, 'storage/logs/'] as $folder) {
            $path = FCPATH . $folder;
            $boleh = is_dir($path) && is_writable($path);
            $this->catat($boleh ? 'OK' : 'GALAT', $folder . ($boleh ? ' bisa ditulis.' : ' tidak ada atau tidak bisa ditulis.'));
        }

        $batas = (int) (setting('satima_surat_tte_maks_mb') ?: 0);
        $php   = $this->keMb((string) ini_get('upload_max_filesize'));
        if ($batas > 0 && $php > 0 && $php < $batas) {
            $this->catat('PERINGATAN', "upload_max_filesize PHP ({$php} MB) lebih kecil dari batas unggah modul ({$batas} MB).");
        }
    }

    private function catat(string $tingkat, string $pesan): void
    {
        match ($tingkat) {
            'GALAT'      => ++$this->galat,
            'PERINGATAN' => ++$this->peringatan,
            default      => null,
        };

        $label = str_pad("[{$tingkat}]", 13);
        match ($tingkat) {
            'GALAT'      => $this->error($label . $pesan),
            'PERINGATAN' => $this->warn($label . $pesan),
            default      => $this->line($label . $pesan),
        };
    }

    private function kodeUsaha(): string
    {
        return IsianFormat::KODE_DUSUN_USAHA;
    }

    private function keMb(string $nilai): int
    {
        $angka = (int) $nilai;

        return match (strtoupper(substr(trim($nilai), -1))) {
            'G'     => $angka * 1024,
            'K'     => (int) ceil($angka / 1024),
            'M'     => $angka,
            default => (int) ceil($angka / 1048576),
        };
    }

    /**
     * Helper CodeIgniter (setting(), can(), kades()) perlu instance CI_Controller, sama seperti di API.
     */
    private function periksaPush(): void
    {
        $this->comment('6. Notifikasi push aplikasi Android');

        if (! PushAplikasi::tersedia()) {
            $this->catat('PERINGATAN', 'Modules/ApiSatima tidak terpasang: aplikasi Android dan push tidak tersedia.');

            return;
        }

        $kred = \Modules\ApiSatima\Services\PushSatima::kredensial();
        if ($kred === null) {
            $this->catat('PERINGATAN', 'Kredensial Firebase belum dipasang (' . \Modules\ApiSatima\Services\PushSatima::lokasiKredensial() . '): aplikasi berjalan tanpa notifikasi push.');

            return;
        }

        $perangkat = DB::table('satima_api_perangkat')->whereNotNull('fcm_token')->count();
        $this->catat('OK', "Firebase project {$kred['project_id']}; {$perangkat} perangkat aplikasi terdaftar untuk push. Uji: php artisan satima:uji-push --user=NAMA.");
    }

    private function periksaPesan(): void
    {
        $this->comment('7. Notifikasi WhatsApp & email perangkat desa');

        $pesan = \Modules\SuratTte\Services\Notifikasi\PesanSatima::class;
        foreach (['WhatsApp' => $pesan::waBelumSiap(), 'Email' => $pesan::emailBelumSiap()] as $kanal => $alasan) {
            $this->catat($alasan === null ? 'OK' : 'INFO', $kanal . ': ' . ($alasan ?? 'aktif.'));
        }

        $penerima = $pesan::penerima();
        $tanpa    = $penerima->filter(static fn ($p): bool => ! $p->nomor_wa && ! $p->email)->pluck('username')->all();
        $this->catat($tanpa === [] ? 'OK' : 'INFO', $penerima->count() . ' akun aktif; ' . ($tanpa === [] ? 'semua punya nomor WA atau email.' : 'tanpa nomor WA/email: ' . implode(', ', array_slice($tanpa, 0, 10)) . '.') . ' Uji: php artisan satima:uji-notifikasi --user=NAMA.');
    }

    private function siapkanCodeIgniter(): void
    {
        try {
            if (class_exists(\CI_Controller::class) && ! app()->bound(\CI_Controller::class)) {
                app()->make(\CI_Controller::class);
            }
        } catch (Throwable $e) {
            $this->warn('CodeIgniter gagal disiapkan: ' . $e->getMessage());
        }
    }
}
