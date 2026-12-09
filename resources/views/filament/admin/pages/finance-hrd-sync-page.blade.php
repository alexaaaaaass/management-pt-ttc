<x-filament-panels::page>
@php
    $s = $this->summary;
    $fmt = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
@endphp

<style>
    .fhs-page {
        --fhs-surface: #ffffff;
        --fhs-surface-subtle: #f8fafc;
        --fhs-border: #e5e7eb;
        --fhs-border-subtle: #f1f5f9;
        --fhs-text: #0f172a;
        --fhs-text-secondary: #475569;
        --fhs-text-muted: #64748b;
        --fhs-hover: #f8fafc;
        --fhs-chip-bg: #f8fafc;
        --fhs-chip-border: #e2e8f0;
        --fhs-blue: #2563eb;
        --fhs-emerald: #059669;
        --fhs-amber: #d97706;
        --fhs-rose: #e11d48;
        --fhs-violet: #7c3aed;
        --fhs-b-green-bg: #ecfdf5;
        --fhs-b-green-fg: #047857;
        --fhs-b-blue-bg: #eff6ff;
        --fhs-b-blue-fg: #1d4ed8;
        --fhs-b-amber-bg: #fffbeb;
        --fhs-b-amber-fg: #b45309;
        --fhs-b-red-bg: #fef2f2;
        --fhs-b-red-fg: #b91c1c;
        --fhs-b-gray-bg: #f1f5f9;
        --fhs-b-gray-fg: #475569;

        display: flex;
        flex-direction: column;
        gap: 20px;
        color: var(--fhs-text);
    }

    .dark .fhs-page {
        --fhs-surface: #18181b;
        --fhs-surface-subtle: rgba(255, 255, 255, 0.03);
        --fhs-border: rgba(255, 255, 255, 0.09);
        --fhs-border-subtle: rgba(255, 255, 255, 0.06);
        --fhs-text: #f8fafc;
        --fhs-text-secondary: #cbd5e1;
        --fhs-text-muted: #94a3b8;
        --fhs-hover: rgba(255, 255, 255, 0.03);
        --fhs-chip-bg: rgba(255, 255, 255, 0.04);
        --fhs-chip-border: rgba(255, 255, 255, 0.08);
        --fhs-blue: #60a5fa;
        --fhs-emerald: #34d399;
        --fhs-amber: #fbbf24;
        --fhs-rose: #fb7185;
        --fhs-violet: #a78bfa;
        --fhs-b-green-bg: rgba(16, 185, 129, 0.14);
        --fhs-b-green-fg: #6ee7b7;
        --fhs-b-blue-bg: rgba(59, 130, 246, 0.14);
        --fhs-b-blue-fg: #93c5fd;
        --fhs-b-amber-bg: rgba(245, 158, 11, 0.14);
        --fhs-b-amber-fg: #fcd34d;
        --fhs-b-red-bg: rgba(244, 63, 94, 0.14);
        --fhs-b-red-fg: #fda4af;
        --fhs-b-gray-bg: rgba(255, 255, 255, 0.07);
        --fhs-b-gray-fg: #cbd5e1;
    }

    /* Top Control Bar */
    .fhs-bar {
        background: var(--fhs-surface);
        border: 1px solid var(--fhs-border);
        border-radius: 12px;
        padding: 12px 16px;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }

    .fhs-bar-left {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
    }

    .fhs-bar-label {
        font-size: 12px;
        font-weight: 500;
        color: var(--fhs-text-muted);
    }

    .fhs-select {
        appearance: none !important;
        -webkit-appearance: none !important;
        -moz-appearance: none !important;
        background-color: var(--fhs-surface-subtle) !important;
        background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%2394a3b8' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.75' d='M6 8l4 4 4-4'/%3e%3c/svg%3e") !important;
        background-position: right 0.6rem center !important;
        background-repeat: no-repeat !important;
        background-size: 1.05em 1.05em !important;
        border: 1px solid var(--fhs-border);
        color: var(--fhs-text);
        border-radius: 8px;
        padding: 6px 32px 6px 11px !important;
        font-size: 12.5px;
        font-weight: 500;
        line-height: 1.3;
        min-width: 190px;
        cursor: pointer;
        transition: border-color 0.15s ease;
    }

    .fhs-select:hover,
    .fhs-select:focus {
        border-color: var(--fhs-blue);
        outline: none;
    }

    .fhs-period-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 10px;
        border-radius: 8px;
        background: var(--fhs-chip-bg);
        border: 1px solid var(--fhs-chip-border);
        font-size: 12px;
        color: var(--fhs-text-secondary);
        font-variant-numeric: tabular-nums;
    }

    .fhs-nav {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 4px;
    }

    .fhs-nav-link {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 6px 10px;
        border-radius: 8px;
        font-size: 12px;
        font-weight: 500;
        color: var(--fhs-text-secondary);
        text-decoration: none;
        transition: background-color 0.15s ease, color 0.15s ease;
    }

    .fhs-nav-link:hover {
        background: var(--fhs-hover);
        color: var(--fhs-text);
    }

    .fhs-nav-link.is-accent {
        color: var(--fhs-blue);
    }

    /* 4 Executive KPI Cards */
    .fhs-kpi-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 16px;
    }

    @media (max-width: 1180px) {
        .fhs-kpi-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 640px) {
        .fhs-kpi-grid {
            grid-template-columns: 1fr;
        }
    }

    .fhs-kpi {
        background: var(--fhs-surface);
        border: 1px solid var(--fhs-border);
        border-radius: 12px;
        padding: 18px 20px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        transition: border-color 0.18s ease, box-shadow 0.18s ease;
    }

    .fhs-kpi:hover {
        border-color: rgba(148, 163, 184, 0.35);
        box-shadow: 0 4px 12px -4px rgba(15, 23, 42, 0.06);
    }

    .fhs-kpi-head {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .fhs-dot {
        width: 7px;
        height: 7px;
        border-radius: 999px;
        flex-shrink: 0;
    }

    .fhs-kpi-label {
        font-size: 12px;
        font-weight: 500;
        color: var(--fhs-text-muted);
    }

    .fhs-kpi-val {
        margin-top: 10px;
        font-size: 22px;
        font-weight: 700;
        letter-spacing: -0.025em;
        line-height: 1.2;
        font-variant-numeric: tabular-nums;
        color: var(--fhs-text);
        white-space: nowrap;
    }

    .fhs-kpi-rows {
        margin-top: 12px;
        padding-top: 10px;
        border-top: 1px solid var(--fhs-border-subtle);
        display: flex;
        flex-direction: column;
        gap: 5px;
        font-size: 12px;
        color: var(--fhs-text-muted);
        font-variant-numeric: tabular-nums;
    }

    .fhs-kpi-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
    }

    .fhs-kpi-row strong {
        color: var(--fhs-text-secondary);
        font-weight: 600;
    }

    /* Two-column grid & Cards */
    .fhs-two-col {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 16px;
    }

    @media (max-width: 1024px) {
        .fhs-two-col {
            grid-template-columns: 1fr;
        }
    }

    .fhs-card {
        background: var(--fhs-surface);
        border: 1px solid var(--fhs-border);
        border-radius: 12px;
        overflow: hidden;
    }

    .fhs-card-head {
        padding: 15px 20px;
        border-bottom: 1px solid var(--fhs-border-subtle);
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }

    .fhs-card-title {
        font-size: 14px;
        font-weight: 600;
        color: var(--fhs-text);
    }

    .fhs-card-sub {
        margin-top: 2px;
        font-size: 12px;
        color: var(--fhs-text-muted);
    }

    .fhs-table-wrap {
        width: 100%;
        overflow-x: auto;
    }

    table.fhs-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 12.5px;
        font-variant-numeric: tabular-nums;
    }

    table.fhs-table thead th {
        background: var(--fhs-surface-subtle);
        color: var(--fhs-text-muted);
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding: 10px 16px;
        border-bottom: 1px solid var(--fhs-border-subtle);
        text-align: left;
        white-space: nowrap;
    }

    table.fhs-table tbody td {
        padding: 12px 16px;
        border-bottom: 1px solid var(--fhs-border-subtle);
        vertical-align: middle;
        color: var(--fhs-text);
    }

    table.fhs-table tbody tr:last-child td {
        border-bottom: none;
    }

    table.fhs-table tbody tr:hover td {
        background: var(--fhs-hover);
    }

    .fhs-right { text-align: right !important; }
    .fhs-center { text-align: center !important; }

    .fhs-sub {
        margin-top: 2px;
        font-size: 11px;
        color: var(--fhs-text-muted);
    }

    .fhs-badge {
        display: inline-flex;
        align-items: center;
        padding: 2px 9px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 600;
        white-space: nowrap;
        text-decoration: none;
    }

    .fhs-b-green { background: var(--fhs-b-green-bg); color: var(--fhs-b-green-fg); }
    .fhs-b-blue { background: var(--fhs-b-blue-bg); color: var(--fhs-b-blue-fg); }
    .fhs-b-amber { background: var(--fhs-b-amber-bg); color: var(--fhs-b-amber-fg); }
    .fhs-b-red { background: var(--fhs-b-red-bg); color: var(--fhs-b-red-fg); }
    .fhs-b-gray { background: var(--fhs-b-gray-bg); color: var(--fhs-b-gray-fg); }

    .fhs-t-green { color: var(--fhs-emerald); font-weight: 600; }
    .fhs-t-amber { color: var(--fhs-amber); font-weight: 600; }
    .fhs-t-rose { color: var(--fhs-rose); font-weight: 600; }
    .fhs-t-blue { color: var(--fhs-blue); font-weight: 600; }
    .fhs-t-violet { color: var(--fhs-violet); font-weight: 600; }
    .fhs-t-muted { color: var(--fhs-text-muted); }

    .fhs-empty {
        padding: 28px 18px;
        text-align: center;
        font-size: 12.5px;
        color: var(--fhs-text-muted);
    }

    .fhs-table-wrap {
        max-width: 100%;
        -webkit-overflow-scrolling: touch;
    }

    @media (max-width: 1024px) {
        .fhs-kpi-val { font-size: 19px; }
    }

    @media (max-width: 640px) {
        .fhs-bar { padding: 10px 12px; }
        .fhs-bar-left { width: 100%; }
        .fhs-select { min-width: 0; width: 100%; flex: 1 1 160px; font-size: 12px; }
        .fhs-nav { width: 100%; }
        .fhs-kpi { padding: 14px; }
        .fhs-kpi-val { font-size: 16.5px; white-space: normal; overflow-wrap: anywhere; }
        .fhs-card-head { padding: 12px 14px; }
        .fhs-card-title { font-size: 13px; }
        table.fhs-table { font-size: 11.5px; }
        table.fhs-table thead th,
        table.fhs-table tbody td { padding: 10px 12px; }
    }
