<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 * API Satima untuk aplikasi Android (Tahap 3): bantuan, pengaduan, pesan, dan laporan kehadiran perangkat oleh warga.
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

namespace Modules\ApiSatima\Http\Controllers\Api;

use App\Enums\SasaranEnum;
use App\Http\Transformers\PemerintahTransformer;
use App\Events\Pengaduan\PengaduanSubmitted;
use App\Events\Pesan\PesanMasukSubmitted;
use App\Models\BantuanPeserta;
use App\Models\Pamong;
use App\Models\Pengaduan;
use App\Models\Penduduk;
use App\Models\PesanMandiri;
use App\Rules\NotSpam;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Modules\Kehadiran\Models\KehadiranPengaduan;
use Modules\ApiSatima\Models\ApiWarga;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Layanan warga yang login. Aturan, batas, dan notifikasinya mengikuti Layanan Mandiri dan halaman web inti.
 */
class LayananWargaController extends ApiController
{
    // ---------------------------------------------------------------- Bantuan

    /**
     * Program bantuan yang diterima: sebagai perorangan (NIK), keluarga (No. KK), atau rumah tangga.
     */
    public function bantuan(Request $request): JsonResponse
    {
        $penduduk = $this->penduduk($this->akunWarga($request));

        $item = $this->queryBantuan($penduduk)
            ->orderByDesc('id')
            ->get()
            ->filter(static fn ($p): bool => $p->bantuan !== null)
            ->map(fn ($p): array => $this->ringkasBantuan($p))
            ->values();

        return $this->ok($item);
    }

    public function bantuanKartu(Request $request, int $id): BinaryFileResponse
    {
        $penduduk = $this->penduduk($this->akunWarga($request));
        $peserta  = $this->queryBantuan($penduduk)->where('id', $id)->first();
        if (! $peserta) {
            $this->gagal('Data bantuan tidak ditemukan.', 404);
        }

        $berkas = $peserta->kartu_peserta ? FCPATH . LOKASI_DOKUMEN . basename((string) $peserta->kartu_peserta) : null;
        if (! $berkas || ! is_file($berkas)) {
            $this->gagal('Kartu peserta belum diunggah desa.', 404);
        }

        return response()->download($berkas, basename($berkas));
    }

    // -------------------------------------------------------------- Pengaduan

    public function pengaduan(Request $request): JsonResponse
    {
        $penduduk = $this->penduduk($this->akunWarga($request));

        $query = Pengaduan::withoutGlobalScopes()
            ->where('config_id', identitas('id'))
            ->where('nik', (string) $penduduk->nik)
            ->whereNull('id_pengaduan')
            ->with(['child'])
            ->orderByDesc('created_at')->orderByDesc('id');

        return $this->ok($this->paginasi($request, $query, fn (Pengaduan $p): array => $this->ringkasPengaduan($p)));
    }

    public function pengaduanDetail(Request $request, int $id): JsonResponse
    {
        $penduduk = $this->penduduk($this->akunWarga($request));

        return $this->ok($this->ringkasPengaduan($this->pengaduanMilik($penduduk, $id), true));
    }

