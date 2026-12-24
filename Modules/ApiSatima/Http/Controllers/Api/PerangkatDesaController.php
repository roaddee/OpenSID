<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 * API Satima untuk aplikasi Android (Tahap 4): perangkat desa — profil, ganti sandi, beranda, absen kehadiran
 * berbasis GPS, riwayat dan rekap kehadiran, laporan warga.
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

namespace Modules\ApiSatima\Http\Controllers\Api;

use App\Enums\StatusEnum;
use App\Http\Transformers\PemerintahTransformer;
use App\Models\Pamong;
use App\Models\Wilayah;
use App\Rules\MatchesCurrentPassword;
use App\Rules\NotInPasswordHistory;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Kehadiran\Models\JamKerja;
use Modules\Kehadiran\Models\Kehadiran;
use Modules\Kehadiran\Models\KehadiranPengaduan;
use Modules\ApiSatima\Database\Seeders\SettingSeeder;
use Modules\ApiSatima\Models\ApiStaf;
use Modules\ApiSatima\Models\KehadiranLokasi;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Absen lewat aplikasi menggantikan syarat "gawai terdaftar" (IP/MAC/anjungan) di web inti dengan lokasi GPS:
 * perangkat harus berada dalam radius setelan `jarak_kehadiran` (meter) dari koordinat kantor desa (Identitas Desa).
 * Aturan hari libur, jam kerja, dan status kehadiran sama dengan Modules/Kehadiran (PerangkatController::checkInOut).
 */
class PerangkatDesaController extends ApiController
{
    /**
     * Akurasi GPS terburuk yang diterima (meter). Di atas ini lokasi dianggap tidak bisa dipercaya.
     */
    public const AKURASI_MAKS = 100;

    public const STATUS_KELUAR = 'tidak berada di kantor';

    private const STATUS_HADIR      = ['hadir', 'lupa melapor keluar', 'tidak berada di kantor'];
    private const STATUS_DINAS_LUAR = ['dinas_luar_kota', 'dinas luar'];
    private const HARI              = [
        'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis',
        'Friday' => 'Jumat', 'Saturday' => 'Sabtu', 'Sunday' => 'Minggu',
    ];

    // ------------------------------------------------------------------ Profil

    public function profil(Request $request): JsonResponse
    {
        $user   = $this->akunStaf($request);
        $pamong = $this->pamong($user);

        $dataPamong = null;
        if ($pamong) {
            $t          = (new PemerintahTransformer())->transform($pamong);
            $dataPamong = [
                'id'        => (int) $pamong->pamong_id,
                'nama'      => $t['nama'] ?: $pamong->penduduk?->nama,
                'jabatan'   => $t['nama_jabatan'],
                'nip'       => $pamong->pamong_nip ?: null,
                'niap'      => $pamong->pamong_niap ?: null,
                'nik'       => $pamong->pamong_nik ?: ($pamong->penduduk?->nik ? (string) $pamong->penduduk->nik : null),
                'pangkat'   => $pamong->pamong_pangkat ?: null,
                'no_sk'     => $pamong->pamong_nosk ?: null,
                'tanggal_sk' => $this->tanggal($pamong->pamong_tglsk),
                'foto'      => $t['foto'],
                'absen'     => (int) $pamong->kehadiran === 1,
            ];
        }

        return $this->ok([
            'nama'     => $user->nama,
            'username' => $user->username,
            'email'    => $user->email ?: null,
            'telepon'  => $user->phone ?: null,
            'grup'     => $user->userGrup?->nama ?? null,
            'peran'    => $this->peranStaf($user),
            'dusun'    => $this->dusunAkun($user),
            'pamong'   => $dataPamong,
        ]);
    }

    /**
     * Dusun yang boleh dilihat akun (batas wilayah bawaan OpenSID); null = semua dusun.
     *
     * @return list<string>|null
     */
    private function dusunAkun(ApiStaf $user): ?array
    {
        if (! $user->batasi_wilayah) {
            return null;
        }

        $ids = array_filter(array_map('intval', (array) ($user->akses_wilayah ?? [])));

        return $ids === [] ? [] : Wilayah::whereIn('id', $ids)->pluck('dusun')->filter()->unique()->values()->all();
    }

