#!/usr/bin/env python3
"""
Edisi Satima — modul Surat TTE. Uji alur surat STANDAR (desa tanpa verifikasi kepala dusun) dan pilihan alur sekali.

Alat pengembang, bukan bagian aplikasi. Jalankan di situs UJI baru yang alurnya BELUM dikunci: skrip membuat
permohonan dan surat sungguhan, lalu mengunci alur desa ke standar. Lingkungan sama dengan uji_ujung_ke_ujung.py
(SATIMA_URL, SATIMA_SQL, SATIMA_SANDI, SATIMA_PIN, SATIMA_NIK_WARGA); akun: admin (super admin), operator
(grup Operator), dan warga SATIMA_NIK_WARGA ber-PIN.
"""
import json
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from uji_ujung_ke_ujung import HARI, NIK_WARGA, PIN, PW, U, Api, Web, admin_cetak, form, langkah, q, temuan  # noqa: E402

MENU_KADUS = ['surat_tte', 'surat_tte_kadus', 'surat_tte_pengantar', 'surat_tte_arsip', 'surat_tte_format']
MENU_TETAP = ['surat_tte_notifikasi', 'surat_tte_daftar_wa', 'surat_tte_api', 'surat_tte_absen']
KHUSUS_KADUS = ['nomor_pengantar', 'tanggal_pengantar', 'dusun_lokasi_usaha']


def setelan(kunci):
    return q(f"select value from setting_aplikasi where `key`='{kunci}'")


def tautan(html, menu):
    return any(f'/{menu}{akhir}' in html for akhir in ('"', "'"))


