@once
<style>
    .hpp-ui {
        --hpp-surface: #ffffff;
        --hpp-subtle: #f8fafc;
        --hpp-border: #e2e8f0;
        --hpp-border-sub: #f1f5f9;
        --hpp-text: #0f172a;
        --hpp-text-sec: #475569;
        --hpp-text-muted: #64748b;
        --hpp-blue: #2563eb;
        --hpp-blue-bg: #eff6ff;
        --hpp-blue-fg: #1d4ed8;
        --hpp-emerald: #047857;
        --hpp-emerald-bg: #ecfdf5;
        --hpp-emerald-fg: #047857;
        --hpp-amber: #b45309;
        --hpp-amber-bg: #fffbeb;
        --hpp-amber-fg: #b45309;
        --hpp-rose: #b91c1c;
        --hpp-rose-bg: #fef2f2;
        --hpp-rose-fg: #b91c1c;

        color: var(--hpp-text);
        font-variant-numeric: tabular-nums;
    }

    .dark .hpp-ui {
        --hpp-surface: #18181b;
        --hpp-subtle: rgba(255, 255, 255, 0.03);
        --hpp-border: rgba(255, 255, 255, 0.09);
        --hpp-border-sub: rgba(255, 255, 255, 0.06);
        --hpp-text: #f8fafc;
        --hpp-text-sec: #cbd5e1;
        --hpp-text-muted: #a1a1aa;
        --hpp-blue: #60a5fa;
        --hpp-blue-bg: rgba(59, 130, 246, 0.14);
        --hpp-blue-fg: #93c5fd;
        --hpp-emerald: #34d399;
        --hpp-emerald-bg: rgba(16, 185, 129, 0.14);
        --hpp-emerald-fg: #6ee7b7;
        --hpp-amber: #fbbf24;
        --hpp-amber-bg: rgba(245, 158, 11, 0.14);
        --hpp-amber-fg: #fcd34d;
        --hpp-rose: #f87171;
        --hpp-rose-bg: rgba(244, 63, 94, 0.14);
        --hpp-rose-fg: #fda4af;
    }

    /* Live Top Costing Strip */
    .hpp-live-bar {
        display: grid;
        grid-template-columns: 1.2fr 1.15fr 1.15fr 1.3fr;
        gap: 10px;
        background: var(--hpp-subtle);
        border: 1px solid var(--hpp-border);
        border-radius: 12px;
        padding: 12px 16px;
    }

    .hpp-live-cell {
        display: flex;
        flex-direction: column;
        justify-content: center;
        min-width: 0;
        padding-right: 10px;
        border-right: 1px solid var(--hpp-border-sub);
    }

    .hpp-live-cell:last-child {
        padding-right: 0;
        border-right: none;
    }

    .hpp-live-label {
        font-size: 11px;
        font-weight: 500;
        color: var(--hpp-text-muted);
        line-height: 1.25;
    }

    .hpp-live-val {
        margin-top: 3px;
        font-size: 15.5px;
        font-weight: 600;
        color: var(--hpp-text);
        line-height: 1.25;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .hpp-live-val.is-focal {
        font-size: 17px;
        color: var(--hpp-blue);
    }

    .hpp-live-val.is-pos { color: var(--hpp-emerald); }
    .hpp-live-val.is-neg { color: var(--hpp-rose); }

    .hpp-live-sub {
        margin-top: 2px;
        font-size: 11px;
        color: var(--hpp-text-muted);
        line-height: 1.3;
    }

    .hpp-live-badges {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 6px;
        margin-top: 4px;
    }

    /* Compact Readout Strip (replaces walls of read-only inputs) */
    .hpp-readout {
        background: var(--hpp-subtle);
        border: 1px solid var(--hpp-border);
        border-radius: 12px;
        padding: 12px 16px;
    }

    .hpp-readout-head {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 10px;
        padding-bottom: 8px;
        border-bottom: 1px solid var(--hpp-border-sub);
    }

    .hpp-readout-title {
        font-size: 12px;
        font-weight: 600;
        color: var(--hpp-text-sec);
    }

    .hpp-readout-grid {
        display: grid;
        gap: 10px 14px;
    }

    .hpp-cols-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .hpp-cols-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .hpp-cols-4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    .hpp-cols-5 { grid-template-columns: repeat(5, minmax(0, 1fr)); }
    .hpp-cols-6 { grid-template-columns: repeat(6, minmax(0, 1fr)); }

    .hpp-metric {
        min-width: 0;
    }

    .hpp-metric-label {
        font-size: 11px;
        font-weight: 500;
        color: var(--hpp-text-muted);
        line-height: 1.3;
    }

    .hpp-metric-val {
        margin-top: 3px;
        font-size: 13.5px;
        font-weight: 600;
        color: var(--hpp-text);
        line-height: 1.3;
        overflow-wrap: anywhere;
    }

    .hpp-metric-val.is-accent { color: var(--hpp-blue); }
    .hpp-metric-val.is-pos { color: var(--hpp-emerald); }
    .hpp-metric-val.is-warn { color: var(--hpp-amber); }
    .hpp-metric-val.is-neg { color: var(--hpp-rose); }
    .hpp-metric-val.is-muted { color: var(--hpp-text-muted); font-weight: 500; }

    .hpp-metric-sub {
        margin-top: 2px;
        font-size: 11px;
        color: var(--hpp-text-muted);
    }

    /* Pills & Alerts */
    .hpp-pill {
        display: inline-flex;
        align-items: center;
        padding: 2px 9px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 600;
        line-height: 1.35;
        white-space: nowrap;
    }

    .hpp-pill-blue { background: var(--hpp-blue-bg); color: var(--hpp-blue-fg); }
    .hpp-pill-emerald { background: var(--hpp-emerald-bg); color: var(--hpp-emerald-fg); }
    .hpp-pill-amber { background: var(--hpp-amber-bg); color: var(--hpp-amber-fg); }
    .hpp-pill-rose { background: var(--hpp-rose-bg); color: var(--hpp-rose-fg); }

    .hpp-alert {
        padding: 10px 14px;
        border-radius: 8px;
        font-size: 12px;
        line-height: 1.45;
    }

    .hpp-alert-amber {
        background: var(--hpp-amber-bg);
        color: var(--hpp-amber-fg);
        border: 1px solid rgba(180, 83, 9, 0.25);
    }

    .dark .hpp-alert-amber {
        border-color: rgba(251, 191, 36, 0.25);
    }

    .hpp-alert-blue {
        background: var(--hpp-blue-bg);
        color: var(--hpp-text-sec);
        border: 1px solid rgba(37, 99, 235, 0.22);
    }

    /* Breakdown Summary Table */
    .hpp-summary-stack {
        display: flex;
        flex-direction: column;
        gap: 12px;
    }

    .hpp-exec-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 10px;
    }

    .hpp-exec-card {
        background: var(--hpp-subtle);
        border: 1px solid var(--hpp-border);
        border-radius: 12px;
        padding: 12px 14px;
    }

    .hpp-exec-card.is-focal {
        border-color: rgba(37, 99, 235, 0.35);
    }

    .dark .hpp-exec-card.is-focal {
        border-color: rgba(96, 165, 250, 0.3);
    }

    .hpp-exec-val {
        margin-top: 4px;
        font-size: 18px;
        font-weight: 600;
        color: var(--hpp-text);
        line-height: 1.25;
    }

    .hpp-exec-val.is-focal { color: var(--hpp-blue); }
    .hpp-exec-val.is-pos { color: var(--hpp-emerald); }

    .hpp-table-wrap {
        border: 1px solid var(--hpp-border);
        border-radius: 12px;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        background: var(--hpp-surface);
    }

    table.hpp-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 12.5px;
        font-variant-numeric: tabular-nums;
    }

    table.hpp-table thead th {
        background: var(--hpp-subtle);
        color: var(--hpp-text-muted);
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding: 10px 14px;
        border-bottom: 1px solid var(--hpp-border);
        white-space: nowrap;
    }

    table.hpp-table tbody td {
        padding: 9px 14px;
        border-bottom: 1px solid var(--hpp-border-sub);
        color: var(--hpp-text);
    }

    table.hpp-table tbody tr:last-child td {
        border-bottom: none;
    }

    table.hpp-table tbody tr.is-zero td {
        color: var(--hpp-text-muted);
    }

    table.hpp-table tfoot td {
        padding: 10px 14px;
        background: var(--hpp-subtle);
        border-top: 1px solid var(--hpp-border);
        font-weight: 600;
        color: var(--hpp-text);
        white-space: nowrap;
    }

    .hpp-terbilang {
        padding: 10px 14px;
        border-radius: 8px;
        background: var(--hpp-subtle);
        border: 1px solid var(--hpp-border);
        font-size: 12px;
        color: var(--hpp-text-sec);
        line-height: 1.45;
    }

    .hpp-terbilang strong {
        color: var(--hpp-text);
        font-weight: 600;
    }

    @media (max-width: 1024px) {
        .hpp-live-bar {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .hpp-live-cell {
            border-right: none;
            padding-right: 0;
        }
        .hpp-cols-5,
        .hpp-cols-6 {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
        .hpp-cols-4 {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 640px) {
        .hpp-live-bar,
        .hpp-exec-grid,
        .hpp-cols-3,
        .hpp-cols-4,
        .hpp-cols-5,
        .hpp-cols-6 {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .hpp-live-val,
        .hpp-exec-val {
            font-size: 14.5px;
        }
    }
</style>
@endonce