    /**
     * Ganti kata sandi dengan aturan yang sama dengan menu Profil web (Pengguna::validate_password). Semua token akun
     * dicabut, token baru untuk perangkat ini diterbitkan.
     */
    public function gantiSandi(Request $request): JsonResponse
    {
        $user = $this->akunStaf($request);

        if (config_item('demo_mode') && (int) $user->id_grup === 1) {
            $this->gagal('Dalam mode demo, pengguna dengan grup Super Admin tidak dapat mengubah kata sandi.', 403);
        }

        $data = $request->validate([
            'sandi_lama'            => ['required', 'string', new MatchesCurrentPassword($user)],
            'sandi_baru'            => ['required', 'string', 'different:sandi_lama', 'regex:/^(?=.*\d)(?=.*[a-z])(?=.*[A-Z])(?=.*[^a-zA-Z0-9])(?!.*\s).{8,20}$/', new NotInPasswordHistory($user)],
            'sandi_baru_konfirmasi' => ['required', 'same:sandi_baru'],
        ], [
            'sandi_baru.different'       => 'Sandi baru harus berbeda dengan sandi lama.',
            'sandi_baru.regex'           => 'Sandi baru ' . SYARAT_SANDI . '.',
            'sandi_baru_konfirmasi.same' => 'Konfirmasi sandi baru tidak sama.',
        ]);

        $user->password = Hash::make($data['sandi_baru']);
        $user->save();

        $nama = (string) ($request->user()->currentAccessToken()?->name ?: 'aplikasi');
        $user->tokens()->delete();

        return $this->terbitkan($user, ['staf'], $nama, ['tipe' => 'staf', 'peran' => $this->peranStaf($user)]);
    }

    /**
     * Ringkasan untuk layar awal aplikasi: kehadiran hari ini dan jumlah surat yang menunggu tindakan.
     */
    public function beranda(Request $request): JsonResponse
    {
        $user   = $this->akunStaf($request);
        $pamong = $this->pamong($user);

        $surat = null;
        if ($this->jembatan()->aktif()) {
            try {
                // Akun tanpa akses surat: null, bukan larik kosong ([] di JSON bukan objek dan menggagalkan aplikasi).
                $surat = $this->jembatan()->ringkasanBeranda($user);
            } catch (Throwable $e) {
                logger()->error('Satima API: ringkasan surat beranda gagal: ' . $e->getMessage());
            }
        }

        return $this->ok([
            'peran'     => $this->peranStaf($user),
            'kehadiran' => $pamong && $this->kehadiranAda() ? $this->statusHariIni($pamong) : null,
            'surat'     => $surat,
        ]);
    }

    // ---------------------------------------------------------------- Kehadiran

    /**
     * Status absen hari ini: apakah bisa masuk/keluar sekarang, kehadiran aktif, koordinat kantor dan radius,
     * pilihan alasan keluar.
     */
    public function kehadiranStatus(Request $request): JsonResponse
    {
        $pamong = $this->pamongAbsen($this->akunStaf($request));

        return $this->ok($this->statusHariIni($pamong));
    }

    public function kehadiranMasuk(Request $request): JsonResponse
    {
        $user   = $this->akunStaf($request);
        $pamong = $this->pamongAbsen($user);
        $lokasi = $this->lokasi($request);
        $aturan = $this->aturanHariIni();
        if (! $aturan['bisa_absen']) {
            $this->gagal($aturan['pesan'], 422);
        }

        if ($this->kehadiranAktif($pamong)) {
            $this->gagal('Anda sudah absen masuk dan belum absen keluar.', 409);
        }

        $kehadiran = Kehadiran::create([
            'tanggal'          => date('Y-m-d'),
            'pamong_id'        => $pamong->pamong_id,
            'jam_masuk'        => date('H:i'),
            'status_kehadiran' => 'hadir',
        ]);
        $this->catatLokasi($request, $user, $pamong, $kehadiran, 'masuk', $lokasi);

        return $this->ok($this->statusHariIni($pamong) + ['pesan' => 'Absen masuk tercatat pukul ' . date('H:i') . '.'], 201);
    }

