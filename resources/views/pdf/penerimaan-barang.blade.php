<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Penerimaan Barang - {{ $pb->no_penerimaan }}</title>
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

        .border {
            border: 1px solid #334155;
        }

        td,
        th {
            padding: 4.5px 6px;
            vertical-align: top;
        }

        .header-table {
            border: 1px solid #334155;
        }

        .header-table td {
            border: none;
            padding: 7px 8px;
            vertical-align: middle;
        }

        .company-name {
            font-size: 11.5px;
            font-weight: bold;
            color: #0f172a;
            letter-spacing: 0.2px;
            margin-bottom: 2px;
        }

        .company-info {
            font-size: 8px;
            color: #475569;
            line-height: 1.4;
        }

        .title {
            font-size: 11.5px;
            font-weight: bold;
            text-align: right;
            color: #1e3a8a;
            letter-spacing: 0.3px;
            line-height: 1.25;
        }

        .doc-subtitle {
            font-size: 8px;
            text-align: right;
            color: #64748b;
            margin-top: 2px;
        }

        .section {
            border: 1px solid #334155;
            margin-top: 8px;
        }

        .no-border td {
            border: none;
            padding: 3px 6px;
            font-size: 8.5px;
        }

        .meta-label {
            font-weight: bold;
            color: #334155;
        }

        .section-bar {
            border: 1px solid #334155;
            border-bottom: none;
            margin-top: 10px;
            background: #f1f5f9;
        }

        .section-bar th {
            text-align: center;
            font-size: 8.5px;
            font-weight: bold;
            letter-spacing: 0.5px;
            color: #1e293b;
            padding: 4.5px 6px;
        }

        .item-table th,
        .item-table td {
            border: 1px solid #334155;
            font-size: 8.5px;
            padding: 4.5px 5px;
        }

        .item-table th {
            text-align: center;
            background: #1f4e78;
            color: #ffffff;
            font-weight: bold;
            vertical-align: middle;
        }

        .item-table tbody tr:nth-child(even) td {
            background: #f8fafc;
        }

        .text-center {
            text-align: center;
        }

        .text-right {
            text-align: right;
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

        .sig-space {
            height: 46px;
        }

        footer {
            position: fixed;
            bottom: -4px;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 7.5px;
            color: #64748b;
        }

        .pagenum:before {
            content: counter(page);
        }

        .pagecount:before {
            content: counter(pages);
        }
    </style>
</head>
<body>
    {{-- HEADER --}}
    <table class="header-table">
        <tr>
            <td width="11%" style="text-align:center;">
                <img src="{{ public_path('images/logo.png') }}" width="48" alt="Logo TTC">
            </td>
            <td width="55%">
                <div class="company-name">PT. TEKNOGRAFI TRI CAWANASKA</div>
                <div class="company-info">
                    Pergudangan Sentra Singosari, Ardimulyo, Singosari, Malang<br>
                    Email: teknografitricawanaska@gmail.com | Telp: +62895 3391 07709
                </div>
            </td>
            <td width="34%">
                <div class="title">LAPORAN PENERIMAAN BARANG</div>
                <div class="doc-subtitle">{{ $pb->no_penerimaan }} · {{ \App\Support\TaxType::label($pb->resolved_tax_type) }}</div>
            </td>
        </tr>
    </table>

    {{-- INFORMASI --}}
    <table class="section no-border">
        <tr>
            <td width="20%" class="meta-label">No. Penerimaan</td>
            <td width="30%">: {{ $pb->no_penerimaan }}</td>
            <td width="18%" class="meta-label">Referensi (No. PO)</td>
            <td width="32%">: {{ $pb->purchaseOrder?->no_po ?? '-' }}</td>
        </tr>
        <tr>
            <td class="meta-label">Tgl. Penerimaan</td>
            <td>: {{ $pb->tanggal_terima ? \Carbon\Carbon::parse($pb->tanggal_terima)->format('d-m-Y') : '-' }}</td>
            <td class="meta-label">Status Pajak</td>
            <td>: {{ \App\Support\TaxType::label($pb->resolved_tax_type) }}</td>
        </tr>
        <tr>
            <td class="meta-label">Supplier</td>
            <td>: {{ $pb->purchaseOrder?->supplier?->nama_supplier ?? '-' }}</td>
            <td class="meta-label">No. Surat Jalan</td>
            <td>: {{ $pb->no_surat_jalan ?: '-' }}</td>
        </tr>
        <tr>
            <td class="meta-label">No. Pol / Pengirim</td>
            <td>
                : {{ $pb->nopol_kendaraan ?: '-' }}@if($pb->nama_pengirim) / {{ $pb->nama_pengirim }}@endif
            </td>
            <td class="meta-label">Keterangan</td>
            <td>: {{ $pb->catatan_pengiriman ?: '-' }}</td>
        </tr>
    </table>

    {{-- JUDUL ITEM --}}
    <table class="section-bar">
        <tr>
            <th>DATA ITEM PENERIMAAN</th>
        </tr>
    </table>

    {{-- TABEL ITEM --}}
    <table class="item-table">
        <thead>
            <tr>
                <th width="4%">No</th>
                <th width="13%">Kode</th>
                <th>Nama Item</th>
                <th width="9%">Qty PO</th>
                <th width="10%">Diterima Sblm</th>
                <th width="10%">Diterima</th>
                <th width="9%">Sisa</th>
                <th width="9%">Satuan</th>
                <th width="9%">LOT</th>
                <th width="10%">EXP</th>
            </tr>
        </thead>
        <tbody>
            @forelse($pb->items as $index => $row)
                @php
                    $poItem = $row->purchaseOrderItem;
                    $qtyPO = (float) ($poItem?->qty_po ?? 0);
                    $qtyTerima = (float) ($row->qty_terima ?? 0);
                    $qtySebelumnya = max(0, (float) ($poItem?->qty_received ?? 0) - $qtyTerima);
                    $sisa = max(0, $qtyPO - (float) ($poItem?->qty_received ?? 0));
                    $kodeItem = $poItem?->item?->kode_master_item ?: ($poItem?->item?->kode_material ?? '-');
                @endphp
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td>{{ $kodeItem }}</td>
                    <td>{{ $poItem?->item?->nama_master_item ?? '-' }}</td>
                    <td class="text-right">{{ number_format($qtyPO, 2) }}</td>
                    <td class="text-right">{{ number_format($qtySebelumnya, 2) }}</td>
                    <td class="text-right"><strong>{{ number_format($qtyTerima, 2) }}</strong></td>
                    <td class="text-right">{{ number_format($sisa, 2) }}</td>
                    <td class="text-center">{{ $poItem?->item?->satuan?->nama_satuan ?? '-' }}</td>
                    <td class="text-center">{{ $row->no_lot ?: '-' }}</td>
                    <td class="text-center">{{ $row->tgl_exp ? \Carbon\Carbon::parse($row->tgl_exp)->format('d-m-Y') : '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="text-center">Tidak ada data item.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{-- TANDA TANGAN --}}
    <table class="signature">
        <tr>
            <td width="50%">Pengirim,</td>
            <td width="50%">Penerima,</td>
        </tr>
        <tr>
            <td class="sig-space"></td>
            <td class="sig-space"></td>
        </tr>
        <tr>
            <td>(........................................)</td>
            <td>(........................................)</td>
        </tr>
    </table>

    {{-- FOOTER --}}
    <footer>
        Halaman <span class="pagenum"></span> / <span class="pagecount"></span>
    </footer>
</body>
</html>
