@extends('admin.layouts.index')

@section('title')
    <h1>
        Notifikasi WA &amp; Email
        <small>kabar surat untuk perangkat desa dan warga tanpa aplikasi Android (mis. pengguna iPhone atau browser)</small>
    </h1>
@endsection

@section('breadcrumb')
    <li class="active">Notifikasi WA &amp; Email</li>
@endsection

@section('content')
    @include('admin.layouts.components.notifikasi')

    <div class="row">
        <div class="col-md-4">
            <div class="info-box">
                <span class="info-box-icon {{ $waBelumSiap ? 'bg-gray' : 'bg-green' }}"><i class="fa fa-whatsapp"></i></span>
                <div class="info-box-content">
                    <span class="info-box-text">WhatsApp</span>
                    <span class="info-box-number">{{ $waBelumSiap ? 'Belum aktif' : 'Aktif' }}</span>
                    <small>{{ $waBelumSiap ?: 'Gateway ' . $namaGateway }}</small>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="info-box">
                <span class="info-box-icon {{ $emailBelumSiap ? 'bg-gray' : 'bg-green' }}"><i class="fa fa-envelope"></i></span>
                <div class="info-box-content">
                    <span class="info-box-text">Email</span>
                    <span class="info-box-number">{{ $emailBelumSiap ? 'Belum aktif' : 'Aktif' }}</span>
                    <small>{{ $emailBelumSiap ?: 'SMTP ' . $smtp }}</small>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="info-box">
                <span class="info-box-icon {{ $pushAktif ? 'bg-aqua' : 'bg-gray' }}"><i class="fa fa-mobile"></i></span>
                <div class="info-box-content">
                    <span class="info-box-text">Push aplikasi Android</span>
                    <span class="info-box-number">{{ $pushAktif ? 'Aktif' : 'Belum aktif' }}</span>
                    <small>{{ $tanpaAplikasi ? 'WA/email hanya untuk yang tanpa aplikasi' : 'WA/email selalu dikirim' }}</small>
                </div>
            </div>
        </div>
    </div>

    <div class="callout callout-info">
        <p>Kabar yang dikirim: {{ $alurKadus ? 'permohonan surat baru, permohonan menunggu kepala dusun, surat masuk antrean admin, surat siap TTE (ke kepala desa), dan surat selesai ber-TTE (ke kepala dusun).' : 'permohonan surat baru, pembatalan oleh warga, dan surat yang menunggu verifikasi.' }} Pilih gateway dan isi token lewat tombol
            <b>Pengaturan</b> di kanan atas. Email memakai server SMTP di
            <a href="{{ ci_route('setting') }}">Pengaturan Aplikasi</a> bagian Email.
            Nomor WA dan email diambil dari data akun pengguna (kolom Telepon/Email di menu Pengguna); bila kosong, dari data penduduk pamong akun itu.</p>
    </div>

    <div class="box box-success">
        <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-users"></i> WhatsApp untuk warga (Layanan Mandiri lewat browser)</h3></div>
        <div class="box-body">
            <p>
                Status: <b>{{ $waWargaBelumSiap ? 'belum aktif' : 'aktif' }}</b>{{ $waWargaBelumSiap ? ' (' . $waWargaBelumSiap . ')' : '' }}.
                {{ $wargaTanpaAplikasi ? 'Warga yang sudah menerima push aplikasi Android tidak dikirimi WA.' : 'Semua warga bernomor WA dikirimi, termasuk pengguna aplikasi.' }}
            </p>
            <p>Kabar yang dikirim ke warga: {{ $alurKadus ? 'permohonan surat sedang diproses operator, perlu dilengkapi atau dibatalkan, ditolak atau disetujui kepala dusun, surat siap diambil, dan surat sudah ber-TTE (bisa diunduh)' : 'permohonan surat sedang diproses operator, perlu dilengkapi atau dibatalkan, dan surat siap diambil' }}, lengkap dengan tautan ke
                Layanan Mandiri. Nomor diambil dari kolom <b>Telepon</b> data penduduk. Kabar yang sama tidak dikirim ulang ke nomor
                yang sama dalam {{ \Modules\SuratTte\Services\Notifikasi\PesanSatima::JEDA_ULANG_JAM }} jam.</p>
            <p class="text-muted">{{ $wargaBernomor }} dari {{ $wargaMandiri }} warga pemilik akun Layanan Mandiri sudah punya nomor telepon.</p>
            @if ($bolehUbah)
                {!! form_open(ci_route('surat_tte_notifikasi.uji_warga'), 'class="form-inline"') !!}
                <div class="form-group">
                    <input type="text" name="nik" class="form-control input-sm" placeholder="NIK warga" maxlength="16" inputmode="numeric" required>
                </div>
                <button type="submit" class="btn btn-sm btn-primary" @disabled((bool) \Modules\SuratTte\Services\Notifikasi\PesanSatima::waBelumSiap())><i class="fa fa-paper-plane"></i> Kirim WA uji ke warga</button>
                </form>
            @endif
        </div>
    </div>

    <div class="box box-info">
        <div class="box-header with-border"><h3 class="box-title">Penerima (akun pengguna aktif)</h3></div>
        <div class="box-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover">
                    <thead>
                        <tr>
                            <th class="padat">NO</th>
                            <th>AKUN</th>
                            <th>NOMOR WHATSAPP</th>
                            <th>EMAIL</th>
                            <th>APLIKASI</th>
                            @if ($bolehUbah)
                                <th class="padat">UJI</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($penerima as $p)
                            <tr>
                                <td class="padat">{{ $loop->iteration }}</td>
                                <td>{{ $p->nama }}<br><small>{{ $p->username }}{{ $p->grup ? ' · ' . $p->grup : '' }}</small></td>
                                @foreach (['wa' => [$p->nomor_wa, $p->sumber_wa, $p->kanal_wa], 'email' => [$p->email, $p->sumber_email, $p->kanal_email]] as $kanal => [$tujuan, $sumber, $nyala])
                                    <td>
                                        @if ($tujuan)
                                            <span class="{{ $nyala ? '' : 'text-muted' }}" style="{{ $nyala ? '' : 'text-decoration:line-through' }}">{{ $tujuan }}</span>
                                            <br><small class="text-muted">dari {{ $sumber === 'akun' ? 'akun pengguna' : 'data penduduk' }}</small>
                                            @if ($bolehUbah)
                                                {!! form_open(ci_route('surat_tte_notifikasi.atur', [$p->id, $kanal, $nyala ? 0 : 1]), 'style="display:inline"') !!}
                                                <button type="submit" class="btn btn-xs {{ $nyala ? 'btn-success' : 'btn-default' }}" title="{{ $nyala ? 'Matikan' : 'Nyalakan' }}">
                                                    <i class="fa {{ $nyala ? 'fa-toggle-on' : 'fa-toggle-off' }}"></i> {{ $nyala ? 'Nyala' : 'Mati' }}
                                                </button>
                                                </form>
                                            @endif
                                        @else
                                            <span class="text-muted">belum ada</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td>{!! $p->aplikasi ? '<span class="label label-info">push aktif</span>' : '<span class="text-muted">-</span>' !!}</td>
                                @if ($bolehUbah)
                                    <td class="padat">
                                        {!! form_open(ci_route('surat_tte_notifikasi.uji', $p->id), 'style="display:inline"') !!}
                                        <button type="submit" class="btn btn-xs btn-primary" title="Kirim pesan uji sekarang" @disabled(! $p->nomor_wa && ! $p->email)><i class="fa fa-paper-plane"></i> Uji</button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted">Belum ada akun pengguna aktif.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="box box-default">
        <div class="box-header with-border"><h3 class="box-title">Riwayat pengiriman (50 terakhir)</h3></div>
        <div class="box-body">
            <div class="table-responsive">
                <table class="table table-bordered table-condensed">
                    <thead>
                        <tr>
                            <th>WAKTU</th>
                            <th>KANAL</th>
                            <th>PENERIMA</th>
                            <th>JUDUL</th>
                            <th>HASIL</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($riwayat as $r)
                            <tr>
                                <td>{{ tgl_indo2($r->created_at) }}</td>
                                <td>{{ $r->kanal === 'wa' ? 'WhatsApp' : 'Email' }}</td>
                                <td>{{ $r->nama ?? '-' }}<br><small>{{ $r->tujuan }}</small></td>
                                <td>{{ $r->judul }}</td>
                                <td>{!! $r->berhasil ? '<span class="label label-success">Terkirim</span>' : '<span class="label label-danger">Gagal</span>' !!}
                                    @unless ($r->berhasil)
                                        <br><small>{{ $r->keterangan }}</small>
                                    @endunless
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted">Belum ada pengiriman.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
