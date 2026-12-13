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
 */
class UjiNotifikasi extends Command
{
    protected $signature = 'satima:uji-notifikasi {--user= : nama pengguna perangkat desa} {--kanal= : wa atau email (bawaan keduanya)}';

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
