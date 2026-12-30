<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Produksi Harian - PT. Teknografi Tri Cawanaska</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 10mm 11mm;
        }
        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            font-size: 8.4px;
            color: #1e293b;
            margin: 0;
            padding: 0;
            line-height: 1.35;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        .no-border td {
            border: none;
            padding: 2px 3px;
        }
        .header-box {
            border: 1px solid #cbd5e1;
            padding: 7px 10px;
            margin-bottom: 9px;
        }
        .company-name {
            font-size: 11px;
            font-weight: bold;
            color: #1e3a5f;
        }
        .company-info {
            font-size: 7.5px;
            color: #475569;
            margin-top: 2px;
        }
        .doc-title {
            font-size: 11.5px;
            font-weight: bold;
            color: #1e3a5f;
            text-align: right;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .doc-meta {
            font-size: 7.8px;
            color: #334155;
            text-align: right;
            margin-top: 3px;
        }
        .kpi-table {
            margin-bottom: 10px;
        }
        .kpi-table td {
            border: 1px solid #cbd5e1;
            padding: 5px 8px;
            background: #f8fafc;
            width: 25%;
            vertical-align: top;
        }
        .kpi-lbl {
            font-size: 7.2px;
            color: #64748b;
            text-transform: uppercase;
        }
        .kpi-val {
            font-size: 10.5px;
            font-weight: bold;
            color: #0f172a;
            margin-top: 2px;
        }
        .kpi-sub {
            font-size: 7.2px;
            color: #475569;
            margin-top: 2px;
        }
        .section-title {
            font-size: 8.8px;
            font-weight: bold;
            color: #ffffff;
            background: #1e3a5f;
            padding: 4px 8px;
            margin-top: 8px;
            margin-bottom: 0;
        }
        .data-table th {
            background: #e2e8f0;
            color: #0f172a;
            font-weight: bold;
            font-size: 7.6px;
            padding: 4px 5px;
            border: 1px solid #cbd5e1;
            text-align: left;
        }
        .data-table td {
            padding: 4px 5px;
            border: 1px solid #cbd5e1;
            font-size: 7.8px;
            vertical-align: top;
        }
        .text-right { text-align: right !important; }
        .text-center { text-align: center !important; }
        .fw-bold { font-weight: bold; }
        .text-muted { color: #64748b; font-size: 7.1px; }
        .text-ok { color: #047857; font-weight: bold; }
        .text-warn { color: #b45309; font-weight: bold; }
        .text-danger { color: #b91c1c; font-weight: bold; }
        .sig-table {
            margin-top: 14px;
            page-break-inside: avoid;
        }
        .sig-table td {
            border: 1px solid #cbd5e1;
            text-align: center;
            padding: 5px 8px;
            width: 33.3%;
            vertical-align: top;
        }
        .sig-space {
            height: 36px;
        }
        .sig-line {
            border-top: 1px solid #334155;
            display: inline-block;
            min-width: 110px;
            padding-top: 2px;
            font-size: 7.5px;
            color: #475569;
        }
        .footer-note {
            margin-top: 8px;
            font-size: 7.1px;
            color: #64748b;
            text-align: right;
        }
    </style>
</head>
<body>
@php
    $period = $report['period'];
    $summary = $report['summary'];
    $st = $summary['by_station'];
    $entries = $report['entries'];
    $spkProgress = $report['spk_progress'];
    $fmtInt = fn ($n) => number_format((int) $n, 0, ',', '.');
    $startFmt = \Carbon\Carbon::parse($period['start'])->format('d/m/Y');
    $endFmt = \Carbon\Carbon::parse($period['end'])->format('d/m/Y');
    $periodLabel = $startFmt === $endFmt ? $startFmt : "{$startFmt} s/d {$endFmt}";
    $stationLabel = $period['station']
        ? \App\Services\Production\DailyProductionReportService::stationLabel($period['station'])
        : 'Semua Divisi (Printing, Die Making, Finishing)';
    $shiftLabel = $period['shift'] ?: 'Semua Shift';
@endphp

<div class="header-box">
    <table class="no-border">
        <tr>
            <td width="8%" class="text-center" style="vertical-align: middle;">
                @if (file_exists(public_path('images/logo.png')))
                    <img src="{{ public_path('images/logo.png') }}" width="42" alt="Logo TTC">
                @endif
            </td>
            <td width="48%" style="vertical-align: middle;">
                <div class="company-name">PT. TEKNOGRAFI TRI CAWANASKA</div>
                <div class="company-info">
                    Pergudangan Sentral Singosari, Ardimulyo, Singosari, Malang<br>
                    teknografitricawanaska@gmail.com | +62812 3339 0799
                </div>
            </td>
            <td width="44%" style="vertical-align: middle;">
                <div class="doc-title">Laporan Hasil Produksi Harian</div>
                <div class="doc-meta">
                    Periode: <strong>{{ $periodLabel }}</strong> | Divisi: <strong>{{ $stationLabel }}</strong><br>
                    Shift: <strong>{{ $shiftLabel }}</strong> | Dicetak: {{ now('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                </div>
            </td>
        </tr>
    </table>
</div>

<table class="kpi-table">
    <tr>
        <td>
            <div class="kpi-lbl">Total Laporan Masuk</div>
            <div class="kpi-val">{{ $fmtInt($summary['total_entries']) }} Laporan</div>
            <div class="kpi-sub">{{ $fmtInt($summary['parsial_count']) }} Parsial | {{ $fmtInt($summary['selesai_count']) }} Selesai | {{ $fmtInt($summary['spk_count']) }} SPK</div>
        </td>
        <td>
            <div class="kpi-lbl">Printing (Hasil Baik)</div>
            <div class="kpi-val">{{ $fmtInt($st['printing']['hasil_baik']) }} {{ $st['printing']['unit_suffix'] }}</div>
            <div class="kpi-sub">{{ $fmtInt($st['printing']['entries']) }} lap. | Waste {{ $fmtInt($st['printing']['waste_total']) }} {{ $st['printing']['unit_suffix'] }} ({{ number_format($st['printing']['waste_pct'], 1, ',', '.') }}%)</div>
        </td>
        <td>
            <div class="kpi-lbl">Die Making (Hasil Baik)</div>
            <div class="kpi-val">{{ $fmtInt($st['diemaking']['hasil_baik']) }} {{ $st['diemaking']['unit_suffix'] }}</div>
            <div class="kpi-sub">{{ $fmtInt($st['diemaking']['entries']) }} lap. | Waste {{ $fmtInt($st['diemaking']['waste_total']) }} {{ $st['diemaking']['unit_suffix'] }} ({{ number_format($st['diemaking']['waste_pct'], 1, ',', '.') }}%)</div>
        </td>
        <td>
            <div class="kpi-lbl">Finishing (Hasil Baik)</div>
            <div class="kpi-val">{{ $fmtInt($st['finishing']['hasil_baik']) }} {{ $st['finishing']['unit_suffix'] }}</div>
            <div class="kpi-sub">{{ $fmtInt($st['finishing']['entries']) }} lap. | Waste {{ $fmtInt($st['finishing']['waste_total']) }} {{ $st['finishing']['unit_suffix'] }} ({{ number_format($st['finishing']['waste_pct'], 1, ',', '.') }}%)</div>
        </td>
    </tr>
</table>

<div class="section-title">1. Rincian Log Hasil Produksi Harian / Parsial Per Divisi</div>
<table class="data-table">
    <thead>
        <tr>
            <th width="3%" class="text-center">No</th>
            <th width="9%">Tanggal / Shift</th>
            <th width="8%">Divisi</th>
            <th width="16%">No. SPK & Produk</th>
            <th width="12%">Mesin & Operator</th>
            <th width="12%">Proses</th>
            <th width="10%" class="text-right">Hasil Baik (Sesi)</th>
            <th width="12%" class="text-right">Akumulasi / Sisa</th>
            <th width="11%" class="text-right">Waste & Note</th>
            <th width="7%" class="text-center">Status</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($entries as $row)
            <tr>
                <td class="text-center">{{ $loop->iteration }}</td>
                <td>
                    <div class="fw-bold">{{ $row['tanggal_fmt'] }}</div>
                    <div class="text-muted">{{ $row['shift'] }} | #{{ $row['laporan_ke'] }}</div>
                    @if ($row['jam_kerja'])
                        <div class="text-muted">{{ $row['jam_kerja'] }}</div>
                    @endif
                </td>
                <td class="fw-bold">{{ $row['station_label'] }}</td>
                <td>
                    <div class="fw-bold">{{ $row['no_spk'] }}</div>
                    <div>{{ $row['produk'] }}</div>
                    <div class="text-muted">{{ $row['customer'] }}</div>
                </td>
                <td>
                    <div>{{ $row['mesin'] }}</div>
                    <div class="text-muted">{{ $row['operator'] }}</div>
                </td>
                <td>{{ $row['proses'] }}</td>
                <td class="text-right text-ok">{{ $fmtInt($row['hasil_baik']) }} {{ $row['satuan_unit'] }}</td>
                <td class="text-right">
                    <div class="fw-bold">{{ $fmtInt($row['akumulasi_baik']) }} {{ $row['satuan_unit'] }}</div>
                    @if ($row['sisa_target'] !== null)
                        <div class="text-muted">Sisa: {{ $fmtInt($row['sisa_target']) }} / {{ $fmtInt($row['target_spk']) }} ({{ $row['progress_pct'] }}%)</div>
                    @else
                        <div class="text-muted">Target: {{ $fmtInt($row['target_spk']) }} pcs</div>
                    @endif
                </td>
                <td class="text-right">
                    <div class="{{ $row['waste_total'] > 0 ? 'text-danger' : 'text-muted' }}">{{ $fmtInt($row['waste_total']) }} {{ $row['satuan_unit'] }}</div>
                    @if ($row['waste_notes'] !== '-')
                        <div class="text-muted">{{ $row['waste_notes'] }}</div>
                    @endif
                </td>
                <td class="text-center {{ $row['status_laporan'] === 'selesai' ? 'text-ok' : 'text-warn' }}">
                    {{ $row['status_laporan'] === 'selesai' ? 'Selesai' : 'Parsial' }}
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="10" class="text-center text-muted" style="padding: 12px;">Belum ada laporan hasil produksi pada periode ini.</td>
            </tr>
        @endforelse
    </tbody>
</table>

@if (! empty($spkProgress))
    <div class="section-title">2. Ringkasan Progres SPK Aktif pada Periode Ini</div>
    <table class="data-table">
        <thead>
            <tr>
                <th width="4%" class="text-center">No</th>
                <th width="22%">No. SPK & Produk</th>
                <th width="10%" class="text-right">Target SPK</th>
                <th width="14%" class="text-right">Printing</th>
                <th width="14%" class="text-right">Die Making</th>
                <th width="14%" class="text-right">Finishing</th>
                <th width="12%" class="text-right">Packing (FG)</th>
                <th width="10%" class="text-center">Status SPK</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($spkProgress as $sp)
                <tr>
                    <td class="text-center">{{ $loop->iteration }}</td>
                    <td>
                        <div class="fw-bold">{{ $sp['no_spk'] }}</div>
                        <div class="text-muted">{{ $sp['produk'] }} | {{ $sp['customer'] }}</div>
                    </td>
                    <td class="text-right fw-bold">{{ $fmtInt($sp['order_qty']) }} pcs</td>
                    @foreach (['printing', 'diemaking', 'finishing'] as $stKey)
                        @php $info = $sp[$stKey]; @endphp
                        <td class="text-right">
                            <div class="fw-bold">{{ $fmtInt($info['good']) }} {{ $info['unit_suffix'] }}</div>
                            <div class="text-muted">
                                @if ($info['count'] === 0)
                                    Belum mulai
                                @else
                                    {{ $info['status'] === 'selesai' ? 'Selesai' : 'Parsial' }} ({{ $info['count'] }}x)
                                @endif
                            </div>
                        </td>
                    @endforeach
                    <td class="text-right">
                        <div class="fw-bold">{{ $fmtInt($sp['total_packed']) }} pcs</div>
                        <div class="text-muted">{{ $sp['completion_rate'] }}%</div>
                    </td>
                    <td class="text-center {{ $sp['status_spk'] === 'FINISH' ? 'text-ok' : 'text-warn' }}">
                        {{ $sp['status_spk'] }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<table class="sig-table">
    <tr>
        <td>
            <div class="fw-bold">Dibuat Oleh</div>
            <div class="text-muted">Admin Produksi / PPIC</div>
            <div class="sig-space"></div>
            <div class="sig-line">{{ auth()->user()?->name ?: 'Admin Produksi' }}</div>
        </td>
        <td>
            <div class="fw-bold">Diperiksa Oleh</div>
            <div class="text-muted">Manager Produksi</div>
            <div class="sig-space"></div>
            <div class="sig-line">Manager Produksi</div>
        </td>
        <td>
            <div class="fw-bold">Diketahui Oleh</div>
            <div class="text-muted">Manager Operasional / Direksi</div>
            <div class="sig-space"></div>
            <div class="sig-line">Manager Operasional</div>
        </td>
    </tr>
</table>

<div class="footer-note">
    Dokumen dicetak otomatis dari ERP PT. Teknografi Tri Cawanaska | Laporan Produksi Harian (Parsial & Selesai)
</div>
</body>
</html>
