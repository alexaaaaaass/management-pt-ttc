@if(! empty($bankSummary) && ! empty($bankSummary['accounts']))
    @php
        $fmtBank = fn ($val) => 'Rp ' . number_format((float) $val, 2, ',', '.');
        $asOfLabel = ! empty($bankSummary['as_of_date'])
            ? \Carbon\Carbon::parse($bankSummary['as_of_date'])->format('d/m/Y')
            : now()->format('d/m/Y');
        $grandIn = collect($bankSummary['accounts'])->sum('total_in');
        $grandOut = collect($bankSummary['accounts'])->sum('total_out');
    @endphp
    <style>
        .cb-box {
            margin: 10px 0 8px 0;
            border: 1px solid #cbd5e1;
            page-break-inside: avoid;
        }
        .cb-head-table {
            width: 100%;
            border-collapse: collapse;
            background-color: #1e3a8a;
            color: #ffffff;
        }
        .cb-head-table td {
            padding: 5px 7px;
            font-size: 7.9px;
            vertical-align: middle;
        }
        .cb-title {
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            color: #ffffff;
        }
        .cb-sub {
            text-align: right;
            color: #dbeafe;
            font-size: 7.3px;
        }
        .cb-sub strong {
            color: #ffffff;
        }
        table.cb-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        table.cb-table th {
            background-color: #f1f5f9;
            color: #1e3a8a;
            font-size: 7.3px;
            font-weight: bold;
            text-transform: uppercase;
            padding: 4px 5px;
            border-bottom: 1px solid #94a3b8;
            border-right: 1px solid #cbd5e1;
        }
        table.cb-table th:last-child,
        table.cb-table td:last-child {
            border-right: none;
        }
        table.cb-table td {
            padding: 3.5px 5px;
            font-size: 7.7px;
            color: #0f172a;
            border-bottom: 1px solid #cbd5e1;
            border-right: 1px solid #cbd5e1;
            vertical-align: middle;
        }
        table.cb-table tr.cb-even td {
            background-color: #f8fafc;
        }
        table.cb-table tr.cb-selected td {
            background-color: #eff6ff;
            font-weight: bold;
        }
        table.cb-table tr.cb-selected td:first-child {
            border-left: 3px solid #1e3a8a;
        }
        .cb-selected-tag {
            display: inline-block;
            background-color: #1e3a8a;
            color: #ffffff;
            font-size: 6.3px;
            font-weight: bold;
            padding: 1px 4px;
            margin-left: 4px;
            text-transform: uppercase;
        }
        table.cb-table tfoot td {
            background-color: #e2e8f0;
            color: #0f172a;
            font-weight: bold;
            font-size: 8px;
            padding: 4.5px 5px;
            border-top: 1px solid #64748b;
            border-bottom: none;
            border-right: 1px solid #94a3b8;
        }
        .cb-code {
            font-weight: bold;
            color: #1e3a8a;
            text-align: center;
            white-space: nowrap;
        }
        .cb-cat-cell {
            text-align: center;
            white-space: nowrap;
        }
        .cb-pill {
            display: inline-block;
            padding: 1.5px 6px;
            font-size: 6.9px;
            font-weight: bold;
            border: 1px solid #cbd5e1;
        }
        .cb-pill-ppn {
            background-color: #eff6ff;
            color: #1e3a8a;
            border-color: #bfdbfe;
        }
        .cb-pill-kas {
            background-color: #f0fdf4;
            color: #166534;
            border-color: #bbf7d0;
        }
        .cb-pill-non {
            background-color: #fff7ed;
            color: #9a3412;
            border-color: #fed7aa;
        }
        .cb-num {
            text-align: right;
            white-space: nowrap;
        }
        .cb-in {
            color: #1d4ed8 !important;
        }
        .cb-out {
            color: #6d28d9 !important;
        }
        .cb-pos {
            color: #047857 !important;
            font-weight: bold;
        }
        .cb-neg {
            color: #be123c !important;
            font-weight: bold;
        }
        .cb-zero {
            color: #64748b !important;
        }
    </style>

    <div class="cb-box">
        <table class="cb-head-table">
            <tr>
                <td class="cb-title">Posisi Sisa Saldo Kas &amp; Rekening Bank (Per {{ $asOfLabel }})</td>
                <td class="cb-sub">
                    Bank PPN: <strong>{{ $fmtBank($bankSummary['total_ppn_bank']) }}</strong>
                    &nbsp;|&nbsp; Kas Kecil: <strong>{{ $fmtBank($bankSummary['total_petty_cash']) }}</strong>
                    &nbsp;|&nbsp; Bank Non-PPN: <strong>{{ $fmtBank($bankSummary['total_non_ppn_bank']) }}</strong>
                </td>
            </tr>
        </table>
        <table class="cb-table">
            <thead>
                <tr>
                    <th style="width: 8%; text-align: center;">Kode</th>
                    <th style="width: 34%; text-align: left;">Nama Rekening Kas / Bank</th>
                    <th style="width: 13%; text-align: center;">Kategori</th>
                    <th style="width: 15%; text-align: right;">Total Masuk (Debit)</th>
                    <th style="width: 15%; text-align: right;">Total Keluar (Kredit)</th>
                    <th style="width: 15%; text-align: right;">Sisa Saldo Akhir</th>
                </tr>
            </thead>
            <tbody>
                @foreach($bankSummary['accounts'] as $bIdx => $acc)
                    @php
                        $pillClass = match ($acc['kategori']) {
                            'Bank Non-PPN' => 'cb-pill-non',
                            'Kas Kecil'    => 'cb-pill-kas',
                            default        => 'cb-pill-ppn',
                        };
                        $balClass = $acc['saldo'] > 0.005 ? 'cb-pos' : ($acc['saldo'] < -0.005 ? 'cb-neg' : 'cb-zero');
                        $isHighlighted = ! empty($highlightCoaId) && (string) $acc['coa_id'] === (string) $highlightCoaId;
                    @endphp
                    <tr class="{{ $isHighlighted ? 'cb-selected' : ($bIdx % 2 === 1 ? 'cb-even' : '') }}">
                        <td class="cb-code">{{ $acc['kode_akun'] }}</td>
                        <td>
                            {{ $acc['nama_akun'] }}
                            @if($isHighlighted)
                                <span class="cb-selected-tag">Akun Dipilih</span>
                            @endif
                        </td>
                        <td class="cb-cat-cell"><span class="cb-pill {{ $pillClass }}">{{ $acc['kategori'] }}</span></td>
                        <td class="cb-num cb-in">{{ $fmtBank($acc['total_in']) }}</td>
                        <td class="cb-num cb-out">{{ $fmtBank($acc['total_out']) }}</td>
                        <td class="cb-num {{ $balClass }}">{{ $fmtBank($acc['saldo']) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" style="text-align: left;">
                        TOTAL SISA SALDO KAS &amp; REKENING BANK ({{ count($bankSummary['accounts']) }} REKENING AKTIF)
                    </td>
                    <td class="cb-num cb-in">{{ $fmtBank($grandIn) }}</td>
                    <td class="cb-num cb-out">{{ $fmtBank($grandOut) }}</td>
                    <td class="cb-num {{ $bankSummary['total_all'] >= 0 ? 'cb-pos' : 'cb-neg' }}">{{ $fmtBank($bankSummary['total_all']) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
@endif
