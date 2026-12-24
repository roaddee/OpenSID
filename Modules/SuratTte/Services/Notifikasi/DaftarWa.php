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

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Modules\SuratTte\Database\Seeders\ModulSeeder;
use Modules\SuratTte\Services\AksesKadus;
use Modules\SuratTte\Services\AlurDesa;
use Modules\SuratTte\Services\KabarStaf;
use Modules\SuratTte\Services\PushAplikasi;
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Pendaftaran Layanan Mandiri lewat WhatsApp desa (gateway yang sama dengan notifikasi).
 *
 * Warga mengirim "DAFTAR <NIK> <No KK>" ke nomor WA desa. Bila NIK dan nomor KK cocok dengan data penduduk hidup:
 * - nomor telepon di data penduduk KOSONG atau SAMA dengan nomor pengirim: akun dibuat langsung, PIN acak dibalas
 *   lewat WA, dan nomor pengirim disimpan sebagai telepon penduduk;
 * - nomor telepon BERBEDA: pendaftaran ditahan (status menunggu) sampai disetujui kadus dusun warga itu atau
 *   operator. Mereka bisa membalas "SETUJU <kode>" / "TOLAK <kode>" dari nomor WA akunnya, atau memakai menu
 *   Pendaftaran Mandiri WA. Saat disetujui, nomor pengirim menggantikan telepon lama dan PIN dikirim ke nomor itu.
 * Setiap pendaftaran dikabarkan ke kadus dusun warga dan operator (push + WA, WA tetap dikirim walau ada aplikasi).
 *
 * Akun baru wajib mengganti PIN saat pertama masuk (ganti_pin = 1). Percobaan gagal dibatasi per nomor per hari
 * agar NIK tidak bisa ditebak beruntun.
 */
class DaftarWa
{
    public const TABEL = 'satima_daftar_wa';

    public const AKTIF       = 'satima_notif_daftar_wa';
    public const KUNCI_MASUK = 'satima_notif_wa_kunci_masuk';
    public const NOMOR_DESA  = 'satima_notif_wa_nomor_desa';

    public const DIBUAT    = 'dibuat';
    public const MENUNGGU  = 'menunggu';
    public const DISETUJUI = 'disetujui';
    public const DITOLAK   = 'ditolak';
    public const GAGAL     = 'gagal';

    public const STATUS = [
        self::DIBUAT    => 'Akun dibuat otomatis',
        self::MENUNGGU  => 'Menunggu persetujuan',
        self::DISETUJUI => 'Disetujui',
        self::DITOLAK   => 'Ditolak',
        self::GAGAL     => 'Data tidak cocok',
    ];

    /** Percobaan gagal (NIK/KK tidak cocok) per nomor dalam 24 jam; setelahnya pesan DAFTAR diabaikan. */
    public const MAKS_GAGAL = 5;

    public const UMUR_MIN = 17;

    /** Untuk uji: pengganti Hash::make, pembuat PIN, pemeriksa wewenang staf, dan penerima kabar staf. */
    public static ?Closure $hasher = null;

    public static ?Closure $pembuatPin = null;

    /** @var Closure(object $staf, object $daftar): bool|null */
    public static ?Closure $bolehUji = null;

    /** @var Closure(?string $dusun): list<int>|null */
    public static ?Closure $penerimaUji = null;

    public static function aktif(): bool
    {
        return PesanSatima::setelan(self::AKTIF) !== '0';
    }

    public static function kunciMasuk(): string
    {
        return PesanSatima::setelan(self::KUNCI_MASUK);
    }

    /** Alamat webhook pesan masuk untuk ditempel di dasbor gateway; null bila kunci belum ada. */
    public static function alamatWebhook(): ?string
    {
        $kunci = self::kunciMasuk();
        if ($kunci === '') {
            return null;
        }

        try {
            $dasar = function_exists('base_url') ? rtrim((string) base_url(), '/') : rtrim((string) config('app.url'), '/');
        } catch (Throwable) {
            $dasar = '';
        }

        return $dasar . '/api/satima/v1/wa-masuk/' . $kunci;
    }

