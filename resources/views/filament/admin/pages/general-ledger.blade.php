<x-filament-panels::page>
    @php
        $data = $this->ledgerData;
        $fmt = fn ($val, $dec = 0) => 'Rp ' . number_format((float) $val, $dec, ',', '.');
        $afm = $data['account_filter_meta'] ?? null;
        $hasActiveFilter = $this->periodModified
            || $this->selectedCoaId !== ''
            || $this->selectedRefType !== ''
            || trim($this->searchQuery) !== '';

        $refLabels = [
            'TRANS_BANK_MASUK'      => 'Bank Masuk',
            'TRANS_BANK_KELUAR'     => 'Bank Keluar',
            'TRANS_BANK'            => 'Semua Bank (Masuk & Keluar)',
            'TRANS_KAS_MASUK'       => 'Kas Masuk',
            'TRANS_KAS_KELUAR'      => 'Kas Keluar',
            'TRANS_KAS'             => 'Semua Kas (Masuk & Keluar)',
            'TRANS_TRANSFER_MASUK'  => 'Transfer Masuk',
            'TRANS_TRANSFER_KELUAR' => 'Transfer Keluar',
            'INVOICE'           => 'Invoice Penjualan',
            'INV_PAYMENT'       => 'Pembayaran Bon/Invoice',
            'PO_BILLING'        => 'Tagihan PO',
            'PO_BILL_PAY'       => 'Pembayaran PO',
            'OPERASIONAL_PAY'   => 'Operasional / Komisi Sales',
            'JOURNAL_MEMORIAL'  => 'Jurnal Memorial / HPP',
            'NPB_DISBURSEMENT'  => 'Pencairan NPB',
            'NPB_SETTLEMENT'    => 'Penyelesaian NPB (LPJ)',
            'PAYROLL'           => 'Penggajian (Payroll)',
            'PAYROLL_BORONGAN'  => 'Payroll Borongan',
        ];

        $periodCompact = \Carbon\Carbon::parse($this->startDate ?: '2026-01-01')->format('d/m/y')
            . ' – '
            . \Carbon\Carbon::parse($this->endDate ?: '2026-12-31')->format('d/m/y');
    @endphp

    <style>
        .gl-page {
            --gl-surface: #ffffff;
            --gl-surface-subtle: #f8fafc;
            --gl-border: #e5e7eb;
            --gl-border-subtle: #f1f5f9;
            --gl-text: #0f172a;
            --gl-text-secondary: #475569;
            --gl-text-muted: #64748b;
            --gl-hover: #f8fafc;
            --gl-chip-bg: #f1f5f9;
            --gl-chip-fg: #334155;
            --gl-chip-border: #e2e8f0;
            --gl-blue: #2563eb;
            --gl-violet: #7c3aed;
            --gl-emerald: #059669;
            --gl-amber: #d97706;
            --gl-rose: #e11d48;
            --gl-b-blue-bg: #eff6ff;
            --gl-b-blue-fg: #1d4ed8;
            --gl-b-violet-bg: #f5f3ff;
            --gl-b-violet-fg: #6d28d9;
            --gl-b-emerald-bg: #ecfdf5;
            --gl-b-emerald-fg: #047857;
            --gl-b-amber-bg: #fffbeb;
            --gl-b-amber-fg: #b45309;
            --gl-b-rose-bg: #fef2f2;
            --gl-b-rose-fg: #b91c1c;
            --gl-b-gray-bg: #f1f5f9;
            --gl-b-gray-fg: #475569;

            display: flex;
            flex-direction: column;
            gap: 16px;
            color: var(--gl-text);
        }

        .dark .gl-page {
            --gl-surface: #18181b;
            --gl-surface-subtle: rgba(255, 255, 255, 0.03);
            --gl-border: rgba(255, 255, 255, 0.09);
            --gl-border-subtle: rgba(255, 255, 255, 0.06);
            --gl-text: #f8fafc;
            --gl-text-secondary: #cbd5e1;
            --gl-text-muted: #94a3b8;
            --gl-hover: rgba(255, 255, 255, 0.03);
            --gl-chip-bg: rgba(255, 255, 255, 0.05);
            --gl-chip-fg: #cbd5e1;
            --gl-chip-border: rgba(255, 255, 255, 0.09);
            --gl-blue: #60a5fa;
            --gl-violet: #a78bfa;
            --gl-emerald: #34d399;
            --gl-amber: #fbbf24;
            --gl-rose: #fb7185;
            --gl-b-blue-bg: rgba(59, 130, 246, 0.14);
            --gl-b-blue-fg: #93c5fd;
            --gl-b-violet-bg: rgba(139, 92, 246, 0.15);
            --gl-b-violet-fg: #c4b5fd;
            --gl-b-emerald-bg: rgba(16, 185, 129, 0.14);
            --gl-b-emerald-fg: #6ee7b7;
            --gl-b-amber-bg: rgba(245, 158, 11, 0.14);
            --gl-b-amber-fg: #fcd34d;
            --gl-b-rose-bg: rgba(244, 63, 94, 0.14);
            --gl-b-rose-fg: #fda4af;
            --gl-b-gray-bg: rgba(255, 255, 255, 0.07);
            --gl-b-gray-fg: #cbd5e1;
        }

        /* Minimalist Interactive Filter Pill Strip */
        .gl-bar {
            background: var(--gl-surface);
            border: 1px solid var(--gl-border);
            border-radius: 12px;
            padding: 10px 14px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        .gl-seg {
            display: inline-flex;
            padding: 3px;
            border-radius: 9px;
            background: var(--gl-chip-bg);
            border: 1px solid var(--gl-chip-border);
            gap: 3px;
        }

        .gl-seg-btn {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 6px 12px;
            border-radius: 7px;
            border: none;
            font-size: 12.5px;
            font-weight: 500;
            color: var(--gl-text-secondary);
            background: transparent;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .gl-seg-btn:hover { color: var(--gl-text); }

        .gl-seg-btn.is-active {
            background: #2563eb;
            color: #ffffff;
            font-weight: 600;
        }

        .gl-seg-count {
            font-size: 11px;
            font-weight: 600;
            padding: 1px 7px;
            border-radius: 999px;
            background: rgba(148, 163, 184, 0.18);
            font-variant-numeric: tabular-nums;
        }

        .gl-seg-btn.is-active .gl-seg-count {
            background: rgba(255, 255, 255, 0.22);
            color: #ffffff;
        }

        .gl-pill-triggers {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
        }

        .gl-trigger {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 11px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 500;
            border: 1px solid var(--gl-chip-border);
            background: var(--gl-chip-bg);
            color: var(--gl-text-secondary);
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .gl-trigger:hover {
            border-color: var(--gl-blue);
            color: var(--gl-text);
        }

        .gl-trigger.is-open {
            background: var(--gl-b-blue-bg);
            border-color: rgba(59, 130, 246, 0.45);
            color: var(--gl-b-blue-fg);
            font-weight: 600;
        }

        .gl-trigger.has-value {
            border-color: rgba(59, 130, 246, 0.35);
            color: var(--gl-text);
        }

        .gl-trigger-val {
            font-size: 11px;
            font-weight: 600;
            padding: 1px 6px;
            border-radius: 999px;
            background: var(--gl-b-blue-bg);
            color: var(--gl-b-blue-fg);
            max-width: 120px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }

        .gl-trigger svg {
            width: 14px;
            height: 14px;
            flex-shrink: 0;
            opacity: 0.78;
        }

        .gl-divider {
            width: 1px;
            height: 20px;
            background: var(--gl-border);
            margin: 0 2px;
        }

        .gl-trigger.is-reset {
            background: var(--gl-b-rose-bg);
            color: var(--gl-b-rose-fg);
            border-color: transparent;
        }

        .gl-trigger.is-reset:hover {
            opacity: 0.85;
            color: var(--gl-b-rose-fg);
            border-color: transparent;
        }

        /* Reactive Single-Focus Filter Drawer */
        .gl-drawer {
            background: var(--gl-surface);
            border: 1px solid var(--gl-border);
            border-radius: 12px;
            padding: 14px 18px;
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            justify-content: space-between;
            gap: 14px;
        }

        .gl-drawer-body {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 12px;
            flex: 1;
        }

        .gl-field {
            display: flex;
            flex-direction: column;
            gap: 5px;
            min-width: 0;
        }

        .gl-field-wide {
            flex: 1 1 220px;
            max-width: 480px;
            width: 100%;
        }

        .gl-field label {
            font-size: 11.5px;
            font-weight: 500;
            color: var(--gl-text-muted);
        }

        .gl-input {
            border: 1px solid var(--gl-border);
            background-color: var(--gl-surface-subtle) !important;
            color: var(--gl-text);
            border-radius: 8px;
            padding: 7px 11px;
            font-size: 12.5px;
            font-weight: 500;
            line-height: 1.35;
            max-width: 100%;
            box-sizing: border-box;
            transition: border-color 0.15s ease;
        }

        .gl-field-wide .gl-input {
            width: 100%;
        }

        select.gl-input {
            appearance: none !important;
            -webkit-appearance: none !important;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%2394a3b8' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.75' d='M6 8l4 4 4-4'/%3e%3c/svg%3e") !important;
            background-position: right 0.55rem center !important;
            background-repeat: no-repeat !important;
            background-size: 1.05em 1.05em !important;
            padding-right: 30px !important;
            cursor: pointer;
        }

        .gl-input:hover,
        .gl-input:focus {
            border-color: var(--gl-blue);
            outline: none;
        }

        .gl-chip-btn {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 11px;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 500;
            border: 1px solid var(--gl-chip-border);
            background: var(--gl-chip-bg);
            color: var(--gl-chip-fg);
            cursor: pointer;
            text-decoration: none;
            transition: border-color 0.15s ease, color 0.15s ease;
        }

        .gl-chip-btn:hover {
            border-color: var(--gl-blue);
            color: var(--gl-blue);
        }

        .gl-close-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 30px;
            height: 30px;
            border-radius: 7px;
            border: 1px solid var(--gl-chip-border);
            background: transparent;
            color: var(--gl-text-muted);
            cursor: pointer;
            font-size: 15px;
            line-height: 1;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .gl-close-btn:hover {
            background: var(--gl-chip-bg);
            color: var(--gl-text);
        }

        /* Reactive 4 Minimalist KPI Cards (shown on filter / toggle) */
        .gl-kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
        }

        @media (max-width: 1100px) {
            .gl-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }

        @media (max-width: 640px) {
            .gl-kpi-grid { grid-template-columns: 1fr; }
        }

        .gl-kpi {
            background: var(--gl-surface);
            border: 1px solid var(--gl-border);
            border-radius: 12px;
            padding: 16px 18px;
        }

        .gl-kpi-head {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .gl-dot {
            width: 7px;
            height: 7px;
            border-radius: 999px;
            flex-shrink: 0;
        }

        .gl-kpi-label {
            font-size: 12px;
            font-weight: 500;
            color: var(--gl-text-muted);
        }

        .gl-kpi-val {
            margin-top: 8px;
            font-size: 20px;
            font-weight: 700;
            letter-spacing: -0.02em;
            line-height: 1.2;
            font-variant-numeric: tabular-nums;
            color: var(--gl-text);
            white-space: nowrap;
        }

        .gl-kpi-sub {
            margin-top: 5px;
            font-size: 11.5px;
            color: var(--gl-text-muted);
            font-variant-numeric: tabular-nums;
        }

        /* Main Table Card */
        .gl-main-card {
            background: var(--gl-surface);
            border: 1px solid var(--gl-border);
            border-radius: 12px;
            overflow: hidden;
        }

        .gl-account-banner {
            padding: 13px 18px;
            border-bottom: 1px solid var(--gl-border-subtle);
            background: var(--gl-b-blue-bg);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .gl-account-title {
            font-size: 13px;
            font-weight: 600;
            color: var(--gl-text);
        }

        .gl-account-meta {
            margin-top: 2px;
            font-size: 12px;
            color: var(--gl-text-secondary);
            font-variant-numeric: tabular-nums;
        }

        .gl-warn-banner {
            padding: 10px 18px;
            border-bottom: 1px solid var(--gl-border-subtle);
            background: var(--gl-b-amber-bg);
            color: var(--gl-b-amber-fg);
            font-size: 12px;
            line-height: 1.45;
        }

        .gl-table-wrap {
            width: 100%;
            overflow-x: auto;
        }

        table.gl-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12.5px;
            font-variant-numeric: tabular-nums;
        }

        table.gl-table thead th {
            background: var(--gl-surface-subtle);
            color: var(--gl-text-muted);
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 11px 14px;
            border-bottom: 1px solid var(--gl-border);
            white-space: nowrap;
        }

        table.gl-table tbody td {
            padding: 12px 14px;
            border-bottom: 1px solid var(--gl-border-subtle);
            vertical-align: middle;
            color: var(--gl-text);
        }

        table.gl-table tbody tr:last-child td { border-bottom: none; }
        table.gl-table tbody tr:hover td { background: var(--gl-hover); }

        table.gl-table tfoot td {
            background: var(--gl-surface-subtle);
            color: var(--gl-text);
            font-weight: 600;
            font-size: 12.5px;
            padding: 13px 14px;
            border-top: 1px solid var(--gl-border);
            white-space: nowrap;
        }

        .gl-code {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 6px;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 11.5px;
            font-weight: 600;
            background: var(--gl-chip-bg);
            border: 1px solid var(--gl-chip-border);
            color: var(--gl-text);
            white-space: nowrap;
        }

        .gl-pill {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 10.5px;
            font-weight: 600;
            white-space: nowrap;
        }

        .gl-p-blue { background: var(--gl-b-blue-bg); color: var(--gl-b-blue-fg); }
        .gl-p-violet { background: var(--gl-b-violet-bg); color: var(--gl-b-violet-fg); }
        .gl-p-emerald { background: var(--gl-b-emerald-bg); color: var(--gl-b-emerald-fg); }
        .gl-p-amber { background: var(--gl-b-amber-bg); color: var(--gl-b-amber-fg); }
        .gl-p-rose { background: var(--gl-b-rose-bg); color: var(--gl-b-rose-fg); }
        .gl-p-gray { background: var(--gl-b-gray-bg); color: var(--gl-b-gray-fg); }

        .gl-t-blue { color: var(--gl-blue); font-weight: 600; }
        .gl-t-violet { color: var(--gl-violet); font-weight: 600; }
        .gl-t-emerald { color: var(--gl-emerald); font-weight: 600; }
        .gl-t-amber { color: var(--gl-amber); font-weight: 600; }
        .gl-t-rose { color: var(--gl-rose); font-weight: 600; }
        .gl-t-muted { color: var(--gl-text-muted); }

        .gl-remarks {
            white-space: normal;
            min-width: 240px;
            max-width: 420px;
            color: var(--gl-text-secondary);
            line-height: 1.4;
        }

        .gl-act-group {
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .gl-act-link {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 5px 9px;
            border-radius: 7px;
            border: none;
            background: transparent;
            color: var(--gl-text-secondary);
            font-size: 12px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .gl-act-link:hover {
            background: var(--gl-chip-bg);
            color: var(--gl-blue);
        }

        .gl-empty {
            padding: 36px 20px;
            text-align: center;
            font-size: 13px;
            color: var(--gl-text-muted);
        }

        @media (max-width: 1024px) {
            .gl-kpi-val { font-size: 18px; }
        }

        @media (max-width: 640px) {
            .gl-bar { padding: 10px 12px; }
            .gl-seg { width: 100%; flex-wrap: wrap; }
            .gl-seg-btn { flex: 1 1 auto; justify-content: center; padding: 6px 8px; font-size: 11.5px; }
            .gl-divider { display: none; }
            .gl-drawer { padding: 12px; align-items: stretch; }
            .gl-drawer-body { width: 100%; }
            .gl-field { flex: 1 1 135px; }
            .gl-field-wide { flex: 1 1 100%; max-width: 100%; }
            .gl-kpi { padding: 13px 14px; }
            .gl-kpi-val { font-size: 16px; white-space: normal; overflow-wrap: anywhere; }
            .gl-account-banner { padding: 11px 14px; }
            table.gl-table { font-size: 11.5px; }
            table.gl-table thead th,
            table.gl-table tbody td,
            table.gl-table tfoot td { padding: 9px 11px; }
            .gl-remarks { min-width: 180px; }
        }

        @media print {
            @page { size: A4 landscape; margin: 8mm; }
            *, .dark *, .dark {
                color: #0f172a !important;
                background-color: transparent !important;
                box-shadow: none !important;
            }
            .fi-sidebar, .fi-topbar, .fi-breadcrumbs, .fi-header-actions, .fi-footer,
            .ttc-finance-tabs-nav, .gl-bar, .gl-drawer, .gl-hide-print {
                display: none !important;
            }
            .gl-kpi-grid { grid-template-columns: repeat(4, 1fr) !important; gap: 8px !important; }
            .gl-kpi, .gl-main-card { border: 1px solid #cbd5e1 !important; }
            .gl-table-wrap { overflow: visible !important; }
            table.gl-table { font-size: 9.5px !important; }
            table.gl-table th, table.gl-table td { padding: 5px 6px !important; }
        }
    </style>

    <div class="gl-page">
        @include('filament.admin.partials.finance-report-tabs')

        {{-- Single Minimalist View & Reactive Filter Trigger Bar --}}
        <div class="gl-bar">
            <div class="gl-seg" role="tablist">
                <button
                    type="button"
                    wire:click="setActiveView('summary')"
                    class="gl-seg-btn {{ $this->activeView === 'summary' ? 'is-active' : '' }}"
                >
                    <span>Ringkasan per Akun</span>
                    <span class="gl-seg-count">{{ $data['active_coa_count'] }}</span>
                </button>

                <button
                    type="button"
                    wire:click="setActiveView('mutations')"
                    class="gl-seg-btn {{ $this->activeView === 'mutations' ? 'is-active' : '' }}"
                >
                    <span>Rincian Mutasi Jurnal</span>
                    <span class="gl-seg-count">{{ number_format($data['total_rows'], 0, ',', '.') }}</span>
                </button>
            </div>

            <div class="gl-pill-triggers">
                <button
                    type="button"
                    wire:click="toggleFilterPanel('periode')"
                    class="gl-trigger {{ $this->activeFilterPanel === 'periode' ? 'is-open' : '' }} {{ $this->periodModified ? 'has-value' : '' }}"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                    </svg>
                    <span>Periode</span>
                    @if($this->periodModified)
                        <span class="gl-trigger-val">{{ $periodCompact }}</span>
                    @endif
                </button>

                <button
                    type="button"
                    wire:click="toggleFilterPanel('coa')"
                    class="gl-trigger {{ $this->activeFilterPanel === 'coa' ? 'is-open' : '' }} {{ $this->selectedCoaId !== '' ? 'has-value' : '' }}"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25" />
                    </svg>
                    <span>Akun COA</span>
                    @if($afm)
                        <span class="gl-trigger-val">{{ $afm['kode_akun'] }}</span>
                    @endif
                </button>

                <button
                    type="button"
                    wire:click="toggleFilterPanel('sumber')"
                    class="gl-trigger {{ $this->activeFilterPanel === 'sumber' ? 'is-open' : '' }} {{ $this->selectedRefType !== '' ? 'has-value' : '' }}"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 0 1-.659 1.591l-5.432 5.432a2.25 2.25 0 0 0-.659 1.591v2.927a2.25 2.25 0 0 1-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 0 0-.659-1.591L3.659 7.409A2.25 2.25 0 0 1 3 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0 1 12 3Z" />
                    </svg>
                    <span>Sumber</span>
                    @if($this->selectedRefType !== '')
                        <span class="gl-trigger-val">{{ $refLabels[$this->selectedRefType] ?? $this->selectedRefType }}</span>
                    @endif
                </button>

                <button
                    type="button"
                    wire:click="toggleFilterPanel('search')"
                    class="gl-trigger {{ $this->activeFilterPanel === 'search' ? 'is-open' : '' }} {{ trim($this->searchQuery) !== '' ? 'has-value' : '' }}"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                    </svg>
                    <span>Cari</span>
                    @if(trim($this->searchQuery) !== '')
                        <span class="gl-trigger-val">{{ $this->searchQuery }}</span>
                    @endif
                </button>

                <span class="gl-divider" aria-hidden="true"></span>

                <button
                    type="button"
                    wire:click="toggleSummaryCards"
                    class="gl-trigger {{ $this->showSummaryCards ? 'is-open' : '' }}"
                    title="Tampilkan atau sembunyikan kartu ringkasan saldo"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />
                    </svg>
                    <span>Ringkasan</span>
                </button>

                @if($hasActiveFilter)
                    <button type="button" wire:click="resetFilters" class="gl-trigger is-reset">
                        Reset
                    </button>
                @endif
            </div>
        </div>

        {{-- Reactive Focused Filter Drawer (appears ONLY for the clicked filter pill) --}}
        @if($this->activeFilterPanel === 'periode')
            <div class="gl-drawer">
                <div class="gl-drawer-body">
                    <div class="gl-field">
                        <label>Periode Mulai</label>
                        <input type="date" wire:model.live="startDate" class="gl-input" />
                    </div>
                    <div class="gl-field">
                        <label>Periode Akhir</label>
                        <input type="date" wire:model.live="endDate" class="gl-input" />
                    </div>
                    <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap; padding-bottom: 1px;">
                        <button type="button" wire:click="setPreset('this_month')" class="gl-chip-btn">Bulan Ini</button>
                        <button type="button" wire:click="setPreset('last_month')" class="gl-chip-btn">Bulan Lalu</button>
                        <button type="button" wire:click="setPreset('this_year')" class="gl-chip-btn">Tahun 2026</button>
                    </div>
                </div>
                <button type="button" wire:click="toggleFilterPanel('periode')" class="gl-close-btn" title="Tutup panel">&times;</button>
            </div>
        @elseif($this->activeFilterPanel === 'coa')
            <div class="gl-drawer">
                <div class="gl-drawer-body">
                    <div class="gl-field gl-field-wide">
                        <label>Pilih Akun Buku Besar (COA)</label>
                        <select wire:model.live="selectedCoaId" class="gl-input">
                            <option value="">Semua Akun ({{ $data['active_coa_count'] }} akun aktif)</option>
                            @foreach($data['coa_options'] as $id => $label)
                                <option value="{{ $id }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <button type="button" wire:click="toggleFilterPanel('coa')" class="gl-close-btn" title="Tutup panel">&times;</button>
            </div>
        @elseif($this->activeFilterPanel === 'sumber')
            <div class="gl-drawer">
                <div class="gl-drawer-body">
                    <div class="gl-field gl-field-wide" style="max-width: 400px;">
                        <label>Filter Sumber Transaksi</label>
                        <select wire:model.live="selectedRefType" class="gl-input">
                            <option value="">Semua Sumber Transaksi</option>
                            @foreach($refLabels as $code => $lbl)
                                <option value="{{ $code }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <button type="button" wire:click="toggleFilterPanel('sumber')" class="gl-close-btn" title="Tutup panel">&times;</button>
            </div>
        @elseif($this->activeFilterPanel === 'search')
            <div class="gl-drawer">
                <div class="gl-drawer-body">
                    <div class="gl-field gl-field-wide">
                        <label>Cari No. Referensi, Nama Akun, atau Uraian Transaksi</label>
                        <input
                            type="text"
                            wire:model.live.debounce.300ms="searchQuery"
                            placeholder="Contoh: INV-26, COM-26, BCA, atau nama customer..."
                            class="gl-input"
                            autofocus
                        />
                    </div>
                </div>
                <button type="button" wire:click="toggleFilterPanel('search')" class="gl-close-btn" title="Tutup panel">&times;</button>
            </div>
        @endif

        {{-- Reactive 4 Minimalist KPI Cards (hidden by default; auto-shown on filter or Ringkasan toggle) --}}
        @if($this->showSummaryCards)
            <div class="gl-kpi-grid">
                <div class="gl-kpi">
                    <div class="gl-kpi-head">
                        <span class="gl-dot" style="background: var(--gl-blue);"></span>
                        <span class="gl-kpi-label">Total Mutasi Debit</span>
                    </div>
                    <div class="gl-kpi-val" style="color: var(--gl-blue);">{{ $fmt($data['total_debit'], 2) }}</div>
                    <div class="gl-kpi-sub">{{ number_format($data['debit_count'], 0, ',', '.') }} baris jurnal debit</div>
                </div>

                <div class="gl-kpi">
                    <div class="gl-kpi-head">
                        <span class="gl-dot" style="background: var(--gl-violet);"></span>
                        <span class="gl-kpi-label">Total Mutasi Kredit</span>
                    </div>
                    <div class="gl-kpi-val" style="color: var(--gl-violet);">{{ $fmt($data['total_kredit'], 2) }}</div>
                    <div class="gl-kpi-sub">{{ number_format($data['kredit_count'], 0, ',', '.') }} baris jurnal kredit</div>
                </div>

                <div class="gl-kpi">
                    @if($afm)
                        <div class="gl-kpi-head">
                            <span class="gl-dot" style="background: var(--gl-emerald);"></span>
                            <span class="gl-kpi-label">Saldo Akhir · {{ $afm['kode_akun'] }}</span>
                        </div>
                        <div class="gl-kpi-val" style="color: var(--gl-emerald);">{{ $fmt($afm['account_ending_balance'], 2) }}</div>
                        <div class="gl-kpi-sub">Normal {{ $afm['posisi'] }} · Netto {{ $fmt($afm['filtered_net'], 2) }}</div>
                    @else
                        <div class="gl-kpi-head">
                            <span class="gl-dot" style="background: {{ $data['is_balanced'] ? 'var(--gl-emerald)' : 'var(--gl-rose)' }};"></span>
                            <span class="gl-kpi-label">Status Double-Entry</span>
                        </div>
                        <div class="gl-kpi-val" style="color: {{ $data['is_balanced'] ? 'var(--gl-emerald)' : 'var(--gl-rose)' }};">
                            {{ $data['is_balanced'] ? 'Seimbang' : 'Selisih' }}
                        </div>
                        <div class="gl-kpi-sub">Selisih Debit vs Kredit: {{ $fmt($data['selisih'], 2) }}</div>
                    @endif
                </div>

                <div class="gl-kpi">
                    <div class="gl-kpi-head">
                        <span class="gl-dot" style="background: var(--gl-amber);"></span>
                        <span class="gl-kpi-label">Volume Mutasi</span>
                    </div>
                    <div class="gl-kpi-val">{{ number_format($data['total_rows'], 0, ',', '.') }} <span style="font-size: 13px; font-weight: 500; color: var(--gl-text-muted);">baris</span></div>
                    <div class="gl-kpi-sub">{{ $data['active_coa_count'] }} akun aktif · {{ $periodCompact }}</div>
                </div>
            </div>
        @endif

        {{-- Main Table Card --}}
        <div class="gl-main-card">
            @if($this->activeView === 'mutations' && $afm)
                <div class="gl-account-banner">
                    <div>
                        <div class="gl-account-title">
                            Buku Besar: {{ $afm['kode_akun'] }} — {{ $afm['nama_akun'] }}
                        </div>
                        <div class="gl-account-meta">
                            Saldo Normal: <strong>{{ $afm['posisi'] }}</strong>
                            @if(abs((float) $afm['prior_balance']) >= 0.01)
                                · Saldo Awal: <strong>{{ $fmt($afm['prior_balance'], 2) }}</strong>
                            @endif
                            · Saldo Akhir: <strong>{{ $fmt($afm['account_ending_balance'], 2) }}</strong>
                        </div>
                        @if(!empty($afm['is_cash_bank']))
                            <div style="margin-top: 3px; font-size: 11.5px; color: var(--gl-text-muted);">
                                Standar Buku Besar (Akun Aset Kas/Bank): Debit = Uang Masuk (+), Kredit = Uang Keluar (&minus;).
                            </div>
                        @endif
                    </div>
                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;" class="gl-hide-print">
                        <a
                            href="{{ route('finance.report.general-ledger.preview', ['start_date' => $this->startDate, 'end_date' => $this->endDate, 'coa_id' => $this->selectedCoaId]) }}"
                            target="_blank"
                            class="gl-chip-btn"
                        >
                            Cetak PDF Akun
                        </a>
                        <button type="button" wire:click="clearAccountFilter" class="gl-chip-btn">
                            &larr; Semua Akun
                        </button>
                    </div>
                </div>

                @if($afm['hidden_other_ref_count'] > 0)
                    <div class="gl-warn-banner">
                        Terdapat <strong>{{ $afm['hidden_other_ref_count'] }} mutasi lain</strong> pada periode ini ({{ $afm['hidden_ref_summary'] }}, netto {{ $fmt($afm['hidden_other_ref_net'], 2) }}) yang tersembunyi karena filter Sumber Transaksi / Pencarian aktif.
                    </div>
                @endif
            @endif

            @if($this->activeView === 'summary')
                <div class="gl-table-wrap">
                    <table class="gl-table">
                        <thead>
                            <tr>
                                <th style="text-align: left;">Kode</th>
                                <th style="text-align: left;">Nama Akun Buku Besar (COA)</th>
                                <th style="text-align: center;">Normal</th>
                                <th style="text-align: center;">Mutasi</th>
                                <th style="text-align: right;">Total Debit</th>
                                <th style="text-align: right;">Total Kredit</th>
                                <th style="text-align: right;">Saldo Akhir</th>
                                <th style="text-align: right;" class="gl-hide-print">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($data['account_summaries'] as $acc)
                                <tr>
                                    <td><span class="gl-code">{{ $acc['kode_akun'] }}</span></td>
                                    <td style="font-weight: 600;">{{ $acc['nama_akun'] }}</td>
                                    <td style="text-align: center;">
                                        <span class="gl-pill {{ $acc['posisi'] === 'DEBIT' ? 'gl-p-blue' : 'gl-p-violet' }}">
                                            {{ $acc['posisi'] }}
                                        </span>
                                    </td>
                                    <td style="text-align: center;" class="gl-t-muted">{{ $acc['count'] }}x</td>
                                    <td style="text-align: right;" class="{{ $acc['debit'] > 0 ? 'gl-t-blue' : 'gl-t-muted' }}">
                                        {{ $fmt($acc['debit'], 2) }}
                                    </td>
                                    <td style="text-align: right;" class="{{ $acc['kredit'] > 0 ? 'gl-t-violet' : 'gl-t-muted' }}">
                                        {{ $fmt($acc['kredit'], 2) }}
                                    </td>
                                    <td style="text-align: right;" class="gl-t-emerald">
                                        {{ $fmt($acc['saldo_akhir'], 2) }}
                                    </td>
                                    <td style="text-align: right; white-space: nowrap;" class="gl-hide-print">
                                        <div class="gl-act-group">
                                            <button
                                                type="button"
                                                wire:click="filterByAccount({{ $acc['coa_id'] }})"
                                                class="gl-act-link"
                                            >
                                                Lihat Mutasi &rarr;
                                            </button>
                                            <a
                                                href="{{ route('finance.report.general-ledger.preview', ['start_date' => $this->startDate, 'end_date' => $this->endDate, 'coa_id' => $acc['coa_id']]) }}"
                                                target="_blank"
                                                class="gl-act-link"
                                                title="Preview PDF {{ $acc['kode_akun'] }}"
                                            >
                                                PDF
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="gl-empty">Belum ada akun COA dengan mutasi pada periode ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @else
                <div class="gl-table-wrap">
                    <table class="gl-table">
                        <thead>
                            <tr>
                                <th style="text-align: center; width: 46px;">No</th>
                                <th style="text-align: center; white-space: nowrap;">Tanggal</th>
                                <th style="text-align: left;">Akun COA</th>
                                <th style="text-align: center;">Sumber</th>
                                <th style="text-align: left;">No. Referensi</th>
                                <th style="text-align: left;">Uraian Transaksi</th>
                                <th style="text-align: right; white-space: nowrap;">Debit</th>
                                <th style="text-align: right; white-space: nowrap;">Kredit</th>
                                <th style="text-align: right; white-space: nowrap;">Saldo Berjalan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($data['rows'] as $idx => $row)
                                @php
                                    $srcPill = match ($row['ref_type']) {
                                        'INVOICE', 'TRANS_KAS', 'TRANS_BANK' => 'gl-p-blue',
                                        'TRANS_BANK_MASUK', 'TRANS_KAS_MASUK', 'TRANS_TRANSFER_MASUK', 'INV_PAYMENT', 'NPB_SETTLEMENT', 'PINJAMAN_BAYAR' => 'gl-p-emerald',
                                        'TRANS_KAS_KELUAR', 'OPERASIONAL_PAY', 'PAYROLL_BORONGAN', 'BPJS_REMITTANCE', 'PINJAMAN_CAIR' => 'gl-p-amber',
                                        'JOURNAL_MEMORIAL', 'PAYROLL' => 'gl-p-violet',
                                        'TRANS_BANK_KELUAR', 'TRANS_TRANSFER_KELUAR', 'PO_BILLING', 'PO_BILL_PAY', 'NPB_DISBURSEMENT' => 'gl-p-rose',
                                        default => 'gl-p-gray',
                                    };
                                @endphp
                                <tr>
                                    <td style="text-align: center;" class="gl-t-muted">{{ $idx + 1 }}</td>
                                    <td style="text-align: center; white-space: nowrap; color: var(--gl-text-secondary);">{{ $row['tanggal'] }}</td>
                                    <td style="min-width: 210px;">
                                        <span class="gl-code">{{ $row['kode_akun'] }}</span>
                                        <span style="margin-left: 6px; font-weight: 500;">{{ $row['nama_akun'] }}</span>
                                    </td>
                                    <td style="text-align: center;">
                                        <span class="gl-pill {{ $srcPill }}">{{ $row['ref_label'] }}</span>
                                    </td>
                                    <td style="white-space: nowrap;" class="gl-t-blue">{{ $row['reference_no'] }}</td>
                                    <td class="gl-remarks">{{ $row['remarks'] }}</td>
                                    <td style="text-align: right; white-space: nowrap;" class="{{ $row['debit'] > 0 ? 'gl-t-blue' : 'gl-t-muted' }}">
                                        {{ $row['debit'] > 0 ? $fmt($row['debit'], 2) : '—' }}
                                    </td>
                                    <td style="text-align: right; white-space: nowrap;" class="{{ $row['kredit'] > 0 ? 'gl-t-violet' : 'gl-t-muted' }}">
                                        {{ $row['kredit'] > 0 ? $fmt($row['kredit'], 2) : '—' }}
                                    </td>
                                    <td style="text-align: right; white-space: nowrap;" class="gl-t-emerald">
                                        {{ $fmt($row['running_balance'], 2) }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="gl-empty">Tidak ada mutasi jurnal yang sesuai dengan filter.</td>
                                </tr>
                            @endforelse
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="6" style="text-align: left; color: var(--gl-text-secondary);">
                                    Total Mutasi ({{ number_format(count($data['rows']), 0, ',', '.') }} baris)
                                </td>
                                <td style="text-align: right;" class="gl-t-blue">{{ $fmt($data['total_debit'], 2) }}</td>
                                <td style="text-align: right;" class="gl-t-violet">{{ $fmt($data['total_kredit'], 2) }}</td>
                                <td style="text-align: right;" class="gl-t-emerald">
                                    @if($afm)
                                        Netto: {{ $fmt($afm['filtered_net'], 2) }}
                                    @else
                                        {{ $data['is_balanced'] ? '✓ Balance' : 'Selisih' }}
                                    @endif
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </div>

        @include('filament.admin.partials.finance-bank-balances-card', [
            'bankSummary'    => $data['cash_bank_summary'] ?? null,
            'highlightCoaId' => $this->selectedCoaId,
        ])
    </div>
</x-filament-panels::page>
