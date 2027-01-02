# OpenSID umum — edisi Satima

Branch `satima-umum-kekeran` = OpenSID umum **Rilis-v2709.0.0** (zip `teknis-rilis-2709-integrasi`, pra-rilis;
VERSION edisi Satima `2607.0.2`, resmi `2709.0.0`) ditambah perbaikan & pengerasan PT. Satima Putra Informa yang di-port dari `satima-umum`
(Rilis-v2607.0.2), plus kesiapan **PHP 8.5**. Basis lama `satima-umum` tetap utuh. Saat 2709.0.0 resmi terbit,
merge rilis resmi itu dengan cara pada bagian "Merawat saat OpenSID rilis baru".

## Port ke Rilis-v2709.0.0 (9 Des 2026)

Cara port: 3-way merge (`Upstream: … 2709.0.0` berinduk pada dasar 2607.0.2 → di-merge dengan `satima-umum`), tiap
konflik diputuskan menurut niat patch. Diuji di **PHP 8.5.9 + MariaDB 10.11**: `php -l` 10.254 berkas tanpa
peringatan; instalasi web; 468 halaman admin + 143 endpoint datatables, halaman publik & Layanan Mandiri tanpa satu pun
Deprecated/Warning; uji fungsional decrypt, 429, QR, lampiran; `.htaccess` 25/25 kasus di Apache 2.4.58.

### Nasib tiap perubahan satima-umum

| Perubahan (lihat tabel 2607 di bawah) | Di 2709 |
|---|---|
| captcha, `Controller`/`abort()` | rute captcha tetap; `Controller` & `abort()` kini bawaan Laravel → patch Satima pensiun |
| endpoint uji | `PlaywrightController` & rutenya tetap dihapus (2709 menjaganya dengan ENVIRONMENT, Satima menghapus) |
| decrypt | `illuminate_helper.php` hilang (2709 memakai `decrypt()` Laravel) → **`app/Satima/EncrypterAman`** lewat `extend('encrypter')` |
| .htaccess | 2709: `public/` + forwarder `.htaccess` root (dilacak git). Ditambah: blokir skrip selain `index.php` (folder unggahan di-symlink ke `public/desa`), `/.well-known/` dikecualikan, `CF-Visitor` → `HTTPS=on`, blok redirect HTTPS 2709 (sebelumnya mati karena di bawah aturan `[L]`) dipindah ke atas & memakai `THE_REQUEST` |
| tanpa obfuscate | 2709 sudah mengirim `Admin_Controller`, `AdminModulController`, `WebModulController`, `core_helper` bersih |
| login mandiri, cookie, RW/RT, header ganda, AppServiceProvider pra-instalasi, `sinergi_program`, `use` ganda | sudah diperbaiki upstream; fallback ID acak cookie pengunjung tetap di-port |
| surat & pesan mandiri, cetak permohonan (PWA/printer), QR surat & lampiran, og:image | ter-merge apa adanya; QR kini juga untuk **surat dinas** (`LogSuratDinas`, rute 2709) |
| PHP 8.4 | batas kini di `App\Libraries\Sistem::syaratPhp()` → **max `8.5.99`** |
| vendor deprecated | **`bin/satima/tambal-vendor.php`** (idempoten, tokenizer) — jalankan ulang setiap habis `composer install/update` |
| vendor aman | Symfony 8.1.x → 8.1.12/8.1.13 (16 advisori); backport `illuminate/mail`/`validation` & `audit.ignore` dibuang (Laravel 13 sudah memuat perbaikannya) |
| 429 | di-port ke `ThrottleRequests` 2709 (bawaan 2709: 150/menit untuk semua) |
| alias `Str` | tidak diperlukan (2709 sudah alias Facade) |
| anjungan (penanda Panel Satima) | `cek_anjungan()` 2709 bertanya ke `GerbangFitur` → resolver `anjungan` di **`SatimaServiceProvider`** membaca `desa/config/anjungan_aktif` |
| anjungan UUID & ikon | pencocokan UUID dari cookie kini bawaan 2709 (`MY_Controller`, `anjungan-ajax`); `anjungan-client.js`, `data-baru`, ikon bawaan tetap versi Satima |

### Tambahan karena 2709

| Perubahan | Alasan |
|---|---|
| Modul **Anjungan & BukuTamu** dipertahankan (2709 umum membuangnya; inti menyediakan titik ekstensi) | event/listener/notifikasi Buku Tamu dikembalikan & didaftarkan dari ServiceProvider modul; view composer header lewat `callAfterResolving` (facade saat boot membuat `$list_setting` kosong); spatie/image v3 |
| Migrasi BukuTamu ditulis ulang (`return new class`, idempoten, skema = struktur inti 2607) | migrasi lama membuat tabel `pelapak` & memakai kelas bernama → runner modul berhenti, Kehadiran/Lapak tidak termigrasi |
| Menu admin Anjungan (migrasi + seeder modul), rute `gawai_layanan` dari modul | 2709 tidak lagi men-seed menu Anjungan & mematikan rute inti `gawai_layanan` bila modul ada |
| `Migrasi_2026120981`: menu Layanan Pelanggan & Pendaftaran Kerjasama disembunyikan (`hidden = 2`) | modul Pelanggan (langganan OpenDesa) dibuang → menu 404 |
| PHP 8.5: kunci array `null`, `Pdo\Mysql::ATTR_SSL_CA`, hapus 31 `imagedestroy`/`curl_close`/`finfo_close`/`xml_parser_free` | deprecated 8.5; dengan `display_errors` menyala, 2709 asli langsung "headers already sent" |

`VERSI_DATABASE` = `2026120981` (migrasi Satima berakhiran **81**; kini `2026121187`, lihat Modul Surat TTE). Migrasi otomatis 2709 hanya jalan bila nilai ini
belum tercatat, jadi setiap migrasi Satima baru wajib menaikkannya. Saat merge rilis OpenSID, ambil nilai terbesar.

### Catatan pemasangan

- **PHP 8.4 atau 8.5**. `vendor/` tetap di-commit (`.gitignore` 2709 yang mengabaikan `/vendor/` sudah diubah).
- 2709 memindahkan `index.php` ke `public/`. Paling aman: docroot vhost diarahkan ke `public/`. Forwarder `.htaccess`
  root membuat situs lama tetap jalan, tetapi **belum diuji di OpenLiteSpeed** — uji satu situs CyberPanel dulu.
  `.htaccess` root lama (dulu diabaikan git) tertimpa versi forwarder saat `git pull`.
- Folder `public/desa` berisi symlink ke `desa/…` (dibuat migrasi). Hosting yang melarang symlink membuat unggahan tidak tampil.
- Upgrade situs 2607 → 2709 berjalan lewat migrasi otomatis pada permintaan pertama; uji dengan salinan situs nyata.

## API aplikasi Android menjadi modul sendiri (25 Des 2026)

API `/api/satima/v1` pindah dari `Modules/SuratTte` ke **`Modules/ApiSatima`**, supaya bisa dipasang seperti plugin tanpa
alur Surat TTE. Alamat, versi (1.7), dan bentuk jawaban API tidak berubah; ponsel yang sudah masuk tetap masuk.
**Ada migrasi** (`Migrasi_2026122581`, VERSI_DATABASE 2026122581), tanpa perubahan tabel. Cara memasang di OpenSID lain:
`Modules/ApiSatima/README.md`.

| Bagian | Letak |
|---|---|
| Login, token, warga, perangkat desa, absen, info desa, push Firebase, menu Perangkat API & Absen Aplikasi, `satima:uji-push` | `Modules/ApiSatima` |
| Rute surat TTE (`warga/surat`, `kadus/*`, `admin/*`, `arsip`), webhook `wa-masuk`, WA/email | tetap di `Modules/SuratTte` |
| Sambungan | `ApiSatima\Contracts\JembatanSurat`; bawaan `TanpaJembatanSurat` (alur standar), diganti `SuratTte\Services\JembatanApi` lewat `extend()`. SuratTte mengirim push lewat `PushAplikasi`, yang diam bila modul API tidak ada |
| Token lama | `tokenable_type` tetap `Modules\SuratTte\Models\ApiStaf` / `ApiWarga` lewat morph map di `ApiSatimaServiceProvider`. Jangan dihapus: semua ponsel akan keluar |
| Slug & alamat menu | tetap `surat-tte-api`/`surat_tte_api` dan `surat-tte-absen`/`surat_tte_absen` supaya hak akses grup tidak berubah |

Bagian di bawah yang menyebut kelas API di `Modules/SuratTte` ditulis sebelum pemindahan ini.

## Cloudflare Turnstile + captcha 6 huruf di masuk admin (21 Des 2026)

| Perubahan | Alasan |
|---|---|
| `App\Libraries\Captcha::PANJANG = 6` (gambar 140 px) | captcha bawaan 5 huruf; semua form ber-captcha (masuk & lupa sandi admin, komentar, pengaduan) ikut 6 huruf |
| `app/Satima/Turnstile` (`Turnstile`, `TurnstileRule`, `Setelan`) + partial `admin/auth/partials/turnstile` | form masuk & lupa sandi admin memakai Cloudflare Turnstile bila setelan **Cloudflare Turnstile** aktif dan Site/Secret Key terisi (Pengaturan Aplikasi > Sistem). Turnstile mengalahkan Google reCAPTCHA bila keduanya aktif |
| Cadangan otomatis ke captcha gambar | peramban: skrip Cloudflare tidak termuat 8 detik / galat / tidak didukung / tautan "Pakai kode captcha". Server: Cloudflare tidak terjangkau, galat internal, atau Secret Key ditolak → sesi pakai captcha 10 menit (`satima_turnstile_cadangan_sampai`). Captcha yang benar selalu diterima sebagai ganti token, sama amannya dengan sebelum ada Turnstile; batas salah masuk bawaan tetap berlaku |
| Hanya saat `ENVIRONMENT` production | sama seperti captcha bawaan; di development form masuk tanpa captcha |
| `Migrasi_2026122181`, `VERSI_DATABASE` 2026122181 | tiga setelan baru; Secret Key berjenis `input-password` (kosong = tidak diubah) dan masuk `sensitiveKeys` |

Kunci uji Cloudflare: site `1x00000000000000000000AA` + secret `1x0000000000000000000000000000000AA` (selalu lolos),
secret `2x0000000000000000000000000000000AA` (selalu gagal). Kunci asli: dasbor Cloudflare > Turnstile > Add widget,
daftarkan domain situs desa.

## Alur surat desa: pilihan sekali (23 Des 2026)

Tiap desa memakai salah satu dari dua alur surat. Semua fitur Satima lain sama di keduanya.

| Alur | Untuk | Isi |
|---|---|---|
| **Standar OpenSID** (bawaan instalasi baru) | desa di luar Bali | permohonan online dan surat di kantor langsung diproses admin, nomor dari register desa, verifikasi sekdes/kades ikut setelan bawaan |
| **Verifikasi Kepala Dusun + e-Surat** | desa di Bali | alur modul Surat TTE di bawah |

- **Letak**: Layanan Surat > Pengaturan Surat > tombol Pengaturan > tab **Alur Surat** (`surat_master/pengaturan#alur`). Hanya
  super admin yang memilih, dengan konfirmasi, **sekali**; setelah itu terkunci. Selama belum dikunci dipakai alur standar
  dan super admin melihat pengingat di Pengaturan Surat. Setelan lama di roda gigi menu Surat TTE dihapus.