    public function kehadiranKeluar(Request $request): JsonResponse
    {
        $user   = $this->akunStaf($request);
        $pamong = $this->pamongAbsen($user);
        $lokasi = $this->lokasi($request);

        $alasan = strtolower(trim((string) $request->input('alasan', '')));
        if ($alasan === '' || $alasan === 'hadir') {
            $alasan = self::STATUS_KELUAR;
        }
        $pilihan = $this->pilihanAlasan();
        if (! in_array($alasan, array_map('strtolower', $pilihan), true)) {
            abort(response()->json(['message' => 'Alasan keluar tidak dikenal.', 'errors' => ['alasan' => ['Pilih salah satu alasan keluar.']]], 422));
        }

        $aktif = $this->kehadiranAktif($pamong);
        if (! $aktif) {
            $this->gagal('Anda belum absen masuk hari ini.', 409);
        }

        $aktif->update(['jam_keluar' => date('H:i'), 'status_kehadiran' => $alasan]);
        $this->catatLokasi($request, $user, $pamong, $aktif, 'keluar', $lokasi);

        return $this->ok($this->statusHariIni($pamong) + ['pesan' => 'Absen keluar tercatat pukul ' . date('H:i') . '.']);
    }

    /**
     * Riwayat kehadiran sebulan (bawaan bulan ini), satu baris per hari sampai hari ini, termasuk hari kerja tanpa
     * catatan (tanpa keterangan) dan hari libur.
     */
    public function kehadiranRiwayat(Request $request): JsonResponse
    {
        $pamong = $this->pamongAbsen($this->akunStaf($request), false);
        [$tahun, $bulan] = $this->periode($request);

        $catatan   = $this->catatanBulan($pamong, $tahun, $bulan)->groupBy(static fn ($k): string => Carbon::parse($k->tanggal)->format('Y-m-d'));
        $hariKerja = $this->hariKerja($tahun, $bulan);
        $libur     = DB::table('kehadiran_hari_libur')->where('config_id', identitas('id'))->whereYear('tanggal', $tahun)->whereMonth('tanggal', $bulan)->get()->keyBy(static fn ($h): string => Carbon::parse($h->tanggal)->format('Y-m-d'));
        $lokasi    = $this->lokasiBulan($pamong, $tahun, $bulan);

        $akhir = Carbon::create($tahun, $bulan, 1)->endOfMonth();
        if ($akhir->isFuture()) {
            $akhir = Carbon::today();
        }

        $hari = [];
        for ($tgl = Carbon::create($tahun, $bulan, 1); $tgl->lte($akhir); $tgl->addDay()) {
            $kunci = $tgl->format('Y-m-d');
            $baris = $catatan[$kunci] ?? collect();
            $kerja = in_array($kunci, $hariKerja, true);

            $hari[] = [
                'tanggal'   => $kunci,
                'hari'      => self::HARI[$tgl->englishDayOfWeek],
                'hari_kerja' => $kerja,
                'libur'     => $libur[$kunci]->keterangan ?? null,
                'status'    => $baris->isNotEmpty() ? $this->labelStatus($baris->last()) : ($kerja && $tgl->lt(Carbon::today()) ? 'tanpa keterangan' : null),
                'catatan'   => $baris->map(fn ($k): array => [
                    'jam_masuk'  => $k->jam_masuk,
                    'jam_keluar' => $k->jam_keluar,
                    'status'     => $this->labelStatus($k),
                    'lewat_aplikasi' => isset($lokasi[$k->id]),
                    'foto_masuk'     => isset($lokasi[$k->id]['masuk']) ? $this->urlFoto((int) $k->id, 'masuk') : null,
                    'foto_keluar'    => isset($lokasi[$k->id]['keluar']) ? $this->urlFoto((int) $k->id, 'keluar') : null,
                ])->values(),
            ];
        }

        return $this->ok(['bulan' => sprintf('%04d-%02d', $tahun, $bulan), 'hari' => array_reverse($hari)]);
    }