    public function pengaduanKirim(Request $request): JsonResponse
    {
        $penduduk = $this->penduduk($this->akunWarga($request));

        $batas = max(1, (int) setting('jumlah_aduan_pengguna'));
        $sudah = Pengaduan::withoutGlobalScopes()
            ->where('config_id', identitas('id'))
            ->where('nik', (string) $penduduk->nik)
            ->whereNull('id_pengaduan')
            ->whereDate('created_at', date('Y-m-d'))
            ->count();
        if ($sudah >= $batas) {
            $this->gagal("Pengaduan gagal dikirim. Anda hanya dapat mengirimkan {$batas} pengaduan dalam satu hari.", 429);
        }

        foreach (['email', 'telepon'] as $kolom) {
            if ($request->input($kolom) === '') {
                $request->merge([$kolom => null]);
            }
        }

        $data = $request->validate([
            'judul'   => ['required', 'string', 'min:5', 'max:100', 'not_regex:/<[^>]*>/', new NotSpam(threshold: 65)],
            'isi'     => ['required', 'string', 'min:10', 'max:5000', 'regex:/\S/', 'not_regex:/<[^>]*>/', new NotSpam(threshold: 70)],
            'email'   => ['nullable', 'email:rfc', 'max:100'],
            'telepon' => ['nullable', 'regex:/^(\+62|62|0)[0-9]{8,12}$/', 'max:15'],
            'foto'    => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:1024'],
        ], [
            'foto.max'   => 'Ukuran foto maksimal 1 MB.',
            'foto.mimes' => 'Foto harus JPG, PNG, atau WEBP.',
        ]);

        $foto = $request->hasFile('foto') ? $this->simpanGambar($request->file('foto'), LOKASI_PENGADUAN, strip_tags((string) $data['judul'])) : null;

        $email   = $data['email'] ?? ($penduduk->email ?: null);
        $telepon = $data['telepon'] ?? ($penduduk->telepon ?: null);

        $pengaduan = Pengaduan::create([
            'config_id'  => identitas('id'),
            'nik'        => bilangan((string) $penduduk->nik),
            'nama'       => nama($penduduk->nama),
            'email'      => $email ? email($email) : null,
            'telepon'    => $telepon ? mb_substr(bilangan($telepon), 0, 20) : null,
            'judul'      => bersihkan_xss($data['judul']),
            'isi'        => bersihkan_xss($data['isi']),
            'foto'       => $foto,
            'status'     => 1,
            'ip_address' => (string) $request->ip(),
        ]);

        try {
            event(new PengaduanSubmitted($pengaduan));
        } catch (Throwable $e) {
            logger()->error('Satima API: notifikasi pengaduan gagal: ' . $e->getMessage());
        }

        return $this->ok($this->ringkasPengaduan($pengaduan->fresh(['child']), true), 201);
    }

    // ------------------------------------------------------------------ Pesan

    /**
     * kotak=masuk (dari desa, bawaan) atau keluar (dikirim warga). Sama dengan menu Pesan Layanan Mandiri.
     */
    public function pesanDaftar(Request $request): JsonResponse
    {
        $warga = $this->akunWarga($request);
        $tipe  = $request->query('kotak', 'masuk') === 'keluar' ? PesanMandiri::MASUK : PesanMandiri::KELUAR;

        $query = PesanMandiri::where('penduduk_id', $warga->id_pend)
            ->where('tipe', $tipe)
            ->orderByDesc('tgl_upload');

        $hasil                = $this->paginasi($request, $query, fn (PesanMandiri $p): array => $this->ringkasPesan($p));
        $hasil['belum_dibaca'] = PesanMandiri::belumDibaca($warga->id_pend)->count();

        return $this->ok($hasil);
    }

    public function pesanBaca(Request $request, string $uuid): JsonResponse
    {
        $warga = $this->akunWarga($request);
        $pesan = PesanMandiri::where('uuid', $uuid)->where('penduduk_id', $warga->id_pend)->first();
        if (! $pesan) {
            $this->gagal('Pesan tidak ditemukan.', 404);
        }

        if ((int) $pesan->tipe === PesanMandiri::KELUAR && (int) $pesan->status !== PesanMandiri::READ) {
            $pesan->status = PesanMandiri::READ;
            $pesan->save();
        }

        return $this->ok($this->ringkasPesan($pesan, true));
    }