- **Desa yang sudah memakai alur kadus** (`satima_surat_tte_aktif` = 1) tidak berubah saat pembaruan. Bila kode provinsinya
  51 (Bali), alurnya langsung terkunci.
- **Penyimpanan**: `satima_surat_tte_aktif` (1 = kadus) dan `satima_alur_surat_kunci` (JSON alur, waktu, oleh). Keduanya
  ditolak dari form pengaturan biasa (`SettingAplikasiRepository::$terkunci`). Logika di `Services/AlurDesa`;
  `AlurDesa::selaraskan()` harus tetap dipanggil TERAKHIR di `SuratTteSeeder` karena `UpsertModul` menampilkan lagi menu.
- **Desa standar**: menu Daftar Surat TTE, Antrean Kepala Dusun, Register Pengantar, Arsip Surat TTE, dan Format Surat TTE
  disembunyikan; induknya bernama **Layanan Satima** dan tetap memuat Perangkat API, Notifikasi WA & Email, Pendaftaran
  Mandiri WA. Isian pengantar dan dusun lokasi usaha dilepas dari form surat (kecuali template memakainya). Pendaftaran WA
  diputus operator. API: `fitur.surat_tte` = false, peran staf hanya `perangkat`.
- **Koreksi salah pilih** hanya dari server: `php artisan satima:alur-surat` (lihat), `… standar` / `… kadus`. Kembali ke
  standar ditolak bila sudah ada surat kadus; `--paksa` hanya untuk situs demo.
- **Ada migrasi**: `Migrasi_2026122381`, VERSI_DATABASE 2026122381.
- **Uji**: `Tests/uji_alur_standar.py` (situs baru, belum dikunci) dan `Tests/uji_ujung_ke_ujung.py` (alur kadus).

## Modul Surat TTE — alur surat ber-TTE lewat e-Surat kabupaten (pilot Kekeran)

Rancangan (M0) dan keputusan §9 ada di brief `Brief Kekeran - Alur Surat TTE e-Surat Kabupaten.md` dan dokumen
rancangan M0. Nomor surat jalur ini berasal dari e-Surat kabupaten; tahap alur disimpan di tabel modul, status bawaan
`permohonan_surat`/`log_surat` hanya diselaraskan.

### M1 — fondasi modul (10 Des 2026)

| Perubahan | Keterangan |
|---|---|
| `Modules/SuratTte/` (baru) | kerangka modul (acuan Kehadiran), 4 tabel `satima_surat_tte_format`, `satima_surat_tte`, `satima_surat_kadus`, `satima_surat_tte_log`; migrasi idempoten `return new class`, dibungkus try/catch; rujukan ke tabel inti tanpa FK (hanya `config_id` lewat macro `configId()`) |
| Seeder modul | menu **Surat TTE Kabupaten → Format Surat TTE** (`surat_tte_format`), setelan kategori `Surat TTE`: `satima_surat_tte_aktif` (bawaan **Tidak**), `satima_surat_tte_placeholder`, `satima_surat_tte_maks_mb`; nilai yang sudah diatur desa tidak ditimpa |
| Grup Kepala Dusun | memakai grup sistem bawaan 2709 `kepala-dusun` (dibatasi per dusun lewat `batasi_wilayah`/`akses_wilayah`). Seeder hanya **menambah** akses menu modul bila belum ada; akses bawaan grup tidak diubah. Daftar menu kadus (`GrupKadusSeeder::MENU_KADUS`) diisi di M2 (antrean, register) dan M4 (arsip) |
| Halaman Format Surat TTE | per format TinyMCE: lewat e-Surat (ya/tidak), perlu persetujuan kadus, isian penentu dusun (bawaan: domisili pemohon), placeholder nomor pratinjau |
| `app/Satima/SuratTte/TitikSurat.php` (baru) | jembatan titik inti C1–C8. Bawaan tanpa efek; didaftarkan singleton di `SatimaServiceProvider`. Modul menggantinya lewat `extend()` dengan `TitikSuratModul` hanya bila `satima_surat_tte_aktif` = Ya dan tabel modul sudah ada. Panggil dari inti dengan `\App\Satima\SuratTte\TitikSurat::pakai()` |
| `Migrasi_2026121081`, `VERSI_DATABASE` = `2026121081` | hanya untuk memicu migrasi (tabel/menu/setelan dibuat migrasi modul lewat `Migrasi_module`) |
| `.gitignore` | `Modules/*` diabaikan kecuali daftar putih → `Modules/SuratTte/` ditambahkan |

Controller modul meng-extend `Admin_Controller`, bukan `AdminModulController`: `ModulTrait::activate()` menolak modul
yang tidak ada di `MODUL_BAWAAN` dan tidak berlangganan OpenDesa. Dengan begitu `core_helper.php` tidak perlu diubah.

M1 belum mengubah berkas inti surat (C1–C8 masuk M2–M5), jadi tanpa modul atau dengan setelan mati semua surat
berjalan seperti bawaan.

Diuji di PHP 8.5.13 + MariaDB 10.11 (`CI_ENV=development`): `opensid:desa-baru` di DB kosong lalu migrasi ulang, dan
migrasi dari 2026120981 dua kali, tanpa galat/Deprecated; Analisis, Anjungan, BukuTamu, Kehadiran, Lapak tetap
termigrasi (SuratTte berjalan paling akhir); halaman Format Surat TTE, form, simpan, saring jalur, modal setelan, serta
`surat`, `keluar`, `permohonan_surat_admin`, `surat_master` tanpa Deprecated/Warning; folder modul dihapus → TitikSurat
kembali ke bawaan. Salinan situs Kekeran belum diuji (M7).

### M2 — verifikasi kepala dusun (10 Des 2026)

| Perubahan | Keterangan |
|---|---|
| `Listeners/PermohonanSuratObserver` | observer `PermohonanSurat` (didaftarkan di provider modul). Permohonan warga baru (status 1) untuk format jalur e-Surat → baris `satima_surat_tte` tahap **Menunggu Kepala Dusun** (atau langsung Antrean Admin bila format tidak memakai kadus). Status 0→1 (warga memperbaiki) membuka putaran kadus baru; status 5 → Dibatalkan. Galat ditangkap & dicatat, permohonan inti tetap jalan |
| `Services/AlurSurat` | satu pintu perubahan tahap: masuk, setujui (nomor + tanggal pengantar wajib, tanggal tidak boleh di masa depan, ditulis juga ke `isian_form` sebagai `nomor_pengantar`/`tanggal_pengantar`), tolak (status permohonan 0 + alasan, pesan & notifikasi Layanan Mandiri ke warga), ajukan ulang, batal; setiap langkah dicatat di `satima_surat_tte_log` |
| Dusun penentu | dari isian penentu format (mis. **Dusun Lokasi Usaha** untuk SKU, keputusan 6A), bila kosong dari domisili pemohon |
| `Services/AksesKadus` | kadus = akun aktif dengan `batasi_wilayah` dan `akses_wilayah` mencakup dusun itu, serta punya akses ubah menu Antrean Kepala Dusun. Kadus hanya melihat/memutus dusunnya (juga lewat URL langsung → 404). Akun tanpa batas wilayah (admin) hanya boleh memutus **atas nama kadus** bila dusun itu belum punya akun kadus; tercatat di riwayat |
| Menu baru | **Antrean Kepala Dusun** (`surat_tte_kadus`: daftar, detail, setujui, tolak) dan **Register Pengantar Kadus** (`surat_tte_pengantar`, saring dusun/tahun, tanda *ganda* bila nomor pengantar sama di dusun & tahun yang sama). Grup `kepala-dusun`: antrean = ubah, register = baca |
| Isian SKU | seeder menambah isian *Pilihan Referensi* `[form_dusun_lokasi_usaha]` ke `sistem-surat-keterangan-usaha` bila belum ada (dipasang lagi bila pembaruan inti menimpa format) |
| **C5** `Permohonan_surat_admin` (`// Satima: C5`, 2 tempat) | datatables dan `periksa()` dibungkus `TitikSurat::pakai()->saringAntreanAdmin()`: permohonan yang masih menunggu kadus tidak tampil di antrean admin dan `periksa/{id}` → 404 |

`Migrasi_2026121181`, `VERSI_DATABASE` = `2026121181` (susulan): tanpa kenaikan versi, situs yang sudah di M1
(2026121081) tidak menjalankan migrasi lagi sehingga menu M2 tidak muncul. **Setiap perubahan seeder/migrasi modul wajib
menaikkan `VERSI_DATABASE`.**

Kadus tidak harus memakai grup bawaan: kadus = akun aktif dengan `batasi_wilayah` + akses **Ubah** menu Antrean
Kepala Dusun, apa pun grupnya (mis. grup desa "Kasun").

Catatan: grup bawaan `kepala-dusun` berstatus nonaktif, tetapi login inti hanya memeriksa `user.active`, jadi modul
juga tidak menyaring status grup. Notifikasi admin "permohonan baru" bawaan masih muncul untuk permohonan yang menunggu
kadus (tidak diubah, supaya inti tetap kecil). Kode isian `[form_nomor_pengantar]`/`[form_tanggal_pengantar]` di format
surat menyusul di M3.

Diuji di PHP 8.5.13 + MariaDB 10.11 (`CI_ENV=development`): migrasi dua kali (isian SKU & akses tidak ganda); SKU warga
Kelod dengan usaha di Kaja masuk antrean kadus Kaja; kadus Kaja tidak bisa membuka/menyetujui permohonan Kelod (404);
setujui → Antrean Admin + register; tolak → permohonan Belum Lengkap + pesan warga; ajukan ulang → putaran 2; batal →
Dibatalkan; dusun tanpa kadus → peringatan + admin setujui atas nama; antrean admin & `periksa` menyembunyikan yang
menunggu kadus.

### M3 — cetak dengan nomor e-Surat (11 Des 2026)

Surat format jalur e-Surat dicetak langsung dengan nomor dari e-Surat kabupaten (menggantikan langkah salin ke Word),
lalu masuk tahap **Siap TTE**. Register nomor desa tidak dipakai dan tidak bergeser.

| Perubahan | Keterangan |
|---|---|
| **C1** `Surat::pratinjau()` | `TitikSurat::siapkanCetak()`: kode `[format_nomor_surat]` = nomor e-Surat apa adanya (format nomor desa diganti `[nomor_surat]` di salinan memori, tidak disimpan); nomor kosong → placeholder setelan untuk pratinjau; id permohonan dibawa di `input.satima_permohonan_id` supaya tetap ada setelah simpan konsep |
| **C2** `Surat::pdf()` (4 titik) | jalur e-Surat: lewati cek duplikat/auto-geser; `tolakCetak()` menolak cetak final (HTTP 409 + pesan, tampil di SweetAlert bawaan) bila nomor e-Surat kosong/dipakai surat lain, permohonan sudah dicetak, atau nomor/tanggal pengantar kosong; `sebelumSimpan()` mengosongkan `no_surat` (keputusan 1A) dan memberi nama arsip akhiran `_tte-xxxxxxxx` (dua surat warga yang sama di hari yang sama tidak saling timpa); `dicetak()` set verifikasi operator/sekdes/kades = 1 (keputusan 3A) dan mencatat tahap SIAP_TTE |
| **C3** `Surat::cetak($id)` (konsep) | tanpa `ambilNomorBerikutnya`; nomor e-Surat dari input konsep |
| **C4** `admin/surat/nomor_surat.blade.php` | `viewNomorSurat()` → kolom teks "Nomor dari e-Surat kabupaten" (boleh kosong untuk pratinjau) dari modul; hanya di halaman admin, form Layanan Mandiri tetap bawaan |
| **C7** `LogSurat::getFormatPenomoranSuratAttribute()` dan kolom `no_surat` datatables `Keluar` | nomor e-Surat untuk surat jalur ini (arsip, verifikasi, notifikasi) |
| Isian pengantar | setiap format jalur e-Surat diberi isian *Nomor Pengantar* `[form_nomor_pengantar]` dan *Tanggal Pengantar* `[form_tanggal_pengantar]` (wajib) saat setelan disimpan/migrasi. Jalur online terisi dari keputusan kadus; jalur offline diketik admin. Koreksi admin tercatat (`koreksi_pengantar`). Isian ini disembunyikan dari form Layanan Mandiri (view composer modul) |
| Menu **Daftar Surat TTE** (`surat_tte`) | unduh PDF bernomor untuk diunggah ke e-Surat, **batal cetak** (arsip dihapus lunak; online → Antrean Admin + permohonan Sedang Diperiksa, offline → Dibatalkan), dan **Buka periksa** untuk permohonan yang sudah dipratinjau (status bawaan Menunggu Tandatangan) tetapi belum dicetak |
| `Migrasi_2026121182`, `VERSI_DATABASE` = `2026121182` | memicu migrasi modul (menu baru + isian pengantar). Akhiran 82 = migrasi Satima kedua di tanggal yang sama |