    /** Tautan wa.me ke nomor desa dengan pesan DAFTAR sudah terisi; null bila nomor desa belum diisi. */
    public static function tautanDaftar(): ?string
    {
        $nomor = PesanSatima::nomorWa(PesanSatima::setelan(self::NOMOR_DESA));

        return $nomor ? 'https://wa.me/' . $nomor . '?text=' . rawurlencode('DAFTAR NIK NOMOR_KK') : null;
    }

    // ------------------------------------------------------------------ pesan masuk

    /**
     * Tangani satu pesan WA masuk. Pesan yang bukan perintah diabaikan (tidak dibalas).
     *
     * @return string|null hasil singkat (untuk uji/log): dibuat, menunggu, format, gagal, ...; null bila diabaikan
     */
    public static function proses(string $nomor, string $teks): ?string
    {
        $nomor = PesanSatima::nomorWa($nomor);
        $kata  = strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', ' ', $teks)));
        if ($nomor === null || $kata === '' || ! Schema::hasTable(self::TABEL)) {
            return null;
        }

        if (preg_match('/^DAFTAR\b/', $kata)) {
            return self::daftar($nomor, $kata);
        }

        if (preg_match('/^(SETUJU|SETUJUI|TOLAK)\s+(\d{1,9})\b/', $kata, $m)) {
            return self::putusLewatWa($nomor, str_starts_with($m[1], 'SETUJU'), (int) $m[2]);
        }

        return null;
    }

    private static function daftar(string $nomor, string $kata): string
    {
        if (! self::aktif()) {
            self::balas($nomor, 'Pendaftaran Layanan Mandiri', 'Pendaftaran lewat WhatsApp belum dibuka. Silakan hubungi ' . self::petugas(' atau ') . '.');

            return 'nonaktif';
        }

        if (self::jumlahGagal($nomor) >= self::MAKS_GAGAL) {
            return 'dibatasi';
        }

        preg_match_all('/\b\d{16}\b/', $kata, $m);
        $angka = array_values(array_unique($m[0]));
        if (count($angka) < 2) {
            self::balas($nomor, 'Format pendaftaran', "Ketik: DAFTAR (spasi) NIK (spasi) nomor KK\nContoh: DAFTAR 5103012345670001 5103019876540002\n\nNIK dan nomor KK masing-masing 16 angka, sesuai Kartu Keluarga.");

            return 'format';
        }

        $p = self::cariPenduduk($angka[0], $angka[1]) ?? self::cariPenduduk($angka[1], $angka[0]);
        if (! $p) {
            self::catat(['nomor_wa' => $nomor, 'nik' => $angka[0], 'status' => self::GAGAL, 'keterangan' => 'NIK/nomor KK tidak cocok']);
            $sisa = self::MAKS_GAGAL - self::jumlahGagal($nomor);
            self::balas($nomor, 'Data tidak ditemukan', 'NIK dan nomor KK tidak cocok dengan data penduduk desa. Periksa kembali angkanya sesuai Kartu Keluarga'
                . ($sisa > 0 ? ' (sisa ' . $sisa . ' percobaan hari ini).' : '. Batas percobaan hari ini sudah habis.')
                . ' Bila data sudah benar, silakan hubungi ' . self::petugas(' atau ') . '.');

            return 'gagal';
        }

        $nama = self::namaPendek($p->nama);

        if ((int) $p->umur < self::UMUR_MIN && (int) $p->status_kawin === 1) {
            self::balas($nomor, 'Pendaftaran Layanan Mandiri', 'Mohon maaf ' . $nama . ', Layanan Mandiri untuk warga berusia ' . self::UMUR_MIN . ' tahun ke atas atau yang sudah menikah. Permohonan surat bisa diajukan lewat orang tua/kepala keluarga.');

            return 'umur';
        }

        if (DB::table('tweb_penduduk_mandiri')->where('id_pend', $p->id)->exists()) {
            self::balas($nomor, 'Sudah terdaftar', $nama . ' sudah terdaftar di Layanan Mandiri. Bila lupa PIN, silakan hubungi ' . self::petugas(' atau ') . ' untuk mengatur ulang PIN.');

            return 'sudah_ada';
        }

        if (self::query()->where('id_pend', $p->id)->where('status', self::MENUNGGU)->exists()) {
            self::balas($nomor, 'Menunggu verifikasi', 'Pendaftaran ' . $nama . ' masih menunggu verifikasi ' . self::petugas('/', 'operator desa') . '. PIN akan dikirim lewat WhatsApp setelah disetujui.');

            return 'menunggu';
        }

        $teleponLama = PesanSatima::nomorWa($p->telepon);

        if ($teleponLama !== null && $teleponLama !== $nomor) {
            $id = self::catat(['nomor_wa' => $nomor, 'nik' => $p->nik, 'id_pend' => $p->id, 'dusun' => $p->dusun, 'telepon_lama' => $p->telepon, 'status' => self::MENUNGGU]);
            self::balas($nomor, 'Menunggu verifikasi', 'Terima kasih ' . $nama . '. Nomor WhatsApp ini berbeda dengan nomor yang tercatat di data penduduk, jadi pendaftaran perlu diverifikasi ' . self::petugas('/', 'operator desa') . ' dulu. PIN akan dikirim ke nomor ini setelah disetujui.');
            self::kabarStaf($p, $nomor, $id, true);

            return 'menunggu';
        }

        $pin = self::buatAkun((int) $p->id, $nomor);
        $id  = self::catat(['nomor_wa' => $nomor, 'nik' => $p->nik, 'id_pend' => $p->id, 'dusun' => $p->dusun, 'telepon_lama' => $p->telepon, 'status' => self::DIBUAT]);
        self::kirimPin($nomor, $nama, $p->nik, $pin, true);
        self::kabarStaf($p, $nomor, $id, false);

        return 'dibuat';
    }

