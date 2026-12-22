<x-filament-panels::page>
@php
    $d = $this->dashboardData;
    $att = $d['attendance'];
    $attSum = $att['summary'];
    $bulanNama = [1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'];
    $maxAttVal = max(
        1,
        (int) $attSum['hadir'],
        (int) $attSum['telat'],
        (int) ($attSum['izin'] + $attSum['sakit'] + $attSum['cuti']),
        (int) ($attSum['alpha'] + ($attSum['scorsing'] ?? 0)),
        (int) ceil((float) $attSum['lembur'])
    );
    $expiredCount = collect($d['contract_alerts'])->where('is_expired', true)->count();
    $soonCount = collect($d['contract_alerts'])->where('is_soon', true)->count();
@endphp

<style>
    .hrd-page {
        --hrd-surface: #ffffff;
        --hrd-surface-subtle: #f8fafc;
        --hrd-border: #e5e7eb;
        --hrd-border-subtle: #f1f5f9;
        --hrd-text: #0f172a;
        --hrd-text-secondary: #475569;
        --hrd-text-muted: #64748b;
        --hrd-hover: #f8fafc;
        --hrd-track: #e2e8f0;
        --hrd-chip-bg: #f8fafc;
        --hrd-chip-border: #e2e8f0;
        --hrd-link: #2563eb;
        --hrd-blue: #2563eb;
        --hrd-amber: #d97706;
        --hrd-emerald: #059669;
        --hrd-rose: #e11d48;
        --hrd-violet: #7c3aed;
        --hrd-pill-red-bg: #fef2f2;
        --hrd-pill-red-fg: #b91c1c;
        --hrd-pill-amber-bg: #fffbeb;
        --hrd-pill-amber-fg: #b45309;
        --hrd-pill-green-bg: #ecfdf5;
        --hrd-pill-green-fg: #047857;
        --hrd-pill-blue-bg: #eff6ff;
        --hrd-pill-blue-fg: #1d4ed8;
        --hrd-pill-gray-bg: #f1f5f9;
        --hrd-pill-gray-fg: #475569;

        display: flex;
        flex-direction: column;
        gap: 20px;
        color: var(--hrd-text);
    }

    .dark .hrd-page {
        --hrd-surface: #18181b;
        --hrd-surface-subtle: rgba(255, 255, 255, 0.025);
        --hrd-border: rgba(255, 255, 255, 0.09);
        --hrd-border-subtle: rgba(255, 255, 255, 0.06);
        --hrd-text: #f8fafc;
        --hrd-text-secondary: #cbd5e1;
        --hrd-text-muted: #94a3b8;
        --hrd-hover: rgba(255, 255, 255, 0.03);
        --hrd-track: rgba(255, 255, 255, 0.08);
        --hrd-chip-bg: rgba(255, 255, 255, 0.035);
        --hrd-chip-border: rgba(255, 255, 255, 0.08);
        --hrd-link: #60a5fa;
        --hrd-blue: #60a5fa;
        --hrd-amber: #fbbf24;
        --hrd-emerald: #34d399;
        --hrd-rose: #fb7185;
        --hrd-violet: #a78bfa;
        --hrd-pill-red-bg: rgba(244, 63, 94, 0.14);
        --hrd-pill-red-fg: #fda4af;
        --hrd-pill-amber-bg: rgba(245, 158, 11, 0.14);
        --hrd-pill-amber-fg: #fcd34d;
        --hrd-pill-green-bg: rgba(16, 185, 129, 0.14);
        --hrd-pill-green-fg: #6ee7b7;
        --hrd-pill-blue-bg: rgba(59, 130, 246, 0.14);
        --hrd-pill-blue-fg: #93c5fd;
        --hrd-pill-gray-bg: rgba(255, 255, 255, 0.07);
        --hrd-pill-gray-fg: #cbd5e1;
    }

    /* Top Control Bar */
    .hrd-bar {
        background: var(--hrd-surface);
        border: 1px solid var(--hrd-border);
        border-radius: 12px;
        padding: 12px 16px;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }

    .hrd-bar-left {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
    }

    .hrd-bar-label {
        font-size: 12px;
        font-weight: 500;
        color: var(--hrd-text-muted);
    }

    .hrd-cutoff-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 10px;
        border-radius: 8px;
        background: var(--hrd-chip-bg);
        border: 1px solid var(--hrd-chip-border);
        font-size: 12px;
        color: var(--hrd-text-secondary);
        font-variant-numeric: tabular-nums;
    }

    .hrd-select {
        appearance: none !important;
        -webkit-appearance: none !important;
        -moz-appearance: none !important;
        background-color: var(--hrd-surface-subtle) !important;
        background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%2394a3b8' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.75' d='M6 8l4 4 4-4'/%3e%3c/svg%3e") !important;
        background-position: right 0.55rem center !important;
        background-repeat: no-repeat !important;
        background-size: 1.05em 1.05em !important;
        border: 1px solid var(--hrd-border);
        color: var(--hrd-text);
        border-radius: 8px;
        padding: 6px 30px 6px 11px !important;
        font-size: 12.5px;
        font-weight: 500;
        line-height: 1.3;
        cursor: pointer;
        transition: border-color 0.15s ease;
    }

    .hrd-select:hover,
    .hrd-select:focus {
        border-color: var(--hrd-blue);
        outline: none;
    }

    .hrd-quick-nav {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 4px;
    }

    .hrd-nav-link {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 11px;
        border-radius: 8px;
        font-size: 12.5px;
        font-weight: 500;
        color: var(--hrd-text-secondary);
        text-decoration: none;
        transition: background-color 0.15s ease, color 0.15s ease;
    }

    .hrd-nav-link:hover {
        background: var(--hrd-hover);
        color: var(--hrd-text);
    }

    .hrd-nav-count {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 18px;
        height: 18px;
        padding: 0 5px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        background: var(--hrd-pill-gray-bg);
        color: var(--hrd-pill-gray-fg);
    }

    .hrd-nav-count.has-pending {
        background: var(--hrd-pill-amber-bg);
        color: var(--hrd-pill-amber-fg);
    }

    /* 4 Executive KPI Cards */
    .hrd-kpi-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 16px;
    }

    @media (max-width: 1100px) {
        .hrd-kpi-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 640px) {
        .hrd-kpi-grid {
            grid-template-columns: 1fr;
        }
    }

    .hrd-kpi-card {
        background: var(--hrd-surface);
        border: 1px solid var(--hrd-border);
        border-radius: 12px;
        padding: 18px 20px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        transition: border-color 0.18s ease, box-shadow 0.18s ease;
    }

    .hrd-kpi-card:hover {
        border-color: rgba(148, 163, 184, 0.35);
        box-shadow: 0 4px 12px -4px rgba(15, 23, 42, 0.06);
    }

    .hrd-kpi-head {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .hrd-dot {
        width: 7px;
        height: 7px;
        border-radius: 999px;
        flex-shrink: 0;
    }

    .hrd-dot-blue { background: var(--hrd-blue); }
    .hrd-dot-amber { background: var(--hrd-amber); }
    .hrd-dot-emerald { background: var(--hrd-emerald); }
    .hrd-dot-rose { background: var(--hrd-rose); }
    .hrd-dot-violet { background: var(--hrd-violet); }

    .hrd-kpi-label {
        font-size: 12px;
        font-weight: 500;
        color: var(--hrd-text-muted);
    }

    .hrd-kpi-value {
        margin-top: 10px;
        display: flex;
        align-items: baseline;
        gap: 6px;
        font-size: 26px;
        font-weight: 700;
        letter-spacing: -0.025em;
        line-height: 1.15;
        font-variant-numeric: tabular-nums;
        color: var(--hrd-text);
    }

    .hrd-kpi-value.is-amber { color: var(--hrd-amber); }
    .hrd-kpi-value.is-rose { color: var(--hrd-rose); }
    .hrd-kpi-value.is-emerald { color: var(--hrd-emerald); }
    .hrd-kpi-value.is-violet { color: var(--hrd-violet); }

    .hrd-kpi-unit {
        font-size: 13px;
        font-weight: 500;
        color: var(--hrd-text-muted);
        letter-spacing: 0;
    }

    .hrd-kpi-foot {
        margin-top: 12px;
        padding-top: 10px;
        border-top: 1px solid var(--hrd-border-subtle);
        font-size: 12px;
        color: var(--hrd-text-muted);
        display: flex;
        flex-direction: column;
        gap: 4px;
        font-variant-numeric: tabular-nums;
    }

    .hrd-kpi-foot strong {
        color: var(--hrd-text-secondary);
        font-weight: 600;
    }

    .hrd-inline-link {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        margin-top: 2px;
        font-size: 12px;
        font-weight: 500;
        color: var(--hrd-link);
        text-decoration: none;
    }

    .hrd-inline-link:hover {
        text-decoration: underline;
    }

    /* Two-Column Grid & Cards */
    .hrd-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 16px;
    }

    @media (max-width: 1024px) {
        .hrd-grid-2 {
            grid-template-columns: 1fr;
        }
    }

    .hrd-card {
        background: var(--hrd-surface);
        border: 1px solid var(--hrd-border);
        border-radius: 12px;
        overflow: hidden;
        display: flex;
        flex-direction: column;
    }

    .hrd-card-head {
        padding: 15px 20px;
        border-bottom: 1px solid var(--hrd-border-subtle);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }

    .hrd-card-title {
        font-size: 14px;
        font-weight: 600;
        color: var(--hrd-text);
        line-height: 1.3;
    }

    .hrd-card-sub {
        margin-top: 2px;
        font-size: 12px;
        color: var(--hrd-text-muted);
    }

    .hrd-ghost-btn {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 5px 10px;
        border-radius: 7px;
        font-size: 12px;
        font-weight: 500;
        color: var(--hrd-text-secondary);
        text-decoration: none;
        white-space: nowrap;
        transition: background-color 0.15s ease, color 0.15s ease;
    }

    .hrd-ghost-btn:hover {
        background: var(--hrd-hover);
        color: var(--hrd-text);
    }

    .hrd-card-body {
        padding: 18px 20px;
    }

    /* Minimalist Progress Bars */
    .hrd-bar-list {
        display: flex;
        flex-direction: column;
        gap: 14px;
    }

    .hrd-bar-item {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    .hrd-bar-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        font-size: 12.5px;
    }

    .hrd-bar-name {
        font-weight: 500;
        color: var(--hrd-text-secondary);
    }

    .hrd-bar-val {
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        color: var(--hrd-text);
    }

    .hrd-bar-track {
        height: 6px;
        background: var(--hrd-track);
        border-radius: 999px;
        overflow: hidden;
    }

    .hrd-bar-fill {
        height: 100%;
        border-radius: 999px;
        transition: width 0.25s ease;
    }

    /* Dark-mode-safe Shift Grid */
    .hrd-shift-grid {
        margin-top: 18px;
        padding-top: 16px;
        border-top: 1px solid var(--hrd-border-subtle);
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px;
    }

    @media (max-width: 640px) {
        .hrd-shift-grid {
            grid-template-columns: 1fr;
        }
    }

    .hrd-shift-chip {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 9px 12px;
        border-radius: 9px;
        background: var(--hrd-chip-bg);
        border: 1px solid var(--hrd-chip-border);
    }

    .hrd-shift-name {
        font-size: 12px;
        font-weight: 600;
        color: var(--hrd-text);
        line-height: 1.25;
    }

    .hrd-shift-time {
        margin-top: 2px;
        font-size: 11px;
        color: var(--hrd-text-muted);
        font-variant-numeric: tabular-nums;
    }

    .hrd-shift-count {
        font-size: 12px;
        font-weight: 600;
        color: var(--hrd-blue);
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }

    /* Clean Tables */
    .hrd-table-wrap {
        width: 100%;
        overflow-x: auto;
    }

    table.hrd-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 12.5px;
        font-variant-numeric: tabular-nums;
    }

    table.hrd-table thead th {
        background: var(--hrd-surface-subtle);
        color: var(--hrd-text-muted);
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding: 10px 18px;
        border-bottom: 1px solid var(--hrd-border-subtle);
        text-align: left;
        white-space: nowrap;
    }

    table.hrd-table tbody td {
        padding: 12px 18px;
        border-bottom: 1px solid var(--hrd-border-subtle);
        vertical-align: middle;
        color: var(--hrd-text);
    }

    table.hrd-table tbody tr:last-child td {
        border-bottom: none;
    }

    table.hrd-table tbody tr:hover td {
        background: var(--hrd-hover);
    }

    .hrd-emp-name {
        font-weight: 600;
        color: var(--hrd-text);
        text-decoration: none;
    }

    a.hrd-emp-name:hover {
        color: var(--hrd-link);
    }

    .hrd-emp-sub {
        margin-top: 2px;
        font-size: 11.5px;
        color: var(--hrd-text-muted);
    }

    .hrd-pill {
        display: inline-flex;
        align-items: center;
        padding: 2px 9px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 600;
        margin-right: 4px;
        margin-bottom: 2px;
        white-space: nowrap;
    }

    .hrd-p-red { background: var(--hrd-pill-red-bg); color: var(--hrd-pill-red-fg); }
    .hrd-p-amber { background: var(--hrd-pill-amber-bg); color: var(--hrd-pill-amber-fg); }
    .hrd-p-green { background: var(--hrd-pill-green-bg); color: var(--hrd-pill-green-fg); }
    .hrd-p-blue { background: var(--hrd-pill-blue-bg); color: var(--hrd-pill-blue-fg); }

    .hrd-empty {
        padding: 28px 18px;
        text-align: center;
        font-size: 12.5px;
        color: var(--hrd-text-muted);
    }

    .hrd-empty-ok {
        color: var(--hrd-emerald);
        font-weight: 500;
    }

    .hrd-table-wrap {
        max-width: 100%;
        -webkit-overflow-scrolling: touch;
    }

    @media (max-width: 1024px) {
        .hrd-kpi-value { font-size: 21px; }
    }

    @media (max-width: 640px) {
        .hrd-bar { padding: 10px 12px; }
        .hrd-bar-left { width: 100%; }
        .hrd-select { flex: 1 1 120px; min-width: 0 !important; font-size: 12px; }
        .hrd-nav { width: 100%; }
        .hrd-card-head { padding: 12px 14px; flex-wrap: wrap; }
        .hrd-card-title { font-size: 13px; }
        .hrd-card-body { padding: 14px; }
        .hrd-kpi-card { padding: 14px; }
        .hrd-kpi-value { font-size: 18px; }
        .hrd-kpi-unit { font-size: 11.5px; }
        table.hrd-table { font-size: 11.5px; }
        table.hrd-table thead th,
        table.hrd-table tbody td { padding: 10px 12px; }
    }
