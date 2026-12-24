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

namespace Modules\SuratTte\Services\Notifikasi;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Pool;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\SuratTte\Services\PushAplikasi;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Notifikasi WhatsApp dan email untuk perangkat desa (kadus, admin, kades), sebagai pengganti/pelengkap push
 * aplikasi Android: pengguna iPhone atau yang belum memasang aplikasi tetap mendapat kabar.
 *
 * - WhatsApp lewat gateway pilihan di pengaturan (Fonnte, Wablas, WhatsApp Cloud API Meta; lihat GATEWAY_WA).
 * - Email lewat SMTP di Pengaturan Aplikasi > Email (setelan inti email_smtp_*), tanpa setelan SMTP kedua.
 * - Kredensial gateway disimpan di setting_aplikasi (server), tidak pernah di repo.
 * - Nomor WA/email: kolom phone/email akun pengguna; bila kosong, telepon/email data penduduk pamong akun itu.
 * - Per penerima kanal bisa dimatikan (tabel satima_notifikasi_penerima, menu Notifikasi WA & Email).
 * - Warga (Layanan Mandiri lewat browser, tanpa aplikasi): WA ke nomor telepon data penduduk pada setiap notifikasi
 *   Layanan Mandiri (permohonan diproses, perlu dilengkapi/dibatalkan, ditolak kadus, disetujui kadus, siap diambil,
 *   sudah ber-TTE). Lihat keWarga().
 *
 * Seperti PushAplikasi, pesan dikumpulkan selama permintaan dan dikirim sekali saat skrip selesai, dengan batas waktu
 * pendek, sehingga tindakan admin/warga tidak ikut gagal atau lambat. Setiap percobaan dicatat di
 * satima_notifikasi_log.
 */
class PesanSatima
{
    /** Kode penyedia => kelas. Tambah penyedia baru cukup di sini (pilihan pengaturan ikut bertambah). */
    public const GATEWAY_WA = [
        'fonnte' => GatewayFonnte::class,
        'wablas' => GatewayWablas::class,
        'meta'   => GatewayMeta::class,
    ];

    public const WA_AKTIF      = 'satima_notif_wa_aktif';
    public const WA_GATEWAY    = 'satima_notif_wa_gateway';
    public const WA_TOKEN      = 'satima_notif_wa_token';
    public const WA_SECRET     = 'satima_notif_wa_secret';
    public const WA_URL        = 'satima_notif_wa_url';
    public const WA_PHONE_ID   = 'satima_notif_wa_phone_id';
    public const WA_TEMPLATE   = 'satima_notif_wa_template';
    public const WA_BAHASA     = 'satima_notif_wa_bahasa';
    public const EMAIL_AKTIF   = 'satima_notif_email_aktif';
    public const EMAIL_PENGIRIM = 'satima_notif_email_pengirim';
    public const TANPA_APLIKASI = 'satima_notif_hanya_tanpa_aplikasi';
    public const WA_WARGA       = 'satima_notif_wa_warga';
    public const WARGA_TANPA_APLIKASI = 'satima_notif_warga_tanpa_aplikasi';

    /** Kabar yang sama ke nomor yang sama tidak dikirim ulang dalam rentang ini (mis. admin membuka Periksa berkali-kali). */
    public const JEDA_ULANG_JAM = 12;

    /** Setelan yang memuat rahasia: disembunyikan dari view inti (SettingAplikasi::$sensitiveKeys). */
    public const RAHASIA = [self::WA_TOKEN, self::WA_SECRET];

    public const TABEL_PENERIMA = 'satima_notifikasi_penerima';
    public const TABEL_LOG      = 'satima_notifikasi_log';

    /** Untuk uji: ganti klien HTTP, transport email, dan nilai setelan. */
    public static ?ClientInterface $klien = null;

    public static ?TransportInterface $transportEmail = null;

    /** @var array<string, string>|null */
    public static ?array $setelanUji = null;

    /** @var list<array{kanal: string, user_id: int, tujuan: string, judul: string, isi: string, tautan: ?string, id_pend?: ?int}> */
    private static array $antrean = [];

    private static ?bool $logPunyaIdPend = null;

    /** @var array<string, true> */
    private static array $sudah = [];

