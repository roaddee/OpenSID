# Brief — Modifikasi Alur Surat ber-TTE via e-Surat Kabupaten (Satima Umum, pilot Kekeran)

| | |
|---|---|
| **Repo / branch kerja** | `roaddee/OpenSID` @ `satima-umum-kekeran` |
| **Basis kode** | OpenSID umum **Rilis-v2709.0.0** + port perubahan Satima (lihat `SATIMA.md` di root repo) |
| **Stack** | Laravel 13 + `donjo-app/` CodeIgniter 3 legacy (hybrid), PHP **8.4–8.5**, MariaDB/MySQL |
| **Pilot** | Desa Kekeran |
| **Pemilik** | PT. Satima Putra Informa (hosting OpenSID lewat Panel Satima, server CyberPanel/OpenLiteSpeed) |
| **Versi brief** | 10 Des 2026 — menggantikan brief 9 Des (yang masih berasumsi basis CI3 lama) |

---

## 1. Tujuan

Warga mengajukan surat lewat web atau aplikasi mobile milik sendiri. Surat **disetujui kepala dusun sesuai wilayahnya**,
dicetak admin desa **tanpa nomor**, lalu di-TTE di **aplikasi e-Surat milik kabupaten** (di luar OpenSID). Dari aplikasi
itulah surat mendapat **nomor**. PDF ber-TTE diunggah kembali ke OpenSID, nomornya dicatat, surat diarsipkan, lalu bisa
dibaca kadus (sesuai wilayah) dan diunduh warga.

### Alur yang diminta (dari pemilik, apa adanya)

1. Nomor surat kosong dulu.
2. Verifikasi persetujuan/penolakan oleh kepala dusun (kepala wilayah).
3. Setelah disetujui, surat bergeser ke admin OpenSID untuk diunduh PDF-nya (nomor surat masih kosong).
4. File diunggah ke aplikasi e-Surat kabupaten untuk TTE; di sana surat mendapat nomor dan siap diunduh (status sudah TTE).
5. Hasil unduhan e-Surat (ber-TTE) dimasukkan kembali ke OpenSID oleh admin lewat tombol yang tersedia; nomor suratnya
   diambil/dibaca, lalu surat masuk arsip.
6. Arsip surat bisa dibaca masing-masing kepala dusun sesuai wilayahnya.
7. Warga bisa langsung mengunduh file ber-TTE dari web atau aplikasi mobile (aplikasi mobile kemungkinan dikembangkan
   sendiri, bukan aplikasi OpenDesa).

---

## 2. Yang sudah ada di 2709 (jangan dibangun ulang)

Hasil penelusuran kode di branch ini. **Manfaatkan dan sambung**, jangan duplikasi.

