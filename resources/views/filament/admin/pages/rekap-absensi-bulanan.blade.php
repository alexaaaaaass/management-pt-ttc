<x-filament-panels::page>
    @php
        $recap = $this->getRecap();
        $depts = $this->getDepartemens();
        $tipes = $this->getTipeOptions();
        $bulanNama = [1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'];
        $izinSakitCuti = (int) $recap['summary']['izin'] + (int) $recap['summary']['sakit'] + (int) $recap['summary']['cuti'];
    @endphp

    <style>
        .rab-page {
            --rab-surface: #ffffff;
            --rab-surface-subtle: #f8fafc;
            --rab-border: #e5e7eb;
            --rab-border-subtle: #f1f5f9;
            --rab-text: #0f172a;
            --rab-text-secondary: #475569;
            --rab-text-muted: #64748b;
            --rab-hover: #f8fafc;
            --rab-chip-bg: #f8fafc;
            --rab-chip-border: #e2e8f0;
            --rab-blue: #2563eb;
            --rab-emerald: #059669;
            --rab-amber: #d97706;
            --rab-rose: #e11d48;
            --rab-violet: #7c3aed;

            display: flex;
            flex-direction: column;
            gap: 18px;
            color: var(--rab-text);
        }

        .dark .rab-page {
            --rab-surface: #18181b;
            --rab-surface-subtle: rgba(255, 255, 255, 0.03);
            --rab-border: rgba(255, 255, 255, 0.09);
            --rab-border-subtle: rgba(255, 255, 255, 0.06);
            --rab-text: #f8fafc;
            --rab-text-secondary: #cbd5e1;
            --rab-text-muted: #94a3b8;
            --rab-hover: rgba(255, 255, 255, 0.03);
            --rab-chip-bg: rgba(255, 255, 255, 0.04);
            --rab-chip-border: rgba(255, 255, 255, 0.08);
            --rab-blue: #60a5fa;
            --rab-emerald: #34d399;
            --rab-amber: #fbbf24;
            --rab-rose: #fb7185;
            --rab-violet: #a78bfa;
        }

        /* Filter Bar */
        .rab-bar {
            background: var(--rab-surface);
            border: 1px solid var(--rab-border);
            border-radius: 12px;
            padding: 14px 18px;
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            justify-content: space-between;
            gap: 14px;
        }

        .rab-filters {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 12px;
        }

        .rab-field {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .rab-field label {
            font-size: 11.5px;
            font-weight: 500;
            color: var(--rab-text-muted);
        }

        .rab-select {
            appearance: none !important;
            -webkit-appearance: none !important;
            -moz-appearance: none !important;
            background-color: var(--rab-surface-subtle) !important;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%2394a3b8' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.75' d='M6 8l4 4 4-4'/%3e%3c/svg%3e") !important;
            background-position: right 0.55rem center !important;
            background-repeat: no-repeat !important;
            background-size: 1.05em 1.05em !important;
            border: 1px solid var(--rab-border);
            color: var(--rab-text);
            border-radius: 8px;
            padding: 7px 32px 7px 11px !important;
            font-size: 12.5px;
            font-weight: 500;
            line-height: 1.3;
            cursor: pointer;
            transition: border-color 0.15s ease;
        }

        .rab-select:hover,
        .rab-select:focus,
        .rab-date:hover,
        .rab-date:focus {
            border-color: var(--rab-blue);
            outline: none;
        }

        .rab-date {
            background-color: var(--rab-surface-subtle);
            border: 1px solid var(--rab-border);
            color: var(--rab-text);
            border-radius: 8px;
            padding: 6px 10px;
            font-size: 12.5px;
            font-weight: 500;
            line-height: 1.3;
        }

        .rab-meta-right {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 4px;
        }

        @media (max-width: 900px) {
            .rab-meta-right {
                align-items: flex-start;
            }
        }

        .rab-cutoff-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 11px;
            border-radius: 8px;
            background: var(--rab-chip-bg);
            border: 1px solid var(--rab-chip-border);
            font-size: 12px;
            font-weight: 500;
            color: var(--rab-text-secondary);
            font-variant-numeric: tabular-nums;
        }

        .rab-meta-note {
            font-size: 11.5px;
            color: var(--rab-text-muted);
        }

        /* 7 Compact Horizontal KPI Cards */
        .rab-kpi-grid {
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
            gap: 12px;
        }

        @media (max-width: 1280px) {
            .rab-kpi-grid {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }
        }

        @media (max-width: 768px) {
            .rab-kpi-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        .rab-kpi {
            background: var(--rab-surface);
            border: 1px solid var(--rab-border);
            border-radius: 12px;
            padding: 14px 16px;
        }

        .rab-kpi-head {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .rab-dot {
            width: 6px;
            height: 6px;
            border-radius: 999px;
            flex-shrink: 0;
        }

        .rab-kpi-label {
            font-size: 11.5px;
            font-weight: 500;
            color: var(--rab-text-muted);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .rab-kpi-val {
            margin-top: 8px;
            font-size: 20px;
            font-weight: 700;
            letter-spacing: -0.02em;
            line-height: 1.2;
            font-variant-numeric: tabular-nums;
            color: var(--rab-text);
            white-space: nowrap;
        }

        .rab-kpi-unit {
            font-size: 12px;
            font-weight: 500;
            color: var(--rab-text-muted);
            margin-left: 2px;
        }

        /* Minimalist Table Card */
        .rab-card {
            background: var(--rab-surface);
            border: 1px solid var(--rab-border);
            border-radius: 12px;
            overflow: hidden;
        }

        .rab-card-head {
            padding: 14px 18px;
            border-bottom: 1px solid var(--rab-border-subtle);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        .rab-card-title {
            font-size: 13.5px;
            font-weight: 600;
            color: var(--rab-text);
        }

        .rab-count-pill {
            font-size: 11.5px;
            font-weight: 500;
            padding: 2px 9px;
            border-radius: 999px;
            background: var(--rab-chip-bg);
            border: 1px solid var(--rab-chip-border);
            color: var(--rab-text-secondary);
            font-variant-numeric: tabular-nums;
        }

        .rab-table-wrap {
            width: 100%;
            overflow-x: auto;
        }

        table.rab-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
            font-variant-numeric: tabular-nums;
        }

        table.rab-table thead th {
            background: var(--rab-surface-subtle);
            color: var(--rab-text-muted);
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 11px 14px;
            border-bottom: 1px solid var(--rab-border);
            white-space: nowrap;
        }

        table.rab-table tbody td {
            padding: 13px 14px;
            border-bottom: 1px solid var(--rab-border-subtle);
            vertical-align: middle;
            color: var(--rab-text);
        }

        table.rab-table tbody tr:last-child td {
            border-bottom: none;
        }

        table.rab-table tbody tr:hover td {
            background: var(--rab-hover);
        }

        .rab-emp-name {
            font-weight: 600;
            color: var(--rab-text);
        }

        .rab-dept {
            font-size: 12.5px;
            font-weight: 500;
            color: var(--rab-text-secondary);
        }

        .rab-sub {
            margin-top: 2px;
            font-size: 11.5px;
            color: var(--rab-text-muted);
        }

        .rab-num-muted { color: var(--rab-text-muted); opacity: 0.6; }
        .rab-num-emerald { color: var(--rab-emerald); font-weight: 600; }
        .rab-num-amber { color: var(--rab-amber); font-weight: 600; }
        .rab-num-blue { color: var(--rab-blue); font-weight: 600; }
        .rab-num-rose { color: var(--rab-rose); font-weight: 600; }
        .rab-num-violet { color: var(--rab-violet); font-weight: 600; }

        .rab-empty {
            padding: 36px 20px;
            text-align: center;
            font-size: 13px;
            color: var(--rab-text-muted);
        }

        .rab-table-wrap { max-width: 100%; -webkit-overflow-scrolling: touch; }

        @media (max-width: 640px) {
            .rab-bar { padding: 12px; }
            .rab-filters { width: 100%; gap: 10px; }
            .rab-field { flex: 1 1 135px; min-width: 0; }
            .rab-select { width: 100%; min-width: 0 !important; font-size: 12px; }
            .rab-kpi { padding: 12px 13px; }
            .rab-kpi-val { font-size: 16px; }
            .rab-card-head { padding: 12px 14px; }
            .rab-card-title { font-size: 13px; }
            table.rab-table { font-size: 11.5px; }
            table.rab-table thead th,
            table.rab-table tbody td { padding: 10px 11px; }
        }
    </style>

    <div class="rab-page">
        {{-- Compact Filter & Cut-Off Bar --}}
        <div class="rab-bar">
            <div class="rab-filters">
                <div class="rab-field">
                    <label>Mode Periode</label>
                    <select wire:model.live="modePeriode" class="rab-select" style="min-width: 158px;">
                        <option value="bulan">Bulanan (Cut-off HRD)</option>
                        <option value="tanggal">Rentang Tanggal Kustom</option>
                    </select>
                </div>

                @if($this->modePeriode === 'tanggal')
                    <div class="rab-field">
                        <label>Dari Tanggal</label>
                        <input type="date" wire:model.live="tanggalDari" class="rab-date">
                    </div>

                    <div class="rab-field">
                        <label>Sampai Tanggal</label>
                        <input type="date" wire:model.live="tanggalSampai" class="rab-date">
                    </div>
                @else
                    <div class="rab-field">
                        <label>Bulan</label>
                        <select wire:model.live="bulan" class="rab-select" style="min-width: 132px;">
                            @foreach($bulanNama as $num => $nm)
                                <option value="{{ $num }}">{{ $nm }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="rab-field">
                        <label>Tahun</label>
                        <select wire:model.live="tahun" class="rab-select" style="min-width: 92px;">
                            @foreach(range(now()->year - 2, now()->year + 1) as $yr)
                                <option value="{{ $yr }}">{{ $yr }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="rab-field">
                    <label>Departemen</label>
                    <select wire:model.live="departemenId" class="rab-select" style="min-width: 170px;">
                        <option value="">Semua Departemen</option>
                        @foreach($depts as $d)
                            <option value="{{ $d->id }}">{{ $d->nama_departemen }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="rab-field">
                    <label>Skema Gaji</label>
                    <select wire:model.live="tipeGaji" class="rab-select" style="min-width: 150px;">
                        <option value="">Semua Skema</option>
                        @foreach($tipes as $k => $v)
                            <option value="{{ $k }}">{{ $v }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="rab-meta-right">
                <span class="rab-cutoff-pill">{{ $this->modePeriode === 'tanggal' ? 'Periode Track' : 'Cut-off Aktif' }} · {{ $recap['cutoff_label'] ?? '-' }}</span>
                <span class="rab-meta-note">Menghitung shift karyawan, hari libur nasional, dan scorsing</span>
            </div>
        </div>

        {{-- 7 Horizontal KPI Summary Cards --}}
        <div class="rab-kpi-grid">
            <div class="rab-kpi">
                <div class="rab-kpi-head">
                    <span class="rab-dot" style="background: var(--rab-text-muted);"></span>
                    <span class="rab-kpi-label">Hari Kerja</span>
                </div>
                <div class="rab-kpi-val">{{ $recap['hari_kerja'] }}<span class="rab-kpi-unit">hari</span></div>
            </div>

            <div class="rab-kpi">
                <div class="rab-kpi-head">
                    <span class="rab-dot" style="background: var(--rab-emerald);"></span>
                    <span class="rab-kpi-label">Total Hadir</span>
                </div>
                <div class="rab-kpi-val" style="color: {{ (int) $recap['summary']['hadir'] > 0 ? 'var(--rab-emerald)' : 'var(--rab-text)' }};">{{ $recap['summary']['hadir'] }}</div>
            </div>

            <div class="rab-kpi">
                <div class="rab-kpi-head">
                    <span class="rab-dot" style="background: var(--rab-amber);"></span>
                    <span class="rab-kpi-label">Terlambat</span>
                </div>
                <div class="rab-kpi-val" style="color: {{ (int) $recap['summary']['telat'] > 0 ? 'var(--rab-amber)' : 'var(--rab-text)' }};">{{ $recap['summary']['telat'] }}</div>
            </div>

            <div class="rab-kpi">
                <div class="rab-kpi-head">
                    <span class="rab-dot" style="background: var(--rab-blue);"></span>
                    <span class="rab-kpi-label">Izin / Sakit / Cuti</span>
                </div>
                <div class="rab-kpi-val" style="color: {{ $izinSakitCuti > 0 ? 'var(--rab-blue)' : 'var(--rab-text)' }};">{{ $izinSakitCuti }}</div>
            </div>

            <div class="rab-kpi">
                <div class="rab-kpi-head">
                    <span class="rab-dot" style="background: var(--rab-rose);"></span>
                    <span class="rab-kpi-label">Alpha</span>
                </div>
                <div class="rab-kpi-val" style="color: {{ (int) $recap['summary']['alpha'] > 0 ? 'var(--rab-rose)' : 'var(--rab-text)' }};">{{ $recap['summary']['alpha'] }}</div>
            </div>

            <div class="rab-kpi">
                <div class="rab-kpi-head">
                    <span class="rab-dot" style="background: var(--rab-rose);"></span>
                    <span class="rab-kpi-label">Scorsing</span>
                </div>
                <div class="rab-kpi-val" style="color: {{ (int) ($recap['summary']['scorsing'] ?? 0) > 0 ? 'var(--rab-rose)' : 'var(--rab-text)' }};">{{ $recap['summary']['scorsing'] ?? 0 }}</div>
            </div>

            <div class="rab-kpi">
                <div class="rab-kpi-head">
                    <span class="rab-dot" style="background: var(--rab-violet);"></span>
                    <span class="rab-kpi-label">Total Lembur</span>
                </div>
                <div class="rab-kpi-val" style="color: {{ (float) $recap['summary']['lembur'] > 0 ? 'var(--rab-violet)' : 'var(--rab-text)' }};">{{ $recap['summary']['lembur'] }}<span class="rab-kpi-unit">jam</span></div>
            </div>
        </div>

        {{-- Attendance Recap Table --}}
        <div class="rab-card">
            <div class="rab-card-head">
                <span class="rab-card-title">Daftar Rekap Kehadiran Karyawan</span>
                <span class="rab-count-pill">{{ count($recap['rows']) }} karyawan</span>
            </div>

            <div class="rab-table-wrap">
                <table class="rab-table">
                    <thead>
                        <tr>
                            <th style="text-align: left;">Karyawan</th>
                            <th style="text-align: left;">Dept / Shift / Skema</th>
                            <th style="text-align: center;">Hari Kerja</th>
                            <th style="text-align: center;">Hadir</th>
                            <th style="text-align: center;">Telat</th>
                            <th style="text-align: center;">P. Cepat</th>
                            <th style="text-align: center;">Izin</th>
                            <th style="text-align: center;">Sakit</th>
                            <th style="text-align: center;">Cuti</th>
                            <th style="text-align: center;">Alpha</th>
                            <th style="text-align: center;">Scorsing</th>
                            <th style="text-align: center;">Lembur (Jam)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recap['rows'] as $row)
                            <tr>
                                <td>
                                    <div class="rab-emp-name">{{ $row['nama'] }}</div>
                                    <div class="rab-sub">NIP: {{ $row['nip'] ?: '-' }}</div>
                                </td>
                                <td>
                                    <div class="rab-dept">{{ $row['departemen'] }}</div>
                                    <div class="rab-sub">{{ $row['shift'] ?? 'Default' }} · {{ $row['tipe_gaji'] }}</div>
                                </td>
                                <td style="text-align: center; font-weight: 500;">{{ $row['hari_kerja'] }}</td>
                                <td style="text-align: center;" class="{{ $row['hadir'] > 0 ? 'rab-num-emerald' : 'rab-num-muted' }}">{{ $row['hadir'] }}</td>
                                <td style="text-align: center;" class="{{ $row['telat'] > 0 ? 'rab-num-amber' : 'rab-num-muted' }}">{{ $row['telat'] }}</td>
                                <td style="text-align: center;" class="{{ $row['pulang_cepat'] > 0 ? 'rab-num-amber' : 'rab-num-muted' }}">{{ $row['pulang_cepat'] }}</td>
                                <td style="text-align: center;" class="{{ $row['izin'] > 0 ? 'rab-num-blue' : 'rab-num-muted' }}">{{ $row['izin'] }}</td>
                                <td style="text-align: center;" class="{{ $row['sakit'] > 0 ? 'rab-num-blue' : 'rab-num-muted' }}">{{ $row['sakit'] }}</td>
                                <td style="text-align: center;" class="{{ $row['cuti'] > 0 ? 'rab-num-blue' : 'rab-num-muted' }}">{{ $row['cuti'] }}</td>
                                <td style="text-align: center;" class="{{ $row['alpha'] > 0 ? 'rab-num-rose' : 'rab-num-muted' }}">{{ $row['alpha'] }}</td>
                                <td style="text-align: center;" class="{{ ($row['scorsing'] ?? 0) > 0 ? 'rab-num-rose' : 'rab-num-muted' }}">{{ $row['scorsing'] ?? 0 }}</td>
                                <td style="text-align: center;" class="{{ (float) $row['lembur_jam'] > 0 ? 'rab-num-violet' : 'rab-num-muted' }}">{{ $row['lembur_jam'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="12" class="rab-empty">Belum ada data karyawan aktif pada filter ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
