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

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\SuratTte\Services\PushSatima;
use Throwable;

/**
 * Tahap 6b — uji notifikasi push aplikasi Satima.
 *
 *   php artisan satima:uji-push                      (periksa kredensial Firebase saja)
 *   php artisan satima:uji-push --user=admin          (kirim uji ke aplikasi perangkat desa dengan nama pengguna ini)
 *   php artisan satima:uji-push --nik=5103xxxxxxxxxxxx (kirim uji ke aplikasi warga dengan NIK ini)
 */
class UjiPush extends Command
{
    protected $signature = 'satima:uji-push {--user= : nama pengguna perangkat desa} {--nik= : NIK warga}';

    protected $description = 'Periksa kredensial Firebase Satima dan kirim notifikasi uji ke aplikasi Android.';

    public function handle(): int
    {
        try {
            if (class_exists(\CI_Controller::class) && ! app()->bound(\CI_Controller::class)) {
                app()->make(\CI_Controller::class);
            }
        } catch (Throwable) {
            // perintah ini tidak bergantung pada CodeIgniter
        }

        $berkas = PushSatima::lokasiKredensial();
        $kred   = PushSatima::kredensial();
        if ($kred === null) {
            $this->error(is_file($berkas)
                ? "Berkas {$berkas} ada tetapi bukan kunci akun layanan Firebase yang valid (unduh ulang lewat Project settings > Service accounts > Generate new private key)."
                : "Kredensial Firebase belum dipasang. Simpan kunci akun layanan sebagai {$berkas}.");

            return self::FAILURE;
        }
        $this->info("Kredensial Firebase: project {$kred['project_id']} ({$kred['client_email']}).");

        $user = (string) $this->option('user');
        $nik  = (string) $this->option('nik');
        if ($user === '' && $nik === '') {
            $this->line('Tambahkan --user=NAMA_PENGGUNA atau --nik=NIK untuk mengirim notifikasi uji.');

            return self::SUCCESS;
        }

        $judul = 'Uji notifikasi Satima';
        $isi   = 'Notifikasi aplikasi Satima sudah aktif. Jam server ' . now()->format('H:i');

        if ($user !== '') {
            $id = DB::table('user')->where('username', $user)->value('id');
            if (! $id) {
                $this->error("Pengguna {$user} tidak ditemukan.");

                return self::FAILURE;
            }
            $jumlah = PushSatima::keStaf([(int) $id], $judul, $isi, ['tujuan' => 'beranda']);
        } else {
            $idPend = DB::table('tweb_penduduk')->where('nik', $nik)->value('id');
            if (! $idPend) {
                $this->error("Penduduk dengan NIK {$nik} tidak ditemukan.");

                return self::FAILURE;
            }
            $jumlah = PushSatima::keWarga((int) $idPend, $judul, $isi, ['tujuan' => 'beranda']);
        }

        if ($jumlah === 0) {
            $this->warn('Belum ada perangkat terdaftar untuk akun ini. Masuk dulu di aplikasi Satima (versi dengan notifikasi) dan izinkan notifikasi.');

            return self::FAILURE;
        }

        try {
            $hasil = PushSatima::kirimSekarang();
        } catch (Throwable $e) {
            $this->error('Gagal menghubungi Firebase: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info("Terkirim ke {$hasil['terkirim']} dari {$jumlah} perangkat.");
        foreach ($hasil['gagal'] as $g) {
            $this->warn('Gagal: ' . $g);
        }

        return $hasil['terkirim'] > 0 ? self::SUCCESS : self::FAILURE;
    }
}
