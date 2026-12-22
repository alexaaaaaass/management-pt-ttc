<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Rekapitulasi Payroll Borongan</title>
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
@php $fmt = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.'); @endphp
    <table class="kop">
        <tr>
            <td style="width: 55px;">@if(! empty($logoBase64))<img src="{{ $logoBase64 }}" style="width: 48px;">@endif</td>
            <td>
                <div class="company">PT. TEKNOGRAFI TRI CAWANASKA</div>
                <div class="sub">Pergudangan Sentral Singosari, Ardimulyo, Singosari, Malang · Rekapitulasi Payroll Pekerja Borongan</div>
            </td>
            <td>
                <div class="title">REKAPITULASI PAYROLL BORONGAN</div>
                <div class="meta">
                    Periode: <strong>{{ $recap['periode_label'] }}</strong> |
                    Status: <strong>{{ $recap['status_label'] }}</strong> |
                    Total: <strong>{{ $recap['summary']['jumlah_batch'] }} Batch ({{ $recap['summary']['total_pekerja'] }} Baris Pekerja)</strong>
                </div>
            </td>
        </tr>
    </table>

    <table class="grid">
        <thead>
            <tr>
                <th style="width:4%;">No</th>
                <th style="width:13%;">Kode Bukti</th>
                <th style="width:8%;">Periode</th>
                <th style="width:16%;">Rentang Kerja</th>
                <th style="width:7%;">Pekerja</th>
                <th style="width:13%;">Upah Borongan</th>
                <th style="width:11%;">Tunjangan</th>
                <th style="width:10%;">Potongan</th>
                <th style="width:10%;">Grand Total</th>
                <th style="width:8%;">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($recap['batches'] as $i => $b)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td><strong>{{ $b->kode_bukti }}</strong></td>
                    <td class="text-center">{{ $b->periode ?: '-' }}</td>
                    <td class="text-center">{{ $b->tanggal_mulai?->format('d/m/Y') ?? '-' }} s/d {{ $b->tanggal_selesai?->format('d/m/Y') ?? '-' }}</td>
                    <td class="text-center">{{ $b->items->count() }} Org</td>
                    <td class="text-right">{{ $fmt($b->total_gaji_borongan) }}</td>
                    <td class="text-right">{{ $fmt($b->total_tunjangan) }}</td>
                    <td class="text-right">{{ $fmt($b->total_potongan) }}</td>
                    <td class="text-right" style="font-weight:bold;color:#065f46;">{{ $fmt($b->grand_total) }}</td>
                    <td class="text-center">{{ $b->status }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="text-center" style="padding:12px;">Belum ada batch payroll borongan pada periode ini.</td></tr>
            @endforelse
            <tr class="grand">
                <td colspan="4" class="text-center">TOTAL KESELURUHAN ({{ $recap['summary']['jumlah_batch'] }} BATCH)</td>
                <td class="text-center">{{ $recap['summary']['total_pekerja'] }} Org</td>
                <td class="text-right">{{ $fmt($recap['summary']['upah_borongan']) }}</td>
                <td class="text-right">{{ $fmt($recap['summary']['tunjangan']) }}</td>
                <td class="text-right">{{ $fmt($recap['summary']['potongan']) }}</td>
                <td class="text-right">{{ $fmt($recap['summary']['grand_total']) }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>

    <table class="sig">
        <tr><td>Disusun Oleh (HRD),</td><td>Diperiksa Oleh (Keuangan),</td><td>Disetujui Oleh (Direktur),</td></tr>
        <tr><td class="sig-space"></td><td class="sig-space"></td><td class="sig-space"></td></tr>
        <tr style="font-weight:bold;"><td>( Bagian HRD )</td><td>( Bagian Keuangan )</td><td>( Direktur )</td></tr>
    </table>
</body>
</html>