Catatan:
- Tulis kode isian pengantar di template dengan huruf besar, mis. `[FORM_NOMOR_PENGANTAR]`, supaya nomor tidak diubah
  ke huruf kecil (aturan huruf kode isian bawaan). `[format_nomor_surat]` selalu huruf besar (bawaan).
- Pendaftaran service provider: composer view didaftarkan lewat `callAfterResolving('view')`, bukan facade `View`
  saat boot — facade yang dipanggil terlalu awal membuat `View::share` inti (token CSRF) tidak sampai ke view.
- Bila setelan `tte` bawaan aktif, daftar *masuk* kades bawaan menyaring `tte = 0`, sehingga surat jalur ini bisa
  muncul di sana; setelah PDF ber-TTE diunggah (M4) `tte = 1` sehingga hilang dari sana.

Diuji di PHP 8.5.13 (+gd) + MariaDB 10.11 (`CI_ENV=development`): online tanpa nomor (placeholder di pratinjau, cetak
ditolak), online dengan nomor (PDF, `no_surat` kosong, verifikasi 1, SIAP_TTE, nomor tampil di arsip Keluar), nomor
ganda ditolak, offline tanpa/dengan pengantar (dusun dari domisili), dua surat warga yang sama di hari yang sama
(berkas berbeda), cetak dari konsep, batal cetak + cetak ulang nomor sama, unduh PDF, form Layanan Mandiri tanpa isian
pengantar, format lain tetap nomor register bawaan, modul nonaktif → kolom nomor bawaan.

### Notifikasi WhatsApp & email perangkat desa (13 Des 2026)

Untuk perangkat desa yang tidak bisa memakai aplikasi Android (mis. pengguna iPhone): kejadian yang sama dengan push
dikirim juga lewat WhatsApp dan/atau email. **Ada migrasi**: tabel `satima_notifikasi_penerima` dan
`satima_notifikasi_log` (migrasi modul `2026_12_13_000009`), `Migrasi_2026121381`, VERSI_DATABASE `2026121381`.

| Bagian | Isi |
|---|---|
| Menu | Surat TTE Kabupaten > **Notifikasi WA & Email** (`surat_tte_notifikasi`): status kanal, daftar penerima (nomor WA/email dan sumbernya, sakelar WA/email per akun, tombol Uji), riwayat 50 pengiriman terakhir. Tombol gerigi = setelan kategori "Notifikasi WA & Email". Grup admin buatan desa ikut mendapat menu (GrupAdminSeeder). |
| Gateway WA | `Services/Notifikasi/PesanSatima::GATEWAY_WA`: `fonnte` (POST api.fonnte.com/send, header Authorization = token), `wablas` (POST {server}/api/send-message, Authorization = TOKEN.SECRET), `meta` (WhatsApp Cloud API, POST graph.facebook.com/v26.0/{phone_number_id}/messages, Bearer; template Utility 2 variabel {{1}} judul, {{2}} isi + tautan; tanpa template = teks biasa, hanya sampai dalam jendela 24 jam). Penyedia baru: kelas yang menerapkan `GatewayWa` + satu baris di `GATEWAY_WA`. |
| Email | Symfony Mailer dengan SMTP inti Pengaturan Aplikasi > Email (`email_smtp_host/port/user/pass`; port 465 = SSL, lainnya STARTTLS bila ditawarkan). Pengirim = setelan **Alamat Pengirim Email** (17 Des, `satima_notif_email_pengirim`, VERSI_DATABASE 2026122382); bila kosong, username SMTP bila berupa alamat email (kecuali login Brevo `...@smtp-brevo.com`). **Brevo**: host `smtp-relay.brevo.com`, port 587, username = login SMTP, sandi = SMTP key (bukan API key), pengirim harus alamat/domain terverifikasi di Brevo. |
| Kredensial | Token/secret gateway di `setting_aplikasi` (server desa), bukan di repo. Masuk `SettingAplikasi::$sensitiveKeys` (tak dibagikan ke view) dan `SettingAplikasiRepository::$sandiTetap` (form disimpan kosong = token lama tetap). Karena kunci sensitif dihapus dari objek setting setiap view dirender, `PesanSatima` membaca setelan langsung dari tabel. |
| Penerima | Nomor WA/email dari kolom `phone`/`email` akun pengguna; bila kosong, `telepon`/`email` penduduk pamong akun itu. Nomor dinormalkan ke 62xxx. Setelan **WA/Email Hanya untuk yang Tanpa Aplikasi** (bawaan Ya): akun yang punya token push aktif dilewati. |
| Kejadian | `KabarStaf::kirim()` = push + WA/email. Notifikasi admin inti (`log_notifikasi_admin`, mis. Permohonan Surat Baru) lewat `NotifikasiPushObserver`; `AlurSurat`: menunggu kadus (kadus dusun), antrean admin (pemegang menu Daftar Surat TTE), **siap TTE** (akun pamong berjabatan kepala desa, saat surat dicetak dengan nomor e-Surat), **selesai ber-TTE** (kadus dusun penentu). |
| Pengiriman | Dikumpulkan selama permintaan, dikirim saat skrip selesai (WA paralel 3, batas waktu 8 dtk; email satu koneksi SMTP); pesan sama ke tujuan sama tidak dobel. Semua percobaan dicatat di `satima_notifikasi_log` (90 hari). |
| Uji | `php artisan satima:uji-notifikasi` (status), `--user=NAMA [--kanal=wa\|email]` (kirim uji). `satima:periksa-surat-tte` bagian 7. |

### Notifikasi WhatsApp untuk warga Layanan Mandiri (14 Des 2026)

Warga yang memakai Layanan Mandiri lewat browser (tanpa aplikasi Android) mendapat kabar permohonan suratnya lewat
WhatsApp, memakai gateway yang sama. **Ada migrasi**: kolom `satima_notifikasi_log.id_pend` + 2 setelan (modul
`2026_12_14_000010`, `Migrasi_2026121482`, VERSI_DATABASE 2026121482).

| Bagian | Isi |
|---|---|
| Kejadian | Setiap `log_notifikasi_mandiri` baru (lewat `NotifikasiPushObserver`): inti = permohonan sedang diproses operator (Periksa), perlu dilengkapi/dibatalkan, surat siap diambil; modul = ditolak kadus, **disetujui kadus** (baru, tanpa pesan kotak masuk), sudah ber-TTE. |
| Penerima | Nomor dari `tweb_penduduk.telepon` (dinormalkan 62xxx). Setelan **Kirim WhatsApp ke Warga** (bawaan Ya, perlu WA aktif) dan **WA Warga Hanya untuk yang Tanpa Aplikasi** (bawaan Ya: warga dengan token push aplikasi aktif dilewati). |
| Ulang | Judul sama ke nomor sama tidak dikirim ulang dalam 12 jam (`PesanSatima::JEDA_ULANG_JAM`), karena inti mengirim "sedang dalam proses" setiap kali admin membuka Periksa. |
| Tautan | payload `/layanan` → `layanan-mandiri/permohonan-surat`, `arsip` → `layanan-mandiri/arsip-surat`, `pesan` → `layanan-mandiri/pesan-masuk`. |
| Perbaikan inti | `Permohonan_surat_admin::kirim_pesan` mengirim notifikasi ke `id_pemohon` (bawaan memakai id permohonan, salah alamat). |
| Uji | Menu Notifikasi WA & Email > kotak warga (kirim uji per NIK); `php artisan satima:uji-notifikasi --nik=NIK`. |

### Pendaftaran Layanan Mandiri lewat WhatsApp (20 Des 2026)

Warga mendaftar Layanan Mandiri cukup dengan mengirim **`DAFTAR NIK NOMOR_KK`** ke nomor WA desa (gateway yang sama
dengan notifikasi). **Ada migrasi**: tabel `satima_daftar_wa`, menu, 3 setelan (modul `2026_12_20_000013`,
`Migrasi_2026122081`, VERSI_DATABASE 2026122081).

| Bagian | Isi |
|---|---|
| Webhook | `GET/POST /api/satima/v1/wa-masuk/{kunci}` (`WaMasukController`), kunci acak = setelan `satima_notif_wa_kunci_masuk` (dibuat seeder). Tanpa throttle 60/menit. Pengurai per penyedia: `GatewayWa::pesanMasuk()` (Fonnte `sender`/`message`, Wablas `phone`/`message`, Cloud API `entry.changes.value.messages`; grup dan pesan sendiri diabaikan). Cloud API: verify token = kunci. |
| Cocok | NIK + `tweb_keluarga.no_kk` penduduk hidup (urutan bebas). Umur >= 17 atau sudah kawin. Sudah punya akun: dibalas "sudah terdaftar". |
| Telepon kosong/sama | Akun `tweb_penduduk_mandiri` dibuat (PIN acak 6 angka, `ganti_pin=1`), nomor disimpan sebagai `tweb_penduduk.telepon` (08...), PIN dibalas lewat WA. |
| Telepon berbeda | Status `menunggu`. Kadus dusun warga / operator membalas **`SETUJU kode`** / **`TOLAK kode`** dari nomor WA akunnya, atau menu **Pendaftaran Mandiri WA** (`surat_tte_daftar_wa`). Setuju: akun dibuat, telepon diganti nomor baru, PIN dikirim ke nomor itu. |
| Kabar | Setiap pendaftaran: push + WA (WA dipaksa walau penerima beraplikasi) ke operator (akun tanpa batas wilayah dengan akses ubah menu) dan kadus dusun warga (`AksesKadus::kadusUntukDusun`). NIK disamarkan. |
| Pengaman | Salah NIK/KK maks 5 kali per nomor per 24 jam (selanjutnya diam). PIN tidak dicatat di log. Balasan memakai teks biasa pada Cloud API (dalam jendela 24 jam); PIN setelah persetujuan memakai template. |
| API | `/info` 1.6: `daftar_wa` = tautan wa.me ke setelan Nomor WA Desa dengan pesan terisi (null bila nonaktif). |

### Notifikasi push aplikasi Android (Tahap 6b, 12 Des 2026)