    public function pesanKirim(Request $request): JsonResponse
    {
        $warga = $this->akunWarga($request);

        $data = $request->validate([
            'subjek' => ['required', 'string', 'max:200'],
            'pesan'  => ['required', 'string', 'max:5000', 'regex:/\S/'],
        ]);

        $detik = (int) (config_item('rentang_kirim_pesan') ?: 60);
        $baru  = PesanMandiri::where('penduduk_id', $warga->id_pend)->where('tipe', PesanMandiri::MASUK)
            ->where('created_at', '>', now()->subSeconds($detik))->exists();
        if ($baru || PesanMandiri::hasDelay($warga->id_pend)) {
            $this->gagal("Anda mencapai batasan pengiriman pesan. Silakan kirim kembali pesan Anda setelah {$detik} detik.", 429);
        }

        $penduduk = $this->penduduk($warga);

        $pesan = PesanMandiri::create([
            'penduduk_id' => $warga->id_pend,
            'owner'       => mb_substr((string) $penduduk->nama, 0, 50),
            'subjek'      => bersihkan_xss(strip_tags($data['subjek'])),
            'komentar'    => bersihkan_xss(strip_tags($data['pesan'])),
            'tipe'        => PesanMandiri::MASUK,
            'status'      => PesanMandiri::UNREAD,
        ]);

        try {
            // Event inti meminta akun Layanan Mandiri; nama & RT dibawa untuk teks notifikasi Telegram.
            $pengirim       = clone $warga;
            $pengirim->nama = $penduduk->nama;
            $pengirim->rt   = $penduduk->wilayah?->rt;
            event(new PesanMasukSubmitted($pesan, $pengirim));
        } catch (Throwable $e) {
            logger()->error('Satima API: notifikasi pesan gagal: ' . $e->getMessage());
        }

        $pesan = $pesan->fresh() ?? $pesan;

        return $this->ok($this->ringkasPesan($pesan, true), 201);
    }

    // --------------------------------------------------- Kehadiran perangkat

    /**
     * Perangkat desa yang memakai absen, dengan status kehadiran hari ini. Warga dapat melaporkan perangkat yang
     * tercatat hadir tetapi tidak ada di kantor (sama dengan menu Kehadiran Perangkat Layanan Mandiri).
     */
    public function kehadiranPerangkat(Request $request): JsonResponse
    {
        $warga = $this->akunWarga($request);
        if (! $this->kehadiranAda()) {
            return $this->ok(['tampilkan' => false, 'item' => []]);
        }

        $tampil  = (string) setting('tampilkan_kehadiran') === '1';
        $pamong  = Pamong::with(['penduduk', 'jabatan',
            'kehadiranPerangkat' => static fn ($q) => $q->where('tanggal', date('Y-m-d')),
        ])->aktif()->where('kehadiran', 1)->urut()->get();

        // Relasi Pamong::kehadiranPengaduan inti memakai kolom 'id' yang tidak ada; laporan disimpan per pamong_id.
        $dilaporkan = KehadiranPengaduan::where('id_penduduk', $warga->id_pend)->whereDate('waktu', date('Y-m-d'))
            ->pluck('id_pamong')->map(static fn ($v): int => (int) $v)->all();

        $transformer = new PemerintahTransformer();
        $item        = $pamong->map(static function (Pamong $p) use ($dilaporkan, $tampil, $transformer): array {
            $data    = $transformer->transform($p);
            $hadir   = $p->kehadiranPerangkat->last();
            $sudah   = in_array((int) $p->pamong_id, $dilaporkan, true);
            $status  = $hadir?->status_kehadiran;

            return [
                'id'               => (int) $p->pamong_id,
                'nama'             => $data['nama'],
                'jabatan'          => $data['nama_jabatan'],
                'foto'             => $data['foto'],
                'status_kehadiran' => $status,
                'jam_masuk'        => $hadir?->jam_masuk,
                'jam_keluar'       => $hadir?->jam_keluar,
                'sudah_dilaporkan' => $sudah,
                'bisa_dilaporkan'  => $tampil && $status === 'hadir' && ! $sudah,
            ];
        })->values();

        return $this->ok(['tampilkan' => $tampil, 'item' => $item]);
    }

