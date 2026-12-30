# OpenSID umum — edisi Satima

Branch `satima-umum` = rilis resmi OpenSID umum **Rilis-v2607.0.2** (VERSION edisi Satima `2610.0.1`; resmi `2607.0.1`)
ditambah perbaikan & pengerasan dari PT. Satima Putra Informa. Dipasang oleh Panel Satima bila situs memilih
"repo Satima"; repo resmi `OpenSID/OpenSID` tetap bisa dipilih.

## Isi (di atas Rilis-v2607.0.2)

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

## Tampilan edisi Satima (24 Okt 2026, branch `satima-umum-perjuangan`)

Branch ini = `satima-umum` + perubahan tampilan di bawah. Bila `satima-umum` mendapat perbaikan baru, gabungkan juga ke
sini (`git checkout satima-umum-perjuangan && git merge satima-umum`) agar keduanya tetap setara selain tampilan.

| Bagian | Berkas | Isi |
|---|---|---|
| Tema Esensi | `storage/app/themes/esensi/` (commons, layouts, partials artikel/slider/headline/sidebar), `assets/css/satima.css` & `custom.css` tema | navbar lengket + menu "Lainnya", beranda dengan judul besar & motif garis terasering, layanan cepat (hanya menu yang aktif di Admin Web → Menu), kartu berita, widget, kaki baru; layar muat hilang sendiri (CSS) |
| Tema bawaan | `donjo-app/models/seeders/SettingSeeder.php`, `app/database/seeders/DataAwal/SettingAplikasi.php` | instalasi baru memakai **Esensi** (dulu Natra). Situs lama tidak diubah — aktifkan dari Admin Web → Tema |
| Masuk admin | `resources/views/admin/auth/*`, `assets/css/satima-login.css` | senada login Panel Satima (navy, gelombang, kartu bergaris enam warna); lupa sandi, atur ulang, 2FA, OTP ikut |
| Beranda admin | `resources/views/admin/home/index.blade.php`, `assets/css/satima-beranda.css`, `donjo-app/controllers/Beranda.php` (`ringkasan()`) | banner sambutan + pintasan sesuai hak akses, kartu statistik, permohonan surat warga, berita terbaru, komposisi penduduk; tiap kueri dibungkus try/catch |
| Masuk warga | `resources/views/layanan_mandiri/auth/*` | layar terbelah hijau desa, NIK/PIN berikon, e-KTP, lupa PIN, daftar; modal cookie dirapikan |
| Halaman warga | `resources/views/layanan_mandiri/layouts/index.blade.php`, `beranda/index.blade.php`, `assets/css/satima-mandiri.css`, `donjo-app/controllers/fmandiri/Beranda.php` | bilah atas, menu samping, tab bawah + laci di HP, beranda warga baru (dulu langsung dialihkan); isi halaman lama dirapikan lewat CSS |
| Font | `assets/fonts/plus-jakarta-sans/`, `assets/css/satima-font.css` | Plus Jakarta Sans (OFL) lokal, tanpa Google Fonts |
| Halaman admin (AdminLTE) | `assets/css/satima-admin.css`, `resources/views/admin/layouts/index.blade.php`, `donjo-app/views/header.php` (halaman lama), `satima_kelas_tema_admin()` di `opensid_helper.php` | lapisan CSS di atas AdminLTE/Bootstrap 3, markup & JS tidak diubah: sidebar & kepala baru, box jadi kartu, tombol/dropdown/form/Select2/tabel/DataTables/paginasi/label/modal dirapikan, judul bagian form (`.subtitle_head`) jadi pita lembut, Plus Jakarta Sans. Dibatasi `body.satima-admin` (hapus kelas itu → tampilan lama) |
| Warna Tema Admin (30 Okt 2026) | `satima-admin.css` (bagian TEMA), `satima-login.css` (akhir berkas), seeder `SettingAplikasi.php`, `Migrasi_2026103081` | pilihan baru **Navy Satima** (`skin-satima`) jadi bawaan; ke-12 warna AdminLTE tetap bisa dipilih dan mewarnai logo, sidebar, banner beranda, tombol utama, tautan, fokus — serta **halaman masuk admin**. Varian "Terang" = sidebar putih. Migrasi: situs yang masih Ungu (bawaan lama) / kosong → Navy Satima, opsi diperbarui untuk semua desa. `VERSI_DATABASE` = `2026103081` |
| Tombol pilihan (13 Nov 2026) | `satima-admin.css` (blok `[data-toggle="buttons"]`) | `.btn-info !important` membuat tombol yang dipilih & tidak dipilih (Aktif/Tidak Aktif, Lanskap/Potret, dll. di 34 berkas admin) berwarna sama; kini yang tidak dipilih putih bergaris, yang dipilih warna tema + centang |
| Installer web | `resources/views/installer/*` (+ `partials/errors`), `assets/css/satima-installer.css`, ikon di `admin/layouts/components/ikon.blade.php`, `Install::finish()` | senada login admin; penanda 6 langkah, ringkasan syarat server/folder (jumlah yang gagal + tombol Periksa ulang), label "Ekstensi curl" (bukan "Curl extention"), form database & akun berikon + lihat sandi, centang syarat sandi langsung, tombol terkunci + putaran saat diproses (cegah kirim ganda), selesai → langsung ke /siteman. **Nama field, token `sidcsrf`, dan kelas galat `alert-danger`/`text-red-500` tetap** — agent Panel Satima `opensid-setup` mengisi installer ini lewat 127.0.0.1 |

