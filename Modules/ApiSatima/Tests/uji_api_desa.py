#!/usr/bin/env python3
"""
Edisi Satima — modul API Satima. Uji cepat API di situs yang sudah terpasang (OpenSID Satima, umum, atau Premium).

Alat pengembang, bukan bagian aplikasi. Hanya lewat HTTP: tidak perlu akses basis data atau modul lain. Skrip membuat
satu permohonan surat lalu membatalkannya, jadi pakai situs demo atau akun warga uji.

  SATIMA_URL=https://desa.contoh.id SATIMA_NIK_WARGA=... SATIMA_PIN=... \
  SATIMA_STAF=operator SATIMA_SANDI=... python3 uji_api_desa.py

SATIMA_FORMAT (opsional) = id format surat yang diajukan; bawaannya format Layanan Mandiri pertama.
"""
import json
import os
import re
import sys
import urllib.error
import urllib.request

BASE = os.environ.get('SATIMA_URL', 'http://127.0.0.1:8000').rstrip('/') + '/api/satima/v1/'
MASALAH = re.compile(r'(Deprecated:|Warning:|Notice:|Fatal error|Uncaught|SQLSTATE|A PHP Error)')
gagal = []


def minta(metode, jalur, data=None, token=None):
    kepala = {'Accept': 'application/json', 'User-Agent': 'uji-api-desa'}
    if token:
        kepala['Authorization'] = 'Bearer ' + token
    badan = None
    if data is not None:
        badan = json.dumps(data).encode()
        kepala['Content-Type'] = 'application/json'
    permintaan = urllib.request.Request(BASE + jalur, data=badan, method=metode, headers=kepala)
    try:
        with urllib.request.urlopen(permintaan, timeout=60) as r:
            kode, isi = r.status, r.read().decode('utf-8', 'replace')
    except urllib.error.HTTPError as e:
        kode, isi = e.code, e.read().decode('utf-8', 'replace')
    if kode >= 500 and kode != 503 or MASALAH.search(isi):
        gagal.append(f'{metode} {jalur}: {isi[:300]}')
    try:
        return kode, json.loads(isi)
    except ValueError:
        return kode, {'bukan_json': isi[:200]}


def langkah(nama, benar, info=''):
    print(('OK   ' if benar else 'GAGAL'), nama, '' if benar else f'[{str(info)[:400]}]')
    if not benar:
        gagal.append(nama)


def baca(token, daftar):
    for jalur in daftar:
        kode, d = minta('GET', jalur, token=token)
        langkah(f'GET {jalur}', kode == 200 and 'data' in d, (kode, d))


