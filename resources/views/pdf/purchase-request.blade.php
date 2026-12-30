<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Purchase Request - {{ $pr->nomor_pr }}</title>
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

        .note-box {
            margin-top: 10px;
            font-size: 8.3px;
            color: #334155;
        }

        .note-box p {
            margin: 2px 0;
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
                    <div class="title-label">PURCHASE REQUEST</div>
                    <div class="title-number">{{ $pr->nomor_pr }}</div>
                    <div class="title-sub">
                        {{ $pr->tanggal_pr ? \Carbon\Carbon::parse($pr->tanggal_pr)->format('d-m-Y') : '-' }}
                        · {{ \App\Support\TaxType::label($pr->resolved_tax_type) }}
                    </div>
                </div>
            </td>
        </tr>
    </table>
</div>

<div class="header-box">
    <div class="section-heading">DATA ITEM PENGAJUAN</div>

    <table>
        <thead>
            <tr>
                <th width="6%">No</th>
                <th>Item</th>
                <th width="14%">Qty</th>
                <th width="14%">Satuan</th>
                <th width="16%">ETA</th>
            </tr>
        </thead>
        <tbody>
            @foreach($pr->items as $item)
                <tr>
                    <td align="center">{{ $loop->iteration }}</td>
                    <td>{{ $item->item?->nama_master_item ?? '-' }}</td>
                    <td align="right">{{ number_format((float) $item->qty, 0, ',', '.') }}</td>
                    <td align="center">{{ $item->satuan ?: ($item->item?->satuan?->nama_satuan ?? '-') }}</td>
                    <td align="center">{{ $item->eta ? \Carbon\Carbon::parse($item->eta)->format('d-m-Y') : '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @php $hasNotes = $pr->items->contains(fn ($it) => filled($it->catatan)); @endphp
    @if($hasNotes)
        <div class="note-box">
            <b>NOTE :</b>
            @foreach($pr->items as $item)
                @if(filled($item->catatan))
                    <p>{{ $loop->iteration }}. {{ $item->catatan }}</p>
                @endif
            @endforeach
        </div>
    @endif

    @php
        $prSig = $pr->getDigitalSignatureRenderData('primary');
    @endphp
    <table class="signature">
        <tr>
            <td width="50%">Dibuat Oleh,</td>
            <td width="50%">Disetujui Oleh,</td>
        </tr>
        <tr>
            <td style="height:48px;"></td>
            <td style="height:48px; vertical-align: middle;">
                @if($prSig['approved'])
                    @include('pdf.partials.digital-signature-inline', [
                        'sig'       => $prSig,
                        'mode'      => 'cell',
                        'maxHeight' => 42,
                        'maxWidth'  => 140,
                    ])
                @endif
            </td>
        </tr>
        <tr>
            <td>(........................................)</td>
            <td>
                @if($prSig['approved'] && $prSig['name'])
                    <div style="font-weight: bold;">( {{ $prSig['name'] }} )</div>
                    @if(! empty($prSig['title']))
                        <div style="font-size: 7.5px; color: #334155;">{{ $prSig['title'] }}</div>
                    @endif
                    @if(! empty($prSig['approved_at']))
                        <div style="font-size: 7px; color: #475569;">Disetujui {{ $prSig['approved_at']->format('d/m/Y H:i') }}</div>
                    @endif
                @else
                    (........................................)
                @endif
            </td>
        </tr>
    </table>
</div>

</body>
</html>
