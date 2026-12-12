#!/usr/bin/env python3
"""
Edisi Satima — modul Surat TTE. Uji ujung-ke-ujung M7 (web + API, semua peran).

Alat pengembang, bukan bagian aplikasi. Menjalankan satu siklus lengkap per peran di situs UJI
(jangan di situs produksi: skrip membuat permohonan, surat, dan berkas arsip sungguhan):

  A. SKU lintas dusun: warga dusun KELOD mengajukan lewat API dengan lokasi usaha di KAJA -> kadus KAJA
     menyetujui (web) -> admin mencetak dengan nomor e-Surat (web) -> kades menandai & mengunggah PDF
     ber-TTE (API) -> arsip tampil bagi kadus KAJA (penentu), kadus KELOD (domisili), kades, admin ->
     warga mengunduh (web mandiri).
  B. Surat domisili lewat web mandiri -> kadus KELOD menolak (web) -> warga memperbaiki (API) -> kadus
     KELOD menyetujui (API) -> admin cetak, tandai, unggah (web) -> kadus KAJA tidak melihatnya.
  C. Jalur offline: admin membuat surat langsung dengan nomor pengantar kertas -> register kadus -> batal.
  D. Pemeriksaan lintas peran (403).
  E. Tahap 1 API Android: info desa, profil & salinan KK, penilaian, dokumen syarat (unggah, ajukan surat dengan
     dokumen, kadus melihat syarat), ganti PIN (bila SATIMA_NIK_GANTI_PIN diisi). Selama bagian E syarat_surat
     format 17 diubah menjadi KK + KTP, lalu dikosongkan lagi.
  F. Tahap 2 API Android: artikel, agenda, galeri, perangkat, pembangunan, lapak (tanpa login).
  G. Tahap 3 API Android: bantuan, pengaduan, pesan, lapor perangkat, lapak milik warga (data uji dibersihkan).
  H. Tahap 4 API Android: perangkat desa (profil, beranda, absen GPS masuk/keluar, riwayat, rekap, laporan warga,
     ganti sandi, akun perangkat tanpa akses surat). Sementara: koordinat kantor, jam kerja hari ini, satu
     pamong + akun uji; semuanya dikembalikan/dihapus di akhir.

Akun yang dipakai (sandi semua SATIMA_SANDI): admin, kadus_kaja (dusun KAJA), kadus_kelod (dusun KELOD),
kades (pamong Kepala Desa, akses Daftar + Arsip Surat TTE), dan warga SATIMA_NIK_WARGA (dusun KELOD,
akun Layanan Mandiri dengan PIN SATIMA_PIN). Format surat keterangan usaha (id 1, isian dusun lokasi usaha)
dan keterangan domisili (id 17) diaktifkan di menu Format Surat TTE.

Lingkungan:
  SATIMA_URL   alamat situs (bawaan http://127.0.0.1:8000)
  SATIMA_SQL   perintah klien MySQL untuk membaca hasil (bawaan: docker exec db mariadb -uroot -proot opensid)
  SATIMA_NIK_GANTI_PIN  (opsional) NIK akun Layanan Mandiri lain ber-PIN SATIMA_PIN untuk uji wajib ganti PIN
  SATIMA_FOLDER_DESA    (opsional) folder desa/ situs, untuk menguji unduh kartu bantuan

Keluaran: daftar langkah OK/GALAT dan semua respons yang memuat Deprecated/Warning/galat PHP.
"""
import json, os, re, shlex, subprocess, sys, time, datetime, http.cookiejar, urllib.request, urllib.parse, uuid
from html.parser import HTMLParser

BASE = os.environ.get('SATIMA_URL', 'http://127.0.0.1:8000').rstrip('/')
MASALAH = re.compile(r'(Deprecated|A PHP Error was encountered|Fatal error|Uncaught|Warning:|Notice:|Whoops|Undefined (array key|variable|property)|ErrorException|SQLSTATE)')
temuan = []


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k):
        return None


def periksa(label, body):
    if isinstance(body, bytes):
        try:
            body = body.decode('utf-8', 'replace')
        except Exception:
            return
    for m in MASALAH.finditer(body):
        s = body[max(0, m.start() - 150): m.end() + 250]
        temuan.append((label, re.sub(r'\s+', ' ', re.sub('<[^>]+>', ' ', s))))
        break


class Form(HTMLParser):
    def __init__(self, form_id=None, action_has=None):
        super().__init__()
        self.form_id, self.action_has = form_id, action_has
        self.inside = False
        self.action = None
        self.fields = []
        self.sel = None
        self.sel_val = None
        self.sel_first = None
        self.ta = None
        self.ta_buf = ''

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == 'form':
            ok = (self.form_id and a.get('id') == self.form_id) or (self.action_has and self.action_has in (a.get('action') or ''))
            if ok and self.action is None:
                self.inside, self.action = True, a.get('action')
            return
        if not self.inside:
            return
        if tag == 'input' and a.get('name'):
            t = (a.get('type') or 'text').lower()
            if t in ('checkbox', 'radio') and 'checked' not in a:
                return
            if t in ('submit', 'button', 'file'):
                return
            self.fields.append((a['name'], a.get('value') or ''))
        elif tag == 'select' and a.get('name'):
            self.sel, self.sel_val, self.sel_first = a['name'], None, None
        elif tag == 'option' and self.sel:
            v = a.get('value', '')
            if self.sel_first is None and v != '':
                self.sel_first = v
            if 'selected' in a:
                self.sel_val = v
        elif tag == 'textarea' and a.get('name'):
            self.ta, self.ta_buf = a['name'], ''

    def handle_endtag(self, tag):
        if tag == 'form' and self.inside:
            self.inside = False
        elif tag == 'select' and self.sel:
            self.fields.append((self.sel, self.sel_val if self.sel_val is not None else (self.sel_first or '')))
            self.sel = None
        elif tag == 'textarea' and self.ta:
            self.fields.append((self.ta, self.ta_buf))
            self.ta = None

    def handle_data(self, d):
        if self.ta:
            self.ta_buf += d

    def handle_entityref(self, name):
        if self.ta:
            import html
            self.ta_buf += html.unescape('&' + name + ';')

    def handle_charref(self, name):
        if self.ta:
            import html
            self.ta_buf += html.unescape('&#' + name + ';')


def form(html, form_id=None, action_has=None):
    f = Form(form_id, action_has)
    f.convert_charrefs = True
    f.feed(html)
    return f.action, f.fields


def multipart(fields, files):
    b = uuid.uuid4().hex
    out = b''
    for k, v in fields:
        out += f'--{b}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n'.encode() + str(v).encode() + b'\r\n'
    for k, (fn, data, ct) in files.items():
        out += f'--{b}\r\nContent-Disposition: form-data; name="{k}"; filename="{fn}"\r\nContent-Type: {ct}\r\n\r\n'.encode() + data + b'\r\n'
    out += f'--{b}--\r\n'.encode()
    return out, 'multipart/form-data; boundary=' + b


class Web:
    def __init__(self, nama):
        self.nama = nama
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect)

    def csrf(self):
        for c in self.jar:
            if c.name == 'sidcsrf':
                return c.value
        return ''

    def req(self, method, path, data=None, files=None, ajax=False):
        url = path if path.startswith('http') else BASE + '/index.php/' + path.lstrip('/')
        headers = {}
        body = None
        if ajax:
            headers['X-Requested-With'] = 'XMLHttpRequest'
        if method == 'POST':
            fields = list(data.items()) if isinstance(data, dict) else list(data or [])
            if not any(k == 'sidcsrf' for k, _ in fields):
                fields.append(('sidcsrf', self.csrf()))
            if files:
                body, ct = multipart(fields, files)
            else:
                body, ct = urllib.parse.urlencode(fields).encode(), 'application/x-www-form-urlencoded'
            headers['Content-Type'] = ct
        r = urllib.request.Request(url, data=body, method=method, headers=headers)
        try:
            resp = self.op.open(r, timeout=120)
            kode, isi, lok = resp.status, resp.read(), None
        except urllib.error.HTTPError as e:
            kode, isi, lok = e.code, e.read(), e.headers.get('Location')
        periksa(f'{self.nama} {method} {path}', isi)
        return kode, isi, lok

    def get(self, path, **k):
        return self.req('GET', path, **k)

    def post(self, path, data=None, **k):
        return self.req('POST', path, data, **k)

    def ikuti(self, kode, isi, lok):
        """Ikuti satu redirect (untuk membaca pesan flash)."""
        while lok:
            kode, isi, lok = self.get(lok)
        return kode, isi

    def pesan(self, html):
        if isinstance(html, bytes):
            html = html.decode('utf-8', 'replace')
        m = re.findall(r'class="alert[^"]*"[\s\S]{0,600}?</div>', html)
        return [re.sub(r'\s+', ' ', re.sub('<[^>]+>', ' ', x)).strip()[:300] for x in m[:2]]

    def login(self, user, pw):
        self.get('siteman')
        k, i, lok = self.post('siteman/auth', {'username': user, 'password': pw})
        assert lok and 'siteman' not in lok, f'login {user} gagal: {k} {lok}'
        self.get(lok)
        return self

    def login_mandiri(self, nik, pin):
        self.get('layanan-mandiri/masuk')
        k, i, lok = self.post('layanan-mandiri/cek', {'nik': nik, 'password': pin})
        assert lok and 'masuk' not in lok, f'login mandiri gagal: {k} {lok} {i[:300]}'
        self.get(lok)
        return self

    def dt(self, path, **extra):
        d = {'draw': 1, 'start': 0, 'length': 100}
        d.update(extra)
        k, i, _ = self.post(path, d, ajax=True)
        assert k == 200, f'{path} -> {k} {i[:300]}'
        return json.loads(i)


