<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>IMR - {{ $imr->no_imr }}</title>
    <style>
        @page {
            margin: 18px 24px;
        }

        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            font-size: 8.8px;
            color: #111827;
            line-height: 1.38;
            margin: 0;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            border: 1px solid #334155;
            padding: 4.5px 6px;
            font-size: 8.5px;
            vertical-align: top;
        }

        .header-box {
            border: 1px solid #334155;
            padding: 8px 10px;
            margin-bottom: 10px;
        }

        .company-name {
            font-size: 11.5px;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 2px 0;
        }

        .company-info {
            font-size: 8px;
            color: #475569;
            line-height: 1.4;
        }

        .title {
            background: #eef4fc;
            border: 1px solid #bfdbfe;
            border-radius: 5px;
            padding: 6px 8px;
            text-align: center;
        }

        .title-label {
            font-size: 8.5px;
            font-weight: bold;
            letter-spacing: 0.6px;
            color: #1e3a8a;
        }

        .title-number {
            margin-top: 3px;
            font-size: 11px;
            font-weight: bold;
            color: #0f172a;
        }

        .title-sub {
            margin-top: 2px;
            font-size: 7.8px;
            color: #475569;
        }

        .blue {
            background: #1f4e78;
            color: #ffffff;
        }

        .blue th {
            background: #1f4e78;
            color: #ffffff;
            text-align: center;
            font-weight: bold;
        }

        .section-heading {
            text-align: center;
            font-size: 9px;
            font-weight: bold;
            letter-spacing: 0.5px;
            color: #1e293b;
            margin: 0 0 7px 0;
            text-transform: uppercase;
        }

        .sub-heading {
            font-size: 8.8px;
            font-weight: bold;
            text-align: left;
            color: #1e293b;
            margin: 10px 0 4px 0;
        }

        .text-center {
            text-align: center;
        }

        .no-border td {
            border: none;
            padding: 2.5px 4px;
        }

        .meta-label {
            font-weight: bold;
            color: #334155;
            background: #f8fafc;
        }

        .signature {
            margin-top: 28px;
        }

        .signature td {
            border: none;
            text-align: center;
            font-size: 8.5px;
            padding: 3px 6px;
        }
    </style>
</head>
<body>

<div class="header-box">
    <table class="no-border">
        <tr>
            <td width="11%" class="text-center" style="vertical-align:middle;">
                <img src="{{ public_path('images/logo.png') }}" width="46" alt="Logo TTC">
            </td>
            <td width="57%" style="vertical-align:middle;">
                <div class="company-name">PT. TEKNOGRAFI TRI CAWANASKA</div>
                <div class="company-info">
                    Pergudangan Sentra Singosari, Ardimulyo, Singosari, Malang<br>
                    Email: teknografitricawanaska@gmail.com | Telp: +62895 3391 07709
                </div>
            </td>
            <td width="32%" style="vertical-align:middle;">
                <div class="title">
                    <div class="title-label">IMR {{ strtoupper($imr->stasiun_label ?? 'PRINTING') }}</div>
                    <div class="title-number">{{ $imr->no_imr }}</div>
                    <div class="title-sub">{{ \App\Support\TaxType::label($imr->resolved_tax_type) }}</div>
                </div>
            </td>
        </tr>
    </table>
</div>

<div class="header-box">
    <table>
        <tr>
            <td width="20%" class="meta-label">Tanggal Permintaan</td>
            <td width="30%">{{ \Carbon\Carbon::parse($imr->tanggal_request)->format('d-m-Y') }}</td>
            <td width="18%" class="meta-label">Departemen</td>
            <td width="32%">{{ $imr->departemen?->nama_departemen ?? '-' }}</td>
        </tr>
        <tr>
            <td class="meta-label">No. SPK</td>
            <td>{{ $imr->spk?->no_spk ?? '-' }}</td>
            <td class="meta-label">Status / Pajak</td>
            <td>{{ $imr->status }} · {{ \App\Support\TaxType::label($imr->resolved_tax_type) }}</td>
        </tr>
    </table>
</div>

<div class="header-box">
    <div class="section-heading">DETAIL MATERIAL</div>

    <table>
        <thead>
            <tr class="blue">
                <th width="5%">No</th>
                <th width="15%">Kode Item</th>
                <th>Nama Material</th>
                <th width="12%">Qty Request</th>
                <th width="10%">Satuan</th>
                <th width="26%">Catatan</th>
            </tr>
        </thead>
        <tbody>
            @foreach($imr->items as $item)
                <tr>
                    <td align="center">{{ $loop->iteration }}</td>
                    <td>{{ $item->item?->kode_master_item ?? '-' }}</td>
                    <td>{{ $item->item?->nama_master_item ?? '-' }}</td>
                    <td align="right">{{ number_format((float) $item->qty_request, 2) }}</td>
                    <td align="center">{{ $item->item?->satuan?->nama_satuan ?? '-' }}</td>
                    <td>{{ $item->catatan ?: '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if($imr->request_plate)
        <div class="sub-heading">Plate Cetak (Rak Pra Cetak)</div>
        <table>
            <thead>
                <tr class="blue">
                    <th width="18%">Kode Arsip</th>
                    <th>Nama Plate / Produk</th>
                    <th width="14%">Jumlah Plate</th>
                    <th width="20%">Lokasi Rak</th>
                    <th width="22%">Status / Penerima</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>{{ $imr->plateArchive?->kode_arsip ?: '-' }}</td>
                    <td>{{ $imr->pracetakProcess?->nama_plat ?: ($imr->plateArchive?->nama_plat ?: '-') }}</td>
                    <td align="center">{{ $imr->plate_qty_requested }} Lembar</td>
                    <td>{{ $imr->pracetakProcess?->lokasi_simpan_plate ?: ($imr->plateArchive?->lokasi_rak ?: '-') }}</td>
                    <td>
                        @if($imr->plate_issued_at)
                            Diserahkan ke {{ $imr->plate_received_by }} ({{ $imr->plate_issued_at->format('d-m-Y H:i') }})
                        @elseif($imr->plate_approved)
                            Disetujui (Siap Keluar)
                        @else
                            Menunggu Approval
                        @endif
                    </td>
                </tr>
            </tbody>
        </table>
        @if($imr->plate_notes)
            <p style="margin-top:5px; font-size:8.3px;"><b>Catatan Plate:</b> {{ $imr->plate_notes }}</p>
        @endif
    @endif

    @if($imr->items->whereNotNull('catatan')->count())
        <div style="margin-top:8px; font-size:8.3px;">
            <b>Catatan :</b>
            @foreach($imr->items as $item)
                @if($item->catatan)
                    <p style="margin:2px 0;">{{ $loop->iteration }}. {{ $item->catatan }}</p>
                @endif
            @endforeach
        </div>
    @endif

    <table class="signature">
        <tr>
            <td width="33%">Diajukan Oleh,</td>
            <td width="33%">Disetujui Oleh,</td>
            <td width="34%">Gudang,</td>
        </tr>
        <tr>
            <td style="height:48px;"></td>
            <td style="height:48px;"></td>
            <td style="height:48px;"></td>
        </tr>
        <tr>
            <td>(.................................)</td>
            <td>(.................................)</td>
            <td>(.................................)</td>
        </tr>
    </table>
</div>

</body>
</html>