FCM HTTP v1 dengan project Firebase milik desa/Satima (FCM bawaan OpenSID memakai kunci server lama milik OpenDesa
dan tidak dipakai). Tanpa kredensial, push nonaktif dan tidak ada yang berubah.

| Bagian | Isi |
|---|---|
| Kredensial | kunci akun layanan Firebase (Project settings > Service accounts > Generate new private key) disimpan sebagai `desa/config/firebase-satima.json` (di luar `public/`, ditolak `.htaccess` root). Bisa diganti lewat env `SATIMA_FCM_KREDENSIAL`. **Jangan di-commit.** |
| `Services/PushSatima` | JWT RS256 -> token akses OAuth2 (cache 50 menit) -> `messages:send`; pesan dikumpulkan lalu dikirim paralel saat skrip selesai (batas waktu 6 dtk) supaya tindakan admin/warga tidak ikut lambat/gagal. Token FCM yang `UNREGISTERED` dikosongkan. |
| Penerima | `NotifikasiPushObserver` (afterCommit) meneruskan setiap `log_notifikasi_mandiri` (warga: permohonan diperiksa/ditolak/siap diambil, balasan admin, surat ber-TTE) dan `log_notifikasi_admin` (pengguna). `AlurSurat` menambah push ke kepala dusun (permohonan menunggu) dan ke pemegang menu Daftar Surat TTE (surat masuk antrean admin). |
| Data pesan | `tujuan` (`surat`/`pesan`/`pengaduan`/`beranda`), `peran` (`warga`/`staf`), `payload` inti, `surat_tte_id` bila ada. Saluran Android `satima`. |
| Uji | `php artisan satima:uji-push` (cek kredensial), `--user=NAMA` atau `--nik=NIK` (kirim uji ke aplikasi akun itu). `satima:periksa-surat-tte` bagian 6 menampilkan status push. |

### Absen aplikasi dengan selfie + cek keaktifan wajah (12 Des 2026)

Keputusan pengguna: pilihan 2 (selfie + cek keaktifan di aplikasi, tanpa pencocokan wajah). API 1.5. **Ada migrasi**:
modul `2026_12_12_000008` (kolom `foto`, `keaktifan_lolos`, `keaktifan_langkah`, `keaktifan_durasi_ms` di
`satima_kehadiran_lokasi`, lalu menjalankan `SuratTteSeeder`), `Migrasi_2026121281`, `VERSI_DATABASE` = `2026121281`.

- Cek keaktifan (senyum, menoleh kanan/kiri, urutan acak) dilakukan aplikasi Android dengan ML Kit; server menerima
  hasilnya (`keaktifan_lolos`) dan fotonya. Bila setelan **Wajib Selfie Absen Aplikasi** (kategori Kehadiran, bawaan
  Ya) aktif, masuk/keluar tanpa foto atau dengan `keaktifan_lolos` ≠ 1 ditolak 422.
- Foto disimpan di luar folder publik: `storage/app/satima/selfie/` (webp, lebar maks 720 px). Disajikan hanya lewat
  `GET staf/kehadiran/{id}/foto` (pemiliknya) dan menu admin baru **Absen Aplikasi** (`surat_tte_absen`: waktu,
  perangkat, jarak ke kantor + tautan peta, hasil cek keaktifan, selfie; saring per tanggal). Menu ikut diberikan ke
  grup yang punya akses Ubah Daftar Surat TTE (`GrupAdminSeeder`); grup lain dicentang manual.
- Diuji: `uji_ujung_ke_ujung.py` bagian H diperluas (tanpa foto/gagal cek keaktifan ditolak, unduh foto ber-token,
  menu Absen Aplikasi) — total 154/154 lulus.

### Aplikasi Android: semua akun OpenSID boleh masuk (24 Des 2026)

API 1.7, tanpa migrasi, tanpa berkas inti diubah. `POST auth/staf` menerima semua akun `user` yang aktif (`peran` boleh
kosong), jadi superadmin/operator tanpa jabatan perangkat pun bisa masuk. Absen tetap hanya untuk akun yang terhubung
ke perangkat desa aktif (peran `perangkat`); akun lain dijawab 403 dan aplikasi menyembunyikan menu Kehadiran.
`auth/saya` staf memuat `grup`. Akun ber-2FA masih hanya lewat web.

### Perluasan API Android — Tahap 4: perangkat desa (11 Des 2026)

API 1.4. **Ada migrasi**: tabel `satima_kehadiran_lokasi` (migrasi modul `2026_12_11_000007`), `Migrasi_2026121188`,
`VERSI_DATABASE` = `2026121188`. Tidak ada berkas inti yang diubah. `PerangkatDesaController`.

| Endpoint | Sumber & aturan |
|---|---|
| `POST auth/staf` | kini juga menerima akun yang `pamong_id`-nya menunjuk perangkat aktif walau tanpa akses menu Surat TTE (peran `perangkat`); akses surat tetap dari hak grup |
| `staf/profil`, `staf/sandi` | akun `user` + `Pamong` lewat `PemerintahTransformer`. Ganti sandi = aturan `Pengguna::validate_password` (regex `SYARAT_SANDI`, `MatchesCurrentPassword`, `NotInPasswordHistory`), semua token dicabut, token baru diterbitkan |
| `staf/beranda` | kehadiran hari ini + jumlah surat per peran (`StafController::ringkasanBeranda`: antrean kadus; antrean admin, siap TTE, dikirim TTE) bila alur Surat TTE aktif |
| `staf/kehadiran/status`, `masuk`, `keluar` | aturan `Kehadiran/PerangkatController` (hari libur terdaftar, hari nonaktif, jam kerja +/- `rentang_waktu_masuk/keluar`, satu kehadiran terbuka, alasan keluar dari `kehadiran_alasan_keluar`, bawaan "tidak berada di kantor"). Syarat gawai (IP/MAC/anjungan) diganti GPS: radius setelan inti `jarak_kehadiran` dari `config.lat/lng` (Identitas Desa), akurasi maks 100 m, haversine. Kehadiran tetap di `kehadiran_perangkat_desa`; lokasi tiap absen di `satima_kehadiran_lokasi` |
| `staf/kehadiran?bulan=`, `staf/kehadiran/rekap`, `staf/kehadiran/laporan-warga` | riwayat per hari; rekap = hitungan `RekapitulasiController` inti untuk akun ini; laporan warga dari `kehadiran_pengaduan` (tanpa nama pelapor) |

Catatan: jam kerja, hari libur, alasan keluar, dan koordinat kantor dibaca langsung dari tabel (bukan model ber-cache),
dan nama hari dihitung sendiri (bahasa Carbon di rute API tidak selalu Indonesia). Penutupan "lupa melapor keluar"
dilakukan per akun dengan jam kerja segar (padanan `cek_kehadiran()` inti). Diuji: `uji_ujung_ke_ujung.py` bagian H
(22 langkah; koordinat kantor, jam kerja hari ini, satu pamong + akun uji dibuat sementara lalu dikembalikan) — total
151/151 lulus tanpa Deprecated/Warning.

### Perluasan API Android — Tahap 3: layanan warga (11 Des 2026)

Tanpa migrasi, tanpa berkas inti diubah. API 1.3. Semua endpoint perlu token warga; aturan dan batasnya sama dengan
Layanan Mandiri / halaman web inti. `LayananWargaController` dan `LapakWargaController`.

| Endpoint | Sumber & aturan |
|---|---|
| `warga/bantuan`, `warga/bantuan/{id}/kartu` | `program_peserta` (`BantuanPeserta`): sasaran perorangan via NIK (sama dengan Layanan Mandiri), ditambah sasaran keluarga via No. KK dan rumah tangga via `id_rtm`. Kartu = `kartu_peserta` di `LOKASI_DOKUMEN` |
| `warga/pengaduan` (daftar, kirim, rincian) | tabel `pengaduan` seperti `fweb/Pengaduan::kirim`: validasi + `NotSpam` sama, tanpa captcha (warga sudah masuk), nama/NIK dari akun, foto maks 1 MB → webp di `LOKASI_PENGADUAN`, batas `jumlah_aduan_pengguna` per hari dihitung per NIK (web: per IP), event `PengaduanSubmitted`. Tanggapan = baris `id_pengaduan` |
| `warga/pesan` (masuk/keluar, baca, kirim) | `pesan_mandiri` seperti `fmandiri/Pesan`: kotak masuk = tipe 2, keluar = tipe 1, dibuka → dibaca, jeda `rentang_kirim_pesan`, event `PesanMasukSubmitted` (event meminta `PendudukMandiri`; web inti mengirim `Penduduk` sehingga notifikasinya gagal diam-diam — API mengirim akun mandiri) |
| `warga/kehadiran-perangkat`, `.../{id}/lapor` | seperti `fmandiri/Kehadiran_perangkat`: hanya perangkat `kehadiran=1` yang tercatat hadir hari ini dan bila `tampilkan_kehadiran` aktif; sekali per hari per perangkat (inti tidak mencegah dobel), `keterangan` opsional. Catatan: relasi inti `Pamong::kehadiranPengaduan` memakai kolom `id` yang tidak ada, jadi status "sudah dilaporkan" dihitung langsung dari `kehadiran_pengaduan` |
| `warga/lapak`, `warga/lapak/produk*` | modul Lapak seperti `fmandiri/Produk`: daftar pelapak (status 0, diverifikasi desa), tambah/ubah produk hanya bila pelapak aktif, batas `jumlah_pengajuan_produk` per hari, maks `banyak_foto_tiap_produk` foto (webp), setiap tambah/ubah → produk kembali menunggu verifikasi. Unggah foto tidak lewat `produkInsert/produkUpdate` (memakai upload CI dan `redirect`) |

`ApiController::simpanGambar` dipakai bersama (simpan → webp bila GD ada). Diuji: `uji_ujung_ke_ujung.py` bagian G
(bantuan, pengaduan + tanggapan + batas harian, pesan + jeda + tandai dibaca, lapor perangkat, kelola produk; data uji
dibersihkan lagi; set `SATIMA_FOLDER_DESA` untuk menguji unduh kartu) — total 130/130 lulus tanpa Deprecated/Warning.
Pendaftaran pelapak baru diuji manual (warga belum pelapak → daftar → menunggu verifikasi → tambah produk ditolak 403).

### Perluasan API Android — Tahap 2: informasi desa (11 Des 2026)

Tanpa migrasi, tanpa berkas inti diubah. API 1.2. Semua endpoint tanpa login (data yang sama dengan situs web desa),
`Http/Controllers/Api/InformasiController.php`.

| Endpoint | Sumber |
|---|---|
| `artikel`, `artikel/{id}`, `artikel/kategori` | `Artikel::active()` tipe dinamis (filter kategori, cari, headline); rincian juga agenda/statis; isi HTML dengan `src`/`href` relatif dijadikan absolut; gambar `AmbilFotoArtikel` |
| `agenda?waktu=mendatang\|lalu` | artikel tipe agenda + tabel `agenda` (tgl, lokasi, koordinator) |
| `galeri`, `galeri/{id}` | `Galery::active()->child()` (album + sampul + jumlah, foto per album), `AmbilGaleri` |
| `perangkat` | `Pamong::aktif()->urut()` lewat `PemerintahTransformer` inti (jabatan, foto bertanda tangan, status kehadiran hari ini) |
| `pembangunan`, `pembangunan/{id}` | `Pembangunan::active()` lewat `PembangunanTransformer` inti (foto & dokumentasi progres) |
| `lapak/kategori`, `lapak/produk`, `lapak/produk/{id}` | tabel modul Lapak; syarat aktif sama dengan halaman Lapak Layanan Mandiri (produk, pelapak, kategori status 1); harga akhir dihitung dari potongan. Query sendiri (bukan `listProduk`, yang galat bila media sosial WhatsApp desa belum diisi) |

