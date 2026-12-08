@php
    $fmtNum = fn ($v) => number_format((float) $v, 0, ',', '.');

    $qtyOrder = (float) ($record->salesOrder?->qty ?? 0);
    $produk = $record->salesOrder?->itemable?->nama_barang ?? '-';
    $customer = $record->salesOrder?->customer?->nama_customer ?? null;
    $deadline = $record->tanggal_estimasi_selesai ? \Carbon\Carbon::parse($record->tanggal_estimasi_selesai) : null;

    $lastPrinting  = $record->printings->sortByDesc('id')->first();
    $printBaik     = (float) $record->printings->sum('hasil_baik');
    $printRusak    = (float) $record->printings->sum('hasil_rusak');

    $lastDiemaking = $record->diemakings->sortByDesc('id')->first();
    $dmBaik        = (float) $record->diemakings->sum('hasil_baik');
    $dmRusak       = (float) $record->diemakings->sum('hasil_rusak');

    $lastFinishing = $record->finishings->sortByDesc('id')->first();
    $finBaik       = (float) $record->finishings->sum('hasil_baik');
    $finRusak      = (float) $record->finishings->sum('hasil_rusak');

    $lastPackaging = $record->packagings->sortByDesc('id')->first();
    $pkgQty        = (float) $record->packagings->sum('grand_total');

    $lastSj        = $record->suratJalans->sortByDesc('id')->first();
    $kirimQty      = (float) $record->suratJalans->sum('qty_pengiriman');
    $kurangKirim   = max(0.0, $qtyOrder - $kirimQty);
    $totalRusak    = $printRusak + $dmRusak + $finRusak;

    $pct = fn (float $qty) => $qtyOrder > 0 ? min(100, round(($qty / $qtyOrder) * 100, 1)) : 0;
    $deliveryPct = $pct($kirimQty);
    $wasteRate = ($qtyOrder + $totalRusak) > 0 ? round(($totalRusak / ($qtyOrder + $totalRusak)) * 100, 2) : 0;

    $isComplete = $qtyOrder > 0 && $kirimQty >= $qtyOrder;
    $isOverdue = ! $isComplete && $deadline && $deadline->lt(now()->startOfDay());

    $cleanProses = function (?string $summary): string {
        if (! $summary || trim($summary) === '-') {
            return 'Belum ada catatan proses';
        }
        $parts = array_values(array_filter(array_map('trim', explode(',', $summary))));

        return empty($parts) ? 'Belum ada catatan proses' : implode(' · ', $parts);
    };

    $resolveState = function ($lastItem, float $qtyDone, bool $qtyOnly = false) use ($qtyOrder): array {
        if (! $lastItem && $qtyDone <= 0) {
            return ['state' => 'pending', 'label' => 'Belum'];
        }
        $raw = strtolower(trim((string) ($lastItem?->status_laporan ?? '')));
        if ($qtyOnly) {
            return ($qtyOrder > 0 && $qtyDone >= $qtyOrder)
                ? ['state' => 'done', 'label' => 'Selesai']
                : ['state' => 'progress', 'label' => 'Parsial'];
        }
        if (in_array($raw, ['selesai', 'complete', 'completed', 'done'], true) || ($qtyOrder > 0 && $qtyDone >= $qtyOrder)) {
            return ['state' => 'done', 'label' => $lastItem?->status_laporan ? ucfirst($lastItem->status_laporan) : 'Selesai'];
        }

        return ['state' => 'progress', 'label' => $lastItem?->status_laporan ? ucfirst($lastItem->status_laporan) : 'Proses'];
    };

    $sjMeta = $lastSj
        ? trim(
            ($lastSj->kode_surat_jalan ?: '-')
            . ($lastSj->tanggal_surat_jalan ? ' · ' . \Carbon\Carbon::parse($lastSj->tanggal_surat_jalan)->format('d M Y') : '')
            . ($record->suratJalans->count() > 1 ? " ({$record->suratJalans->count()} SJ)" : '')
        )
        : 'Belum ada surat jalan';

    $rows = [
        [
            'name'   => 'Printing',
            'detail' => $cleanProses($lastPrinting?->proses_summary),
            'status' => $resolveState($lastPrinting, $printBaik),
            'qty'    => $printBaik,
            'rusak'  => $printRusak,
            'pct'    => $pct($printBaik),
        ],
        [
            'name'   => 'Die Making',
            'detail' => $cleanProses($lastDiemaking?->proses_summary),
            'status' => $resolveState($lastDiemaking, $dmBaik),
            'qty'    => $dmBaik,
            'rusak'  => $dmRusak,
            'pct'    => $pct($dmBaik),
        ],
        [
            'name'   => 'Finishing',
            'detail' => $cleanProses($lastFinishing?->proses_summary),
            'status' => $resolveState($lastFinishing, $finBaik),
            'qty'    => $finBaik,
            'rusak'  => $finRusak,
            'pct'    => $pct($finBaik),
        ],
        [
            'name'   => 'Packaging',
            'detail' => $lastPackaging?->kode_packaging ?: 'Belum dipacking',
            'status' => $resolveState($lastPackaging, $pkgQty, true),
            'qty'    => $pkgQty,
            'rusak'  => null,
            'pct'    => $pct($pkgQty),
        ],
        [
            'name'   => 'Pengiriman',
            'detail' => $sjMeta,
            'status' => $resolveState($lastSj, $kirimQty, true),
            'qty'    => $kirimQty,
            'rusak'  => null,
            'pct'    => $deliveryPct,
        ],
    ];
