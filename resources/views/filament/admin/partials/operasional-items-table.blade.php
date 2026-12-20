@php
    $record = $record ?? (isset($getRecord) ? $getRecord() : null);
    $record?->loadMissing('items');
    $items = $record?->items ?? collect();
    $grand = 0.0;
@endphp

@once
    <style>
        .op-items-wrap {
            --op-border: #e5e7eb;
            --op-border-subtle: #f1f5f9;
            --op-text: #0f172a;
            --op-text-secondary: #475569;
            --op-text-muted: #64748b;
            width: 100%;
            overflow-x: auto;
        }
        .dark .op-items-wrap {
            --op-border: rgba(255, 255, 255, 0.10);
            --op-border-subtle: rgba(255, 255, 255, 0.06);
            --op-text: #f4f4f5;
            --op-text-secondary: #d4d4d8;
            --op-text-muted: #a1a1aa;
        }
        .op-items-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.85rem;
            font-variant-numeric: tabular-nums;
        }
        .op-items-table thead th {
            padding: 0 0.75rem 0.65rem;
            font-size: 0.7rem;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: var(--op-text-muted);
            border-bottom: 1px solid var(--op-border);
            text-align: left;
            white-space: nowrap;
        }
        .op-items-table thead th:first-child { padding-left: 0; width: 2rem; }
        .op-items-table thead th:last-child { padding-right: 0; }
        .op-items-table thead th.is-num,
        .op-items-table tbody td.is-num,
        .op-items-table tfoot td.is-num {
            text-align: right;
            white-space: nowrap;
        }
        .op-items-table tbody td {
            padding: 0.7rem 0.75rem;
            border-bottom: 1px solid var(--op-border-subtle);
            color: var(--op-text-secondary);
            vertical-align: top;
        }
        .op-items-table tbody td:first-child {
            padding-left: 0;
            color: var(--op-text-muted);
        }
        .op-items-table tbody td:last-child {
            padding-right: 0;
            color: var(--op-text);
            font-weight: 500;
        }
        .op-items-name {
            color: var(--op-text);
            font-weight: 500;
        }
        .op-items-note {
            margin-top: 2px;
            font-size: 0.76rem;
            color: var(--op-text-muted);
        }
        .op-items-table tfoot td {
            padding: 0.75rem 0.75rem 0.15rem;
            border-top: 1px solid var(--op-border);
        }
        .op-items-table tfoot td:last-child {
            padding-right: 0;
        }
        .op-items-total-label {
            font-size: 0.72rem;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: var(--op-text-muted);
            text-align: right;
        }
        .op-items-total-val {
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--op-text);
        }
    </style>
@endonce

<div class="op-items-wrap">
    @if($items->isEmpty())
        <div style="font-size: 0.84rem; color: var(--op-text-muted);">Tidak ada rincian item.</div>
    @else
        <table class="op-items-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Nama Barang / Kebutuhan</th>
                    <th class="is-num">Qty</th>
                    <th class="is-num">Harga Satuan</th>
                    <th class="is-num">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items as $i => $item)
                    @php
                        $sub = round((float) $item->qty * (float) $item->harga_satuan, 2);
                        $grand += $sub;
                        $qtyFmt = fmod((float) $item->qty, 1.0) == 0.0
                            ? number_format((float) $item->qty, 0, ',', '.')
                            : number_format((float) $item->qty, 2, ',', '.');
                    @endphp
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>
                            <div class="op-items-name">{{ $item->nama_item }}</div>
                            @if(filled($item->catatan))
                                <div class="op-items-note">{{ $item->catatan }}</div>
                            @endif
                        </td>
                        <td class="is-num">{{ $qtyFmt }} {{ $item->satuan }}</td>
                        <td class="is-num">Rp {{ number_format((float) $item->harga_satuan, 0, ',', '.') }}</td>
                        <td class="is-num">Rp {{ number_format($sub, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4" class="op-items-total-label">Total Item</td>
                    <td class="is-num op-items-total-val">Rp {{ number_format($grand, 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
    @endif
</div>
