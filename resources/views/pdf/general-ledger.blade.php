<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>General Ledger (Buku Besar & Jurnal Umum) - PT. Teknografi Tri Cawanaska</title>
    <style>
        @page {
            margin: 16px 20px 20px 20px;
            size: A4 landscape;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 8.5px;
            color: #0f172a;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #1e3a8a;
            padding-bottom: 6px;
            margin-bottom: 8px;
        }
        .company-name {
            font-size: 13px;
            font-weight: bold;
            color: #1e3a8a;
            letter-spacing: 0.3px;
        }
        .company-sub {
            font-size: 8px;
            color: #475569;
            margin-top: 1px;
        }
        .report-title {
            font-size: 11.5px;
            font-weight: bold;
            text-align: right;
            color: #0f172a;
        }
        .report-period {
            font-size: 8px;
            text-align: right;
            color: #475569;
            margin-top: 2px;
        }

        .kpi-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 5px 0;
            margin: 0 -5px 8px -5px;
        }
        .kpi-card {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-left: 3.5px solid #1e3a8a;
            padding: 5px 8px;
            width: 25%;
        }
        .kpi-label {
            font-size: 7.5px;
            font-weight: bold;
            text-transform: uppercase;
            color: #475569;
        }
        .kpi-val {
            font-size: 10.5px;
            font-weight: bold;
            color: #0f172a;
            margin-top: 2px;
        }

        table.gl-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: separate;
            border-spacing: 0;
            border-left: 1px solid #cbd5e1;
            margin-bottom: 0;
        }
        table.gl-table.gl-first {
            border-top: 1px solid #1e3a8a;
        }
        table.gl-table.gl-last {
            margin-bottom: 10px;
        }
        table.gl-table th {
            background-color: #1e3a8a;
            color: #ffffff;
            padding: 5px 4px;
            font-size: 8px;
            text-transform: uppercase;
            border-right: 1px solid #1e3a8a;
            border-bottom: 1px solid #1e3a8a;
            font-weight: bold;
        }
        table.gl-table td {
            padding: 3.5px 4px;
            border-right: 1px solid #cbd5e1;
            border-bottom: 1px solid #cbd5e1;
            font-size: 8px;
            vertical-align: top;
            word-wrap: break-word;
        }
        tr.row-even td {
            background-color: #f8fafc;
        }
        table.gl-table tfoot td {
            background-color: #e2e8f0;
            font-weight: bold;
            border-right: 1px solid #64748b;
            border-bottom: 1px solid #64748b;
            border-top: 1px solid #64748b;
            font-size: 8.5px;
            padding: 5px 4px;
        }

        .code-pill {
            font-weight: bold;
            color: #1e3a8a;
        }
        .badge-ref {
            font-size: 7.5px;
            font-weight: bold;
            color: #1e40af;
        }
        .badge-masuk {
            font-size: 7.5px;
            font-weight: bold;
            color: #15803d;
        }
        .badge-keluar {
            font-size: 7.5px;
            font-weight: bold;
            color: #b91c1c;
        }
        .text-ref { color: #2563eb; font-weight: bold; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .text-bold { font-weight: bold; }
        .text-debit { color: #1d4ed8; font-weight: bold; }
        .text-kredit { color: #6d28d9; font-weight: bold; }
        .text-saldo { color: #047857; font-weight: bold; }
        .nowrap { white-space: nowrap; }
        .c-no { width: 3%; }
        .c-tgl { width: 7%; }
        .c-coa { width: 19%; }
        .c-src { width: 12%; }
        .c-ref { width: 12%; }
        .c-ket { width: 23%; }
        .c-num { width: 8%; }

        .accounting-note {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-left: 3px solid #64748b;
            padding: 4px 8px;
            margin-bottom: 7px;
            font-size: 7.5px;
            color: #475569;
        }
        .footer-note {
            width: 100%;
            font-size: 7.5px;
            color: #64748b;
            margin-top: 6px;
            border-top: 1px solid #e2e8f0;
            padding-top: 4px;
        }
    </style>
</head>
<body>
    @php
        $fmt = fn ($val) => 'Rp ' . number_format((float) $val, 2, ',', '.');
        $isCashBankAccount = \App\Services\Finance\FinancialReportService::isCashOrBankCoa($data['selected_account'] ?? null);
    @endphp

    <table class="header-table">
        <tr>
            <td style="width: 50px; vertical-align: middle;">
                @if(!empty($logoBase64))
                    <img src="{{ $logoBase64 }}" style="width: 42px; height: auto;" alt="Logo TTC">
                @endif
            </td>
            <td style="vertical-align: middle;">
                <div class="company-name">PT. TEKNOGRAFI TRI CAWANASKA</div>
                <div class="company-sub">Buku Besar &amp; Jurnal Umum — Double-Entry Accounting Engine</div>
            </td>
            <td style="vertical-align: middle;">
                <div class="report-title">LAPORAN BUKU BESAR (GENERAL LEDGER)</div>
                <div class="report-period">
                    Periode: {{ \Carbon\Carbon::parse($data['start_date'])->format('d/m/Y') }} s/d {{ \Carbon\Carbon::parse($data['end_date'])->format('d/m/Y') }}
                    @if(!empty($data['selected_account']))
                        | Akun: <strong>{{ $data['selected_account']->kode_akun }} - {{ $data['selected_account']->nama_akun }}</strong>
                    @else
                        | Akun: <strong>Semua Akun COA</strong>
                    @endif
                    @if(!empty($data['selected_ref_type']))
                        | Sumber: <strong>{{ $data['selected_ref_label'] ?? $data['selected_ref_type'] }}</strong>
                    @endif
                    @if(!empty($data['search_query']))
                        | Cari: <strong>"{{ $data['search_query'] }}"</strong>
                    @endif
                </div>
            </td>
        </tr>
    </table>

    {{-- Ringkasan KPI Eksekutif --}}
    <table class="kpi-table">
        <tr>
            <td class="kpi-card" style="border-left-color: #2563eb;">
                <div class="kpi-label">Total Baris Mutasi</div>
                <div class="kpi-val">{{ number_format($data['total_rows'], 0, ',', '.') }} Baris Jurnal</div>
            </td>
            <td class="kpi-card" style="border-left-color: #1d4ed8;">
                <div class="kpi-label">Total Mutasi Debit</div>
                <div class="kpi-val text-debit">{{ $fmt($data['total_debit']) }}</div>
            </td>
            <td class="kpi-card" style="border-left-color: #7c3aed;">
                <div class="kpi-label">Total Mutasi Kredit</div>
                <div class="kpi-val text-kredit">{{ $fmt($data['total_kredit']) }}</div>
            </td>
            @if(!empty($data['selected_account']))
                <td class="kpi-card" style="border-left-color: #059669;">
                    <div class="kpi-label">Saldo Akhir Akun ({{ $data['selected_account']->kode_akun }})</div>
                    <div class="kpi-val" style="color: #047857;">
                        {{ $fmt($data['account_ending_balance'] ?? $data['filtered_net'] ?? 0) }}
                    </div>
                </td>
            @else
                <td class="kpi-card" style="border-left-color: {{ $data['is_balanced'] ? '#059669' : '#e11d48' }};">
                    <div class="kpi-label">Status Neraca (Balance)</div>
                    <div class="kpi-val" style="color: {{ $data['is_balanced'] ? '#047857' : '#be123c' }};">
                        {{ $data['is_balanced'] ? 'SEIMBANG (BALANCE)' : 'SELISIH ' . $fmt($data['selisih']) }}
                    </div>
                </td>
            @endif
        </tr>
    </table>

    @if($isCashBankAccount)
        <div class="accounting-note">
            <strong>Standar Buku Besar (Akun Aset Kas/Bank):</strong>
            Debit = Uang Masuk (+ menambah saldo), Kredit = Uang Keluar (&minus; mengurangi saldo).
            <em>Berbeda dengan Rekening Koran Bank (CR/DB) yang dicatat dari sudut pandang pihak Bank.</em>
        </div>
    @endif

    @php
        $rowChunks = array_chunk($data['rows'] ?? [], 40, true);
        if (empty($rowChunks)) {
            $rowChunks = [[]];
        }
        $lastChunkIdx = count($rowChunks) - 1;
    @endphp

    @foreach($rowChunks as $chunkIdx => $chunkRows)
        <table class="gl-table {{ $chunkIdx === 0 ? 'gl-first' : '' }} {{ $chunkIdx === $lastChunkIdx ? 'gl-last' : '' }}">
            @if($chunkIdx === 0)
                <thead>
                    <tr>
                        <th class="c-no text-center">No</th>
                        <th class="c-tgl text-center">Tanggal</th>
                        <th class="c-coa" style="text-align: left;">Kode &amp; Nama Akun COA</th>
                        <th class="c-src text-center">Sumber Transaksi</th>
                        <th class="c-ref" style="text-align: left;">No. Referensi</th>
                        <th class="c-ket" style="text-align: left;">Keterangan / Uraian Transaksi</th>
                        <th class="c-num text-right">Debit (Rp)</th>
                        <th class="c-num text-right">Kredit (Rp)</th>
                        <th class="c-num text-right">Saldo Berjalan</th>
                    </tr>
                </thead>
            @endif
            <tbody>
                @forelse($chunkRows as $idx => $row)
                    <tr class="{{ $idx % 2 === 1 ? 'row-even' : '' }}">
                        <td class="c-no text-center nowrap">{{ $idx + 1 }}</td>
                        <td class="c-tgl text-center nowrap">{{ $row['tanggal'] }}</td>
                        <td class="c-coa"><b class="code-pill">{{ $row['kode_akun'] }}</b> {{ $row['nama_akun'] }}</td>
                        <td class="c-src text-center {{ $row['ref_pdf_class'] ?? 'badge-ref' }}">{{ $row['ref_label'] }}</td>
                        <td class="c-ref nowrap text-ref">{{ $row['reference_no'] }}</td>
                        <td class="c-ket">{{ $row['remarks'] }}</td>
                        <td class="c-num text-right nowrap {{ $row['debit'] > 0 ? 'text-debit' : '' }}">{{ $row['debit'] > 0 ? $fmt($row['debit']) : '-' }}</td>
                        <td class="c-num text-right nowrap {{ $row['kredit'] > 0 ? 'text-kredit' : '' }}">{{ $row['kredit'] > 0 ? $fmt($row['kredit']) : '-' }}</td>
                        <td class="c-num text-right nowrap text-saldo">{{ $fmt($row['running_balance']) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="text-center" style="padding: 15px; color: #64748b;">
                            Tidak ada data transaksi jurnal umum pada periode ini.
                        </td>
                    </tr>
                @endforelse
            </tbody>
            @if($chunkIdx === $lastChunkIdx)
                <tfoot>
                    <tr>
                        <td colspan="6" style="text-align: left;">TOTAL MUTASI JURNAL ({{ number_format($data['total_rows'], 0, ',', '.') }} BARIS)</td>
                        <td class="text-right text-debit">{{ $fmt($data['total_debit']) }}</td>
                        <td class="text-right text-kredit">{{ $fmt($data['total_kredit']) }}</td>
                        <td class="text-right text-saldo">
                            @if(!empty($data['selected_account']))
                                Netto: {{ $fmt($data['filtered_net'] ?? 0) }}
                            @else
                                {{ $data['is_balanced'] ? 'BALANCE' : 'SELISIH' }}
                            @endif
                        </td>
                    </tr>
                </tfoot>
            @endif
        </table>
    @endforeach

    {{-- Posisi Sisa Saldo Setiap Rekening Kas & Bank (Di Paling Bawah Laporan) --}}
    @include('pdf.partials.bank-balances-summary', [
        'bankSummary'    => $data['cash_bank_summary'] ?? null,
        'highlightCoaId' => $data['selected_account']->id ?? null,
    ])

    <table class="footer-note">
        <tr>
            <td style="text-align: left;">
                Dokumen ini dicetak otomatis dari Sistem ERP Keuangan &amp; Akuntansi PT. Teknografi Tri Cawanaska pada {{ now()->format('d/m/Y H:i:s') }}.
            </td>
            <td style="text-align: right;">
                Status: Resmi &amp; Terverifikasi Double-Entry
            </td>
        </tr>
    </table>
</body>
</html>

