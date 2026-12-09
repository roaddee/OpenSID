# Brief Implementasi — Alur Surat ber-TTE via e-Surat Kabupaten

**Proyek:** Satima Umum (kustomisasi OpenSID versi umum)
**Repo / Branch:** `roaddee/opensid` @ `satima-umum-kekeran`
**Basis kode:** OpenSID umum Rilis-v2709.0.0 + port Satima (Laravel 13 + `donjo-app/` CodeIgniter 3 legacy)
**Pilot:** Desa Kekeran
**Tanggal:** 2026-12-09
**Status:** Draf untuk direview sebelum eksekusi

> **Perlu revisi.** Brief ini ditulis saat basis masih OpenSID CI3 lama. Basis branch sekarang 2709 (lihat
> `SATIMA.md`): TTE kades sudah bawaan, ada `routes/api.php` (Sanctum), sistem `Modules/` untuk ekstensi, dan
> titik ekstensi `GerbangFitur`. Bagian yang dianggap "kustom besar" di bawah perlu dipetakan ulang ke fitur bawaan itu.

---

## 1. Latar Belakang & Tujuan

Warga mengajukan surat lewat web/mobile. Surat **tidak** bernomor di OpenSID; penomoran justru datang dari **aplikasi e-Surat kabupaten** setelah proses Tanda Tangan Elektronik (TTE). Alur ini membalik urutan normal OpenSID (yang memberi nomor saat finalisasi), dan menambah dua hal yang tidak ada di alur bawaan: **approval berjenjang oleh kepala dusun per wilayah**, dan **penerimaan dokumen ber-TTE + nomor dari sumber eksternal**.

Tujuan: menyediakan alur permohonan → persetujuan kadus → cetak tanpa nomor → TTE di e-Surat → arsip ber-TTE → unduh oleh warga, dengan kustomisasi yang **aman saat upgrade** OpenSID dan **reusable lintas instance** yang kita hosting.

## 2. Ruang Lingkup

**Termasuk (in scope):**
- Alur status permohonan baru (state machine) di modul permohonan surat.
- Tahap persetujuan/penolakan oleh kepala dusun, dengan pembatasan wilayah (dusun).
- Cetak PDF surat dengan nomor kosong (placeholder).
- Upload balik dokumen ber-TTE + pencatatan nomor surat dari e-Surat.
- Pengarsipan dokumen ber-TTE, dengan akses baca per wilayah untuk kadus.
- Endpoint API untuk status permohonan + unduh file ber-TTE (untuk mobile sendiri).

**Tidak termasuk (out of scope) — asumsi:**
- Integrasi API langsung ke e-Surat kabupaten (default: **manual** upload/download; lihat §7). Dibuka hanya jika kabupaten menyediakan API + izin.
- Pembangunan aplikasi mobile itu sendiri (brief ini hanya menyiapkan API-nya).
- Perubahan pada mesin template surat selain penanganan nomor kosong.

## 3. Alur Proses & State Machine

```
[warga: ajukan]
      │
      ▼
 DIAJUKAN ──(kadus tolak)──► DITOLAK ──► (warga diberi tahu)
      │
   (kadus setuju)
      ▼
 DISETUJUI_KADUS
      │
   (admin desa cetak PDF, nomor KOSONG)
      ▼
 SIAP_TTE  ──► (admin download PDF tanpa nomor)
      │
   (admin upload ke e-Surat kabupaten → TTE → terbit nomor)   ← di luar OpenSID
      ▼
 TERKIRIM_TTE
      │
   (admin upload balik PDF ber-TTE + input/parse nomor)
      ▼
 BER_TTE (punya nomor) ──► diarsipkan
      ▼
 DIARSIP ──► warga bisa unduh (web/mobile); kadus bisa baca arsip wilayahnya
```

State disimpan sebagai kolom status pada data permohonan. Setiap transisi mencatat aktor + timestamp untuk jejak audit.

## 4. Peran & Hak Akses

| Peran | Kemampuan |
|---|---|
| Warga | Ajukan surat, lihat status, unduh hasil ber-TTE (web/mobile) |
| Kepala Dusun | Setujui/tolak permohonan **hanya untuk wilayah (dusun) sendiri**; baca arsip surat **wilayahnya** |
| Admin/Operator Desa | Cetak PDF tanpa nomor, kelola proses TTE, upload balik + input nomor, arsipkan |