    private static bool $terdaftar = false;

    /** @var array<string, string>|null */
    private static ?array $cacheSetelan = null;

    // ------------------------------------------------------------------ setelan

    public static function setelan(string $kunci): string
    {
        if (self::$setelanUji !== null) {
            return (string) (self::$setelanUji[$kunci] ?? '');
        }

        // Dibaca langsung dari tabel, bukan setting(): setelan rahasia (token, SMTP) dihapus dari objek setting inti
        // setiap kali view dirender (SettingAplikasi::$sensitiveKeys), padahal pengiriman terjadi setelahnya.
        if (self::$cacheSetelan === null) {
            try {
                self::$cacheSetelan = DB::table('setting_aplikasi')
                    ->where('config_id', identitas('id'))
                    ->where(static fn ($q) => $q->where('key', 'like', 'satima_notif_%')->orWhere('key', 'like', 'email_smtp_%'))
                    ->pluck('value', 'key')
                    ->map(static fn ($v): string => trim((string) $v))
                    ->all();
            } catch (Throwable) {
                return trim((string) setting($kunci));
            }
        }

        return self::$cacheSetelan[$kunci] ?? '';
    }

    /** Lupakan setelan yang sudah dibaca (setelah pengaturan diubah dalam permintaan yang sama). */
    public static function segarkan(): void
    {
        self::$cacheSetelan = null;
    }

    /**
     * @return array<string, string>
     */
    public static function setelanWa(): array
    {
        return [
            'token'    => self::setelan(self::WA_TOKEN),
            'secret'   => self::setelan(self::WA_SECRET),
            'url'      => self::setelan(self::WA_URL),
            'phone_id' => self::setelan(self::WA_PHONE_ID),
            'template' => self::setelan(self::WA_TEMPLATE),
            'bahasa'   => self::setelan(self::WA_BAHASA),
        ];
    }

    /**
     * @return array<string, string> kode => nama penyedia (untuk pilihan pengaturan)
     */
    public static function pilihanGateway(): array
    {
        return array_map(static fn (string $kelas): string => $kelas::nama(), self::GATEWAY_WA);
    }

    public static function gatewayWa(): ?GatewayWa
    {
        $kelas = self::GATEWAY_WA[self::setelan(self::WA_GATEWAY)] ?? null;

        return $kelas ? new $kelas() : null;
    }

    /** null bila WhatsApp siap dipakai; selain itu alasan belum aktif. */
    public static function waBelumSiap(): ?string
    {
        if (self::setelan(self::WA_AKTIF) !== '1') {
            return 'Notifikasi WhatsApp belum diaktifkan.';
        }
        $gateway = self::gatewayWa();
        if (! $gateway instanceof GatewayWa) {
            return 'Gateway WhatsApp belum dipilih.';
        }

        return $gateway->kurang(self::setelanWa());
    }

    /**
     * @return array{host: string, port: int, user: string, pass: string}
     */
    public static function setelanSmtp(): array
    {
        return [
            'host' => self::setelan('email_smtp_host'),
            'port' => (int) self::setelan('email_smtp_port') ?: 587,
            'user' => self::setelan('email_smtp_user'),
            'pass' => self::setelan('email_smtp_pass'),
        ];
    }

    /** null bila email siap dipakai; selain itu alasan belum aktif. */
    public static function emailBelumSiap(): ?string
    {
        if (self::setelan(self::EMAIL_AKTIF) !== '1') {
            return 'Notifikasi email belum diaktifkan.';
        }
        if (self::$transportEmail === null && self::setelanSmtp()['host'] === '') {
            return 'Server SMTP belum diisi di Pengaturan Aplikasi > Email.';
        }

        return null;
    }

    public static function aktif(): bool
    {
        return self::waBelumSiap() === null || self::emailBelumSiap() === null;
    }

    public static function hanyaTanpaAplikasi(): bool
    {
        return self::setelan(self::TANPA_APLIKASI) !== '0';
    }

    /** null bila WA ke warga siap dipakai; selain itu alasan belum aktif. */
    public static function waWargaBelumSiap(): ?string
    {
        if (($alasan = self::waBelumSiap()) !== null) {
            return $alasan;
        }

        return self::setelan(self::WA_WARGA) === '0' ? 'WhatsApp ke warga dimatikan di pengaturan.' : null;
    }

