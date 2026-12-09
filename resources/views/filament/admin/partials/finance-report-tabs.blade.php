@php
    $currentPath = request()->path();
    $componentClass = isset($this) ? $this::class : '';
    $tabs = [
        [
            'label'  => 'Laba Rugi (Global)',
            'sub'    => 'Income Statement',
            'url'    => url('/admin/laporan-laba-rugi'),
            'active' => $componentClass === \App\Filament\Admin\Pages\LaporanLabaRugi::class
                || (str_contains($currentPath, 'laporan-laba-rugi') && !str_contains($currentPath, 'mesin')),
            'color'  => '#2563eb',
        ],
        [
            'label'  => 'Laba Rugi (Mesin)',
            'sub'    => 'Analisa per Mesin Cetak',
            'url'    => url('/admin/laporan-laba-rugi-mesin'),
            'active' => $componentClass === \App\Filament\Admin\Pages\LaporanLabaRugiMesin::class
                || str_contains($currentPath, 'laporan-laba-rugi-mesin'),
            'color'  => '#7c3aed',
        ],
        [
            'label'  => 'Laporan Neraca',
            'sub'    => 'Aktiva & Pasiva',
            'url'    => url('/admin/laporan-neraca'),
            'active' => $componentClass === \App\Filament\Admin\Pages\LaporanNeraca::class
                || str_contains($currentPath, 'laporan-neraca'),
            'color'  => '#059669',
        ],
        [
            'label'  => 'Hutang & Piutang',
            'sub'    => 'Pinjaman Indigama, AP & AR',
            'url'    => url('/admin/laporan-hutang-piutang'),
            'active' => $componentClass === \App\Filament\Admin\Pages\LaporanHutangPiutang::class
                || str_contains($currentPath, 'laporan-hutang-piutang'),
            'color'  => '#e11d48',
        ],
        [
            'label'  => 'Trial Balance (Summary COA)',
            'sub'    => 'Neraca Saldo COA',
            'url'    => url('/admin/report-finaces'),
            'active' => $componentClass === \App\Filament\Admin\Resources\ReportFinaceResource\Pages\ListReportFinaces::class
                || str_contains($currentPath, 'report-finaces'),
            'color'  => '#d97706',
        ],
        [
            'label'  => 'General Ledger',
            'sub'    => 'Buku Besar & Jurnal',
            'url'    => url('/admin/coa-ledgers'),
            'active' => $componentClass === \App\Filament\Admin\Resources\CoaLedgerResource\Pages\ListCoaLedgers::class
                || str_contains($currentPath, 'coa-ledgers'),
            'color'  => '#0284c7',
        ],
    ];
@endphp

<style>
    .ttc-finance-tabs-nav {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 12px;
        padding: 8px 12px;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
    }
    .dark .ttc-finance-tabs-nav {
        background: #18181b;
        border-color: rgba(255, 255, 255, 0.09);
    }
    .ttc-tab-pill-badge {
        background: #f1f5f9;
        color: #475569;
        font-size: 10.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        padding: 6px 10px;
        border-radius: 8px;
        white-space: nowrap;
    }
    .dark .ttc-tab-pill-badge {
        background: rgba(255, 255, 255, 0.05);
        color: #94a3b8;
        border: 1px solid rgba(255, 255, 255, 0.08);
    }
    .ttc-tab-item {
        display: inline-flex;
        flex-direction: column;
        padding: 7px 14px;
        border-radius: 9px;
        text-decoration: none;
        transition: all 0.15s ease;
        white-space: nowrap;
        box-sizing: border-box;
    }
    .ttc-tab-label {
        font-size: 12.5px;
        font-weight: 800;
        line-height: 1.2;
    }
    .ttc-tab-sub {
        font-size: 10px;
        font-weight: 600;
        margin-top: 2px;
        line-height: 1.2;
    }
    .ttc-tab-item-inactive {
        background: #f8fafc;
        color: #334155;
        border: 1px solid #e2e8f0;
    }
    .dark .ttc-tab-item-inactive {
        background: rgba(255, 255, 255, 0.035);
        color: #e2e8f0;
        border-color: rgba(255, 255, 255, 0.08);
    }
    .dark .ttc-tab-item-inactive:hover {
        background: rgba(255, 255, 255, 0.08);
        color: #ffffff;
        border-color: rgba(255, 255, 255, 0.16);
    }
    .ttc-tab-item-inactive:hover {
        background: #eff6ff;
        color: #1d4ed8;
        border-color: #bfdbfe;
    }
    .ttc-tab-sub-inactive {
        color: #64748b;
    }
    .dark .ttc-tab-sub-inactive {
        color: #94a3b8;
    }
    .ttc-finance-tabs-header {
        display: flex;
        align-items: center;
        gap: 8px;
        padding-right: 8px;
    }
    .ttc-finance-tabs-list {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
        flex: 1;
        min-width: 0;
    }
    @media (max-width: 640px) {
        .ttc-finance-tabs-nav {
            padding: 10px;
            gap: 8px;
        }
        .ttc-finance-tabs-header {
            width: 100%;
            padding-right: 0;
        }
        .ttc-finance-tabs-list {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 6px;
            width: 100%;
            flex-basis: 100%;
            overflow-x: visible;
            padding-bottom: 0;
        }
        .ttc-tab-item {
            width: 100%;
            min-width: 0;
            white-space: normal;
            padding: 7px 9px;
            justify-content: center;
        }
        .ttc-tab-label {
            font-size: 11px;
            line-height: 1.25;
            overflow-wrap: break-word;
        }
        .ttc-tab-sub {
            font-size: 9.5px;
            line-height: 1.25;
            overflow-wrap: break-word;
        }
    }
    @media (max-width: 280px) {
        .ttc-finance-tabs-list {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="ttc-finance-tabs-nav">
    <div class="ttc-finance-tabs-header">
        <span class="ttc-tab-pill-badge">
            Sub-Menu Report Finance
        </span>
    </div>
    <div class="ttc-finance-tabs-list">
        @foreach($tabs as $tab)
            <a href="{{ $tab['url'] }}"
               class="ttc-tab-item {{ $tab['active'] ? '' : 'ttc-tab-item-inactive' }}"
               style="{{ $tab['active'] ? 'background: ' . $tab['color'] . '; color: #ffffff; box-shadow: 0 2px 6px rgba(15,23,42,0.16);' : '' }}">
                <span class="ttc-tab-label">
                    {{ $tab['label'] }}
                </span>
                <span class="ttc-tab-sub {{ $tab['active'] ? '' : 'ttc-tab-sub-inactive' }}" style="{{ $tab['active'] ? 'color: rgba(255,255,255,0.85);' : '' }}">
                    {{ $tab['sub'] }}
                </span>
            </a>
        @endforeach
    </div>
</div>

