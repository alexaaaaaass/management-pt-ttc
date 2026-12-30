<x-filament-panels::page>
@php
    $data = $this->reportData;
    $summary = $data['summary'];
    $st = $summary['by_station'];
    $entries = $data['entries'];
    $spkProgress = $data['spk_progress'];
    $machineStats = $data['machine_stats'];
    $operatorStats = $data['operator_stats'];
    $fmtInt = fn ($n) => number_format((int) $n, 0, ',', '.');
@endphp

<style>
    .lph-wrap {
        --lph-bg: #ffffff;
        --lph-bg-sub: #f8fafc;
        --lph-border: #e2e8f0;
        --lph-text: #0f172a;
        --lph-muted: #64748b;
        --lph-accent: #2563eb;
        --lph-ok: #047857;
        --lph-warn: #b45309;
        --lph-danger: #b91c1c;
        display: flex;
        flex-direction: column;
        gap: 16px;
        color: var(--lph-text);
        font-variant-numeric: tabular-nums;
    }
    .dark .lph-wrap {
        --lph-bg: #18181b;
        --lph-bg-sub: rgba(255, 255, 255, 0.03);
        --lph-border: rgba(255, 255, 255, 0.1);
        --lph-text: #f8fafc;
        --lph-muted: #a1a1aa;
        --lph-accent: #60a5fa;
        --lph-ok: #34d399;
        --lph-warn: #fbbf24;
        --lph-danger: #f87171;
    }
    .lph-panel {
        background: var(--lph-bg);
        border: 1px solid var(--lph-border);
        border-radius: 12px;
    }
    .lph-filter-bar {
        padding: 14px 16px;
        display: flex;
        flex-direction: column;
        gap: 12px;
    }
    .lph-presets {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 8px;
    }
    .lph-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 6px 12px;
        min-height: 34px;
        border-radius: 8px;
        border: 1px solid var(--lph-border);
        background: var(--lph-bg-sub);
        color: var(--lph-text);
        font-size: 12px;
        font-weight: 500;
        cursor: pointer;
        transition: border-color 0.15s ease, background-color 0.15s ease;
    }
    .lph-btn:hover {
        border-color: var(--lph-accent);
    }
    .lph-btn:focus-visible,
    .lph-input:focus-visible,
    .lph-tab:focus-visible {
        outline: 2px solid var(--lph-accent);
        outline-offset: 2px;
    }
    .lph-filter-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
        gap: 10px;
        align-items: end;
    }
    .lph-label {
        display: block;
        font-size: 11px;
        font-weight: 500;
        color: var(--lph-muted);
        margin-bottom: 4px;
    }
    .lph-input {
        width: 100%;
        min-height: 36px;
        padding: 6px 10px;
        border-radius: 8px;
        border: 1px solid var(--lph-border);
        background: var(--lph-bg);
        color: var(--lph-text);
        font-size: 12.5px;
    }
    .lph-kpi-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 12px;
    }
    .lph-kpi {
        padding: 14px 16px;
    }
    .lph-kpi-label {
        font-size: 11.5px;
        font-weight: 500;
        color: var(--lph-muted);
    }
    .lph-kpi-val {
        font-size: 20px;
        font-weight: 600;
        margin-top: 4px;
        line-height: 1.25;
    }
    .lph-kpi-sub {
        font-size: 11.5px;
        color: var(--lph-muted);
        margin-top: 4px;
    }
    .lph-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        padding: 10px 14px;
        border-bottom: 1px solid var(--lph-border);
        background: var(--lph-bg-sub);
        border-radius: 12px 12px 0 0;
    }
    .lph-tab {
        padding: 7px 14px;
        min-height: 36px;
        border-radius: 8px;
        border: 1px solid transparent;
        background: transparent;
        color: var(--lph-muted);
        font-size: 12.5px;
        font-weight: 500;
        cursor: pointer;
    }
    .lph-tab:hover {
        color: var(--lph-text);
    }
    .lph-tab-active {
        background: var(--lph-bg);
        color: var(--lph-accent);
        border-color: var(--lph-border);
        font-weight: 600;
    }
    .lph-table-wrap {
        width: 100%;
        overflow-x: auto;
    }
    .lph-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 12px;
    }
    .lph-table th {
        text-align: left;
        padding: 10px 12px;
        font-size: 11px;
        font-weight: 600;
        color: var(--lph-muted);
        background: var(--lph-bg-sub);
        border-bottom: 1px solid var(--lph-border);
        white-space: nowrap;
    }
    .lph-table td {
        padding: 10px 12px;
        border-bottom: 1px solid var(--lph-border);
        vertical-align: top;
    }
    .lph-table tr:last-child td {
        border-bottom: none;
    }
    .lph-num {
        text-align: right;
        white-space: nowrap;
    }
    .lph-badge {
        display: inline-flex;
        align-items: center;
        padding: 2px 9px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 600;
        white-space: nowrap;
    }
    .lph-badge-ok { background: rgba(16,185,129,0.14); color: var(--lph-ok); }
    .lph-badge-warn { background: rgba(245,158,11,0.14); color: var(--lph-warn); }
    .lph-badge-blue { background: rgba(37,99,235,0.14); color: var(--lph-accent); }
    .lph-badge-muted { background: rgba(148,163,184,0.16); color: var(--lph-muted); }
    .lph-empty {
        padding: 36px 16px;
        text-align: center;
        color: var(--lph-muted);
        font-size: 13px;
    }
    .lph-two-col {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
        gap: 14px;
        padding: 14px;
    }
    @media (max-width: 640px) {
        .lph-btn, .lph-tab, .lph-input { min-height: 44px; }
    }
    @media (prefers-reduced-motion: reduce) {
        .lph-btn, .lph-tab { transition: none; }
    }