class Api:
    def __init__(self, token=None):
        self.token = token

    def req(self, method, path, data=None, files=None, raw=False):
        url = BASE + '/api/satima/v1/' + path.lstrip('/')
        headers = {'Accept': 'application/json'}
        if self.token:
            headers['Authorization'] = 'Bearer ' + self.token
        body = None
        if files:
            body, ct = multipart(list((data or {}).items()), files)
            headers['Content-Type'] = ct
        elif data is not None:
            body = json.dumps(data).encode()
            headers['Content-Type'] = 'application/json'
        r = urllib.request.Request(url, data=body, method=method, headers=headers)
        try:
            resp = urllib.request.urlopen(r, timeout=120)
            kode, isi = resp.status, resp.read()
        except urllib.error.HTTPError as e:
            kode, isi = e.code, e.read()
        periksa(f'API {method} {path}', isi if not isi.startswith(b'%PDF') else b'')
        if raw:
            return kode, isi
        try:
            return kode, json.loads(isi)
        except Exception:
            return kode, {'_mentah': isi[:300].decode('utf-8', 'replace')}

    def login_warga(self, nik, pin):
        k, d = self.req('POST', 'auth/warga', {'nik': nik, 'pin': pin, 'perangkat': 'uji-m7'})
        assert k in (200, 201), (k, d)
        self.token = d['data']['token']
        return self

    def login_staf(self, user, pw):
        k, d = self.req('POST', 'auth/staf', {'username': user, 'password': pw, 'perangkat': 'uji-m7'})
        assert k in (200, 201), (k, d)
        self.token = d['data']['token']
        return self


langkah_no = [0]


def langkah(teks, ok=True, info=''):
    langkah_no[0] += 1
    print(f"{'OK ' if ok else 'GAGAL'} {langkah_no[0]:02d}. {teks}" + (f'  [{info}]' if info else ''))
    if not ok:
        temuan.append(('langkah', teks + ' ' + str(info)))



PW = os.environ.get('SATIMA_SANDI', 'Rahasia123!')
PIN = os.environ.get('SATIMA_PIN', '123456')
NIK_WARGA = os.environ.get('SATIMA_NIK_WARGA', '5103020000000002')  # warga dusun B (domisili)
SQL = shlex.split(os.environ.get('SATIMA_SQL', 'docker exec db mariadb -uroot -proot opensid'))
HARI = datetime.date.today()
TGL = HARI.strftime('%d-%m-%Y')
U = str(int(time.time()))[-5:]


def q(sql):
    return subprocess.run(SQL + ['-N', '-e', sql], capture_output=True, text=True).stdout.strip()


def tte_baris(**w):
    kond = ' and '.join(f"{k}='{v}'" for k, v in w.items())
    return q(f"select id,tahap,dusun,nomor_pengantar,log_surat_id,ifnull(nomor,'') from satima_surat_tte where {kond} order by id desc limit 1").split('\t')


def pdf_tte(asli, nomor):
    tambahan = (b'\n% tanda tangan uji\n1000 0 obj << /Type /Sig /Filter /Adobe.PPKLite /SubFilter /ETSI.CAdES.detached '
                b'/ByteRange [0 100 200 300] >> endobj\n1001 0 obj << /S /URI /URI (https://tte.badungkab.go.id/verifikasi/' + U.encode() + b') >> endobj\n%%EOF\n')
    return asli + tambahan


def admin_cetak(adm, permohonan_id, url_surat, nomor, pengantar=None):
    """Admin: periksa permohonan -> pratinjau -> cetak PDF dengan nomor e-Surat."""
    if permohonan_id:
        k, i, _ = adm.get(f'permohonan_surat_admin/periksa/{permohonan_id}')
        assert k == 200, ('periksa', k)
        aksi, f = form(i.decode(), form_id='validasi')
    else:
        k, i, _ = adm.post(f'surat/form/{url_surat}', {'nik': pengantar['id_pend']})
        aksi, f = form(i.decode(), form_id='validasi')
    buang = ('nomor', 'search') + (('nomor_pengantar', 'tanggal_pengantar') if pengantar else ())
    f = [(a, b) for a, b in f if a not in buang]
    f.append(('nomor', nomor))
    if pengantar:
        if not permohonan_id:
            f = [(a, b) for a, b in f if a != 'nik'] + [('nik', pengantar['id_pend'])]
        f += [('nomor_pengantar', pengantar['nomor']), ('tanggal_pengantar', pengantar['tanggal'])]
        for kunci, nilai in pengantar.get('isian', {}).items():
            f = [(a, b) for a, b in f if a != kunci] + [(kunci, nilai)]
    f = [(a, b if not (a == 'pamong_id' and not b) else '1') for a, b in f]
    k, i, lok = adm.post(aksi, f)
    if lok:
        k, i = adm.ikuti(k, i, lok)
    h = i.decode()
    assert k == 200, ('pratinjau', k, adm.pesan(h))
    aksi2, f2 = form(h, form_id='validasi')
    aksi2 = BASE + '/index.php/surat/pdf'
    if not any(a == 'isi_surat' for a, _ in f2):
        open('/tmp/m7/pratinjau.html', 'w').write(h)
        raise AssertionError('form pdf tidak ada: ' + str(adm.pesan(h)))
    k, i, lok = adm.post(aksi2, f2, ajax=True)
    return k, i, lok


