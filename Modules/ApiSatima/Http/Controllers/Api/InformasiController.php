<?php

/*
 * Edisi Satima — OpenSID umum (PT. Satima Putra Informa).
 * API Satima untuk aplikasi Android (Tahap 2): informasi desa (artikel, agenda, galeri, perangkat, pembangunan, lapak).
 *
 * Berkas ini bagian dari OpenSID dan dirilis berdasarkan lisensi GPL V3.
 *
 * @license   http://www.gnu.org/licenses/gpl.html GPL V3
 * @link      https://github.com/OpenSID/OpenSID
 */

namespace Modules\ApiSatima\Http\Controllers\Api;

use App\Http\Transformers\PembangunanTransformer;
use App\Http\Transformers\PemerintahTransformer;
use App\Models\Artikel;
use App\Models\Galery;
use App\Models\Kategori;
use App\Models\Pamong;
use App\Models\Pembangunan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Data publik yang sama dengan yang tampil di situs web desa; tidak perlu login. Membaca model inti dan memakai ulang
 * transformer API internal 2709 (pembangunan, pemerintah) supaya isinya sama dengan tema web.
 */
class InformasiController extends ApiController
{
    /**
     * Kategori artikel yang aktif.
     */
    public function kategori(): JsonResponse
    {
        $daftar = Kategori::enable()->orderBy('urut')->get(['id', 'kategori', 'slug', 'parrent']);

        return $this->ok($daftar->map(static fn ($k): array => [
            'id'    => (int) $k->id,
            'nama'  => $k->kategori,
            'slug'  => $k->slug,
            'induk' => (int) $k->parrent ?: null,
        ])->values());
    }

    /**
     * Artikel (berita) aktif, terbaru dulu. Filter: kategori (id), cari, headline=1.
     */
    public function artikel(Request $request): JsonResponse
    {
        $query = Artikel::active()->with(['category', 'author'])
            ->where('tipe', 'dinamis')
            ->when($request->filled('kategori'), static fn ($q) => $q->where('id_kategori', (int) $request->query('kategori')))
            ->when($request->boolean('headline'), static fn ($q) => $q->headline())
            ->when($request->filled('cari'), static function ($q) use ($request): void {
                $cari = '%' . $request->query('cari') . '%';
                $q->where(static fn ($w) => $w->where('judul', 'like', $cari)->orWhere('isi', 'like', $cari));
            })
            ->orderByDesc('tgl_upload')->orderByDesc('id');

        return $this->ok($this->paginasi($request, $query, fn (Artikel $a): array => $this->ringkasArtikel($a)));
    }

    public function artikelDetail(int $id): JsonResponse
    {
        $artikel = Artikel::active()->with(['category', 'author', 'agenda'])->whereIn('tipe', ['dinamis', 'agenda', 'statis'])->find($id);
        if (! $artikel instanceof Artikel) {
            $this->gagal('Artikel tidak ditemukan.', 404);
        }

        return $this->ok($this->ringkasArtikel($artikel) + [
            'isi'     => $this->isiHtml((string) $artikel->isi),
            'gambar_lain' => collect(['gambar1', 'gambar2', 'gambar3'])
                ->map(fn (string $kolom): ?string => $this->gambarArtikel($artikel->{$kolom}, 'sedang'))
                ->filter()->values(),
            'agenda'  => $artikel->tipe === 'agenda' ? $this->agenda($artikel) : null,
        ]);
    }

    /**
     * Agenda desa (artikel bertipe agenda). waktu=mendatang (bawaan) atau lalu.
     */
    public function agendaDaftar(Request $request): JsonResponse
    {
        $lalu  = $request->query('waktu') === 'lalu';
        $query = Artikel::active()->with(['agenda'])
            ->where('artikel.tipe', 'agenda')
            ->join('agenda', 'agenda.id_artikel', '=', 'artikel.id')
            ->select('artikel.*')
            ->where('agenda.tgl_agenda', $lalu ? '<' : '>=', date('Y-m-d 00:00:00'))
            ->orderBy('agenda.tgl_agenda', $lalu ? 'desc' : 'asc');

        return $this->ok($this->paginasi($request, $query, fn (Artikel $a): array => $this->ringkasArtikel($a) + ['agenda' => $this->agenda($a)]));
    }

