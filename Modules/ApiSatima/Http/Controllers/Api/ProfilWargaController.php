<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 * API Satima untuk aplikasi Android (Tahap 1): profil warga, salinan KK & biodata, ganti PIN, penilaian layanan.
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

namespace Modules\ApiSatima\Http\Controllers\Api;

use App\Models\KelompokAnggota;
use App\Models\Keluarga;
use App\Models\Pendapat;
use App\Models\Penduduk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Modules\ApiSatima\Models\ApiWarga;
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Data diri warga yang login. Memakai model dan tampilan cetak Layanan Mandiri inti, jadi isinya sama dengan web.
 */
class ProfilWargaController extends ApiController
{
    public const PANJANG_PIN = 6;

    public function profil(Request $request): JsonResponse
    {
        $warga    = $this->akunWarga($request);
        $penduduk = $this->penduduk($warga);

        $anggota = [];
        if ($penduduk->id_kk) {
            $keluarga = Keluarga::withoutGlobalScopes()->with(['anggota'])->find($penduduk->id_kk);
            foreach ($keluarga?->anggota ?? [] as $orang) {
                $anggota[] = [
                    'nik'           => (string) $orang->nik,
                    'nama'          => $orang->nama,
                    'hubungan'      => $this->teks($orang->penduduk_hubungan),
                    'jenis_kelamin' => $this->teks($orang->jenis_kelamin),
                    'tanggal_lahir' => $this->tanggal($orang->tanggallahir),
                    'saya'          => (int) $orang->id === (int) $penduduk->id,
                ];
            }
        }

        $kelompok = KelompokAnggota::with(['kelompok'])
            ->where('id_penduduk', $penduduk->id)
            ->get()
            ->map(static fn ($item): array => [
                'nama'    => $item->kelompok?->nama,
                'jabatan' => $item->jabatan ?? null,
            ])
            ->filter(static fn (array $item): bool => $item['nama'] !== null)
            ->values();

        return $this->ok([
            'nik'               => (string) $penduduk->nik,
            'nama'              => $penduduk->nama,
            'no_kk'             => $penduduk->keluarga?->no_kk,
            'tempat_lahir'      => $penduduk->tempatlahir,
            'tanggal_lahir'     => $this->tanggal($penduduk->tanggallahir),
            'jenis_kelamin'     => $this->teks($penduduk->jenis_kelamin),
            'agama'             => $this->teks($penduduk->agama),
            'pendidikan'        => $this->teks($penduduk->pendidikan_kk),
            'pekerjaan'         => $this->teks($penduduk->pekerjaan),
            'status_perkawinan' => $this->teks($penduduk->status_perkawinan),
            'hubungan_keluarga' => $this->teks($penduduk->penduduk_hubungan),
            'golongan_darah'    => $this->teks($penduduk->golongan_darah),
            'warganegara'       => $this->teks($penduduk->warganegara),
            'nama_ayah'         => $penduduk->nama_ayah,
            'nama_ibu'          => $penduduk->nama_ibu,
            'alamat'            => $penduduk->alamat_sekarang ?: $penduduk->keluarga?->alamat,
            'dusun'             => $penduduk->wilayah?->dusun,
            'rw'                => $penduduk->wilayah?->rw,
            'rt'                => $penduduk->wilayah?->rt,
            'telepon'           => $penduduk->telepon,
            'email'             => $penduduk->email,
            'foto'              => $this->foto($penduduk),
            'anggota_keluarga'  => $anggota,
            'kelompok'          => $kelompok,
        ]);
    }

    /**
     * Salinan biodata penduduk: tampilan cetak Layanan Mandiri (HTML siap cetak/simpan PDF di aplikasi).
     */
    public function biodata(Request $request): Response
    {
        $warga = $this->akunWarga($request);

        return $this->html(view('layanan_mandiri.kependudukan.cetak_biodata', [
            'desa'     => identitas(),
            'penduduk' => $this->penduduk($warga),
        ]));
    }