def main():
    # ---------- Persiapan sesi ----------
    adm = Web('admin').login('admin', PW)
    kaja = Web('kadus_kaja').login('kadus_kaja', PW)
    kelod = Web('kadus_kelod').login('kadus_kelod', PW)
    kades = Web('kades').login('kades', PW)
    langkah('Login web admin, 2 kadus, kades')

    # Halaman tiap peran tampil tanpa galat
    for s, halaman in [(adm, ['surat_tte', 'surat_tte_arsip', 'surat_tte_api', 'surat_tte_format', 'surat_tte_pengantar', 'permohonan_surat_admin', 'keluar']),
                       (kaja, ['surat_tte_kadus', 'surat_tte_pengantar', 'surat_tte_arsip']),
                       (kelod, ['surat_tte_kadus', 'surat_tte_arsip']),
                       (kades, ['surat_tte', 'surat_tte_arsip', 'keluar'])]:
        for h in halaman:
            k, i, lok = s.get(h)
            langkah(f'{s.nama} buka {h}', k == 200, k if k != 200 else '')

    # ---------- A. SKU lintas dusun: warga KELOD (API), lokasi usaha KAJA ----------
    w = Api().login_warga(NIK_WARGA, PIN)
    k, d = w.req('POST', 'warga/permohonan', {'format_surat_id': 1, 'no_hp_aktif': '081234567890', 'keterangan': 'uji M7 SKU',
                                             'isian': {'nama_usaha': f'WARUNG UJI {U}', 'keperluan': 'Pengajuan kredit usaha', 'dusun_lokasi_usaha': 'KAJA'}})
    langkah('A1 warga KELOD ajukan SKU (lokasi usaha KAJA) lewat API', k == 201, k if k != 201 else '')
    st = tte_baris(id=d['data']['surat_tte_id'])
    pid = q(f"select permohonan_id from satima_surat_tte where id={st[0]}")
    langkah('A2 tahap menunggu_kadus, dusun penentu KAJA', st[1] == 'menunggu_kadus' and st[2] == 'KAJA', st)

    j = kelod.dt('surat_tte_kadus/datatables')
    langkah('A3 kadus KELOD tidak melihat SKU di antreannya', all(str(r.get('id')) != st[0] for r in j['data']) and f'WARUNG UJI {U}' not in json.dumps(j))
    k, i, _ = kelod.get(f'surat_tte_kadus/detail/{st[0]}')
    langkah('A4 kadus KELOD buka detail lewat URL -> ditolak', k in (302, 403, 404), k)
    j = kaja.dt('surat_tte_kadus/datatables')
    langkah('A5 kadus KAJA melihat SKU di antrean', st[0] in json.dumps(j) or str(pid) in json.dumps(j))
    k, i, _ = kaja.get(f'surat_tte_kadus/detail/{st[0]}')
    langkah('A6 kadus KAJA buka detail', k == 200 and f'WARUNG UJI {U}' in i.decode(), k)
    np_a = f'145/KJ/XII/{U}'
    k, i, lok = kaja.post(f'surat_tte_kadus/setujui/{st[0]}', {'nomor_pengantar': np_a, 'tanggal_pengantar': TGL})
    k, i = kaja.ikuti(k, i, lok)
    st = tte_baris(permohonan_id=pid)
    langkah('A7 kadus KAJA setujui + nomor pengantar (web)', st[1] == 'antrean_admin' and st[3] == np_a, st)

    k, d = w.req('GET', f'warga/permohonan/{pid}')
    langkah('A8 warga lihat posisi: diperiksa admin', k == 200 and 'admin' in json.dumps(d, ensure_ascii=False).lower(), d.get('data', {}).get('posisi'))

    j = adm.dt('permohonan_surat_admin/datatables')
    langkah('A9 admin lihat permohonan di antrean bawaan', any(str(r.get('id')) == str(pid) for r in j['data']))
    nomor_a = f'400.12.3.2/{U}/DESA_KEKERAN'
    k, i, lok = admin_cetak(adm, pid, 'sistem-surat-keterangan-usaha', nomor_a)
    st = tte_baris(permohonan_id=pid)
    langkah('A10 admin cetak PDF dengan nomor e-Surat', st[1] == 'siap_tte' and st[5] == nomor_a, (k, st, i[:200]))
    lsid = st[4]
    berkas = q(f'select nama_surat from log_surat where id={lsid}')
    langkah('A11 log_surat: no_surat register kosong, berkas PDF ada', q(f'select no_surat from log_surat where id={lsid}') in ('', 'NULL') and berkas.endswith('.pdf'), berkas)

    # Kades (Perbekel) lewat API: daftar, unduh asli, tandai, unggah TTE
    kd = Api().login_staf('kades', PW)
    k, d = kd.req('GET', 'auth/saya')
    langkah('A12 kades login API, peran admin+arsip', k == 200 and 'admin' in d['data'].get('peran', []), d.get('data', {}).get('peran'))
    k, asli = kd.req('GET', f'admin/surat/{st[0]}/unduh', raw=True)
    langkah('A13 kades unduh PDF asli', k == 200 and asli[:5] == b'%PDF-', k)
    k, d = kd.req('POST', f'admin/surat/{st[0]}/tandai-dikirim')
    langkah('A14 kades tandai dikirim ke e-Surat', k == 200, (k, d))
    k, d = kd.req('POST', f'admin/surat/{st[0]}/unggah-tte', {'tanggal_tte': HARI.isoformat()}, files={'berkas': ('sku_bertte.pdf', pdf_tte(asli, nomor_a), 'application/pdf')})
    st = tte_baris(permohonan_id=pid)
    langkah('A15 kades unggah PDF ber-TTE', k == 200 and st[1] == 'ber_tte', (k, d, st))
    langkah('A16 log_surat.tte=1 dan nama_surat -> _bertte', q(f'select concat(tte,"|",nama_surat) from log_surat where id={lsid}').startswith('1|') and '_bertte' in q(f'select nama_surat from log_surat where id={lsid}'))

    # Arsip: KAJA (penentu) & KELOD (domisili) melihat; unduh
    for s, nama in [(kaja, 'KAJA penentu'), (kelod, 'KELOD domisili'), (kades, 'kades'), (adm, 'admin')]:
        j = s.dt('surat_tte_arsip/datatables', cari=np_a) if False else s.dt('surat_tte_arsip/datatables')
        ada = nomor_a in json.dumps(j)
        k, i, _ = s.get(f'surat_tte_arsip/unduh/{st[0]}')
        langkah(f'A17 arsip {nama}: tampil & unduh', ada and k == 200 and i[:5] == b'%PDF-', (ada, k))
    j = kaja.dt('surat_tte_arsip/datatables', **{'search[value]': np_a})
    langkah('A18 arsip dicari dengan nomor pengantar', nomor_a in json.dumps(j))

    k, d = w.req('GET', 'warga/surat')
    langkah('A19 warga lihat surat ber-TTE di API', k == 200 and nomor_a in json.dumps(d), k)
    m = Web('warga-web').login_mandiri(NIK_WARGA, PIN)
    k, i, _ = m.get('layanan-mandiri/permohonan-surat')
    langkah('A20 layanan mandiri: halaman permohonan tampil', k == 200)
    k, i, _ = m.get(f'layanan-mandiri/surat/cetak/{lsid}')
    langkah('A21 warga unduh PDF ber-TTE (web mandiri)', k == 200 and i[:5] == b'%PDF-' and b'/ByteRange' in i, k)
    st = tte_baris(permohonan_id=pid)
    langkah('A22 tahap diambil, permohonan Sudah Diambil', st[1] == 'diambil' and q(f'select status from permohonan_surat where id={pid}') == '4', st)

    # ---------- B. Surat domisili lewat web mandiri, kadus KELOD tolak lalu setujui ----------
    m.get('layanan-mandiri/surat/buat')
    k, i, _ = m.post('layanan-mandiri/surat/form', {'id_permohonan': '', 'id_surat': '17', 'keterangan': 'uji M7 domisili', 'no_hp_aktif': '081234567890'})
    aksi, f = form(i.decode(), form_id='validasi')
    f = [(a, b) for a, b in f if a != 'keperluan'] + [('keperluan', f'Syarat beasiswa {U}')]
    k, i, lok = m.post(aksi, f)
    pid_b = q("select max(id) from permohonan_surat where id_pemohon=202")
    st = tte_baris(permohonan_id=pid_b)
    langkah('B1 warga KELOD ajukan surat domisili lewat web mandiri', st[1] == 'menunggu_kadus' and st[2] == 'KELOD', (k, lok, st))
    j = adm.dt('permohonan_surat_admin/datatables')
    langkah('B2 admin belum melihat permohonan (masih di kadus)', all(str(r.get('id')) != pid_b for r in j['data']))
    k, i, _ = adm.get(f'permohonan_surat_admin/periksa/{pid_b}')
    langkah('B3 admin buka periksa lewat URL -> tidak bisa', k != 200 or 'validasi' not in i.decode(), k)
    k, i, lok = kelod.post(f'surat_tte_kadus/tolak/{st[0]}', {'alasan': 'Lampirkan keterangan tinggal dari kelian banjar'})
    st = tte_baris(permohonan_id=pid_b)
    langkah('B4 kadus KELOD tolak (web)', st[1] == 'ditolak_kadus' and q(f'select status from permohonan_surat where id={pid_b}') == '0', st)
    k, i, _ = m.post('layanan-mandiri/permohonan-surat', {'draw': 1, 'start': 0, 'length': 50}, ajax=True)
    langkah('B5 warga melihat status Lengkapi Surat', 'Lengkapi' in i.decode())
    k, d = w.req('PUT', f'warga/permohonan/{pid_b}', {'isian': {'keperluan': f'Syarat beasiswa {U} (sudah dilengkapi)'}})
    st = tte_baris(permohonan_id=pid_b)
    langkah('B6 warga perbaiki & ajukan ulang (API)', k == 200 and st[1] == 'menunggu_kadus', (k, d, st))
    kl = Api().login_staf('kadus_kelod', PW)
    k, d = kl.req('POST', f'kadus/antrean/{st[0]}/setujui', {'nomor_pengantar': f'77/KL/XII/{U}', 'tanggal_pengantar': HARI.isoformat()})
    st = tte_baris(permohonan_id=pid_b)
    langkah('B7 kadus KELOD setujui lewat API', k == 200 and st[1] == 'antrean_admin', (k, d, st))
    nomor_b = f'400.12.3.2/{int(U) + 1}/DESA_KEKERAN'
    k, i, lok = admin_cetak(adm, pid_b, 'sistem-surat-keterangan-domisili', nomor_b)
    st = tte_baris(permohonan_id=pid_b)
    langkah('B8 admin cetak dengan nomor e-Surat', st[1] == 'siap_tte', (k, st))
    k, i, lok = adm.post(f'surat_tte/tandai/{st[0]}', {})
    k, asli, _ = adm.get(f'surat_tte/unduh/{st[0]}')
    k2, i, lok = adm.post(f'surat_tte/unggah/{st[0]}', {'tanggal_tte': HARI.isoformat()}, files={'berkas': ('dom_bertte.pdf', pdf_tte(asli, nomor_b), 'application/pdf')})
    k2, i = adm.ikuti(k2, i, lok)
    st = tte_baris(permohonan_id=pid_b)
    langkah('B9 admin tandai + unggah TTE lewat web', st[1] == 'ber_tte', (st, adm.pesan(i)))
    j = kaja.dt('surat_tte_arsip/datatables')
    langkah('B10 arsip kadus KAJA tidak melihat surat domisili warga KELOD', nomor_b not in json.dumps(j))
    k, i, _ = kaja.get(f'surat_tte_arsip/unduh/{st[0]}')
    langkah('B11 kadus KAJA unduh lewat URL -> 404', k == 404, k)
    k, i = w.req('GET', f'warga/surat/{st[0]}/unduh', raw=True)
    langkah('B12 warga unduh lewat API', k == 200 and i[:5] == b'%PDF-', k)

    # ---------- C. Jalur offline: warga KAJA datang ke kantor ----------
    k, i, lok = admin_cetak(adm, None, 'sistem-surat-keterangan-domisili', f'400.12.3.2/{int(U) + 2}/DESA_KEKERAN',
                            pengantar={'id_pend': '201', 'nomor': f'12/KJ/{U}', 'tanggal': TGL, 'isian': {'keperluan': 'Offline M7'}})
    st = tte_baris(jalur='offline', id_pend=201)
    langkah('C1 admin buat surat offline + nomor pengantar kertas', st[1] == 'siap_tte' and st[3] == f'12/KJ/{U}', (k, st, i[:300]))
    j = kaja.dt('surat_tte_pengantar/datatables')
    langkah('C2 register pengantar kadus KAJA memuat nomor pengantar offline', f'12/KJ/{U}' in json.dumps(j))
    ad = Api().login_staf('admin', PW)
    k, d = ad.req('POST', f'admin/surat/{st[0]}/batal-cetak', {'alasan': 'Salah ketik nama (uji M7)'})
    st = tte_baris(jalur='offline', id_pend=201)
    langkah('C3 admin batal cetak (API)', k == 200 and st[1] == 'dibatalkan', (k, d, st))

    # ---------- D. Lintas peran & keamanan singkat ----------
    k, d = w.req('GET', 'kadus/antrean')
    langkah('D1 token warga ke API kadus -> 403', k == 403, k)
    k, d = kl.req('GET', 'admin/surat')
    langkah('D2 token kadus ke API admin -> 403', k == 403, k)
    for a in (w, kd, kl, ad):
        a.req('POST', 'auth/keluar')
    langkah('D3 semua token uji dicabut (keluar)')

    tahap1()
    tahap2()
    tahap3()
    tahap4()