    /**
     * Album galeri aktif (dengan sampul dan jumlah foto).
     */
    public function galeri(Request $request): JsonResponse
    {
        $query = Galery::active()->child(Galery::PARRENT)
            ->withCount(['children' => static fn ($q) => $q->where('enabled', 1)])
            ->orderBy('urut')->orderByDesc('tgl_upload');

        return $this->ok($this->paginasi($request, $query, function (Galery $album): array {
            $sampul = $album->gambar ?: Galery::active()->child((int) $album->id)->where('gambar', '<>', '')->orderBy('urut')->value('gambar');

            return [
                'id'         => (int) $album->id,
                'nama'       => $album->nama,
                'sampul'     => $this->gambarGaleri($sampul, (int) $album->jenis),
                'jumlah'     => (int) ($album->children_count ?? 0),
                'diunggah'   => $this->waktu($album->tgl_upload),
            ];
        }));
    }

    public function galeriDetail(Request $request, int $id): JsonResponse
    {
        $album = Galery::active()->child(Galery::PARRENT)->find($id);
        if (! $album instanceof Galery) {
            $this->gagal('Album tidak ditemukan.', 404);
        }

        $query = Galery::active()->child($id)->orderBy('urut')->orderByDesc('tgl_upload');

        return $this->ok(['album' => ['id' => (int) $album->id, 'nama' => $album->nama]] + $this->paginasi($request, $query, fn (Galery $foto): array => [
            'id'       => (int) $foto->id,
            'nama'     => $foto->nama,
            'gambar'   => $this->gambarGaleri($foto->gambar, (int) $foto->jenis),
            'kecil'    => $this->gambarGaleri($foto->gambar, (int) $foto->jenis, 'kecil'),
            'diunggah' => $this->waktu($foto->tgl_upload),
        ]));
    }

    /**
     * Perangkat desa aktif dengan jabatan, foto, dan status kehadiran hari ini (transformer API internal inti, sama
     * dengan widget Aparatur Desa di tema).
     */
    public function perangkat(): JsonResponse
    {
        $transformer = new PemerintahTransformer();
        $daftar      = Pamong::aktif()->urut()->with(['jabatan'])->get();

        return $this->ok($daftar->map(static function (Pamong $p) use ($transformer): array {
            $data = $transformer->transform($p);

            return [
                'id'               => $data['id'],
                'nama'             => $data['nama'],
                'jabatan'          => $data['nama_jabatan'],
                'tupoksi'          => $data['tupoksi'],
                'foto'             => $data['foto'],
                'media_sosial'     => $data['media_sosial'],
                'status_kehadiran' => $data['status_kehadiran'],
                'kehadiran'        => $data['kehadiran'],
                'hari_libur'       => $data['hari_libur'],
            ];
        })->values());
    }

    /**
     * Kegiatan pembangunan aktif. Filter: tahun, cari.
     */
    public function pembangunan(Request $request): JsonResponse
    {
        $query = Pembangunan::active()->with(['pembangunanDokumentasi'])
            ->when($request->filled('tahun'), static fn ($q) => $q->where('tahun_anggaran', (int) $request->query('tahun')))
            ->when($request->filled('cari'), static function ($q) use ($request): void {
                $cari = '%' . $request->query('cari') . '%';
                $q->where(static fn ($w) => $w->where('judul', 'like', $cari)->orWhere('keterangan', 'like', $cari));
            })
            ->orderByDesc('tahun_anggaran')->orderByDesc('id');

        return $this->ok($this->paginasi($request, $query, fn (Pembangunan $p): array => $this->ringkasPembangunan($p, false)));
    }

    public function pembangunanDetail(int $id): JsonResponse
    {
        $pembangunan = Pembangunan::active()->with(['pembangunanDokumentasi'])->find($id);
        if (! $pembangunan instanceof Pembangunan) {
            $this->gagal('Kegiatan pembangunan tidak ditemukan.', 404);
        }

        return $this->ok($this->ringkasPembangunan($pembangunan, true));
    }

    /**
     * Kategori produk lapak yang aktif.
     */
    public function lapakKategori(): JsonResponse
    {
        if (! $this->lapakAda()) {
            return $this->ok([]);
        }

        return $this->ok(DB::table('produk_kategori')->where('config_id', identitas('id'))->where('status', 1)->orderBy('kategori')
            ->get(['id', 'kategori'])->map(static fn ($k): array => ['id' => (int) $k->id, 'nama' => $k->kategori])->values());
    }