Diuji di sandbox (Apache + MariaDB + PHP 8.3, desktop 1366 px & HP 390 px): beranda, artikel, kategori, arsip, pencarian,
pengaduan, peta, galeri, lapak, pembangunan, SOTK, 404; /siteman (produksi + captcha, salah sandi, tombol lihat sandi);
beranda admin; Layanan Mandiri masuk (salah PIN, benar), beranda, surat (buat → isi form → kirim → tampil di beranda),
pesan, dokumen, bantuan, profil, ganti PIN, laci menu HP, keluar lewat modal penilaian. Halaman admin (30 Okt, PHP 8.3 +
MariaDB, server bawaan PHP): Data Penduduk, Biodata Penduduk (form panjang), Identitas Desa, Pengaturan Aplikasi, beranda,
/siteman; tema Navy Satima, Ungu, Ungu Terang, Hijau, Merah Terang; migrasi Ungu → Navy diuji. Bila memperbarui dari rilis
OpenSID baru: berkas di tabel ini menimpa versi resmi, cek dulu apakah rilis mengubah view yang sama.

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

```sh
git fetch upstream                                  # upstream = https://github.com/OpenSID/OpenSID.git
git checkout -b satima-umum-<versi> <tag/branch rilis baru>
git cherry-pick <commit Satima satu per satu>       # lewati yang sudah diperbaiki OpenSID
```
Cek dulu: rute `captcha` & `app/Http/Controllers/Controller.php` sudah ada di rilis baru? Endpoint rentan lama
(`dokumen_web`, `tampil/`, `unduh/`) tidak kembali? `PlaywrightController` masih dibatasi ENVIRONMENT?
Jalankan `composer audit --locked`; bila vendor rilis baru masih rentan, ulangi pembaruan vendor di atas (dan cek apakah
backport `illuminate/mail` masih diperlukan — hapus dari `config.audit.ignore` & `storage/app/vendor/illuminate/` bila sudah tidak).

**Jangan** memakai branch `teknis/rilis-2701-integrasi` untuk produksi: masih tahap integrasi, dibuat dari kode
Premium v2601.0.2 sehingga tidak membawa perbaikan keamanan 2607.0.1 & 2607.0.2, butuh PHP ≥ 8.2, sistem
migrasi baru, dan membuang modul Anjungan/Pelanggan/BukuTamu.

## Surat RTF/DOCX — fondasi (25 Okt 2026, branch `satima-surat-rtf`)