HARI_ID = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu']


def tahap4():
    """H. Tahap 4: perangkat desa (profil, beranda, absen GPS + selfie, riwayat, rekap, laporan warga, ganti sandi)."""
    folder = os.environ.get('SATIMA_FOLDER_DESA')
    kd = Api().login_staf('kades', PW)
    k, d = kd.req('GET', 'staf/profil')
    p = d.get('data', {})
    langkah('H1 kades: profil + data pamong, peran perangkat', k == 200 and p.get('pamong') and 'perangkat' in p.get('peran', []), (k, p.get('peran')))
    pamong = p['pamong']['id']

    # Lingkungan sementara: koordinat kantor + jam kerja hari ini terbuka lebar
    lama_kantor = q("select concat(ifnull(lat,''),'|',ifnull(lng,'')) from config where id=1")
    q("update config set lat='-8.6170000', lng='115.1650000' where id=1")
    k, d = kd.req('GET', 'staf/kehadiran/status')
    tanggal = d.get('data', {}).get('tanggal') or str(HARI)
    hari = HARI_ID[datetime.date.fromisoformat(tanggal).weekday()]
    lama_jam = q(f"select concat(jam_masuk,'|',jam_keluar,'|',status) from kehadiran_jam_kerja where nama_hari='{hari}'")
    q(f"update kehadiran_jam_kerja set jam_masuk='00:15:00', jam_keluar='23:40:00', status=1 where nama_hari='{hari}'")
    libur = q(f"select count(*) from kehadiran_hari_libur where tanggal='{tanggal}'") != '0'
    maks_id = q('select ifnull(max(id),0) from kehadiran_perangkat_desa')
    alasan_baru = q("select count(*) from kehadiran_alasan_keluar where lower(alasan)='dinas luar'") == '0'
    if alasan_baru:
        q("insert into kehadiran_alasan_keluar (config_id,alasan) values (1,'Dinas Luar')")
    q(f"update kehadiran_perangkat_desa set jam_keluar=jam_masuk, status_kehadiran='tidak berada di kantor' where pamong_id={pamong} and tanggal='{tanggal}' and jam_keluar is null")

    try:
        k, d = kd.req('GET', 'staf/kehadiran/status')
        st = d.get('data', {})
        langkah('H2 status absen: kantor, radius, alasan keluar', k == 200 and st.get('kantor') and st.get('radius_meter') and 'dinas luar' in st.get('alasan_keluar', []), (k, st.get('pesan')))
        jauh = {'lat': -8.6200, 'lng': 115.1650, 'akurasi': 10}
        dekat = {'lat': -8.61705, 'lng': 115.16505, 'akurasi': 8, 'keaktifan_lolos': 1, 'keaktifan_langkah': 'senyum,kanan', 'keaktifan_durasi_ms': 3500}
        wajib = bool(st.get('wajib_selfie'))
        jpg = (b'\xff\xd8\xff\xe0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xff\xdb\x00C\x00' + bytes([8] * 64) +
               b'\xff\xc0\x00\x0b\x08\x00\x01\x00\x01\x01\x01\x11\x00\xff\xc4\x00\x14\x00\x01' + bytes(15) + b'\x03\xff\xc4\x00\x14\x10\x01' + bytes(16) +
               b'\xff\xda\x00\x08\x01\x01\x00\x00?\x00\x37\xff\xd9')
        selfie = {'foto': ('selfie.jpg', jpg, 'image/jpeg')}
        k, d = kd.req('POST', 'staf/kehadiran/masuk', dict(dekat, **jauh), files=selfie)
        langkah('H3 absen di luar radius kantor ditolak', k == 422 and d.get('jarak', 0) > d.get('radius', 0), (k, d.get('message')))
        k, d = kd.req('POST', 'staf/kehadiran/masuk', dict(dekat, akurasi=500), files=selfie)
        langkah('H4 akurasi GPS buruk ditolak', k == 422 and 'akurat' in d.get('message', ''), k)
        k, _ = kd.req('POST', 'staf/kehadiran/keluar', dekat, files=selfie)
        langkah('H5 absen keluar sebelum masuk -> 409', k == 409, k)
        if wajib:
            k, d = kd.req('POST', 'staf/kehadiran/masuk', {'lat': -8.61705, 'lng': 115.16505, 'akurasi': 8})
            k2, d2 = kd.req('POST', 'staf/kehadiran/masuk', dict(dekat, keaktifan_lolos=0), files=selfie)
            langkah('H5b selfie wajib: tanpa foto / cek keaktifan gagal ditolak', k == 422 and 'foto' in d.get('errors', {}) and k2 == 422 and 'keaktifan_lolos' in d2.get('errors', {}), (k, k2))
        if libur:
            langkah('H6 hari ini hari libur terdaftar: absen masuk dilewati', st.get('bisa_masuk') is False, st.get('pesan'))
        else:
            k, d = kd.req('POST', 'staf/kehadiran/masuk', dekat, files=selfie)
            langkah('H6 absen masuk dalam radius (+ selfie)', k == 201 and d['data']['bisa_keluar'] and d['data']['sedang_hadir'], (k, d.get('message')))
            lok = q(f"select jenis, round(jarak) from satima_kehadiran_lokasi where pamong_id={pamong} order by id desc limit 1")
            langkah('H7 lokasi GPS absen tersimpan', lok.startswith('masuk'), lok)
            k, _ = kd.req('POST', 'staf/kehadiran/masuk', dekat, files=selfie)
            langkah('H8 absen masuk dua kali -> 409', k == 409, k)

            w = Api().login_warga(NIK_WARGA, PIN)
            q(f"delete from kehadiran_pengaduan where id_pamong={pamong} and id_penduduk=(select id from tweb_penduduk where nik='{NIK_WARGA}') and date(waktu)='{tanggal}'")
            k1, _ = w.req('POST', f'warga/kehadiran-perangkat/{pamong}/lapor', {'keterangan': f'Uji tahap 4 {U}'})
            k, d = kd.req('GET', 'staf/kehadiran/laporan-warga')
            langkah('H9 perangkat melihat laporan warga tentang dirinya', k1 == 201 and any(f'{U}' in (i.get('keterangan') or '') for i in d.get('data', {}).get('item', [])), (k1, k))
            q(f"delete from kehadiran_pengaduan where keterangan='Uji tahap 4 {U}'")
            w.req('POST', 'auth/keluar')

            k, _ = kd.req('POST', 'staf/kehadiran/keluar', dict(dekat, alasan='liburan'), files=selfie)
            langkah('H10 alasan keluar tidak dikenal ditolak', k == 422, k)
            k, d = kd.req('POST', 'staf/kehadiran/keluar', dict(dekat, alasan='Dinas Luar'), files=selfie)
            langkah('H11 absen keluar (dinas luar)', k == 200 and d['data']['bisa_keluar'] is False and d['data']['catatan'][-1]['status'] == 'dinas luar', (k, d.get('message')))
            k, d = kd.req('GET', 'staf/kehadiran')
            hari_ini = next((h for h in d.get('data', {}).get('hari', []) if h['tanggal'] == tanggal), {})
            langkah('H12 riwayat bulan ini: catatan hari ini lewat aplikasi', k == 200 and any(c['lewat_aplikasi'] for c in hari_ini.get('catatan', [])), k)
            url = next((c['foto_masuk'] for c in hari_ini.get('catatan', []) if c.get('foto_masuk')), None)
            if url:
                k, i = kd.req('GET', url.split('/api/satima/v1/', 1)[1], raw=True)
                langkah('H12b foto selfie absen bisa diambil dengan token', k == 200 and len(i) > 10, k)
                web = Web('admin').login('admin', PW)
                j = web.dt('surat_tte_absen/datatables', tanggal=tanggal)
                langkah('H12c menu Absen Aplikasi menampilkan selfie & cek keaktifan', 'surat_tte_absen/foto/' in json.dumps(j) and 'Lolos' in json.dumps(j), j.get('recordsTotal'))
            k, d = kd.req('GET', 'staf/kehadiran/rekap')
            r = d.get('data', {})
            langkah('H13 rekap bulanan menghitung dinas luar', k == 200 and r.get('dinas_luar', 0) >= 1 and r.get('hari_kerja', 0) >= r.get('hari_kerja_berjalan', 0), (k, r.get('dinas_luar')))
        k, _ = kd.req('GET', 'staf/kehadiran/rekap?bulan=2026-13')
        langkah('H14 bulan tidak valid -> 422', k == 422, k)
        k, d = kd.req('GET', 'staf/beranda')
        b = d.get('data', {})
        langkah('H15 beranda kades: kehadiran + jumlah surat admin', k == 200 and b.get('kehadiran') and 'antrean_admin' in (b.get('surat') or {}), (k, b.get('surat')))

        kl = Api().login_staf('kadus_kelod', PW)
        k, _ = kl.req('GET', 'staf/kehadiran/status')
        k2, d = kl.req('GET', 'staf/beranda')
        langkah('H16 akun tanpa pamong: absen 403, beranda tetap jalan', k == 403 and k2 == 200 and d['data']['kehadiran'] is None and 'antrean_kadus' in d['data']['surat'], (k, k2))
        kl.req('POST', 'auth/keluar')

        # Akun perangkat tanpa akses Surat TTE (grup Kontributor) tetap bisa masuk untuk absen
        hash_pw = q("select password from user where username='kades'")
        jab = q('select id from ref_jabatan where id not in (1,2) limit 1') or q('select max(id) from ref_jabatan')
        id_pend = q(f"select id from tweb_penduduk where nik='{NIK_WARGA}'")
        q(f"insert into tweb_desa_pamong (config_id,pamong_status,kehadiran,id_pend,jabatan_id,pamong_tgl_terdaftar,urut) values (1,'1',1,{id_pend},{jab},curdate(),99)")
        pid = q(f'select max(pamong_id) from tweb_desa_pamong where id_pend={id_pend}')
        q(f"insert into user (config_id,username,password,id_grup,pamong_id,nama,active,batasi_wilayah,id_telegram,session) values (1,'uji_perangkat_{U}','{hash_pw}',4,{pid},'Uji Perangkat',1,0,0,'')")
        pr = Api()
        k, d = pr.req('POST', 'auth/staf', {'username': f'uji_perangkat_{U}', 'password': PW, 'perangkat': 'uji'})
        pr.token = d.get('data', {}).get('token')
        langkah('H17 perangkat tanpa akses surat bisa masuk (peran perangkat saja)', k == 201 and d['data'].get('peran') == ['perangkat'], (k, d.get('data', {}).get('peran')))
        k, _ = pr.req('GET', 'staf/kehadiran/status')
        k2, _ = pr.req('GET', 'admin/surat')
        langkah('H18 ...boleh lihat status absen, tetap 403 ke surat admin', k == 200 and k2 in (403, 503), (k, k2))

        # Ganti sandi
        k, d = pr.req('POST', 'staf/sandi', {'sandi_lama': PW, 'sandi_baru': 'lemah', 'sandi_baru_konfirmasi': 'lemah'})
        langkah('H19 sandi baru lemah ditolak', k == 422, k)
        k, d = pr.req('POST', 'staf/sandi', {'sandi_lama': 'Salah123!', 'sandi_baru': 'Baru#2026x', 'sandi_baru_konfirmasi': 'Baru#2026x'})
        langkah('H20 sandi lama salah ditolak', k == 422, k)
        k, d = pr.req('POST', 'staf/sandi', {'sandi_lama': PW, 'sandi_baru': 'Baru#2026x', 'sandi_baru_konfirmasi': 'Baru#2026x'})
        baru = Api(d.get('data', {}).get('token'))
        k2, _ = pr.req('GET', 'staf/profil')
        k3, _ = baru.req('GET', 'staf/profil')
        k4, _ = Api().req('POST', 'auth/staf', {'username': f'uji_perangkat_{U}', 'password': 'Baru#2026x', 'perangkat': 'uji'})
        langkah('H21 ganti sandi: token lama dicabut, token baru & sandi baru berlaku', k == 201 and k2 == 401 and k3 == 200 and k4 == 201, (k, k2, k3, k4))
        uid = q(f"select id from user where username='uji_perangkat_{U}'")
        q(f"delete from personal_access_tokens where tokenable_id={uid} and tokenable_type like '%ApiStaf'")
        q(f'delete from password_histories where authenticatable_id={uid}')
        q(f'delete from user where id={uid}')
        q(f'delete from tweb_desa_pamong where pamong_id={pid}')
    finally:
        if folder:
            for f in q(f"select ifnull(foto,'') from satima_kehadiran_lokasi where kehadiran_id>{maks_id}").split():
                try:
                    os.remove(os.path.join(folder, '..', 'storage', 'app', 'satima', 'selfie', f))
                except OSError:
                    pass
        q(f"delete from satima_kehadiran_lokasi where kehadiran_id in (select id from kehadiran_perangkat_desa where id>{maks_id})")
        q(f'delete from kehadiran_perangkat_desa where id>{maks_id}')
        if lama_jam:
            jm, jk, stj = lama_jam.split('|')
            q(f"update kehadiran_jam_kerja set jam_masuk='{jm}', jam_keluar='{jk}', status={stj} where nama_hari='{hari}'")
        lat, lng = (lama_kantor.split('|') + [''])[:2]
        q(f"update config set lat={repr(lat) if lat else 'NULL'}, lng={repr(lng) if lng else 'NULL'} where id=1")
        if alasan_baru:
            q("delete from kehadiran_alasan_keluar where alasan='Dinas Luar'")
        kd.req('POST', 'auth/keluar')
    langkah('H22 data uji tahap 4 dikembalikan (koordinat, jam kerja, absen, akun uji)')