</style>

<div class="lph-wrap">
    {{-- Filter Bar --}}
    <div class="lph-panel lph-filter-bar">
        <div class="lph-presets">
            <button type="button" wire:click="setPreset('today')" class="lph-btn">Hari Ini</button>
            <button type="button" wire:click="setPreset('yesterday')" class="lph-btn">Kemarin</button>
            <button type="button" wire:click="setPreset('last_7_days')" class="lph-btn">7 Hari Terakhir</button>
            <button type="button" wire:click="setPreset('this_month')" class="lph-btn">Bulan Ini</button>
            <button type="button" wire:click="resetFilters" class="lph-btn">Reset</button>
        </div>

        <div class="lph-filter-grid">
            <div>
                <label for="lph-start" class="lph-label">Dari Tanggal</label>
                <input id="lph-start" type="date" wire:model.live="startDate" class="lph-input" />
            </div>
            <div>
                <label for="lph-end" class="lph-label">Sampai Tanggal</label>
                <input id="lph-end" type="date" wire:model.live="endDate" class="lph-input" />
            </div>
            <div>
                <label for="lph-station" class="lph-label">Divisi / Stasiun</label>
                <select id="lph-station" wire:model.live="station" class="lph-input">
                    <option value="">Semua Divisi</option>
                    <option value="printing">Printing</option>
                    <option value="diemaking">Die Making</option>
                    <option value="finishing">Finishing</option>
                </select>
            </div>
            <div>
                <label for="lph-shift" class="lph-label">Shift Kerja</label>
                <select id="lph-shift" wire:model.live="shift" class="lph-input">
                    <option value="">Semua Shift</option>
                    @foreach (\App\Services\Production\DailyProductionReportService::shiftOptions() as $val => $lbl)
                        <option value="{{ $val }}">{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="lph-spk" class="lph-label">Filter SPK</label>
                <select id="lph-spk" wire:model.live="spkId" class="lph-input">
                    <option value="">Semua SPK</option>
                    @foreach ($this->spkOptions as $id => $noSpk)
                        <option value="{{ $id }}">{{ $noSpk }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    {{-- 4 KPI Ringkas --}}
    <div class="lph-kpi-grid">
        <div class="lph-panel lph-kpi">
            <div class="lph-kpi-label">Total Laporan Produksi Masuk</div>
            <div class="lph-kpi-val" style="color: var(--lph-accent);">{{ $fmtInt($summary['total_entries']) }} laporan</div>
            <div class="lph-kpi-sub">{{ $fmtInt($summary['parsial_count']) }} parsial &middot; {{ $fmtInt($summary['selesai_count']) }} selesai &middot; {{ $fmtInt($summary['spk_count']) }} SPK aktif</div>
        </div>

        <div class="lph-panel lph-kpi">
            <div class="lph-kpi-label">Output Baik Printing</div>
            <div class="lph-kpi-val" style="color: var(--lph-ok);">{{ $fmtInt($st['printing']['hasil_baik']) }} {{ $st['printing']['unit_suffix'] }}</div>
            <div class="lph-kpi-sub">{{ $fmtInt($st['printing']['entries']) }} lap. &middot; Waste {{ $fmtInt($st['printing']['waste_total']) }} {{ $st['printing']['unit_suffix'] }} ({{ number_format($st['printing']['waste_pct'], 1, ',', '.') }}%)</div>
        </div>

        <div class="lph-panel lph-kpi">
            <div class="lph-kpi-label">Output Baik Die Making</div>
            <div class="lph-kpi-val" style="color: var(--lph-ok);">{{ $fmtInt($st['diemaking']['hasil_baik']) }} {{ $st['diemaking']['unit_suffix'] }}</div>
            <div class="lph-kpi-sub">{{ $fmtInt($st['diemaking']['entries']) }} lap. &middot; Waste {{ $fmtInt($st['diemaking']['waste_total']) }} {{ $st['diemaking']['unit_suffix'] }} ({{ number_format($st['diemaking']['waste_pct'], 1, ',', '.') }}%)</div>
        </div>

        <div class="lph-panel lph-kpi">
            <div class="lph-kpi-label">Output Baik Finishing</div>
            <div class="lph-kpi-val" style="color: var(--lph-ok);">{{ $fmtInt($st['finishing']['hasil_baik']) }} {{ $st['finishing']['unit_suffix'] }}</div>
            <div class="lph-kpi-sub">{{ $fmtInt($st['finishing']['entries']) }} lap. &middot; Waste {{ $fmtInt($st['finishing']['waste_total']) }} {{ $st['finishing']['unit_suffix'] }} ({{ number_format($st['finishing']['waste_pct'], 1, ',', '.') }}%)</div>
        </div>
    </div>

    {{-- Tab Panel --}}
    <div class="lph-panel">
        <div class="lph-tabs" role="tablist">
            <button type="button" role="tab" wire:click="setTab('log')" class="lph-tab {{ $activeTab === 'log' ? 'lph-tab-active' : '' }}">
                Log Output Harian ({{ count($entries) }})
            </button>
            <button type="button" role="tab" wire:click="setTab('spk')" class="lph-tab {{ $activeTab === 'spk' ? 'lph-tab-active' : '' }}">
                Progres SPK Berjalan ({{ count($spkProgress) }})
            </button>
            <button type="button" role="tab" wire:click="setTab('performa')" class="lph-tab {{ $activeTab === 'performa' ? 'lph-tab-active' : '' }}">
                Performa Mesin & Operator
            </button>
        </div>

        @if ($activeTab === 'log')
            @if (empty($entries))
                <div class="lph-empty">
                    Belum ada laporan hasil produksi pada periode {{ $data['period']['start'] }} s/d {{ $data['period']['end'] }}.
                </div>
            @else
                <div class="lph-table-wrap">
                    <table class="lph-table">
                        <thead>
                            <tr>
                                <th>Tanggal / Shift</th>
                                <th>Divisi</th>
                                <th>SPK & Produk</th>
                                <th>Mesin & Operator</th>
                                <th>Proses</th>
                                <th class="lph-num">Hasil Baik (Sesi Ini)</th>
                                <th class="lph-num">Akumulasi / Sisa</th>
                                <th class="lph-num">Waste</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($entries as $row)
                                <tr>
                                    <td>
                                        <div style="font-weight: 600;">{{ $row['tanggal_fmt'] }}</div>
                                        <div style="font-size: 11px; color: var(--lph-muted);">
                                            {{ $row['shift'] }} &middot; Ke-#{{ $row['laporan_ke'] }}
                                            @if ($row['jam_kerja'])
                                                <br>{{ $row['jam_kerja'] }}
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <span class="lph-badge lph-badge-blue">{{ $row['station_label'] }}</span>
                                    </td>
                                    <td>
                                        <div style="font-weight: 600;">{{ $row['no_spk'] }}</div>
                                        <div style="font-size: 11.5px; color: var(--lph-muted);">{{ $row['produk'] }}</div>
                                        <div style="font-size: 11px; color: var(--lph-muted);">{{ $row['customer'] }}</div>
                                    </td>
                                    <td>
                                        <div>{{ $row['mesin'] }}</div>
                                        <div style="font-size: 11px; color: var(--lph-muted);">{{ $row['operator'] }}</div>
                                    </td>
                                    <td style="max-width: 180px;">{{ $row['proses'] }}</td>
                                    <td class="lph-num">
                                        <div style="font-weight: 600; color: var(--lph-ok);">{{ $fmtInt($row['hasil_baik']) }} {{ $row['satuan_unit'] }}</div>
                                        @if ($row['is_tanpa_hasil_baik'])
                                            <div style="font-size: 10.5px; color: var(--lph-warn);">Khusus Setting</div>
                                        @endif
                                    </td>
                                    <td class="lph-num">
                                        <div style="font-weight: 500;">{{ $fmtInt($row['akumulasi_baik']) }} {{ $row['satuan_unit'] }}</div>
                                        @if ($row['sisa_target'] !== null)
                                            <div style="font-size: 11px; color: var(--lph-muted);">
                                                Target {{ $fmtInt($row['target_spk']) }} &middot; Sisa {{ $fmtInt($row['sisa_target']) }} ({{ $row['progress_pct'] }}%)
                                            </div>
                                        @else
                                            <div style="font-size: 11px; color: var(--lph-muted);">Target SPK: {{ $fmtInt($row['target_spk']) }} pcs</div>
                                        @endif
                                    </td>
                                    <td class="lph-num">
                                        <div style="color: {{ $row['waste_total'] > 0 ? 'var(--lph-danger)' : 'var(--lph-muted)' }}; font-weight: {{ $row['waste_total'] > 0 ? '600' : '400' }};">
                                            {{ $fmtInt($row['waste_total']) }} {{ $row['satuan_unit'] }}
                                        </div>
                                        @if ($row['waste_notes'] !== '-')
                                            <div style="font-size: 10.5px; color: var(--lph-muted); max-width: 160px; white-space: normal; text-align: right;">{{ $row['waste_notes'] }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="lph-badge {{ $row['status_laporan'] === 'selesai' ? 'lph-badge-ok' : 'lph-badge-warn' }}">
                                            {{ $row['status_laporan'] === 'selesai' ? 'Selesai' : 'Parsial' }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @elseif ($activeTab === 'spk')
            @if (empty($spkProgress))
                <div class="lph-empty">Belum ada SPK yang memiliki aktivitas produksi pada periode ini.</div>
            @else
                <div class="lph-table-wrap">
                    <table class="lph-table">
                        <thead>
                            <tr>
                                <th>No. SPK & Produk</th>
                                <th class="lph-num">Target SPK</th>
                                <th class="lph-num">Printing</th>
                                <th class="lph-num">Die Making</th>
                                <th class="lph-num">Finishing</th>
                                <th class="lph-num">Packing (FG)</th>
                                <th>Status SPK</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($spkProgress as $sp)
                                <tr>
                                    <td>
                                        <div style="font-weight: 600;">{{ $sp['no_spk'] }}</div>
                                        <div style="font-size: 11.5px; color: var(--lph-muted);">{{ $sp['produk'] }} &middot; {{ $sp['customer'] }}</div>
                                    </td>
                                    <td class="lph-num" style="font-weight: 600;">{{ $fmtInt($sp['order_qty']) }} pcs</td>
                                    @foreach (['printing', 'diemaking', 'finishing'] as $stKey)
                                        @php $info = $sp[$stKey]; @endphp
                                        <td class="lph-num">
                                            <div style="font-weight: 600;">{{ $fmtInt($info['good']) }} {{ $info['unit_suffix'] }}</div>
                                            <div style="margin-top: 2px;">
                                                @if ($info['count'] === 0)
                                                    <span class="lph-badge lph-badge-muted">Belum mulai</span>
                                                @else
                                                    <span class="lph-badge {{ $info['status'] === 'selesai' ? 'lph-badge-ok' : 'lph-badge-warn' }}">
                                                        {{ $info['status'] === 'selesai' ? 'Selesai' : 'Parsial' }} ({{ $info['count'] }}x)
                                                    </span>
                                                @endif
                                            </div>
                                        </td>
                                    @endforeach
                                    <td class="lph-num">
                                        <div style="font-weight: 600;">{{ $fmtInt($sp['total_packed']) }} pcs</div>
                                        <div style="font-size: 11px; color: var(--lph-muted);">{{ $sp['completion_rate'] }}%</div>
                                    </td>
                                    <td>
                                        <span class="lph-badge {{ $sp['status_spk'] === 'FINISH' ? 'lph-badge-ok' : 'lph-badge-warn' }}">
                                            {{ $sp['status_spk'] }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @else
            @if (empty($machineStats) && empty($operatorStats))
                <div class="lph-empty">Belum ada data performa mesin & operator pada periode ini.</div>
            @else
                <div class="lph-two-col">
                    <div class="lph-panel">
                        <div style="padding: 10px 14px; border-bottom: 1px solid var(--lph-border); font-size: 12.5px; font-weight: 600;">Performa per Mesin</div>
                        <div class="lph-table-wrap">
                            <table class="lph-table">
                                <thead>
                                    <tr>
                                        <th>Mesin / Divisi</th>
                                        <th class="lph-num">Lap.</th>
                                        <th class="lph-num">Output Baik</th>
                                        <th class="lph-num">Waste</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($machineStats as $m)
                                        <tr>
                                            <td>
                                                <div style="font-weight: 600;">{{ $m['name'] }}</div>
                                                <div style="font-size: 11px; color: var(--lph-muted);">{{ $m['station_label'] }} &middot; {{ $m['spk_count'] }} SPK</div>
                                            </td>
                                            <td class="lph-num">{{ $m['entries'] }}</td>
                                            <td class="lph-num" style="color: var(--lph-ok); font-weight: 600;">{{ $fmtInt($m['hasil_baik']) }} {{ $m['unit_suffix'] }}</td>
                                            <td class="lph-num" style="color: {{ $m['waste_total'] > 0 ? 'var(--lph-danger)' : 'var(--lph-muted)' }};">
                                                {{ $fmtInt($m['waste_total']) }} ({{ number_format($m['waste_pct'], 1, ',', '.') }}%)
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="lph-panel">
                        <div style="padding: 10px 14px; border-bottom: 1px solid var(--lph-border); font-size: 12.5px; font-weight: 600;">Performa per Operator</div>
                        <div class="lph-table-wrap">
                            <table class="lph-table">
                                <thead>
                                    <tr>
                                        <th>Operator / Divisi</th>
                                        <th class="lph-num">Lap.</th>
                                        <th class="lph-num">Output Baik</th>
                                        <th class="lph-num">Waste</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($operatorStats as $op)
                                        <tr>
                                            <td>
                                                <div style="font-weight: 600;">{{ $op['name'] }}</div>
                                                <div style="font-size: 11px; color: var(--lph-muted);">{{ $op['station_label'] }} &middot; {{ $op['spk_count'] }} SPK</div>
                                            </td>
                                            <td class="lph-num">{{ $op['entries'] }}</td>
                                            <td class="lph-num" style="color: var(--lph-ok); font-weight: 600;">{{ $fmtInt($op['hasil_baik']) }} {{ $op['unit_suffix'] }}</td>
                                            <td class="lph-num" style="color: {{ $op['waste_total'] > 0 ? 'var(--lph-danger)' : 'var(--lph-muted)' }};">
                                                {{ $fmtInt($op['waste_total']) }} ({{ number_format($op['waste_pct'], 1, ',', '.') }}%)
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif
        @endif
    </div>
</div>
</x-filament-panels::page>