    /**
     * Salinan Kartu Keluarga: tampilan cetak Layanan Mandiri.
     */
    public function kk(Request $request): Response
    {
        $warga    = $this->akunWarga($request);
        $penduduk = $this->penduduk($warga);
        $keluarga = $penduduk->id_kk ? Keluarga::withoutGlobalScopes()->with(['anggota', 'kepalaKeluarga'])->find($penduduk->id_kk) : null;

        if (! $keluarga instanceof Keluarga) {
            $this->gagal('Anda tidak terdaftar dalam sebuah keluarga.', 404);
        }

        return $this->html(view('layanan_mandiri.kependudukan.cetak_kk_all', [
            'all_kk' => [[
                'main'      => $keluarga->anggota,
                'desa'      => identitas(),
                'kepala_kk' => $keluarga->kepalaKeluarga,
            ]],
        ]));
    }

    /**
     * Ganti PIN (aturan sama dengan Layanan Mandiri: 6 angka, PIN lama benar, PIN baru beda). Setelah berhasil semua
     * token akun ini dicabut dan token penuh baru diterbitkan untuk perangkat ini.
     */
    public function gantiPin(Request $request): JsonResponse
    {
        $warga = $this->akunWargaGantiPin($request);
        $data  = $request->validate([
            'pin_lama'            => ['required', 'string', 'max:100'],
            'pin_baru'            => ['required', 'digits:' . self::PANJANG_PIN],
            'pin_baru_konfirmasi' => ['required', 'same:pin_baru'],
        ], [
            'pin_baru.digits'          => 'PIN baru harus ' . self::PANJANG_PIN . ' angka.',
            'pin_baru_konfirmasi.same' => 'Konfirmasi PIN baru tidak sesuai.',
        ]);

        if (function_exists('akun_demo') && akun_demo($warga->id_pend)) {
            $this->gagal('Tidak dapat mengubah PIN akun demo.', 403);
        }
        if (! Hash::check((string) bilangan($data['pin_lama']), (string) $warga->pin)) {
            abort(response()->json(['message' => 'PIN lama tidak sesuai.', 'errors' => ['pin_lama' => ['PIN lama tidak sesuai.']]], 422));
        }
        if (Hash::check((string) $data['pin_baru'], (string) $warga->pin)) {
            abort(response()->json(['message' => 'PIN baru harus berbeda dengan PIN lama.', 'errors' => ['pin_baru' => ['PIN baru harus berbeda dengan PIN lama.']]], 422));
        }

        ApiWarga::where('id_pend', $warga->id_pend)->update([
            'pin'        => Hash::make((string) $data['pin_baru']),
            'ganti_pin'  => 0,
            'last_login' => date('Y-m-d H:i:s'),
        ]);

        $perangkat = (string) ($warga->currentAccessToken()?->name ?: 'Aplikasi');
        $warga->tokens()->delete();

        return $this->terbitkan($warga->fresh(), ['warga'], $perangkat, ['tipe' => 'warga', 'wajib_ganti_pin' => false]);
    }

    /**
     * Penilaian layanan (tabel pendapat inti, pilihan 1–4 seperti Layanan Mandiri).
     */
    public function penilaian(Request $request): JsonResponse
    {
        $warga   = $this->akunWarga($request);
        $pilihan = array_keys(unserialize(NILAI_PENDAPAT));
        $data    = $request->validate([
            'pilihan' => ['required', 'integer', 'in:' . implode(',', $pilihan)],
        ]);

        Pendapat::create([
            'config_id' => identitas('id'),
            'pengguna'  => $warga->id_pend,
            'pilihan'   => (int) $data['pilihan'],
        ]);

        return $this->pesan('Terima kasih atas penilaian Anda.', 201);
    }

    private function penduduk(ApiWarga $warga): Penduduk
    {
        $penduduk = Penduduk::withoutGlobalScopes()->with(['keluarga', 'wilayah'])->find($warga->id_pend);
        if (! $penduduk instanceof Penduduk) {
            $this->gagal('Data penduduk tidak ditemukan.', 404);
        }

        return $penduduk;
    }

    private function foto(Penduduk $penduduk): ?string
    {
        try {
            return AmbilFoto($penduduk->foto, '', (string) $penduduk->id_sex);
        } catch (Throwable) {
            return null;
        }
    }

    private function teks(mixed $nilai): ?string
    {
        if ($nilai instanceof \BackedEnum) {
            return (string) $nilai->value;
        }
        if (is_object($nilai)) {
            return (string) ($nilai->nama ?? '') ?: null;
        }

        return $nilai === null || $nilai === '' ? null : (string) $nilai;
    }

    private function html(mixed $view): Response
    {
        return response((string) $view, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