**Catatan penting:** di OpenSID bawaan, "kepala dusun" **bukan** peran login — ia hanya atribut data wilayah (`nama_kadus`/`nik_kadus`, lihat `donjo-app/models/Wilayah_model.php`). Jadi perlu dibuat **grup pengguna baru** dan **pemetaan akun login → wilayah (dusun)** yang jadi dasar scoping di langkah 2 dan 6.

## 5. Rincian Pekerjaan per Langkah

Klasifikasi: **[B]** bawaan/atur setting · **[M]** modifikasi ringan–sedang · **[K]** kustom besar · **[X]** di luar OpenSID.

### Langkah 1 — Nomor surat kosong dulu · **[M]**
- Tambah status "siap cetak tanpa nomor"; pastikan PDF bisa digenerate tanpa nomor (placeholder).
- Pisahkan penerbitan nomor dari proses cetak.
- File terdampak: `donjo-app/models/Penomoran_surat_model.php` (jangan paksa nomor otomatis di tahap ini), mesin cetak di `donjo-app/controllers/Surat.php` / `donjo-app/models/Surat_model.php`, template di `template-surat/` & `donjo-app/views/surat/`.

### Langkah 2 — Approval kepala dusun per wilayah · **[K]**
- Grup pengguna baru "Kepala Dusun" + pemetaan akun → dusun.
- Tahap approval tambahan **sebelum** operator desa.
- Scoping: permohonan difilter berdasarkan dusun pemohon (data wilayah penduduk sudah ada di `Penduduk_model`/`Wilayah_model`).
- File terdampak: `donjo-app/controllers/Permohonan_surat_admin.php`, `donjo-app/models/Permohonan_surat_model.php`, `donjo-app/controllers/First.php` (otorisasi/sesi), view daftar permohonan.

### Langkah 3 — Geser ke admin untuk cetak PDF (nomor kosong) · **[M]**
- Transisi `DISETUJUI_KADUS → SIAP_TTE`; tombol cetak/download di sisi admin.
- Bergantung pada Langkah 1.
- File terdampak: `donjo-app/controllers/Permohonan_surat_admin.php`, view admin permohonan.

### Langkah 4 — Upload ke e-Surat kabupaten untuk TTE · **[X]**
- **Default manual**: admin unduh dari OpenSID, upload ke e-Surat, TTE di sana, unduh hasil. OpenSID hanya mencatat status `TERKIRIM_TTE`.
- Nomor surat **terbit dari e-Surat**, bukan register desa → lihat Keputusan Terbuka §11.
- File terdampak di OpenSID: hanya pencatatan status (tombol "Tandai terkirim ke TTE").

### Langkah 5 — Upload balik PDF ber-TTE + baca nomor + arsip · **[M/K]**
- Tombol upload file ber-TTE pada detail permohonan (tambah kolom file + nomor + tanggal TTE).
- **Input nomor manual** sebagai jalur utama; **auto-parse** nomor dari PDF (regex atas text-layer) sebagai bantu-isi, dengan fallback manual jika PDF ter-flatten/scan (perlu OCR → jangan jadi andalan).
- Simpan ke arsip surat keluar (modul `donjo-app/controllers/Surat_keluar.php` / `donjo-app/models/Surat_keluar_model.php`). **Konfirmasi nama tabel arsip** sebelum mapping.
- File terdampak: `Permohonan_surat_admin.php`, `Surat_keluar_model.php`, view arsip.

### Langkah 6 — Arsip dibaca kadus per wilayah · **[K]**
- Menempel pada peran + scoping Langkah 2; filter arsip berdasarkan dusun pemohon.
- File terdampak: `Surat_keluar.php` + view arsip (tambah filter wilayah by peran).

### Langkah 7 — Unduh ber-TTE via web/mobile · **[M]**
- Web: tampilkan status + file di Layanan Mandiri (`donjo-app/controllers/Mandiri.php` / `Mandiri_web.php`, view `donjo-app/views/mandiri/`).
- Mobile sendiri: endpoint API (lihat §8), selaras dengan proyek API OpenSID yang sudah ada.

## 6. Model Data (tambahan)

Gunakan **prefix sendiri** (mis. `satima_`) untuk tabel/kolom baru agar aman saat merge upgrade.

- Perluas data permohonan surat dengan kolom: `status` (enum sesuai state machine), `disetujui_oleh`, `disetujui_pada`, `alasan_tolak`, `file_tte`, `nomor_tte`, `tanggal_tte`, `id_dusun` (snapshot wilayah pemohon).
  - *Catatan:* bila menambah kolom langsung ke `permohonan_surat` berisiko bentrok upgrade, pertimbangkan tabel pendamping `satima_permohonan_tte (id_permohonan, ...)`.