    /**
     * Penduduk hidup dengan NIK dan nomor KK ini.
     */
    private static function cariPenduduk(string $nik, string $noKk): ?object
    {
        $p = DB::table('tweb_penduduk as p')
            ->join('tweb_keluarga as k', 'k.id', '=', 'p.id_kk')
            ->leftJoin('tweb_wil_clusterdesa as w', 'w.id', '=', 'p.id_cluster')
            ->where('p.config_id', self::configId())
            ->where('p.nik', $nik)
            ->where('k.no_kk', $noKk)
            ->where('p.status_dasar', 1)
            ->first(['p.id', 'p.nik', 'p.nama', 'p.telepon', 'p.tanggallahir', 'p.status_kawin', 'w.dusun']);

        if ($p) {
            $lahir   = strtotime((string) $p->tanggallahir);
            $p->umur = $lahir ? (int) date_diff(date_create('@' . $lahir), date_create('now'))->y : 0;
        }

        return $p;
    }

    // ------------------------------------------------------------------ keputusan kadus/operator

    private static function putusLewatWa(string $nomorStaf, bool $setuju, int $id): ?string
    {
        $staf = PesanSatima::penerima()->filter(static fn (object $s): bool => $s->nomor_wa === $nomorStaf)->values();
        if ($staf->isEmpty()) {
            return null; // bukan nomor perangkat desa: abaikan
        }

        $daftar = self::query()->where('id', $id)->first();
        if (! $daftar) {
            self::balas($nomorStaf, 'Kode tidak ditemukan', 'Pendaftaran dengan kode ' . $id . ' tidak ditemukan.', null, true);

            return 'tidak_ada';
        }

        $berwenang = $staf->first(static fn (object $s): bool => self::boleh($s, $daftar));
        if (! $berwenang) {
            self::balas($nomorStaf, 'Tidak berwenang', 'Akun Anda tidak berwenang memutus pendaftaran kode ' . $id . ' (dusun ' . ($daftar->dusun ?: '-') . ').', null, true);

            return 'tidak_berwenang';
        }

        $hasil = $setuju ? self::setujui($id, $berwenang->id) : self::tolak($id, $berwenang->id);
        self::balas($nomorStaf, 'Pendaftaran kode ' . $id, $hasil['pesan'], null, true);

        return $hasil['berhasil'] ? ($setuju ? self::DISETUJUI : self::DITOLAK) : 'sudah_diputus';
    }

