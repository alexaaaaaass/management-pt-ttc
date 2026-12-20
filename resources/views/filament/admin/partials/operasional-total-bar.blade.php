@once
    <style>
        .op-total-bar {
            --op-bar-bg: #f8fafc;
            --op-bar-border: #e2e8f0;
            --op-bar-label: #475569;
            --op-bar-val: #0f172a;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding: 0.75rem 1rem;
            border-radius: 0.65rem;
            border: 1px solid var(--op-bar-border);
            background: var(--op-bar-bg);
            font-variant-numeric: tabular-nums;
        }
        .dark .op-total-bar {
            --op-bar-bg: rgba(255, 255, 255, 0.03);
            --op-bar-border: rgba(255, 255, 255, 0.10);
            --op-bar-label: #a1a1aa;
            --op-bar-val: #f4f4f5;
        }
        .op-total-bar-label {
            font-size: 0.84rem;
            color: var(--op-bar-label);
        }
        .op-total-bar-val {
            font-size: 1rem;
            font-weight: 600;
            color: var(--op-bar-val);
        }
    </style>
@endonce

<div class="op-total-bar">
    <span class="op-total-bar-label">Total Estimasi Pengajuan ({{ $count }} item)</span>
    <span class="op-total-bar-val">Rp {{ number_format((float) $total, 0, ',', '.') }}</span>
</div>