    public static function wargaHanyaTanpaAplikasi(): bool
    {
        return self::setelan(self::WARGA_TANPA_APLIKASI) !== '0';
    }

    /**
     * Data kontak warga: nama dan nomor WA dari kolom telepon data penduduk.
     *
     * @return object{id_pend: int, nama: string, nomor_wa: ?string, aplikasi: bool}|null
     */
    public static function penerimaWarga(int $idPend): ?object
    {
        if ($idPend <= 0) {
            return null;
        }
        $p = DB::table('tweb_penduduk')->where('id', $idPend)->first(['id', 'nama', 'telepon']);
        if (! $p) {
            return null;
        }

        return (object) [
            'id_pend'  => (int) $p->id,
            'nama'     => (string) $p->nama,
            'nomor_wa' => self::nomorWa($p->telepon),
            'aplikasi' => PushAplikasi::wargaBerToken($idPend),
        ];
    }

    // ------------------------------------------------------------------ penerima

    /**
     * Data kontak dan pilihan kanal akun staf. Tanpa argumen: semua akun aktif.
     *
     * @param list<int>|null $userId
     *
     * @return Collection<int, object{id: int, nama: string, username: string, grup: ?string, nomor_wa: ?string, sumber_wa: ?string, email: ?string, sumber_email: ?string, kanal_wa: bool, kanal_email: bool, aplikasi: bool}>
     */
    public static function penerima(?array $userId = null): Collection
    {
        $query = DB::table('user as u')
            ->leftJoin('user_grup as g', 'g.id', '=', 'u.id_grup')
            ->leftJoin('tweb_desa_pamong as p', 'p.pamong_id', '=', 'u.pamong_id')
            ->leftJoin('tweb_penduduk as d', 'd.id', '=', 'p.id_pend')
            ->where('u.active', 1)
            ->select(['u.id', 'u.nama', 'u.username', 'u.phone', 'u.email', 'g.nama as grup', 'd.telepon as telepon_penduduk', 'd.email as email_penduduk', DB::raw("coalesce(nullif(p.pamong_nama, ''), d.nama) as nama_pamong")])
            ->orderBy('u.nama');

        if ($userId !== null) {
            $userId = array_values(array_unique(array_filter(array_map('intval', $userId))));
            if ($userId === []) {
                return collect();
            }
            $query->whereIn('u.id', $userId);
        }

        $baris = $query->get();
        if ($baris->isEmpty()) {
            return collect();
        }

        $pilihan = Schema::hasTable(self::TABEL_PENERIMA)
            ? DB::table(self::TABEL_PENERIMA)->whereIn('user_id', $baris->pluck('id')->all())->get()->keyBy('user_id')
            : collect();
        $beraplikasi = array_flip(PushAplikasi::stafBerToken($baris->pluck('id')->all()));

        return $baris->map(static function (object $u) use ($pilihan, $beraplikasi): object {
            $waAkun   = self::nomorWa($u->phone);
            $waPend   = self::nomorWa($u->telepon_penduduk);
            $mailAkun = self::email($u->email);
            $mailPend = self::email($u->email_penduduk);
            $p        = $pilihan->get($u->id);

            return (object) [
                'id'           => (int) $u->id,
                'nama'         => (string) ($u->nama ?: $u->nama_pamong ?: $u->username),
                'username'     => (string) $u->username,
                'grup'         => $u->grup,
                'nomor_wa'     => $waAkun ?? $waPend,
                'sumber_wa'    => $waAkun ? 'akun' : ($waPend ? 'penduduk' : null),
                'email'        => $mailAkun ?? $mailPend,
                'sumber_email' => $mailAkun ? 'akun' : ($mailPend ? 'penduduk' : null),
                'kanal_wa'     => $p === null || (bool) $p->wa,
                'kanal_email'  => $p === null || (bool) $p->email,
                'aplikasi'     => isset($beraplikasi[(int) $u->id]),
            ];
        })->values();
    }