def tahap3():
    """G. Tahap 3: layanan warga (bantuan, pengaduan, pesan, laporan kehadiran perangkat, lapak milik warga)."""
    w = Api().login_warga(NIK_WARGA, PIN)
    id_pend, no_kk = q(f"select p.id, ifnull(k.no_kk,'') from tweb_penduduk p left join tweb_keluarga k on k.id=p.id_kk where p.nik='{NIK_WARGA}'").split('\t')
    nik_lain = q(f"select nik from tweb_penduduk where nik<>'{NIK_WARGA}' and id_kk<>(select id_kk from tweb_penduduk where nik='{NIK_WARGA}') and length(nik)=16 limit 1")

    # Bantuan: program perorangan (punya kartu), keluarga, dan milik orang lain
    kartu = f'kartu_uji_{U}.pdf'
    q(f"insert into program (config_id,nama,slug,sasaran,ndesc,sdate,edate,publikasi,asaldana) values "
      f"(1,'Uji BLT {U}','uji-blt-{U}',1,'uji',curdate()-interval 1 day,curdate()+interval 30 day,1,'Dana Desa'),"
      f"(1,'Uji PKH {U}','uji-pkh-{U}',2,'uji','2025-01-01','2025-12-31',1,'APBN'),"
      f"(1,'Uji Lain {U}','uji-lain-{U}',1,'uji','2025-01-01','2030-12-31',1,'APBD')")
    prog = dict(r.split('\t')[::-1] for r in q(f"select id, slug from program where slug like 'uji-%-{U}'").splitlines())
    q(f"insert into program_peserta (config_id,peserta,program_id,no_id_kartu,kartu_nik,kartu_nama,kartu_tempat_lahir,kartu_tanggal_lahir,kartu_alamat,kartu_peserta,kartu_id_pend) values "
      f"(1,'{NIK_WARGA}',{prog[f'uji-blt-{U}']},'BLT-{U}','{NIK_WARGA}','Uji','Badung','1990-01-01','Uji','{kartu}',{id_pend}),"
      f"(1,'{no_kk}',{prog[f'uji-pkh-{U}']},'PKH-{U}','{NIK_WARGA}','Uji','Badung','1990-01-01','Uji',NULL,{id_pend}),"
      f"(1,'{nik_lain}',{prog[f'uji-lain-{U}']},'LAIN-{U}','{nik_lain}','Lain','Badung','1990-01-01','Lain',NULL,NULL)")
    folder = os.environ.get('SATIMA_FOLDER_DESA')
    k, d = w.req('GET', 'warga/bantuan')
    milik = {b['nama']: b for b in d.get('data', []) if U in b['nama']}
    langkah('G1 warga lihat bantuan perorangan & keluarga, bukan milik orang lain',
            k == 200 and set(milik) == {f'Uji BLT {U}', f'Uji PKH {U}'} and milik[f'Uji BLT {U}']['aktif'] and milik[f'Uji PKH {U}']['sasaran'] == 'keluarga', (k, list(milik)))
    lain = q(f"select id from program_peserta where no_id_kartu='LAIN-{U}'")
    k, _ = w.req('GET', f'warga/bantuan/{lain}/kartu', raw=True)
    langkah('G2 kartu bantuan orang lain -> 404', k == 404, k)
    if folder:
        with open(os.path.join(folder, 'upload', 'dokumen', kartu), 'wb') as f:
            f.write(b'%PDF-1.4 kartu uji\n%%EOF\n')
        k, i = w.req('GET', f"warga/bantuan/{milik[f'Uji BLT {U}']['id']}/kartu", raw=True)
        langkah('G3 warga unduh kartu peserta bantuan', k == 200 and i[:5] == b'%PDF-', k)
        os.remove(os.path.join(folder, 'upload', 'dokumen', kartu))

    # Pengaduan
    batas = int(q("select value from setting_aplikasi where `key`='jumlah_aduan_pengguna'") or 1)
    hari_ini = int(q(f"select count(*) from pengaduan where nik='{NIK_WARGA}' and id_pengaduan is null and date(created_at)=curdate()") or 0)
    png = (b'\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x02\x00\x00\x00\x90wS\xde\x00\x00\x00'
           b'\x0cIDATx\x9cc\xf8\xcf\xc0\x00\x00\x03\x01\x01\x00\xc9\xfe\x92\xef\x00\x00\x00\x00IEND\xaeB`\x82')
    k, d = w.req('POST', 'warga/pengaduan', {'judul': 'x', 'isi': 'pendek'})
    langkah('G4 pengaduan tidak valid ditolak', k in (422, 429), k)
    data = {'judul': f'Lampu jalan mati uji {U}', 'isi': f'Lampu penerangan jalan di depan balai banjar mati sejak minggu lalu ({U}).'}
    k, d = w.req('POST', 'warga/pengaduan', data, files={'foto': ('lampu.png', png, 'image/png')})
    if hari_ini >= batas:
        langkah('G5 batas pengaduan harian dihormati (sudah penuh hari ini)', k == 429, k)
    else:
        aid = d.get('data', {}).get('id')
        langkah('G5 warga kirim pengaduan + foto (jadi webp)', k == 201 and aid and (d['data'].get('foto') or '').endswith('.webp'), (k, d))
        q(f"insert into pengaduan (config_id,id_pengaduan,nama,isi,status,ip_address,created_at,updated_at) values (1,{aid},'Admin uji','Sedang kami tindak lanjuti ({U}).',2,'127.0.0.1',now(),now())")
        q(f"update pengaduan set status=2 where id={aid}")
        k, d = w.req('GET', f'warga/pengaduan/{aid}')
        t = d.get('data', {})
        langkah('G6 rincian pengaduan memuat tanggapan desa', k == 200 and t.get('status_label') == 'Sedang Diproses' and len(t.get('tanggapan', [])) == 1, (k, t.get('status')))
        k, d = w.req('GET', 'warga/pengaduan')
        langkah('G7 riwayat pengaduan warga', k == 200 and any(i['id'] == aid for i in d['data']['item']), k)
        if batas - hari_ini == 1:
            k, _ = w.req('POST', 'warga/pengaduan', data)
            langkah('G8 pengaduan kedua hari ini ditolak (batas harian)', k == 429, k)
        foto = q(f"select ifnull(foto,'') from pengaduan where id={aid}")
        q(f"delete from pengaduan where id={aid} or id_pengaduan={aid}")
        if folder and foto:
            try:
                os.remove(os.path.join(folder, 'upload', 'pengaduan', foto))
            except OSError:
                pass

    # Pesan
    k, d = w.req('POST', 'warga/pesan', {'subjek': f'Tanya posyandu {U}', 'pesan': 'Kapan jadwal posyandu bulan depan?'})
    pid = d.get('data', {}).get('id')
    langkah('G9 warga kirim pesan ke desa', k in (201, 429), k)
    if k == 201:
        k, _ = w.req('POST', 'warga/pesan', {'subjek': 'lagi', 'pesan': 'lagi'})
        langkah('G10 kirim pesan beruntun ditolak (jeda 60 detik)', k == 429, k)
        k, d = w.req('GET', 'warga/pesan?kotak=keluar')
        langkah('G11 pesan muncul di kotak keluar', k == 200 and any(i['id'] == pid for i in d['data']['item']), k)
    q(f"insert into pesan_mandiri (uuid,config_id,owner,penduduk_id,subjek,komentar,status,tipe,is_archived,created_at,updated_at) values "
      f"(uuid(),1,'Admin',{id_pend},'Balasan uji {U}','Posyandu tanggal 5.',2,2,0,now(),now())")
    k, d = w.req('GET', 'warga/pesan')
    masuk = next((i for i in d.get('data', {}).get('item', []) if i['subjek'] == f'Balasan uji {U}'), None)
    langkah('G12 pesan dari desa di kotak masuk + hitungan belum dibaca', k == 200 and masuk and not masuk['dibaca'] and d['data']['belum_dibaca'] >= 1, k)
    if masuk:
        k, d = w.req('GET', f"warga/pesan/{masuk['id']}")
        langkah('G13 buka pesan -> ditandai dibaca', k == 200 and d['data']['dibaca'] and q(f"select status from pesan_mandiri where uuid='{masuk['id']}'") == '1', k)
    k, _ = w.req('GET', 'warga/pesan/00000000-0000-4000-8000-000000000000')
    langkah('G14 pesan tidak dikenal -> 404', k == 404, k)
    q(f"delete from pesan_mandiri where penduduk_id={id_pend} and (subjek like '%uji {U}%' or subjek like '%posyandu {U}%')")

    # Laporan kehadiran perangkat
    pamong = q("select pamong_id from tweb_desa_pamong where pamong_status=1 and kehadiran=1 limit 1")
    tampil = q("select value from setting_aplikasi where `key`='tampilkan_kehadiran'") == '1'
    if pamong and tampil:
        sudah_ada = q(f"select count(*) from kehadiran_perangkat_desa where pamong_id={pamong} and tanggal=curdate()") != '0'
        if not sudah_ada:
            q(f"insert into kehadiran_perangkat_desa (config_id,tanggal,pamong_id,jam_masuk,status_kehadiran) values (1,curdate(),{pamong},'08:00:00','hadir')")
        hadir = q(f"select status_kehadiran from kehadiran_perangkat_desa where pamong_id={pamong} and tanggal=curdate() order by id desc limit 1") == 'hadir'
        q(f"delete from kehadiran_pengaduan where id_pamong={pamong} and id_penduduk={id_pend} and date(waktu)=curdate()")
        k, d = w.req('GET', 'warga/kehadiran-perangkat')
        it = next((i for i in d.get('data', {}).get('item', []) if i['id'] == int(pamong)), {})
        langkah('G15 daftar kehadiran perangkat hari ini', k == 200 and it.get('bisa_dilaporkan') == hadir, (k, it.get('status_kehadiran')))
        if hadir:
            k, _ = w.req('POST', f'warga/kehadiran-perangkat/{pamong}/lapor', {'keterangan': f'Tidak ada di kantor (uji {U})'})
            k2, _ = w.req('POST', f'warga/kehadiran-perangkat/{pamong}/lapor', {})
            k3, d = w.req('GET', 'warga/kehadiran-perangkat')
            it = next((i for i in d.get('data', {}).get('item', []) if i['id'] == int(pamong)), {})
            langkah('G16 lapor perangkat sekali sehari', k == 201 and k2 == 409 and it.get('sudah_dilaporkan'), (k, k2))
            q(f"delete from kehadiran_pengaduan where id_pamong={pamong} and id_penduduk={id_pend} and keterangan like '%uji {U}%'")
        if not sudah_ada:
            q(f"delete from kehadiran_perangkat_desa where pamong_id={pamong} and tanggal=curdate() and jam_masuk='08:00:00'")
    k, _ = w.req('POST', 'warga/kehadiran-perangkat/999999/lapor', {})
    langkah('G17 lapor perangkat tidak dikenal ditolak', k in (403, 404), k)

    # Lapak milik warga
    pelapak_lama = q(f"select id from pelapak where id_pend={id_pend}")
    if not pelapak_lama:
        k, d = w.req('GET', 'warga/lapak')
        langkah('G18 warga belum terdaftar pelapak', k == 200 and d['data']['terdaftar'] is False, k)
        k, _ = w.req('GET', 'warga/lapak/produk')
        langkah('G19 kelola produk sebelum daftar -> 403', k == 403, k)
        k, d = w.req('POST', 'warga/lapak', {'telepon': '081234567890', 'lat': -8.6, 'lng': 115.2})
        langkah('G20 daftar pelapak -> menunggu verifikasi', k == 201 and d['data']['status'] == 'menunggu_verifikasi', k)
        k, _ = w.req('POST', 'warga/lapak/produk', {'nama': 'x', 'id_produk_kategori': 1, 'harga': 1, 'satuan': 'pcs'})
        langkah('G21 tambah produk sebelum diverifikasi -> 403', k == 403, k)
        q(f"update pelapak set status=1 where id_pend={id_pend}")
    status_lama = q(f"select status from pelapak where id_pend={id_pend}")
    q(f"update pelapak set status=1 where id_pend={id_pend}")
    kat = q("select id from produk_kategori where status=1 limit 1")
    if kat:
        q(f"delete from produk where id_pelapak=(select id from pelapak where id_pend={id_pend}) and date(created_at)=curdate() and nama like 'Uji%'")
        k, d = w.req('POST', 'warga/lapak/produk', {'nama': f'Uji Canang {U}', 'id_produk_kategori': kat, 'harga': '15000', 'satuan': 'paket',
                                                   'tipe_potongan': '2', 'potongan': '2000', 'deskripsi': 'Canang lengkap'},
                     files={'foto[]': ('a.png', png, 'image/png')})
        prod = d.get('data', {})
        sisa = int(q("select value from setting_aplikasi where `key`='jumlah_pengajuan_produk'") or 0)
        if k == 429 and sisa:
            langkah('G22 batas produk harian sudah penuh (lewati)', True)
        else:
            langkah('G22 warga tambah produk + foto (menunggu verifikasi)', k == 201 and prod.get('harga_akhir') == 13000 and prod.get('status') == 'menunggu_verifikasi' and len(prod.get('foto', [])) == 1, (k, prod))
            if k == 201:
                q(f"update produk set status=1 where id={prod['id']}")
                k, d = w.req('POST', f"warga/lapak/produk/{prod['id']}", {'nama': f'Uji Canang Besar {U}', 'id_produk_kategori': kat, 'harga': '20000', 'satuan': 'paket', 'foto_lama': []})
                ubah = d.get('data', {})
                langkah('G23 ubah produk: kosongkan foto, kembali menunggu verifikasi', k == 200 and ubah.get('foto') == [] and ubah.get('status') == 'menunggu_verifikasi' and ubah.get('harga_akhir') == 20000, (k, ubah))
                k, d = w.req('POST', f"warga/lapak/produk/{prod['id']}", {'nama': 'x', 'id_produk_kategori': kat, 'harga': '100', 'satuan': 'pcs', 'tipe_potongan': '1', 'potongan': '150'})
                langkah('G24 potongan persen > 100 ditolak', k == 422, k)
                q(f"delete from produk where id={prod['id']}")
        lain = q(f"select id from produk where id_pelapak<>(select id from pelapak where id_pend={id_pend}) limit 1")
        if lain:
            k, _ = w.req('GET', f'warga/lapak/produk/{lain}')
            langkah('G25 produk pelapak lain -> 404', k == 404, k)
    if pelapak_lama:
        q(f"update pelapak set status={status_lama} where id_pend={id_pend}")
    else:
        q(f"delete from pelapak where id_pend={id_pend}")

    q(f"delete from program_peserta where program_id in (select id from program where slug like 'uji-%-{U}')")
    q(f"delete from program where slug like 'uji-%-{U}'")
    w.req('POST', 'auth/keluar')
    langkah('G26 data uji tahap 3 dibersihkan, token dicabut')