    public function laporPerangkat(Request $request, int $id): JsonResponse
    {
        $warga = $this->akunWarga($request);
        if (! $this->kehadiranAda() || (string) setting('tampilkan_kehadiran') !== '1') {
            $this->gagal('Laporan kehadiran perangkat tidak aktif di desa ini.', 403);
        }

        $data = $request->validate(['keterangan' => ['nullable', 'string', 'max:1000']]);

        $pamong = Pamong::aktif()->where('kehadiran', 1)->where('pamong_id', $id)->first();
        if (! $pamong) {
            $this->gagal('Perangkat desa tidak ditemukan.', 404);
        }

        $hadir = $pamong->kehadiranPerangkat()->where('tanggal', date('Y-m-d'))->orderByDesc('id')->first();
        if ($hadir?->status_kehadiran !== 'hadir') {
            $this->gagal('Perangkat ini tidak tercatat hadir hari ini, jadi tidak bisa dilaporkan.', 422);
        }

        $sudah = KehadiranPengaduan::where('id_pamong', $pamong->pamong_id)
            ->where('id_penduduk', $warga->id_pend)
            ->whereDate('waktu', date('Y-m-d'))
            ->exists();
        if ($sudah) {
            $this->gagal('Anda sudah melaporkan perangkat ini hari ini.', 409);
        }

        KehadiranPengaduan::create([
            'waktu'       => date('Y-m-d H:i:s'),
            'status'      => 1,
            'keterangan'  => isset($data['keterangan']) ? bersihkan_xss(strip_tags($data['keterangan'])) : null,
            'id_penduduk' => $warga->id_pend,
            'id_pamong'   => $pamong->pamong_id,
        ]);

        return $this->pesan('Laporan terkirim. Terima kasih.', 201);
    }

    // ---------------------------------------------------------------- Bantuan

    private function queryBantuan(Penduduk $penduduk): mixed
    {
        $nik  = (string) $penduduk->nik;
        $noKk = (string) ($penduduk->keluarga?->no_kk ?? '');
        $rtm  = (string) ($penduduk->id_rtm ?? '');

        return BantuanPeserta::with(['bantuan'])
            ->where(static function ($q) use ($nik, $noKk, $rtm): void {
                $q->where(static fn ($w) => $w->where('peserta', $nik)->whereHas('bantuan', static fn ($b) => $b->where('sasaran', SasaranEnum::PENDUDUK)));
                if ($noKk !== '' && $noKk !== '0') {
                    $q->orWhere(static fn ($w) => $w->where('peserta', $noKk)->whereHas('bantuan', static fn ($b) => $b->where('sasaran', SasaranEnum::KELUARGA)));
                }
                if ($rtm !== '' && $rtm !== '0') {
                    $q->orWhere(static fn ($w) => $w->where('peserta', $rtm)->whereHas('bantuan', static fn ($b) => $b->where('sasaran', SasaranEnum::RUMAH_TANGGA)));
                }
            });
    }

    /**
     * @return array<string, mixed>
     */
    private function ringkasBantuan(BantuanPeserta $p): array
    {
        $b     = $p->bantuan;
        $mulai = $b->getRawOriginal('sdate');
        $akhir = $b->getRawOriginal('edate');
        $hari  = date('Y-m-d');

        return [
            'id'          => (int) $p->id,
            'program_id'  => (int) $b->id,
            'nama'        => $b->nama,
            'keterangan'  => $b->ndesc,
            'sasaran'     => match ((int) $b->sasaran) {
                SasaranEnum::PENDUDUK     => 'penduduk',
                SasaranEnum::KELUARGA     => 'keluarga',
                SasaranEnum::RUMAH_TANGGA => 'rumah_tangga',
                default                   => 'kelompok',
            },
            'asal_dana'   => $b->asaldana,
            'mulai'       => $this->tanggal($mulai),
            'selesai'     => $this->tanggal($akhir),
            'aktif'       => $mulai <= $hari && $akhir >= $hari,
            'kartu'       => [
                'nomor'         => $p->no_id_kartu ?: null,
                'nik'           => $p->kartu_nik ?: null,
                'nama'          => $p->kartu_nama ?: null,
                'tempat_lahir'  => $p->kartu_tempat_lahir ?: null,
                'tanggal_lahir' => $this->tanggal($p->kartu_tanggal_lahir),
                'alamat'        => $p->kartu_alamat ?: null,
                'bisa_diunduh'  => $p->kartu_peserta && is_file(FCPATH . LOKASI_DOKUMEN . basename((string) $p->kartu_peserta)),
            ],
        ];
    }