</style>

<div class="hrd-page">
    {{-- Compact Period & Quick Navigation Bar --}}
    <div class="hrd-bar">
        <div class="hrd-bar-left">
            <span class="hrd-bar-label">Periode</span>
            <select wire:model.live="bulan" class="hrd-select" style="min-width: 126px;">
                @foreach($bulanNama as $num => $nm)
                    <option value="{{ $num }}">{{ $nm }}</option>
                @endforeach
            </select>
            <select wire:model.live="tahun" class="hrd-select" style="min-width: 88px;">
                @foreach(range(now()->year - 1, now()->year + 1) as $yr)
                    <option value="{{ $yr }}">{{ $yr }}</option>
                @endforeach
            </select>
            <span class="hrd-cutoff-pill">
                Cut-off {{ $att['cutoff_label'] ?? $att['periode_label'] }} · {{ $att['hari_kerja'] }} hari kerja
            </span>
        </div>

        <nav class="hrd-quick-nav" aria-label="Navigasi cepat HRD">
            <a href="{{ url('/admin/rekap-absensi-bulanan?tahun=' . $this->tahun . '&bulan=' . $this->bulan) }}" class="hrd-nav-link">Rekap Absensi</a>
            <a href="{{ url('/admin/rekap-cuti-tahunan?tahun=' . $this->tahun . '&bulan=' . $this->bulan . '&mode_periode=bulan') }}" class="hrd-nav-link">Rekap Cuti</a>
            <a href="{{ url('/admin/pemb-pinjamen/rekap?tahun=' . $this->tahun . '&bulan=' . $this->bulan . '&mode_periode=bulan') }}" class="hrd-nav-link">Rekap Pinjaman</a>
            <a href="{{ url('/admin/hr-shifts') }}" class="hrd-nav-link">Master Shift</a>
            <a href="{{ url('/admin/hrd-approval-page') }}" class="hrd-nav-link">
                <span>Approval HRD</span>
                <span class="hrd-nav-count {{ $d['pending']['total'] > 0 ? 'has-pending' : '' }}">{{ $d['pending']['total'] }}</span>
            </a>
        </nav>
    </div>

    {{-- 4 Executive KPI Cards --}}
    <div class="hrd-kpi-grid">
        <div class="hrd-kpi-card">
            <div>
                <div class="hrd-kpi-head">
                    <span class="hrd-dot hrd-dot-blue"></span>
                    <span class="hrd-kpi-label">Karyawan Aktif</span>
                </div>
                <div class="hrd-kpi-value">
                    {{ $d['total_aktif'] }}
                    <span class="hrd-kpi-unit">orang</span>
                </div>
            </div>
            <div class="hrd-kpi-foot">
                <div>Bulanan <strong>{{ $d['by_skema']['Bulanan'] }}</strong> · Harian <strong>{{ $d['by_skema']['Harian'] }}</strong> · Borongan <strong>{{ $d['by_skema']['Borongan'] }}</strong></div>
                <div>Freelance <strong>{{ $d['by_skema']['Freelance'] }}</strong> · Nonaktif <strong>{{ $d['total_nonaktif'] }}</strong></div>
            </div>
        </div>

        <div class="hrd-kpi-card">
            <div>
                <div class="hrd-kpi-head">
                    <span class="hrd-dot hrd-dot-amber"></span>
                    <span class="hrd-kpi-label">Pending Approval</span>
                </div>
                <div class="hrd-kpi-value {{ $d['pending']['total'] > 0 ? 'is-amber' : '' }}">
                    {{ $d['pending']['total'] }}
                    <span class="hrd-kpi-unit">menunggu</span>
                </div>
            </div>
            <div class="hrd-kpi-foot">
                <div>Cuti <strong>{{ $d['pending']['cuti'] }}</strong> · Izin <strong>{{ $d['pending']['izin'] }}</strong> · Lembur <strong>{{ $d['pending']['lembur'] }}</strong> · Pinjaman <strong>{{ $d['pending']['pinjaman'] }}</strong></div>
                <a href="{{ url('/admin/hrd-approval-page') }}" class="hrd-inline-link">Proses approval &rarr;</a>
            </div>
        </div>

        <div class="hrd-kpi-card">
            <div>
                <div class="hrd-kpi-head">
                    <span class="hrd-dot {{ $expiredCount > 0 ? 'hrd-dot-rose' : 'hrd-dot-emerald' }}"></span>
                    <span class="hrd-kpi-label">Monitoring Kontrak ({{ $this->kontrakFilterHari > 0 ? '≤ ' . $this->kontrakFilterHari . ' hr' : 'Semua' }})</span>
                </div>
                <div class="hrd-kpi-value {{ $expiredCount > 0 ? 'is-rose' : 'is-emerald' }}">
                    {{ count($d['contract_alerts']) }}
                    <span class="hrd-kpi-unit">karyawan</span>
                </div>
            </div>
            <div class="hrd-kpi-foot">
                <div>Expired <strong>{{ $expiredCount }}</strong> · Mendekati <strong>{{ $soonCount }}</strong> · SP/Scorsing <strong>{{ count($d['active_disiplins']) }}</strong></div>
                <a href="{{ url('/admin/karyawans') }}" class="hrd-inline-link">Kelola masa kontrak &rarr;</a>
            </div>
        </div>

        <div class="hrd-kpi-card">
            <div>
                <div class="hrd-kpi-head">
                    <span class="hrd-dot {{ count($d['incomplete_profiles']) > 0 ? 'hrd-dot-violet' : 'hrd-dot-emerald' }}"></span>
                    <span class="hrd-kpi-label">Profil Belum Lengkap</span>
                </div>
                <div class="hrd-kpi-value {{ count($d['incomplete_profiles']) > 0 ? 'is-violet' : 'is-emerald' }}">
                    {{ count($d['incomplete_profiles']) }}
                    <span class="hrd-kpi-unit">karyawan</span>
                </div>
            </div>
            <div class="hrd-kpi-foot">
                <div>PIN Fingerprint, Rekening, BPJS &amp; NIK</div>
                <a href="{{ url('/admin/karyawans') }}" class="hrd-inline-link">Lengkapi via data karyawan &rarr;</a>
            </div>
        </div>
    </div>

    {{-- Row 2: Kehadiran & Distribusi Departemen/Shift --}}
    <div class="hrd-grid-2">
        <div class="hrd-card">
            <div class="hrd-card-head">
                <div>
                    <div class="hrd-card-title">Kehadiran &amp; Lembur · {{ $att['periode_label'] }}</div>
                    <div class="hrd-card-sub">Periode cut-off {{ $att['cutoff_label'] ?? '-' }}</div>
                </div>
                <a href="{{ url('/admin/rekap-absensi-bulanan?tahun=' . $this->tahun . '&bulan=' . $this->bulan) }}" class="hrd-ghost-btn">Detail &rarr;</a>
            </div>
            <div class="hrd-card-body">
                @php
                    $bars = [
                        ['label' => 'Total Hadir (Hari-Orang)', 'val' => (int) $attSum['hadir'], 'unit' => 'hr', 'color' => 'var(--hrd-emerald)'],
                        ['label' => 'Keterlambatan', 'val' => (int) $attSum['telat'], 'unit' => 'kali', 'color' => 'var(--hrd-amber)'],
                        ['label' => 'Izin / Sakit / Cuti', 'val' => (int) ($attSum['izin'] + $attSum['sakit'] + $attSum['cuti']), 'unit' => 'hr', 'color' => 'var(--hrd-blue)'],
                        ['label' => 'Alpha & Scorsing', 'val' => (int) ($attSum['alpha'] + ($attSum['scorsing'] ?? 0)), 'unit' => 'hr', 'color' => 'var(--hrd-rose)'],
                        ['label' => 'Total Jam Lembur', 'val' => (float) $attSum['lembur'], 'unit' => 'jam', 'color' => 'var(--hrd-violet)'],
                    ];
                @endphp
                <div class="hrd-bar-list">
                    @foreach($bars as $b)
                        <div class="hrd-bar-item">
                            <div class="hrd-bar-top">
                                <span class="hrd-bar-name">{{ $b['label'] }}</span>
                                <span class="hrd-bar-val" style="color: {{ $b['val'] > 0 ? $b['color'] : 'var(--hrd-text-muted)' }};">
                                    {{ $b['val'] }} {{ $b['unit'] }}
                                </span>
                            </div>
                            <div class="hrd-bar-track">
                                <div class="hrd-bar-fill" style="width: {{ min(100, round(($b['val'] / $maxAttVal) * 100)) }}%; background: {{ $b['color'] }};"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="hrd-card">
            <div class="hrd-card-head">
                <div>
                    <div class="hrd-card-title">Distribusi Departemen &amp; Shift</div>
                    <div class="hrd-card-sub">Komposisi karyawan aktif per unit dan jadwal kerja</div>
                </div>
                <a href="{{ url('/admin/hr-shifts') }}" class="hrd-ghost-btn">Atur Shift &rarr;</a>
            </div>
            <div class="hrd-card-body">
                <div class="hrd-bar-list">
                    @foreach($d['by_dept'] as $dept)
                        <div class="hrd-bar-item">
                            <div class="hrd-bar-top">
                                <span class="hrd-bar-name">{{ $dept['nama'] }}</span>
                                <span class="hrd-bar-val">{{ $dept['count'] }} org <span style="color: var(--hrd-text-muted); font-weight: 500;">({{ $dept['pct'] }}%)</span></span>
                            </div>
                            <div class="hrd-bar-track">
                                <div class="hrd-bar-fill" style="width: {{ $dept['pct'] }}%; background: var(--hrd-blue);"></div>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if(! empty($d['by_shift']))
                    <div class="hrd-shift-grid">
                        @foreach($d['by_shift'] as $sh)
                            <div class="hrd-shift-chip">
                                <div>
                                    <div class="hrd-shift-name">{{ $sh['nama'] }}</div>
                                    <div class="hrd-shift-time">{{ $sh['jam'] }}</div>
                                </div>
                                <span class="hrd-shift-count">{{ $sh['count'] }} org</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Row 3: Monitoring Kontrak & Kelengkapan Data --}}
    <div class="hrd-grid-2">
        <div class="hrd-card">
            <div class="hrd-card-head">
                <div>
                    <div class="hrd-card-title">Monitoring Masa Kontrak</div>
                    <div class="hrd-card-sub">Pantau karyawan yang mendekati akhir kontrak</div>
                </div>
                <select wire:model.live="kontrakFilterHari" class="hrd-select" style="min-width: 140px; font-size: 12px;">
                    <option value="0">Semua Kontrak</option>
                    <option value="7">Habis ≤ 7 Hari</option>
                    <option value="14">Habis ≤ 14 Hari</option>
                    <option value="30">Habis ≤ 30 Hari</option>
                    <option value="90">Habis ≤ 3 Bulan</option>
                    <option value="365">Habis ≤ 1 Tahun</option>
                </select>
            </div>
            <div class="hrd-table-wrap">
                <table class="hrd-table">
                    <thead>
                        <tr>
                            <th>Karyawan</th>
                            <th>Kontrak</th>
                            <th>Berakhir</th>
                            <th style="text-align: right;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($d['contract_alerts'] as $ca)
                            <tr>
                                <td>
                                    <a href="{{ url('/admin/karyawans/' . $ca['id'] . '/edit') }}" class="hrd-emp-name">{{ $ca['nama'] }}</a>
                                    <div class="hrd-emp-sub">{{ $ca['nip'] }} · {{ $ca['departemen'] }}</div>
                                </td>
                                <td><span class="hrd-pill hrd-p-blue">{{ $ca['masa_kontrak'] }}</span></td>
                                <td style="font-weight: 500;">{{ $ca['tanggal'] }}</td>
                                <td style="text-align: right;">
                                    <span class="hrd-pill {{ $ca['is_expired'] ? 'hrd-p-red' : ($ca['is_soon'] ? 'hrd-p-amber' : 'hrd-p-green') }}">
                                        {{ $ca['is_expired'] ? 'Expired' : $ca['sisa_hari'] . ' hari lagi' }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="hrd-empty">
                                    <span class="hrd-empty-ok">✓ Tidak ada kontrak yang mendekati batas akhir pada filter ini.</span>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="hrd-card">
            <div class="hrd-card-head">
                <div>
                    <div class="hrd-card-title">Kelengkapan Data Karyawan</div>
                    <div class="hrd-card-sub">PIN Fingerprint, Rekening Bank, No. BPJS &amp; NIK/KTP</div>
                </div>
            </div>
            <div class="hrd-table-wrap">
                <table class="hrd-table">
                    <thead>
                        <tr>
                            <th>Karyawan</th>
                            <th>Data Belum Diisi</th>
                            <th style="text-align: right;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse(array_slice($d['incomplete_profiles'], 0, 10) as $inc)
                            <tr>
                                <td>
                                    <div class="hrd-emp-name">{{ $inc['nama'] }}</div>
                                    <div class="hrd-emp-sub">{{ $inc['nip'] }} · {{ $inc['jabatan'] }}</div>
                                </td>
                                <td>
                                    @foreach($inc['missing'] as $m)
                                        <span class="hrd-pill hrd-p-amber">{{ $m }}</span>
                                    @endforeach
                                </td>
                                <td style="text-align: right;">
                                    <a href="{{ url('/admin/karyawans/' . $inc['id'] . '/edit') }}" class="hrd-ghost-btn">Lengkapi &rarr;</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="hrd-empty">
                                    <span class="hrd-empty-ok">✓ Seluruh profil karyawan aktif sudah lengkap.</span>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Row 4: Catatan Kedisiplinan Aktif --}}
    @if(! empty($d['active_disiplins']))
        <div class="hrd-card">
            <div class="hrd-card-head">
                <div>
                    <div class="hrd-card-title">Catatan Kedisiplinan Aktif (SP &amp; Scorsing)</div>
                    <div class="hrd-card-sub">Kelola detail pada tab Kedisiplinan di profil masing-masing karyawan</div>
                </div>
            </div>
            <div class="hrd-table-wrap">
                <table class="hrd-table">
                    <thead>
                        <tr>
                            <th>No. Surat</th>
                            <th>Karyawan</th>
                            <th>Jenis</th>
                            <th>Tanggal</th>
                            <th>Pelanggaran</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($d['active_disiplins'] as $sp)
                            <tr>
                                <td style="font-weight: 600;">{{ $sp['nomor_surat'] }}</td>
                                <td><a href="{{ url('/admin/karyawans/' . $sp['karyawan_id'] . '/edit') }}" class="hrd-emp-name">{{ $sp['nama'] }}</a></td>
                                <td>
                                    <span class="hrd-pill {{ in_array($sp['jenis'], ['SP3', 'SCORSING']) ? 'hrd-p-red' : 'hrd-p-amber' }}">
                                        {{ $sp['jenis_label'] }}{{ $sp['hari'] > 0 ? " ({$sp['hari']} hr)" : '' }}
                                    </span>
                                </td>
                                <td style="color: var(--hrd-text-secondary);">{{ $sp['tanggal'] }}</td>
                                <td style="color: var(--hrd-text-secondary);">{{ \Illuminate\Support\Str::limit($sp['pelanggaran'], 75) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
</x-filament-panels::page>