    public static function aturKanal(int $userId, string $kanal, bool $nyala): void
    {
        if (! in_array($kanal, ['wa', 'email'], true) || $userId <= 0) {
            return;
        }

        $ada = DB::table(self::TABEL_PENERIMA)->where('user_id', $userId)->first();
        if ($ada) {
            DB::table(self::TABEL_PENERIMA)->where('id', $ada->id)->update([$kanal => $nyala ? 1 : 0, 'updated_at' => date('Y-m-d H:i:s')]);
        } else {
            DB::table(self::TABEL_PENERIMA)->insert([
                'config_id'  => identitas('id'),
                'user_id'    => $userId,
                'wa'         => $kanal === 'wa' ? (int) $nyala : 1,
                'email'      => $kanal === 'email' ? (int) $nyala : 1,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    /**
     * Nomor WhatsApp format internasional tanpa + (62...). 08xx, +628xx, 628xx, 8xx diterima.
     */
    public static function nomorWa(?string $nomor): ?string
    {
        $angka = preg_replace('/\D+/', '', (string) $nomor);
        if ($angka === '') {
            return null;
        }
        if (str_starts_with($angka, '0')) {
            $angka = '62' . substr($angka, 1);
        } elseif (str_starts_with($angka, '8')) {
            $angka = '62' . $angka;
        }

        return preg_match('/^[1-9]\d{9,14}$/', $angka) ? $angka : null;
    }

    public static function email(?string $email): ?string
    {
        $email = trim((string) $email);

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    // ------------------------------------------------------------------ kirim

    /**
     * Antre WA/email untuk akun staf. Dengan $paksa, pilihan "hanya yang tanpa aplikasi" diabaikan.
     *
     * @param list<int> $userId
     *
     * @return int jumlah pesan yang diantre
     */
    public static function keStaf(array $userId, string $judul, string $isi, ?string $tautan = null, bool $paksa = false, ?string $hanyaKanal = null): int
    {
        $wa    = self::waBelumSiap() === null && in_array($hanyaKanal, [null, 'wa'], true);
        $email = self::emailBelumSiap() === null && in_array($hanyaKanal, [null, 'email'], true);
        if ((! $wa && ! $email) || $userId === []) {
            return 0;
        }

        $judul  = mb_substr(trim(strip_tags($judul)), 0, 150);
        $isi    = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags($isi))), 0, 900);
        $tautan = $tautan !== null && preg_match('#^https?://#i', $tautan) ? $tautan : null;
        $tanpa  = ! $paksa && self::hanyaTanpaAplikasi();
        $jumlah = 0;

        foreach (self::penerima($userId) as $p) {
            if ($tanpa && $p->aplikasi) {
                continue;
            }
            foreach (['wa' => $wa && $p->kanal_wa ? $p->nomor_wa : null, 'email' => $email && $p->kanal_email ? $p->email : null] as $kanal => $tujuan) {
                if ($tujuan === null) {
                    continue;
                }
                $kunci = $kanal . '|' . $tujuan . '|' . md5($judul . $isi);
                if (isset(self::$sudah[$kunci])) {
                    continue;
                }
                self::$sudah[$kunci] = true;
                self::$antrean[]      = ['kanal' => $kanal, 'user_id' => $p->id, 'tujuan' => $tujuan, 'judul' => $judul, 'isi' => $isi, 'tautan' => $tautan];
                $jumlah++;
            }
        }

        self::daftarKirimSaatSelesai();

        return $jumlah;
    }

    /**
     * Antre WA untuk warga (pemilik akun Layanan Mandiri yang memakai browser). Dipanggil untuk setiap notifikasi
     * Layanan Mandiri (log_notifikasi_mandiri) lewat NotifikasiPushObserver. Dilewati bila: WA/WA warga belum aktif,
     * warga tidak punya nomor telepon yang sah, warga memakai aplikasi Android dengan push aktif (setelan "hanya
     * warga tanpa aplikasi"), atau kabar yang sama sudah terkirim ke nomor itu dalam JEDA_ULANG_JAM jam terakhir.
     *
     * @return int jumlah pesan yang diantre (0 atau 1)
     */
    public static function keWarga(int $idPend, string $judul, string $isi, ?string $tautan = null, bool $paksa = false): int
    {
        if (self::waWargaBelumSiap() !== null) {
            return 0;
        }
        $p = self::penerimaWarga($idPend);
        if (! $p || $p->nomor_wa === null) {
            return 0;
        }
        if (! $paksa && $p->aplikasi && self::wargaHanyaTanpaAplikasi()) {
            return 0;
        }

        $judul  = mb_substr(trim(strip_tags($judul)), 0, 150);
        $isi    = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags($isi))), 0, 900);
        $tautan = $tautan !== null && preg_match('#^https?://#i', $tautan) ? $tautan : null;
        if ($judul === '' && $isi === '') {
            return 0;
        }