    /**
     * Rekap sebulan dengan hitungan yang sama dengan menu Rekapitulasi Kehadiran (admin), hanya untuk akun ini.
     */
    public function kehadiranRekap(Request $request): JsonResponse
    {
        $pamong = $this->pamongAbsen($this->akunStaf($request), false);
        [$tahun, $bulan] = $this->periode($request);

        $hariKerja = $this->hariKerja($tahun, $bulan);
        $catatan   = $this->catatanBulan($pamong, $tahun, $bulan)->keyBy(static fn ($k): string => Carbon::parse($k->tanggal)->format('Y-m-d'));

        $hitung = ['hadir' => 0, 'izin' => 0, 'sakit' => 0, 'cuti' => 0, 'dinas_luar' => 0, 'tanpa_keterangan' => 0];
        $hariIni = date('Y-m-d');
        $sampai  = 0;
        foreach ($hariKerja as $tgl) {
            if ($tgl > $hariIni) {
                continue;
            }
            $sampai++;
            if (! isset($catatan[$tgl])) {
                if ($tgl < $hariIni) {
                    $hitung['tanpa_keterangan']++;
                }

                continue;
            }
            $status = strtolower(trim((string) $catatan[$tgl]->status_kehadiran));
            match (true) {
                in_array($status, self::STATUS_HADIR, true)      => $hitung['hadir']++,
                $status === 'izin'                               => $hitung['izin']++,
                $status === 'sakit'                              => $hitung['sakit']++,
                $status === 'cuti'                               => $hitung['cuti']++,
                in_array($status, self::STATUS_DINAS_LUAR, true) => $hitung['dinas_luar']++,
                default                                          => $hitung['tanpa_keterangan']++,
            };
        }

        $laporan = KehadiranPengaduan::where('id_pamong', $pamong->pamong_id)
            ->whereYear('waktu', $tahun)->whereMonth('waktu', $bulan)->count();

        return $this->ok([
            'bulan'               => sprintf('%04d-%02d', $tahun, $bulan),
            'hari_kerja'          => count($hariKerja),
            'hari_kerja_berjalan' => $sampai,
        ] + $hitung + [
            'jumlah_absen'  => $hitung['izin'] + $hitung['sakit'] + $hitung['cuti'] + $hitung['dinas_luar'] + $hitung['tanpa_keterangan'],
            'laporan_warga' => $laporan,
        ]);
    }

    /**
     * Laporan warga bahwa perangkat ini tercatat hadir tetapi tidak ada di kantor (menu Kehadiran Perangkat
     * Layanan Mandiri). Nama pelapor tidak ditampilkan.
     */
    public function laporanWarga(Request $request): JsonResponse
    {
        $pamong = $this->pamongAbsen($this->akunStaf($request), false);
        [$tahun, $bulan] = $this->periode($request);

        $daftar = KehadiranPengaduan::where('id_pamong', $pamong->pamong_id)
            ->whereYear('waktu', $tahun)->whereMonth('waktu', $bulan)
            ->orderByDesc('waktu')->get()
            ->map(fn ($l): array => [
                'id'         => (int) $l->id,
                'waktu'      => $this->waktu($l->waktu),
                'keterangan' => $l->keterangan ?: null,
            ])->values();

        return $this->ok(['bulan' => sprintf('%04d-%02d', $tahun, $bulan), 'item' => $daftar]);
    }

    // ------------------------------------------------------------------ Bantuan

    private function pamong(ApiStaf $user): ?Pamong
    {
        if (! $user->pamong_id) {
            return null;
        }

        return Pamong::with(['jabatan', 'penduduk'])->where('pamong_id', $user->pamong_id)->where('pamong_status', StatusEnum::YA)->first();
    }

    /**
     * Pamong aktif yang terhubung ke akun, dan fitur kehadiran desa aktif.
     */
    private function pamongAbsen(ApiStaf $user, bool $wajibTampil = true): Pamong
    {
        if (! $this->kehadiranAda()) {
            $this->gagal('Modul kehadiran tidak tersedia di desa ini.', 404);
        }
        if ($wajibTampil && (string) setting('tampilkan_kehadiran') === '0') {
            $this->gagal('Fitur kehadiran perangkat tidak aktif di desa ini.', 403);
        }

        $pamong = $this->pamong($user);
        if (! $pamong) {
            $this->gagal('Akun Anda belum terhubung dengan data perangkat desa (Pemerintah Desa) yang aktif.', 403);
        }

        return $pamong;
    }

    private function kehadiranAda(): bool
    {
        try {
            return Schema::hasTable('kehadiran_perangkat_desa') && Schema::hasTable('kehadiran_jam_kerja');
        } catch (Throwable) {
            return false;
        }
    }

    private function kehadiranAktif(Pamong $pamong): ?Kehadiran
    {
        return Kehadiran::where('tanggal', date('Y-m-d'))
            ->where('pamong_id', $pamong->pamong_id)
            ->whereNull('jam_keluar')
            ->orderByDesc('jam_masuk')->orderByDesc('id')
            ->first();
    }