Middleware API kini memuat setelan lebih dulu supaya semua waktu di jawaban memakai zona waktu desa (sebelumnya
sebagian bisa tertulis UTC). Diuji: `uji_ujung_ke_ujung.py` bagian F (19 langkah) — total 109/109 lulus tanpa
Deprecated/Warning.

### Perluasan API Android — Tahap 1: akun, profil, dokumen warga (11 Des 2026)

Rancangan 4 tahap (+ passkey opsional): https://claude.ai/artifact/EVAvSNjBJbxZU1DKj2NhwB. Tahap 1 memakai model dan
tampilan Layanan Mandiri inti; tidak ada migrasi baru (`VERSI_DATABASE` tetap `2026121187`), tidak ada berkas inti
yang diubah. Kontrak API naik ke 1.1 (`Docs/openapi.yaml`).

| Perubahan | Keterangan |
|---|---|
| `GET info` (tanpa login) | identitas desa, logo, koordinat kantor, versi OpenSID/API, fitur aktif (`surat_tte`), pilihan penilaian |
| `GET warga/profil`, `warga/profil/kk`, `warga/profil/biodata` | biodata + anggota KK + kelompok; salinan KK/biodata = HTML cetak Layanan Mandiri (`cetak_kk_all`, `cetak_biodata`), aplikasi menampilkannya di WebView lalu cetak/simpan PDF |
| `POST warga/pin` | aturan sama dengan Layanan Mandiri (6 angka, PIN lama benar, PIN baru beda). Semua token akun dicabut, token penuh baru diterbitkan |
| akun wajib ganti PIN | `POST auth/warga` kini menerbitkan token terbatas 1 hari (`ganti-pin`, `wajib_ganti_pin: true`) alih-alih 403; endpoint warga lain menjawab 403 + `wajib_ganti_pin` |
| `POST warga/penilaian` | tabel `pendapat` inti, pilihan `NILAI_PENDAPAT` |
| `warga/syarat`, `warga/dokumen` (CRUD + unduh) | tabel `dokumen` inti (sama dengan menu Layanan Mandiri > Dokumen): JPG/PNG/PDF maks 5 MB, kepala keluarga bisa membagikan ke anggota KK (`id_parent`), dokumen dari admin hanya bisa dilihat |
| `POST/PUT warga/permohonan` + `syarat` | `{id_syarat: id_dokumen}`; dokumen harus milik pemohon & jenisnya cocok; yang kosong tetap "bawa bukti fisik" (-1) seperti M6. `warga/format` memuat daftar syarat, rincian permohonan memuat dokumen terpilih |
| kadus melihat syarat | `RincianPermohonan::dokumenSyarat` (hanya dokumen yang dipilih sebagai syarat permohonan itu dan milik pemohon): web `surat_tte_kadus/syarat/{id}/{dokumen}` (tautan di halaman detail) dan API `kadus/antrean/{id}/syarat/{dokumen}` |
| persuratan semua format (keputusan pengguna 11 Des) | `warga/format` = semua format Layanan Mandiri (`kunci(0)->siapCetak()->mandiri()`, sama dengan menu Buat Surat) dengan `jalur` tte/biasa. Format biasa diajukan sebagai permohonan status 1 bawaan → antrean Permohonan Surat admin. Daftar/rincian/perbaiki/batal melayani keduanya. **Perubahan kontrak**: `{id}` di `warga/permohonan/{id}` dan `id` jawaban kini = `permohonan_surat.id`; id alur e-Surat di `surat_tte_id`. Unduh surat non-TTE tidak lewat API (diambil di kantor) |
| `ApiSuratTteAktif` | 503 "surat nonaktif" kini hanya untuk rute surat TTE (`ApiSuratTteAktif:surat`: arsip warga, kadus, admin, arsip); info, profil, dokumen, dan permohonan (semua jalur biasa) tetap jalan walau alur Surat TTE dimatikan |

Diuji di PHP 8.5.9 + MariaDB 10.11 (`CI_ENV=development`, `APP_ENV=local`): `Tests/uji_ujung_ke_ujung.py` bagian E
(31 langkah baru: info, profil, KK/biodata, penilaian, unggah/unduh/hapus dokumen, berkas .txt ditolak, ajukan dengan
dokumen syarat, dokumen orang lain ditolak, kadus KELOD lihat & unduh syarat web+API, kadus KAJA 404, wajib ganti PIN
dengan token terbatas, surat jalur biasa: ajukan, masuk antrean admin bawaan, perbaiki, batal) — 90/90 langkah lulus tanpa Deprecated/Warning, termasuk 59 langkah M7 lama. Juga diuji manual:
berbagi dokumen ke anggota KK, ganti berkas menghapus berkas lama, berhenti berbagi, salinan kepala keluarga tidak bisa
diubah anggota, rute surat 503 saat alur mati sementara profil tetap 200.

### M7 — pilot Kekeran: uji ujung-ke-ujung tiap peran (11 Des 2026)

Satu siklus lengkap per peran (warga, 2 kadus, admin, kades), web + API, termasuk surat keterangan usaha lintas
dusun. Tidak ada perubahan berkas inti dan tidak ada migrasi baru (`VERSI_DATABASE` tetap `2026121187`).

| Tambahan | Keterangan |
|---|---|
| `php artisan satima:periksa-surat-tte` (`Console/PeriksaKesiapan`) | pemeriksaan kesiapan sebelum pilot, hanya membaca. GALAT (kode keluar 1): migrasi belum jalan, tabel modul tidak ada, alur nonaktif, tidak ada format aktif, isian dusun penentu tidak ada di format, tidak ada akun pengelola Daftar Surat TTE, `desa/arsip/` tidak bisa ditulis. PERINGATAN: dusun tanpa akun kadus (diputus admin atas nama kadus), akun Batasi Wilayah tanpa wilayah / tanpa hak Ubah Antrean Kepala Dusun / tanpa menu Arsip, templat tanpa `[format_nomor_surat]` atau isian pengantar, SKU tanpa isian dusun lokasi usaha, TTE bawaan (BSrE) aktif, `upload_max_filesize` lebih kecil dari batas unggah modul. INFO: akun kades, kadus pemegang beberapa dusun |
| `Tests/uji_ujung_ke_ujung.py` | alat pengembang (Python 3, tanpa pustaka tambahan) yang menjalankan siklus di bawah lewat HTTP (web dengan cookie + CSRF, API dengan token) dan memeriksa setiap respons untuk Deprecated/Warning/galat PHP. Hanya untuk situs uji |

Siklus yang diuji (59 langkah, semuanya lulus, PHP 8.5.13 + MariaDB 10.11, `CI_ENV=development`):
- **A. SKU lintas dusun**: warga dusun KELOD mengajukan lewat API dengan lokasi usaha KAJA → masuk antrean kadus KAJA
  (kadus KELOD tidak melihatnya, URL langsung 404) → kadus KAJA setujui di web + nomor pengantar → posisi warga
  "Diperiksa Admin" → admin periksa di Permohonan Surat bawaan, cetak dengan nomor e-Surat (`no_surat` register
  kosong) → kades (grup buatan "Perbekel": Daftar Surat TTE Ubah + Arsip Baca) lewat API: unduh PDF asli, tandai
  dikirim, unggah PDF ber-TTE (tautan verifikasi terbaca) → `log_surat.tte = 1` → arsip tampil & bisa diunduh oleh
  kadus KAJA (penentu), kadus KELOD (domisili), kades, admin; cari nomor pengantar → warga mengunduh di Layanan
  Mandiri → Sudah Diambil.
- **B. Ditolak lalu diperbaiki**: warga mengajukan surat domisili lewat web Layanan Mandiri → admin belum melihatnya
  (URL periksa 404) → kadus KELOD tolak di web → warga melihat "Lengkapi Surat" → perbaiki lewat API → kadus KELOD
  setujui lewat API → admin cetak, tandai, unggah lewat web → kadus KAJA tidak melihatnya di arsip (URL 404) → warga
  mengunduh lewat API.
- **C. Offline**: admin membuat surat langsung dengan nomor pengantar kertas → masuk register pengantar kadus KAJA →
  batal cetak lewat API.
- **D.** token warga di API kadus dan token kadus di API admin → 403; semua token uji dicabut.

Pemeriksaan Deprecated/galat:
- `myErrorHandler` inti (`donjo-app/helpers/opensid_helper.php`) menelan **semua** warning/deprecated PHP di halaman
  web (tidak tampil, tidak tercatat), dan kanal `deprecations` Laravel bawaannya `null`. Jadi "tanpa Deprecated" tidak
  bisa dilihat dari layar atau log biasa. Untuk M7, handler itu sementara (tidak di-commit) dibuat mencatat ke berkas
  selama siklus: **0 temuan dari kode Satima** (Modules/SuratTte, app/Satima, baris `// Satima:`, view modul). Ribuan
  temuan lain berasal dari inti 2709 (mis. `TinyMCE.php:411` `case_sentence`, `BaseEnum.php:80`, `Keuangan.php`,
  `FormatSurat.php:471`, komponen `buttons/btn`, TCPDI) dan sudah ada tanpa modul ini.
- `storage/logs`: satu-satunya galat baru adalah `Must minimaly specify a single recipient or topic.` dari kiriman
  FCM inti (`kirim_notifikasi_admin`, listener `PermohonanSuratSubmitted`) ketika belum ada token aplikasi Android
  admin. Bawaan inti, tidak mengganggu alur.

Batasan yang tetap (sudah tercatat): bila TTE bawaan (BSrE) aktif, surat jalur ini yang belum diunggah bisa tampil di
Permohonan Surat milik Kepala Desa; di Kekeran TTE lewat e-Surat kabupaten sehingga setelan `tte` bawaan sebaiknya
mati (dilaporkan oleh `satima:periksa-surat-tte`). Unggah dokumen syarat belum ada di API.

#### Menjalankan pilot di salinan Kekeran (Laragon)

1. Salin database + folder `desa/` Kekeran ke situs uji, lalu samarkan dengan fitur Acak (menu Database > Acak, atau
   `php artisan opensid:db-acak`). Jangan pakai situs produksi.
2. `git pull`, buka halaman admin sekali (migrasi), lalu di Laragon Terminal:
   `php artisan satima:periksa-surat-tte`. Bereskan semua GALAT; PERINGATAN dusun tanpa kadus boleh dibiarkan bila
   memang admin yang memutus.
3. Siapkan akun: 2 kadus (grup Kasun, Batasi Wilayah ke dusun masing-masing), admin, kades (akun terhubung ke pamong
   Kepala Desa, grup dengan Daftar Surat TTE Ubah + Arsip Surat TTE Baca), 1 warga ber-PIN Layanan Mandiri.
4. Jalankan siklus A, B, C di atas lewat layar (daftar uji di balasan thread M7). Satu surat sungguhan didaftarkan
   ke e-Surat bila memungkinkan, PDF ber-TTE aslinya diunggah.
5. Bila ada layar galat / "terlempar ke halaman awal", kirim `storage/logs/opensid-<tanggal>.log`.

### M6 — API per peran untuk aplikasi Android (11 Des 2026)

API REST `/api/satima/v1` (rute Laravel, dimuat dari `SuratTteServiceProvider`, middleware `api` +
`ApiSuratTteAktif`). Dokumentasi lengkap: `Modules/SuratTte/Docs/openapi.yaml`. Tidak ada perubahan berkas inti.

