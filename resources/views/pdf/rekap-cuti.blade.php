<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Rekap Cuti {{ $recap['tahun'] }}</title>
    <style>
        @page { margin: 16px 20px; size: A4 landscape; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 8px; color: #0f172a; margin: 0; padding: 0; }
        .kop { width: 100%; border-bottom: 2px solid #1f4e79; padding-bottom: 5px; margin-bottom: 8px; }
        .company { font-size: 11.5px; font-weight: bold; color: #1f4e79; }
        .sub { font-size: 7.5px; color: #475569; }
        .title { font-size: 11px; font-weight: bold; text-align: right; color: #1e3a8a; }
        .meta { font-size: 7.8px; text-align: right; color: #475569; }
        .section-title { font-size: 8.8px; font-weight: bold; color: #1f4e79; margin: 10px 0 4px 0; }
        table.grid { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.grid th { background: #1f4e79; color: #fff; padding: 4px 4px; font-size: 7.5px; border: 1px solid #1f4e79; }
        table.grid td { border: 1px solid #cbd5e1; padding: 3.5px 4px; font-size: 7.8px; word-wrap: break-word; }
        .grand td { background: #1f4e79; color: #fff; font-weight: bold; }
        .text-center { text-align: center; }
        .sig { width: 100%; border-collapse: collapse; margin-top: 14px; }
        .sig td { width: 33.3%; text-align: center; font-size: 8px; }
        .sig-space { height: 42px; }
    </style>
</head>
<body>
    <table class="kop">
        <tr>
            <td style="width: 55px;">@if(! empty($logoBase64))<img src="{{ $logoBase64 }}" style="width: 48px;">@endif</td>
            <td>
                <div class="company">PT. TEKNOGRAFI TRI CAWANASKA</div>
                <div class="sub">Pergudangan Sentral Singosari, Ardimulyo, Singosari, Malang · Rekapitulasi Hak &amp; Pengajuan Cuti Karyawan</div>
            </td>
            <td>
                <div class="title">LAPORAN REKAP CUTI KARYAWAN</div>
                <div class="meta">
                    Periode Track: <strong>{{ $recap['periode_label'] }}</strong> |
                    Acuan Kuota: <strong>{{ $recap['tahun'] }} ({{ $recap['kuota'] }} hr/thn)</strong><br>
                    Dept: <strong>{{ $recap['departemen_label'] }}</strong> |
                    Jenis: <strong>{{ $recap['jenis_label'] }}</strong> |
                    Status: <strong>{{ $recap['status_label'] }}</strong>
                </div>
            </td>
        </tr>
    </table>

    <div class="section-title">1. Ringkasan Kuota &amp; Pemakaian Cuti per Karyawan</div>
    <table class="grid">
        <thead>
            <tr>
                <th style="width:4%;">No</th>
                <th style="width:22%;">Nama Karyawan</th>
                <th style="width:9%;">NIP</th>
                <th style="width:17%;">Departemen / Jabatan</th>
                <th style="width:9%;">Hak Kuota ({{ $recap['tahun'] }})</th>
                <th style="width:10%;">Terpakai Setahun</th>
                <th style="width:10%;">Terpakai Periode</th>
                <th style="width:9%;">Sisa Kuota</th>
                <th style="width:10%;">Status Kuota</th>
            </tr>
        </thead>
        <tbody>
            @forelse($recap['rows'] as $i => $row)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td><strong>{{ $row['nama'] }}</strong></td>
                    <td>{{ $row['nip'] ?: '-' }}</td>
                    <td>{{ $row['departemen'] }}<div style="font-size:6.8px;color:#64748b;">{{ $row['jabatan'] }}</div></td>
                    <td class="text-center">{{ $row['kuota'] }} Hr</td>
                    <td class="text-center">{{ $row['digunakan'] }} Hr</td>
                    <td class="text-center" style="font-weight:bold;color:#1d4ed8;">{{ $row['digunakan_periode'] }} Hr</td>
                    <td class="text-center" style="font-weight:bold;color:{{ $row['sisa'] > 0 ? '#047857' : '#b91c1c' }};">{{ $row['sisa'] }} Hr</td>
                    <td class="text-center">{{ $row['sisa'] > 3 ? 'Tersedia' : ($row['sisa'] > 0 ? 'Menipis' : 'Habis') }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-center" style="padding:10px;">Belum ada data karyawan aktif.</td></tr>
            @endforelse
            <tr class="grand">
                <td colspan="4" class="text-center">TOTAL ({{ $recap['summary']['karyawan'] }} KARYAWAN)</td>
                <td class="text-center">{{ $recap['summary']['total_hak'] }} Hr</td>
                <td class="text-center">{{ $recap['summary']['total_digunakan'] }} Hr</td>
                <td class="text-center">{{ $recap['summary']['hari_periode'] }} Hr</td>
                <td class="text-center">{{ $recap['summary']['total_sisa'] }} Hr</td>
                <td class="text-center">{{ $recap['summary']['pengajuan_periode'] }} Pengajuan</td>
            </tr>
        </tbody>
    </table>

    @if($recap['pengajuan']->isNotEmpty())
        <div class="section-title">2. Daftar Pengajuan Cuti pada Periode ({{ $recap['periode_label'] }})</div>
        <table class="grid">
            <thead>
                <tr>
                    <th style="width:4%;">No</th>
                    <th style="width:20%;">Karyawan</th>
                    <th style="width:14%;">Departemen</th>
                    <th style="width:14%;">Jenis Cuti</th>
                    <th style="width:16%;">Tanggal Cuti</th>
                    <th style="width:7%;">Hari</th>
                    <th style="width:10%;">Status</th>
                    <th style="width:15%;">Keterangan</th>
                </tr>
            </thead>
            <tbody>
                @foreach($recap['pengajuan'] as $idx => $p)
                    <tr>
                        <td class="text-center">{{ $idx + 1 }}</td>
                        <td><strong>{{ $p->karyawan?->nama ?? '-' }}</strong></td>
                        <td>{{ $p->karyawan?->departemen?->nama_departemen ?? '-' }}</td>
                        <td>{{ $p->jenis_cuti }}</td>
                        <td class="text-center">{{ optional($p->tanggal_mulai)->format('d/m/Y') }} – {{ optional($p->tanggal_selesai)->format('d/m/Y') }}</td>
                        <td class="text-center">{{ $p->jumlah_hari }} Hr</td>
                        <td class="text-center">{{ $p->status ?: 'Pending' }}</td>
                        <td>{{ $p->keterangan ?: '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <table class="sig">
        <tr><td>Disusun Oleh (HRD),</td><td>Diperiksa Oleh,</td><td>Disetujui Oleh (Direktur),</td></tr>
        <tr><td class="sig-space"></td><td class="sig-space"></td><td class="sig-space"></td></tr>
        <tr style="font-weight:bold;"><td>( Bagian HRD )</td><td>( Manager / Kepala Unit )</td><td>( Direktur )</td></tr>
    </table>
</body>
</html>
