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


namespace Modules\SuratTte\Database\Seeders;

use App\Enums\StatusEnum;
use App\Traits\Migrator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\SuratTte\Services\AlurDesa;
use Modules\SuratTte\Services\Notifikasi\DaftarWa;
use Modules\SuratTte\Services\Notifikasi\PesanSatima;

/**
 * Setelan modul (kategori "Surat TTE", tampil lewat tombol pengaturan di halaman modul).
 * Kolom setting_aplikasi: judul maks 100 karakter, keterangan maks 200 karakter.
 * createSetting() hanya memperbarui metadata; nilai yang sudah diatur desa tidak ditimpa.
 */
class SettingSeeder extends Seeder
{
    use Migrator;

    public const KATEGORI = 'Surat TTE';

    /**
     * Tidak dipakai halaman mana pun: alur surat hanya dipilih lewat AlurDesa.
     */
    public const KATEGORI_ALUR = 'satima_alur_surat';

    public const WAJIB_SELFIE = 'satima_kehadiran_wajib_selfie';

    public const KATEGORI_NOTIFIKASI = 'Notifikasi WA & Email';

    public function run(): void
    {
        Model::unguard();

        $this->createSettings([
            [
                'judul'      => 'Aktifkan Alur Surat TTE e-Surat Kabupaten',
                'key'        => AlurDesa::SETELAN_AKTIF,
                'value'      => StatusEnum::TIDAK,
                'keterangan' => 'Alur surat desa (1 = verifikasi kepala dusun + e-Surat). Dipilih sekali lewat Pengaturan Surat > tab Alur Surat.',
                'jenis'      => 'select-array',
                'option'     => json_encode(StatusEnum::all()),
                'attribute'  => json_encode(['class' => 'required']),
                'kategori'   => self::KATEGORI_ALUR,
            ],
            [
                'judul'      => 'Kunci Alur Surat Desa',
                'key'        => AlurDesa::SETELAN_KUNCI,
                'value'      => '',
                'keterangan' => 'Terisi otomatis saat alur surat desa dipilih (alur, waktu, oleh).',
                'jenis'      => 'input-text',
                'attribute'  => null,
                'kategori'   => self::KATEGORI_ALUR,
            ],
            [
                'judul'      => 'Placeholder Nomor Surat',
                'key'        => 'satima_surat_tte_placeholder',
                'value'      => '........',
                'keterangan' => 'Teks pengganti nomor surat pada pratinjau draf sebelum nomor dari e-Surat diisi.',
                'jenis'      => 'input-text',
                'attribute'  => json_encode(['class' => 'required', 'maxlength' => 100, 'placeholder' => '........']),
                'kategori'   => self::KATEGORI,
            ],
            [
                'judul'      => 'Ukuran Maksimal PDF ber-TTE (MB)',
                'key'        => 'satima_surat_tte_maks_mb',
                'value'      => 5,
                'keterangan' => 'Batas ukuran berkas PDF ber-TTE yang diunggah dari e-Surat kabupaten.',
                'jenis'      => 'input-number',
                'attribute'  => json_encode(['class' => 'required', 'min' => 1, 'max' => 50, 'step' => 1, 'placeholder' => '5']),
                'kategori'   => self::KATEGORI,
            ],
            [
                'judul'      => 'Wajib Selfie Absen Aplikasi',
                'key'        => self::WAJIB_SELFIE,
                'value'      => StatusEnum::YA,
                'keterangan' => 'Bila Ya, absen masuk/keluar lewat aplikasi Android Satima wajib menyertakan foto selfie yang lolos cek keaktifan wajah (senyum/menoleh). Foto dapat dilihat di menu Absen Aplikasi.',
                'jenis'      => 'select-array',
                'option'     => json_encode(StatusEnum::all()),
                'attribute'  => json_encode(['class' => 'required']),
                'kategori'   => 'Kehadiran',
            ],
            ...$this->notifikasi(),
        ]);

        $this->pastikanKunciMasuk();
    }