- `satima_user_wilayah (id_user, id_dusun)` — pemetaan akun kadus → wilayah.
- `satima_surat_log (id_permohonan, status_lama, status_baru, aktor, waktu)` — jejak audit transisi.

## 7. Integrasi TTE e-Surat Kabupaten

- **Jalur utama: manual.** Aplikasi e-Surat kabupaten (umumnya berbasis BSrE/Srikandi atau aplikasi lokal) lazimnya tertutup bagi pihak desa. OpenSID cukup menyimpan status + menerima dokumen balik.
- **Jalur opsional: API.** Hanya jika kabupaten menyediakan API + MoU. Kalau ada, bungkus sebagai adapter terpisah (satu modul) agar bisa diaktifkan per-desa tanpa menyentuh core.

## 8. API untuk Mobile (Langkah 7)

Minimal endpoint (ber-auth, scope per warga):
- `GET /api/permohonan` — daftar permohonan milik warga + status.
- `GET /api/permohonan/{id}` — detail + status + ketersediaan file.
- `GET /api/permohonan/{id}/file` — unduh PDF ber-TTE (hanya saat status `DIARSIP`/`BER_TTE`).

Auth berbasis akun Layanan Mandiri warga. Pertimbangkan menaruh API ini di layer API OpenSID yang sudah ada, bukan di core.

## 9. Pendekatan Teknis & Prinsip

- **Upgrade-safe:** tabel/kolom ber-prefix `satima_`, modul baru diisolasi, hindari mengedit core sedalam mungkin. Target: tetap bisa menarik rilis OpenSID upstream dengan konflik minimal (penting karena dikali banyak instance hosting).
- **State machine terpusat:** satu tempat yang mengatur transisi + otorisasi, bukan logika tersebar di banyak controller.
- **Jejak audit** di setiap transisi (siapa, kapan).
- **Degradasi aman:** auto-parse nomor boleh gagal → selalu ada input manual.

## 10. Risiko & Mitigasi

| Risiko | Mitigasi |
|---|---|
| Edit core bentrok saat upgrade OpenSID | Prefix `satima_`, tabel pendamping, modul terisolasi |
| e-Surat kabupaten tanpa API | Default alur manual; API sebagai adapter opsional |
| Auto-parse nomor dari PDF rapuh (scan/flatten) | Input manual sebagai jalur utama |
| Dobel penomoran (register desa vs nomor e-Surat) | Tetapkan satu sumber nomor yang sah (§11) |
| Scoping wilayah bocor (kadus lihat wilayah lain) | Uji otorisasi per-dusun di approval & arsip |

## 11. Keputusan Terbuka (perlu konfirmasi sebelum eksekusi)

1. **Penandatangan TTE siapa?** Surat keterangan desa lazimnya diteken **kepala desa**. "e-Surat kabupaten" di sini apakah berarti kades punya akun TTE/BSrE lewat platform kabupaten? Ini menentukan pemilik sertifikat & sumber nomor.
2. **Sumber nomor sah:** nomor dari e-Surat kabupaten atau tetap register nomor desa? Jangan sampai dobel.
3. **Nama tabel arsip surat keluar** (backing table modul `Surat_keluar`) untuk mapping Langkah 5.
4. **Tambah kolom ke `permohonan_surat`** vs **tabel pendamping** — konfirmasi preferensi upgrade.
5. **Lokasi API** (di core OpenSID atau layer API terpisah yang sudah ada).

## 12. Rencana Kerja Bertahap

1. **M0 — Fondasi:** grup "Kepala Dusun", pemetaan `satima_user_wilayah`, skema status + tabel audit.
2. **M1 — Approval kadus:** tahap persetujuan/penolakan + scoping wilayah (Langkah 2).
3. **M2 — Cetak tanpa nomor:** status `SIAP_TTE` + PDF placeholder nomor (Langkah 1 & 3).
4. **M3 — Terima TTE:** upload balik + input/parse nomor + arsip (Langkah 4 pencatatan, 5).
5. **M4 — Arsip per wilayah:** akses baca kadus (Langkah 6).
6. **M5 — API mobile:** endpoint status + unduh (Langkah 7).
7. **M6 — Uji pilot Kekeran** end-to-end + perbaikan.

---

*Brief ini adalah rencana, bukan implementasi. Mohon tutup Keputusan Terbuka (§11) lebih dulu karena memengaruhi model data dan alur.*