    /**
     * Produk lapak aktif (pelapak & kategori aktif), sama dengan halaman Lapak Layanan Mandiri. Filter: kategori, cari.
     */
    public function lapakProduk(Request $request): JsonResponse
    {
        if (! $this->lapakAda()) {
            return $this->ok(['item' => [], 'halaman' => 1, 'per_halaman' => 20, 'total' => 0]);
        }

        $query = $this->produk()
            ->when($request->filled('kategori'), static fn ($q) => $q->where('produk.id_produk_kategori', (int) $request->query('kategori')))
            ->when($request->filled('cari'), static function ($q) use ($request): void {
                $cari = '%' . $request->query('cari') . '%';
                $q->where(static fn ($w) => $w->where('produk.nama', 'like', $cari)->orWhere('produk.deskripsi', 'like', $cari)->orWhere('pk.kategori', 'like', $cari));
            })
            ->orderByDesc('produk.updated_at')->orderByDesc('produk.id');

        return $this->ok($this->paginasi($request, $query, fn ($p): array => $this->ringkasProduk($p)));
    }

    public function lapakProdukDetail(int $id): JsonResponse
    {
        $produk = $this->lapakAda() ? $this->produk()->where('produk.id', $id)->first() : null;
        if (! $produk) {
            $this->gagal('Produk tidak ditemukan.', 404);
        }

        return $this->ok($this->ringkasProduk($produk));
    }