Langkah 1–2 dari rencana backport surat RTF (OpenSID v2407.0.0) ke 2607. Belum ada perubahan perilaku cetak:
semua surat tetap TinyMCE sampai engine RTF dipasang.

| Bagian | Berkas | Isi |
|---|---|---|
| Kolom engine | `donjo-app/models/migrations/Migrasi_2026102581.php`, `app/Models/FormatSurat.php` | `tweb_surat_format.engine` = `tinymce` (bawaan) / `rtf` / `docx`, dipilih per surat TinyMCE. Kode `jenis` 1/2 sengaja tidak dipakai ulang (lihat baris berikut) |
| Baris surat hantu | `Migrasi_2026102581::hapusBarisSuratHantu()` | `Migrator::tambah_surat_tinymce()` upstream menyimpan surat bawaan dengan `jenis = 1` (RTF) walau komentarnya TINYMCE_SISTEM → setiap instalasi baru punya 43 salinan tersembunyi. Dihapus bila punya template HTML, url tanpa `sistem-`, dan tidak dipakai `log_surat`/`permohonan_surat`. Surat RTF asli 2407 (tanpa template) tidak tersentuh |
| Pengaturan | `satima_libreoffice_path`, `satima_libreoffice_maks_proses` (kategori sistem) | Awalan `satima_` wajib: `libreoffice_path` termasuk `unusedKeys()` upstream dan dihapus `Migrasi_required` setiap migrasi |
| `VERSI_DATABASE` | `donjo-app/helpers/opensid_helper.php` | `2026070151` → `2026102581` agar migrasi Satima jalan di situs yang sudah terpasang. Saat menggabung rilis upstream baru: ambil nilai yang lebih besar, dan beri migrasi Satima berikutnya nomor `<tanggal>81` |
| Template RTF sistem | `storage/app/template/rtf/sistem/<url_surat 2607>.rtf` (43), `raw/`, `peta-url-2407.json` | Dari `template-surat/` v2407.0.0, dinamai ulang ke `sistem-surat-…` (dicocokkan lewat nama, lalu kode surat bila unik — `S-41` dipakai dua surat di 2407). Domisili Usaha Non-Warga (S-37) tidak punya padanan 2607 |
| Pembersih kode isian | `app/Libraries/Surat/Rtf/BersihkanKodeIsian.php` | Pengganti `bersihkan_kode_isian()` 2407: kata kendali dibuang utuh, kurung grup diseimbangkan, `[` yang bukan kode tidak menelan teks |
| Alat | `bin/satima/audit-kode-rtf.php`, `bin/satima/uji-bersihkan-kode.php`, `storage/app/template/rtf/AUDIT-KODE.md` | Audit asal nilai setiap kode isian template (daftar kerja alias) dan uji pembersih. `bin/` sudah ditolak `.htaccess`; skrip juga menolak selain CLI |

Diuji di sandbox (PHP 8.3 + MariaDB 10.11 + LibreOffice): instalasi baru (hanya 43 surat jenis 3, kolom & pengaturan
ada), pembaruan situs 2607 yang sudah terpasang (43 baris hantu terhapus, migrasi aman diulang), cetak surat
Keterangan Domisili TinyMCE sebelum/sesudah perubahan — teks PDF dan render per piksel identik; 43 template hasil
pembersihan dibuka LibreOffice tanpa galat.

Catatan untuk engine RTF: di TinyMCE huruf kode menentukan huruf hasil (`[nama]` → huruf kecil, `caseWord()`),
sedangkan di RTF 2407 kode diganti persis (`[nama]` dicetak HURUF BESAR). Engine RTF tidak boleh memakai
`case_replace()` untuk template lama.

## Surat RTF — engine & cetak (29 Okt 2026, branch `satima-surat-rtf`)