def main():
    nik, pin = os.environ['SATIMA_NIK_WARGA'], os.environ['SATIMA_PIN']
    staf, sandi = os.environ['SATIMA_STAF'], os.environ['SATIMA_SANDI']

    # ---------- Tanpa login ----------
    kode, info = minta('GET', 'info')
    langkah('Info desa', kode == 200 and info['data']['server']['versi_api'], (kode, info))
    if kode != 200:
        sys.exit(1)
    tte = info['data']['fitur']['surat_tte']
    print(f"      {info['data']['desa']['nama']}, OpenSID {info['data']['server']['versi_opensid']}, alur e-Surat: {tte}")
    baca(None, ['artikel', 'artikel/kategori', 'agenda', 'galeri', 'perangkat', 'pembangunan', 'lapak/kategori', 'lapak/produk'])
    langkah('Tanpa token ditolak', minta('GET', 'warga/profil')[0] == 401)
    kode, d = minta('POST', 'auth/warga', {'nik': nik, 'pin': '000001' if pin != '000001' else '000002', 'perangkat': 'uji'})
    langkah('PIN salah ditolak', kode in (401, 422), (kode, d))

    # ---------- Warga ----------
    kode, d = minta('POST', 'auth/warga', {'nik': nik, 'pin': pin, 'perangkat': 'uji-api-desa'})
    langkah('Warga masuk', kode == 201, (kode, d))
    warga = d.get('data', {}).get('token')
    # 401 di sini, padahal masuk berhasil, berarti server web membuang header Authorization (lihat README).
    kode, d = minta('GET', 'auth/saya', token=warga)
    langkah('Token diterima server', kode == 200, (kode, d))
    baca(warga, ['warga/profil', 'warga/syarat', 'warga/dokumen', 'warga/bantuan', 'warga/pengaduan',
                 'warga/pesan', 'warga/kehadiran-perangkat', 'warga/lapak', 'warga/permohonan'])
    kode, d = minta('GET', 'warga/profil/biodata', token=warga)
    langkah('Salinan biodata (halaman cetak)', kode == 200 and '<!DOCTYPE' in d.get('bukan_json', ''), (kode, d))
    kode, d = minta('GET', 'warga/lapak/produk', token=warga)
    langkah('Produk lapak saya (403 bila belum pelapak)', kode in (200, 403), (kode, d))
    kode, d = minta('GET', 'warga/format', token=warga)
    langkah('Daftar surat yang bisa diajukan', kode == 200 and d['data'], (kode, d))
    pilihan = os.environ.get('SATIMA_FORMAT')
    f = next((x for x in d.get('data') or [] if not pilihan or str(x['id']) == pilihan), None)
    if f:
        contoh = {'date': '01-01-2020', 'time': '08:00', 'number': '1', 'email': 'uji@contoh.id'}
        isian = {i['kode']: (i.get('pilihan') or [contoh.get(i.get('tipe'), 'uji api')])[0] for i in f.get('isian') or []}
        kode, d = minta('POST', 'warga/permohonan', {'format_surat_id': f['id'], 'no_hp_aktif': '081234567890', 'keterangan': 'uji api', 'isian': isian}, warga)
        langkah(f"Ajukan surat {f['nama']}", kode == 201, (kode, d, isian))
        if kode == 201:
            nomor = d['data']['id']
            kode, d = minta('GET', f'warga/permohonan/{nomor}', token=warga)
            langkah('Rincian dan posisi permohonan', kode == 200 and d['data']['posisi']['label'], (kode, d))
            kode, d = minta('POST', f'warga/permohonan/{nomor}/batal', {}, warga)
            langkah('Permohonan dibatalkan', kode == 200, (kode, d))

    # ---------- Perangkat desa ----------
    kode, d = minta('POST', 'auth/staf', {'username': staf, 'password': sandi, 'perangkat': 'uji-api-desa'})
    langkah('Perangkat desa masuk', kode == 201, (kode, d))
    akun = d.get('data', {}).get('token')
    peran = d.get('data', {}).get('peran') or []
    baca(akun, ['auth/saya', 'staf/profil', 'staf/beranda'])
    if 'perangkat' in peran:
        baca(akun, ['staf/kehadiran/status', 'staf/kehadiran', 'staf/kehadiran/rekap', 'staf/kehadiran/laporan-warga'])
    kode, d = minta('GET', 'staf/profil', token=warga)
    langkah('Warga tidak bisa membuka halaman perangkat', kode == 403, (kode, d))
    if not tte:
        for jalur, token in (('warga/surat', warga), ('kadus/surat', akun), ('admin/surat', akun), ('arsip', akun)):
            kode, d = minta('GET', jalur, token=token)
            langkah(f'{jalur} nonaktif di alur standar', kode == 503, (kode, d))
    for nama, token in (('warga', warga), ('perangkat', akun)):
        minta('POST', 'auth/keluar', {}, token)
        langkah(f'Keluar {nama}: token tidak berlaku lagi', minta('GET', 'auth/saya', token=token)[0] == 401)

    print(f'\nMasalah: {len(gagal)}')
    for g in gagal:
        print('-', g)
    sys.exit(1 if gagal else 0)


if __name__ == '__main__':
    main()