    /**
     * @return array{berhasil: bool, pesan: string}
     */
    public static function setujui(int $id, int $userId): array
    {
        $daftar = self::query()->where('id', $id)->first();
        if (! $daftar || $daftar->status !== self::MENUNGGU) {
            return ['berhasil' => false, 'pesan' => self::sudahDiputus($daftar)];
        }

        $p = DB::table('tweb_penduduk')->where('id', $daftar->id_pend)->first(['id', 'nik', 'nama', 'status_dasar']);
        if (! $p || (int) $p->status_dasar !== 1) {
            self::putuskan($id, self::DITOLAK, $userId, 'Penduduk tidak lagi berstatus hidup/aktif');

            return ['berhasil' => false, 'pesan' => 'Data penduduk sudah tidak aktif, pendaftaran ditutup.'];
        }

        if (DB::table('tweb_penduduk_mandiri')->where('id_pend', $p->id)->exists()) {
            self::putuskan($id, self::DITOLAK, $userId, 'Sudah punya akun Layanan Mandiri');

            return ['berhasil' => false, 'pesan' => self::namaPendek($p->nama) . ' ternyata sudah punya akun Layanan Mandiri, pendaftaran ini ditutup.'];
        }

        $pin = self::buatAkun((int) $p->id, $daftar->nomor_wa);
        self::putuskan($id, self::DISETUJUI, $userId);
        self::kirimPin($daftar->nomor_wa, self::namaPendek($p->nama), $p->nik, $pin, false);

        return ['berhasil' => true, 'pesan' => 'Disetujui. Akun Layanan Mandiri ' . self::namaPendek($p->nama) . ' dibuat, nomor telepon diganti ke ' . $daftar->nomor_wa . ', dan PIN dikirim ke nomor itu.'];
    }

    /**
     * @return array{berhasil: bool, pesan: string}
     */
    public static function tolak(int $id, int $userId, string $alasan = ''): array
    {
        $daftar = self::query()->where('id', $id)->first();
        if (! $daftar || $daftar->status !== self::MENUNGGU) {
            return ['berhasil' => false, 'pesan' => self::sudahDiputus($daftar)];
        }

        self::putuskan($id, self::DITOLAK, $userId, $alasan);
        self::balas($daftar->nomor_wa, 'Pendaftaran tidak disetujui', 'Pendaftaran Layanan Mandiri dari nomor ini tidak dapat diverifikasi'
            . ($alasan !== '' ? ' (' . $alasan . ')' : '') . '. Silakan datang ke ' . (AlurDesa::pakaiKadus() ? 'kantor desa atau hubungi kepala dusun' : 'kantor desa') . ' dengan membawa KTP/KK.');

        return ['berhasil' => true, 'pesan' => 'Ditolak. Pendaftar sudah dikabari lewat WhatsApp.'];
    }

    /**
     * Staf boleh memutus pendaftaran ini? Operator (tanpa batas wilayah, akses ubah menu Pendaftaran Mandiri WA)
     * untuk semua dusun; kadus (wilayah dibatasi) hanya untuk dusunnya sendiri.
     */
    public static function boleh(object $staf, object $daftar): bool
    {
        if (self::$bolehUji instanceof Closure) {
            return (bool) (self::$bolehUji)($staf, $daftar);
        }

        $user = $staf instanceof User ? $staf : User::where('active', 1)->find($staf->id);
        if (! $user) {
            return false;
        }

        if (! $user->batasi_wilayah) {
            return can('u', ModulSeeder::SLUG_DAFTAR_WA, user: $user);
        }

        return AlurDesa::pakaiKadus()
            && (bool) (new AksesKadus())->dusunPengguna($user)?->contains($daftar->dusun)
            && (can('u', ModulSeeder::SLUG_DAFTAR_WA, user: $user) || can('u', ModulSeeder::SLUG_KADUS, user: $user));
    }

