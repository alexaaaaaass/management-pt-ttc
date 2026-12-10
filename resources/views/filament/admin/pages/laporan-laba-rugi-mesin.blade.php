<x-filament-panels::page>
    @php
        $data = $this->reportData;
        $mesinOptions = $this->mesinList;
        $fmt = fn ($val) => 'Rp ' . number_format((float) $val, 0, ',', '.');
        $isProfit = (float) $data['grand_laba'] >= 0;
    @endphp

    @include('filament.admin.partials.finance-report-styles')

    <div class="fr-page">
        @include('filament.admin.partials.finance-report-tabs')

        {{-- Unified Filter & View Switcher Bar --}}
        <div class="fr-bar">
            <div class="fr-bar-group">
                <div class="fr-seg" role="tablist">
                    <button type="button" wire:click="setViewMode('SUMMARY')" class="fr-seg-btn {{ $this->viewMode === 'SUMMARY' ? 'is-active' : '' }}">
                        <span>Rekap Mesin</span>
                        <span class="fr-seg-count">{{ count($data['machines']) }}</span>
                    </button>
                    <button type="button" wire:click="setViewMode('DETAIL')" class="fr-seg-btn {{ $this->viewMode === 'DETAIL' ? 'is-active' : '' }}">
                        <span>Rincian Detail</span>
                    </button>
                    <button type="button" wire:click="setViewMode('ALL')" class="fr-seg-btn {{ $this->viewMode === 'ALL' ? 'is-active' : '' }}">
                        <span>Semua</span>
                    </button>
                </div>

                <select wire:model.live="selectedMesin" class="fr-input" style="min-width: 195px;">
                    <option value="">Semua Unit Mesin</option>
                    @foreach ($mesinOptions as $nama)
                        <option value="{{ $nama }}">{{ $nama }}</option>
                    @endforeach
                </select>
            </div>

            <div class="fr-bar-group">
                <input type="date" wire:model.live="startDate" class="fr-input" />
                <span class="fr-bar-label">s/d</span>
                <input type="date" wire:model.live="endDate" class="fr-input" />
                <button type="button" wire:click="setPreset('this_month')" class="fr-chip-btn">Bulan Ini</button>
                <button type="button" wire:click="setPreset('last_month')" class="fr-chip-btn">Bulan Lalu</button>
                <button type="button" wire:click="setPreset('this_year')" class="fr-chip-btn">Tahun Ini</button>
            </div>
        </div>

        {{-- 4 Executive KPI Cards --}}
        <div class="fr-kpi-grid">
            <div class="fr-kpi">
                <div class="fr-kpi-top">
                    <div class="fr-kpi-head">
                        <span class="fr-dot" style="background: var(--fr-blue);"></span>
                        <span class="fr-kpi-label">Output Produksi</span>
                    </div>
                    <span class="fr-pill fr-p-blue">{{ $data['grand_spk_count'] }} SPK</span>
                </div>
                <div class="fr-kpi-val">
                    {{ number_format($data['grand_hasil_baik'], 0, ',', '.') }}
                    <span style="font-size: 13px; font-weight: 500; color: var(--fr-text-muted);">pcs</span>
                </div>
                <div class="fr-kpi-sub">Waste / rusak: {{ number_format($data['grand_hasil_rusak'], 0, ',', '.') }} pcs</div>
            </div>

            <div class="fr-kpi">
                <div class="fr-kpi-top">
                    <div class="fr-kpi-head">
                        <span class="fr-dot" style="background: var(--fr-violet);"></span>
                        <span class="fr-kpi-label">Nilai Output (Revenue)</span>
                    </div>
                    <span class="fr-pill fr-p-violet">Output</span>
                </div>
                <div class="fr-kpi-val" style="color: var(--fr-blue);">{{ $fmt($data['grand_pendapatan']) }}</div>
                <div class="fr-kpi-sub">Berdasarkan nilai SO / output SPK selesai</div>
            </div>

            <div class="fr-kpi">
                <div class="fr-kpi-top">
                    <div class="fr-kpi-head">
                        <span class="fr-dot" style="background: var(--fr-amber);"></span>
                        <span class="fr-kpi-label">Total Biaya Produksi</span>
                    </div>
                    <span class="fr-pill fr-p-amber">Bahan + Mesin</span>
                </div>
                <div class="fr-kpi-val" style="color: var(--fr-amber);">{{ $fmt($data['grand_total_biaya']) }}</div>
                <div class="fr-kpi-sub">Bahan {{ $fmt($data['grand_biaya_bahan']) }} · Mesin {{ $fmt($data['grand_biaya_operasional']) }}</div>
            </div>

            <div class="fr-kpi {{ $isProfit ? 'is-positive' : 'is-negative' }}">
                <div class="fr-kpi-top">
                    <div class="fr-kpi-head">
                        <span class="fr-dot" style="background: {{ $isProfit ? 'var(--fr-emerald)' : 'var(--fr-rose)' }};"></span>
                        <span class="fr-kpi-label">Kontribusi Laba Mesin</span>
                    </div>
                    <span class="fr-pill {{ $isProfit ? 'fr-p-emerald' : 'fr-p-rose' }}">Margin {{ $data['grand_margin_persen'] }}%</span>
                </div>
                <div class="fr-kpi-val" style="color: {{ $isProfit ? 'var(--fr-emerald)' : 'var(--fr-rose)' }};">
                    {{ $fmt($data['grand_laba']) }}
                </div>
                <div class="fr-kpi-sub">{{ $this->selectedMesin ?: 'Gabungan seluruh unit mesin aktif' }}</div>
            </div>
        </div>

        {{-- TAB 1: Rekap Profitabilitas per Mesin --}}
        @if ($this->viewMode === 'ALL' || $this->viewMode === 'SUMMARY')
            <div class="fr-card">
                <div class="fr-card-head">
                    <div>
                        <div class="fr-card-title">Rekapitulasi Profitabilitas per Unit Mesin</div>
                        <div class="fr-card-sub">
                            Periode {{ \Carbon\Carbon::parse($data['start_date'])->format('d/m/Y') }} – {{ \Carbon\Carbon::parse($data['end_date'])->format('d/m/Y') }}
                        </div>
                    </div>
                    <span class="fr-pill fr-p-gray">{{ count($data['machines']) }} unit aktif</span>
                </div>

                <div class="fr-table-wrap">
                    <table class="fr-table">
                        <thead>
                            <tr>
                                <th style="text-align: left;">Unit Mesin</th>
                                <th style="text-align: left;">Jenis / Proses</th>
                                <th style="text-align: center;">SPK</th>
                                <th style="text-align: right;">Hasil Baik</th>
                                <th style="text-align: right;">Waste</th>
                                <th style="text-align: right;">Pendapatan</th>
                                <th style="text-align: right;">HPP Bahan</th>
                                <th style="text-align: right;">Biaya Mesin</th>
                                <th style="text-align: right;">Laba Mesin</th>
                                <th style="text-align: right;">Margin</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($data['machines'] as $idx => $row)
                                @php
                                    $kodeMesin = $row['kode_mesin'] ?? ('MSN-' . str_pad((string) ($row['mesin_id'] ?? $idx + 1), 2, '0', STR_PAD_LEFT));
                                @endphp
                                <tr>
                                    <td>
                                        <div style="font-weight: 600;">{{ $row['nama_mesin'] ?? '-' }}</div>
                                        <div style="margin-top: 3px;"><span class="fr-code">{{ $kodeMesin }}</span></div>
                                    </td>
                                    <td style="color: var(--fr-text-secondary); font-size: 12px;">
                                        {{ trim((string) ($row['jenis_mesin'] ?? '-')) }} · {{ trim((string) ($row['proses'] ?? '-')) }}
                                    </td>
                                    <td style="text-align: center; font-weight: 600;">{{ $row['jumlah_spk'] ?? 0 }}</td>
                                    <td style="text-align: right; font-weight: 600;">{{ number_format($row['hasil_baik'] ?? 0, 0, ',', '.') }}</td>
                                    <td style="text-align: right;">
                                        <span class="{{ ($row['hasil_rusak'] ?? 0) > 0 ? 'fr-t-rose' : 'fr-t-muted' }}">{{ number_format($row['hasil_rusak'] ?? 0, 0, ',', '.') }}</span>
                                        <span class="fr-t-muted" style="font-size: 11px;">({{ $row['waste_persen'] ?? 0 }}%)</span>
                                    </td>
                                    <td style="text-align: right;" class="fr-t-blue">{{ $fmt($row['pendapatan']) }}</td>
                                    <td style="text-align: right;" class="fr-t-amber">{{ $fmt($row['biaya_bahan']) }}</td>
                                    <td style="text-align: right;" class="{{ $row['biaya_operasional'] > 0 ? 'fr-t-violet' : 'fr-t-muted' }}">
                                        {{ $row['biaya_operasional'] > 0 ? $fmt($row['biaya_operasional']) : '—' }}
                                    </td>
                                    <td style="text-align: right;" class="{{ $row['laba_mesin'] >= 0 ? 'fr-t-emerald' : 'fr-t-rose' }}">
                                        {{ $fmt($row['laba_mesin']) }}
                                    </td>
                                    <td style="text-align: right;">
                                        <span class="fr-pill {{ $row['margin_persen'] >= 0 ? 'fr-p-emerald' : 'fr-p-rose' }}">
                                            {{ $row['margin_persen'] }}%
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="fr-empty">Tidak ada data mesin cetak pada periode ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="2" style="color: var(--fr-text-secondary);">Total Keseluruhan Mesin</td>
                                <td style="text-align: center;">{{ $data['grand_spk_count'] }}</td>
                                <td style="text-align: right;">{{ number_format($data['grand_hasil_baik'], 0, ',', '.') }}</td>
                                <td style="text-align: right;" class="fr-t-rose">{{ number_format($data['grand_hasil_rusak'], 0, ',', '.') }}</td>
                                <td style="text-align: right;" class="fr-t-blue">{{ $fmt($data['grand_pendapatan']) }}</td>
                                <td style="text-align: right;" class="fr-t-amber">{{ $fmt($data['grand_biaya_bahan']) }}</td>
                                <td style="text-align: right;" class="{{ $data['grand_biaya_operasional'] > 0 ? 'fr-t-violet' : 'fr-t-muted' }}">
                                    {{ $data['grand_biaya_operasional'] > 0 ? $fmt($data['grand_biaya_operasional']) : '—' }}
                                </td>
                                <td style="text-align: right;" class="{{ $isProfit ? 'fr-t-emerald' : 'fr-t-rose' }}">{{ $fmt($data['grand_laba']) }}</td>
                                <td style="text-align: right;">{{ $data['grand_margin_persen'] }}%</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        @endif

        {{-- TAB 2: Rincian Detail per Mesin --}}
        @if ($this->viewMode === 'ALL' || $this->viewMode === 'DETAIL')
            @foreach ($data['machines'] as $idx => $machine)
                @php
                    $kodeM = $machine['kode_mesin'] ?? ('MSN-' . str_pad((string) ($machine['mesin_id'] ?? $idx + 1), 2, '0', STR_PAD_LEFT));
                @endphp
                <div class="fr-card">
                    <div class="fr-card-head">
                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <span class="fr-code">{{ $kodeM }}</span>
                            <div>
                                <div class="fr-card-title">{{ $machine['nama_mesin'] ?? '-' }}</div>
                                <div class="fr-card-sub">{{ trim((string) ($machine['jenis_mesin'] ?? '-')) }} · {{ trim((string) ($machine['proses'] ?? '-')) }}</div>
                            </div>
                        </div>
                        <span class="fr-pill {{ $machine['laba_mesin'] >= 0 ? 'fr-p-emerald' : 'fr-p-rose' }}">
                            Laba {{ $fmt($machine['laba_mesin']) }} ({{ $machine['margin_persen'] }}%)
                        </span>
                    </div>

                    <div class="fr-table-wrap">
                        <table class="fr-table">
                            <thead>
                                <tr>
                                    <th style="text-align: left; width: 190px;">Komponen</th>
                                    <th style="text-align: left;">Uraian Produksi &amp; Biaya</th>
                                    <th style="text-align: right; width: 170px;">Pendapatan</th>
                                    <th style="text-align: right; width: 170px;">Pengeluaran</th>
                                    <th style="text-align: right; width: 170px;">Saldo Bersih</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="fr-t-blue">Pendapatan</td>
                                    <td>
                                        Output produksi <strong>{{ number_format($machine['hasil_baik'], 0, ',', '.') }} pcs</strong> ({{ $machine['jumlah_spk'] }} SPK)
                                        <span class="fr-t-muted"> · Waste {{ number_format($machine['hasil_rusak'], 0, ',', '.') }} pcs ({{ $machine['waste_persen'] ?? 0 }}%)</span>
                                    </td>
                                    <td style="text-align: right;" class="fr-t-blue">{{ $fmt($machine['pendapatan']) }}</td>
                                    <td style="text-align: right;" class="fr-t-muted">—</td>
                                    <td style="text-align: right; font-weight: 600;">{{ $fmt($machine['pendapatan']) }}</td>
                                </tr>
                                <tr>
                                    <td class="fr-t-amber">HPP Bahan</td>
                                    <td style="color: var(--fr-text-secondary);">Pemakaian bahan baku cetak (IMR Printing / Kertas / Tinta / Plate)</td>
                                    <td style="text-align: right;" class="fr-t-muted">—</td>
                                    <td style="text-align: right;" class="fr-t-amber">{{ $fmt($machine['biaya_bahan']) }}</td>
                                    <td style="text-align: right; font-weight: 600;">{{ $fmt($machine['pendapatan'] - $machine['biaya_bahan']) }}</td>
                                </tr>
                                <tr>
                                    <td class="fr-t-violet">Biaya Mesin</td>
                                    <td style="color: var(--fr-text-secondary);">Biaya operasional, suku cadang &amp; perawatan mesin</td>
                                    <td style="text-align: right;" class="fr-t-muted">—</td>
                                    <td style="text-align: right;" class="{{ $machine['biaya_operasional'] > 0 ? 'fr-t-violet' : 'fr-t-muted' }}">
                                        {{ $machine['biaya_operasional'] > 0 ? $fmt($machine['biaya_operasional']) : '—' }}
                                    </td>
                                    <td style="text-align: right;" class="{{ $machine['laba_mesin'] >= 0 ? 'fr-t-emerald' : 'fr-t-rose' }}">
                                        {{ $fmt($machine['laba_mesin']) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
        @endif

        @include('filament.admin.partials.finance-bank-balances-card', ['bankSummary' => $data['cash_bank_summary'] ?? null])
    </div>
</x-filament-panels::page>