| Kebutuhan | Bawaan 2709 | Lokasi |
|---|---|---|
| Permohonan surat warga | Layanan Mandiri: buat → cek syarat → form → kirim; status permohonan `BELUM_LENGKAP 0`, `SEDANG_DIPERIKSA 1`, `MENUNGGU_TANDA_TANGAN 2`, `SIAP_DIAMBIL 3`, `SUDAH_DIAMBIL 4`, `DIBATALKAN 5` | `app/Models/PermohonanSurat.php`, `donjo-app/controllers/fmandiri/Surat.php`, rute `donjo-app/Routes/Web/mandiri.php` |
| Admin memproses permohonan | periksa / proses / konfirmasi / kirim pesan | `donjo-app/controllers/Permohonan_surat_admin.php` |
| Cetak surat dari template | TinyMCE/RTF, pratinjau, nomor diisi di form (`isian_form->nomor`), cek & auto-geser nomor ganda (`LogSurat::isDuplikat`) | `donjo-app/controllers/Surat.php`, `app/Libraries/TinyMCE*` |
| Penomoran | `format_nomor_surat`, `panjang_nomor_surat`, nomor berikutnya | `app/Models/LogSurat.php`, `app/Models/FormatSurat.php` |
| Arsip surat keluar | tabel `log_surat` (`no_surat`, `nama_surat` = PDF arsip, `status` 0 konsep / 1 cetak, `tte`, `verifikasi_operator/sekdes/kades`, `log_verifikasi`), unduh, QR | `app/Models/LogSurat.php`, `donjo-app/controllers/Keluar.php` |
| **Verifikasi berjenjang** | operator → sekdes → kades → TTE (diatur setelan `verifikasi_sekdes`, `verifikasi_kades`, `tte`); tolak + alasan (`LogTolak`); notifikasi Telegram/FCM; saat selesai, permohonan mandiri → `SIAP_DIAMBIL` | `Keluar::verifikasi()`, `Keluar::tolak()`, `Keluar::tte()` |
| **TTE bawaan** | BSrE lewat server `tte_api` (NIK kades + passphrase), `sign_invisible`/`sign_visible`, log di `LogTte` | `donjo-app/controllers/external_api/Tte.php`, `Sign.php` |
| Pola "kirim ke luar, unduh kembali per nomor" | integrasi surat ke kecamatan (OpenDK) | `donjo-app/controllers/external_api/Surat_kecamatan.php` (rujukan desain langkah 4–5) |
| Event untuk dikaitkan | `PermohonanSuratSubmitted`, `PermohonanSuratVerified` | `app/Events/Surat/` |
| Wilayah & kadus | `Wilayah.dusun`, `Wilayah.id_kepala` (= id penduduk kepala dusun); `Pamong.id_pend`; `User.pamong_id`, `User.id_grup` | `app/Models/Wilayah.php`, `Pamong.php`, `User.php` |
| Hak akses | grup pengguna + akses per modul (`UserGrup`, `GrupAkses`), menu `setting_modul` (`UpsertModul`, `createModul` di trait `Migrator`) | `app/Models`, `app/Traits/Migrator.php` |
| Layanan Mandiri: arsip & unduh | `/layanan-mandiri/arsip-surat`, `surat/cetak/{id}` | `donjo-app/Routes/Web/mandiri.php` |
| API | Laravel Sanctum (`routes/api.php`, baru `/user`); API CI `donjo-app/Routes/api.php` (`external_api`, `api/v1`) | |
| Ekstensi terisolasi | sistem `Modules/` (contoh `Modules/Kehadiran`, `Modules/BukuTamu`), titik fitur `GerbangFitur` | `app/Services/Module`, `app/Services/Kapabilitas` |

**Kesimpulan:** verifikasi berjenjang, TTE BSrE, arsip, notifikasi, dan unduh warga sudah ada. Yang **belum** ada:
(a) kadus sebagai penyetuju per wilayah, (b) surat dicetak tanpa nomor, (c) menerima PDF ber-TTE + nomor dari sistem
eksternal (e-Surat kabupaten) dan menjadikannya arsip resmi, (d) kadus membaca arsip wilayahnya, (e) API untuk aplikasi
mobile sendiri.

---

## 3. Analisis per langkah

