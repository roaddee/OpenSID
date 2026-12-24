# Modul API Satima

API `/api/satima/v1` untuk aplikasi Android **Pintu Desa** (warga dan perangkat desa). Modul ini hanya menambah berkas di
`Modules/ApiSatima`; tidak ada kode inti OpenSID yang perlu diubah.

## Kebutuhan

- OpenSID Umum 2709 ke atas (berbasis `laravel/framework` dengan Laravel Sanctum), PHP 8.4 ke atas.
- OpenSID 2607/2610 belum didukung: versi itu belum memuat router Laravel dan Sanctum.
- OpenSID Premium: belum diuji. Jalankan pemeriksaan di bawah dulu di salinan situs.

## Memasang

1. Salin folder ini menjadi `Modules/ApiSatima`.
2. Periksa kecocokan (tidak mengubah apa pun): `php artisan satima:pasang-api --periksa`
3. Pasang tabel, menu, dan setelan: `php artisan satima:pasang-api` (aman diulang, juga dipakai setelah memperbarui).
4. Buka `https://namadesa.id/api/satima/v1/info`; jawabannya harus JSON berisi nama desa.

Pilihan alamat `api.namadesa.id`: arahkan subdomain itu ke folder `public/` OpenSID yang sama, tanpa memasang aplikasi lain.

Push ke aplikasi memerlukan `desa/config/firebase-satima.json`; uji dengan `php artisan satima:uji-push`.

**Apache dengan PHP-CGI/FastCGI** membuang header `Authorization`, sehingga setelah masuk semua permintaan dijawab 401.
Bila terjadi, tambahkan di `public/.htaccess` tepat setelah `RewriteEngine On` (edisi Satima sudah memuatnya):

```apache
RewriteCond %{HTTP:Authorization} .
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
```

Uji cepat seluruh API di situs yang sudah terpasang (hanya HTTP, membuat lalu membatalkan satu permohonan surat):
`Tests/uji_api_desa.py`, cara pakainya ada di awal berkas.

## Alur surat tambahan

Tanpa modul lain, permohonan surat mengikuti alur standar OpenSID. Modul alur surat menyambung dengan mengimplementasikan
`Contracts/JembatanSurat` dan mendaftarkannya lewat `$app->extend(JembatanSurat::class, ...)`; contohnya
`Modules/SuratTte/Services/JembatanApi`.

Kontrak API: `Docs/openapi.yaml`.