def tahap2():
    """F. Tahap 2: informasi desa tanpa login. Memeriksa bentuk jawaban; rincian diuji bila daftar berisi."""
    a = Api()
    halaman = ('item', 'halaman', 'per_halaman', 'total')
    for path, kunci_item in [('artikel', 'judul'), ('agenda', 'agenda'), ('agenda?waktu=lalu', 'agenda'), ('galeri', 'sampul'),
                             ('pembangunan', 'progres'), ('lapak/produk', 'harga_akhir')]:
        k, d = a.req('GET', path)
        data = d.get('data', {})
        ok = k == 200 and all(x in data for x in halaman) and all(kunci_item in i for i in data.get('item', []))
        langkah(f'F1 daftar {path} (tanpa login, berhalaman)', ok, (k, data.get('total')))
        item = (data.get('item') or [None])[0]
        dasar = path.split('?')[0]
        if item and dasar in ('artikel', 'galeri', 'pembangunan', 'lapak/produk'):
            k, d = a.req('GET', f"{dasar}/{item['id']}")
            langkah(f'F2 rincian {dasar}/{item["id"]}', k == 200 and d.get('data'), k)
    for path in ('artikel/kategori', 'lapak/kategori', 'perangkat'):
        k, d = a.req('GET', path)
        langkah(f'F3 {path}', k == 200 and isinstance(d.get('data'), list), k)
    k, d = a.req('GET', 'perangkat')
    langkah('F4 perangkat memuat jabatan & status kehadiran', all('jabatan' in p and 'status_kehadiran' in p for p in d.get('data', [])), len(d.get('data', [])))
    k, d = a.req('GET', 'artikel?per_halaman=1&halaman=1')
    langkah('F5 per_halaman dihormati', k == 200 and len(d['data']['item']) <= 1 and d['data']['per_halaman'] == 1, k)
    for path in ('artikel/999999', 'galeri/999999', 'pembangunan/999999', 'lapak/produk/999999'):
        k, d = a.req('GET', path)
        langkah(f'F6 {path} -> 404', k == 404, k)


