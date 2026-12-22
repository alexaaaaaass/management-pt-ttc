<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $recap['title'] }}</title>
    <style>
        @page { margin: 16px 20px; size: A4 landscape; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 8px; color: #0f172a; margin: 0; padding: 0; }
        .kop { width: 100%; border-bottom: 2px solid #1f4e79; padding-bottom: 5px; margin-bottom: 8px; }
        .company { font-size: 11.5px; font-weight: bold; color: #1f4e79; }
        .sub { font-size: 7.5px; color: #475569; }
        .title { font-size: 11px; font-weight: bold; text-align: right; color: #1e3a8a; }
        .meta { font-size: 7.8px; text-align: right; color: #475569; }
        table.grid { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.grid th { background: #1f4e79; color: #fff; padding: 4px 4px; font-size: 7.5px; border: 1px solid #1f4e79; }
        table.grid td { border: 1px solid #cbd5e1; padding: 3.5px 4px; font-size: 7.8px; word-wrap: break-word; }
        .grand td { background: #1f4e79; color: #fff; font-weight: bold; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .sig { width: 100%; border-collapse: collapse; margin-top: 14px; }
        .sig td { width: 33.3%; text-align: center; font-size: 8px; }
        .sig-space { height: 42px; }
    </style>
</head>
<body>
@php
    $type = $recap['type'];
    $items = $recap['items'];
    $fmt = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
@endphp
    <table class="kop">
        <tr>
            <td style="width: 55px;">@if(! empty($logoBase64))<img src="{{ $logoBase64 }}" style="width: 48px;">@endif</td>
            <td>
                <div class="company">PT. TEKNOGRAFI TRI CAWANASKA</div>
                <div class="sub">Pergudangan Sentral Singosari, Ardimulyo, Singosari, Malang · Lampiran Rekapitulasi HRD</div>
            </td>
            <td>
                <div class="title">{{ strtoupper($recap['title']) }}</div>
                <div class="meta">
                    Periode: <strong>{{ $recap['periode_label'] }}</strong> |
                    Dept: <strong>{{ $recap['departemen_label'] }}</strong> |
                    Status: <strong>{{ $recap['status_label'] }}</strong> |
                    Jumlah: <strong>{{ $items->count() }} Data</strong>
                </div>
            </td>
        </tr>
    </table>

    @if($type === 'lembur')
        <table class="grid">
            <thead>
                <tr>
                    <th style="width:4%;">No</th>
                    <th style="width:12%;">Kode Lembur</th>
                    <th style="width:20%;">Nama Karyawan</th>
                    <th style="width:14%;">Departemen</th>
                    <th style="width:10%;">Tanggal</th>
                    <th style="width:11%;">Jam Kerja</th>
                    <th style="width:8%;">Durasi</th>
                    <th style="width:9%;">Status</th>
                    <th style="width:12%;">Keterangan</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $i => $it)
                    <tr>
                        <td class="text-center">{{ $i + 1 }}</td>
                        <td>{{ $it->kode_lembur }}</td>
                        <td><strong>{{ $it->karyawan?->nama ?? '-' }}</strong></td>
                        <td>{{ $it->karyawan?->departemen?->nama_departemen ?? '-' }}</td>
                        <td class="text-center">{{ $it->tanggal_lembur?->format('d/m/Y') ?? '-' }}</td>
                        <td class="text-center">{{ $it->jam_mulai }} – {{ $it->jam_selesai }}</td>
                        <td class="text-right" style="font-weight:bold;">{{ number_format((float) $it->durasi_lembur, 2, ',', '.') }} Jam</td>
                        <td class="text-center">{{ $it->status ?: 'Pending' }}</td>
                        <td>{{ $it->keterangan ?: '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center" style="padding:10px;">Tidak ada data lembur pada periode ini.</td></tr>
                @endforelse
                <tr class="grand">
                    <td colspan="6" class="text-center">TOTAL LEMBUR ({{ $items->count() }} PENGAJUAN)</td>
                    <td class="text-right">{{ number_format((float) $items->sum('durasi_lembur'), 2, ',', '.') }} Jam</td>
                    <td colspan="2"></td>
                </tr>
            </tbody>
        </table>
    @elseif($type === 'izin')
        <table class="grid">
            <thead>
                <tr>
                    <th style="width:4%;">No</th>
                    <th style="width:19%;">Nama Karyawan</th>
                    <th style="width:8%;">NIP</th>
                    <th style="width:13%;">Departemen</th>
                    <th style="width:10%;">Tanggal</th>
                    <th style="width:18%;">Jenis Izin / Scorsing</th>
                    <th style="width:9%;">Status</th>
                    <th style="width:19%;">Keterangan</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $i => $it)
                    <tr>
                        <td class="text-center">{{ $i + 1 }}</td>
                        <td><strong>{{ $it->karyawan?->nama ?? '-' }}</strong></td>
                        <td>{{ $it->karyawan?->nip ?: '-' }}</td>
                        <td>{{ $it->karyawan?->departemen?->nama_departemen ?? '-' }}</td>
                        <td class="text-center">{{ $it->tanggal_izin?->format('d/m/Y') ?? '-' }}</td>
                        <td>{{ \App\Models\Izin::JENIS_OPTIONS[$it->jenis_izin] ?? $it->jenis_izin }}</td>
                        <td class="text-center">{{ $it->status ?: 'Pending' }}</td>
                        <td>{{ $it->keterangan ?: '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center" style="padding:10px;">Tidak ada data izin/sakit/scorsing pada periode ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    @elseif($type === 'cuti')
        <table class="grid">
            <thead>
                <tr>
                    <th style="width:4%;">No</th>
                    <th style="width:20%;">Nama Karyawan</th>
                    <th style="width:14%;">Departemen</th>
                    <th style="width:14%;">Jenis Cuti</th>
                    <th style="width:16%;">Tanggal Cuti</th>
                    <th style="width:7%;">Hari</th>
                    <th style="width:10%;">Status</th>
                    <th style="width:15%;">Keterangan</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $i => $it)
                    <tr>
                        <td class="text-center">{{ $i + 1 }}</td>
                        <td><strong>{{ $it->karyawan?->nama ?? '-' }}</strong></td>
                        <td>{{ $it->karyawan?->departemen?->nama_departemen ?? '-' }}</td>
                        <td>{{ $it->jenis_cuti }}</td>
                        <td class="text-center">{{ $it->tanggal_mulai?->format('d/m/Y') }} – {{ $it->tanggal_selesai?->format('d/m/Y') }}</td>
                        <td class="text-center" style="font-weight:bold;">{{ $it->jumlah_hari }} Hr</td>
                        <td class="text-center">{{ $it->status ?: 'Pending' }}</td>
                        <td>{{ $it->keterangan ?: '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center" style="padding:10px;">Tidak ada pengajuan cuti pada periode ini.</td></tr>
                @endforelse
                <tr class="grand">
                    <td colspan="5" class="text-center">TOTAL ({{ $items->count() }} PENGAJUAN)</td>
                    <td class="text-center">{{ $items->sum('jumlah_hari') }} Hr</td>
                    <td colspan="2"></td>
                </tr>
            </tbody>
        </table>
    @elseif($type === 'bonus')
        <table class="grid">
            <thead>
                <tr>
                    <th style="width:5%;">No</th>
                    <th style="width:24%;">Nama Karyawan</th>
                    <th style="width:16%;">Departemen</th>
                    <th style="width:11%;">Periode</th>
                    <th style="width:12%;">Tanggal Bonus</th>
                    <th style="width:15%;">Nilai Bonus</th>
                    <th style="width:17%;">Keterangan</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $i => $it)
                    <tr>
                        <td class="text-center">{{ $i + 1 }}</td>
                        <td><strong>{{ $it->karyawan?->nama ?? '-' }}</strong></td>
                        <td>{{ $it->karyawan?->departemen?->nama_departemen ?? '-' }}</td>
                        <td class="text-center">{{ $it->periode ?: '-' }}</td>
                        <td class="text-center">{{ $it->tanggal_bonus?->format('d/m/Y') ?? '-' }}</td>
                        <td class="text-right" style="font-weight:bold;color:#065f46;">{{ $fmt($it->nilai_bonus) }}</td>
                        <td>{{ $it->keterangan ?: '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center" style="padding:10px;">Tidak ada data bonus pada periode ini.</td></tr>
                @endforelse
                <tr class="grand">
                    <td colspan="5" class="text-center">TOTAL BONUS ({{ $items->count() }} DATA)</td>
                    <td class="text-right">{{ $fmt($items->sum('nilai_bonus')) }}</td>
                    <td></td>
                </tr>
            </tbody>
        </table>
    @elseif($type === 'pot_tunjangan')
        <table class="grid">
            <thead>
                <tr>
                    <th style="width:4%;">No</th>
                    <th style="width:21%;">Nama Karyawan</th>
                    <th style="width:14%;">Departemen</th>
                    <th style="width:10%;">Periode</th>
                    <th style="width:11%;">Pot. Jabatan</th>
                    <th style="width:11%;">Pot. Komp.</th>
                    <th style="width:11%;">Pot. Intensif</th>
                    <th style="width:11%;">Total Pot.</th>
                    <th style="width:7%;">Ket.</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $i => $it)
                    <tr>
                        <td class="text-center">{{ $i + 1 }}</td>
                        <td><strong>{{ $it->karyawan?->nama ?? '-' }}</strong></td>
                        <td>{{ $it->karyawan?->departemen?->nama_departemen ?? '-' }}</td>
                        <td class="text-center">{{ $it->periode_payroll ?: '-' }}</td>
                        <td class="text-right">{{ $fmt($it->potongan_jabatan) }}</td>
                        <td class="text-right">{{ $fmt($it->potongan_kompetensi) }}</td>
                        <td class="text-right">{{ $fmt($it->potongan_intensif) }}</td>
                        <td class="text-right" style="font-weight:bold;color:#991b1b;">{{ $fmt($it->total_potongan) }}</td>
                        <td>{{ $it->keterangan ?: '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center" style="padding:10px;">Tidak ada data potongan tunjangan pada periode ini.</td></tr>
                @endforelse
                <tr class="grand">
                    <td colspan="4" class="text-center">TOTAL POTONGAN ({{ $items->count() }} DATA)</td>
                    <td class="text-right">{{ $fmt($items->sum('potongan_jabatan')) }}</td>
                    <td class="text-right">{{ $fmt($items->sum('potongan_kompetensi')) }}</td>
                    <td class="text-right">{{ $fmt($items->sum('potongan_intensif')) }}</td>
                    <td class="text-right">{{ $fmt($items->sum('total_potongan')) }}</td>
                    <td></td>
                </tr>
            </tbody>
        </table>
    @else
        <table class="grid">
            <thead>
                <tr>
                    <th style="width:4%;">No</th>
                    <th style="width:13%;">No. Bukti</th>
                    <th style="width:17%;">Nama Karyawan</th>
                    <th style="width:13%;">Departemen</th>
                    <th style="width:10%;">Tgl Pengajuan</th>
                    <th style="width:12%;">Nilai Pinjaman</th>
                    <th style="width:11%;">Total Terbayar</th>
                    <th style="width:11%;">Sisa</th>
                    <th style="width:9%;">Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $i => $it)
                    @php
                        $byr = (float) ($it->pembayaran?->sum('nominal_pembayaran') ?? 0);
                        $ss = max(0.0, (float) $it->nilai_pinjaman - $byr);
                    @endphp
                    <tr>
                        <td class="text-center">{{ $i + 1 }}</td>
                        <td>{{ $it->nomor_bukti }}</td>
                        <td><strong>{{ $it->karyawan?->nama ?? '-' }}</strong></td>
                        <td>{{ $it->karyawan?->departemen?->nama_departemen ?? '-' }}</td>
                        <td class="text-center">{{ $it->tanggal_pengajuan?->format('d/m/Y') ?? '-' }}</td>
                        <td class="text-right">{{ $fmt($it->nilai_pinjaman) }}</td>
                        <td class="text-right">{{ $fmt($byr) }}</td>
                        <td class="text-right" style="font-weight:bold;">{{ $fmt($ss) }}</td>
                        <td class="text-center">{{ $it->status ?: 'Pending' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center" style="padding:10px;">Tidak ada data pada periode ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif

    <table class="sig">
        <tr><td>Disusun Oleh (HRD),</td><td>Diperiksa Oleh,</td><td>Disetujui Oleh (Direktur),</td></tr>
        <tr><td class="sig-space"></td><td class="sig-space"></td><td class="sig-space"></td></tr>
        <tr style="font-weight:bold;"><td>( Bagian HRD )</td><td>( Kepala Unit / Keuangan )</td><td>( Direktur )</td></tr>
    </table>
</body>
</html>