| Bagian | Keterangan |
|---|---|
| Masuk | `POST auth/warga` (NIK + PIN Layanan Mandiri; PIN wajib-ganti → 403) dan `POST auth/staf` (akun OpenSID aktif; akun 2FA → 403; cek masa aktif akun inti). Token Sanctum per perangkat, 180 hari, kemampuan `warga` / `staf`. 5 gagal per menit per IP + akun → 429 |
| Model token | `ApiWarga extends PendudukMandiri`, `ApiStaf extends User` (+ `HasApiTokens`) supaya model inti tidak diubah. Tabel `personal_access_tokens` (skema Sanctum, dibuat bila belum ada) dan `satima_api_perangkat` (token FCM) |
| Hak akses staf | dihitung ulang tiap permintaan dari grup pengguna (bukan dari token): `kadus` = menu Antrean Kepala Dusun, `admin` = Daftar Surat TTE (aksi perlu Ubah), `arsip` = Arsip Surat TTE, register = Register Pengantar Kadus. Dusun dari akses wilayah akun (`AksesKadus`) |
| Warga | format + isian form, ajukan (syarat dicatat bukti fisik), daftar/rincian dengan posisi surat (`Tahap::posisiWarga`), perbaiki setelah ditolak kadus (ajukan ulang), batal sebelum cetak, daftar & unduh surat ber-TTE (subjek atau pemohon; unduhan pertama → Sudah Diambil) |
| Kadus | antrean dusun, rincian (isian, syarat, putaran), setujui (nomor + tanggal pengantar) / tolak (alasan), register pengantar |
| Admin/kades | daftar per tahap/jalur, rincian + riwayat, unduh PDF (bernomor / `versi=asli` / ber-TTE), tandai dikirim, unggah PDF ber-TTE (multipart, peringatan dikembalikan), batal cetak. Cetak surat tetap di web (WebView) |
| Arsip | ber-TTE, kadus = dusun penentu + dusun domisili warga, cari nomor pengantar, unduh |
| Menu **Perangkat API** (`surat_tte_api`) | daftar token (pemilik, perangkat, terakhir dipakai, berlaku, tanda FCM) dan cabut token |
| `Migrasi_2026121186`, `VERSI_DATABASE` = `2026121186` | memicu migrasi modul (tabel token + menu) |
| `GrupAdminSeeder`, `Migrasi_2026121187` | menu baru hanya otomatis masuk grup bawaan Administrator/Operator (`UpsertModul`). Grup lain yang punya akses Ubah ke Daftar Surat TTE (grup admin buatan desa) kini juga diberi menu Arsip Surat TTE dan Perangkat API dengan tingkat akses yang sama, lalu cache akses grup dibersihkan |

Catatan teknis:
- Rute Laravel tidak membuat controller CodeIgniter, jadi helper inti (`ci_route`, `underscore`, …) belum dimuat;
  `ApiSuratTteAktif` membuat `CI_Controller` sekali (seperti perintah konsol inti). Kode modul yang dipakai API
  memakai `IsianFormat::kunci()` (bukan `underscore()`) dan `request()->ip()`.
- Nama metode publik controller API tidak boleh sama dengan metode `protected` di `ApiController` (fatal error
  diam-diam, HTTP 500 tanpa log).

Diuji di PHP 8.5.13 + MariaDB 10.11 (`CI_ENV=development`): masuk warga/staf, NIK/PIN salah, 429 setelah 5 gagal,
`auth/saya` per peran, token warga ditolak di endpoint staf dan sebaliknya, kadus tanpa menu → 403, kadus dusun lain
→ 404 (rincian, setujui, tolak, unduh arsip), alur ajukan → kadus setujui → antrean admin, ajukan → tolak → perbaiki
→ ajukan ulang → batal, isian wajib/pilihan divalidasi, unggah bukan PDF ditolak, unggah sah, tandai dikirim dua kali
ditolak, batal cetak tanpa/dengan alasan, unduh warga milik sendiri vs orang lain, arsip domisili + cari pengantar,
keluar mencabut token, cabut dari halaman Perangkat API, alur nonaktif → 503, halaman web kadus & Layanan Mandiri tetap.

### M4 — terima PDF ber-TTE, unduh warga, arsip kadus (11 Des 2026)

Mencakup rancangan M4 dan bagian arsip M5. PDF ber-TTE dari e-Surat diunggah admin, menjadi arsip resmi, dan bisa
diunduh warga serta kadus.

| Perubahan | Keterangan |
|---|---|
| Daftar Surat TTE | **Tandai dikirim** (Siap TTE → Dikirim ke e-Surat, opsional); **Unggah TTE** (berkas + tanggal TTE) → Ber-TTE; **Ganti berkas** untuk surat yang sudah ber-TTE (alasan wajib, berkas lama tetap di disk, tercatat `ganti_berkas_tte`); unduh PDF cetakan sebelum TTE (`unduh/{id}/asli`) |
| `Services/PeriksaPdf` | tolak: bukan PDF (header `%PDF-` + MIME), kosong, melebihi `satima_surat_tte_maks_mb`. Peringatan saja: tanpa `/ByteRange`, nomor e-Surat tidak terbaca di teks PDF (teks mentah + stream FlateDecode), isi awal berkas tidak sama dengan PDF cetakan (TTE PAdES menambah di belakang berkas asli). Tautan verifikasi dibaca dari anotasi `/URI` (hanya yang mengandung verif/tte/bsre/e-surat). Tanpa pustaka tambahan (rancangan awal menyebut smalot/pdfparser; tidak perlu karena teks cetakan html2pdf terbaca langsung) |
| `AlurSurat::unggahTte()` | berkas disimpan `desa/arsip/<nama>_bertte-xxxxxxxx.pdf`; `berkas_asli`, `berkas_tte`, `hash_tte` (SHA-256), `tanggal_tte` (tidak boleh di masa depan / sebelum tanggal pengantar), `tautan_verifikasi`; `log_surat.nama_surat` diarahkan ke berkas ber-TTE (semua jalur unduh bawaan menyajikan versi ber-TTE), `log_surat.tte = 1`; permohonan → Siap Diambil; pesan + notifikasi ke warga (pemohon, atau subjek untuk offline) |
| **C6** `Keluar::verifikasi/kembalikan/periksa`, `external_api/Tte::sign_invisible/sign_visible` (`// Satima: C6`) | `TitikSurat::permohonanUntuk($surat, fn () => <pencocokan nomor bawaan>)`: surat jalur TTE memakai kaitan `permohonan_id` modul (offline: tanpa permohonan), bukan `isian_form->nomor == no_surat` yang salah pasang saat nomor kosong |
| **C8** `fmandiri/Surat::arsip()` dan `cetak()` (`// Satima: C8`) | arsip warga lewat `saringArsipWarga($query, $idPend)`: surat jalur TTE disembunyikan sebelum ber-TTE; surat ber-TTE yang dimohonkan warga untuk orang lain ikut tampil (`id_pend_pemohon`). Tombol unduh untuk surat ber-TTE walau setelan `tte` bawaan mati; unduh surat jalur TTE sebelum ber-TTE → 404; unduhan pertama → tahap Sudah Diambil + permohonan Sudah Diambil |
| **C8** `fmandiri/Surat::index()` (daftar Permohonan Surat warga, `// Satima: C8`) | `aksiPermohonanWarga()`: untuk permohonan jalur e-Surat, status menunjukkan posisi surat (Langkah 1–4: Di Kepala Dusun / Lengkapi Surat bila ditolak + alasan, Diperiksa Admin, Proses TTE, Siap Diunduh) dengan keterangan di tombol posisi, dan tombol **Unduh** begitu ber-TTE. Tombol unduh bawaan memakai relasi `logSurat` berbasis nomor (kosong untuk jalur ini), jadi sebelumnya tidak muncul |
| Menu **Arsip Surat TTE** (`surat_tte_arsip`) | surat ber-TTE. Admin: semua. Kadus: surat yang dusun penentunya (mis. lokasi usaha SKU) **atau** dusun domisili subjek/pemohon termasuk dusun aksesnya (domisili dibaca lewat query builder, tidak tersaring `AccessWilayahScope`). Cari nomor pengantar, saring dusun/tahun TTE, unduh/cetak lewat controller berotorisasi |
| `Migrasi_2026121185`, `VERSI_DATABASE` = `2026121185` | memicu migrasi modul (menu Arsip Surat TTE; seeder grup `kepala-dusun` menambah akses Baca). Grup kustom (mis. Kasun) harus dicentang manual |

Catatan:
- Koreksi nomor e-Surat setelah cetak = **Batal cetak** lalu cetak ulang (M3); setelah ber-TTE nomor tidak bisa diubah.
- Hak unggah kades mengikuti hak akses menu Daftar Surat TTE grupnya (tidak ada setelan terpisah).
- Bila setelan `tte` bawaan aktif, surat jalur ini masih bisa tampil di daftar *masuk* kades bawaan selama Siap TTE /
  Dikirim (sebelum diunggah); setelah unggah `tte = 1` sehingga hilang dari sana.

Diuji di PHP 8.5.13 + MariaDB 10.11 (`CI_ENV=development`): unggah bukan PDF ditolak, tanggal TTE masa depan ditolak,
tandai dikirim, unggah ber-`/ByteRange` (tautan verifikasi terbaca, tanpa catatan), unggah PDF surat lain (3 catatan:
tanpa tanda tangan, nomor tidak terbaca, isi berbeda), ganti berkas tanpa/dengan alasan, arsip admin (2), kadus dusun
penentu KAJA (1, surat TENGAH → 404), kadus dusun domisili KELOD melihat surat SKU berlokasi usaha KAJA, cari nomor
pengantar, warga mengunduh surat ber-TTE (berkas = berkas unggahan, tahap Sudah Diambil, permohonan status 4), surat
orang lain → 404, pemohon bukan subjek melihat & mengunduh, surat jalur TTE belum ber-TTE tersembunyi dari arsip warga,
C6 (offline → tanpa permohonan; online → permohonan yang benar), modul nonaktif → arsip warga & Keluar bawaan.

### Perbaikan skema log_notifikasi_mandiri (11 Des 2026)

`Migrasi_2026121183` (`VERSI_DATABASE` = `2026121183`): database lama hasil pembaruan berantai (Kekeran) menyimpan
`log_notifikasi_mandiri.token`/`device` sebagai `NOT NULL` tanpa nilai bawaan, berbeda dengan skema 2709. Inti menyimpan
notifikasi warga tanpa token (`MY_Controller::kirim_notifikasi_penduduk`, dipanggil saat admin membuka Periksa
permohonan), sehingga MySQL mode ketat menolak (galat 1364) dan admin terlempar ke halaman awal. Migrasi mengubah kedua
kolom menjadi boleh NULL bila belum. Diuji: kolom dibuat NOT NULL → insert gagal 1364; setelah migrasi → berhasil.

`Migrasi_2026121184` (`VERSI_DATABASE` = `2026121184`): di MySQL 8 pengguna kolom `device` tetap NOT NULL (nama kolom
information_schema berhuruf besar sehingga `pluck('column_name')` tidak andal). Migrasi baru memeriksa **semua** kolom tabel
itu lewat alias eksplisit: setiap kolom NOT NULL tanpa nilai bawaan yang tidak diisi inti (selain id, id_user_mandiri,
config_id, judul, isi, payload, read, created_at, updated_at) dijadikan boleh NULL dengan tipe & komentar aslinya; kegagalan
per kolom dicatat di log, tidak menghentikan migrasi. Diuji: token/device/image + kolom warisan dibuat NOT NULL → insert
gagal 1364; setelah migrasi → berhasil.