| # | Langkah | Status | Pendekatan |
|---|---|---|---|
| 1 | Nomor kosong dulu | **ubah perilaku** | Izinkan `nomor` kosong saat cetak bila fitur aktif; placeholder di PDF (mis. `....../...../2026` mengikuti `format_nomor_surat`); lewati `isDuplikat` / auto-geser nomor untuk surat jalur ini. |
| 2 | Persetujuan kadus per wilayah | **baru** | Tahap sebelum operator. Kadus = pengguna dengan grup "Kepala Dusun"; dusunnya ditentukan dari `User → Pamong.id_pend == Wilayah.id_kepala` (tanpa tabel pemetaan baru; tabel cadangan hanya bila kadus bukan penduduk). Dusun pemohon diambil dari data penduduk. Kait ke `PermohonanSuratSubmitted` untuk notifikasi. |
| 3 | Ke admin, unduh PDF tanpa nomor | **sambung** | Setelah kadus setuju, permohonan muncul di antrean admin seperti biasa; cetak/unduh PDF lewat jalur bawaan dengan nomor kosong. |
| 4 | TTE + nomor di e-Surat kabupaten | **di luar OpenSID** | Default **manual** (admin unggah/unduh sendiri). OpenSID cukup mencatat "dikirim ke e-Surat". Adapter API hanya bila kabupaten menyediakan API + izin. |
| 5 | Unggah balik PDF ber-TTE + nomor → arsip | **baru** | Tombol unggah di detail surat; validasi PDF; nomor diisi manual (wajib) dengan bantu-isi dari teks PDF (regex) bila ada text-layer; simpan berkas ber-TTE; isi `log_surat.no_surat`, tandai `tte = 1`, selesaikan verifikasi; permohonan → `SIAP_DIAMBIL` + notifikasi warga (pakai mekanisme bawaan). |
| 6 | Kadus membaca arsip wilayahnya | **baru** | Halaman arsip hanya-baca untuk grup Kadus, difilter dusun pemohon; unduh PDF ber-TTE. |
| 7 | Warga unduh PDF ber-TTE | **sambung + baru** | Web: arsip Layanan Mandiri menyajikan PDF ber-TTE (bukan PDF hasil generate) bila ada. Mobile: endpoint API (§7). |

### Mesin status (gabungan permohonan + arsip)

```
DIAJUKAN (warga)
  ├─ ditolak kadus ─────────────► DITOLAK_KADUS ──► warga diberi tahu (alasan)
  └─ disetujui kadus
       ▼
DISETUJUI_KADUS → antrean admin (status bawaan: SEDANG_DIPERIKSA)
       ▼ admin cetak, nomor KOSONG
SIAP_TTE (PDF tanpa nomor tersedia untuk diunduh)
       ▼ admin tandai "dikirim ke e-Surat"            ← di luar OpenSID: TTE + nomor
DIKIRIM_TTE
       ▼ admin unggah PDF ber-TTE + nomor
BER_TTE → arsip (log_surat.no_surat terisi, tte = 1) → permohonan SIAP_DIAMBIL (bawaan)
       ▼ warga unduh (web/mobile) → SUDAH_DIAMBIL (bawaan)
```

Setiap transisi dicatat (siapa, kapan, alasan). Status khusus alur ini disimpan di tabel modul, **bukan** dengan
menambah nilai ke kolom `status` bawaan (peta status bawaan akan error untuk nilai yang tidak dikenalnya).

---

## 4. Arsitektur yang disarankan

Bangun sebagai **modul terisolasi** `Modules/SuratTte` (nama final bisa diubah) agar merge rilis OpenSID berikutnya ringan:

- Struktur mengikuti modul 2709 (`Modules/Kehadiran` sebagai acuan): `module.json`, `Providers/<Nama>ServiceProvider`,
  `Routes/web.php`, `Http/Controllers`, `Models`, `Views`, `Database/Migrations`, `Database/Seeders`.
- **Migrasi modul wajib idempoten** dan berformat `return new class () extends Migration`: runner 2709 menjalankan
  *semua* migrasi modul setiap kali migrasi berjalan, dan satu migrasi gagal menghentikan modul-modul sesudahnya.
- Menu & akses lewat seeder `UpsertModul` / `createModul` (contoh: `Modules/Anjungan/Database/Seeders/ModulSeeder.php`).
- Aktif per desa lewat setelan modul atau resolver `GerbangFitur` (pola: `app/Satima/SatimaServiceProvider.php`).
- Kait ke inti lewat **event & listener** (`PermohonanSuratSubmitted`, `PermohonanSuratVerified`) dan view composer
  yang didaftarkan dengan `callAfterResolving('view', …)`. **Jangan** memanggil facade `View` saat `boot()`: itu
  membuat data `View::share` inti hilang (sudah pernah terjadi).
- Perubahan berkas inti hanya bila tak terhindarkan (mis. titik cetak nomor kosong, filter antrean admin), sekecil
  mungkin, diberi komentar `// Satima:` dan dicatat di `SATIMA.md`.

### Model data (usulan, prefix `satima_`)