    // -------------------------------------------------------------- Pengaduan

    private function pengaduanMilik(Penduduk $penduduk, int $id): Pengaduan
    {
        $pengaduan = Pengaduan::withoutGlobalScopes()
            ->where('config_id', identitas('id'))
            ->where('nik', (string) $penduduk->nik)
            ->whereNull('id_pengaduan')
            ->with(['child'])
            ->find($id);
        if (! $pengaduan instanceof Pengaduan) {
            $this->gagal('Pengaduan tidak ditemukan.', 404);
        }

        return $pengaduan;
    }

    /**
     * @return array<string, mixed>
     */
    private function ringkasPengaduan(Pengaduan $p, bool $lengkap = false): array
    {
        $status = (int) $p->status;
        $hasil  = [
            'id'               => (int) $p->id,
            'judul'            => $p->judul,
            'status'           => $status,
            'status_label'     => match ($status) {
                1       => 'Menunggu Diproses',
                2       => 'Sedang Diproses',
                3       => 'Selesai Diproses',
                default => (string) $status,
            },
            'jumlah_tanggapan' => $p->child->count(),
            'dibuat'           => $this->waktu($p->getRawOriginal('created_at')),
        ];

        if (! $lengkap) {
            return $hasil;
        }

        return $hasil + [
            'isi'       => $p->isi,
            'foto'      => $this->fotoPengaduan($p->foto),
            'email'     => $p->email,
            'telepon'   => $p->telepon,
            'tanggapan' => $p->child->sortBy('created_at')->map(fn (Pengaduan $t): array => [
                'id'     => (int) $t->id,
                'nama'   => $t->nama,
                'isi'    => $t->isi,
                'waktu'  => $this->waktu($t->getRawOriginal('created_at')),
            ])->values(),
        ];
    }

    private function fotoPengaduan(?string $foto): ?string
    {
        if (! $foto || ! is_file(FCPATH . LOKASI_PENGADUAN . basename($foto))) {
            return null;
        }

        return base_url(LOKASI_PENGADUAN . basename($foto));
    }

    // ------------------------------------------------------------------ Pesan

    /**
     * @return array<string, mixed>
     */
    private function ringkasPesan(PesanMandiri $p, bool $lengkap = false): array
    {
        $masuk = (int) $p->tipe === PesanMandiri::KELUAR;
        $hasil = [
            'id'         => $p->uuid,
            'kotak'      => $masuk ? 'masuk' : 'keluar',
            'subjek'     => $p->subjek,
            'pengirim'   => $masuk ? 'Pemerintah Desa' : $p->owner,
            'dibaca'     => (int) $p->status === PesanMandiri::READ,
            'waktu'      => $this->waktu($p->getRawOriginal('created_at') ?: $p->getRawOriginal('tgl_upload')),
            'cuplikan'   => \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) $p->komentar))), 120),
        ];

        return $lengkap ? $hasil + ['isi' => $p->komentar] : $hasil;
    }

    // --------------------------------------------------- Kehadiran perangkat

    private function kehadiranAda(): bool
    {
        try {
            return Schema::hasTable('kehadiran_perangkat_desa') && Schema::hasTable('kehadiran_pengaduan');
        } catch (Throwable) {
            return false;
        }
    }

    // ------------------------------------------------------------------ Umum

    private function penduduk(ApiWarga $warga): Penduduk
    {
        $penduduk = Penduduk::withoutGlobalScopes()->with(['keluarga', 'wilayah'])->find($warga->id_pend);
        if (! $penduduk instanceof Penduduk) {
            $this->gagal('Data penduduk tidak ditemukan.', 404);
        }

        return $penduduk;
    }
}