Surat bisa dicetak dari template RTF. Pilihan per surat: Pengaturan Surat → **Engine Surat** (TinyMCE / RTF).
Surat bawaan sistem tetap terkunci, kecuali pilihan engine (tombol "Simpan Engine"). Opsi RTF hanya aktif bila
template RTF surat itu ada (`desa/template-surat/rtf/<url>.rtf` menimpa `storage/app/template/rtf/sistem/<url>.rtf`;
salinan surat desa memakai template `sistem-<url>`). Daftar Cetak Surat & Pengaturan Surat menandai surat RTF dengan label **RTF**.

| Bagian | Berkas | Isi |
|---|---|---|
| Mesin | `app/Libraries/Surat/RtfEngine.php` | Template dibersihkan (`BersihkanKodeIsian`), properti dokumen, logo/pas foto/QR placeholder diganti (JPG/GIF → PNG lewat GD; foto/QR tanpa berkas → gambar kosong), tanda tangan (`<br>` → `\par`), lalu setiap `[kode]` diisi nilai mesin kode isian 2607 (`TinyMCE::getFormatedKodeIsian`) + alias kode lama, di-escape `RtfEscape`. Perilaku 2407 dipertahankan: nama pemohon HURUF BESAR, `sebutan_*` mengikuti huruf kodenya, tanggal berlaku "29 Oktober 2026", format nomor surat diuraikan |
| Alias | `app/Libraries/Surat/Rtf/AliasKodeLama.php` | Kode 2407 → 2607 (`[no_ktp]`→`[nik]`, `[nama_des]`→`[nama_desa]`, `[d_nama_ayah]`→`[nama_ayah]`, `[tgl_akhir]`→`[berlaku_sampai]`, …) |
| Cetak | `donjo-app/controllers/Surat.php` (`pratinjau()` → `cetakRtf()`) | Surat ber-engine RTF tidak lewat konsep TinyMCE: langsung dirender, disimpan di `desa/arsip/<…>.rtf`, dicatat di `log_surat` (status cetak, verifikasi seperti TinyMCE), diunduh. Kode yang tak dikenal dicatat di log (`notice`) |
| Arsip | `app/Models/LogSurat.php` (`isBerkasRtf()`), `donjo-app/controllers/Keluar.php` | Tombol arsip ditentukan per arsip dari berkasnya (`.rtf`), bukan dari `jenis` — arsip RTF tetap benar walau engine surat dikembalikan ke TinyMCE |
| Pengaturan | `Surat_master.php` (`engineSah()`, `update()`), `pengaturan_surat/umum.blade.php`, `form.blade.php` | Dropdown engine; validasi RTF butuh template; mode lihat surat sistem tidak mengunci `#engine` |
| Model | `app/Models/FormatSurat.php` (`templateRtf()`) | Lokasi template RTF surat |

Status 43 template sistem (cetak dengan penduduk contoh, isian form umum saja):
- **Bersih (0 kode tersisa):** Bepergian, Domisili, KTP Dalam Proses, Penduduk, Pengantar, Pergi Kawin, Wali Hakim, Pengantar SKCK,
  Permohonan KK, Permohonan Perubahan KK, Pernyataan Belum Memiliki Akta Lahir.
- **Sisa 1–5 kode** (umumnya isian form khusus surat itu yang namanya berbeda di form 2607): Biodata, Domisili Usaha, Jamkesos, Usaha,
  Izin Keramaian, Laporan Kehilangan, Duplikat Surat Nikah, Lahir Mati, Penghasilan Ayah/Ibu, Akta Lahir, Beda Identitas.
- **Perlu alias per surat** (data pasangan/pelapor/saksi, tabel pengikut, isian khusus): Kematian, Rujuk/Cerai, Permohonan Cerai, Jual Beli,
  Kepemilikan Kendaraan/Tanah, Duplikat Kelahiran, Penghasilan Orang Tua, SPPD, Izin Orang Tua/Suami/Istri, Kuasa, Nikah Non Muslim,
  Sporadik, Pindah Penduduk, Kurang Mampu, Kelahiran, Beda Identitas KIS, Nikah, Pas Lintas.
