<x-filament-panels::page>
@php
    $s = $this->summary;
    $fmt = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $loanCount = count($s['active_loans'] ?? []);
    $hasCostCenters = ! empty($s['cost_centers']) || (float) ($s['total_bpjs_perusahaan'] ?? 0) > 0;
    $vg = ($s['npb']['budget_gaji'] ?? 0) - $s['total_thp'];
    $vb = ($s['npb']['budget_bpjs'] ?? 0) - $s['total_bpjs_setor'];
    $vbor = ($s['npb']['budget_borongan'] ?? 0) - $s['total_borongan'];
@endphp

<style>
    .fhs-wrap {
        --fhs-bg: #ffffff;
        --fhs-bg-subtle: #fafafa;
        --fhs-border: #e5e7eb;
        --fhs-border-soft: #f1f5f9;
        --fhs-text: #111827;
        --fhs-text-2: #4b5563;
        --fhs-muted: #6b7280;
        --fhs-hover: #f9fafb;
        --fhs-accent: #2563eb;
        --fhs-ok: #047857;
        --fhs-warn: #b45309;
        --fhs-err: #b91c1c;
        --fhs-pill-ok-bg: #ecfdf5;
        --fhs-pill-ok-fg: #047857;
        --fhs-pill-warn-bg: #fffbeb;
        --fhs-pill-warn-fg: #b45309;
        --fhs-pill-blue-bg: #eff6ff;
        --fhs-pill-blue-fg: #1d4ed8;
        --fhs-pill-gray-bg: #f3f4f6;
        --fhs-pill-gray-fg: #4b5563;

        display: flex;
        flex-direction: column;
        gap: 18px;
        color: var(--fhs-text);
    }

    .dark .fhs-wrap {
        --fhs-bg: #18181b;
        --fhs-bg-subtle: rgba(255, 255, 255, 0.02);
        --fhs-border: rgba(255, 255, 255, 0.08);
        --fhs-border-soft: rgba(255, 255, 255, 0.05);
        --fhs-text: #f4f4f5;
        --fhs-text-2: #cbd5e1;
        --fhs-muted: #a1a1aa;
        --fhs-hover: rgba(255, 255, 255, 0.025);
        --fhs-accent: #60a5fa;
        --fhs-ok: #34d399;
        --fhs-warn: #fbbf24;
        --fhs-err: #f87171;
        --fhs-pill-ok-bg: rgba(16, 185, 129, 0.12);
        --fhs-pill-ok-fg: #6ee7b7;
        --fhs-pill-warn-bg: rgba(245, 158, 11, 0.12);
        --fhs-pill-warn-fg: #fcd34d;
        --fhs-pill-blue-bg: rgba(59, 130, 246, 0.12);
        --fhs-pill-blue-fg: #93c5fd;
        --fhs-pill-gray-bg: rgba(255, 255, 255, 0.06);
        --fhs-pill-gray-fg: #a1a1aa;
    }

    /* Flat minimalist toolbar */
    .fhs-toolbar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding-bottom: 14px;
        border-bottom: 1px solid var(--fhs-border);
    }

    .fhs-toolbar-left {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
    }

    .fhs-select {
        appearance: none !important;
        -webkit-appearance: none !important;
        background-color: var(--fhs-bg) !important;
        background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%2371717a' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='M6 8l4 4 4-4'/%3e%3c/svg%3e") !important;
        background-position: right 0.55rem center !important;
        background-repeat: no-repeat !important;
        background-size: 1rem 1rem !important;
        border: 1px solid var(--fhs-border);
        color: var(--fhs-text);
        border-radius: 8px;
        padding: 6px 30px 6px 11px !important;
        font-size: 13px;
        font-weight: 500;
        line-height: 1.35;
        min-width: 195px;
        cursor: pointer;
        transition: border-color 0.15s ease;
    }

    .fhs-select:hover {
        border-color: var(--fhs-accent);
    }

    .fhs-select:focus-visible {
        border-color: var(--fhs-accent);
        outline: 2px solid var(--fhs-accent);
        outline-offset: 2px;
    }

    .fhs-meta {
        font-size: 12.5px;
        color: var(--fhs-muted);
        font-variant-numeric: tabular-nums;
    }

    .fhs-links {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 2px;
    }

    .fhs-link {
        padding: 5px 9px;
        border-radius: 6px;
        font-size: 12.5px;
        font-weight: 400;
        color: var(--fhs-text-2);
        text-decoration: none;
        transition: color 0.15s ease, background-color 0.15s ease;
    }

    .fhs-link:hover {
        color: var(--fhs-text);
        background: var(--fhs-hover);
    }

    .fhs-link-accent {
        color: var(--fhs-accent);
        font-weight: 500;
    }

    /* 4 Clean KPI Cards */
    .fhs-kpis {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
    }

    @media (max-width: 1100px) {
        .fhs-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }

    @media (max-width: 640px) {
        .fhs-kpis { grid-template-columns: 1fr; }
    }

    .fhs-kpi {
        background: var(--fhs-bg);
        border: 1px solid var(--fhs-border);
        border-radius: 12px;
        padding: 16px 18px;
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    .fhs-kpi-label {
        font-size: 12px;
        font-weight: 500;
        color: var(--fhs-muted);
    }

    .fhs-kpi-value {
        font-size: 21px;
        font-weight: 500;
        letter-spacing: -0.02em;
        line-height: 1.25;
        color: var(--fhs-text);
        font-variant-numeric: tabular-nums;
    }

    .fhs-kpi-sub {
        margin-top: 2px;
        font-size: 11.5px;
        color: var(--fhs-muted);
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Unified Workspace Card + Underline Tabs */
    .fhs-panel {
        background: var(--fhs-bg);
        border: 1px solid var(--fhs-border);
        border-radius: 12px;
        overflow: hidden;
    }

    .fhs-tabbar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 0 18px;
        border-bottom: 1px solid var(--fhs-border);
    }

    .fhs-tabs {
        display: flex;
        align-items: center;
        gap: 4px;
        margin-bottom: -1px;
        overflow-x: auto;
    }

    .fhs-tab {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 12px 10px;
        font-size: 13px;
        font-weight: 500;
        color: var(--fhs-muted);
        background: transparent;
        border: none;
        border-bottom: 2px solid transparent;
        cursor: pointer;
        white-space: nowrap;
        transition: color 0.15s ease, border-color 0.15s ease;
    }

    .fhs-tab:hover {
        color: var(--fhs-text);
    }

    .fhs-tab.is-active {
        color: var(--fhs-text);
        border-bottom-color: var(--fhs-accent);
    }

    .fhs-count {
        font-size: 11px;
        font-weight: 500;
        padding: 1px 6px;
        border-radius: 999px;
        background: var(--fhs-pill-gray-bg);
        color: var(--fhs-pill-gray-fg);
        font-variant-numeric: tabular-nums;
    }

    .fhs-section-head {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 14px 18px 10px;
    }

    .fhs-section-title {
        font-size: 13px;
        font-weight: 500;
        color: var(--fhs-text);
    }

    .fhs-section-note {
        font-size: 12px;
        color: var(--fhs-muted);
    }

    .fhs-divider {
        border: none;
        border-top: 1px solid var(--fhs-border-soft);
        margin: 0;
    }

    /* Clean Tables */
    .fhs-table-wrap {
        width: 100%;
        overflow-x: auto;
    }

    table.fhs-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
        font-variant-numeric: tabular-nums;
    }

    table.fhs-table thead th {
        background: var(--fhs-bg-subtle);
        color: var(--fhs-muted);
        font-size: 11px;
        font-weight: 500;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding: 9px 18px;
        border-bottom: 1px solid var(--fhs-border-soft);
        text-align: left;
        white-space: nowrap;
    }

    table.fhs-table tbody td {
        padding: 11px 18px;
        border-bottom: 1px solid var(--fhs-border-soft);
        vertical-align: middle;
        color: var(--fhs-text);
    }

    table.fhs-table tbody tr:last-child td {
        border-bottom: none;
    }

    table.fhs-table tbody tr:hover td {
        background: var(--fhs-hover);
    }

    .fhs-r { text-align: right !important; }
    .fhs-c { text-align: center !important; }
    .fhs-num { color: var(--fhs-text); font-weight: 500; }
    .fhs-num-muted { color: var(--fhs-muted); }
    .fhs-num-ok { color: var(--fhs-ok); font-weight: 500; }
    .fhs-num-err { color: var(--fhs-err); font-weight: 500; }
    .fhs-sub { margin-top: 2px; font-size: 11.5px; color: var(--fhs-muted); }

    .fhs-pill {
        display: inline-flex;
        align-items: center;
        padding: 2px 8px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 500;
        text-decoration: none;
        white-space: nowrap;
    }

    .fhs-pill-ok { background: var(--fhs-pill-ok-bg); color: var(--fhs-pill-ok-fg); }
    .fhs-pill-warn { background: var(--fhs-pill-warn-bg); color: var(--fhs-pill-warn-fg); }
    .fhs-pill-blue { background: var(--fhs-pill-blue-bg); color: var(--fhs-pill-blue-fg); }
    .fhs-pill-gray { background: var(--fhs-pill-gray-bg); color: var(--fhs-pill-gray-fg); }

    .fhs-empty {
        padding: 28px 18px;
        text-align: center;
        font-size: 13px;
        color: var(--fhs-muted);
    }

    /* Optional collapsible audit detail */
    .fhs-details {
        border-top: 1px solid var(--fhs-border-soft);
        padding: 10px 18px;
    }

    .fhs-details summary {
        list-style: none;
        cursor: pointer;
        font-size: 12px;
        font-weight: 500;
        color: var(--fhs-muted);
        display: inline-flex;
        align-items: center;
        gap: 6px;
        user-select: none;
    }

    .fhs-details summary::-webkit-details-marker { display: none; }
    .fhs-details summary:hover { color: var(--fhs-text); }

    .fhs-detail-grid {
        margin-top: 12px;
        padding-bottom: 4px;
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 10px 20px;
        font-size: 12px;
        font-variant-numeric: tabular-nums;
    }

    @media (max-width: 900px) {
        .fhs-detail-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }

    .fhs-detail-item {
        display: flex;
        justify-content: space-between;
        gap: 8px;
        color: var(--fhs-muted);
    }

    .fhs-detail-item span:last-child {
        color: var(--fhs-text);
        font-weight: 500;
    }

    @media (max-width: 640px) {
        .fhs-select { min-width: 0; width: 100%; }
        .fhs-kpi-value { font-size: 18px; }
        table.fhs-table thead th,
        table.fhs-table tbody td { padding: 9px 12px; font-size: 12px; }
    }
