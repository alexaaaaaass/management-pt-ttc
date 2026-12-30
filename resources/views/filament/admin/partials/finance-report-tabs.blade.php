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
        ],
        [
            'label'  => 'Laba Rugi (Mesin)',
            'sub'    => 'Analisa per Mesin Cetak',
            'url'    => url('/admin/laporan-laba-rugi-mesin'),
            'active' => $componentClass === \App\Filament\Admin\Pages\LaporanLabaRugiMesin::class
                || str_contains($currentPath, 'laporan-laba-rugi-mesin'),
        ],
        [
            'label'  => 'Laporan Neraca',
            'sub'    => 'Aktiva & Pasiva',
            'url'    => url('/admin/laporan-neraca'),
            'active' => $componentClass === \App\Filament\Admin\Pages\LaporanNeraca::class
                || str_contains($currentPath, 'laporan-neraca'),
        ],
        [
            'label'  => 'Hutang & Piutang',
            'sub'    => 'Pinjaman Indigama, AP & AR',
            'url'    => url('/admin/laporan-hutang-piutang'),
            'active' => $componentClass === \App\Filament\Admin\Pages\LaporanHutangPiutang::class
                || str_contains($currentPath, 'laporan-hutang-piutang'),
        ],
        [
            'label'  => 'Trial Balance',
            'sub'    => 'Neraca Saldo COA',
            'url'    => url('/admin/report-finaces'),
            'active' => $componentClass === \App\Filament\Admin\Resources\ReportFinaceResource\Pages\ListReportFinaces::class
                || str_contains($currentPath, 'report-finaces'),
        ],
        [
            'label'  => 'General Ledger',
            'sub'    => 'Buku Besar & Jurnal',
            'url'    => url('/admin/coa-ledgers'),
            'active' => $componentClass === \App\Filament\Admin\Resources\CoaLedgerResource\Pages\ListCoaLedgers::class
                || str_contains($currentPath, 'coa-ledgers'),
        ],
    ];
@endphp

@once
<style>
    .ttc-finance-tabs-nav {
        --ft-surface: #ffffff;
        --ft-border: #e2e8f0;
        --ft-text: #0f172a;
        --ft-sub: #64748b;
        --ft-hover-bg: #f8fafc;
        --ft-active-bg: #2563eb;
        --ft-active-text: #ffffff;
        --ft-active-sub: #eff6ff;

        background: var(--ft-surface);
        border: 1px solid var(--ft-border);
        border-radius: 12px;
        padding: 6px;
    }

    .dark .ttc-finance-tabs-nav {
        --ft-surface: #18181b;
        --ft-border: rgba(255, 255, 255, 0.09);
        --ft-text: #f8fafc;
        --ft-sub: #a1a1aa;
        --ft-hover-bg: rgba(255, 255, 255, 0.06);
        --ft-active-bg: #2563eb;
        --ft-active-text: #ffffff;
        --ft-active-sub: #eff6ff;
    }

    .ttc-finance-tabs-list {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 4px;
        width: 100%;
    }

    .ttc-tab-item {
        display: flex;
        flex-direction: column;
        justify-content: center;
        padding: 8px 12px;
        border-radius: 8px;
        text-decoration: none;
        color: var(--ft-text);
        background: transparent;
        box-sizing: border-box;
        min-width: 0;
        transition: background-color 0.15s ease, color 0.15s ease;
    }

    .ttc-tab-item:hover {
        background: var(--ft-hover-bg);
    }

    .ttc-tab-item:active {
        opacity: 0.9;
    }

    .ttc-tab-item.is-active {
        background: var(--ft-active-bg);
        color: var(--ft-active-text);
    }

    .ttc-tab-item.is-active:hover {
        background: #1d4ed8;
    }

    .ttc-tab-label {
        font-size: 12.5px;
        font-weight: 600;
        line-height: 1.25;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .ttc-tab-sub {
        font-size: 11px;
        font-weight: 400;
        margin-top: 2px;
        line-height: 1.25;
        color: var(--ft-sub);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .ttc-tab-item.is-active .ttc-tab-sub {
        color: var(--ft-active-sub);
    }

    @media (max-width: 1100px) {
        .ttc-finance-tabs-list {
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 6px;
        }
        .ttc-tab-item {
            min-height: 44px;
            padding: 8px 10px;
        }
    }

    @media (max-width: 640px) {
        .ttc-finance-tabs-nav {
            padding: 6px;
        }
        .ttc-finance-tabs-list {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 6px;
        }
        .ttc-tab-item {
            min-height: 44px;
            padding: 8px 10px;
        }
        .ttc-tab-label {
            font-size: 12px;
            white-space: normal;
            overflow-wrap: break-word;
        }
        .ttc-tab-sub {
            font-size: 10.5px;
            white-space: normal;
            overflow-wrap: break-word;
        }
    }

    @media (max-width: 340px) {
        .ttc-finance-tabs-list {
            grid-template-columns: 1fr;
        }
    }
</style>
@endonce

<nav class="ttc-finance-tabs-nav" aria-label="Sub-menu Laporan Keuangan">
    <div class="ttc-finance-tabs-list">
        @foreach($tabs as $tab)
            <a
                href="{{ $tab['url'] }}"
                class="ttc-tab-item {{ $tab['active'] ? 'is-active' : '' }}"
                @if($tab['active']) aria-current="page" @endif
            >
                <span class="ttc-tab-label">{{ $tab['label'] }}</span>
                <span class="ttc-tab-sub">{{ $tab['sub'] }}</span>
            </a>
        @endforeach
    </div>
</nav>
