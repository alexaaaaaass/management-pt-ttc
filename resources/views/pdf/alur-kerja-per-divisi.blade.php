<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Panduan Alur Kerja ERP Per Divisi - {{ $scope }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; line-height: 1.4; }
        h1 { font-size: 15px; margin: 0 0 3px; color: #0f172a; }
        .meta { font-size: 9px; color: #64748b; margin-bottom: 12px; border-bottom: 1.5px solid #2563eb; padding-bottom: 6px; }
        .chain-box { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px 10px; margin-bottom: 12px; }
        .chain-title { font-weight: bold; font-size: 10.5px; color: #1d4ed8; margin-bottom: 5px; }
        table.chain-tbl { width: 100%; border-collapse: collapse; }
        table.chain-tbl td { padding: 3px 5px; border: 1px solid #e2e8f0; font-size: 9px; vertical-align: top; }
        .div-section { page-break-inside: avoid; border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px 12px; margin-bottom: 12px; }
        .div-header { font-size: 12px; font-weight: bold; color: #0f172a; margin-bottom: 2px; }
        .div-role { font-size: 8.5px; color: #2563eb; font-weight: bold; }
        .div-summary { font-size: 9.5px; color: #475569; margin: 4px 0 8px; }
        .io-box { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        .io-box td { width: 50%; border: 1px solid #e2e8f0; background: #f8fafc; padding: 5px 7px; vertical-align: top; font-size: 9px; }
        .steps-tbl { width: 100%; border-collapse: collapse; margin-top: 4px; }
        .steps-tbl th { background: #1e3a8a; color: #ffffff; text-align: left; padding: 4px 6px; font-size: 9px; }
        .steps-tbl td { border: 1px solid #e2e8f0; padding: 5px 6px; vertical-align: top; font-size: 9px; }
        .rule-box { background: #fffbeb; border: 1px solid #fcd34d; border-radius: 4px; padding: 6px 8px; margin-top: 7px; font-size: 9px; }
        .rule-box ul { margin: 3px 0 0; padding-left: 15px; }
    </style>
</head>
<body>
    <h1>PANDUAN ALUR KERJA &amp; SOP SISTEM ERP PT TTC</h1>
    <div class="meta">Cakupan: <strong>{{ $scope }}</strong> &nbsp;|&nbsp; Dicetak: {{ $printedAt }}</div>

    <div class="chain-box">
        <div class="chain-title">Alur Besar Lintas Divisi (End-to-End)</div>
        <table class="chain-tbl">
            @foreach (array_chunk($chain, 4) as $row)
                <tr>
                    @foreach ($row as $c)
                        <td>
                            <strong>{{ $c['step'] }}. {{ $c['division'] }}</strong><br>
                            {{ $c['doc'] }}
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    </div>

    @foreach ($divisions as $div)
        <div class="div-section">
            <div class="div-header">{{ $div['name'] }} <span class="div-role">({{ $div['role_badge'] }})</span></div>
            <div class="div-summary">{{ $div['summary'] }}</div>

            <table class="io-box">
                <tr>
                    <td><strong>Input Diterima:</strong><br>{{ $div['handoff_in'] }}</td>
                    <td><strong>Output / Serah Terima:</strong><br>{{ $div['handoff_out'] }}</td>
                </tr>
            </table>

            <table class="steps-tbl">
                <thead>
                    <tr>
                        <th style="width:22px;">No</th>
                        <th style="width:140px;">Langkah &amp; Menu</th>
                        <th>Penjelasan Kerja</th>
                        <th style="width:120px;">Hasil / Output</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($div['steps'] as $s)
                        <tr>
                            <td style="text-align:center;"><strong>{{ $s['no'] }}</strong></td>
                            <td>
                                <strong>{{ $s['title'] }}</strong><br>
                                <span style="color:#2563eb;">{{ $s['menu'] }}</span>
                            </td>
                            <td>{{ $s['detail'] }}</td>
                            <td>{{ $s['output'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            @if (! empty($div['rules']))
                <div class="rule-box">
                    <strong>Aturan Penting:</strong>
                    <ul>
                        @foreach ($div['rules'] as $r)
                            <li>{{ $r }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    @endforeach
</body>
</html>