Peringatan "Symlink folder publik belum lengkap" di Info Sistem berasal dari 2709 bawaan (bukan perubahan Satima). Di
Laragon/Windows jalankan `php artisan storage:link --relative` dari Terminal Laragon yang dibuka *Run as administrator*
(atau aktifkan Developer Mode Windows). Tanpa symlink, berkas `desa/*` tetap tersaji lewat rute cadangan inti.

### Favicon bawaan (10 Des 2026)

`public/favicon.ico` dan `public/assets/files/logo/favicon.ico` (dari `opensid_logo.png`, 16–64 px) kini dilacak git;
`.gitignore` mengabaikan semua `favicon.ico`. Tanpa berkas itu logo halaman pemasangan (`base_url('favicon.ico')`) 404
bila docroot `public/`, dan `copyFavicon()` saat instalasi menyalin dari sumber yang tidak ada. Setelah desa mengunggah
logo, `copyFavicon()` menimpa `public/favicon.ico` dengan favicon desa, sehingga `git status` di situs menampilkannya
berubah; `git pull` tetap jalan selama berkas ini tidak diubah lagi di repo (bila perlu:
`git update-index --skip-worktree public/favicon.ico`).

## Riwayat: isi `satima-umum` (di atas Rilis-v2607.0.2)

| Commit | Perubahan | Alasan |
|---|---|---|
| captcha | `Route::get('captcha', 'Securimage@show')` di `donjo-app/Routes/web.php` | Rilis memindahkannya ke `routes/web.php` Laravel yang tidak dimuat edisi umum → captcha /siteman hilang |
| Controller | `app/Http/Controllers/Controller.php` (kelas kosong + `abort()` → `show_404`) | AssetController/ServeFileController fatal → tema tanpa CSS/JS |
| endpoint uji | hapus `PlaywrightController`, `Routes/Web/playwright.php`, `make_obfuscate.php`, `umum_obfuscate.php` | artisan/SQL bebas; skrip build bisa dipanggil tanpa login dan menulis ulang berkas inti (ikut ter-clone lewat git, tidak ada di zip rilis) |
| decrypt | `decrypt()` hanya meng-unserialize skalar/array, `allowed_classes => false` | cegah PHP object injection bila APP_KEY bocor |
| .htaccess | `htaccess.apache.txt`: tolak skrip di folder data/kode, PHP akar selain index.php, tests/, dotfile, kunci & arsip; `!= on` → `!=on` | berlaku juga di OpenLiteSpeed (RewriteRule, bukan FilesMatch); versi resmi membuat Apache 500; rute akhir `index.php?/$1` (bukan `index.php/$1`) supaya CSS/JS termuat di OLS |
| tanpa obfuscate | 16 berkas (core_helper, Admin_Controller, Web/AdminModulController, controller Anjungan/BukuTamu/Pelanggan) dikembalikan ke kode asli | kode bisa dibaca, diperbaiki, dan dipindai; dekode statis, isi tidak diubah |
| login mandiri | `filled('anjungan_uuid')` | field tersembunyi selalu terkirim → semua login warga ditolak "Anjungan tidak ditemukan" |
| cookie | `assets/js/id_browser.js`: elemen `#pengunjung` opsional | tombol "Terima semua cookie" diam & modal menutupi form login |
| wilayah RW/RT | `'true'`/`'false'` untuk `refreshOrder` | `var refreshOrder = ;` mematikan skrip halaman RW/RT |
| header admin | blok lama menu pengguna/Informasi/Pengaturan dibuang, `$is_mobile` didefinisikan | ikon tampil dua kali di semua halaman admin; HTML rusak di HP (bawaan 2607.0.0) |
| surat & pesan mandiri | `fmandiri/Surat::kirim()` & `Pesan::kirim()`: event menerima `Penduduk::find(id_pend)`, bukan `auth('penduduk')->user()`; pemohon dari sesi login; ubah permohonan hanya milik sendiri berstatus 0; kegagalan notifikasi dicatat saja | guard `penduduk` mengembalikan `PendudukMandiri` → TypeError, ajuan surat/pesan warga selalu error setelah "Lanjut"; `nik`/`id` dari form bisa dipakai atas nama warga lain |
| PHP 8.4 | batas versi PHP di installer & Info Sistem: `maxPhpVersion` = `8.4`, dibandingkan dengan versi mayor.minor | versi resmi membandingkan `PHP_VERSION` dengan `8.3.0`, jadi 8.3.1+ dan 8.4 dianggap tidak memenuhi syarat (installer web berhenti di langkah Server). Diuji di PHP 8.4.27: install web, 233 halaman admin, halaman publik, Layanan Mandiri (login, ajukan surat, pesan), Excel (openspout/fast-excel), PDF (html2pdf/tcpdf) — hasil identik dengan PHP 8.3 |
| cetak permohonan surat | form periksa permohonan (`admin/permohonan_surat/form_surat_tinymce`) tanpa `target="_blank"`; `print_connector()` (fmandiri & Anjungan) tidak menyambung ke printer bila bukan anjungan / IP kosong; `cetak_no_antrian()` tidak menutup printer yang gagal dibuat | di HP dengan situs terpasang sebagai aplikasi (PWA dari tema), "Lanjutkan Cetak" membuka jendela baru yang dimuat ulang lewat GET → rute `surat/pratinjau` (POST) 404; log `Cannot initialise NetworkPrintConnector: Failed to parse address ""` tiap warga membuka daftar permohonan |
| bug bawaan | `/buku-tamu` (`use` ganda → fatal), Daftar Kontak → Tambah/Ubah & tombol kembali Dokumen/Biodata penduduk (`HTTP_REFERER` kosong → 500/warning; label salah urutan operator), `setting/ambil_foto` tanpa/keliru `pengaturan` (TypeError → kini 404), `AppServiceProvider` tidak menyentuh DB sebelum instalasi ("Database connection [] not configured"), 3 `use` tanpa efek | halaman 500 / log error, juga di PHP 8.3 |
| vendor deprecated | `#[\AllowDynamicProperties]` di 139 kelas CI3 (`vendor/` & `storage/app/vendor/`), 111 parameter implicit nullable → `?Tipe` (13 paket), `E_STRICT` → 2048, `${var}` → `{$var}` | tanpa peringatan deprecated di PHP 8.4 (siap PHP 9); hilang bila `composer update` — terapkan ulang |
| vendor aman | lihat "Pembaruan vendor keamanan" di bawah | `composer audit` 2607 menemukan ±50 advisory di 14 paket |
| 429 (5 Nov 2026) | `donjo-app/Middleware/ThrottleRequests.php`: pengguna yang sudah masuk (guard `admin`, `perangkat`, `penduduk`) tidak dibatasi; rute polling `notif_web`, `anjungan-mandiri` tidak dihitung; tamu: 300 halaman/menit per host+IP, AJAX GET tamu jatah sendiri (×5) | bawaan 60/menit untuk semua rute + AJAX → admin kena "429 Too Many Requests" saat berpindah menu (mis. Pembangunan), juga di 300. Diuji: admin 450 permintaan/menit tetap 200 (versi lama 429 setelah 60); tamu tetap 429 setelah 300. Agent Panel Satima: baris `$maxAttempts = 300` sudah sama dengan batasnya, jadi berkas tidak diubah lagi |
| alias Str (13 Nov 2026) | `app/Services/Laravel.php` `daftarkanAliasMalas()`: alias global ala Laravel (`Str`, `Arr`, `Number`, dst. dari `Facade::defaultAliases()`) dibuat lewat autoloader saat pertama dipakai; kelas global yang sudah ada tidak ditimpa | tema pihak ketiga (Velo) memakai `Str::` tanpa namespace di Blade → `Class "Str" not found`, halaman publik error sedangkan admin tetap jalan |
| anjungan (13 Nov 2026) | `cek_anjungan()` di `donjo-app/helpers/core_helper.php`: aktif bila ada berkas penanda `desa/config/anjungan_aktif` (dibuat/dihapus Panel Satima, switch "Anjungan") | tanpa pengecekan langganan ke layanan.opendesa.id; anjungan dinyalakan per situs dari panel. Tanpa penanda `/anjungan-mandiri` dialihkan ke Layanan Mandiri |
| anjungan UUID & ikon (13 Nov 2026) | `BackEnd/AnjunganController` (simpan UUID + data peramban, method `verify()` & `delete_device()` yang rutenya sudah ada, cookie `anjungan_uuid`), `MY_Controller::cekAnjungan()` (cocokkan `uuid` dari cookie/sesi), `assets/front/js/anjungan-client.js`, form anjungan (`wajib()`), login Layanan Mandiri (pulihkan cookie dari localStorage), `icon_menu_anjungan()` + `Modules/Anjungan/Views/assets/images/menu/*.svg`, `support.js` (`#darkBtn` opsional) | UUID dari browser anjungan tidak pernah disimpan dan tidak dicocokkan → `/anjungan-mandiri` dialihkan ke Layanan Mandiri kecuali IP/MAC diisi; `wajib()` error bila IP & MAC kosong; edisi umum tidak membawa `assets/modules/anjungan/images` → ikon menu bawaan pecah; TypeError `setDarkMode` di setiap halaman anjungan. UUID & cookie hanya dipasang di browser yang membuat UUID (simpan dari komputer admin tidak menjadikannya anjungan) |

## Pembaruan vendor keamanan (24 Okt 2026)

`composer audit` pada rilis 2607 menemukan advisory di 14 paket (beberapa HIGH). Diperbarui di dalam versi mayor yang
sama (tetap PHP ≥ 8.1), `vendor/` + `composer.lock` + `assets/js/tinymce-72` ikut di-commit:

| Paket | Lama → baru | Advisory utama |
|---|---|---|
| guzzlehttp/guzzle | 7.10.0 → 7.16.0 | downgrade proxy HTTPS, kebocoran/injeksi cookie, Proxy-Authorization ke origin, host noncanonical (HIGH) |
| guzzlehttp/psr7 | 2.8.0 → 2.13.2 | CRLF injection & host confusion |
| guzzlehttp/promises | 2.3.0 → 2.6.0 | (dibutuhkan guzzle 7.16) |
| league/commonmark | 2.8.0 → 2.10.4 | XSS `on*` bypass, DisallowedRawHtml bypass, beberapa DoS (HIGH) |
| league/flysystem (+ -local) | 3.30.2 → 3.36.0 / 3.35.3 | bypass pemeriksaan karakter kontrol path |
| phpseclib/phpseclib | 3.0.48 → **dihapus** | padding oracle, DoS OID, SSRF X.509 — google/apiclient 2.20 tidak memerlukannya lagi (tanda tangan lewat OpenSSL) |
| firebase/php-jwt | 6.11.1 → 7.2.1 | kunci lemah diterima (google/auth 1.55 & apiclient 2.20 mendukung ^7) |
| google/auth, google/apiclient | 1.49.0 → 1.55.2, 2.18.4 → 2.20.1 | (agar php-jwt 7 & guzzle baru bisa dipakai) |
| symfony/http-foundation | 6.4.30 → 6.4.48 | SSRF IPv6 transisi, ReDoS Cache-Control |
| symfony/mime, symfony/mailer | 6.4.30/6.4.27 → 6.4.46 | CRLF/SMTP command injection, argument injection sendmail (HIGH) |
| symfony/process | 6.4.26 → 6.4.48 | escaping argumen (Windows) |
| symfony/polyfill-intl-idn | 1.33.0 → 1.43.0 | ekuivalensi punycode |
| tinymce/tinymce | 7.9.1 → 7.9.3 | 3 XSS (HIGH); `plugins/image` tetap versi resmi seperti sebelumnya |
| phpunit/phpunit (dev, hanya lock) | 9.6.31 → 9.6.38 | unsafe deserialization |