</style>

<div class="fhs-page">
    {{-- Compact Period & Quick-Links Control Bar --}}
    <div class="fhs-bar">
        <div class="fhs-bar-left">
            <span class="fhs-bar-label">Periode</span>
            <select wire:model.live="selectedPeriode" class="fhs-select">
                @foreach($this->availablePeriods as $val => $label)
                    <option value="{{ $val }}">{{ $label }}</option>
                @endforeach
            </select>
            <span class="fhs-period-pill">
                {{ $s['slip_count'] }} karyawan · {{ $s['borongan_count'] }} batch borongan
            </span>
        </div>

        <nav class="fhs-nav" aria-label="Navigasi Finance & HRD">
            <a href="{{ url('/admin/gajis') }}" class="fhs-nav-link">Penggajian</a>
            <a href="{{ url('/admin/payroll-borongans') }}" class="fhs-nav-link">Borongan</a>
            <a href="{{ url('/admin/peng-pinjamen') }}" class="fhs-nav-link">Kasbon</a>
            <a href="{{ url('/admin/npb-requests') }}" class="fhs-nav-link">NPB</a>
            <a href="{{ url('/admin/npb-settlements') }}" class="fhs-nav-link">LPJ NPB</a>
            <a href="{{ url('/admin/hr-payroll-setting-page?tab=-integrasi-coa-tab') }}" class="fhs-nav-link is-accent">Mapping COA &rarr;</a>
        </nav>
    </div>

    {{-- 4 Executive KPI Cards --}}
    <div class="fhs-kpi-grid">
        <div class="fhs-kpi">
            <div>
                <div class="fhs-kpi-head">
                    <span class="fhs-dot" style="background: var(--fhs-blue);"></span>
                    <span class="fhs-kpi-label">Beban Tenaga Kerja (PSAK)</span>
                </div>
                <div class="fhs-kpi-val">{{ $fmt($s['total_beban_tenaga_kerja']) }}</div>
            </div>
            <div class="fhs-kpi-rows">
                <div class="fhs-kpi-row"><span>Beban Gaji Net</span><strong>{{ $fmt($s['total_beban_gaji_net']) }}</strong></div>
                <div class="fhs-kpi-row"><span>BPJS Perusahaan (3,7%)</span><strong>{{ $fmt($s['total_bpjs_perusahaan']) }}</strong></div>
                <div class="fhs-kpi-row"><span>Borongan Produksi</span><strong>{{ $fmt($s['total_borongan']) }}</strong></div>
                <div class="fhs-kpi-row"><span class="fhs-t-green">Terposting di GL</span><span class="fhs-t-green">{{ $fmt($s['gl_total_posted']) }}</span></div>
            </div>
        </div>

        <div class="fhs-kpi">
            <div>
                <div class="fhs-kpi-head">
                    <span class="fhs-dot" style="background: var(--fhs-emerald);"></span>
                    <span class="fhs-kpi-label">Kas Keluar (THP + Borongan)</span>
                </div>
                <div class="fhs-kpi-val" style="color: var(--fhs-emerald);">{{ $fmt($s['total_kas_keluar']) }}</div>
            </div>
            <div class="fhs-kpi-rows">
                <div class="fhs-kpi-row"><span>THP Gaji Reguler</span><strong>{{ $fmt($s['total_thp']) }}</strong></div>
                <div class="fhs-kpi-row"><span>Status Slip</span><strong>{{ $s['paid_count'] }} Paid · {{ $s['approved_count'] }} Appr · {{ $s['draft_count'] }} Draft</strong></div>
                <div class="fhs-kpi-row">
                    <span>Posting Buku Besar</span>
                    <span class="{{ $s['posted_count'] === $s['slip_count'] && $s['slip_count'] > 0 ? 'fhs-t-green' : 'fhs-t-amber' }}">{{ $s['posted_count'] }} / {{ $s['slip_count'] }} slip</span>
                </div>
                <div class="fhs-kpi-row"><span>Kas Keluar di GL</span><strong>{{ $fmt($s['gl_payroll_cash']) }}</strong></div>
            </div>
        </div>

        <div class="fhs-kpi">
            <div>
                <div class="fhs-kpi-head">
                    <span class="fhs-dot" style="background: var(--fhs-amber);"></span>
                    <span class="fhs-kpi-label">Kewajiban Setor BPJS</span>
                </div>
                <div class="fhs-kpi-val" style="color: var(--fhs-amber);">{{ $fmt($s['total_bpjs_setor']) }}</div>
            </div>
            <div class="fhs-kpi-rows">
                <div class="fhs-kpi-row"><span>Potongan Karyawan (2%)</span><strong>{{ $fmt($s['total_bpjs_karyawan']) }}</strong></div>
                <div class="fhs-kpi-row"><span>Kontribusi PT (3,7%)</span><strong>{{ $fmt($s['total_bpjs_perusahaan']) }}</strong></div>
                <div class="fhs-kpi-row">
                    <span>Sudah Disetor (GL)</span>
                    <span class="{{ $s['gl_bpjs_remitted'] >= $s['total_bpjs_setor'] && $s['total_bpjs_setor'] > 0 ? 'fhs-t-green' : 'fhs-t-rose' }}">{{ $fmt($s['gl_bpjs_remitted']) }}</span>
                </div>
                <div class="fhs-kpi-row"><span>Saldo BPJS Terutang</span><strong>{{ $fmt($s['gl_saldo_hutang_bpjs']) }}</strong></div>
            </div>
        </div>

        <div class="fhs-kpi">
            <div>
                <div class="fhs-kpi-head">
                    <span class="fhs-dot" style="background: var(--fhs-violet);"></span>
                    <span class="fhs-kpi-label">Piutang Karyawan / Kasbon</span>
                </div>
                <div class="fhs-kpi-val" style="color: var(--fhs-violet);">{{ $fmt($s['total_sisa_pinjaman_hrd']) }}</div>
            </div>
            <div class="fhs-kpi-rows">
                <div class="fhs-kpi-row"><span>Potongan {{ $s['periode'] }}</span><span class="fhs-t-amber">{{ $fmt($s['total_potongan_kasbon']) }}</span></div>
                <div class="fhs-kpi-row"><span>Sisa Pinjaman (HRD)</span><strong>{{ $fmt($s['total_sisa_pinjaman_hrd']) }}</strong></div>
                <div class="fhs-kpi-row"><span>Saldo Piutang (GL)</span><strong>{{ $fmt($s['gl_saldo_piutang_karyawan']) }}</strong></div>
                <div class="fhs-kpi-row">
                    <span>Selisih HRD vs GL</span>
                    <span class="{{ abs($s['kasbon_variance']) < 1 ? 'fhs-t-green' : 'fhs-t-rose' }}">{{ $fmt($s['kasbon_variance']) }}</span>
                </div>
            </div>
        </div>
    </div>

    {{-- Row 2: Rekonsiliasi NPB & Alokasi COA Cost Center --}}
    <div class="fhs-two-col">
        <div class="fhs-card">
            <div class="fhs-card-head">
                <div>
                    <div class="fhs-card-title">Rekonsiliasi NPB ↔ Payroll HRD</div>
                    <div class="fhs-card-sub">Anggaran NPB vs kebutuhan aktual {{ $s['periode_label'] }}</div>
                </div>
                @if($s['npb'])
                    <a href="{{ url('/admin/npb-requests/' . $s['npb']['id'] . '/edit') }}" class="fhs-badge fhs-b-blue">
                        {{ $s['npb']['nomor_pengajuan'] }} · {{ $s['npb']['status'] }}
                    </a>
                @else
                    <span class="fhs-badge fhs-b-amber">Belum Ada NPB</span>
                @endif
            </div>
            <div class="fhs-table-wrap">
                <table class="fhs-table">
                    <thead>
                        <tr>
                            <th>Pos Biaya</th>
                            <th class="fhs-right">Anggaran NPB</th>
                            <th class="fhs-right">Aktual HRD</th>
                            <th class="fhs-right">Selisih</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            $vg = ($s['npb']['budget_gaji'] ?? 0) - $s['total_thp'];
                            $vb = ($s['npb']['budget_bpjs'] ?? 0) - $s['total_bpjs_setor'];
                            $vbor = ($s['npb']['budget_borongan'] ?? 0) - $s['total_borongan'];
                        @endphp
                        <tr>
                            <td>
                                <div style="font-weight: 600;">Gaji Karyawan (THP)</div>
                                <div class="fhs-sub">Gaji Pokok: {{ $fmt($s['total_gaji_pokok']) }}</div>
                            </td>
                            <td class="fhs-right">{{ $fmt($s['npb']['budget_gaji'] ?? 0) }}</td>
                            <td class="fhs-right fhs-t-green">{{ $fmt($s['total_thp']) }}</td>
                            <td class="fhs-right {{ $vg >= 0 ? 'fhs-t-green' : 'fhs-t-rose' }}">{{ $vg >= 0 ? '+' : '-' }}{{ $fmt(abs($vg)) }}</td>
                        </tr>
                        <tr>
                            <td>
                                <div style="font-weight: 600;">BPJS Ketenagakerjaan</div>
                                <div class="fhs-sub">Karyawan 2% + PT 3,7%</div>
                            </td>
                            <td class="fhs-right">{{ $fmt($s['npb']['budget_bpjs'] ?? 0) }}</td>
                            <td class="fhs-right fhs-t-amber">{{ $fmt($s['total_bpjs_setor']) }}</td>
                            <td class="fhs-right {{ $vb >= 0 ? 'fhs-t-green' : 'fhs-t-rose' }}">{{ $vb >= 0 ? '+' : '-' }}{{ $fmt(abs($vb)) }}</td>
                        </tr>
                        <tr>
                            <td style="font-weight: 600;">Payroll Borongan / Part-Time</td>
                            <td class="fhs-right">{{ $fmt($s['npb']['budget_borongan'] ?? 0) }}</td>
                            <td class="fhs-right" style="font-weight: 600;">{{ $fmt($s['total_borongan']) }}</td>
                            <td class="fhs-right {{ $vbor >= 0 ? 'fhs-t-green' : 'fhs-t-rose' }}">{{ $vbor >= 0 ? '+' : '-' }}{{ $fmt(abs($vbor)) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="fhs-card">
            <div class="fhs-card-head">
                <div>
                    <div class="fhs-card-title">Alokasi Beban per COA Cost Center</div>
                    <div class="fhs-card-sub">Pemisahan otomatis HPP Produksi vs Penjualan vs Admin/Umum</div>
                </div>
            </div>
            <div class="fhs-table-wrap">
                <table class="fhs-table">
                    <thead>
                        <tr>
                            <th>Akun COA</th>
                            <th>Kelompok Laba Rugi</th>
                            <th class="fhs-center">Org</th>
                            <th class="fhs-right">Beban Diakui</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($s['cost_centers'] as $cc)
                            <tr>
                                <td><span class="fhs-t-blue">{{ $cc['kode_akun'] }}</span> · {{ $cc['nama_akun'] }}</td>
                                <td class="fhs-t-muted">{{ $cc['kelompok'] }}</td>
                                <td class="fhs-center" style="font-weight: 600;">{{ $cc['headcount'] }}</td>
                                <td class="fhs-right" style="font-weight: 600;">{{ $fmt($cc['beban_gaji']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="fhs-empty">Belum ada data payroll pada periode ini.</td></tr>
                        @endforelse
                        @if($s['total_bpjs_perusahaan'] > 0)
                            <tr>
                                <td><span class="fhs-t-amber">BPJS PT</span> · Kontribusi BPJS Ketenagakerjaan</td>
                                <td class="fhs-t-muted">Beban BPJS Perusahaan (3,7%)</td>
                                <td class="fhs-center fhs-t-muted">—</td>
                                <td class="fhs-right fhs-t-amber">{{ $fmt($s['total_bpjs_perusahaan']) }}</td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Row 3: Rincian Slip Gaji & Status Posting Buku Besar --}}
    <div class="fhs-card">
        <div class="fhs-card-head">
            <div>
                <div class="fhs-card-title">Rincian Slip Gaji &amp; Status Posting GL · {{ $s['periode'] }}</div>
                <div class="fhs-card-sub">Jurnal Multi-Line PSAK: Debit Beban Gaji + BPJS PT vs Kredit Bank (THP) + Kasbon + BPJS Terutang</div>
            </div>
        </div>
        <div class="fhs-table-wrap">
            <table class="fhs-table">
                <thead>
                    <tr>
                        <th>Kode Slip</th>
                        <th>Karyawan</th>
                        <th>COA Cost Center</th>
                        <th class="fhs-right">Gaji Pokok</th>
                        <th class="fhs-right">Kasbon</th>
                        <th class="fhs-right">BPJS (2% / 3,7%)</th>
                        <th class="fhs-right">Take Home Pay</th>
                        <th class="fhs-center">Status</th>
                        <th class="fhs-center">Buku Besar</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($s['slip_rows'] as $row)
                        <tr>
                            <td>
                                <a href="{{ url('/admin/gajis/' . $row['id'] . '/edit') }}" class="fhs-t-blue" style="text-decoration: none;">
                                    {{ $row['kode_slip'] }}
                                </a>
                            </td>
                            <td>
                                <div style="font-weight: 600;">{{ $row['nama'] }}</div>
                                <div class="fhs-sub">{{ $row['nip'] }} · {{ $row['jabatan'] }} · {{ $row['departemen'] }}</div>
                            </td>
                            <td class="fhs-t-muted">{{ $row['coa_label'] }}</td>
                            <td class="fhs-right">{{ $fmt($row['gaji_pokok']) }}</td>
                            <td class="fhs-right {{ $row['potongan_kasbon'] > 0 ? 'fhs-t-amber' : 'fhs-t-muted' }}">
                                {{ $row['potongan_kasbon'] > 0 ? $fmt($row['potongan_kasbon']) : '—' }}
                            </td>
                            <td class="fhs-right">
                                <div>{{ $fmt($row['potongan_bpjs']) }}</div>
                                <div class="fhs-sub">PT: {{ $fmt($row['bpjs_perusahaan']) }}</div>
                            </td>
                            <td class="fhs-right fhs-t-green">{{ $fmt($row['gaji_bersih']) }}</td>
                            <td class="fhs-center">
                                <span class="fhs-badge {{ $row['status'] === 'Paid' ? 'fhs-b-green' : ($row['status'] === 'Approved' ? 'fhs-b-blue' : 'fhs-b-amber') }}">
                                    {{ $row['status'] }}
                                </span>
                            </td>
                            <td class="fhs-center">
                                @if($row['is_gl_posted'])
                                    <span class="fhs-badge fhs-b-green">✓ Posted</span>
                                @else
                                    <span class="fhs-badge fhs-b-gray">Belum Posting</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="fhs-empty">Belum ada slip gaji untuk periode {{ $s['periode'] }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Row 4: Monitoring Kasbon / Piutang Karyawan Aktif --}}
    @if(! empty($s['active_loans']))
        <div class="fhs-card">
            <div class="fhs-card-head">
                <div>
                    <div class="fhs-card-title">Monitoring Kasbon / Piutang Karyawan Aktif</div>
                    <div class="fhs-card-sub">Daftar pinjaman karyawan belum lunas atau menunggu pencairan Finance</div>
                </div>
                <a href="{{ url('/admin/peng-pinjamen') }}" class="fhs-nav-link is-accent">Kelola Pinjaman &rarr;</a>
            </div>
            <div class="fhs-table-wrap">
                <table class="fhs-table">
                    <thead>
                        <tr>
                            <th>No. Bukti</th>
                            <th>Karyawan</th>
                            <th class="fhs-right">Nilai Pinjaman</th>
                            <th class="fhs-right">Cicilan / Bln</th>
                            <th class="fhs-right">Terbayar</th>
                            <th class="fhs-right">Sisa Piutang</th>
                            <th class="fhs-center">Pencairan</th>
                            <th class="fhs-center">GL</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($s['active_loans'] as $loan)
                            <tr>
                                <td style="font-weight: 600;">{{ $loan['nomor_bukti'] }}</td>
                                <td>
                                    <span style="font-weight: 600;">{{ $loan['karyawan'] }}</span>
                                    <span class="fhs-t-muted"> ({{ $loan['nip'] }})</span>
                                </td>
                                <td class="fhs-right">{{ $fmt($loan['nilai_pinjaman']) }}</td>
                                <td class="fhs-right">{{ $fmt($loan['cicilan']) }}</td>
                                <td class="fhs-right fhs-t-green">{{ $fmt($loan['terbayar']) }}</td>
                                <td class="fhs-right fhs-t-rose">{{ $fmt($loan['sisa']) }}</td>
                                <td class="fhs-center">
                                    <span class="fhs-badge {{ $loan['is_disbursed'] ? 'fhs-b-green' : 'fhs-b-amber' }}">
                                        {{ $loan['is_disbursed'] ? 'Sudah Cair' : 'Belum Cair' }}
                                    </span>
                                </td>
                                <td class="fhs-center">
                                    <span class="fhs-badge {{ $loan['is_gl_posted'] ? 'fhs-b-green' : 'fhs-b-gray' }}">
                                        {{ $loan['is_gl_posted'] ? '✓ Posted' : 'Non-GL' }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
</x-filament-panels::page>
