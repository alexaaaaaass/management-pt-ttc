<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:ital,opsz,wght@0,14..32,100..900;1,14..32,100..900&display=swap" rel="stylesheet">

<style>
    /* ==========================================================================
       Accurate Online (AOL) Design System & Global Typography Engine
       Berlaku untuk SEMUA Menu, Sidebar, Header, Form, Tabel, Modal, & Widget
       ========================================================================== */
    :root {
        --font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif !important;
        font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif !important;
    }

    /* 1. Global Universal Selector (Memastikan 100% Elemen di Semua Menu Menggunakan Inter) */
    *, *::before, *::after {
        font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif !important;
    }

    /* 2. Spesifik Komponen Filament di Seluruh Modul & Menu */
    html, body,
    .fi-body,
    .fi-layout,
    .fi-main,
    .fi-main-ctn,
    .fi-sidebar,
    .fi-sidebar-nav,
    .fi-sidebar-group,
    .fi-sidebar-group-label,
    .fi-sidebar-item,
    .fi-sidebar-item-button,
    .fi-sidebar-item-label,
    .fi-topbar,
    .fi-topbar-item,
    .fi-header,
    .fi-header-heading,
    .fi-header-subheading,
    .fi-breadcrumbs,
    .fi-breadcrumbs-item-label,
    .fi-page,
    .fi-section,
    .fi-section-header-heading,
    .fi-section-header-description,
    .fi-ta,
    .fi-ta-header,
    .fi-ta-header-cell,
    .fi-ta-cell,
    .fi-ta-text-item-label,
    .fi-ta-record,
    .fi-fo,
    .fi-fo-field-wrp-label,
    .fi-fo-field-wrp-helper-text,
    .fi-in,
    .fi-in-entry,
    .fi-modal,
    .fi-modal-heading,
    .fi-modal-description,
    .fi-dropdown,
    .fi-dropdown-list-item-label,
    .fi-tabs,
    .fi-tabs-item-label,
    .fi-badge,
    button, input, select, textarea, optgroup {
        font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif !important;
        -webkit-font-smoothing: antialiased;
        -moz-osx-font-smoothing: grayscale;
    }

    /* 3. Tabular Numerals (Angka Finansial Tegak Lurus Khas Accurate) */
    .fi-ta-cell,
    .fi-ta-cell-numeric,
    .fi-in-entry,
    input[inputmode="decimal"],
    input[inputmode="numeric"],
    .fi-badge,
    .fi-stats-overview-stat-value,
    .tabular-nums {
        font-variant-numeric: tabular-nums !important;
        font-feature-settings: "tnum" 1, "cv02" 1, "cv03" 1, "cv04" 1 !important;
    }

    /* 4. Menu Sidebar (Accurate High-Density Menu Styling) */
    .fi-sidebar-group-label {
        font-size: 0.72rem !important;
        font-weight: 700 !important;
        letter-spacing: 0.05em !important;
        text-transform: uppercase !important;
        color: #64748b !important;
    }
    .dark .fi-sidebar-group-label {
        color: #94a3b8 !important;
    }

    .fi-sidebar-item-label {
        font-size: 0.865rem !important;
        font-weight: 500 !important;
    }

    .fi-sidebar-item-active > a .fi-sidebar-item-label {
        font-weight: 600 !important;
        color: #2563eb !important;
    }
    .dark .fi-sidebar-item-active > a .fi-sidebar-item-label {
        color: #60a5fa !important;
    }

    /* 5. Header Tabel & Form Label */
    .fi-ta-header-cell {
        font-size: 0.725rem !important;
        letter-spacing: 0.04em !important;
        text-transform: uppercase !important;
        font-weight: 600 !important;
        color: #475569 !important;
    }
    .dark .fi-ta-header-cell {
        color: #94a3b8 !important;
    }

    .fi-fo-field-wrp-label {
        font-size: 0.84rem !important;
        font-weight: 600 !important;
        color: #334155 !important;
    }
    .dark .fi-fo-field-wrp-label {
        color: #cbd5e1 !important;
    }

    /* 6. Accurate Card & Surface Refinement */
    .fi-section,
    .fi-ta-ctn,
    .fi-wi-stats-overview-stat,
    .fi-wi-chart {
        border-color: #e2e8f0 !important;
        box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.04), 0 1px 2px -1px rgba(0, 0, 0, 0.04) !important;
        border-radius: 0.75rem !important;
    }
    .dark .fi-section,
    .dark .fi-ta-ctn,
    .dark .fi-wi-stats-overview-stat,
    .dark .fi-wi-chart {
        border-color: rgba(255, 255, 255, 0.09) !important;
    }

    /* 7. Hover Effect pada Stat Cards */
    .fi-wi-stats-overview-stat {
        transition: transform 0.22s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.22s cubic-bezier(0.16, 1, 0.3, 1) !important;
    }
    .fi-wi-stats-overview-stat:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 16px -4px rgba(0, 0, 0, 0.07), 0 4px 6px -2px rgba(0, 0, 0, 0.04) !important;
    }

    /* 8. Canvas Grafik Arus Kas */
    .fi-wi-chart canvas {
        filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.02));
        max-width: 100% !important;
    }

    /* 9. Full-Width Responsive Layout & Tables (Mobile, Tablet, Laptop, Desktop) */
    html,
    body,
    .fi-body {
        max-width: 100%;
        overflow-x: clip;
    }

    .fi-layout,
    .fi-layout .fi-main-ctn,
    .fi-layout .fi-main,
    .fi-page,
    .fi-topbar {
        min-width: 0 !important;
        max-width: 100% !important;
    }

    .fi-layout .fi-main-ctn,
    .fi-layout .fi-main {
        width: 100% !important;
    }

    .fi-ta,
    .fi-ta-ctn,
    .fi-ta-table {
        width: 100% !important;
        max-width: 100% !important;
    }

    .fi-ta-content {
        width: 100% !important;
        max-width: 100% !important;
        overflow-x: auto !important;
        -webkit-overflow-scrolling: touch;
    }

    .fi-ta-header-toolbar,
    .fi-pagination,
    .fi-breadcrumbs-list {
        flex-wrap: wrap !important;
        gap: 0.5rem !important;
    }

    .fi-ta-actions {
        flex-wrap: nowrap !important;
        align-items: center !important;
        justify-content: flex-end !important;
        gap: 0.45rem !important;
        white-space: nowrap !important;
    }

    .fi-tabs {
        max-width: 100% !important;
        overflow-x: auto !important;
        -webkit-overflow-scrolling: touch;
    }

    @media (max-width: 639px) {
        .fi-tabs {
            flex-wrap: wrap !important;
            overflow-x: visible !important;
            gap: 0.25rem !important;
            padding: 0.375rem !important;
        }
        .fi-tabs-item {
            flex: 1 1 calc(50% - 0.25rem) !important;
            min-width: 0 !important;
            justify-content: center !important;
            white-space: normal !important;
            text-align: center !important;
            padding: 0.4rem 0.55rem !important;
            font-size: 0.78rem !important;
        }
        .fi-tabs-item-label {
            white-space: normal !important;
            overflow-wrap: break-word !important;
        }
    }

    /* 10. Perapian Header Halaman & Breadcrumb (Anti-Judul Tertekuk / Overflow) */
    .fi-header {
        gap: 0.75rem 1.25rem !important;
    }

    @media (min-width: 640px) {
        .fi-header {
            flex-wrap: wrap !important;
            align-items: center !important;
        }
        .fi-header > div:first-child {
            flex: 1 1 220px !important;
            min-width: 0 !important;
        }
    }

    .fi-header-heading {
        font-size: 1.5rem !important;
        line-height: 1.25 !important;
        letter-spacing: -0.015em !important;
        white-space: normal !important;
        overflow-wrap: anywhere;
    }

    .fi-header-subheading {
        font-size: 0.85rem !important;
        margin-top: 0.2rem !important;
    }

    .fi-header .fi-ac {
        flex-wrap: wrap !important;
        justify-content: flex-end !important;
        gap: 0.5rem !important;
    }

    /* Laptop Layar Sedang (1024px - 1366px) */
    @media (min-width: 1024px) and (max-width: 1366px) {
        .fi-main {
            padding-inline: 1.25rem !important;
        }
        .fi-header-heading {
            font-size: 1.3rem !important;
        }
        .fi-wi-stats-overview-stat-value {
            font-size: 1.5rem !important;
        }
    }

    /* Tablet & HP (< 1024px) */
    @media (max-width: 1023px) {
        .fi-header-heading {
            font-size: 1.2rem !important;
        }
        .fi-header-subheading {
            font-size: 0.8rem !important;
        }
        .fi-wi-stats-overview-stat-value {
            font-size: 1.35rem !important;
            line-height: 1.25 !important;
        }
        .fi-section-header-heading {
            font-size: 0.95rem !important;
        }
    }

    /* Layar HP / Mobile (< 640px) */
    @media (max-width: 639px) {
        html {
            font-size: 14px;
        }
        .fi-main {
            padding-inline: 0.75rem !important;
            padding-block: 0.875rem !important;
        }
        .fi-page > section {
            gap: 1rem !important;
            padding-block: 1rem !important;
        }
        .fi-header {
            flex-direction: column !important;
            align-items: stretch !important;
            gap: 0.75rem !important;
        }
        .fi-header > div:first-child {
            flex: 0 0 auto !important;
            width: 100% !important;
            min-width: 0 !important;
        }
        .fi-header > div:last-child {
            flex: 0 0 auto !important;
            width: 100% !important;
            margin-top: 0 !important;
        }
        .fi-header-heading {
            font-size: 1.15rem !important;
        }
        .fi-header-subheading {
            font-size: 0.78rem !important;
        }
        .fi-wi-stats-overview-stat-value {
            font-size: 1.2rem !important;
        }
        .fi-wi-stats-overview-stat-label {
            font-size: 0.75rem !important;
        }
        .fi-section-header-heading {
            font-size: 0.9rem !important;
        }
        .fi-modal-heading {
            font-size: 1rem !important;
        }
        .fi-ta-empty-state-heading {
            font-size: 0.9rem !important;
        }
        .fi-ta-empty-state-description {
            font-size: 0.78rem !important;
        }
        .fi-sidebar-item-label {
            font-size: 0.84rem !important;
        }
        .fi-fo-field-wrp-label,
        .fi-in-entry-wrp-label {
            font-size: 0.8rem !important;
        }
        .fi-ta-header-cell {
            font-size: 0.68rem !important;
        }
        .fi-btn-label {
            font-size: 0.8rem !important;
        }
        .fi-header .fi-ac {
            width: 100% !important;
            justify-content: flex-start !important;
        }
        .fi-header .fi-ac > * {
            max-width: 100%;
        }
        .fi-ta-header-toolbar {
            padding: 0.625rem 0.75rem !important;
            gap: 0.375rem !important;
        }
        .fi-ta-header-toolbar > div {
            gap: 0.375rem !important;
            min-width: 0 !important;
        }
        .fi-ta-header-toolbar > div:last-child {
            flex: 1 1 160px !important;
            justify-content: flex-end !important;
        }
        .fi-ta-search-field {
            flex: 1 1 90px !important;
            min-width: 0 !important;
        }
        .fi-ta-search-field .fi-input-wrp,
        .fi-ta-search-field .fi-input {
            min-width: 0 !important;
            width: 100% !important;
        }
        .fi-ta-empty-state {
            padding: 2rem 1rem !important;
        }
        .fi-section-header {
            flex-wrap: wrap !important;
            gap: 0.5rem !important;
            padding: 0.875rem 1rem !important;
        }
        .fi-section-content {
            padding: 0.875rem 1rem !important;
        }
        .fi-ta-header-cell,
        .fi-ta-cell {
            padding-inline: 0.625rem !important;
        }
        .fi-modal-window {
            max-width: calc(100vw - 1rem) !important;
            margin-inline: auto !important;
        }
        .fi-fo-repeater-item-header {
            flex-wrap: wrap !important;
            gap: 0.5rem !important;
        }
        .fi-fo-repeater-item-content {
            padding: 0.75rem !important;
        }
    }

    @media (max-width: 380px) {
        html {
            font-size: 13.5px;
        }
    }

    /* 11. Sembunyikan baris subtotal "This page" (dan header summary redundan di Jurnal Memorial) */
    .fi-resource-inv-payments tr.fi-ta-summary-header-row + tr.fi-ta-summary-row,
    .fi-resource-jurnal-memorials tr.fi-ta-summary-header-row,
    .fi-resource-jurnal-memorials tr.fi-ta-summary-header-row + tr.fi-ta-summary-row {
        display: none !important;
    }

    .fi-resource-jurnal-memorials tr.fi-ta-summary-header-row + tr.fi-ta-summary-row + tr.fi-ta-summary-row {
        background-color: rgba(148, 163, 184, 0.07);
    }

    /* 12. Dropdown ActionGroup agar label panjang tidak terpotong elipsis (...) */
    .fi-dropdown-panel:has(.fi-dropdown-list) {
        width: max-content !important;
        min-width: 14rem !important;
        max-width: min(22rem, calc(100vw - 2rem)) !important;
    }

    .fi-dropdown-list-item {
        white-space: normal !important;
        align-items: center !important;
    }

    .fi-dropdown-list-item-icon {
        flex-shrink: 0 !important;
    }

    .fi-dropdown-list-item-label {
        overflow: visible !important;
        text-overflow: clip !important;
        white-space: normal !important;
        line-height: 1.35 !important;
    }
</style>
