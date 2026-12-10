@if(! empty($bankSummary) && ! empty($bankSummary['accounts']))
    @php
        $fmtCb = fn ($val) => 'Rp ' . number_format((float) $val, 2, ',', '.');
        $asOfLabelCb = ! empty($bankSummary['as_of_date'])
            ? \Carbon\Carbon::parse($bankSummary['as_of_date'])->format('d/m/Y')
            : now()->format('d/m/Y');
        $cbGrandIn = (float) collect($bankSummary['accounts'])->sum('total_in');
        $cbGrandOut = (float) collect($bankSummary['accounts'])->sum('total_out');
        $cbHighlightId = ! empty($highlightCoaId) ? (string) $highlightCoaId : null;
    @endphp

    @once
        <style>
            .cbw-card {
                --cbw-surface: #ffffff;
                --cbw-subtle: #f8fafc;
                --cbw-border: #e5e7eb;
                --cbw-border-sub: #f1f5f9;
                --cbw-text: #0f172a;
                --cbw-text-sec: #475569;
                --cbw-text-muted: #64748b;
                --cbw-blue: #2563eb;
                --cbw-violet: #7c3aed;
                --cbw-emerald: #059669;
                --cbw-amber: #d97706;
                --cbw-rose: #e11d48;
                --cbw-p-blue-bg: #eff6ff;
                --cbw-p-blue-fg: #1d4ed8;
                --cbw-p-emerald-bg: #ecfdf5;
                --cbw-p-emerald-fg: #047857;
                --cbw-p-amber-bg: #fffbeb;
                --cbw-p-amber-fg: #b45309;
                --cbw-sel-bg: #eff6ff;

                background: var(--cbw-surface);
                border: 1px solid var(--cbw-border);
                border-radius: 12px;
                overflow: hidden;
                color: var(--cbw-text);
            }

            .dark .cbw-card {
                --cbw-surface: #18181b;
                --cbw-subtle: rgba(255, 255, 255, 0.03);
                --cbw-border: rgba(255, 255, 255, 0.09);
                --cbw-border-sub: rgba(255, 255, 255, 0.06);
                --cbw-text: #f8fafc;
                --cbw-text-sec: #cbd5e1;
                --cbw-text-muted: #94a3b8;
                --cbw-blue: #60a5fa;
                --cbw-violet: #a78bfa;
                --cbw-emerald: #34d399;
                --cbw-amber: #fbbf24;
                --cbw-rose: #fb7185;
                --cbw-p-blue-bg: rgba(59, 130, 246, 0.14);
                --cbw-p-blue-fg: #93c5fd;
                --cbw-p-emerald-bg: rgba(16, 185, 129, 0.14);
                --cbw-p-emerald-fg: #6ee7b7;
                --cbw-p-amber-bg: rgba(245, 158, 11, 0.14);
                --cbw-p-amber-fg: #fcd34d;
                --cbw-sel-bg: rgba(59, 130, 246, 0.10);
            }

            .cbw-head {
                padding: 14px 18px;
                border-bottom: 1px solid var(--cbw-border);
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                justify-content: space-between;
                gap: 10px;
            }

            .cbw-title {
                font-size: 14.5px;
                font-weight: 700;
                color: var(--cbw-text);
            }

            .cbw-sub {
                font-size: 12px;
                color: var(--cbw-text-muted);
                margin-top: 2px;
            }

            .cbw-chips {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 6px;
            }

            .cbw-chip {
                display: inline-flex;
                align-items: center;
                gap: 5px;
                padding: 4px 10px;
                border-radius: 999px;
                font-size: 11.5px;
                font-weight: 600;
                font-variant-numeric: tabular-nums;
                white-space: nowrap;
            }

            .cbw-chip-blue { background: var(--cbw-p-blue-bg); color: var(--cbw-p-blue-fg); }
            .cbw-chip-amber { background: var(--cbw-p-amber-bg); color: var(--cbw-p-amber-fg); }
            .cbw-chip-emerald { background: var(--cbw-p-emerald-bg); color: var(--cbw-p-emerald-fg); }

            .cbw-wrap {
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }

            .cbw-table {
                width: 100%;
                border-collapse: collapse;
                font-size: 13px;
                font-variant-numeric: tabular-nums;
            }

            .cbw-table thead th {
                padding: 10px 14px;
                font-size: 11.5px;
                font-weight: 600;
                color: var(--cbw-text-muted);
                background: var(--cbw-subtle);
                border-bottom: 1px solid var(--cbw-border);
                white-space: nowrap;
            }

            .cbw-table tbody td {
                padding: 10px 14px;
                border-bottom: 1px solid var(--cbw-border-sub);
                vertical-align: middle;
            }

            .cbw-table tbody tr:hover td {
                background: var(--cbw-subtle);
            }

            .cbw-table tbody tr.is-highlighted td {
                background: var(--cbw-sel-bg);
                font-weight: 600;
            }

            .cbw-table tfoot td {
                padding: 11px 14px;
                font-weight: 700;
                font-size: 13px;
                background: var(--cbw-subtle);
                border-top: 1px solid var(--cbw-border);
                white-space: nowrap;
            }

            .cbw-code {
                display: inline-block;
                padding: 2px 8px;
                border-radius: 6px;
                font-size: 11.5px;
                font-weight: 600;
                font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
                background: var(--cbw-p-blue-bg);
                color: var(--cbw-p-blue-fg);
            }

            .cbw-link {
                color: var(--cbw-blue);
                font-size: 12px;
                font-weight: 600;
                text-decoration: none;
                white-space: nowrap;
            }

            .cbw-link:hover {
                text-decoration: underline;
            }

            @media (max-width: 640px) {
                .cbw-head { padding: 12px 14px; }
                .cbw-table thead th,
                .cbw-table tbody td,
                .cbw-table tfoot td { padding: 9px 10px; font-size: 12px; }
            }
        </style>
    @endonce

    <div class="cbw-card">
        <div class="cbw-head">
            <div>
                <div class="cbw-title">Posisi Saldo per COA Kas &amp; Rekening Bank</div>
                <div class="cbw-sub">Diambil langsung dari Master COA &amp; Buku Besar per {{ $asOfLabelCb }} ({{ count($bankSummary['accounts']) }} rekening aktif)</div>
            </div>
            <div class="cbw-chips">
                <span class="cbw-chip cbw-chip-blue">Rekening PT (PPN): {{ $fmtCb($bankSummary['total_ppn_bank']) }}</span>
                <span class="cbw-chip cbw-chip-amber">Non-PPN: {{ $fmtCb($bankSummary['total_non_ppn_bank']) }}</span>
                <span class="cbw-chip cbw-chip-emerald">Kas Kecil: {{ $fmtCb($bankSummary['total_petty_cash']) }}</span>
            </div>
        </div>

        <div class="cbw-wrap">
            <table class="cbw-table">
                <thead>
                    <tr>
                        <th style="text-align: left;">Kode COA</th>
                        <th style="text-align: left;">Nama Akun COA Kas / Bank</th>
                        <th style="text-align: center;">Kategori</th>
                        <th style="text-align: center;">Mutasi</th>
                        <th style="text-align: right;">Total Masuk (Debit)</th>
                        <th style="text-align: right;">Total Keluar (Kredit)</th>
                        <th style="text-align: right;">Sisa Saldo Akhir</th>
                        <th style="text-align: right;" class="fr-hide-print gl-hide-print">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($bankSummary['accounts'] as $acc)
                        @php
                            $catClass = match ($acc['kategori']) {
                                'Bank Non-PPN' => 'cbw-chip-amber',
                                'Kas Kecil'    => 'cbw-chip-emerald',
                                default        => 'cbw-chip-blue',
                            };
                            $saldoColor = (float) $acc['saldo'] > 0.005
                                ? 'var(--cbw-emerald)'
                                : ((float) $acc['saldo'] < -0.005 ? 'var(--cbw-rose)' : 'var(--cbw-text-muted)');
                            $isHighlighted = $cbHighlightId !== null && (string) $acc['coa_id'] === $cbHighlightId;
                        @endphp
                        <tr class="{{ $isHighlighted ? 'is-highlighted' : '' }}">
                            <td style="white-space: nowrap;">
                                <span class="cbw-code">{{ $acc['kode_akun'] }}</span>
                            </td>
                            <td style="font-weight: 600;">
                                {{ $acc['nama_akun'] }}
                                @if($isHighlighted)
                                    <span class="cbw-chip cbw-chip-blue" style="margin-left: 6px; padding: 1px 7px; font-size: 10.5px;">Dipilih</span>
                                @endif
                            </td>
                            <td style="text-align: center; white-space: nowrap;">
                                <span class="cbw-chip {{ $catClass }}">{{ $acc['kategori'] }}</span>
                            </td>
                            <td style="text-align: center; color: var(--cbw-text-muted);">{{ $acc['tx_count'] }}x</td>
                            <td style="text-align: right; white-space: nowrap; color: var(--cbw-blue);">{{ $fmtCb($acc['total_in']) }}</td>
                            <td style="text-align: right; white-space: nowrap; color: var(--cbw-violet);">{{ $fmtCb($acc['total_out']) }}</td>
                            <td style="text-align: right; white-space: nowrap; font-weight: 700; color: {{ $saldoColor }};">{{ $fmtCb($acc['saldo']) }}</td>
                            <td style="text-align: right;" class="fr-hide-print gl-hide-print">
                                <a href="{{ url('/admin/coa-ledgers?coa_id=' . $acc['coa_id']) }}" class="cbw-link">Buku Besar &rarr;</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="4" style="color: var(--cbw-text-sec);">
                            Total Keseluruhan Kas &amp; Rekening Bank ({{ count($bankSummary['accounts']) }} COA Aktif)
                        </td>
                        <td style="text-align: right; color: var(--cbw-blue);">{{ $fmtCb($cbGrandIn) }}</td>
                        <td style="text-align: right; color: var(--cbw-violet);">{{ $fmtCb($cbGrandOut) }}</td>
                        <td style="text-align: right; color: {{ (float) $bankSummary['total_all'] >= 0 ? 'var(--cbw-emerald)' : 'var(--cbw-rose)' }};">
                            {{ $fmtCb($bankSummary['total_all']) }}
                        </td>
                        <td class="fr-hide-print gl-hide-print"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
@endif