</style>

<div class="fhs-wrap" x-data="{ tab: 'rekon' }">
    {{-- Slim Period & Navigation Bar --}}
    <div class="fhs-toolbar">
        <div class="fhs-toolbar-left">
            <select wire:model.live="selectedPeriode" class="fhs-select" aria-label="Pilih Periode">
                @foreach($this->availablePeriods as $val => $label)
                    <option value="{{ $val }}">{{ $label }}</option>
                @endforeach
            </select>
            <span class="fhs-meta">
                {{ $s['slip_count'] }} karyawan · {{ $s['borongan_count'] }} borongan
            </span>
        </div>

        <nav class="fhs-links" aria-label="Tautan Modul">
            <a href="{{ url('/admin/gajis') }}" class="fhs-link">Penggajian</a>
            <a href="{{ url('/admin/payroll-borongans') }}" class="fhs-link">Borongan</a>
            <a href="{{ url('/admin/peng-pinjamen') }}" class="fhs-link">Kasbon</a>
            <a href="{{ url('/admin/npb-requests') }}" class="fhs-link">NPB</a>
            <a href="{{ url('/admin/npb-settlements') }}" class="fhs-link">LPJ NPB</a>
            <a href="{{ url('/admin/hr-payroll-setting-page?tab=-integrasi-coa-tab') }}" class="fhs-link fhs-link-accent">Mapping COA</a>
        </nav>
    </div>

    {{-- 4 Minimalist KPI Cards --}}
    <div class="fhs-kpis">
        <div class="fhs-kpi">
            <div class="fhs-kpi-label">Beban Tenaga Kerja</div>
            <div class="fhs-kpi-value">{{ $fmt($s['total_beban_tenaga_kerja']) }}</div>
            <div class="fhs-kpi-sub">Terposting GL {{ $fmt($s['gl_total_posted']) }}</div>
        </div>

        <div class="fhs-kpi">
            <div class="fhs-kpi-label">Kas Keluar Payroll</div>
            <div class="fhs-kpi-value">{{ $fmt($s['total_kas_keluar']) }}</div>
            <div class="fhs-kpi-sub">{{ $s['posted_count'] }}/{{ $s['slip_count'] }} slip posted · {{ $s['paid_count'] }} paid</div>
        </div>

        <div class="fhs-kpi">
            <div class="fhs-kpi-label">Kewajiban BPJS</div>
            <div class="fhs-kpi-value">{{ $fmt($s['total_bpjs_setor']) }}</div>
            <div class="fhs-kpi-sub">Disetor {{ $fmt($s['gl_bpjs_remitted']) }} · Saldo {{ $fmt($s['gl_saldo_hutang_bpjs']) }}</div>
        </div>

        <div class="fhs-kpi">
            <div class="fhs-kpi-label">Piutang Kasbon</div>
            <div class="fhs-kpi-value">{{ $fmt($s['total_sisa_pinjaman_hrd']) }}</div>
            <div class="fhs-kpi-sub">
                Potongan {{ $fmt($s['total_potongan_kasbon']) }}
                @if(abs($s['kasbon_variance']) >= 1)
                    · <span class="fhs-num-err">Selisih {{ $fmt($s['kasbon_variance']) }}</span>
                @else
                    · Sinkron GL
                @endif
            </div>
        </div>
    </div>

    {{-- Single Unified Tabbed Panel --}}
    <div class="fhs-panel">
        <div class="fhs-tabbar">
            <div class="fhs-tabs" role="tablist">
                <button type="button" role="tab" class="fhs-tab" :class="{ 'is-active': tab === 'rekon' }" @click="tab = 'rekon'">
                    Rekonsiliasi &amp; COA
                </button>
                <button type="button" role="tab" class="fhs-tab" :class="{ 'is-active': tab === 'slip' }" @click="tab = 'slip'">
                    Slip Gaji
                    <span class="fhs-count">{{ $s['slip_count'] }}</span>
                </button>
                <button type="button" role="tab" class="fhs-tab" :class="{ 'is-active': tab === 'kasbon' }" @click="tab = 'kasbon'">
                    Kasbon Aktif
                    <span class="fhs-count">{{ $loanCount }}</span>
                </button>
            </div>

            <div>
                <template x-if="tab === 'rekon'">
                    <div>
                        @if($s['npb'])
                            <a href="{{ url('/admin/npb-requests/' . $s['npb']['id'] . '/edit') }}" class="fhs-pill fhs-pill-blue">
                                {{ $s['npb']['nomor_pengajuan'] }} · {{ $s['npb']['status'] }}
                            </a>
                        @else
                            <span class="fhs-pill fhs-pill-gray">Belum ada NPB</span>
                        @endif
                    </div>
                </template>
                <template x-if="tab === 'kasbon'">
                    <a href="{{ url('/admin/peng-pinjamen') }}" class="fhs-link fhs-link-accent">Kelola Pinjaman</a>
                </template>
            </div>
        </div>

        {{-- TAB 1: Rekonsiliasi NPB + Alokasi COA --}}
        <div x-show="tab === 'rekon'">
            <div class="fhs-section-head">
                <span class="fhs-section-title">Rekonsiliasi NPB &amp; Payroll HRD</span>
                <span class="fhs-section-note">{{ $s['periode_label'] }}</span>
            </div>

            <div class="fhs-table-wrap">
                <table class="fhs-table">
                    <thead>
                        <tr>
                            <th>Pos Biaya</th>
                            <th class="fhs-r">Anggaran NPB</th>
                            <th class="fhs-r">Aktual HRD</th>
                            <th class="fhs-r">Selisih</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>
                                <div>Gaji Karyawan (THP)</div>
                                <div class="fhs-sub">Gaji pokok {{ $fmt($s['total_gaji_pokok']) }}</div>
                            </td>
                            <td class="fhs-r {{ ($s['npb']['budget_gaji'] ?? 0) == 0 ? 'fhs-num-muted' : '' }}">{{ $fmt($s['npb']['budget_gaji'] ?? 0) }}</td>
                            <td class="fhs-r fhs-num">{{ $fmt($s['total_thp']) }}</td>
                            <td class="fhs-r {{ $vg < 0 ? 'fhs-num-err' : ($vg > 0 ? 'fhs-num-ok' : 'fhs-num-muted') }}">{{ $vg == 0 ? 'Rp 0' : (($vg > 0 ? '+' : '-') . $fmt(abs($vg))) }}</td>
                        </tr>
                        <tr>
                            <td>
                                <div>BPJS Ketenagakerjaan</div>
                                <div class="fhs-sub">Karyawan 2% + PT 3,7%</div>
                            </td>
                            <td class="fhs-r {{ ($s['npb']['budget_bpjs'] ?? 0) == 0 ? 'fhs-num-muted' : '' }}">{{ $fmt($s['npb']['budget_bpjs'] ?? 0) }}</td>
                            <td class="fhs-r fhs-num">{{ $fmt($s['total_bpjs_setor']) }}</td>
                            <td class="fhs-r {{ $vb < 0 ? 'fhs-num-err' : ($vb > 0 ? 'fhs-num-ok' : 'fhs-num-muted') }}">{{ $vb == 0 ? 'Rp 0' : (($vb > 0 ? '+' : '-') . $fmt(abs($vb))) }}</td>
                        </tr>
                        <tr>
                            <td>Payroll Borongan / Part-Time</td>
                            <td class="fhs-r {{ ($s['npb']['budget_borongan'] ?? 0) == 0 ? 'fhs-num-muted' : '' }}">{{ $fmt($s['npb']['budget_borongan'] ?? 0) }}</td>
                            <td class="fhs-r fhs-num">{{ $fmt($s['total_borongan']) }}</td>
                            <td class="fhs-r {{ $vbor < 0 ? 'fhs-num-err' : ($vbor > 0 ? 'fhs-num-ok' : 'fhs-num-muted') }}">{{ $vbor == 0 ? 'Rp 0' : (($vbor > 0 ? '+' : '-') . $fmt(abs($vbor))) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <hr class="fhs-divider">

            <div class="fhs-section-head">
                <span class="fhs-section-title">Alokasi Beban per COA Cost Center</span>
                @if(! $hasCostCenters)
                    <span class="fhs-section-note">Belum ada alokasi beban pada periode ini</span>
                @endif
            </div>

            @if($hasCostCenters)
                <div class="fhs-table-wrap">
                    <table class="fhs-table">
                        <thead>
                            <tr>
                                <th>Akun COA</th>
                                <th>Kelompok Laba Rugi</th>
                                <th class="fhs-c">Karyawan</th>
                                <th class="fhs-r">Beban Diakui</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($s['cost_centers'] as $cc)
                                <tr>
                                    <td><span class="fhs-num-muted">{{ $cc['kode_akun'] }}</span> · {{ $cc['nama_akun'] }}</td>
                                    <td class="fhs-num-muted">{{ $cc['kelompok'] }}</td>
                                    <td class="fhs-c">{{ $cc['headcount'] }}</td>
                                    <td class="fhs-r fhs-num">{{ $fmt($cc['beban_gaji']) }}</td>
                                </tr>
                            @endforeach
                            @if($s['total_bpjs_perusahaan'] > 0)
                                <tr>
                                    <td><span class="fhs-num-muted">BPJS PT</span> · Kontribusi BPJS Ketenagakerjaan</td>
                                    <td class="fhs-num-muted">Beban BPJS Perusahaan (3,7%)</td>
                                    <td class="fhs-c fhs-num-muted">-</td>
                                    <td class="fhs-r fhs-num">{{ $fmt($s['total_bpjs_perusahaan']) }}</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            @endif

            <details class="fhs-details">
                <summary>Rincian komponen GL &amp; BPJS</summary>
                <div class="fhs-detail-grid">
                    <div class="fhs-detail-item"><span>Beban Gaji Net</span><span>{{ $fmt($s['total_beban_gaji_net']) }}</span></div>
                    <div class="fhs-detail-item"><span>THP Reguler</span><span>{{ $fmt($s['total_thp']) }}</span></div>
                    <div class="fhs-detail-item"><span>BPJS Karyawan (2%)</span><span>{{ $fmt($s['total_bpjs_karyawan']) }}</span></div>
                    <div class="fhs-detail-item"><span>BPJS PT (3,7%)</span><span>{{ $fmt($s['total_bpjs_perusahaan']) }}</span></div>
                    <div class="fhs-detail-item"><span>Borongan Produksi</span><span>{{ $fmt($s['total_borongan']) }}</span></div>
                    <div class="fhs-detail-item"><span>Kas Keluar GL</span><span>{{ $fmt($s['gl_payroll_cash']) }}</span></div>
                    <div class="fhs-detail-item"><span>Saldo Piutang GL</span><span>{{ $fmt($s['gl_saldo_piutang_karyawan']) }}</span></div>
                    <div class="fhs-detail-item"><span>Status Slip</span><span>{{ $s['paid_count'] }} Paid · {{ $s['approved_count'] }} Appr · {{ $s['draft_count'] }} Draft</span></div>
                </div>
            </details>
        </div>

        {{-- TAB 2: Slip Gaji & Posting GL --}}
        <div x-show="tab === 'slip'" x-cloak>
            @if(! empty($s['slip_rows']))
                <div class="fhs-table-wrap">
                    <table class="fhs-table">
                        <thead>
                            <tr>
                                <th>Kode Slip</th>
                                <th>Karyawan</th>
                                <th>COA Cost Center</th>
                                <th class="fhs-r">Gaji Pokok</th>
                                <th class="fhs-r">Kasbon</th>
                                <th class="fhs-r">BPJS (2% / 3,7%)</th>
                                <th class="fhs-r">Take Home Pay</th>
                                <th class="fhs-c">Status</th>
                                <th class="fhs-c">GL</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($s['slip_rows'] as $row)
                                <tr>
                                    <td>
                                        <a href="{{ url('/admin/gajis/' . $row['id'] . '/edit') }}" class="fhs-link fhs-link-accent" style="padding: 0;">
                                            {{ $row['kode_slip'] }}
                                        </a>
                                    </td>
                                    <td>
                                        <div>{{ $row['nama'] }}</div>
                                        <div class="fhs-sub">{{ $row['nip'] }} · {{ $row['departemen'] }}</div>
                                    </td>
                                    <td class="fhs-num-muted">{{ $row['coa_label'] }}</td>
                                    <td class="fhs-r">{{ $fmt($row['gaji_pokok']) }}</td>
                                    <td class="fhs-r {{ $row['potongan_kasbon'] > 0 ? '' : 'fhs-num-muted' }}">
                                        {{ $row['potongan_kasbon'] > 0 ? $fmt($row['potongan_kasbon']) : '-' }}
                                    </td>
                                    <td class="fhs-r">
                                        <div>{{ $fmt($row['potongan_bpjs']) }}</div>
                                        <div class="fhs-sub">PT {{ $fmt($row['bpjs_perusahaan']) }}</div>
                                    </td>
                                    <td class="fhs-r fhs-num">{{ $fmt($row['gaji_bersih']) }}</td>
                                    <td class="fhs-c">
                                        <span class="fhs-pill {{ $row['status'] === 'Paid' ? 'fhs-pill-ok' : ($row['status'] === 'Approved' ? 'fhs-pill-blue' : 'fhs-pill-warn') }}">
                                            {{ $row['status'] }}
                                        </span>
                                    </td>
                                    <td class="fhs-c">
                                        <span class="fhs-pill {{ $row['is_gl_posted'] ? 'fhs-pill-ok' : 'fhs-pill-gray' }}">
                                            {{ $row['is_gl_posted'] ? 'Posted' : 'Belum' }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="fhs-empty">Belum ada slip gaji untuk periode {{ $s['periode'] }}.</div>
            @endif
        </div>

        {{-- TAB 3: Kasbon / Piutang Karyawan Aktif --}}
        <div x-show="tab === 'kasbon'" x-cloak>
            @if(! empty($s['active_loans']))
                <div class="fhs-table-wrap">
                    <table class="fhs-table">
                        <thead>
                            <tr>
                                <th>No. Bukti</th>
                                <th>Karyawan</th>
                                <th class="fhs-r">Pinjaman</th>
                                <th class="fhs-r">Cicilan / Bln</th>
                                <th class="fhs-r">Terbayar</th>
                                <th class="fhs-r">Sisa Piutang</th>
                                <th class="fhs-c">Pencairan</th>
                                <th class="fhs-c">GL</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($s['active_loans'] as $loan)
                                <tr>
                                    <td class="fhs-num">{{ $loan['nomor_bukti'] }}</td>
                                    <td>
                                        {{ $loan['karyawan'] }}
                                        <span class="fhs-num-muted">({{ $loan['nip'] }})</span>
                                    </td>
                                    <td class="fhs-r">{{ $fmt($loan['nilai_pinjaman']) }}</td>
                                    <td class="fhs-r">{{ $fmt($loan['cicilan']) }}</td>
                                    <td class="fhs-r fhs-num-muted">{{ $fmt($loan['terbayar']) }}</td>
                                    <td class="fhs-r fhs-num">{{ $fmt($loan['sisa']) }}</td>
                                    <td class="fhs-c">
                                        <span class="fhs-pill {{ $loan['is_disbursed'] ? 'fhs-pill-ok' : 'fhs-pill-warn' }}">
                                            {{ $loan['is_disbursed'] ? 'Sudah Cair' : 'Belum Cair' }}
                                        </span>
                                    </td>
                                    <td class="fhs-c">
                                        <span class="fhs-pill {{ $loan['is_gl_posted'] ? 'fhs-pill-ok' : 'fhs-pill-gray' }}">
                                            {{ $loan['is_gl_posted'] ? 'Posted' : 'Non-GL' }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="fhs-empty">Tidak ada kasbon atau piutang karyawan aktif.</div>
            @endif
        </div>
    </div>
</div>
</x-filament-panels::page>