    /**
     * Sama dengan PerangkatController::deteksi() inti tanpa syarat gawai: tidak boleh absen pada hari libur terdaftar,
     * hari nonaktif di Jam Kerja, atau di luar jam kerja (+/- rentang waktu masuk/keluar). Nama hari dihitung sendiri
     * karena bahasa Carbon di rute API tidak selalu bahasa Indonesia.
     *
     * @return array{bisa_absen: bool, pesan: string|null, jam_kerja: array<string, string>|null}
     */
    private function aturanHariIni(): array
    {
        $hari  = self::HARI[Carbon::now()->englishDayOfWeek];
        // Dibaca langsung (tanpa cache model) supaya perubahan jam kerja/hari libur langsung berlaku di aplikasi.
        $libur = DB::table('kehadiran_hari_libur')->where('config_id', identitas('id'))->where('tanggal', date('Y-m-d'))->first();
        $jam   = DB::table('kehadiran_jam_kerja')->where('config_id', identitas('id'))->where('nama_hari', $hari)->first();

        $masuk  = (int) (setting('rentang_waktu_masuk') ?: JamKerja::RENTANG_WAKTU_MASUK);
        $keluar = (int) (setting('rentang_waktu_keluar') ?: JamKerja::RENTANG_WAKTU_KELUAR);

        $jamKerja = $jam ? [
            'masuk'       => substr((string) $jam->jam_masuk, 0, 5),
            'keluar'      => substr((string) $jam->jam_keluar, 0, 5),
            'buka_absen'  => Carbon::parse($jam->jam_masuk)->subMinutes($masuk)->format('H:i'),
            'tutup_absen' => Carbon::parse($jam->jam_keluar)->addMinutes($keluar)->format('H:i'),
        ] : null;

        $pesan = match (true) {
            $libur !== null                              => $libur->keterangan ?: 'Hari ini hari libur.',
            ! $jam || ! $jam->status                     => "Hari {$hari} adalah hari libur!",
            date('H:i') < $jamKerja['buka_absen']
                || date('H:i') > $jamKerja['tutup_absen'] => "Jam kerja hari ini dimulai dari {$jamKerja['masuk']} hingga {$jamKerja['keluar']}",
            default                                      => null,
        };

        return ['bisa_absen' => $pesan === null, 'pesan' => $pesan, 'jam_kerja' => $jamKerja];
    }

    /**
     * @return array<string, mixed>
     */
    private function statusHariIni(Pamong $pamong): array
    {
        $aturan = $this->aturanHariIni();
        $this->tutupLupaAbsen($pamong, $aturan);
        $aktif  = $this->kehadiranAktif($pamong);
        $kantor = $this->kantor();

        $catatan = Kehadiran::where('tanggal', date('Y-m-d'))->where('pamong_id', $pamong->pamong_id)
            ->orderBy('jam_masuk')->orderBy('id')->get()
            ->map(fn ($k): array => ['jam_masuk' => $k->jam_masuk, 'jam_keluar' => $k->jam_keluar, 'status' => $this->labelStatus($k)])->values();

        return [
            'tanggal'       => date('Y-m-d'),
            'aktif'         => (string) setting('tampilkan_kehadiran') !== '0',
            'bisa_masuk'    => $aturan['bisa_absen'] && ! $aktif,
            'bisa_keluar'   => (bool) $aktif,
            'pesan'         => $aturan['pesan'],
            'jam_kerja'     => $aturan['jam_kerja'],
            'sedang_hadir'  => $aktif ? ['jam_masuk' => $aktif->jam_masuk] : null,
            'catatan'       => $catatan,
            'kantor'        => $kantor,
            'radius_meter'  => $this->radius(),
            'akurasi_maks'  => self::AKURASI_MAKS,
            'alasan_keluar' => $this->pilihanAlasan(),
            'wajib_selfie'  => $this->wajibSelfie(),
        ];
    }