    // ------------------------------------------------------------------ bantu

    /**
     * Siapa yang dihubungi warga: di alur standar kepala dusun tidak ikut memproses pendaftaran.
     */
    private static function petugas(string $sambung, string $kantor = 'kantor desa'): string
    {
        return AlurDesa::pakaiKadus() ? 'kepala dusun' . $sambung . $kantor : $kantor;
    }

    /**
     * Buat akun Layanan Mandiri dengan PIN acak (wajib diganti saat masuk pertama) dan simpan nomor WA sebagai telepon
     * penduduk.
     */
    private static function buatAkun(int $idPend, string $nomor): string
    {
        $pin  = self::$pembuatPin instanceof Closure ? (string) (self::$pembuatPin)() : (string) random_int(100000, 999999);
        $hash = self::$hasher instanceof Closure ? (string) (self::$hasher)($pin) : Hash::make($pin);
        $now  = date('Y-m-d H:i:s');

        DB::transaction(static function () use ($idPend, $nomor, $hash, $now): void {
            DB::table('tweb_penduduk_mandiri')->insert([
                'config_id'    => self::configId(),
                'id_pend'      => $idPend,
                'pin'          => $hash,
                'tanggal_buat' => $now,
                'aktif'        => 1,
                'ganti_pin'    => 1,
                'updated_at'   => $now,
            ]);
            // Disimpan bentuk 08xx seperti isian telepon penduduk biasa (inti mengubah 0 di depan menjadi +62).
            DB::table('tweb_penduduk')->where('id', $idPend)->update(['telepon' => '0' . substr($nomor, 2)]);
        });

        return $pin;
    }

    private static function kirimPin(string $nomor, string $nama, string $nik, string $pin, bool $balasan): void
    {
        $tautan = KabarStaf::tautan('layanan-mandiri/masuk');
        self::balas($nomor, 'Akun Layanan Mandiri aktif', 'Halo ' . $nama . ', akun Layanan Mandiri Anda sudah dibuat. NIK: ' . $nik . ' PIN: ' . $pin
            . '. Masuk lewat aplikasi Satima atau situs desa, lalu ganti PIN saat diminta. Jangan berikan PIN ini kepada siapa pun, termasuk perangkat desa.', $tautan, $balasan);
    }

    /**
     * Kabar ke kadus dusun warga dan operator: push aplikasi + WhatsApp (WA dikirim walau penerima memakai aplikasi).
     */
    private static function kabarStaf(object $p, string $nomor, int $id, bool $perluPersetujuan): void
    {
        try {
            $userId = self::$penerimaUji instanceof Closure ? (self::$penerimaUji)($p->dusun) : self::penerimaKabar($p->dusun);
            if ($userId === []) {
                return;
            }

            $nikSamar = substr((string) $p->nik, 0, 6) . '******' . substr((string) $p->nik, -4);
            $judul    = $perluPersetujuan ? 'Pendaftaran Layanan Mandiri perlu disetujui' : 'Pendaftar baru Layanan Mandiri';
            $isi      = $p->nama . ' (NIK ' . $nikSamar . ', ' . (setting('sebutan_dusun') ?: 'Dusun') . ' ' . ($p->dusun ?: '-') . ') mendaftar lewat WA ' . $nomor . '. '
                . ($perluPersetujuan
                    ? 'Nomor berbeda dengan telepon di data penduduk (' . ($p->telepon ?: '-') . '). Balas SETUJU ' . $id . ' atau TOLAK ' . $id . ' ke nomor WA desa, atau buka menu Pendaftaran Mandiri WA.'
                    : 'Akun dibuat otomatis dan PIN sudah dikirim ke nomor itu.');

            try {
                PushAplikasi::keStaf($userId, $judul, $isi, ['tujuan' => 'daftar_wa', 'daftar_wa_id' => $id]);
            } catch (Throwable $e) {
                log_message('error', 'SuratTte daftar WA push: ' . $e->getMessage());
            }
            PesanSatima::keStaf($userId, $judul, $isi, KabarStaf::tautan('surat_tte_daftar_wa'), true, 'wa');
        } catch (Throwable $e) {
            log_message('error', 'SuratTte daftar WA kabar staf: ' . $e->getMessage());
        }
    }

