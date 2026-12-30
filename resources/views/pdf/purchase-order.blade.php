<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Purchase Order - {{ $po->no_po }}</title>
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

        tr {
            page-break-inside: avoid;
            page-break-after: auto;
        }

        thead {
            display: table-header-group;
        }

        tfoot {
            display: table-footer-group;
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
            font-size: 10.5px;
            font-weight: bold;
            color: #1e3a8a;
            letter-spacing: 0.4px;
        }

        .title-number {
            margin-top: 3px;
            font-size: 10px;
            font-weight: bold;
            color: #0f172a;
        }

        .title-sub {
            margin-top: 2px;
            font-size: 7.8px;
            color: #475569;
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

        th,
        td {
            border: 1px solid #334155;
            padding: 4.5px 6px;
            font-size: 8.5px;
            vertical-align: top;
        }

        th {
            background: #1f4e78;
            color: #ffffff;
            font-weight: bold;
            text-align: center;
        }

        .no-border td {
            border: none;
            padding: 2.5px 4px;
        }

        .meta-label {
            font-weight: bold;
            color: #334155;
        }

        .summary-table {
            margin-top: 8px;
        }

        .summary-table td {
            padding: 4px 6px;
            font-size: 8.5px;
        }

        .grand-row td {
            background: #f1f5f9;
            font-weight: bold;
            color: #0f172a;
        }

        .note-box {
            margin-top: 8px;
            font-size: 8.3px;
            color: #334155;
        }

        .note-box p {
            margin: 2px 0;
        }

        .signature {
            margin-top: 24px;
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

<!-- HEADER -->
<div class="header-box">
    <table class="no-border">
        <tr>
            <td width="11%" style="text-align:center; vertical-align:middle;">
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
                    <div class="title-label">PURCHASE ORDER</div>
                    <div class="title-number">{{ $po->no_po }}</div>
                    <div class="title-sub">{{ \App\Support\TaxType::label($po->resolved_tax_type) }}</div>
                </div>
            </td>
        </tr>
    </table>
</div>

<!-- INFORMASI PO -->
<div class="header-box">
    <table class="no-border">
        <tr>
            <td width="16%" class="meta-label">No. PO</td>
            <td width="34%">: {{ $po->no_po }}</td>
            <td width="16%" class="meta-label">Supplier</td>
            <td width="34%">: <strong>{{ $po->supplier?->nama_supplier ?? '-' }}</strong></td>
        </tr>
        <tr>
            <td class="meta-label">No. PR</td>
            <td>: {{ $po->purchaseRequest?->nomor_pr ?? '-' }}</td>
            <td class="meta-label">ETA</td>
            <td>: {{ $po->eta ? \Carbon\Carbon::parse($po->eta)->format('d-m-Y') : '-' }}</td>
        </tr>
        <tr>
            <td class="meta-label">Tanggal PO</td>
            <td>: {{ $po->po_date ? \Carbon\Carbon::parse($po->po_date)->format('d-m-Y') : '-' }}</td>
            <td class="meta-label">Currency / Pajak</td>
            <td>: {{ $po->currency ?: 'IDR' }} · {{ \App\Support\TaxType::label($po->resolved_tax_type) }}</td>
        </tr>
    </table>
</div>

<!-- DATA ITEM -->
<div class="header-box">
    <div class="section-heading">DATA ITEM</div>

    <table>
        <thead>
            <tr>
                <th width="5%">No</th>
                <th>Item</th>
                <th width="10%">Qty</th>
                <th width="10%">Satuan</th>
                <th width="16%">Harga</th>
                <th width="9%">Diskon</th>
                <th width="18%">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($po->items as $item)
                <tr>
                    <td align="center">{{ $loop->iteration }}</td>
                    <td>{{ $item->item?->nama_master_item ?? '-' }}</td>
                    <td align="right">{{ number_format((float) $item->qty_po, 0, ',', '.') }}</td>
                    <td align="center">{{ $item->satuan ?: ($item->item?->satuan?->nama_satuan ?? '-') }}</td>
                    <td align="right">Rp {{ number_format((float) $item->price, 0, ',', '.') }}</td>
                    <td align="center">{{ $item->discount }}%</td>
                    <td align="right">Rp {{ number_format((float) $item->total, 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @php
        $subtotal = (float) $po->items->sum('total');
        $ppnPercent = (float) ($po->ppn ?? 0);
        $ppnNominal = round($subtotal * ($ppnPercent / 100), 2);
        $ongkir = (float) ($po->ongkir ?? 0);
        $dp = (float) ($po->dp ?? 0);
        $grandTotal = $subtotal + $ppnNominal + $ongkir - $dp;
        $ppnLabel = rtrim(rtrim(number_format($ppnPercent, 2, ',', '.'), '0'), ',');
    @endphp

    <table class="summary-table">
        <tr>
            <td width="78%" align="right"><b>Subtotal</b></td>
            <td align="right">Rp {{ number_format($subtotal, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td align="right"><b>PPN ({{ $ppnLabel }}%)</b></td>
            <td align="right">Rp {{ number_format($ppnNominal, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td align="right"><b>Ongkir</b></td>
            <td align="right">Rp {{ number_format($ongkir, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td align="right"><b>DP</b></td>
            <td align="right">Rp {{ number_format($dp, 0, ',', '.') }}</td>
        </tr>
        <tr class="grand-row">
            <td align="right">GRAND TOTAL</td>
            <td align="right">Rp {{ number_format($grandTotal, 0, ',', '.') }}</td>
        </tr>
    </table>
</div>

@php $hasNotes = $po->items->contains(fn ($it) => filled($it->catatan)); @endphp
@if($hasNotes)
    <div class="note-box">
        <b>NOTE :</b>
        @foreach($po->items as $item)
            @if($item->catatan)
                <p>{{ $loop->iteration }}. {{ $item->catatan }}</p>
            @endif
        @endforeach
    </div>
@endif

@php
    $poSig = $po->getDigitalSignatureRenderData('primary');
@endphp
<table class="signature">
    <tr>
        <td width="33%">Dibuat Oleh,</td>
        <td width="33%">Diperiksa Oleh,</td>
        <td width="34%">Disetujui Oleh,</td>
    </tr>
    <tr>
        <td style="height:48px;"></td>
        <td style="height:48px;"></td>
        <td style="height:48px; vertical-align: middle;">
            @if($poSig['approved'])
                @include('pdf.partials.digital-signature-inline', [
                    'sig'       => $poSig,
                    'mode'      => 'cell',
                    'maxHeight' => 42,
                    'maxWidth'  => 140,
                ])
            @endif
        </td>
    </tr>
    <tr>
        <td>(.............................)</td>
        <td>(.............................)</td>
        <td>
            @if($poSig['approved'] && $poSig['name'])
                <div style="font-weight: bold;">( {{ $poSig['name'] }} )</div>
                @if(! empty($poSig['title']))
                    <div style="font-size: 7.5px; color: #334155;">{{ $poSig['title'] }}</div>
                @endif
                @if(! empty($poSig['approved_at']))
                    <div style="font-size: 7px; color: #475569;">Disetujui {{ $poSig['approved_at']->format('d/m/Y H:i') }}</div>
                @endif
            @else
                (.............................)
            @endif
        </td>
    </tr>
</table>

</body>
</html>