    /**
     * Notifikasi WhatsApp & email untuk perangkat desa (menu Notifikasi WA & Email). Kredensial gateway tersimpan di
     * database server desa; email memakai SMTP Pengaturan Aplikasi > Email.
     */
    private function notifikasi(): array
    {
        $k = self::KATEGORI_NOTIFIKASI;

        return [
            [
                'judul'      => 'Aktifkan Notifikasi WhatsApp',
                'key'        => PesanSatima::WA_AKTIF,
                'value'      => StatusEnum::TIDAK,
                'keterangan' => 'Kirim kabar surat (permohonan baru, menunggu kadus, antrean admin, siap TTE, selesai) ke WhatsApp perangkat desa lewat gateway di bawah.',
                'jenis'      => 'select-array',
                'option'     => json_encode(StatusEnum::all()),
                'attribute'  => json_encode(['class' => 'required']),
                'kategori'   => $k,
            ],
            [
                'judul'      => 'Gateway WhatsApp',
                'key'        => PesanSatima::WA_GATEWAY,
                'value'      => 'fonnte',
                'keterangan' => 'Penyedia pengirim WhatsApp. Fonnte/Wablas: nomor WA biasa yang ditautkan di dasbor penyedia. WhatsApp Cloud API: resmi Meta, perlu template pesan yang disetujui.',
                'jenis'      => 'select-array',
                'option'     => json_encode(PesanSatima::pilihanGateway()),
                'attribute'  => json_encode(['class' => 'required']),
                'kategori'   => $k,
            ],
            [
                'judul'      => 'Token / Access Token Gateway',
                'key'        => PesanSatima::WA_TOKEN,
                'value'      => '',
                'keterangan' => 'Fonnte: token perangkat. Wablas: token (boleh TOKEN.SECRET). Cloud API: access token permanen (System User). Disimpan di server desa.',
                'jenis'      => 'input-password',
                'attribute'  => json_encode(['maxlength' => 500, 'autocomplete' => 'new-password']),
                'kategori'   => $k,
            ],
            [
                'judul'      => 'Secret Key Wablas',
                'key'        => PesanSatima::WA_SECRET,
                'value'      => '',
                'keterangan' => 'Khusus Wablas: secret key dari dasbor (dikirim sebagai TOKEN.SECRET). Kosongkan bila tidak dipakai.',
                'jenis'      => 'input-password',
                'attribute'  => json_encode(['maxlength' => 200, 'autocomplete' => 'new-password']),
                'kategori'   => $k,
            ],
            [
                'judul'      => 'Alamat Server Wablas',
                'key'        => PesanSatima::WA_URL,
                'value'      => '',
                'keterangan' => 'Khusus Wablas: domain server akun Anda, mis. https://deu.wablas.com atau https://solo.wablas.com.',
                'jenis'      => 'input-text',
                'attribute'  => json_encode(['maxlength' => 150, 'placeholder' => 'https://deu.wablas.com']),
                'kategori'   => $k,
            ],
            [
                'judul'      => 'Phone Number ID (Cloud API)',
                'key'        => PesanSatima::WA_PHONE_ID,
                'value'      => '',
                'keterangan' => 'Khusus WhatsApp Cloud API: Phone number ID nomor pengirim (Meta for Developers > WhatsApp > API Setup), bukan nomor teleponnya.',
                'jenis'      => 'input-text',
                'attribute'  => json_encode(['maxlength' => 30]),
                'kategori'   => $k,
            ],
            [
                'judul'      => 'Nama Template (Cloud API)',
                'key'        => PesanSatima::WA_TEMPLATE,
                'value'      => '',
                'keterangan' => 'Template kategori Utility yang disetujui Meta, isi dengan 2 variabel: {{1}} judul, {{2}} isi + tautan. Kosong = pesan teks biasa (hanya sampai dalam 24 jam setelah penerima mengirim pesan).',
                'jenis'      => 'input-text',
                'attribute'  => json_encode(['maxlength' => 100, 'placeholder' => 'kabar_surat']),
                'kategori'   => $k,
            ],
            [
                'judul'      => 'Bahasa Template (Cloud API)',
                'key'        => PesanSatima::WA_BAHASA,
                'value'      => 'id',
                'keterangan' => 'Kode bahasa template sesuai yang didaftarkan di Meta, mis. id.',
                'jenis'      => 'input-text',
                'attribute'  => json_encode(['maxlength' => 10, 'placeholder' => 'id']),
                'kategori'   => $k,
            ],
            [
                'judul'      => 'Aktifkan Notifikasi Email',
                'key'        => PesanSatima::EMAIL_AKTIF,
                'value'      => StatusEnum::TIDAK,
                'keterangan' => 'Kirim kabar yang sama ke email perangkat desa. Memakai server SMTP di Pengaturan Aplikasi > Email (host, port, username, password).',
                'jenis'      => 'select-array',
                'option'     => json_encode(StatusEnum::all()),
                'attribute'  => json_encode(['class' => 'required']),
                'kategori'   => $k,
            ],
            [
                'judul'      => 'Alamat Pengirim Email',
                'key'        => PesanSatima::EMAIL_PENGIRIM,
                'value'      => '',
                'keterangan' => 'Alamat "Dari" email notifikasi, mis. no-reply@kekeran.desa.id. Wajib untuk Brevo: pakai pengirim/domain yang sudah diverifikasi di Brevo (Senders, Domains). Kosong = username SMTP.',
                'jenis'      => 'input-text',
                'attribute'  => json_encode(['maxlength' => 150, 'placeholder' => 'no-reply@desa.id']),
                'kategori'   => $k,
            ],
            [
                'judul'      => 'WA/Email Hanya untuk yang Tanpa Aplikasi',
                'key'        => PesanSatima::TANPA_APLIKASI,
                'value'      => StatusEnum::YA,
                'keterangan' => 'Ya: WA/email hanya dikirim ke perangkat yang tidak menerima push aplikasi Android (mis. pengguna iPhone), agar hemat kuota. Tidak: selalu dikirim.',
                'jenis'      => 'select-array',
                'option'     => json_encode(StatusEnum::all()),
                'attribute'  => json_encode(['class' => 'required']),
                'kategori'   => $k,
            ],
            [
                'judul'      => 'Kirim WhatsApp ke Warga',
                'key'        => PesanSatima::WA_WARGA,
                'value'      => StatusEnum::YA,
                'keterangan' => 'Ya: kabar permohonan surat Layanan Mandiri juga dikirim ke WA warga (nomor telepon data penduduk), untuk warga yang memakai browser. Perlu WhatsApp aktif.',
                'jenis'      => 'select-array',
                'option'     => json_encode(StatusEnum::all()),
                'attribute'  => json_encode(['class' => 'required']),
                'kategori'   => $k,
            ],
            [
                'judul'      => 'WA Warga Hanya untuk yang Tanpa Aplikasi',
                'key'        => PesanSatima::WARGA_TANPA_APLIKASI,
                'value'      => StatusEnum::YA,
                'keterangan' => 'Ya: WA tidak dikirim ke warga yang sudah menerima push aplikasi Android Satima, agar hemat kuota. Tidak: semua warga bernomor WA dikirimi.',
                'jenis'      => 'select-array',
                'option'     => json_encode(StatusEnum::all()),
                'attribute'  => json_encode(['class' => 'required']),
                'kategori'   => $k,
            ],
            [
                'judul'      => 'Pendaftaran Layanan Mandiri lewat WA',
                'key'        => DaftarWa::AKTIF,
                'value'      => StatusEnum::YA,
                'keterangan' => 'Ya: warga mendaftar dengan mengirim DAFTAR NIK NOMOR_KK ke WA desa. Perlu WhatsApp aktif dan alamat webhook dipasang di dasbor gateway.',
                'jenis'      => 'select-array',
                'option'     => json_encode(StatusEnum::all()),
                'attribute'  => json_encode(['class' => 'required']),
                'kategori'   => $k,
            ],
            [
                'judul'      => 'Nomor WA Desa (Pendaftaran)',
                'key'        => DaftarWa::NOMOR_DESA,
                'value'      => '',
                'keterangan' => 'Nomor WA yang tertaut di gateway, mis. 081234567890. Dipakai untuk tombol Daftar lewat WA di aplikasi/halaman masuk.',
                'jenis'      => 'input-text',
                'attribute'  => json_encode(['maxlength' => 20, 'placeholder' => '081234567890']),
                'kategori'   => $k,
            ],
            [
                'judul'      => 'Kunci Webhook WA Masuk',
                'key'        => DaftarWa::KUNCI_MASUK,
                'value'      => '',
                'keterangan' => 'Bagian rahasia alamat webhook pesan masuk (16-64 huruf/angka). Dibuat otomatis; ganti bila alamat webhook bocor, lalu perbarui di dasbor gateway.',
                'jenis'      => 'input-text',
                'attribute'  => json_encode(['maxlength' => 64, 'pattern' => '[A-Za-z0-9]{16,64}']),
                'kategori'   => $k,
            ],
        ];
    }

    /**
     * Kunci webhook WA masuk dibuat acak sekali (createSetting tidak menimpa nilai yang sudah ada).
     */
    private function pastikanKunciMasuk(): void
    {
        $kosong = DB::table('setting_aplikasi')->where('config_id', identitas('id'))->where('key', DaftarWa::KUNCI_MASUK)
            ->where(static fn ($q) => $q->whereNull('value')->orWhere('value', ''));
        if ($kosong->exists()) {
            $kosong->update(['value' => Str::random(32)]);
        }
    }
}