def main():
    langkah('Situs uji belum terkunci dan beralur standar', setelan('satima_surat_tte_aktif') == '0' and setelan('satima_alur_surat_kunci') in ('', 'NULL'))
    adm = Web('admin').login('admin', PW)
    op = Web('operator').login('operator', PW)

    # ---------- Menu ----------
    beranda = adm.get('beranda')[1].decode()
    langkah('S1 menu alur kadus tersembunyi', not any(tautan(beranda, m) for m in MENU_KADUS), [m for m in MENU_KADUS if tautan(beranda, m)])
    langkah('S2 menu umum tetap tampil di Layanan Satima', all(tautan(beranda, m) for m in MENU_TETAP) and 'Layanan Satima' in beranda, [m for m in MENU_TETAP if not tautan(beranda, m)])
    for m in MENU_KADUS:
        k, i, lok = adm.get(m)
        langkah(f'S3 {m} lewat URL ditutup', k in (302, 403, 404), (k, lok))
        adm.ikuti(k, i, lok)  # habiskan pesan flash
    for m in MENU_TETAP:
        k, i, _ = adm.get(m)
        langkah(f'S4 {m} terbuka tanpa teks kepala dusun', k == 200 and 'kepala dusun' not in i.decode().split('content-wrapper')[-1].lower(), k)

    # ---------- Pilihan alur: penolakan ----------
    k, i, _ = adm.get('surat_master')
    langkah('S5 Pengaturan Surat memuat pengingat', k == 200 and 'belum dikunci' in i.decode())
    k, i, _ = adm.get('surat_master/pengaturan')
    h = i.decode()
    langkah('S6 tab Alur Surat memuat pilihan dan jendela konfirmasi', k == 200 and 'satima-modal-alur' in h and 'Dipakai sekarang' in h)
    op.post('surat_tte_alur/pilih', {'alur': 'kadus', 'paham': '1'})
    langkah('S7 operator tidak bisa memilih', setelan('satima_alur_surat_kunci') in ('', 'NULL') and setelan('satima_surat_tte_aktif') == '0')
    adm.post('surat_tte_alur/pilih', {'alur': 'kadus'})
    adm.post('surat_tte_alur/pilih', {'alur': 'lain', 'paham': '1'})
    langkah('S8 tanpa persetujuan / pilihan asing ditolak', setelan('satima_alur_surat_kunci') in ('', 'NULL') and setelan('satima_surat_tte_aktif') == '0')
    aksi, f = form(h, action_has='surat_master')
    sebelum = setelan('format_tanggal_surat')
    adm.post(aksi, [*f, ('satima_surat_tte_aktif', '1'), ('satima_alur_surat_kunci', '{"alur":"kadus"}')])
    langkah('S9 form pengaturan biasa tidak bisa mengubah alur', setelan('satima_alur_surat_kunci') in ('', 'NULL') and setelan('satima_surat_tte_aktif') == '0'
            and setelan('format_tanggal_surat') == sebelum, (aksi, len(f)))

    # ---------- API ----------
    k, d = Api().req('GET', 'info')
    langkah('S10 /info: surat_tte = false', k == 200 and d['data']['fitur']['surat_tte'] is False, d.get('data', {}).get('fitur'))
    w = Api().login_warga(NIK_WARGA, PIN)
    k, d = w.req('GET', 'warga/format')
    langkah('S11 format warga tanpa isian pengantar / dusun usaha', k == 200 and not any(x in json.dumps(d) for x in KHUSUS_KADUS))
    jumlah_tte = q('select count(*) from satima_surat_tte')
    k, d = w.req('POST', 'warga/permohonan', {'format_surat_id': 1, 'no_hp_aktif': '081234567890', 'keterangan': 'uji standar',
                                             'isian': {'nama_usaha': f'WARUNG STANDAR {U}', 'keperluan': 'Kredit usaha'}})
    pid = q('select max(id) from permohonan_surat')
    langkah('S12 warga ajukan lewat API: langsung antrean admin, tanpa kepala dusun',
            k == 201 and q(f'select status from permohonan_surat where id={pid}') == '1' and q('select count(*) from satima_surat_tte') == jumlah_tte, (k, d))
    j = op.dt('permohonan_surat_admin/datatables')
    langkah('S13 operator langsung melihat permohonan', any(str(r.get('id')) == pid for r in j['data']))
    k, d = w.req('GET', f'warga/permohonan/{pid}')
    langkah('S14 posisi di aplikasi tidak menyebut kepala dusun', k == 200 and 'dusun' not in json.dumps(d['data'].get('posisi')).lower(), d.get('data', {}).get('posisi'))

    # ---------- Admin cetak dengan nomor register desa ----------
    k, i, _ = admin_cetak(adm, pid, 'sistem-surat-keterangan-usaha', f'{int(U)}')
    log = q("select concat(id,'|',no_surat,'|',nama_surat) from log_surat order by id desc limit 1").split('|')
    langkah('S15 admin cetak: nomor dari register desa, PDF jadi', len(log) == 3 and log[1] == str(int(U)) and log[2].endswith('.pdf'), (k, log, i[:200]))
    k, d = w.req('GET', f'warga/permohonan/{pid}')
    langkah('S16 warga melihat perkembangan setelah dicetak', k == 200 and q(f'select status from permohonan_surat where id={pid}') != '1', d.get('data', {}).get('posisi'))
    k, d = w.req('GET', 'warga/surat')
    langkah('S17 arsip surat ber-TTE tertutup (aplikasi tidak memanggilnya bila surat_tte = false)', k == 503, k)

    # ---------- Web Layanan Mandiri ----------
    m = Web('warga-web').login_mandiri(NIK_WARGA, PIN)
    m.get('layanan-mandiri/surat/buat')
    k, i, _ = m.post('layanan-mandiri/surat/form', {'id_permohonan': '', 'id_surat': '17', 'keterangan': 'uji standar web', 'no_hp_aktif': '081234567890'})
    h = i.decode()
    langkah('S18 form web warga tanpa isian khusus kadus', k == 200 and not any(x in h for x in KHUSUS_KADUS))
    aksi, f = form(h, form_id='validasi')
    m.post(aksi, [(a, b) for a, b in f if a != 'keperluan'] + [('keperluan', f'Beasiswa {U}')])
    pid_b = q('select max(id) from permohonan_surat')
    langkah('S19 warga ajukan lewat web: langsung antrean admin', pid_b != pid and q(f'select status from permohonan_surat where id={pid_b}') == '1'
            and q('select count(*) from satima_surat_tte') == jumlah_tte, pid_b)
    k, i, _ = m.get('layanan-mandiri/permohonan-surat')
    langkah('S20 halaman permohonan warga tanpa langkah kepala dusun', k == 200 and 'kepala dusun' not in i.decode().lower())

    # ---------- Surat di kantor ----------
    pend = q(f"select id from tweb_penduduk where nik='{NIK_WARGA}'")
    k, i, _ = adm.post('surat/form/sistem-surat-keterangan-usaha', {'nik': pend})
    h = i.decode()
    langkah('S21 form surat di kantor tanpa isian pengantar', k == 200 and 'form' in h and not any(x in h for x in KHUSUS_KADUS))

    # ---------- Staf di aplikasi ----------
    s = Api()
    k, d = s.req('POST', 'auth/staf', {'username': 'operator', 'password': PW, 'perangkat': 'uji'})
    langkah('S22 operator tanpa jabatan perangkat boleh masuk aplikasi, tanpa peran perangkat', k == 201 and d['data']['peran'] == [], (k, d))
    s.token = d['data']['token']
    k, d = s.req('GET', 'auth/saya')
    k2, b = s.req('GET', 'staf/beranda')
    langkah('S22b profil memuat grup, beranda tanpa kehadiran', k == 200 and d['data']['grup'] and k2 == 200 and b['data']['kehadiran'] is None, (k, k2))
    k, _ = s.req('GET', 'staf/kehadiran/status')
    k2, _ = s.req('POST', 'staf/kehadiran/masuk', {'lat': -8.6, 'lng': 115.1, 'akurasi': 5})
    langkah('S22c absen tetap ditolak untuk akun bukan perangkat desa', k == 403 and k2 == 403, (k, k2))

    # ---------- Kunci ----------
    k, i, lok = adm.post('surat_tte_alur/pilih', {'alur': 'standar', 'paham': '1'})
    k, i = adm.ikuti(k, i, lok)
    kunci = json.loads(setelan('satima_alur_surat_kunci') or '{}')
    langkah('S23 super admin mengunci alur standar', kunci.get('alur') == 'standar' and str(HARI) in kunci.get('waktu', ''), kunci)
    adm.post('surat_tte_alur/pilih', {'alur': 'kadus', 'paham': '1'})
    langkah('S24 pilihan kedua ditolak', json.loads(setelan('satima_alur_surat_kunci')) == kunci and setelan('satima_surat_tte_aktif') == '0')
    h = adm.get('surat_master/pengaturan')[1].decode()
    langkah('S25 halaman menampilkan status terkunci tanpa tombol pilihan', 'Alur tidak bisa diubah lagi' in h and 'satima-modal-alur' not in h)
    langkah('S26 pengingat hilang setelah dikunci', 'belum dikunci' not in adm.get('surat_master')[1].decode())

    print('\n== Temuan galat/Deprecated di respons ==')
    for a, b in temuan:
        print('-', a, '::', b)
    print('Jumlah temuan:', len(temuan))
    sys.exit(1 if temuan else 0)


if __name__ == '__main__':
    main()
