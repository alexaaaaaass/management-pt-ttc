<style>
    .fr-page {
        --fr-surface: #ffffff;
        --fr-surface-subtle: #f8fafc;
        --fr-surface-elevated: #f1f5f9;
        --fr-border: #e5e7eb;
        --fr-border-subtle: #f1f5f9;
        --fr-text: #0f172a;
        --fr-text-secondary: #475569;
        --fr-text-muted: #64748b;
        --fr-hover: #f8fafc;
        --fr-chip-bg: #f1f5f9;
        --fr-chip-fg: #334155;
        --fr-chip-border: #e2e8f0;
        --fr-blue: #2563eb;
        --fr-violet: #1e3a5f;
        --fr-emerald: #047857;
        --fr-amber: #b45309;
        --fr-rose: #b91c1c;
        --fr-b-blue-bg: #eff6ff;
        --fr-b-blue-fg: #1d4ed8;
        --fr-b-violet-bg: #f5f3ff;
        --fr-b-violet-fg: #6d28d9;
        --fr-b-emerald-bg: #ecfdf5;
        --fr-b-emerald-fg: #047857;
        --fr-b-amber-bg: #fffbeb;
        --fr-b-amber-fg: #b45309;
        --fr-b-rose-bg: #fef2f2;
        --fr-b-rose-fg: #b91c1c;
        --fr-b-gray-bg: #f1f5f9;
        --fr-b-gray-fg: #475569;

        display: flex;
        flex-direction: column;
        gap: 16px;
        color: var(--fr-text);
    }

    .dark .fr-page {
        --fr-surface: #18181b;
        --fr-surface-subtle: rgba(255, 255, 255, 0.03);
        --fr-surface-elevated: rgba(255, 255, 255, 0.05);
        --fr-border: rgba(255, 255, 255, 0.09);
        --fr-border-subtle: rgba(255, 255, 255, 0.06);
        --fr-text: #f8fafc;
        --fr-text-secondary: #cbd5e1;
        --fr-text-muted: #94a3b8;
        --fr-hover: rgba(255, 255, 255, 0.03);
        --fr-chip-bg: rgba(255, 255, 255, 0.05);
        --fr-chip-fg: #cbd5e1;
        --fr-chip-border: rgba(255, 255, 255, 0.09);
        --fr-blue: #60a5fa;
        --fr-violet: #93c5fd;
        --fr-emerald: #34d399;
        --fr-amber: #fbbf24;
        --fr-rose: #f87171;
        --fr-b-blue-bg: rgba(59, 130, 246, 0.14);
        --fr-b-blue-fg: #93c5fd;
        --fr-b-violet-bg: rgba(139, 92, 246, 0.15);
        --fr-b-violet-fg: #c4b5fd;
        --fr-b-emerald-bg: rgba(16, 185, 129, 0.14);
        --fr-b-emerald-fg: #6ee7b7;
        --fr-b-amber-bg: rgba(245, 158, 11, 0.14);
        --fr-b-amber-fg: #fcd34d;
        --fr-b-rose-bg: rgba(244, 63, 94, 0.14);
        --fr-b-rose-fg: #fda4af;
        --fr-b-gray-bg: rgba(255, 255, 255, 0.07);
        --fr-b-gray-fg: #cbd5e1;
    }

    /* Compact Control Bar */
    .fr-bar {
        background: var(--fr-surface);
        border: 1px solid var(--fr-border);
        border-radius: 12px;
        padding: 12px 16px;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }

    .fr-bar-group {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
        min-width: 0;
        max-width: 100%;
    }

    .fr-bar-label {
        font-size: 12px;
        font-weight: 500;
        color: var(--fr-text-muted);
        white-space: nowrap;
    }

    .fr-input {
        border: 1px solid var(--fr-border);
        background-color: var(--fr-surface-subtle) !important;
        color: var(--fr-text);
        border-radius: 8px;
        padding: 6px 11px;
        font-size: 12.5px;
        font-weight: 500;
        line-height: 1.35;
        max-width: 100%;
        box-sizing: border-box;
        transition: border-color 0.15s ease;
    }

    select.fr-input {
        appearance: none !important;
        -webkit-appearance: none !important;
        background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%2394a3b8' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.75' d='M6 8l4 4 4-4'/%3e%3c/svg%3e") !important;
        background-position: right 0.55rem center !important;
        background-repeat: no-repeat !important;
        background-size: 1.05em 1.05em !important;
        padding-right: 30px !important;
        cursor: pointer;
    }

    .fr-input:hover {
        border-color: var(--fr-blue);
    }

    .fr-input:focus-visible {
        border-color: var(--fr-blue);
        outline: 2px solid var(--fr-blue);
        outline-offset: 2px;
    }

    .fr-chip-btn {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 6px 11px;
        border-radius: 8px;
        font-size: 12px;
        font-weight: 500;
        border: 1px solid var(--fr-chip-border);
        background: var(--fr-chip-bg);
        color: var(--fr-chip-fg);
        cursor: pointer;
        text-decoration: none;
        white-space: nowrap;
        transition: border-color 0.15s ease, color 0.15s ease, background-color 0.15s ease;
    }

    .fr-chip-btn:hover {
        border-color: var(--fr-blue);
        color: var(--fr-blue);
    }

    .fr-chip-btn.is-active {
        background: var(--fr-b-blue-bg);
        border-color: rgba(59, 130, 246, 0.4);
        color: var(--fr-b-blue-fg);
        font-weight: 600;
    }

    /* Segmented Tabs */
    .fr-seg {
        display: inline-flex;
        flex-wrap: wrap;
        padding: 3px;
        border-radius: 9px;
        background: var(--fr-chip-bg);
        border: 1px solid var(--fr-chip-border);
        gap: 3px;
    }

    .fr-seg-btn {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 6px 12px;
        border-radius: 7px;
        border: none;
        font-size: 12.5px;
        font-weight: 500;
        color: var(--fr-text-secondary);
        background: transparent;
        cursor: pointer;
        transition: background-color 0.15s ease, color 0.15s ease;
    }

    .fr-seg-btn:hover { color: var(--fr-text); }

    .fr-seg-btn.is-active {
        background: #2563eb;
        color: #ffffff;
        font-weight: 600;
    }

    .fr-seg-count {
        font-size: 11px;
        font-weight: 600;
        padding: 1px 7px;
        border-radius: 999px;
        background: rgba(148, 163, 184, 0.18);
        font-variant-numeric: tabular-nums;
    }

    .fr-seg-btn.is-active .fr-seg-count {
        background: rgba(255, 255, 255, 0.22);
        color: #ffffff;
    }

    /* 4 Executive KPI Cards */
    .fr-kpi-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
    }

    @media (max-width: 1120px) {
        .fr-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }

    @media (max-width: 640px) {
        .fr-kpi-grid { grid-template-columns: 1fr; }
    }

    .fr-kpi {
        background: var(--fr-surface);
        border: 1px solid var(--fr-border);
        border-radius: 12px;
        padding: 16px 18px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }

    .fr-kpi.is-positive {
        border-color: rgba(16, 185, 129, 0.28);
        background: var(--fr-b-emerald-bg);
    }

    .fr-kpi.is-negative {
        border-color: rgba(244, 63, 94, 0.28);
        background: var(--fr-b-rose-bg);
    }

    .fr-kpi-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
    }

    .fr-kpi-head {
        display: flex;
        align-items: center;
        gap: 7px;
        min-width: 0;
    }

    .fr-dot {
        width: 7px;
        height: 7px;
        border-radius: 999px;
        flex-shrink: 0;
    }

    .fr-kpi-label {
        font-size: 12px;
        font-weight: 500;
        color: var(--fr-text-muted);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .fr-kpi-val {
        margin-top: 9px;
        font-size: 21px;
        font-weight: 700;
        letter-spacing: -0.025em;
        line-height: 1.2;
        font-variant-numeric: tabular-nums;
        color: var(--fr-text);
        white-space: nowrap;
    }

    .fr-kpi-sub {
        margin-top: 6px;
        font-size: 11.5px;
        color: var(--fr-text-muted);
        font-variant-numeric: tabular-nums;
    }

    /* Cards & Accounting Tables */
    .fr-card {
        background: var(--fr-surface);
        border: 1px solid var(--fr-border);
        border-radius: 12px;
        overflow: hidden;
    }

    .fr-card-head {
        padding: 14px 20px;
        border-bottom: 1px solid var(--fr-border-subtle);
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }

    .fr-card-title {
        font-size: 14px;
        font-weight: 600;
        color: var(--fr-text);
    }

    .fr-card-sub {
        margin-top: 2px;
        font-size: 12px;
        color: var(--fr-text-muted);
    }

    .fr-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 16px;
    }

    @media (max-width: 1024px) {
        .fr-grid-2 { grid-template-columns: 1fr; }
    }

    .fr-table-wrap {
        width: 100%;
        max-width: 100%;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }

    table.fr-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
        font-variant-numeric: tabular-nums;
    }

    table.fr-table thead th {
        background: var(--fr-surface-subtle);
        color: var(--fr-text-muted);
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding: 11px 16px;
        border-bottom: 1px solid var(--fr-border);
        white-space: nowrap;
    }

    table.fr-table tbody td {
        padding: 12px 16px;
        border-bottom: 1px solid var(--fr-border-subtle);
        vertical-align: middle;
        color: var(--fr-text);
    }

    table.fr-table tbody tr:last-child td { border-bottom: none; }
    table.fr-table tbody tr:hover td { background: var(--fr-hover); }

    table.fr-table tfoot td {
        background: var(--fr-surface-subtle);
        color: var(--fr-text);
        font-weight: 600;
        font-size: 13px;
        padding: 13px 16px;
        border-top: 1px solid var(--fr-border);
        white-space: nowrap;
    }

    /* Statement-Specific Row Tiers */
    tr.fr-row-group td {
        background: var(--fr-surface-subtle);
        color: var(--fr-text);
        font-weight: 600;
        font-size: 12px;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding: 10px 16px;
        border-top: 1px solid var(--fr-border-subtle);
        border-bottom: 1px solid var(--fr-border-subtle);
    }

    tr.fr-row-sub td {
        background: var(--fr-surface-elevated);
        font-weight: 600;
        padding: 12px 16px;
        border-top: 1px solid var(--fr-border);
        border-bottom: 1px solid var(--fr-border);
    }

    tr.fr-row-major td {
        background: var(--fr-b-blue-bg);
        color: var(--fr-text);
        font-weight: 700;
        font-size: 13.5px;
        padding: 13px 16px;
        border-top: 1px solid rgba(59, 130, 246, 0.25);
        border-bottom: 1px solid rgba(59, 130, 246, 0.25);
    }

    tr.fr-row-profit td {
        background: var(--fr-b-emerald-bg);
        color: var(--fr-b-emerald-fg);
        font-weight: 700;
        font-size: 14.5px;
        padding: 15px 16px;
        border-top: 1.5px solid rgba(16, 185, 129, 0.35);
    }

    tr.fr-row-loss td {
        background: var(--fr-b-rose-bg);
        color: var(--fr-b-rose-fg);
        font-weight: 700;
        font-size: 14.5px;
        padding: 15px 16px;
        border-top: 1.5px solid rgba(244, 63, 94, 0.35);
    }

    /* Chips, Badges & Semantic Colors */
    .fr-code {
        display: inline-block;
        padding: 2px 8px;
        border-radius: 6px;
        font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
        font-size: 11.5px;
        font-weight: 600;
        background: var(--fr-chip-bg);
        border: 1px solid var(--fr-chip-border);
        color: var(--fr-text-secondary);
        white-space: nowrap;
    }

    .fr-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 2px 9px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 600;
        white-space: nowrap;
    }

    .fr-p-blue { background: var(--fr-b-blue-bg); color: var(--fr-b-blue-fg); }
    .fr-p-violet { background: var(--fr-b-violet-bg); color: var(--fr-b-violet-fg); }
    .fr-p-emerald { background: var(--fr-b-emerald-bg); color: var(--fr-b-emerald-fg); }
    .fr-p-amber { background: var(--fr-b-amber-bg); color: var(--fr-b-amber-fg); }
    .fr-p-rose { background: var(--fr-b-rose-bg); color: var(--fr-b-rose-fg); }
    .fr-p-gray { background: var(--fr-b-gray-bg); color: var(--fr-b-gray-fg); }

    .fr-t-blue { color: var(--fr-blue); font-weight: 600; }
    .fr-t-violet { color: var(--fr-violet); font-weight: 600; }
    .fr-t-emerald { color: var(--fr-emerald); font-weight: 600; }
    .fr-t-amber { color: var(--fr-amber); font-weight: 600; }
    .fr-t-rose { color: var(--fr-rose); font-weight: 600; }
    .fr-t-muted { color: var(--fr-text-muted); }

    .fr-alert {
        padding: 12px 16px;
        border-radius: 10px;
        font-size: 12.5px;
        line-height: 1.5;
    }

    .fr-alert-amber {
        background: var(--fr-b-amber-bg);
        color: var(--fr-b-amber-fg);
        border: 1px solid rgba(245, 158, 11, 0.25);
    }

    .fr-alert-blue {
        background: var(--fr-b-blue-bg);
        color: var(--fr-text-secondary);
        border: 1px solid rgba(59, 130, 246, 0.22);
    }

    .fr-col-foot {
        padding: 14px 20px;
        border-top: 1px solid var(--fr-border);
        background: var(--fr-surface-elevated);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        font-size: 14px;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
    }

    .fr-act-link {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 4px 9px;
        border-radius: 7px;
        font-size: 12px;
        font-weight: 500;
        color: var(--fr-text-secondary);
        text-decoration: none;
        transition: background-color 0.15s ease, color 0.15s ease;
    }

    .fr-act-link:hover {
        background: var(--fr-chip-bg);
        color: var(--fr-blue);
    }

    .fr-empty {
        padding: 32px 20px;
        text-align: center;
        font-size: 12.5px;
        color: var(--fr-text-muted);
    }

    @media (max-width: 1024px) {
        .fr-kpi-val { font-size: 18.5px; }
    }

    @media (max-width: 640px) {
        .fr-bar { padding: 10px 12px; gap: 10px; }
        .fr-bar-group { width: 100%; gap: 6px; }
        .fr-bar-group .fr-input { flex: 1 1 120px; min-width: 0 !important; font-size: 12px; }
        .fr-bar-group .fr-chip-btn {
            flex: 1 1 calc(50% - 4px);
            min-width: 0;
            justify-content: center;
            text-align: center;
            padding: 6px 8px;
            font-size: 11.5px;
        }
        .fr-seg {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 4px;
            width: 100%;
        }
        .fr-seg-btn {
            min-width: 0;
            justify-content: center;
            text-align: center;
            white-space: normal;
            padding: 6px 8px;
            font-size: 11px;
        }
        .fr-kpi { padding: 13px 14px; }
        .fr-kpi-val { font-size: 16px; white-space: normal; overflow-wrap: anywhere; }
        .fr-card-head { padding: 12px 14px; }
        .fr-card-title { font-size: 13px; }
        .fr-col-foot { flex-wrap: wrap; padding: 12px 14px; font-size: 12px; }
        table.fr-table { font-size: 11.5px; }
        table.fr-table thead th,
        table.fr-table tbody td,
        table.fr-table tfoot td { padding: 9px 11px; }
    }

    @media (max-width: 480px) {
        .fr-bar-group > .fr-bar-label {
            flex: 1 1 100%;
            font-size: 10px;
            line-height: 1.2;
        }
        .fr-bar-group > input[type="date"].fr-input,
        .fr-bar-group > select.fr-input,
        .fr-bar-group > input[type="text"].fr-input {
            flex: 1 1 100%;
            width: 100% !important;
        }
    }

    @media print {
        @page { margin: 8mm; }
        *, .dark *, .dark {
            color: #0f172a !important;
            background-color: transparent !important;
            box-shadow: none !important;
        }
        .fi-sidebar, .fi-topbar, .fi-breadcrumbs, .fi-header-actions, .fi-footer,
        .ttc-finance-tabs-nav, .fr-bar, .fr-hide-print {
            display: none !important;
        }
        .fr-kpi-grid { grid-template-columns: repeat(4, 1fr) !important; gap: 8px !important; }
        .fr-kpi, .fr-card { border: 1px solid #cbd5e1 !important; }
        .fr-table-wrap { overflow: visible !important; }
        table.fr-table { font-size: 10px !important; }
        table.fr-table th, table.fr-table td { padding: 5px 8px !important; }
    }
</style>