- `satima_surat_kadus`: `id, config_id, permohonan_id, dusun, kadus_user_id, status (menunggu/setuju/tolak), alasan, diputus_pada, timestamps`.
- `satima_surat_tte`: `id, config_id, log_surat_id, permohonan_id, status (siap_tte/dikirim/ber_tte), berkas_tte, nomor_eksternal, tanggal_tte, diunggah_oleh, catatan, timestamps`.
- `satima_surat_tte_log` (jejak audit): `id, config_id, ref_tabel, ref_id, dari, ke, oleh, catatan, created_at`.
- Berkas ber-TTE disimpan di folder data desa (mis. `desa/arsip/tte/`), **tidak** di folder yang bisa diakses langsung
  dari web; disajikan lewat controller yang memeriksa hak akses.
- Semua tabel memakai `config_id` (multi-desa) seperti tabel inti.

---

## 5. Peran & hak akses

| Peran | Bisa |
|---|---|
| Warga | ajukan, lihat status & alasan tolak, unduh PDF ber-TTE miliknya (web/mobile) |
| Kepala Dusun | setujui/tolak permohonan **dusunnya sendiri**; baca & unduh arsip surat **dusunnya** |
| Operator/Admin desa | cetak tanpa nomor, tandai dikirim ke e-Surat, unggah PDF ber-TTE + nomor, arsipkan |
| Sekdes/Kades | verifikasi bawaan tetap bisa dipakai bila setelannya aktif (lihat keputusan #3) |

Kadus mana pun **tidak boleh** melihat atau menyetujui data dusun lain. Wajib ada uji otorisasi untuk ini.

---

## 6. Integrasi TTE: tiga opsi

- **A. Manual (default):** unduh PDF tanpa nomor → TTE + nomor di e-Surat kabupaten → unggah balik. Tanpa ketergantungan API.
- **B. TTE bawaan OpenSID (BSrE via `tte_api`):** bila kabupaten mengizinkan kades menandatangani langsung dari OpenSID,
  langkah 3–5 menyatu dengan alur bawaan. Konsekuensinya, nomor berasal dari OpenSID, **bukan** dari e-Surat kabupaten.
- **C. Adapter API e-Surat kabupaten:** hanya bila tersedia API resmi + izin; dibungkus satu kelas adapter yang bisa
  dinyalakan per desa.

---

## 7. API untuk aplikasi mobile sendiri

Minimal, ber-auth, hanya data warga yang login:

- `POST /api/mandiri/login`: NIK + PIN Layanan Mandiri → token (Sanctum).
- `GET /api/mandiri/permohonan`: daftar permohonan + status (termasuk tahap kadus & TTE).
- `GET /api/mandiri/permohonan/{id}`: detail + alasan tolak + ketersediaan berkas.
- `GET /api/mandiri/permohonan/{id}/berkas`: unduh PDF ber-TTE (hanya bila `BER_TTE` / `SIAP_DIAMBIL`).

Pertimbangkan pembatasan laju (login PIN) dan pencabutan token. Lokasi API (di modul ini atau di proyek API OpenSID
terpisah milik Satima) adalah keputusan #5.

---

## 8. Aturan kerja repo (wajib)

- Kerja hanya di branch `satima-umum-kekeran`. **Jangan** mengubah `master` atau `satima-umum`.
- Ikuti `SATIMA.md`: perubahan inti diberi `// Satima:`; kode Satima yang tak punya tempat di inti masuk `app/Satima/`.
- Migrasi inti Satima: nama `Migrasi_YYYYMMDD81.php` (akhiran **81**; upstream memakai 71), format `return new class`,
  lalu **naikkan `VERSI_DATABASE`** di `app/Helpers/opensid_helper.php` (migrasi otomatis hanya jalan bila nilai itu
  belum tercatat). Nilai saat ini: `2026120981`.
- `vendor/` ikut di-commit. Setelah `composer install/update`, jalankan `php bin/satima/tambal-vendor.php`.
- Wajib kompatibel PHP 8.4 **dan** 8.5: tanpa fungsi deprecated 8.5 (`imagedestroy`, `curl_close`, kunci array `null`,
  konstanta `PDO::MYSQL_ATTR_*`, cast `(integer)`/`(boolean)`, dst.).
- Uji minimal sebelum commit: `php -l` (PHP 8.5) untuk berkas yang diubah; jalankan aplikasi dengan
  `CI_ENV=development` supaya Deprecated/Warning terlihat; uji alur end-to-end dan otorisasi per dusun.
- Server produksi: CyberPanel + OpenLiteSpeed. Jangan bergantung pada fitur `.htaccess` selain `RewriteRule`.
- Bahasa: ikuti gaya OpenSID (Bahasa Indonesia untuk komentar dan UI).

---

## 9. Keputusan terbuka (jawab sebelum membangun)

1. **Penandatangan & sumber nomor:** siapa yang di-TTE di e-Surat kabupaten (kades dengan sertifikat BSrE?), dan apakah
   nomor dari e-Surat **menggantikan** register nomor desa sepenuhnya? (Menentukan apakah opsi B bisa dipakai.)
2. **Penolakan kadus:** permohonan yang ditolak kadus berakhir (`DIBATALKAN`), atau bisa diperbaiki warga lalu diajukan ulang?
3. **Verifikasi bawaan sekdes/kades:** tetap dipakai setelah kadus menyetujui, atau dimatikan untuk alur ini?
4. **Cakupan surat:** semua jenis surat, atau hanya jenis tertentu (diatur per format surat)? Surat yang dibuat admin
   langsung (bukan permohonan warga) ikut alur ini?
5. **API mobile:** di dalam modul ini, atau di proyek API OpenSID terpisah milik Satima?
6. **Kadus tanpa data penduduk:** apakah setiap kadus pasti terdaftar sebagai penduduk + pamong + akun pengguna?
7. **Data uji Kekeran:** ada salinan database/`desa/` situs Kekeran untuk uji, atau mulai dari instalasi bersih?

---

## 10. Rencana bertahap

- **M0, Rancangan:** jawab §9; finalkan mesin status, skema tabel, dan daftar perubahan inti (sekecil mungkin).
- **M1, Fondasi modul:** kerangka `Modules/SuratTte`, migrasi idempoten, menu & grup akses "Kepala Dusun", setelan aktif/nonaktif.
- **M2, Persetujuan kadus:** antrean kadus per dusun, setujui/tolak + alasan, notifikasi, gerbang antrean admin.
- **M3, Cetak tanpa nomor:** placeholder nomor, tanpa cek duplikat untuk jalur ini, status `SIAP_TTE`.
- **M4, Terima TTE:** tandai dikirim, unggah PDF ber-TTE, isi nomor (manual + bantu-isi), arsipkan, notifikasi warga.
- **M5, Arsip kadus & unduh warga:** halaman arsip per dusun; Layanan Mandiri menyajikan PDF ber-TTE.
- **M6, API mobile.**
- **M7, Pilot Kekeran:** uji end-to-end di salinan situs, perbaikan, catat di `SATIMA.md`.

---

## 11. Referensi cepat

- `SATIMA.md`: semua perubahan Satima & cara merawat fork (baca dulu).
- `app/Satima/`: titik pasang perubahan Satima (contoh provider & resolver `GerbangFitur`).
- `Modules/Kehadiran/`, `Modules/BukuTamu/`, `Modules/Anjungan/`: contoh modul (migrasi idempoten, seeder menu, provider).
- `donjo-app/controllers/Keluar.php` (verifikasi/tolak/TTE bawaan), `Surat.php` (cetak & penomoran),
  `Permohonan_surat_admin.php` (antrean admin), `fmandiri/Surat.php` (sisi warga).
- `app/Models/PermohonanSurat.php`, `LogSurat.php`, `Wilayah.php`, `Pamong.php`, `User.php`.
- `donjo-app/controllers/external_api/Tte.php`, `Surat_kecamatan.php`: TTE bawaan & pola kirim/unduh eksternal.