- Harga Tanah: surat baru 2607, tidak ada template RTF (opsi RTF nonaktif).

Belum: konversi PDF lewat LibreOffice, alias per surat untuk daftar ketiga di atas, engine DOCX.
(QR, lampiran, dan unggah template RTF desa: lihat bagian berikut.)

Diuji di sandbox (PHP 8.3 + MariaDB 10.11 + LibreOffice): Domisili RTF form → cetak → arsip → unduh ulang identik; render LibreOffice
sesuai tata letak template dengan logo desa (JPG); cetak TinyMCE tetap normal; daftar arsip menampilkan tombol RTF; UI pilih engine
diuji di Chromium (Playwright): engine tetap bisa dipilih di mode lihat surat sistem, RTF ditolak untuk surat tanpa template.

## Surat RTF — QR, lampiran, unggah template desa (29 Okt 2026, branch `satima-surat-rtf`)

| Fitur | Berkas | Isi |
|---|---|---|
| QR verifikasi | `RtfEngine.php` (`templateButuhQr()`, `pictRtf()`), `Surat.php` (`cetakRtf()`) | Placeholder QR template 2407 **atau** kode teks `[qr_code]`/`[qrcode]` diganti QR asli (tautan `…/v/<alias>`, gambar tengah mengikuti tab QR Code). QR hanya dibuat bila surat ber-QR dan templatenya punya tempat QR. Kode teks `[logo]`/`[logo_desa]` dan `[foto_penduduk]`/`[pas_foto]` juga diganti gambar (±2,4 cm) |
| Lampiran | `Surat.php` (`cetakRtf()`) | Surat RTF dengan lampiran dipilih → unduhan ZIP berisi `.rtf` + `_lampiran.pdf` (lampiran dirender seperti TinyMCE); nama lampiran tercatat di `log_surat.lampiran` sehingga tombol unduh lampiran di arsip bekerja. Tanpa lampiran → `.rtf` saja |
| Template desa | `Surat_master.php` (`template_rtf_unduh/unggah/hapus`), `Routes/Web/admin.php`, `pengaturan_surat/umum.blade.php` | Di bawah Engine Surat: status template (desa/sistem/belum ada), **Unduh** template yang berlaku (bahan menyunting), **Unggah** template desa (`desa/template-surat/rtf/<url>.rtf`, menimpa template sistem), **Hapus** (kembali ke template sistem; bila tidak ada lagi, engine kembali TinyMCE). Unggah butuh hak ubah, maks 20 MB/`max_upload`, ditulis atomik |
| Validasi | `app/Libraries/Surat/Rtf/ValidasiRtf.php`, uji `bin/satima/uji-validasi-rtf.php` | Tolak: bukan `{\rtf`, byte NUL, kurung tak seimbang, objek OLE (`\object`/`\objdata`/…), field DDE/DDEAUTO/LINK/AUTOTEXT/MACROBUTTON, INCLUDETEXT/INCLUDEPICTURE/IMPORT dari http(s)/file:/UNC. 43 template sistem lolos |
| TTE | `Surat.php` (`cetakRtf()`) | Saat TTE aktif, cetak RTF ditolak dengan pesan (berkas RTF tidak bisa ditandatangani BSrE); pakai TinyMCE |

Diuji di sandbox: QR surat Penduduk RTF dipindai → halaman verifikasi; Permohonan KK + lampiran → ZIP (rtf + PDF 4 halaman),
unduh lampiran dari arsip; UI unggah (Playwright): template desa dipakai saat cetak, berkas ber-OLE & ekstensi salah ditolak,
hapus kembali ke template sistem.

## Pengaturan Surat — form penduduk luar hilang (30 Des 2026, semua branch Satima)

- **Gejala**: membuka surat di Pengaturan Surat → `json_decode(): Argument #1 ($json) must be of type string, array given`
  (`Surat_master.php:246`). Terjadi bila baris `form_penduduk_luar` di `setting_aplikasi` hilang atau NULL; semua surat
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
