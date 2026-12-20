@php
    $record->loadMissing(['departemen', 'karyawan', 'items']);
    $divisi = $record->departemen?->nama_departemen ?? 'Umum';
    $pemohon = $record->karyawan?->nama ?? '-';
    $kategori = $record->jenis ?? '-';
    $toko = $record->display_penerima;
    $keterangan = $record->keterangan ?: '-';
    $total = 'Rp ' . number_format((float) $record->nominal, 0, ',', '.');
    $lampiranUrl = filled($record->bukti_struk)
        ? \Illuminate\Support\Facades\Storage::disk('public')->url($record->bukti_struk)
        : null;
@endphp

@once
    <style>
        .op-acc-card {
            --op-card-bg: #f8fafc;
            --op-card-border: #e2e8f0;
            --op-divider: #e5e7eb;
            --op-label: #64748b;
            --op-val: #0f172a;
            --op-sub: #334155;
            --op-link: #2563eb;
            background: var(--op-card-bg);
            border: 1px solid var(--op-card-border);
            border-radius: 0.75rem;
            padding: 1rem 1.15rem;
            font-variant-numeric: tabular-nums;
        }
        .dark .op-acc-card {
            --op-card-bg: rgba(255, 255, 255, 0.03);
            --op-card-border: rgba(255, 255, 255, 0.10);
            --op-divider: rgba(255, 255, 255, 0.08);
            --op-label: #a1a1aa;
            --op-val: #f4f4f5;
            --op-sub: #d4d4d8;
            --op-link: #60a5fa;
        }
        .op-acc-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.85rem 1rem;
        }
        @media (max-width: 640px) {
            .op-acc-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        .op-acc-label {
            font-size: 0.69rem;
            font-weight: 600;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: var(--op-label);
            margin-bottom: 0.2rem;
        }
        .op-acc-val {
            font-size: 0.85rem;
            font-weight: 500;
            color: var(--op-val);
            line-height: 1.35;
        }
        .op-acc-val.is-total {
            font-size: 0.95rem;
            font-weight: 600;
        }
        .op-acc-meta {
            margin-top: 0.85rem;
            padding-top: 0.75rem;
            border-top: 1px solid var(--op-divider);
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.5rem 1rem;
            font-size: 0.8rem;
        }
        @media (max-width: 640px) {
            .op-acc-meta {
                grid-template-columns: 1fr;
            }
        }
        .op-acc-meta-k {
            color: var(--op-label);
            margin-right: 0.35rem;
        }
        .op-acc-meta-v {
            color: var(--op-sub);
            font-weight: 500;
        }
        .op-acc-items {
            margin-top: 0.9rem;
            padding-top: 0.85rem;
            border-top: 1px solid var(--op-divider);
        }
        .op-acc-link {
            display: inline-block;
            margin-top: 0.55rem;
            font-size: 0.78rem;
            font-weight: 500;
            color: var(--op-link);
            text-decoration: none;
        }
        .op-acc-link:hover {
            text-decoration: underline;
        }
    </style>
@endonce

<div class="op-acc-card">
    <div class="op-acc-grid">
        <div>
            <div class="op-acc-label">Divisi</div>
            <div class="op-acc-val">{{ $divisi }}</div>
        </div>
        <div>
            <div class="op-acc-label">Pemohon / PIC</div>
            <div class="op-acc-val">{{ $pemohon }}</div>
        </div>
        <div>
            <div class="op-acc-label">Kategori</div>
            <div class="op-acc-val">{{ $kategori }}</div>
        </div>
        <div style="text-align: right;">
            <div class="op-acc-label">Estimasi Total</div>
            <div class="op-acc-val is-total">{{ $total }}</div>
        </div>
    </div>

    <div class="op-acc-meta">
        <div>
            <span class="op-acc-meta-k">Toko / Tempat Beli:</span>
            <span class="op-acc-meta-v">{{ $toko }}</span>
        </div>
        <div>
            <span class="op-acc-meta-k">Keperluan:</span>
            <span class="op-acc-meta-v">{{ $keterangan }}</span>
        </div>
    </div>

    @if($lampiranUrl)
        <div>
            <a href="{{ $lampiranUrl }}" target="_blank" rel="noopener" class="op-acc-link">
                Lihat lampiran / nota pemohon &rarr;
            </a>
        </div>
    @endif

    @if($record->items->isNotEmpty())
        <div class="op-acc-items">
            @include('filament.admin.partials.operasional-items-table', ['record' => $record])
        </div>
    @endif
</div>
