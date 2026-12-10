<x-filament-panels::page>
    @php
        $data = $this->reportData;
        $fmt = fn ($val) => 'Rp ' . number_format((float) $val, 0, ',', '.');
        $rev = max((float) $data['total_pendapatan_bersih'], 1);
        $hppPct = min(max(round(((float) $data['total_hpp'] / $rev) * 100, 1), 0), 100);
        $opPct = min(max(round(((float) $data['total_beban_operasional'] / $rev) * 100, 1), 0), 100);
        $grossPct = $data['total_pendapatan_bersih'] > 0 ? round(((float) $data['laba_kotor'] / $rev) * 100, 1) : 0;
        $isProfit = (float) $data['laba_bersih'] >= 0;
        $allOpExpenses = array_merge(
            $data['beban_penjualan'],
            $data['beban_admin_umum'],
            $data['beban_tenaga_kerja'],
            $data['beban_pajak_k3_lain']
        );
    @endphp

    @include('filament.admin.partials.finance-report-styles')

    <div class="fr-page">
        @include('filament.admin.partials.finance-report-tabs')

        {{-- Compact Period Control Bar --}}
        <div class="fr-bar">
            <div class="fr-bar-group">
                <span class="fr-bar-label">Periode</span>
                <input type="date" wire:model.live="startDate" class="fr-input" />
                <span class="fr-bar-label">s/d</span>
                <input type="date" wire:model.live="endDate" class="fr-input" />
            </div>

            <div class="fr-bar-group">
                <button type="button" wire:click="setPreset('this_month')" class="fr-chip-btn">Bulan Ini</button>
                <button type="button" wire:click="setPreset('last_month')" class="fr-chip-btn">Bulan Lalu</button>
                <button type="button" wire:click="setPreset('this_quarter')" class="fr-chip-btn">Kuartal Ini</button>
                <button type="button" wire:click="setPreset('this_year')" class="fr-chip-btn">Tahun Ini</button>
            </div>
        </div>

        {{-- 4 Executive KPI Cards --}}
        <div class="fr-kpi-grid">
            <div class="fr-kpi">
                <div class="fr-kpi-top">
                    <div class="fr-kpi-head">
                        <span class="fr-dot" style="background: var(--fr-blue);"></span>
                        <span class="fr-kpi-label">Pendapatan Bersih</span>
                    </div>
                    <span class="fr-pill fr-p-blue">100%</span>
                </div>
                <div class="fr-kpi-val">{{ $fmt($data['total_pendapatan_bersih']) }}</div>
                <div class="fr-kpi-sub">Pendapatan kotor: {{ $fmt($data['total_pendapatan_kotor']) }}</div>
            </div>

            <div class="fr-kpi">
                <div class="fr-kpi-top">
                    <div class="fr-kpi-head">
                        <span class="fr-dot" style="background: var(--fr-amber);"></span>
                        <span class="fr-kpi-label">Harga Pokok (HPP)</span>
                    </div>
                    <span class="fr-pill fr-p-amber">{{ $hppPct }}% rev</span>
                </div>
                <div class="fr-kpi-val" style="color: var(--fr-amber);">{{ $fmt($data['total_hpp']) }}</div>
                <div class="fr-kpi-sub">Beban operasional: {{ $fmt($data['total_beban_operasional']) }} ({{ $opPct }}%)</div>
            </div>

            <div class="fr-kpi">
                <div class="fr-kpi-top">
                    <div class="fr-kpi-head">
                        <span class="fr-dot" style="background: var(--fr-violet);"></span>
                        <span class="fr-kpi-label">Laba Kotor (Gross)</span>
                    </div>
                    <span class="fr-pill fr-p-violet">Margin {{ $grossPct }}%</span>
                </div>
                <div class="fr-kpi-val">{{ $fmt($data['laba_kotor']) }}</div>
                <div class="fr-kpi-sub">Laba operasional (EBIT): {{ $fmt($data['laba_operasional']) }}</div>
            </div>

            <div class="fr-kpi {{ $isProfit ? 'is-positive' : 'is-negative' }}">
                <div class="fr-kpi-top">
                    <div class="fr-kpi-head">
                        <span class="fr-dot" style="background: {{ $isProfit ? 'var(--fr-emerald)' : 'var(--fr-rose)' }};"></span>
                        <span class="fr-kpi-label">{{ $isProfit ? 'Laba Bersih' : 'Rugi Bersih' }}</span>
                    </div>
                    <span class="fr-pill {{ $isProfit ? 'fr-p-emerald' : 'fr-p-rose' }}">{{ $data['margin_bersih_persen'] }}%</span>
                </div>
                <div class="fr-kpi-val" style="color: {{ $isProfit ? 'var(--fr-emerald)' : 'var(--fr-rose)' }};">
                    {{ $fmt($data['laba_bersih']) }}
                </div>
                <div class="fr-kpi-sub">
                    {{ \Carbon\Carbon::parse($data['start_date'])->format('d/m/Y') }} – {{ \Carbon\Carbon::parse($data['end_date'])->format('d/m/Y') }}
                </div>
            </div>
        </div>

        {{-- Multi-Step Income Statement Table --}}
        <div class="fr-card">
            <div class="fr-card-head">
                <div>
                    <div class="fr-card-title">Rincian Laba Rugi (Multi-Step)</div>
                    <div class="fr-card-sub">
                        Periode {{ \Carbon\Carbon::parse($data['start_date'])->translatedFormat('d F Y') }} s/d {{ \Carbon\Carbon::parse($data['end_date'])->translatedFormat('d F Y') }}
                    </div>
                </div>
                <span class="fr-pill fr-p-gray">Mata Uang: IDR</span>
            </div>

            <div class="fr-table-wrap">
                <table class="fr-table">
                    <thead>
                        <tr>
                            <th style="text-align: left; width: 130px;">Kode Akun</th>
                            <th style="text-align: left;">Uraian Akun / Kelompok Laba Rugi</th>
                            <th style="text-align: right; width: 220px;">Nominal (IDR)</th>
                        </tr>
                    </thead>
                    <tbody>
                        {{-- I. PENDAPATAN USAHA --}}
                        <tr class="fr-row-group">
                            <td><span class="fr-pill fr-p-blue">4000</span></td>
                            <td colspan="2">I. Pendapatan Usaha (Revenue)</td>
                        </tr>
                        @forelse ($data['pendapatan_usaha'] as $item)
                            <tr>
                                <td><span class="fr-code">{{ $item['kode_akun'] }}</span></td>
                                <td style="padding-left: 28px;">{{ $item['nama_akun'] }}</td>
                                <td style="text-align: right; font-weight: 600;">{{ $fmt($item['nominal']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td class="fr-t-muted">—</td>
                                <td style="padding-left: 28px;" class="fr-t-muted">Belum ada mutasi pendapatan pada periode ini</td>
                                <td style="text-align: right;" class="fr-t-muted">Rp 0</td>
                            </tr>
                        @endforelse

                        @foreach ($data['retur_diskon'] ?? [] as $item)
                            <tr>
                                <td><span class="fr-code">{{ $item['kode_akun'] }}</span></td>
                                <td style="padding-left: 28px;" class="fr-t-rose">(-) {{ $item['nama_akun'] }}</td>
                                <td style="text-align: right;" class="fr-t-rose">({{ $fmt($item['nominal']) }})</td>
                            </tr>
                        @endforeach

                        <tr class="fr-row-sub">
                            <td></td>
                            <td>Total Pendapatan Usaha Bersih</td>
                            <td style="text-align: right;" class="fr-t-blue">{{ $fmt($data['total_pendapatan_bersih']) }}</td>
                        </tr>

                        {{-- II. HPP --}}
                        <tr class="fr-row-group">
                            <td><span class="fr-pill fr-p-amber">5000</span></td>
                            <td colspan="2">II. Harga Pokok Penjualan (HPP / COGS)</td>
                        </tr>
                        @forelse ($data['hpp_items'] as $item)
                            <tr>
                                <td><span class="fr-code">{{ $item['kode_akun'] }}</span></td>
                                <td style="padding-left: 28px;">{{ $item['nama_akun'] }}</td>
                                <td style="text-align: right; font-weight: 600;">{{ $fmt($item['nominal']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td class="fr-t-muted">—</td>
                                <td style="padding-left: 28px;" class="fr-t-muted">Belum ada mutasi HPP pada periode ini</td>
                                <td style="text-align: right;" class="fr-t-muted">Rp 0</td>
                            </tr>
                        @endforelse
                        <tr class="fr-row-sub">
                            <td></td>
                            <td>Total Harga Pokok Penjualan (HPP)</td>
                            <td style="text-align: right;" class="fr-t-amber">({{ $fmt($data['total_hpp']) }})</td>
                        </tr>

                        {{-- LABA KOTOR --}}
                        <tr class="fr-row-major">
                            <td></td>
                            <td>Laba Kotor (Gross Profit)</td>
                            <td style="text-align: right;">{{ $fmt($data['laba_kotor']) }}</td>
                        </tr>

                        {{-- III. BEBAN OPERASIONAL --}}
                        <tr class="fr-row-group">
                            <td><span class="fr-pill fr-p-violet">6000</span></td>
                            <td colspan="2">III. Beban Operasional (Operating Expenses)</td>
                        </tr>
                        @forelse ($allOpExpenses as $item)
                            <tr>
                                <td><span class="fr-code">{{ $item['kode_akun'] }}</span></td>
                                <td style="padding-left: 28px;">{{ $item['nama_akun'] }}</td>
                                <td style="text-align: right; font-weight: 600;">{{ $fmt($item['nominal']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td class="fr-t-muted">—</td>
                                <td style="padding-left: 28px;" class="fr-t-muted">Belum ada mutasi beban operasional pada periode ini</td>
                                <td style="text-align: right;" class="fr-t-muted">Rp 0</td>
                            </tr>
                        @endforelse
                        <tr class="fr-row-sub">
                            <td></td>
                            <td>Total Beban Operasional</td>
                            <td style="text-align: right;" class="fr-t-rose">({{ $fmt($data['total_beban_operasional']) }})</td>
                        </tr>

                        {{-- LABA OPERASIONAL --}}
                        <tr class="fr-row-major">
                            <td></td>
                            <td>Laba Operasional Usaha (EBIT)</td>
                            <td style="text-align: right;">{{ $fmt($data['laba_operasional']) }}</td>
                        </tr>

                        {{-- IV. NON-OPERASIONAL --}}
                        <tr class="fr-row-group">
                            <td><span class="fr-pill fr-p-gray">7000</span></td>
                            <td colspan="2">IV. Pendapatan &amp; Beban Non-Operasional</td>
                        </tr>
                        @foreach ($data['pendapatan_lain'] as $item)
                            <tr>
                                <td><span class="fr-code">{{ $item['kode_akun'] }}</span></td>
                                <td style="padding-left: 28px;" class="fr-t-emerald">(+) {{ $item['nama_akun'] }}</td>
                                <td style="text-align: right;" class="fr-t-emerald">{{ $fmt($item['nominal']) }}</td>
                            </tr>
                        @endforeach
                        @foreach ($data['beban_non_operasional'] as $item)
                            <tr>
                                <td><span class="fr-code">{{ $item['kode_akun'] }}</span></td>
                                <td style="padding-left: 28px;" class="fr-t-rose">(-) {{ $item['nama_akun'] }}</td>
                                <td style="text-align: right;" class="fr-t-rose">({{ $fmt($item['nominal']) }})</td>
                            </tr>
                        @endforeach
                        @if (empty($data['pendapatan_lain']) && empty($data['beban_non_operasional']))
                            <tr>
                                <td class="fr-t-muted">—</td>
                                <td style="padding-left: 28px;" class="fr-t-muted">Tidak ada pendapatan/beban non-operasional pada periode ini</td>
                                <td style="text-align: right;" class="fr-t-muted">Rp 0</td>
                            </tr>
                        @endif
                        <tr class="fr-row-sub">
                            <td></td>
                            <td>Total Pendapatan / (Beban) Lain-Lain Bersih</td>
                            <td style="text-align: right;">{{ $fmt($data['net_lain_lain']) }}</td>
                        </tr>

                        {{-- LABA / RUGI BERSIH --}}
                        <tr class="{{ $isProfit ? 'fr-row-profit' : 'fr-row-loss' }}">
                            <td></td>
                            <td>Laba / (Rugi) Bersih Periode Berjalan (Margin {{ $data['margin_bersih_persen'] }}%)</td>
                            <td style="text-align: right;">{{ $fmt($data['laba_bersih']) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        @include('filament.admin.partials.finance-bank-balances-card', ['bankSummary' => $data['cash_bank_summary'] ?? null])
    </div>
</x-filament-panels::page>