    /**
     * Operator (akun tanpa batas wilayah dengan akses ubah menu Pendaftaran Mandiri WA) + kadus dusun warga.
     *
     * @return list<int>
     */
    public static function penerimaKabar(?string $dusun): array
    {
        $operator = User::where('active', 1)->where(static fn ($q) => $q->whereNull('batasi_wilayah')->orWhere('batasi_wilayah', 0))->get()
            ->filter(static fn (User $u): bool => can('u', ModulSeeder::SLUG_DAFTAR_WA, user: $u))
            ->pluck('id')->all();
        $kadus = AlurDesa::pakaiKadus() ? (new AksesKadus())->kadusUntukDusun($dusun)->pluck('id')->all() : [];

        return array_values(array_unique(array_map('intval', array_merge($operator, $kadus))));
    }

    /**
     * Balas lewat WA. $dalamJendela: penerima baru saja mengirim pesan, jadi WhatsApp Cloud API boleh pesan teks
     * biasa (tanpa template).
     */
    private static function balas(string $nomor, string $judul, string $isi, ?string $tautan = null, bool $dalamJendela = true): void
    {
        try {
            PesanSatima::keNomor($nomor, $judul, $isi, $tautan, $dalamJendela);
        } catch (Throwable $e) {
            log_message('error', 'SuratTte daftar WA balas: ' . $e->getMessage());
        }
    }

    private static function sudahDiputus(?object $daftar): string
    {
        if (! $daftar) {
            return 'Pendaftaran tidak ditemukan.';
        }

        $oleh = $daftar->diputus_oleh ? (string) DB::table('user')->where('id', $daftar->diputus_oleh)->value('nama') : '';

        return 'Pendaftaran ini sudah berstatus "' . (self::STATUS[$daftar->status] ?? $daftar->status) . '"' . ($oleh !== '' ? ' oleh ' . $oleh : '') . '.';
    }

    private static function putuskan(int $id, string $status, int $userId, string $keterangan = ''): void
    {
        self::query()->where('id', $id)->update([
            'status'       => $status,
            'diputus_oleh' => $userId ?: null,
            'diputus_pada' => date('Y-m-d H:i:s'),
            'keterangan'   => $keterangan !== '' ? mb_substr($keterangan, 0, 250) : null,
            'updated_at'   => date('Y-m-d H:i:s'),
        ]);
    }

    private static function jumlahGagal(string $nomor): int
    {
        return self::query()->where('nomor_wa', $nomor)->where('status', self::GAGAL)
            ->where('created_at', '>=', date('Y-m-d H:i:s', strtotime('-24 hours')))->count();
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function catat(array $data): int
    {
        $now = date('Y-m-d H:i:s');

        return (int) DB::table(self::TABEL)->insertGetId($data + ['config_id' => self::configId(), 'created_at' => $now, 'updated_at' => $now]);
    }

    public static function query()
    {
        return DB::table(self::TABEL)->where('config_id', self::configId());
    }

    private static function namaPendek(string $nama): string
    {
        return ucwords(strtolower(trim($nama)));
    }

    private static function configId(): int
    {
        return (int) identitas('id');
    }
}