    /**
     * Padanan cek_kehadiran() inti untuk akun ini saja, dengan jam kerja yang dibaca langsung: kehadiran yang masih
     * terbuka dari hari sebelumnya, atau hari ini setelah batas absen keluar, ditutup sebagai "lupa melapor keluar"
     * dengan jam keluar = jam pulang hari itu.
     *
     * @param array{bisa_absen: bool, pesan: string|null, jam_kerja: array<string, string>|null} $aturan
     */
    private function tutupLupaAbsen(Pamong $pamong, array $aturan): void
    {
        $terbuka = Kehadiran::where('pamong_id', $pamong->pamong_id)->where('status_kehadiran', 'hadir')->whereNull('jam_keluar')->get();
        foreach ($terbuka as $k) {
            $tanggal = Carbon::parse($k->tanggal)->format('Y-m-d');
            $lewat   = $tanggal < date('Y-m-d') || ($aturan['jam_kerja'] && date('H:i') > $aturan['jam_kerja']['tutup_absen']);
            if (! $lewat) {
                continue;
            }
            $jam = DB::table('kehadiran_jam_kerja')->where('config_id', identitas('id'))
                ->where('nama_hari', self::HARI[Carbon::parse($tanggal)->englishDayOfWeek])->value('jam_keluar');
            $k->update(['jam_keluar' => $jam ?: $k->jam_masuk, 'status_kehadiran' => 'lupa melapor keluar']);
        }
    }

    /**
     * Lokasi dari aplikasi: lat, lng, akurasi (meter). Ditolak bila koordinat kantor belum diatur, akurasi terlalu
     * buruk, atau di luar radius kantor.
     *
     * @return array<string, mixed>
     */
    private function lokasi(Request $request): array
    {
        $wajib = $this->wajibSelfie();
        $data  = $request->validate([
            'lat'                 => ['required', 'numeric', 'between:-90,90'],
            'lng'                 => ['required', 'numeric', 'between:-180,180'],
            'akurasi'             => ['nullable', 'numeric', 'min:0'],
            'foto'                => [$wajib ? 'required' : 'nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:' . $this->batasUnggahKb(2)],
            'keaktifan_lolos'     => $wajib ? ['required', 'in:1'] : ['nullable', 'boolean'],
            'keaktifan_langkah'   => ['nullable', 'string', 'max:100'],
            'keaktifan_durasi_ms' => ['nullable', 'integer', 'min:0', 'max:600000'],
        ], [
            'lat.required'             => 'Lokasi GPS wajib dikirim.',
            'lng.required'             => 'Lokasi GPS wajib dikirim.',
            'foto.required'            => 'Foto selfie wajib untuk absen.',
            'foto.mimes'               => 'Foto selfie harus JPG, PNG, atau WEBP.',
            'foto.max'                 => 'Ukuran foto selfie terlalu besar.',
            'keaktifan_lolos.required' => 'Cek keaktifan wajah belum lolos.',
            'keaktifan_lolos.in'       => 'Cek keaktifan wajah belum lolos.',
        ]);

        $kantor = $this->kantor();
        if (! $kantor) {
            $this->gagal('Koordinat kantor desa belum diatur di Identitas Desa. Hubungi admin desa.', 422);
        }

        $akurasi = isset($data['akurasi']) ? (float) $data['akurasi'] : null;
        if ($akurasi !== null && $akurasi > self::AKURASI_MAKS) {
            $this->gagal('Sinyal GPS kurang akurat (±' . round($akurasi) . ' m). Coba lagi di tempat terbuka.', 422);
        }

        $jarak  = $this->jarak((float) $data['lat'], (float) $data['lng'], $kantor['lat'], $kantor['lng']);
        $radius = $this->radius();
        if ($jarak > $radius) {
            abort(response()->json([
                'message' => 'Anda berada ' . number_format($jarak, 0, ',', '.') . " m dari kantor desa. Absen hanya bisa dalam radius {$radius} m.",
                'jarak'   => round($jarak, 1),
                'radius'  => $radius,
            ], 422));
        }

        return [
            'lat'       => (float) $data['lat'],
            'lng'       => (float) $data['lng'],
            'akurasi'   => $akurasi,
            'jarak'     => $jarak,
            'keaktifan' => isset($data['keaktifan_lolos']) ? (bool) $data['keaktifan_lolos'] : null,
            'langkah'   => isset($data['keaktifan_langkah']) ? mb_substr(strip_tags((string) $data['keaktifan_langkah']), 0, 100) : null,
            'durasi'    => isset($data['keaktifan_durasi_ms']) ? (int) $data['keaktifan_durasi_ms'] : null,
        ];
    }