**illuminate/mail & illuminate/validation 10.49 (CVE-2026-48019, CRLF di alamat email):** Laravel 10 sudah EOL, tidak ada
rilis perbaikan. Perbaikan resmi Laravel 12.60 di-backport ke `vendor/illuminate/mail/Message.php`,
`Mailables/Address.php` dan `vendor/illuminate/validation/Concerns/ValidatesAttributes.php`; salinannya di
`storage/app/vendor/illuminate/` supaya `composer install` (skrip copy-file) memasangnya lagi. CVE ini dicatat di
`config.audit.ignore` composer.json beserta alasannya, sehingga `composer audit` bersih.

Diuji di sandbox (Apache 2.4 + MariaDB + PHP 8.3): web installer sampai selesai, login admin, 396 halaman admin dijelajah
(tanpa error baru), aset TinyMCE 200, berkas sensitif 403, 22 uji pustaka (guzzle, CRLF ditolak di mime/Laravel,
validasi email, commonmark, flysystem, process, JWT HS256/RS256, Google Client & tanda tangan service account tanpa
phpseclib). PHP 8.1 tidak tersedia di sandbox — uji satu situs PHP 8.1 dulu sebelum massal.

Cek ulang kapan saja: `composer audit --locked` (butuh akses packagist).

Dekoder obfuscate (tanpa eval) untuk berkas yang mungkin muncul lagi di rilis berikutnya: lihat
handoff `handoff-opensid-satima-umum.md` di project Panel Satima.

## QR surat & lampiran — perbaikan (29 Okt 2026, semua branch Satima)

- **QR surat TinyMCE tidak bisa diverifikasi** (keluhan desa): pratinjau mengganti `[qr_code]` dengan QR contoh
  ("dummy qrcode OpenSID") yang ikut tersimpan dan tercetak, sehingga tautan verifikasi tidak pernah dibuat. Sekarang
  pratinjau menandai QR contoh (`alt="qrcode-surat-contoh"`), dan cetak final menggantinya dengan QR asli
  (`…/v/<alias>` → halaman verifikasi surat). PDF pratinjau tidak membuat tautan (`KodeIsianGambar::set(..., $pratinjau)`).
  Saat TTE menunggu verifikasi kades, `[qr_code]` tetap di arsip tapi tidak tercetak sebagai teks.
- **Gambar tengah QR**: Pengaturan Surat → tab **QR Code**: logo desa (bawaan) / gambar sendiri (diunggah ke
  `desa/upload/media/`) / tanpa gambar, dengan contoh QR. Setting `satima_qr_gambar` (`''` = logo desa, `'-'` = tanpa,
  selain itu nama berkas), dibaca `satima_logo_qr()` di `opensid_helper.php`; dipakai surat layanan, surat dinas, dan
  arsip. Migrasi `Migrasi_2026102981`, `VERSI_DATABASE` = `2026102981`.
- `qrcode_generate()` (`pict_helper.php`): nama berkas unik (tidak saling timpa saat cetak bersamaan), latar putih,
  logo opsional dengan rasio terjaga (maks 22% sisi QR, di atas bantalan putih).
- Lampiran: tanpa lampiran dipilih, `TinyMCE::generateLampiran()` tidak lagi menghasilkan halaman kosong tambahan.

Diuji: QR PDF final dipindai (zbarimg) → halaman verifikasi menampilkan nomor/tanggal/perihal/penandatangan; tiga
mode gambar QR terbaca; pratinjau tidak menambah baris `urls`.

## Merawat saat OpenSID rilis baru

Cara yang dipakai untuk 2709 (port otomatis lewat merge, konflik = titik yang perlu diputuskan):

```sh
# 1. commit pohon rilis baru (dengan vendor/) berinduk pada commit dasar rilis sebelumnya
git --work-tree=<folder-rilis> add -A && git commit-tree <tree> -p <commit dasar lama>   # lihat commit "Upstream: …"
# 2. merge ke branch Satima
git checkout satima-umum-kekeran && git merge --no-commit <commit upstream baru>
# 3. vendor/ & composer.* ikut rilis; lalu tambal ulang
php bin/satima/tambal-vendor.php
```
Cek setelah merge: `VERSI_DATABASE` (ambil yang terbesar), `Sistem::syaratPhp()`, apakah rilis baru sudah
memperbaiki sendiri item di tabel di atas (bila ya, buang patch Satima), `bootstrap/cache/services.php` memuat
`SatimaServiceProvider`. Lalu cek advisori vendor (`composer audit`), `php -l` dengan PHP target, pasang di DB
kosong, dan jelajahi halaman admin dalam mode development (`CI_ENV=development`) supaya Deprecated terlihat.

**Jangan** memakai branch `teknis/rilis-2701-integrasi` untuk produksi: masih tahap integrasi, dibuat dari kode
Premium v2601.0.2 sehingga tidak membawa perbaikan keamanan 2607.0.1 & 2607.0.2, butuh PHP ≥ 8.2, sistem
migrasi baru, dan membuang modul Anjungan/Pelanggan/BukuTamu. (Zip 2709 berbeda: lini umum setelah 2609, membawa
perbaikan keamanan, rute rentan lama `dokumen_web`/`tampil` tidak kembali — tetapi tetap pra-rilis.)

## Tampilan baru Layanan Mandiri + PWA (14 Des 2026)

Tampilan Layanan Mandiri dari `satima-umum-perjuangan` (halaman masuk/daftar/lupa PIN/e-KTP, kerangka halaman warga
dengan menu samping + bilah tab bawah di HP, beranda warga baru) di-port ke 2709 dengan 3-way merge per berkas:

| Perubahan | Catatan port ke 2709 |
|---|---|
| CSS & huruf (`satima-login.css`, `satima-mandiri.css`, `satima-font.css`, Plus Jakarta Sans, `terasering.svg`) | ke `public/assets/…`; preload huruf memakai `asset('fonts/…')` |
| komponen `admin.layouts.components.ikon` | diambil apa adanya |
| tombol Anjungan | tetap mekanisme 2709 (`anjungan-ajax`), tombolnya kini bergaya `sl-btn` dan ditambahkan ke deretan tombol |
| notifikasi paksa ganti sandi 2709 (`force_change_password_penduduk`) | tetap ada di kerangka baru |
| Beranda warga | permohonan jalur TTE menampilkan posisi Langkah 1–4 + tombol **Unduh surat** lewat `TitikSurat::posisiPermohonanWarga()` (bawaan null; diisi modul SuratTte). Sapaan melewati penanda nama Bali (I, Ni, Gede, Wayan, …) |

**PWA** (bisa dipasang di layar utama Android & iPhone):

| Bagian | Isi |
|---|---|
| `fmandiri/Pwa` + rute di `Routes/Web/mandiri.php` | `layanan-mandiri/manifest.webmanifest`, `sw.js`, `offline`, `ikon-aplikasi/{180,192,512}[/maskable]` — publik |
| Ikon | dibuat dari logo desa dengan GD (latar putih; maskable: latar hijau + zona aman), ETag + cache 1 minggu |
| Service worker | `public/assets/js/satima-mandiri-sw.js`. Halaman warga TIDAK di-cache (data pribadi); tanpa sinyal → halaman luring. Aset `/assets/` stale-while-revalidate. Naikkan `Pwa::VERSI_CACHE` bila strategi berubah |
| iPhone | `apple-touch-icon`, `apple-mobile-web-app-*`, `viewport-fit=cover` + ruang aman poni (`satima-pwa.css`); kotak petunjuk "Bagikan → Tambahkan ke Layar Utama" |
| Android | tombol **Pasang** dari `beforeinstallprompt`; kotak ajakan hanya di halaman setelah masuk, bisa ditutup (muncul lagi 14 hari) |
| Anjungan | service worker & ajakan pasang tidak dipakai di anjungan (perangkat bersama) |

Jalur manifest/cakupan dihitung dari alamat yang sedang dibuka (dengan/tanpa `index.php`, subfolder). PWA butuh HTTPS
(kecuali localhost). Diuji di PHP 8.5.4 + MariaDB: masuk, beranda (termasuk surat TTE Langkah 1 & Siap Diunduh),
surat, pesan, profil, daftar, e-KTP di ukuran iPhone 14, Pixel 7, dan desktop; service worker aktif dan halaman luring
tampil saat tanpa koneksi.

### Perapian menu & form cetak (15 Des 2026)

**Ada migrasi** (modul `2026_12_15_000011`, `Migrasi_2026121581`, VERSI_DATABASE 2026121581):

- Menu **Absen Aplikasi** (`surat_tte_absen`) pindah dari Surat TTE Kabupaten ke menu bawaan **Kehadiran**
  (`ModulSeeder::SLUG_INDUK_ABSEN`). Grup yang punya akses Absen Aplikasi tetapi belum punya baris akses induk
  Kehadiran diberi akses Baca ke induk itu (`GrupAdminSeeder`).
- Form Cetak Surat admin, kolom **Nomor dari e-Surat kabupaten**: kini wajib diisi sebelum tombol **Lanjut**
  (validasi di browser), teks bantuan "Wajib Diisi sebelum Klik Lanjut". Pemeriksaan sebelum Cetak PDF tetap ada.
- Daftar **Cetak Layanan Surat**: baris format surat jalur Surat TTE Kabupaten berlatar hijau (kolom datatables
  `satima_tte` dari `TitikSurat::jalurTte`), dengan keterangan warna di atas tabel.

## Pengaturan Surat — form penduduk luar hilang (30 Des 2026, semua branch Satima)

- **Gejala**: membuka surat di Pengaturan Surat → `json_decode(): Argument #1 ($json) must be of type string, array given`
  (`Surat_master.php:257`). Terjadi bila baris `form_penduduk_luar` di `setting_aplikasi` hilang atau NULL; semua surat
  dan surat dinas kena, bukan hanya surat hasil modifikasi.
- **Kode**: semua pembacaan lewat `SettingAplikasi::formPendudukLuar()`; bila hilang/kosong/rusak memakai isi bawaan
  `SettingAplikasi::FORM_PENDUDUK_LUAR`.
- **Data**: `Migrasi_2026123081` memulihkan baris yang hilang/kosong/rusak di semua desa (nilai yang sah tidak disentuh)
  lalu mengosongkan cache.
- **Impor surat**: `syarat_surat` tersimpan sebagai teks `Array` (syarat hilang) → kini JSON. Surat yang diimpor sebelum
  perbaikan ini perlu dicentang ulang syaratnya.
- **`VERSI_DATABASE` sengaja berbeda per branch** (berkas migrasinya sama): umum `2026123081`, perjuangan `…82`,
  surat-rtf `…83`, kerupuk `…84`, kekeran `…85`. Migrasi hanya jalan bila nilai ini belum tercatat; dengan nilai yang sama,
  situs yang pindah branch melewatkan migrasi branch tujuan (mis. kolom `engine` surat-rtf). Saat menggabung antar-branch,
  pertahankan nilai milik branch tujuan, dan naikkan bila ada migrasi baru.