def tahap1():
    """E. Perluasan API Android tahap 1: info desa, profil, salinan KK, penilaian, dokumen syarat, ganti PIN."""
    k, d = Api().req('GET', 'info')
    langkah('E1 info desa tanpa login', k == 200 and 'desa' in d.get('data', {}) and len(d['data'].get('pilihan_penilaian', [])) == 4, k)

    w = Api().login_warga(NIK_WARGA, PIN)
    k, d = w.req('GET', 'warga/profil')
    p = d.get('data', {})
    langkah('E2 warga lihat profil + anggota KK', k == 200 and p.get('nik') == NIK_WARGA and len(p.get('anggota_keluarga', [])) >= 1, k)
    for bagian in ('kk', 'biodata'):
        k, i = w.req('GET', f'warga/profil/{bagian}', raw=True)
        langkah(f'E3 salinan {bagian} (HTML cetak)', k == 200 and p.get('nama', '').encode() in i, k)
    k, d = w.req('POST', 'warga/penilaian', {'pilihan': 1})
    langkah('E4 beri penilaian layanan', k == 201, k)
    k, d = w.req('POST', 'warga/penilaian', {'pilihan': 9})
    langkah('E4b penilaian di luar pilihan ditolak', k == 422, k)

    # Dokumen syarat
    k, d = w.req('GET', 'warga/syarat')
    syarat = d.get('data', [])
    langkah('E5 daftar jenis syarat', k == 200 and len(syarat) > 0, k)
    q("update tweb_surat_format set syarat_surat='[\"2\",\"3\"]' where id=17")
    pdf = b'%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n'
    k, d = w.req('POST', 'warga/dokumen', {'nama': f'KTP uji {U}', 'id_syarat': '3'}, files={'berkas': ('ktp.pdf', pdf, 'application/pdf')})
    dok = d.get('data', {}).get('id')
    langkah('E6 warga unggah dokumen KTP (PDF)', k == 201 and dok, (k, d))
    k, d = w.req('POST', 'warga/dokumen', {'nama': 'bukan', 'id_syarat': '3'}, files={'berkas': ('x.txt', b'teks', 'text/plain')})
    langkah('E6b berkas bukan JPG/PNG/PDF ditolak', k == 422, k)
    k, i = w.req('GET', f'warga/dokumen/{dok}/unduh', raw=True)
    langkah('E7 warga unduh dokumen sendiri', k == 200 and i[:5] == b'%PDF-', k)
    k, d = w.req('GET', 'warga/format')
    f17 = next((f for f in d.get('data', []) if f['id'] == 17), {})
    langkah('E8 format surat memuat daftar syarat', [s['id'] for s in f17.get('syarat', [])] == [2, 3], f17.get('syarat'))
    k, d = w.req('POST', 'warga/permohonan', {'format_surat_id': 17, 'no_hp_aktif': '081234567890', 'isian': {'keperluan': f'Syarat dokumen {U}'}, 'syarat': {'3': 999999}})
    langkah('E9 syarat dengan dokumen bukan milik warga ditolak', k == 422, k)
    k, d = w.req('POST', 'warga/permohonan', {'format_surat_id': 17, 'no_hp_aktif': '081234567890', 'isian': {'keperluan': f'Syarat dokumen {U}'}, 'syarat': {'3': dok}})
    pid_e = d.get('data', {}).get('id')
    sid = d.get('data', {}).get('surat_tte_id')
    k2, d2 = w.req('GET', f'warga/permohonan/{pid_e}')
    sy = {s['id']: s for s in d2.get('data', {}).get('syarat', [])}
    langkah('E10 ajukan surat dengan dokumen syarat (KK bukti fisik, KTP dokumen)', k == 201 and sy.get(3, {}).get('dokumen_id') == dok and sy.get(2, {}).get('bukti_fisik'), (k, sy))

    kl = Api().login_staf('kadus_kelod', PW)
    k, d = kl.req('GET', f'kadus/antrean/{sid}')
    ada = any(s.get('dokumen_id') == dok for s in d.get('data', {}).get('syarat', []))
    langkah('E11 kadus KELOD melihat dokumen syarat di detail antrean', k == 200 and ada, k)
    k, i = kl.req('GET', f'kadus/antrean/{sid}/syarat/{dok}', raw=True)
    langkah('E12 kadus KELOD unduh dokumen syarat (API)', k == 200 and i[:5] == b'%PDF-', k)
    kj = Api().login_staf('kadus_kaja', PW)
    k, i = kj.req('GET', f'kadus/antrean/{sid}/syarat/{dok}', raw=True)
    langkah('E13 kadus KAJA tidak bisa unduh syarat warga KELOD', k == 404, k)
    web = Web('kadus_kelod').login('kadus_kelod', PW)
    k, i, _ = web.get(f'surat_tte_kadus/detail/{sid}')
    langkah('E14 web kadus: tautan dokumen syarat tampil', k == 200 and f'surat_tte_kadus/syarat/{sid}/{dok}'.encode() in i, k)
    k, i, _ = web.get(f'surat_tte_kadus/syarat/{sid}/{dok}')
    langkah('E15 web kadus: buka dokumen syarat', k == 200 and i[:5] == b'%PDF-', k)
    k, d = w.req('POST', f'warga/permohonan/{pid_e}/batal')
    langkah('E16 warga batalkan permohonan uji', k == 200, k)
    k, d = w.req('DELETE', f'warga/dokumen/{dok}')
    k2, i = w.req('GET', f'warga/dokumen/{dok}/unduh', raw=True)
    langkah('E17 warga hapus dokumen', k == 200 and k2 == 404, (k, k2))

    # Persuratan semua format: format biasa (bukan jalur e-Surat) lewat alur permohonan bawaan
    k, d = w.req('GET', 'warga/format')
    biasa = next((f for f in d.get('data', []) if f['jalur'] == 'biasa'), None)
    tte = {f['id'] for f in d.get('data', []) if f['jalur'] == 'tte'}
    langkah('E18 daftar format memuat semua format mandiri (jalur tte & biasa)', k == 200 and biasa is not None and {1, 17} <= tte, (len(d.get('data', [])), tte))
    isian = {i['kunci']: 'Uji biasa' for i in biasa['isian'] if i['wajib'] and not i['pilihan']}
    isian.update({i['kunci']: i['pilihan'][0] for i in biasa['isian'] if i['wajib'] and i['pilihan']})
    k, d = w.req('POST', 'warga/permohonan', {'format_surat_id': biasa['id'], 'no_hp_aktif': '081234567890', 'isian': isian})
    pb = d.get('data', {})
    langkah('E19 ajukan surat jalur biasa', k == 201 and pb.get('jalur') == 'biasa' and pb.get('surat_tte_id') is None and pb.get('posisi', {}).get('langkah') == 2, (k, d))
    adm = Web('admin').login('admin', PW)
    j = adm.dt('permohonan_surat_admin/datatables')
    langkah('E20 admin melihat permohonan biasa di antrean bawaan', any(str(r.get('id')) == str(pb.get('id')) for r in j['data']))
    k, d = w.req('GET', 'warga/permohonan')
    jalur = {p['id']: p['jalur'] for p in d.get('data', [])}
    langkah('E21 daftar permohonan warga memuat jalur tte & biasa', jalur.get(pb.get('id')) == 'biasa' and 'tte' in jalur.values(), k)
    q(f"update permohonan_surat set status=0, keterangan='Lengkapi alamat' where id={pb.get('id')}")
    k, d = w.req('PUT', f"warga/permohonan/{pb.get('id')}", {'isian': isian})
    langkah('E22 warga perbaiki permohonan biasa yang Belum Lengkap', k == 200 and d['data']['status'] == 1, (k, d))
    k, d = w.req('POST', f"warga/permohonan/{pb.get('id')}/batal")
    langkah('E23 warga batalkan permohonan biasa', k == 200 and d['data']['status'] == 5, k)

    # Ganti PIN: akun wajib ganti PIN (opsional, butuh SATIMA_NIK_GANTI_PIN dengan PIN = SATIMA_PIN)
    nik_gp = os.environ.get('SATIMA_NIK_GANTI_PIN')
    if nik_gp:
        q(f"update tweb_penduduk_mandiri m join tweb_penduduk p on p.id=m.id_pend set m.ganti_pin=1 where p.nik='{nik_gp}'")
        k, d = Api().req('POST', 'auth/warga', {'nik': nik_gp, 'pin': PIN, 'perangkat': 'uji-m7'})
        g = Api(d.get('data', {}).get('token'))
        langkah('E24 akun wajib ganti PIN: masuk dengan token terbatas', k == 201 and d['data'].get('wajib_ganti_pin') is True, (k, d))
        k, d = g.req('GET', 'warga/profil')
        langkah('E25 token terbatas tidak bisa membuka profil', k == 403 and d.get('wajib_ganti_pin') is True, k)
        k, d = g.req('POST', 'warga/pin', {'pin_lama': PIN, 'pin_baru': '975310', 'pin_baru_konfirmasi': '975310'})
        g2 = Api(d.get('data', {}).get('token'))
        k2, _ = g.req('GET', 'auth/saya')
        k3, _ = g2.req('GET', 'warga/profil')
        langkah('E26 ganti PIN -> token penuh baru, token lama dicabut', k == 201 and k2 == 401 and k3 == 200, (k, k2, k3))
        k, d = g2.req('POST', 'warga/pin', {'pin_lama': '975310', 'pin_baru': PIN, 'pin_baru_konfirmasi': PIN})
        langkah('E27 kembalikan PIN uji', k == 201, k)
        Api(d.get('data', {}).get('token')).req('POST', 'auth/keluar')
        q(f"update tweb_penduduk_mandiri m join tweb_penduduk p on p.id=m.id_pend set m.ganti_pin=1 where p.nik='{nik_gp}'")

    for a in (w, kl, kj):
        a.req('POST', 'auth/keluar')
    q("update tweb_surat_format set syarat_surat=NULL where id=17")
    langkah('E28 token uji tahap 1 dicabut, syarat format 17 dikembalikan')


if __name__ == '__main__':
    try:
        main()
    except Exception as e:
        temuan.append(('berhenti', repr(e)))
    finally:
        print('\n== Temuan galat/Deprecated di respons ==')
        for t in temuan:
            print('-', t[0], '::', t[1][:400])
        print('Jumlah temuan:', len(temuan))
    sys.exit(1 if temuan else 0)
