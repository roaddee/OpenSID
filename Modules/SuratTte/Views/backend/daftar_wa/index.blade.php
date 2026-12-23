@extends('admin.layouts.index')

@section('title')
    <h1>
        Pendaftaran Mandiri WA
        <small>warga mendaftar Layanan Mandiri cukup dengan mengirim pesan WhatsApp ke nomor desa</small>
    </h1>
@endsection

@section('breadcrumb')
    <li class="active">Pendaftaran Mandiri WA</li>
@endsection

@section('content')
    @php($S = \Modules\SuratTte\Services\Notifikasi\DaftarWa::class)
    @include('admin.layouts.components.notifikasi')

    <div class="row">
        <div class="col-md-4">
            <div class="info-box">
                <span class="info-box-icon {{ $aktif && ! $waBelumSiap ? 'bg-green' : 'bg-gray' }}"><i class="fa fa-whatsapp"></i></span>
                <div class="info-box-content">
                    <span class="info-box-text">Pendaftaran lewat WA</span>
                    <span class="info-box-number">{{ $aktif && ! $waBelumSiap ? 'Aktif' : 'Belum aktif' }}</span>
                    <small>{{ $waBelumSiap ?: ($aktif ? 'Gateway ' . $namaGateway : 'Dimatikan di Pengaturan') }}</small>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="info-box">
                <span class="info-box-icon {{ $menunggu ? 'bg-yellow' : 'bg-gray' }}"><i class="fa fa-hourglass-half"></i></span>
                <div class="info-box-content">
                    <span class="info-box-text">Menunggu persetujuan</span>
                    <span class="info-box-number">{{ $menunggu }}</span>
                    <small>nomor WA berbeda dengan data penduduk</small>
                </div>
            </div>
        </div>
    </div>

    <div class="callout callout-info">
        <p>Warga mengirim <b>DAFTAR NIK NOMOR_KK</b> ke nomor WA desa. Bila NIK dan nomor KK cocok:</p>
        <ul>
            <li>nomor telepon di data penduduk <b>kosong atau sama</b> dengan nomor pengirim: akun Layanan Mandiri langsung dibuat, PIN acak dibalas lewat WA, dan nomor itu disimpan sebagai telepon penduduk;</li>
            <li>nomor telepon <b>berbeda</b>: pendaftaran menunggu persetujuan {{ \Modules\SuratTte\Services\AlurDesa::pakaiKadus() ? 'kepala dusun warga itu atau operator' : 'operator' }}. Setujui di sini, atau balas <b>SETUJU kode</b> / <b>TOLAK kode</b> ke nomor WA desa dari nomor WA akun Anda.</li>
        </ul>
        <p>Setiap pendaftaran dikabarkan lewat WA ke {{ \Modules\SuratTte\Services\AlurDesa::pakaiKadus() ? 'kepala dusun warga itu dan operator' : 'operator' }}. Warga wajib mengganti PIN saat pertama masuk.
            Layanan Mandiri hanya untuk warga berusia {{ $S::UMUR_MIN }} tahun ke atas atau sudah menikah; NIK/KK yang salah dibatasi {{ $S::MAKS_GAGAL }} kali per nomor per hari.</p>
    </div>

    @if ($operator)
        <div class="box box-success collapsed-box">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-plug"></i> Pemasangan webhook di gateway</h3>
                <div class="box-tools pull-right"><button type="button" class="btn btn-box-tool" data-widget="collapse"><i class="fa fa-plus"></i></button></div>
            </div>
            <div class="box-body">
                @if ($webhook)
                    <p>Tempel alamat ini sebagai <b>webhook pesan masuk</b> di dasbor gateway ({{ $namaGateway }}):</p>
                    <div class="input-group">
                        <input type="text" class="form-control" id="alamat-webhook" value="{{ $webhook }}" readonly>
                        <span class="input-group-btn"><button type="button" class="btn btn-default" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('alamat-webhook').value)"><i class="fa fa-copy"></i> Salin</button></span>
                    </div>
                    <ul class="text-muted" style="margin-top:10px">
                        <li>Fonnte: menu Device, tombol Edit pada perangkat, isi kolom <b>Webhook</b>, simpan.</li>
                        <li>Wablas: menu Device > Setting, isi <b>Webhook URL</b> (incoming message).</li>
                        <li>WhatsApp Cloud API: Meta for Developers > WhatsApp > Configuration, Callback URL = alamat di atas, Verify token = bagian akhir alamat (kunci), lalu langganan kolom <b>messages</b>.</li>
                        <li>Situs desa harus bisa diakses dari internet (server online, bukan Laragon lokal).</li>
                    </ul>
                @else
                    <p>Kunci webhook belum dibuat. Buka halaman admin sekali lagi agar migrasi berjalan.</p>
                @endif
                <p>
                    Nomor WA desa untuk tombol daftar:
                    @if ($tautanDaftar)
                        <a href="{{ $tautanDaftar }}" target="_blank" rel="noopener">{{ $tautanDaftar }}</a>
                    @else
                        <span class="text-muted">belum diisi (Pengaturan > Nomor WA Desa).</span>
                    @endif
                </p>
            </div>
        </div>
    @endif

    <div class="box box-info">
        <div class="box-header with-border">
            <h3 class="box-title">Riwayat pendaftaran</h3>
            <div class="box-tools">
                <form method="get" class="form-inline">
                    <select name="status" class="form-control input-sm" onchange="this.form.submit()">
                        <option value="">Semua status</option>
                        @foreach ($S::STATUS as $kode => $label)
                            <option value="{{ $kode }}" @selected($status === $kode)>{{ $label }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
        </div>
        <div class="box-body table-responsive">
            <table class="table table-bordered table-striped table-hover">
                <thead class="bg-gray">
                    <tr>
                        <th>Kode</th>
                        <th>Waktu</th>
                        <th>Nama / NIK</th>
                        <th>{{ ucwords(setting('sebutan_dusun') ?: 'Dusun') }}</th>
                        <th>Nomor WA pengirim</th>
                        <th>Telepon lama</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($baris as $b)
                        <tr>
                            <td>{{ $b->id }}</td>
                            <td>{{ date('d-m-Y H:i', strtotime($b->created_at)) }}</td>
                            <td>{{ $nama[$b->id_pend] ?? '-' }}<br><small class="text-muted">{{ $b->nik }}</small></td>
                            <td>{{ $b->dusun ?: '-' }}</td>
                            <td>{{ $b->nomor_wa }}</td>
                            <td>{{ $b->telepon_lama ?: '-' }}</td>
                            <td>
                                @php($warna = ['menunggu' => 'warning', 'dibuat' => 'success', 'disetujui' => 'success', 'ditolak' => 'danger', 'gagal' => 'default'][$b->status] ?? 'default')
                                <span class="label label-{{ $warna }}">{{ $S::STATUS[$b->status] ?? $b->status }}</span>
                                @if ($b->diputus_oleh)
                                    <br><small class="text-muted">oleh {{ $staf[$b->diputus_oleh] ?? '-' }}, {{ date('d-m-Y H:i', strtotime($b->diputus_pada)) }}</small>
                                @endif
                                @if ($b->keterangan)
                                    <br><small class="text-muted">{{ $b->keterangan }}</small>
                                @endif
                            </td>
                            <td nowrap>
                                @if ($bolehUbah && $b->status === $S::MENUNGGU)
                                    {!! form_open(ci_route('surat_tte_daftar_wa.setujui', $b->id), 'style="display:inline"') !!}
                                    <button type="submit" class="btn btn-success btn-sm" title="Setujui: buat akun, ganti telepon ke nomor WA ini, kirim PIN"><i class="fa fa-check"></i> Setujui</button>
                                    </form>
                                    {!! form_open(ci_route('surat_tte_daftar_wa.tolak', $b->id), 'style="display:inline"') !!}
                                    <input type="hidden" name="alasan" value="">
                                    <button type="submit" class="btn btn-danger btn-sm" title="Tolak dan kabari pengirim" onclick="var a = prompt('Alasan penolakan (boleh kosong):', ''); if (a === null) return false; this.form.alasan.value = a;"><i class="fa fa-times"></i> Tolak</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted">Belum ada pendaftaran lewat WA.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