    /**
     * @return array{lat: float, lng: float}|null
     */
    private function kantor(): ?array
    {
        $desa = DB::table('config')->where('id', identitas('id'))->first(['lat', 'lng']);
        $lat  = $desa->lat ?? null;
        $lng  = $desa->lng ?? null;

        if (! is_numeric($lat) || ! is_numeric($lng) || ((float) $lat === 0.0 && (float) $lng === 0.0)) {
            return null;
        }

        return ['lat' => (float) $lat, 'lng' => (float) $lng];
    }

    private function radius(): int
    {
        return max(1, (int) (setting('jarak_kehadiran') ?: 50));
    }

    /**
     * Jarak haversine dalam meter.
     */
    private function jarak(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r    = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a    = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * @param array<string, mixed> $lokasi
     */
    private function catatLokasi(Request $request, ApiStaf $user, Pamong $pamong, Kehadiran $kehadiran, string $jenis, array $lokasi): void
    {
        try {
            KehadiranLokasi::create([
                'kehadiran_id' => $kehadiran->id,
                'pamong_id'    => $pamong->pamong_id,
                'user_id'      => $user->id,
                'jenis'        => $jenis,
                'lat'          => $lokasi['lat'],
                'lng'          => $lokasi['lng'],
                'akurasi'      => $lokasi['akurasi'],
                'jarak'        => round($lokasi['jarak'], 2),
                'foto'         => $request->hasFile('foto') ? $this->simpanSelfie($request, $pamong, $jenis) : null,
                'keaktifan_lolos'     => $lokasi['keaktifan'],
                'keaktifan_langkah'   => $lokasi['langkah'],
                'keaktifan_durasi_ms' => $lokasi['durasi'],
                'token_id'     => $request->user()->currentAccessToken()?->id,
            ]);
        } catch (Throwable $e) {
            logger()->error('Satima API: catat lokasi kehadiran gagal: ' . $e->getMessage());
        }
    }

    private function wajibSelfie(): bool
    {
        return (string) (setting(SettingSeeder::WAJIB_SELFIE) ?? '0') === '1';
    }

    /**
     * Simpan selfie di luar folder publik (storage/app/satima/selfie), sebagai webp bila GD tersedia.
     */
    private function simpanSelfie(Request $request, Pamong $pamong, string $jenis): string
    {
        $folder = KehadiranLokasi::folderFoto();
        if (! is_dir($folder)) {
            mkdir($folder, 0755, true);
        }

        $berkas   = $request->file('foto');
        $dasar    = sprintf('%d_%s_%s_%s', $pamong->pamong_id, date('Ymd_His'), $jenis, Str::lower(Str::random(6)));
        $ekstensi = strtolower($berkas->getClientOriginalExtension() ?: (string) $berkas->extension()) ?: 'jpg';
        $ekstensi = in_array($ekstensi, ['jpg', 'jpeg', 'png', 'webp'], true) ? $ekstensi : 'jpg';
        $berkas->move($folder, $dasar . '.' . $ekstensi);

        if ($ekstensi !== 'webp' && extension_loaded('gd')) {
            try {
                $gambar = \Spatie\Image\Image::useImageDriver('gd')->loadFile($folder . $dasar . '.' . $ekstensi);
                if ($gambar->getWidth() > 720) {
                    $gambar->width(720);
                }
                $gambar->format('webp')->save($folder . $dasar . '.webp');
                @unlink($folder . $dasar . '.' . $ekstensi);

                return $dasar . '.webp';
            } catch (Throwable) {
                // simpan apa adanya
            }
        }

        return $dasar . '.' . $ekstensi;
    }

    /**
     * Foto selfie absen milik akun ini. jenis = masuk | keluar.
     */
    public function kehadiranFoto(Request $request, int $id): BinaryFileResponse
    {
        $pamong = $this->pamongAbsen($this->akunStaf($request), false);
        $jenis  = $request->query('jenis', 'masuk') === 'keluar' ? 'keluar' : 'masuk';

        $foto = KehadiranLokasi::where('kehadiran_id', $id)->where('pamong_id', $pamong->pamong_id)->where('jenis', $jenis)
            ->whereNotNull('foto')->orderByDesc('id')->value('foto');
        $path = $foto ? KehadiranLokasi::folderFoto() . basename((string) $foto) : null;
        if (! $path || ! is_file($path)) {
            $this->gagal('Foto tidak ditemukan.', 404);
        }

        return response()->file($path, ['Cache-Control' => 'private, max-age=86400']);
    }

    /**
     * @return list<string>
     */
    private function pilihanAlasan(): array
    {
        try {
            $alasan = DB::table('kehadiran_alasan_keluar')->where('config_id', identitas('id'))->pluck('alasan')->map(static fn ($a): string => strtolower(trim((string) $a)))->filter()->all();
        } catch (Throwable) {
            $alasan = [];
        }

        return array_values(array_unique(array_merge([self::STATUS_KELUAR], $alasan)));
    }

    private function labelStatus(object $k): string
    {
        $status = strtolower(trim((string) $k->status_kehadiran));
        if ($status === '') {
            return $k->jam_masuk && $k->jam_keluar ? self::STATUS_KELUAR : ($k->jam_masuk ? 'lupa melapor keluar' : 'belum ditentukan');
        }
        if ($status === 'hadir' && $k->jam_keluar) {
            return self::STATUS_KELUAR;
        }

        return $status;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function periode(Request $request): array
    {
        $bulan = (string) $request->query('bulan', date('Y-m'));
        if (! preg_match('/^(\d{4})-(\d{2})$/', $bulan, $m) || (int) $m[2] < 1 || (int) $m[2] > 12 || (int) $m[1] < 2000 || (int) $m[1] > 2100) {
            abort(response()->json(['message' => 'Format bulan harus YYYY-MM.', 'errors' => ['bulan' => ['Format bulan harus YYYY-MM.']]], 422));
        }

        return [(int) $m[1], (int) $m[2]];
    }

    private function catatanBulan(Pamong $pamong, int $tahun, int $bulan): mixed
    {
        return Kehadiran::where('pamong_id', $pamong->pamong_id)
            ->whereYear('tanggal', $tahun)->whereMonth('tanggal', $bulan)
            ->orderBy('tanggal')->orderBy('jam_masuk')->orderBy('id')
            ->get();
    }

    /**
     * @return array<int, array<string, true>>
     */
    private function lokasiBulan(Pamong $pamong, int $tahun, int $bulan): array
    {
        try {
            $hasil = [];
            KehadiranLokasi::where('pamong_id', $pamong->pamong_id)
                ->whereYear('created_at', $tahun)->whereMonth('created_at', $bulan)
                ->get(['kehadiran_id', 'jenis', 'foto'])
                ->each(static function ($l) use (&$hasil): void {
                    $hasil[(int) $l->kehadiran_id] ??= [];
                    if ($l->foto) {
                        $hasil[(int) $l->kehadiran_id][$l->jenis] = true;
                    }
                });

            return $hasil;
        } catch (Throwable) {
            return [];
        }
    }

    private function urlFoto(int $kehadiranId, string $jenis): string
    {
        return rtrim(base_url(), '/') . "/api/satima/v1/staf/kehadiran/{$kehadiranId}/foto?jenis={$jenis}";
    }

    /**
     * Sama dengan RekapitulasiController::dapatkanHariKerja inti.
     *
     * @return list<string>
     */
    private function hariKerja(int $tahun, int $bulan): array
    {
        $aktif      = DB::table('kehadiran_jam_kerja')->where('config_id', identitas('id'))->where('status', 1)->pluck('nama_hari')->all();
        $ikutLibur  = setting('ikuti_hari_libur_terdaftar');
        $libur      = $ikutLibur
            ? DB::table('kehadiran_hari_libur')->where('config_id', identitas('id'))->whereYear('tanggal', $tahun)->whereMonth('tanggal', $bulan)->pluck('tanggal')->map(static fn ($t): string => Carbon::parse($t)->format('Y-m-d'))->all()
            : [];

        $hasil = [];
        $jumlah = Carbon::create($tahun, $bulan, 1)->daysInMonth;
        for ($d = 1; $d <= $jumlah; $d++) {
            $tgl = Carbon::create($tahun, $bulan, $d);
            if (in_array(self::HARI[$tgl->englishDayOfWeek], $aktif, true) && ! in_array($tgl->format('Y-m-d'), $libur, true)) {
                $hasil[] = $tgl->format('Y-m-d');
            }
        }

        return $hasil;
    }
}