@endphp

<style>
    .spkm {
        --m-border: #e5e7eb;
        --m-border-sub: #f1f5f9;
        --m-surface-sub: #f8fafc;
        --m-text: #0f172a;
        --m-muted: #64748b;
        --m-emerald: #059669;
        --m-emerald-bg: rgba(16, 185, 129, 0.12);
        --m-blue: #2563eb;
        --m-blue-bg: rgba(37, 99, 235, 0.11);
        --m-amber: #d97706;
        --m-rose: #e11d48;
        --m-rose-bg: rgba(244, 63, 94, 0.12);
        --m-track: #e2e8f0;

        display: flex;
        flex-direction: column;
        gap: 18px;
        color: var(--m-text);
    }
    .dark .spkm {
        --m-border: rgba(255, 255, 255, 0.08);
        --m-border-sub: rgba(255, 255, 255, 0.05);
        --m-surface-sub: rgba(255, 255, 255, 0.025);
        --m-text: #f8fafc;
        --m-muted: #94a3b8;
        --m-emerald: #34d399;
        --m-emerald-bg: rgba(16, 185, 129, 0.14);
        --m-blue: #60a5fa;
        --m-blue-bg: rgba(59, 130, 246, 0.15);
        --m-amber: #fbbf24;
        --m-rose: #fb7185;
        --m-rose-bg: rgba(244, 63, 94, 0.14);
        --m-track: rgba(255, 255, 255, 0.09);
    }

    .spkm-head {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-start;
        justify-content: space-between;
        gap: 10px;
    }
    .spkm-title { font-size: 16.5px; font-weight: 600; letter-spacing: -0.01em; }
    .spkm-sub { font-size: 12.5px; color: var(--m-muted); margin-top: 3px; }
    .spkm-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 3px 10px;
        border-radius: 999px;
        font-size: 11.5px;
        font-weight: 500;
    }
    .spkm-b-done { background: var(--m-emerald-bg); color: var(--m-emerald); }
    .spkm-b-prog { background: var(--m-blue-bg); color: var(--m-blue); }
    .spkm-b-rose { background: var(--m-rose-bg); color: var(--m-rose); }
    .spkm-b-pend { background: var(--m-surface-sub); color: var(--m-muted); border: 1px solid var(--m-border); }

    /* Flat 4-metric strip (zero inner boxes) */
    .spkm-metrics {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        border-top: 1px solid var(--m-border);
        border-bottom: 1px solid var(--m-border);
        padding: 12px 0;
        gap: 12px;
    }
    @media (max-width: 640px) { .spkm-metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .spkm-stat { padding-right: 12px; border-right: 1px solid var(--m-border-sub); }
    .spkm-stat:last-child { border-right: none; padding-right: 0; }
    .spkm-stat-k { font-size: 11px; font-weight: 500; text-transform: uppercase; letter-spacing: .04em; color: var(--m-muted); }
    .spkm-stat-v { font-size: 17px; font-weight: 500; margin-top: 3px; font-variant-numeric: tabular-nums; }
    .spkm-stat-s { font-size: 11.5px; color: var(--m-muted); margin-left: 4px; font-weight: 400; }

    /* Unified minimalist 5-row pipeline */
    .spkm-list {
        border: 1px solid var(--m-border);
        border-radius: 12px;
        overflow: hidden;
    }
    .spkm-row {
        display: grid;
        grid-template-columns: 24px minmax(0, 1fr) 92px 128px 66px;
        align-items: center;
        gap: 12px;
        padding: 12px 14px;
        border-bottom: 1px solid var(--m-border-sub);
        transition: background-color .12s ease;
    }
    .spkm-row:last-child { border-bottom: none; }
    .spkm-row:hover { background: var(--m-surface-sub); }
    @media (max-width: 680px) {
        .spkm-row { grid-template-columns: 22px minmax(0, 1fr) auto; }
        .spkm-bar-col, .spkm-status-col { display: none; }
    }

    .spkm-dot {
        width: 22px;
        height: 22px;
        border-radius: 999px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 11px;
        font-weight: 600;
        border: 1px solid var(--m-border);
        color: var(--m-muted);
    }
    .spkm-dot-done { background: var(--m-emerald-bg); border-color: transparent; color: var(--m-emerald); }
    .spkm-dot-prog { background: var(--m-blue-bg); border-color: transparent; color: var(--m-blue); }

    .spkm-name { font-size: 13.5px; font-weight: 500; color: var(--m-text); }
    .spkm-detail { font-size: 12px; color: var(--m-muted); margin-top: 2px; line-height: 1.4; }

    .spkm-bar-col { display: flex; flex-direction: column; gap: 4px; }
    .spkm-bar { width: 100%; height: 4px; border-radius: 999px; background: var(--m-track); overflow: hidden; }
    .spkm-bar-fill { height: 100%; border-radius: 999px; background: var(--m-blue); }
    .spkm-bar-fill.is-done { background: var(--m-emerald); }
    .spkm-pct { font-size: 11px; color: var(--m-muted); text-align: right; font-variant-numeric: tabular-nums; }

    .spkm-qty-col { text-align: right; font-variant-numeric: tabular-nums; }
    .spkm-qty-main { font-size: 13.5px; font-weight: 500; color: var(--m-text); }
    .spkm-qty-sub { font-size: 11.5px; margin-top: 1px; }

    .spkm-status-col { text-align: right; font-size: 12px; font-weight: 500; }
</style>

<div class="spkm">
    {{-- 1. CLEAN HEADER --}}
    <div class="spkm-head">
        <div>
            <div class="spkm-title">{{ $produk }}</div>
            <div class="spkm-sub">
                @if ($customer)
                    {{ $customer }} ·
                @endif
                Deadline <span style="color:{{ $isOverdue ? 'var(--m-rose)' : 'var(--m-text)' }};">{{ $deadline ? $deadline->format('d M Y') : '-' }}</span>
            </div>
        </div>

        @if ($isComplete)
            <span class="spkm-badge spkm-b-done">● Complete</span>
        @elseif ($isOverdue)
            <span class="spkm-badge spkm-b-rose">● Lewat Deadline</span>
        @elseif ($record->printings->isNotEmpty() || $record->diemakings->isNotEmpty() || $record->finishings->isNotEmpty() || $record->packagings->isNotEmpty())
            <span class="spkm-badge spkm-b-prog">● Berjalan · {{ $deliveryPct }}%</span>
        @else
            <span class="spkm-badge spkm-b-pend">● Belum Produksi</span>
        @endif
    </div>

    {{-- 2. FLAT KEY METRICS STRIP --}}
    <div class="spkm-metrics">
        <div class="spkm-stat">
            <div class="spkm-stat-k">Qty Order</div>
            <div class="spkm-stat-v">{{ $fmtNum($qtyOrder) }}</div>
        </div>
        <div class="spkm-stat">
            <div class="spkm-stat-k">Terkirim</div>
            <div class="spkm-stat-v" style="color:var(--m-emerald);">
                {{ $fmtNum($kirimQty) }}<span class="spkm-stat-s">{{ $deliveryPct }}%</span>
            </div>
        </div>
        <div class="spkm-stat">
            <div class="spkm-stat-k">Kurang Kirim</div>
            <div class="spkm-stat-v" style="color:{{ $kurangKirim > 0 ? 'var(--m-rose)' : 'var(--m-muted)' }};">
                {{ $fmtNum($kurangKirim) }}
            </div>
        </div>
        <div class="spkm-stat">
            <div class="spkm-stat-k">Waste / Rusak</div>
            <div class="spkm-stat-v" style="color:{{ $totalRusak > 0 ? 'var(--m-amber)' : 'var(--m-muted)' }};">
                {{ $fmtNum($totalRusak) }}<span class="spkm-stat-s">{{ $wasteRate }}%</span>
            </div>
        </div>
    </div>

    {{-- 3. UNIFIED 5-STAGE PIPELINE LIST --}}
    <div class="spkm-list">
        @foreach ($rows as $idx => $row)
            @php
                $st = $row['status']['state'];
                $stColor = $st === 'done' ? 'var(--m-emerald)' : ($st === 'progress' ? 'var(--m-blue)' : 'var(--m-muted)');
            @endphp
            <div class="spkm-row">
                <div class="spkm-dot {{ $st === 'done' ? 'spkm-dot-done' : ($st === 'progress' ? 'spkm-dot-prog' : '') }}">
                    {{ $st === 'done' ? '✓' : ($idx + 1) }}
                </div>

                <div>
                    <div class="spkm-name">{{ $row['name'] }}</div>
                    <div class="spkm-detail">{{ $row['detail'] }}</div>
                </div>

                <div class="spkm-bar-col">
                    <div class="spkm-bar">
                        <div class="spkm-bar-fill {{ $st === 'done' ? 'is-done' : '' }}" style="width: {{ $row['pct'] }}%;"></div>
                    </div>
                    <div class="spkm-pct">{{ $row['pct'] }}%</div>
                </div>

                <div class="spkm-qty-col">
                    <div class="spkm-qty-main">{{ $fmtNum($row['qty']) }}</div>
                    @if ($row['rusak'] !== null)
                        <div class="spkm-qty-sub" style="color:{{ $row['rusak'] > 0 ? 'var(--m-rose)' : 'var(--m-muted)' }};">
                            {{ $row['rusak'] > 0 ? $fmtNum($row['rusak']) . ' rusak' : '0 rusak' }}
                        </div>
                    @endif
                </div>

                <div class="spkm-status-col" style="color:{{ $stColor }};">
                    {{ $row['status']['label'] }}
                </div>
            </div>
        @endforeach
    </div>
</div>
