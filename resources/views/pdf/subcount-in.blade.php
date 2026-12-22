<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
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
th, td {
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
.no-border td {
    border: none;
    padding: 2.5px 4px;
    font-size: 8.5px;
}
.title {
    font-size: 12px;
    font-weight: bold;
    text-align: right;
    color: #047857;
    letter-spacing: 0.3px;
}
.subtitle {
    font-size: 8px;
    text-align: right;
    color: #64748b;
    margin-top: 2px;
}
.signature td {
    border: none;
    text-align: center;
    padding: 3px 6px;
    font-size: 8.5px;
}
thead {
    display: table-header-group;
}
tr {
    page-break-inside: avoid;
}
th {
    background: #1f4e78;
    color: #ffffff;
    font-size: 8.5px;
    font-weight: bold;
}
</style>
</head>
<body>

@php
    $resolvedOut = $subcountIn->resolved_subcount_out;
    $resolvedVendor = $subcountIn->resolved_supplier;
@endphp

<!-- HEADER -->
<div class="header-box">
    <table class="no-border">
        <tr>
            <td width="11%" align="center" style="vertical-align:middle;">
                <img src="{{ public_path('images/logo.png') }}" width="46">
            </td>
            <td width="57%" style="vertical-align:middle;">
                <h2 style="margin:0 0 2px 0; font-size: 11.5px; color:#0f172a;">PT. TEKNOGRAFI TRI CAWANASKA</h2>
                <span style="font-size:8px; color:#475569;">
                    Pergudangan Sentra Singosari, Ardimulyo, Singosari, Malang<br>
                    Email: teknografitricawanaska@gmail.com | Telp: +62895 3391 07709
                </span>
            </td>
            <td width="32%" style="vertical-align:middle;">
                <div class="title">SUBCOUNT IN</div>
                <div class="subtitle">Bukti Penerimaan Hasil Subcount / Maklon</div>
            </td>
        </tr>
    </table>
</div>

<!-- INFORMASI -->
<div class="header-box">
    <table class="no-border">
        <tr>
            <td width="22%"><b>No. Subcount In</b></td>
            <td width="3%">:</td>
            <td width="31%">{{ $subcountIn->no_subcount }}</td>
            <td width="18%"><b>Tanggal Terima</b></td>
            <td width="3%">:</td>
            <td width="23%">{{ \Carbon\Carbon::parse($subcountIn->tanggal_subcount)->format('d-m-Y') }}</td>
        </tr>
        <tr>
            <td><b>Vendor Subcount</b></td>
            <td>:</td>
            <td><b>{{ $resolvedVendor?->nama_supplier ?? '-' }}</b></td>
            <td><b>No. SJ Subcount Out</b></td>
            <td>:</td>
            <td>{{ $resolvedOut?->surat_jalan_subcount ?? '-' }}</td>
        </tr>
        <tr>
            <td><b>No. SJ Vendor</b></td>
            <td>:</td>
            <td>{{ $subcountIn->surat_jalan_pengiriman ?: '-' }}</td>
            <td><b>PIC Penerima</b></td>
            <td>:</td>
            <td>{{ $subcountIn->admin_produksi ?: '-' }}</td>
        </tr>
        @if($resolvedOut?->jenis_proses)
            <tr>
                <td><b>Jenis Proses</b></td>
                <td>:</td>
                <td colspan="4">{{ $resolvedOut->jenis_proses_label }}</td>
            </tr>
        @endif
        @if($subcountIn->keterangan)
            <tr>
                <td><b>Keterangan</b></td>
                <td>:</td>
                <td colspan="4">{{ $subcountIn->keterangan }}</td>
            </tr>
        @endif
    </table>
</div>

<!-- DATA ITEM -->
<div class="header-box">
    <h3 align="center" style="margin-top: 0; margin-bottom: 8px; font-size: 9px; letter-spacing: 0.5px;">DAFTAR ITEM DITERIMA</h3>
    <table>
        <thead>
            <tr>
                <th width="4%">No</th>
                <th width="15%">No. Subcount Out</th>
                <th width="20%">Item / SPK Asal</th>
                <th width="13%">Asal Terpakai</th>
                <th width="20%">Barang Diterima (Hasil)</th>
                <th width="14%">Hasil Bagus / Waste</th>
                <th width="14%">Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @foreach($subcountIn->items as $item)
                @php
                    $originLabel = $item->itemAsal?->nama_master_item
                        ?? ($item->spk
                            ? trim($item->spk->no_spk . ' — ' . ($item->spk->salesOrder?->itemable?->nama_barang ?? $item->spk->salesOrder?->product_name ?? ''), ' —')
                            : '-');

                    if (($item->tipe_hasil ?: 'material') === 'finish_good') {
                        $resultLabel = ($item->finishGoodItem?->nama_barang ?? '-') . ' (Finish Good)';
                    } else {
                        $resultLabel = ($item->itemHasil?->nama_master_item ?? '-') . ' (Material)';
                    }

                    $unitAsal = $item->satuanAsal?->nama_satuan ?? $item->itemAsal?->satuan?->nama_satuan ?? '';
                    $unitHasil = $item->satuanHasil?->nama_satuan ?? $item->itemHasil?->satuan?->nama_satuan ?? $unitAsal;
                    $asalDipakai = $item->effective_qty_asal_dipakai;
                    $waste = (float) ($item->qty_waste ?? 0);
                @endphp
                <tr>
                    <td align="center">{{ $loop->iteration }}</td>
                    <td>{{ $item->subcountOut?->surat_jalan_subcount ?? $resolvedOut?->surat_jalan_subcount ?? '-' }}</td>
                    <td>{{ $originLabel }}</td>
                    <td align="right">
                        {{ number_format($asalDipakai, 0, ',', '.') }}{{ $unitAsal ? ' ' . $unitAsal : '' }}
                        @if((float) $item->qty_dikirim > 0 && abs($asalDipakai - (float) $item->qty_dikirim) >= 0.01)
                            <br><span style="font-size:7.8px;color:#64748b;">(Kirim: {{ number_format((float) $item->qty_dikirim, 0, ',', '.') }})</span>
                        @endif
                    </td>
                    <td>{{ $resultLabel }}</td>
                    <td align="right">
                        <b>{{ number_format((float) $item->qty_diterima, 0, ',', '.') }}{{ $unitHasil ? ' ' . $unitHasil : '' }}</b>
                        @if($waste > 0)
                            <br><span style="font-size:7.8px;color:#b91c1c;">Waste: {{ number_format($waste, 0, ',', '.') }}{{ $unitHasil ? ' ' . $unitHasil : '' }}</span>
                        @endif
                    </td>
                    <td>{{ $item->keterangan ?: '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <br><br><br>

    <table class="signature">
        <tr>
            <td width="33%">PIC / Admin Produksi,</td>
            <td width="33%">Supervisor,</td>
            <td width="34%">Admin Mainstore,</td>
        </tr>
        <tr>
            <td height="52" style="vertical-align: bottom;">
                ( {{ $subcountIn->admin_produksi ?: '................................' }} )
            </td>
            <td height="52" style="vertical-align: bottom;">
                ( {{ $subcountIn->supervisor ?: '................................' }} )
            </td>
            <td height="52" style="vertical-align: bottom;">
                ( {{ $subcountIn->admin_mainstore ?: '................................' }} )
            </td>
        </tr>
    </table>
</div>

</body>
</html>
