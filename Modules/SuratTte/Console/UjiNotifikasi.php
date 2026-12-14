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
use Modules\SuratTte\Services\Notifikasi\PesanSatima;
use Throwable;

/**
 * Uji notifikasi WhatsApp & email perangkat desa.
 *
 *   php artisan satima:uji-notifikasi                      (status gateway WA dan SMTP)
 *   php artisan satima:uji-notifikasi --user=kadus_kaja     (kirim pesan uji ke WA + email akun ini)
 *   php artisan satima:uji-notifikasi --user=admin --kanal=wa
 *   php artisan satima:uji-notifikasi --nik=5103...       (kirim WA uji ke warga, nomor dari data penduduk)
 */
class UjiNotifikasi extends Command
{
    protected $signature = 'satima:uji-notifikasi {--user= : nama pengguna perangkat desa} {--kanal= : wa atau email (bawaan keduanya)} {--nik= : NIK warga untuk WA uji Layanan Mandiri}';

    protected $description = 'Periksa gateway WhatsApp / SMTP dan kirim pesan uji ke perangkat desa.';

    public function handle(): int
    {
        try {
            if (class_exists(\CI_Controller::class) && ! app()->bound(\CI_Controller::class)) {
                app()->make(\CI_Controller::class);
            }
        } catch (Throwable) {
            // tetap lanjut; setting() dibaca lewat helper Laravel
        }

        $gateway = PesanSatima::gatewayWa();
        $wa      = PesanSatima::waBelumSiap();
        $email   = PesanSatima::emailBelumSiap();
        $wa === null ? $this->info('WhatsApp: aktif lewat ' . $gateway::nama() . '.') : $this->warn('WhatsApp: ' . $wa);
        $email === null ? $this->info('Email: aktif lewat SMTP ' . PesanSatima::setelanSmtp()['host'] . '.') : $this->warn('Email: ' . $email);

        $wargaBelum = PesanSatima::waWargaBelumSiap();
        $wargaBelum === null ? $this->info('WhatsApp warga: aktif' . (PesanSatima::wargaHanyaTanpaAplikasi() ? ' (hanya warga tanpa aplikasi).' : '.')) : $this->warn('WhatsApp warga: ' . $wargaBelum);

        $nik = preg_replace('/\D+/', '', (string) $this->option('nik'));
        if ($nik !== '') {
            $idPend = (int) DB::table('tweb_penduduk')->where('nik', $nik)->value('id');
            $p      = $idPend ? PesanSatima::penerimaWarga($idPend) : null;
            if (! $p) {
                $this->error("Penduduk NIK {$nik} tidak ditemukan.");

                return self::FAILURE;
            }
            $this->line("Warga {$p->nama}: WA " . ($p->nomor_wa ?? '-') . ($p->aplikasi ? ' (memakai aplikasi)' : '') . '.');
            $hasil = PesanSatima::ujiWarga($idPend);
            if ($hasil === []) {
                $this->warn('Tidak ada yang dikirim (WhatsApp belum aktif atau warga belum punya nomor telepon).');

                return self::FAILURE;
            }
            $hasil[0]['berhasil'] ? $this->info('WhatsApp ke ' . $hasil[0]['tujuan'] . ': terkirim.') : $this->error('WhatsApp ke ' . $hasil[0]['tujuan'] . ': gagal: ' . $hasil[0]['keterangan']);

            return $hasil[0]['berhasil'] ? self::SUCCESS : self::FAILURE;
        }

        $user = (string) $this->option('user');
        if ($user === '') {
            $this->line('Tambahkan --user=NAMA_PENGGUNA untuk mengirim pesan uji.');

            return $wa === null || $email === null ? self::SUCCESS : self::FAILURE;
        }

        $kanal = $this->option('kanal') ?: null;
        if ($kanal !== null && ! in_array($kanal, ['wa', 'email'], true)) {
            $this->error('--kanal harus wa atau email.');

            return self::FAILURE;
        }

        $id = (int) DB::table('user')->where('username', $user)->value('id');
        $p  = $id ? PesanSatima::penerima([$id])->first() : null;
        if (! $p) {
            $this->error("Pengguna {$user} tidak ditemukan atau tidak aktif.");

            return self::FAILURE;
        }
        $this->line("Akun {$p->nama}: WA " . ($p->nomor_wa ?? '-') . ', email ' . ($p->email ?? '-') . '.');

        $hasil = PesanSatima::uji($p->id, $kanal);
        if ($hasil === []) {
            $this->warn('Tidak ada yang dikirim (kanal belum aktif atau akun belum punya nomor WA/email).');

            return self::FAILURE;
        }

        $berhasil = 0;
        foreach ($hasil as $h) {
            $teks = ($h['kanal'] === 'wa' ? 'WhatsApp' : 'Email') . ' ke ' . $h['tujuan'] . ': ';
            if ($h['berhasil']) {
                $berhasil++;
                $this->info($teks . 'terkirim.');
            } else {
                $this->error($teks . 'gagal: ' . $h['keterangan']);
            }
        }

        return $berhasil === count($hasil) ? self::SUCCESS : self::FAILURE;
    }
}