        $kunci = 'wa|' . $p->nomor_wa . '|' . md5($judul . $isi);
        if (isset(self::$sudah[$kunci]) || (! $paksa && self::baruTerkirim($p->nomor_wa, $judul))) {
            return 0;
        }
        self::$sudah[$kunci] = true;
        self::$antrean[]      = ['kanal' => 'wa', 'user_id' => 0, 'id_pend' => $p->id_pend, 'tujuan' => $p->nomor_wa, 'judul' => $judul, 'isi' => $isi, 'tautan' => $tautan];
        self::daftarKirimSaatSelesai();

        return 1;
    }

    /**
     * Antre WA ke nomor mana pun (balasan pesan masuk, mis. pendaftaran Layanan Mandiri lewat WA). $dalamJendela:
     * penerima baru saja mengirim pesan ke nomor desa, jadi WhatsApp Cloud API boleh mengirim teks biasa tanpa
     * template. Tidak terikat setelan "WA ke warga"; hanya perlu WhatsApp aktif.
     *
     * @return int jumlah pesan yang diantre (0 atau 1)
     */
    public static function keNomor(string $nomor, string $judul, string $isi, ?string $tautan = null, bool $dalamJendela = false, ?int $idPend = null): int
    {
        $nomor = self::nomorWa($nomor);
        if ($nomor === null || self::waBelumSiap() !== null) {
            return 0;
        }

        self::$antrean[] = [
            'kanal'       => 'wa',
            'user_id'     => 0,
            'id_pend'     => $idPend,
            'tujuan'      => $nomor,
            'judul'       => mb_substr(trim(strip_tags($judul)), 0, 150),
            'isi'         => mb_substr(trim(strip_tags($isi)), 0, 900),
            'tautan'      => $tautan !== null && preg_match('#^https?://#i', $tautan) ? $tautan : null,
            'teks_bebas'  => $dalamJendela,
        ];
        self::daftarKirimSaatSelesai();

        return 1;
    }

    /**
     * Kirim WA uji sekarang ke warga (mengabaikan setelan "hanya warga tanpa aplikasi" dan jeda ulang).
     *
     * @return list<array{kanal: string, tujuan: string, berhasil: bool, keterangan: string}>
     */
    public static function ujiWarga(int $idPend): array
    {
        $p = self::penerimaWarga($idPend);
        if (! $p || $p->nomor_wa === null || self::waBelumSiap() !== null) {
            return [];
        }

        self::$antrean[] = [
            'kanal'   => 'wa',
            'user_id' => 0,
            'id_pend' => $p->id_pend,
            'tujuan'  => $p->nomor_wa,
            'judul'   => 'Uji Notifikasi Layanan Mandiri',
            'isi'     => 'Halo ' . $p->nama . ', ini pesan uji dari Layanan Mandiri (' . date('d-m-Y H:i') . '). Kabar permohonan surat Anda akan dikirim ke nomor ini.',
            'tautan'  => self::tautanWarga(''),
        ];

        return self::kirimSekarang();
    }

    /**
     * Halaman Layanan Mandiri untuk tautan WA warga, dari payload notifikasi (mis. /layanan, /layanan-mandiri/arsip-surat).
     */
    public static function tautanWarga(string $payload): ?string
    {
        if (preg_match('#^https?://#i', $payload)) {
            return $payload;
        }

        $rute = match (true) {
            str_contains($payload, 'arsip')  => 'layanan-mandiri/arsip-surat',
            str_contains($payload, 'pesan')  => 'layanan-mandiri/pesan-masuk',
            default                          => 'layanan-mandiri/permohonan-surat',
        };

        try {
            return function_exists('ci_route') ? (string) ci_route($rute) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Kabar berjudul sama sudah terkirim ke nomor ini dalam JEDA_ULANG_JAM jam terakhir? */
    private static function baruTerkirim(string $tujuan, string $judul): bool
    {
        try {
            return Schema::hasTable(self::TABEL_LOG) && DB::table(self::TABEL_LOG)
                ->where('kanal', 'wa')
                ->where('tujuan', $tujuan)
                ->where('judul', mb_substr($judul, 0, 150))
                ->where('berhasil', 1)
                ->where('created_at', '>=', date('Y-m-d H:i:s', strtotime('-' . self::JEDA_ULANG_JAM . ' hours')))
                ->exists();
        } catch (Throwable) {
            return false;
        }
    }

    private static function daftarKirimSaatSelesai(): void
    {
        if (self::$antrean !== [] && ! self::$terdaftar) {
            self::$terdaftar = true;
            register_shutdown_function(static function (): void {
                try {
                    self::kirimSekarang();
                } catch (Throwable $e) {
                    self::catatGalat('pengiriman gagal: ' . $e->getMessage());
                }
            });
        }
    }

    /**
     * Kirim pesan uji sekarang ke satu akun lewat kanal yang siap (sakelar kanal dan pilihan "hanya yang tanpa
     * aplikasi" diabaikan). Antrean lain yang sedang menunggu ikut terkirim.
     *
     * @return list<array{kanal: string, tujuan: string, berhasil: bool, keterangan: string}>
     */
    public static function uji(int $userId, ?string $hanyaKanal = null): array
    {
        $p = self::penerima([$userId])->first();
        if (! $p) {
            return [];
        }

        $judul = 'Uji Notifikasi OpenSID';
        $isi   = 'Halo ' . $p->nama . ', ini pesan uji notifikasi surat dari OpenSID (' . date('d-m-Y H:i') . '). Bila pesan ini sampai, kabar surat akan dikirim ke sini.';
        foreach (['wa' => self::waBelumSiap() === null ? $p->nomor_wa : null, 'email' => self::emailBelumSiap() === null ? $p->email : null] as $kanal => $tujuan) {
            if ($tujuan !== null && in_array($hanyaKanal, [null, $kanal], true)) {
                self::$antrean[] = ['kanal' => $kanal, 'user_id' => $p->id, 'tujuan' => $tujuan, 'judul' => $judul, 'isi' => $isi, 'tautan' => null];
            }
        }

        return self::kirimSekarang();
    }

    /**
     * Kirim antrean sekarang juga (dipakai perintah/tombol uji; di luar itu otomatis saat skrip selesai).
     *
     * @return list<array{kanal: string, tujuan: string, berhasil: bool, keterangan: string}>
     */
    public static function kirimSekarang(): array
    {
        $antrean       = self::$antrean;
        self::$antrean = [];

        if ($antrean === []) {
            return [];
        }

        $hasil = array_merge(
            self::kirimWa(array_values(array_filter($antrean, static fn ($p): bool => $p['kanal'] === 'wa'))),
            self::kirimEmail(array_values(array_filter($antrean, static fn ($p): bool => $p['kanal'] === 'email')))
        );
        self::catatLog($hasil);

        return array_map(static fn (array $h): array => array_intersect_key($h, array_flip(['kanal', 'tujuan', 'berhasil', 'keterangan'])), $hasil);
    }

    public static function teksWa(string $judul, string $isi, ?string $tautan): string
    {
        $desa = self::namaDesa();

        return '*' . $judul . "*\n" . $isi . ($tautan ? "\n\nBuka: " . $tautan : '') . ($desa !== '' ? "\n\n_" . $desa . '_' : '');
    }

    /**
     * @param list<array{kanal: string, user_id: int, tujuan: string, judul: string, isi: string, tautan: ?string}> $antrean
     */
    private static function kirimWa(array $antrean): array
    {
        if ($antrean === []) {
            return [];
        }
        $gateway = self::gatewayWa();
        $setelan = self::setelanWa();
        $hasil   = [];
        foreach ($antrean as $i => $p) {
            $hasil[$i] = $p + ['berhasil' => false, 'keterangan' => ''];
        }

        $permintaan = static function () use ($antrean, $gateway, $setelan) {
            foreach ($antrean as $i => $p) {
                // Balasan dalam jendela 24 jam: Cloud API boleh teks biasa, tanpa template.
                yield $i => $gateway->permintaan(empty($p['teks_bebas']) ? $setelan : ['template' => ''] + $setelan, $p['tujuan'], $p['judul'], $p['isi'], $p['tautan']);
            }
        };

        $pool = new Pool(self::klien(), $permintaan(), [
            'concurrency' => 3,
            'fulfilled'   => static function (ResponseInterface $r, $i) use (&$hasil, $gateway): void {
                try {
                    $gateway->periksa($r);
                    $hasil[$i]['berhasil']   = true;
                    $hasil[$i]['keterangan'] = $gateway::nama();
                } catch (Throwable $e) {
                    $hasil[$i]['keterangan'] = mb_substr($e->getMessage(), 0, 300);
                }
            },
            'rejected' => static function ($alasan, $i) use (&$hasil, $gateway): void {
                $respon = method_exists($alasan, 'getResponse') ? $alasan->getResponse() : null;
                $isi    = $respon ? (string) $respon->getBody() : '';

                $hasil[$i]['keterangan'] = $gateway::nama() . ': ' . ($respon ? $respon->getStatusCode() . ' ' : '') . mb_substr($isi !== '' ? $isi : (string) $alasan->getMessage(), 0, 300);
            },
        ]);
        $pool->promise()->wait();

        return array_values($hasil);
    }

    /**
     * @param list<array{kanal: string, user_id: int, tujuan: string, judul: string, isi: string, tautan: ?string}> $antrean
     */
    private static function kirimEmail(array $antrean): array
    {
        if ($antrean === []) {
            return [];
        }

        $hasil = [];

        try {
            $transport = self::transportEmail();
            $dari      = self::alamatPengirim();
        } catch (Throwable $e) {
            return array_map(static fn (array $p): array => $p + ['berhasil' => false, 'keterangan' => 'SMTP: ' . mb_substr($e->getMessage(), 0, 300)], $antrean);
        }

        foreach ($antrean as $p) {
            try {
                $transport->send((new Email())
                    ->from($dari)
                    ->to($p['tujuan'])
                    ->subject($p['judul'])
                    ->text($p['isi'] . ($p['tautan'] ? "\n\nBuka: " . $p['tautan'] : '') . "\n\n-- \n" . (self::namaDesa() ?: 'OpenSID') . "\nPesan otomatis, mohon tidak dibalas.")
                    ->html(self::htmlEmail($p['judul'], $p['isi'], $p['tautan'])));
                $hasil[] = $p + ['berhasil' => true, 'keterangan' => 'SMTP'];
            } catch (Throwable $e) {
                $hasil[] = $p + ['berhasil' => false, 'keterangan' => 'SMTP: ' . mb_substr($e->getMessage(), 0, 300)];
            }
        }

        if ($transport instanceof EsmtpTransport) {
            try {
                $transport->stop();
            } catch (Throwable) {
            }
        }

        return $hasil;
    }

    private static function transportEmail(): TransportInterface
    {
        if (self::$transportEmail !== null) {
            return self::$transportEmail;
        }

        $s      = self::setelanSmtp();
        $skema  = $s['port'] === 465 ? 'smtps' : 'smtp';
        $kredit = $s['user'] !== '' ? rawurlencode($s['user']) . ($s['pass'] !== '' ? ':' . rawurlencode($s['pass']) : '') . '@' : '';
        $t      = Transport::fromDsn($skema . '://' . $kredit . $s['host'] . ':' . $s['port']);
        if ($t instanceof EsmtpTransport) {
            $aliran = $t->getStream();
            if (method_exists($aliran, 'setTimeout')) {
                $aliran->setTimeout(10);
            }
        }

        return $t;
    }

    private static function alamatPengirim(): Address
    {
        // Layanan seperti Brevo memakai login SMTP (mis. 8a1b2c001@smtp-brevo.com) yang bukan alamat pengirim:
        // pengirim harus alamat yang sudah diverifikasi di layanan itu, jadi diambil dari setelan bila diisi.
        $user   = self::setelanSmtp()['user'];
        $host   = self::setelanSmtp()['host'];
        $alamat = self::email(self::setelan(self::EMAIL_PENGIRIM))
            ?? (str_ends_with(strtolower($user), '@smtp-brevo.com') ? null : self::email($user))
            ?? ('no-reply@' . (preg_replace('/^(smtp|mail|smtp-relay)\./i', '', $host) ?: 'localhost'));

        return new Address($alamat, self::namaDesa() ?: 'OpenSID');
    }

    private static function htmlEmail(string $judul, string $isi, ?string $tautan): string
    {
        $e      = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $tombol = $tautan ? '<p style="margin:24px 0 8px"><a href="' . $e($tautan) . '" style="background:#047857;color:#fff;padding:10px 18px;border-radius:6px;text-decoration:none;display:inline-block">Buka di OpenSID</a></p>' : '';

        return '<!DOCTYPE html><html lang="id"><body style="margin:0;background:#f4f6f5;font-family:Arial,Helvetica,sans-serif;color:#1f2937">'
            . '<div style="max-width:560px;margin:24px auto;background:#fff;border-radius:8px;overflow:hidden;border:1px solid #e5e7eb">'
            . '<div style="background:#047857;color:#fff;padding:14px 20px;font-size:14px">' . $e(self::namaDesa() ?: 'OpenSID') . '</div>'
            . '<div style="padding:20px"><h2 style="margin:0 0 12px;font-size:18px">' . $e($judul) . '</h2>'
            . '<p style="margin:0;line-height:1.5">' . nl2br($e($isi)) . '</p>' . $tombol . '</div>'
            . '<div style="padding:12px 20px;font-size:12px;color:#6b7280;border-top:1px solid #e5e7eb">Pesan otomatis dari OpenSID, mohon tidak dibalas.</div>'
            . '</div></body></html>';
    }

    private static function namaDesa(): string
    {
        try {
            $nama = (string) (identitas('nama_desa') ?? '');
        } catch (Throwable) {
            $nama = '';
        }

        return $nama !== '' ? ucwords(strtolower(setting('sebutan_desa') ?: 'Desa')) . ' ' . $nama : '';
    }

    private static function klien(): ClientInterface
    {
        return self::$klien ??= new Client(['timeout' => 8, 'connect_timeout' => 4, 'http_errors' => true]);
    }

    /**
     * @param list<array<string, mixed>> $hasil
     */
    private static function catatLog(array $hasil): void
    {
        try {
            if (! Schema::hasTable(self::TABEL_LOG)) {
                return;
            }
            $sekarang = date('Y-m-d H:i:s');
            $config   = identitas('id');
            self::$logPunyaIdPend ??= Schema::hasColumn(self::TABEL_LOG, 'id_pend');
            foreach ($hasil as $h) {
                $baris = [
                    'config_id'  => $config,
                    'user_id'    => $h['user_id'] ?: null,
                    'kanal'      => $h['kanal'],
                    'tujuan'     => mb_substr($h['tujuan'], 0, 150),
                    'judul'      => mb_substr($h['judul'], 0, 150),
                    'berhasil'   => $h['berhasil'] ? 1 : 0,
                    'keterangan' => mb_substr((string) $h['keterangan'], 0, 500),
                    'created_at' => $sekarang,
                ];
                if (self::$logPunyaIdPend) {
                    $baris['id_pend'] = ($h['id_pend'] ?? null) ?: null;
                }
                DB::table(self::TABEL_LOG)->insert($baris);
                if (! $h['berhasil']) {
                    self::catatGalat($h['kanal'] . ' ke ' . $h['tujuan'] . ': ' . $h['keterangan']);
                }
            }
            // Simpan 90 hari terakhir saja.
            DB::table(self::TABEL_LOG)->where('created_at', '<', date('Y-m-d H:i:s', strtotime('-90 days')))->delete();
        } catch (Throwable $e) {
            self::catatGalat('catat log gagal: ' . $e->getMessage());
        }
    }

    private static function catatGalat(string $pesan): void
    {
        $pesan = 'SuratTte WA/email: ' . $pesan;
        if (function_exists('log_message')) {
            log_message('error', $pesan);
        } else {
            error_log($pesan);
        }
    }
}