    /**
     * @return array<string, mixed>
     */
    private function ringkasArtikel(Artikel $artikel): array
    {
        return [
            'id'        => (int) $artikel->id,
            'judul'     => $artikel->judul,
            'slug'      => $artikel->getRawOriginal('slug'),
            'ringkasan' => Str::limit(trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $artikel->isi)))), 200),
            'gambar'    => $this->gambarArtikel($artikel->gambar, 'sedang'),
            'kecil'     => $this->gambarArtikel($artikel->gambar, 'kecil'),
            'kategori'  => $artikel->category?->kategori,
            'kategori_id' => $artikel->id_kategori ? (int) $artikel->id_kategori : null,
            'penulis'   => $artikel->author?->nama,
            'dibaca'    => (int) $artikel->hit,
            'headline'  => (int) $artikel->headline === 1,
            'terbit'    => $this->waktu($artikel->tgl_upload),
            'url'       => $artikel->url_slug,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function agenda(Artikel $artikel): ?array
    {
        $agenda = $artikel->agenda;
        if (! $agenda) {
            return null;
        }

        return [
            'waktu'       => $this->waktu($agenda->getRawOriginal('tgl_agenda')),
            'lokasi'      => $agenda->lokasi_kegiatan,
            'koordinator' => $agenda->koordinator_kegiatan,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ringkasPembangunan(Pembangunan $p, bool $lengkap): array
    {
        $data = (new PembangunanTransformer())->transform($p);

        $hasil = [
            'id'             => (int) $p->id,
            'judul'          => $p->judul,
            'slug'           => $p->slug,
            'lokasi'         => $data['lokasi'] ?? null,
            'tahun_anggaran' => $p->tahun_anggaran ? (int) $p->tahun_anggaran : null,
            'anggaran'       => (float) ($p->sumber_biaya_jumlah ?: $p->anggaran),
            'sumber_dana'    => $p->sumber_dana,
            'pelaksana'      => $p->pelaksana_kegiatan,
            'progres'        => $p->max_persentase,
            'foto'           => $p->getRawOriginal('foto') ? ($data['foto'] ?? null) : null,
        ];

        if (! $lengkap) {
            return $hasil;
        }

        return $hasil + [
            'keterangan'         => $p->keterangan,
            'volume'             => $p->volume,
            'waktu'              => (int) $p->waktu > 0 ? trim($p->waktu . ' ' . $this->satuanWaktu($p->satuan_waktu)) : null,
            'manfaat'            => $p->manfaat,
            'sifat_proyek'       => $p->sifat_proyek,
            'realisasi_anggaran' => $p->realisasi_anggaran !== null ? (float) $p->realisasi_anggaran : null,
            'sumber_biaya'       => [
                'pemerintah' => (float) $p->sumber_biaya_pemerintah,
                'provinsi'   => (float) $p->sumber_biaya_provinsi,
                'kab_kota'   => (float) $p->sumber_biaya_kab_kota,
                'swadaya'    => (float) $p->sumber_biaya_swadaya,
            ],
            'lat'                => $p->lat,
            'lng'                => $p->lng,
            'dokumentasi'        => collect($data['pembangunan_dokumentasi'] ?? [])->map(static fn ($d): array => [
                'persentase' => $d['persentase'] ?? null,
                'keterangan' => $d['keterangan'] ?? null,
                'gambar'     => $d['gambar'] ?? null,
                'tanggal'    => $d['created_at'] ?? null,
            ])->values(),
        ];
    }

    private function satuanWaktu(mixed $satuan): string
    {
        return match ((int) $satuan) {
            1       => 'Hari',
            2       => 'Minggu',
            3       => 'Bulan',
            4       => 'Tahun',
            default => (string) $satuan,
        };
    }

    private function produk(): mixed
    {
        $kantor = identitas();

        return DB::table('produk')
            ->leftJoin('produk_kategori as pk', 'produk.id_produk_kategori', '=', 'pk.id')
            ->leftJoin('pelapak as lp', 'produk.id_pelapak', '=', 'lp.id')
            ->leftJoin('tweb_penduduk as p', 'lp.id_pend', '=', 'p.id')
            ->where('produk.config_id', identitas('id'))
            ->where('produk.status', 1)
            ->where('lp.status', 1)
            ->where('pk.status', 1)
            ->select([
                'produk.*', 'pk.kategori',
                DB::raw("coalesce(p.nama, 'Admin') as pelapak"),
                'lp.telepon', 'lp.lat', 'lp.lng',
                DB::raw((float) ($kantor->lat ?? 0) . ' as lat_kantor'),
                DB::raw((float) ($kantor->lng ?? 0) . ' as lng_kantor'),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function ringkasProduk(object $p): array
    {
        $harga    = (float) $p->harga;
        $potongan = (float) $p->potongan;
        $diskon   = $potongan > 0 ? ((int) $p->tipe_potongan === 1 ? $harga - ($harga * $potongan / 100) : $harga - $potongan) : $harga;
        $foto     = json_decode((string) $p->foto, true) ?: [];

        return [
            'id'          => (int) $p->id,
            'nama'        => $p->nama,
            'kategori'    => $p->kategori,
            'kategori_id' => (int) $p->id_produk_kategori,
            'harga'       => $harga,
            'harga_akhir' => max(0, $diskon),
            'potongan'    => $potongan > 0 ? ['nilai' => $potongan, 'tipe' => (int) $p->tipe_potongan === 1 ? 'persen' : 'nominal'] : null,
            'satuan'      => $p->satuan,
            'deskripsi'   => $p->deskripsi,
            'foto'        => collect($foto)->filter(static fn ($f): bool => is_string($f) && $f !== '' && is_file(FCPATH . LOKASI_PRODUK . basename($f)))
                ->map(static fn (string $f): string => base_url(LOKASI_PRODUK . basename($f)))->values(),
            'pelapak'     => $p->pelapak,
            'telepon'     => $p->telepon ?: null,
            'lat'         => $p->lat ?: ($p->lat_kantor ?: null),
            'lng'         => $p->lng ?: ($p->lng_kantor ?: null),
        ];
    }

    private function lapakAda(): bool
    {
        try {
            return Schema::hasTable('produk') && Schema::hasTable('pelapak') && Schema::hasTable('produk_kategori');
        } catch (Throwable) {
            return false;
        }
    }

    private function gambarArtikel(?string $gambar, string $ukuran): ?string
    {
        if (! $gambar) {
            return null;
        }
        if (filter_var($gambar, FILTER_VALIDATE_URL)) {
            return $gambar;
        }

        return is_file(FCPATH . LOKASI_FOTO_ARTIKEL . $ukuran . '_' . basename($gambar)) ? AmbilFotoArtikel($gambar, $ukuran) : null;
    }

    private function gambarGaleri(?string $gambar, int $jenis, string $ukuran = 'sedang'): ?string
    {
        if (! $gambar) {
            return null;
        }
        if ($jenis === 2 || filter_var($gambar, FILTER_VALIDATE_URL)) {
            return AmbilGaleri($gambar, $ukuran);
        }

        return is_file(FCPATH . LOKASI_GALERI . $ukuran . '_' . basename($gambar)) ? AmbilGaleri($gambar, $ukuran) : null;
    }

    /**
     * Isi artikel HTML dengan tautan gambar relatif dijadikan absolut supaya tampil di WebView aplikasi.
     */
    private function isiHtml(string $isi): string
    {
        return (string) preg_replace_callback('/(src|href)=("|\')(?!https?:|data:|mailto:|tel:|#)\/?([^"\']+)\2/i', static fn (array $m): string => $m[1] . '=' . $m[2] . base_url($m[3]) . $m[2], $isi);
    }
}
