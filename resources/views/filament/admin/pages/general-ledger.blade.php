<x-filament-panels::page>
    @php
        $data = $this->ledgerData;
        $fmt = fn ($val, $dec = 0) => 'Rp ' . number_format((float) $val, $dec, ',', '.');
        $afm = $data['account_filter_meta'] ?? null;
        $isInvalidDateRange = ! empty($data['is_invalid_date_range']);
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
            'INVOICE'               => 'Invoice Penjualan',
            'INV_PAYMENT'           => 'Pembayaran Bon/Invoice',
            'PO_BILLING'            => 'Tagihan PO',
            'PO_BILL_PAY'           => 'Pembayaran PO',
            'OPERASIONAL_PAY'       => 'Operasional / Komisi Sales',
            'JOURNAL_MEMORIAL'      => 'Jurnal Memorial / HPP',
            'NPB_DISBURSEMENT'      => 'Pencairan NPB',
            'NPB_SETTLEMENT'        => 'Penyelesaian NPB (LPJ)',
            'PAYROLL'               => 'Penggajian (Payroll)',
            'PAYROLL_BORONGAN'      => 'Payroll Borongan',
        ];

        $periodCompact = \Carbon\Carbon::parse($this->startDate ?: '2026-01-01')->format('d/m/y')
            . ' - '
            . \Carbon\Carbon::parse($this->endDate ?: '2026-12-31')->format('d/m/y');

        $loadingTargets = 'setActiveView,startDate,endDate,selectedCoaId,selectedRefType,searchQuery,setPreset,filterByAccount,clearAccountFilter,resetFilters';
    @endphp

    <style>
        .gl-page {
            --gl-surface: #ffffff;
            --gl-surface-subtle: #f8fafc;
            --gl-border: #e2e8f0;
            --gl-border-subtle: #f1f5f9;
            --gl-text: #0f172a;
            --gl-text-secondary: #475569;
            --gl-text-muted: #64748b;
            --gl-hover: #f8fafc;
            --gl-chip-bg: #f1f5f9;
            --gl-chip-fg: #334155;
            --gl-chip-border: #e2e8f0;
            --gl-blue: #2563eb;
            --gl-blue-hover: #1d4ed8;
            --gl-emerald: #047857;
            --gl-amber: #b45309;
            --gl-rose: #b91c1c;
            --gl-b-blue-bg: #eff6ff;
            --gl-b-blue-fg: #1d4ed8;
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
            --gl-text-muted: #a1a1aa;
            --gl-hover: rgba(255, 255, 255, 0.03);
            --gl-chip-bg: rgba(255, 255, 255, 0.05);
            --gl-chip-fg: #cbd5e1;
            --gl-chip-border: rgba(255, 255, 255, 0.09);
            --gl-blue: #60a5fa;
            --gl-blue-hover: #3b82f6;
            --gl-emerald: #34d399;
            --gl-amber: #fbbf24;
            --gl-rose: #f87171;
            --gl-b-blue-bg: rgba(59, 130, 246, 0.14);
            --gl-b-blue-fg: #93c5fd;
            --gl-b-emerald-bg: rgba(16, 185, 129, 0.14);
            --gl-b-emerald-fg: #6ee7b7;
            --gl-b-amber-bg: rgba(245, 158, 11, 0.14);
            --gl-b-amber-fg: #fcd34d;
            --gl-b-rose-bg: rgba(244, 63, 94, 0.14);
            --gl-b-rose-fg: #fda4af;
            --gl-b-gray-bg: rgba(255, 255, 255, 0.07);
            --gl-b-gray-fg: #cbd5e1;
        }

        /* Single Flat View & Filter Bar */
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
            border-radius: 8px;
            background: var(--gl-chip-bg);
            gap: 3px;
        }

        .gl-seg-btn {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 6px 12px;
            border-radius: 8px;
            border: none;
            font-size: 12.5px;
            font-weight: 500;
            color: var(--gl-text-secondary);
            background: transparent;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .gl-seg-btn:hover {
            color: var(--gl-text);
            background: var(--gl-hover);
        }

        .gl-seg-btn:active {
            opacity: 0.88;
        }

        .gl-seg-btn.is-active {
            background: #2563eb;
            color: #ffffff;
            font-weight: 600;
        }

        .gl-seg-btn.is-active:hover {
            background: #1d4ed8;
            color: #ffffff;
        }

        .gl-seg-count {
            font-size: 11px;
            font-weight: 600;
            padding: 1px 7px;
            border-radius: 999px;
            background: rgba(100, 116, 139, 0.14);
            color: var(--gl-text-secondary);
            font-variant-numeric: tabular-nums;
        }

        .gl-seg-btn.is-active .gl-seg-count {
            background: rgba(15, 23, 42, 0.24);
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
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }

        .gl-trigger:hover {
            border-color: var(--gl-blue);
            color: var(--gl-text);
        }

        .gl-trigger:active {
            opacity: 0.88;
        }

        .gl-trigger.is-open {
            background: var(--gl-b-blue-bg);
            border-color: rgba(37, 99, 235, 0.45);
            color: var(--gl-b-blue-fg);
            font-weight: 600;
        }

        .gl-trigger.has-value {
            border-color: rgba(37, 99, 235, 0.35);
            color: var(--gl-text);
        }

        .gl-trigger-val {
            font-size: 11px;
            font-weight: 600;
            padding: 1px 7px;
            border-radius: 999px;
            background: var(--gl-b-blue-bg);
            color: var(--gl-b-blue-fg);
            max-width: 128px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }

        .gl-trigger svg {
            width: 14px;
            height: 14px;
            flex-shrink: 0;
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
            border-color: rgba(185, 28, 28, 0.35);
            color: var(--gl-b-rose-fg);
        }

        /* Focused Filter Drawer */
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
            font-size: 12px;
            font-weight: 500;
            color: var(--gl-text-secondary);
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

        .gl-input:hover {
            border-color: var(--gl-blue);
        }

        .gl-input:focus-visible {
            border-color: var(--gl-blue);
            outline: 2px solid var(--gl-blue);
            outline-offset: 2px;
        }

        .gl-chip-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 11px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 500;
            border: 1px solid var(--gl-chip-border);
            background: var(--gl-chip-bg);
            color: var(--gl-chip-fg);
            cursor: pointer;
            text-decoration: none;
            transition: border-color 0.15s ease, color 0.15s ease, background-color 0.15s ease;
        }

        .gl-chip-btn:hover {
            border-color: var(--gl-blue);
            color: var(--gl-blue);
        }

        .gl-chip-btn:active {
            opacity: 0.88;
        }

        .gl-chip-btn svg {
            width: 14px;
            height: 14px;
            flex-shrink: 0;
        }

        .gl-close-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border-radius: 8px;
            border: 1px solid var(--gl-chip-border);
            background: transparent;
            color: var(--gl-text-secondary);
            cursor: pointer;
            font-size: 16px;
            line-height: 1;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .gl-close-btn:hover {
            background: var(--gl-chip-bg);
            color: var(--gl-text);
        }

        .gl-close-btn:active {
            opacity: 0.85;
        }

        /* Hierarchical Summary KPI Strip (focal card weighted higher) */
        .gl-kpi-grid {
            display: grid;
            grid-template-columns: 1.25fr 1fr 1fr 0.85fr;
            gap: 14px;
        }

        @media (max-width: 1120px) {
            .gl-kpi-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 640px) {
            .gl-kpi-grid {
                grid-template-columns: 1fr;
            }
        }

        .gl-kpi {
            background: var(--gl-surface);
            border: 1px solid var(--gl-border);
            border-radius: 12px;
            padding: 15px 18px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .gl-kpi.is-primary {
            background: var(--gl-surface-subtle);
            border-color: rgba(37, 99, 235, 0.28);
        }

        .dark .gl-kpi.is-primary {
            border-color: rgba(96, 165, 250, 0.26);
        }

        .gl-kpi-label {
            font-size: 12px;
            font-weight: 500;
            color: var(--gl-text-muted);
        }

        .gl-kpi-val {
            margin-top: 8px;
            font-size: 19px;
            font-weight: 600;
            letter-spacing: -0.02em;
            line-height: 1.25;
            font-variant-numeric: tabular-nums;
            color: var(--gl-text);
            white-space: nowrap;
        }

        .gl-kpi.is-primary .gl-kpi-val {
            font-size: 21px;
        }

        .gl-kpi-val.is-pos { color: var(--gl-emerald); }
        .gl-kpi-val.is-neg { color: var(--gl-rose); }

        .gl-kpi-sub {
            margin-top: 6px;
            font-size: 11.5px;
            color: var(--gl-text-muted);
            font-variant-numeric: tabular-nums;
        }

        /* Main Table Card & States */
        .gl-main-card {
            background: var(--gl-surface);
            border: 1px solid var(--gl-border);
            border-radius: 12px;
            overflow: hidden;
        }

        .gl-loading-bar {
            display: none;
            align-items: center;
            gap: 8px;
            padding: 9px 18px;
            background: var(--gl-surface-subtle);
            border-bottom: 1px solid var(--gl-border-subtle);
            color: var(--gl-text-secondary);
            font-size: 12px;
            font-weight: 500;
        }

        .gl-error-banner {
            padding: 12px 18px;
            border-bottom: 1px solid var(--gl-border-subtle);
            background: var(--gl-b-rose-bg);
            color: var(--gl-b-rose-fg);
            font-size: 12.5px;
            line-height: 1.45;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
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
            font-size: 13.5px;
            font-weight: 600;
            color: var(--gl-text);
        }

        .gl-account-meta {
            margin-top: 3px;
            font-size: 12px;
            color: var(--gl-text-secondary);
            font-variant-numeric: tabular-nums;
        }

        .gl-account-note {
            margin-top: 3px;
            font-size: 11.5px;
            color: var(--gl-text-secondary);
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
            -webkit-overflow-scrolling: touch;
            transition: opacity 0.15s ease;
        }

        .gl-table-wrap.is-loading {
            opacity: 0.55;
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
            padding: 11px 14px;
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
            padding: 12px 14px;
            border-top: 1px solid var(--gl-border);
            white-space: nowrap;
        }

        table.gl-table td.gl-t-num {
            color: var(--gl-text);
            font-weight: 500;
        }

        table.gl-table td.gl-t-emerald {
            color: var(--gl-emerald);
            font-weight: 600;
        }

        table.gl-table td.gl-t-rose {
            color: var(--gl-rose);
            font-weight: 600;
        }

        table.gl-table td.gl-t-muted {
            color: var(--gl-text-muted);
            font-weight: 400;
        }

        table.gl-table td.gl-t-ref {
            color: var(--gl-text);
            font-weight: 500;
        }

        .gl-code {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 8px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 11.5px;
            font-weight: 500;
            background: var(--gl-chip-bg);
            border: 1px solid var(--gl-chip-border);
            color: var(--gl-text);
            white-space: nowrap;
        }

        .gl-pill {
            display: inline-flex;
            align-items: center;
            padding: 2px 9px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 600;
            white-space: nowrap;
        }

        .gl-p-blue { background: var(--gl-b-blue-bg); color: var(--gl-b-blue-fg); }
        .gl-p-emerald { background: var(--gl-b-emerald-bg); color: var(--gl-b-emerald-fg); }
        .gl-p-amber { background: var(--gl-b-amber-bg); color: var(--gl-b-amber-fg); }
        .gl-p-rose { background: var(--gl-b-rose-bg); color: var(--gl-b-rose-fg); }
        .gl-p-gray { background: var(--gl-b-gray-bg); color: var(--gl-b-gray-fg); }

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
            padding: 5px 10px;
            border-radius: 8px;
            border: none;
            background: transparent;
            color: var(--gl-blue);
            font-size: 12px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .gl-act-link:hover {
            background: var(--gl-b-blue-bg);
        }

        .gl-act-link:active {
            opacity: 0.85;
        }

        .gl-empty {
            padding: 36px 20px;
            text-align: center;
            font-size: 13px;
            color: var(--gl-text-muted);
        }

        .gl-empty-title {
            font-weight: 600;
            color: var(--gl-text);
            margin-bottom: 4px;
        }

        .gl-empty-actions {
            margin-top: 12px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            justify-content: center;
        }

        @media (max-width: 1024px) {
            .gl-kpi-val { font-size: 17.5px; }
            .gl-kpi.is-primary .gl-kpi-val { font-size: 19px; }
        }

        @media (max-width: 768px) {
            .gl-seg-btn,
            .gl-trigger,
            .gl-chip-btn,
            .gl-act-link {
                min-height: 44px;
            }
            .gl-close-btn {
                min-width: 44px;
                min-height: 44px;
            }
        }

        @media (max-width: 640px) {
            .gl-bar { padding: 10px 12px; }
            .gl-seg { width: 100%; flex-wrap: wrap; }
            .gl-seg-btn { flex: 1 1 auto; justify-content: center; padding: 6px 8px; font-size: 12px; }
            .gl-divider { display: none; }
            .gl-drawer { padding: 12px; align-items: stretch; }
            .gl-drawer-body { width: 100%; }
            .gl-field { flex: 1 1 135px; }
            .gl-field-wide { flex: 1 1 100%; max-width: 100%; }
            .gl-kpi { padding: 13px 14px; }
            .gl-kpi-val,
            .gl-kpi.is-primary .gl-kpi-val { font-size: 16.5px; white-space: normal; overflow-wrap: anywhere; }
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
            .ttc-finance-tabs-nav, .gl-bar, .gl-drawer, .gl-loading-bar, .gl-hide-print {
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

        {{-- View Switcher & Reactive Filter Bar --}}
        <div class="gl-bar">
            <div class="gl-seg" role="tablist" aria-label="Tampilan Buku Besar">
                <button
                    type="button"
                    role="tab"
                    id="gl-tab-summary"
                    aria-controls="gl-panel-main"
                    aria-selected="{{ $this->activeView === 'summary' ? 'true' : 'false' }}"
                    wire:click="setActiveView('summary')"
                    class="gl-seg-btn {{ $this->activeView === 'summary' ? 'is-active' : '' }}"
                >
                    <span>Ringkasan per Akun</span>
                    <span class="gl-seg-count">{{ $data['active_coa_count'] }}</span>
                </button>

                <button
                    type="button"
                    role="tab"
                    id="gl-tab-mutations"
                    aria-controls="gl-panel-main"
                    aria-selected="{{ $this->activeView === 'mutations' ? 'true' : 'false' }}"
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
                    aria-expanded="{{ $this->activeFilterPanel === 'periode' ? 'true' : 'false' }}"
                    wire:click="toggleFilterPanel('periode')"
                    class="gl-trigger {{ $this->activeFilterPanel === 'periode' ? 'is-open' : '' }} {{ $this->periodModified ? 'has-value' : '' }}"
                >
                    <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                    </svg>
                    <span>Periode</span>
                    @if($this->periodModified)
                        <span class="gl-trigger-val">{{ $periodCompact }}</span>
                    @endif
                </button>

                <button
                    type="button"
                    aria-expanded="{{ $this->activeFilterPanel === 'coa' ? 'true' : 'false' }}"
                    wire:click="toggleFilterPanel('coa')"
                    class="gl-trigger {{ $this->activeFilterPanel === 'coa' ? 'is-open' : '' }} {{ $this->selectedCoaId !== '' ? 'has-value' : '' }}"
                >
                    <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25" />
                    </svg>
                    <span>Akun COA</span>
                    @if($afm)
                        <span class="gl-trigger-val">{{ $afm['kode_akun'] }}</span>
                    @endif
                </button>

                <button
                    type="button"
                    aria-expanded="{{ $this->activeFilterPanel === 'sumber' ? 'true' : 'false' }}"
                    wire:click="toggleFilterPanel('sumber')"
                    class="gl-trigger {{ $this->activeFilterPanel === 'sumber' ? 'is-open' : '' }} {{ $this->selectedRefType !== '' ? 'has-value' : '' }}"
                >
                    <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 0 1-.659 1.591l-5.432 5.432a2.25 2.25 0 0 0-.659 1.591v2.927a2.25 2.25 0 0 1-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 0 0-.659-1.591L3.659 7.409A2.25 2.25 0 0 1 3 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0 1 12 3Z" />
                    </svg>
                    <span>Sumber</span>
                    @if($this->selectedRefType !== '')
                        <span class="gl-trigger-val">{{ $refLabels[$this->selectedRefType] ?? $this->selectedRefType }}</span>
                    @endif
                </button>

                <button
                    type="button"
                    aria-expanded="{{ $this->activeFilterPanel === 'search' ? 'true' : 'false' }}"
                    wire:click="toggleFilterPanel('search')"
                    class="gl-trigger {{ $this->activeFilterPanel === 'search' ? 'is-open' : '' }} {{ trim($this->searchQuery) !== '' ? 'has-value' : '' }}"
                >
                    <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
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
                    aria-pressed="{{ $this->showSummaryCards ? 'true' : 'false' }}"
                    wire:click="toggleSummaryCards"
                    class="gl-trigger {{ $this->showSummaryCards ? 'is-open' : '' }}"
                    title="Tampilkan atau sembunyikan kartu ringkasan saldo"
                >
                    <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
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

        {{-- Focused Filter Drawer (closable via Escape or button) --}}
        @if($this->activeFilterPanel !== '')
            <div class="gl-drawer" x-data x-on:keydown.escape.window="$wire.set('activeFilterPanel', '')">
                @if($this->activeFilterPanel === 'periode')
                    <div class="gl-drawer-body">
                        <div class="gl-field">
                            <label for="gl-start-date">Periode Mulai</label>
                            <input id="gl-start-date" type="date" wire:model.live="startDate" class="gl-input" />
                        </div>
                        <div class="gl-field">
                            <label for="gl-end-date">Periode Akhir</label>
                            <input id="gl-end-date" type="date" wire:model.live="endDate" class="gl-input" />
                        </div>
                        <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap; padding-bottom: 1px;">
                            <button type="button" wire:click="setPreset('this_month')" class="gl-chip-btn">Bulan Ini</button>
                            <button type="button" wire:click="setPreset('last_month')" class="gl-chip-btn">Bulan Lalu</button>
                            <button type="button" wire:click="setPreset('this_year')" class="gl-chip-btn">Tahun 2026</button>
                        </div>
                    </div>
                @elseif($this->activeFilterPanel === 'coa')
                    <div class="gl-drawer-body">
                        <div class="gl-field gl-field-wide">
                            <label for="gl-select-coa">Pilih Akun Buku Besar (COA)</label>
                            <select id="gl-select-coa" wire:model.live="selectedCoaId" class="gl-input">
                                <option value="">Semua Akun ({{ $data['active_coa_count'] }} akun aktif)</option>
                                @foreach($data['coa_options'] as $id => $label)
                                    <option value="{{ $id }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                @elseif($this->activeFilterPanel === 'sumber')
                    <div class="gl-drawer-body">
                        <div class="gl-field gl-field-wide" style="max-width: 400px;">
                            <label for="gl-select-sumber">Filter Sumber Transaksi</label>
                            <select id="gl-select-sumber" wire:model.live="selectedRefType" class="gl-input">
                                <option value="">Semua Sumber Transaksi</option>
                                @foreach($refLabels as $code => $lbl)
                                    <option value="{{ $code }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                @elseif($this->activeFilterPanel === 'search')
                    <div class="gl-drawer-body">
                        <div class="gl-field gl-field-wide">
                            <label for="gl-search-query">Cari No. Referensi, Nama Akun, atau Uraian Transaksi</label>
                            <input
                                id="gl-search-query"
                                type="text"
                                wire:model.live.debounce.300ms="searchQuery"
                                placeholder="Contoh: INV-26, COM-26, BCA, atau nama customer"
                                class="gl-input"
                                autofocus
                            />
                        </div>
                    </div>
                @endif

                <button
                    type="button"
                    wire:click="toggleFilterPanel('{{ $this->activeFilterPanel }}')"
                    class="gl-close-btn"
                    aria-label="Tutup panel filter"
                    title="Tutup panel filter (Esc)"
                >
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
        @endif

        {{-- Hierarchical Summary KPI Strip (primary metric weighted first) --}}
        @if($this->showSummaryCards)
            @php
                $endingBal = $afm ? (float) $afm['account_ending_balance'] : 0.0;
                $primaryValClass = $afm
                    ? ($endingBal > 0.005 ? 'is-pos' : ($endingBal < -0.005 ? 'is-neg' : ''))
                    : ($data['is_balanced'] ? 'is-pos' : 'is-neg');
            @endphp
            <div class="gl-kpi-grid">
                <div class="gl-kpi is-primary">
                    @if($afm)
                        <div class="gl-kpi-label">Saldo Akhir · {{ $afm['kode_akun'] }}</div>
                        <div class="gl-kpi-val {{ $primaryValClass }}">{{ $fmt($afm['account_ending_balance'], 2) }}</div>
                        <div class="gl-kpi-sub">Normal {{ $afm['posisi'] }} · Netto {{ $fmt($afm['filtered_net'], 2) }}</div>
                    @else
                        <div class="gl-kpi-label">Status Double-Entry</div>
                        <div class="gl-kpi-val {{ $primaryValClass }}">
                            {{ $data['is_balanced'] ? 'Seimbang' : 'Selisih' }}
                        </div>
                        <div class="gl-kpi-sub">Selisih Debit vs Kredit: {{ $fmt($data['selisih'], 2) }}</div>
                    @endif
                </div>

                <div class="gl-kpi">
                    <div class="gl-kpi-label">Total Mutasi Debit</div>
                    <div class="gl-kpi-val">{{ $fmt($data['total_debit'], 2) }}</div>
                    <div class="gl-kpi-sub">{{ number_format($data['debit_count'], 0, ',', '.') }} baris jurnal debit</div>
                </div>

                <div class="gl-kpi">
                    <div class="gl-kpi-label">Total Mutasi Kredit</div>
                    <div class="gl-kpi-val">{{ $fmt($data['total_kredit'], 2) }}</div>
                    <div class="gl-kpi-sub">{{ number_format($data['kredit_count'], 0, ',', '.') }} baris jurnal kredit</div>
                </div>

                <div class="gl-kpi">
                    <div class="gl-kpi-label">Volume Mutasi</div>
                    <div class="gl-kpi-val">{{ number_format($data['total_rows'], 0, ',', '.') }} <span style="font-size: 13px; font-weight: 500; color: var(--gl-text-muted);">baris</span></div>
                    <div class="gl-kpi-sub">{{ $data['active_coa_count'] }} akun aktif · {{ $periodCompact }}</div>
                </div>
            </div>
        @endif

        {{-- Main Table Card --}}
        <div
            class="gl-main-card"
            id="gl-panel-main"
            role="tabpanel"
            aria-labelledby="{{ $this->activeView === 'summary' ? 'gl-tab-summary' : 'gl-tab-mutations' }}"
        >
            <div class="gl-loading-bar" wire:loading.flex wire:target="{{ $loadingTargets }}" role="status" aria-live="polite">
                Memuat data buku besar...
            </div>

            @if($isInvalidDateRange)
                <div class="gl-error-banner" role="alert">
                    <div>
                        <strong>Rentang periode tidak valid:</strong> Periode Mulai ({{ $this->startDate }}) tidak boleh melebihi Periode Akhir ({{ $this->endDate }}).
                    </div>
                    <button type="button" wire:click="resetFilters" class="gl-chip-btn">
                        Atur Ulang Periode
                    </button>
                </div>
            @endif

            @if($this->activeView === 'mutations' && $afm)
                <div class="gl-account-banner">
                    <div>
                        <div class="gl-account-title">
                            Buku Besar: {{ $afm['kode_akun'] }} - {{ $afm['nama_akun'] }}
                        </div>
                        <div class="gl-account-meta">
                            Saldo Normal: <strong>{{ $afm['posisi'] }}</strong>
                            @if(abs((float) $afm['prior_balance']) >= 0.01)
                                · Saldo Awal: <strong>{{ $fmt($afm['prior_balance'], 2) }}</strong>
                            @endif
                            · Saldo Akhir: <strong>{{ $fmt($afm['account_ending_balance'], 2) }}</strong>
                        </div>
                        @if(!empty($afm['is_cash_bank']))
                            <div class="gl-account-note">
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
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
                            </svg>
                            <span>Semua Akun</span>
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
                <div class="gl-table-wrap" wire:loading.class="is-loading" wire:target="{{ $loadingTargets }}">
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
                                @php
                                    $accSaldoClass = (float) $acc['saldo_akhir'] > 0.005
                                        ? 'gl-t-emerald'
                                        : ((float) $acc['saldo_akhir'] < -0.005 ? 'gl-t-rose' : 'gl-t-muted');
                                @endphp
                                <tr>
                                    <td><span class="gl-code">{{ $acc['kode_akun'] }}</span></td>
                                    <td style="font-weight: 500;">{{ $acc['nama_akun'] }}</td>
                                    <td style="text-align: center;">
                                        <span class="gl-pill {{ $acc['posisi'] === 'DEBIT' ? 'gl-p-blue' : 'gl-p-gray' }}">
                                            {{ $acc['posisi'] }}
                                        </span>
                                    </td>
                                    <td style="text-align: center;" class="gl-t-muted">{{ $acc['count'] }}x</td>
                                    <td style="text-align: right;" class="{{ $acc['debit'] > 0 ? 'gl-t-num' : 'gl-t-muted' }}">
                                        {{ $fmt($acc['debit'], 2) }}
                                    </td>
                                    <td style="text-align: right;" class="{{ $acc['kredit'] > 0 ? 'gl-t-num' : 'gl-t-muted' }}">
                                        {{ $fmt($acc['kredit'], 2) }}
                                    </td>
                                    <td style="text-align: right;" class="{{ $accSaldoClass }}">
                                        {{ $fmt($acc['saldo_akhir'], 2) }}
                                    </td>
                                    <td style="text-align: right; white-space: nowrap;" class="gl-hide-print">
                                        <div class="gl-act-group">
                                            <button
                                                type="button"
                                                wire:click="filterByAccount({{ $acc['coa_id'] }})"
                                                class="gl-act-link"
                                            >
                                                Lihat Mutasi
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
                                    <td colspan="8" class="gl-empty">
                                        <div class="gl-empty-title">Belum ada mutasi akun pada periode ini</div>
                                        <div>Ubah rentang periode di atas atau catat transaksi baru untuk melihat ringkasan saldo per akun COA.</div>
                                        <div class="gl-empty-actions">
                                            @if($hasActiveFilter)
                                                <button type="button" wire:click="resetFilters" class="gl-chip-btn">Reset Semua Filter</button>
                                            @endif
                                            <a href="{{ url('/admin/jurnal-memorials/create') }}" class="gl-chip-btn">Input Jurnal Memorial</a>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @else
                <div class="gl-table-wrap" wire:loading.class="is-loading" wire:target="{{ $loadingTargets }}">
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
                                        'TRANS_BANK_KELUAR', 'TRANS_TRANSFER_KELUAR', 'PO_BILLING', 'PO_BILL_PAY', 'NPB_DISBURSEMENT' => 'gl-p-rose',
                                        default => 'gl-p-gray',
                                    };
                                    $runBalClass = (float) $row['running_balance'] > 0.005
                                        ? 'gl-t-emerald'
                                        : ((float) $row['running_balance'] < -0.005 ? 'gl-t-rose' : 'gl-t-muted');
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
                                    <td style="white-space: nowrap;" class="gl-t-ref">{{ $row['reference_no'] }}</td>
                                    <td class="gl-remarks">{{ $row['remarks'] }}</td>
                                    <td style="text-align: right; white-space: nowrap;" class="{{ $row['debit'] > 0 ? 'gl-t-num' : 'gl-t-muted' }}">
                                        {{ $row['debit'] > 0 ? $fmt($row['debit'], 2) : '-' }}
                                    </td>
                                    <td style="text-align: right; white-space: nowrap;" class="{{ $row['kredit'] > 0 ? 'gl-t-num' : 'gl-t-muted' }}">
                                        {{ $row['kredit'] > 0 ? $fmt($row['kredit'], 2) : '-' }}
                                    </td>
                                    <td style="text-align: right; white-space: nowrap;" class="{{ $runBalClass }}">
                                        {{ $fmt($row['running_balance'], 2) }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="gl-empty">
                                        <div class="gl-empty-title">Tidak ada mutasi jurnal yang cocok</div>
                                        <div>Coba longgarkan filter periode, akun COA, sumber transaksi, atau kata kunci pencarian.</div>
                                        <div class="gl-empty-actions">
                                            @if($hasActiveFilter)
                                                <button type="button" wire:click="resetFilters" class="gl-chip-btn">Reset Semua Filter</button>
                                            @else
                                                <a href="{{ url('/admin/jurnal-memorials/create') }}" class="gl-chip-btn">Input Jurnal Memorial</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        <tfoot>
                            @php
                                $footRightClass = $afm
                                    ? ((float) $afm['filtered_net'] > 0.005 ? 'gl-t-emerald' : ((float) $afm['filtered_net'] < -0.005 ? 'gl-t-rose' : 'gl-t-muted'))
                                    : ($data['is_balanced'] ? 'gl-t-emerald' : 'gl-t-rose');
                            @endphp
                            <tr>
                                <td colspan="6" style="text-align: left; color: var(--gl-text-secondary);">
                                    Total Mutasi ({{ number_format(count($data['rows']), 0, ',', '.') }} baris)
                                </td>
                                <td style="text-align: right;">{{ $fmt($data['total_debit'], 2) }}</td>
                                <td style="text-align: right;">{{ $fmt($data['total_kredit'], 2) }}</td>
                                <td style="text-align: right;" class="{{ $footRightClass }}">
                                    @if($afm)
                                        Netto: {{ $fmt($afm['filtered_net'], 2) }}
                                    @else
                                        {{ $data['is_balanced'] ? 'Seimbang' : 'Selisih' }}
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
