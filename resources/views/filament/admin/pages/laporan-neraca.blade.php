<x-filament-panels::page>
    @php
        $data = $this->reportData;
        $fmt = fn ($val) => 'Rp ' . number_format((float) $val, 0, ',', '.');
        $aktivaBase = max((float) $data['total_aktiva'], 1);
        $lancarPct = round(((float) $data['total_aset_lancar'] / $aktivaBase) * 100, 1);
        $tetapPct = round(((float) $data['total_aset_tetap'] / $aktivaBase) * 100, 1);
        $utangPct = round(((float) $data['total_kewajiban'] / $aktivaBase) * 100, 1);
        $modalPct = round(((float) $data['total_ekuitas'] / $aktivaBase) * 100, 1);
        $aktivaCount = count($data['aset_lancar'] ?? []) + count($data['aset_tetap'] ?? []) + count($data['aset_lainnya'] ?? []);
        $pasivaCount = count($data['kewajiban_lancar'] ?? []) + count($data['kewajiban_jangka_panjang'] ?? []) + count($data['ekuitas_items'] ?? []);
    @endphp

    @include('filament.admin.partials.finance-report-styles')

    <style>
        .nr-collapse-btn {
            width: 100%;
            text-align: left;
            background: transparent;
            border: none;
            cursor: pointer;
            transition: background-color 0.15s ease;
        }
        .nr-collapse-btn:hover {
            background: var(--fr-hover);
        }
        .nr-collapse-btn.is-closed {
            border-bottom: none;
        }
        .nr-collapse-right {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            flex-shrink: 0;
        }
        .nr-collapse-total {
            font-size: 13.5px;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
        .nr-chevron {
            width: 16px;
            height: 16px;
            color: var(--fr-text-muted);
            transition: transform 0.2s ease;
            flex-shrink: 0;
        }
        .nr-chevron.is-open {
            transform: rotate(180deg);
        }
        [x-cloak] { display: none !important; }
    </style>

    <div class="fr-page" x-data="{ openAktiva: false, openPasiva: false }">
        @include('filament.admin.partials.finance-report-tabs')

        {{-- Compact Cut-Off Bar --}}
        <div class="fr-bar">
            <div class="fr-bar-group">
                <span class="fr-bar-label">Posisi per Tanggal</span>
                <input type="date" wire:model.live="asOfDate" class="fr-input" />
            </div>

            <div class="fr-bar-group">
                <button type="button" wire:click="setPresetDate('today')" class="fr-chip-btn">Hari Ini</button>
                <button type="button" wire:click="setPresetDate('end_of_month')" class="fr-chip-btn">Akhir Bulan Ini</button>
                <button type="button" wire:click="setPresetDate('last_month')" class="fr-chip-btn">Akhir Bulan Lalu</button>
                <button type="button" wire:click="setPresetDate('end_of_year')" class="fr-chip-btn">Akhir Tahun Ini</button>
                <button
                    type="button"
                    class="fr-chip-btn"
                    :class="(openAktiva && openPasiva) ? 'is-active' : ''"
                    @click="const expand = !(openAktiva && openPasiva); openAktiva = expand; openPasiva = expand;"
                    x-text="(openAktiva && openPasiva) ? 'Tutup Semua' : 'Buka Semua'"
                >Buka Semua</button>
            </div>
        </div>

        {{-- 4 Executive KPI Cards --}}
        <div class="fr-kpi-grid">
            <div class="fr-kpi">
                <div class="fr-kpi-top">
                    <div class="fr-kpi-head">
                        <span class="fr-dot" style="background: var(--fr-blue);"></span>
                        <span class="fr-kpi-label">Total Aktiva (Aset)</span>
                    </div>
                    <span class="fr-pill fr-p-blue">Lancar {{ $lancarPct }}%</span>
                </div>
                <div class="fr-kpi-val">{{ $fmt($data['total_aktiva']) }}</div>
                <div class="fr-kpi-sub">Aset tetap: {{ $fmt($data['total_aset_tetap']) }} ({{ $tetapPct }}%)</div>
            </div>

            <div class="fr-kpi">
                <div class="fr-kpi-top">
                    <div class="fr-kpi-head">
                        <span class="fr-dot" style="background: var(--fr-amber);"></span>
                        <span class="fr-kpi-label">Total Kewajiban</span>
                    </div>
                    <span class="fr-pill fr-p-amber">{{ $utangPct }}% pasiva</span>
                </div>
                <div class="fr-kpi-val" style="color: var(--fr-amber);">{{ $fmt($data['total_kewajiban']) }}</div>
                <div class="fr-kpi-sub">Utang lancar: {{ $fmt($data['total_kewajiban_lancar']) }}</div>
            </div>

            <div class="fr-kpi">
                <div class="fr-kpi-top">
                    <div class="fr-kpi-head">
                        <span class="fr-dot" style="background: var(--fr-violet);"></span>
                        <span class="fr-kpi-label">Total Ekuitas (Modal)</span>
                    </div>
                    <span class="fr-pill fr-p-violet">{{ $modalPct }}% pasiva</span>
                </div>
                <div class="fr-kpi-val">{{ $fmt($data['total_ekuitas']) }}</div>
                <div class="fr-kpi-sub">Laba berjalan: {{ $fmt($data['laba_periode_berjalan'] ?? $data['laba_tahun_berjalan'] ?? 0) }}</div>
            </div>

            <div class="fr-kpi {{ $data['is_balanced'] ? 'is-positive' : 'is-negative' }}">
                <div class="fr-kpi-top">
                    <div class="fr-kpi-head">
                        <span class="fr-dot" style="background: {{ $data['is_balanced'] ? 'var(--fr-emerald)' : 'var(--fr-rose)' }};"></span>
                        <span class="fr-kpi-label">Status Keseimbangan</span>
                    </div>
                    <span class="fr-pill {{ $data['is_balanced'] ? 'fr-p-emerald' : 'fr-p-rose' }}">Aktiva = Pasiva</span>
                </div>
                <div class="fr-kpi-val" style="color: {{ $data['is_balanced'] ? 'var(--fr-emerald)' : 'var(--fr-rose)' }};">
                    {{ $data['is_balanced'] ? 'Seimbang' : 'Selisih ' . $fmt($data['selisih']) }}
                </div>
                <div class="fr-kpi-sub">Per {{ \Carbon\Carbon::parse($data['as_of_date'])->translatedFormat('d F Y') }}</div>
            </div>
        </div>

        {{-- 2 Balanced Collapsible Columns: AKTIVA & PASIVA (Default Tertutup) --}}
        <div class="fr-grid-2" style="align-items: start;">
            {{-- AKTIVA --}}
            <div class="fr-card">
                <button
                    type="button"
                    class="fr-card-head nr-collapse-btn"
                    :class="!openAktiva && 'is-closed'"
                    @click="openAktiva = !openAktiva"
                    :aria-expanded="openAktiva.toString()"
                >
                    <div>
                        <div class="fr-card-title">Aktiva (Aset Perusahaan)</div>
                        <div class="fr-card-sub">Kelompok Akun 100 · {{ $aktivaCount }} akun</div>
                    </div>
                    <div class="nr-collapse-right">
                        <span x-show="!openAktiva" class="nr-collapse-total fr-t-blue">{{ $fmt($data['total_aktiva']) }}</span>
                        <span class="fr-pill fr-p-blue">DEBIT</span>
                        <svg class="nr-chevron" :class="openAktiva && 'is-open'" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M5 7.5L10 12.5L15 7.5" />
                        </svg>
                    </div>
                </button>

                <div x-show="openAktiva" x-collapse x-cloak>
                    <div class="fr-table-wrap">
                        <table class="fr-table">
                            <tbody>
                                <tr class="fr-row-group"><td colspan="3">I. Aset Lancar (Current Assets)</td></tr>
                                @forelse ($data['aset_lancar'] as $item)
                                    <tr>
                                        <td style="width: 90px;"><span class="fr-code">{{ $item['kode_akun'] }}</span></td>
                                        <td>{{ $item['nama_akun'] }}</td>
                                        <td style="text-align: right; font-weight: 600;">{{ $fmt($item['nominal']) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="fr-empty">Belum ada saldo aset lancar.</td></tr>
                                @endforelse
                                <tr class="fr-row-sub">
                                    <td colspan="2">Total Aset Lancar</td>
                                    <td style="text-align: right;" class="fr-t-blue">{{ $fmt($data['total_aset_lancar']) }}</td>
                                </tr>

                                <tr class="fr-row-group"><td colspan="3">II. Aset Tetap (Fixed Assets)</td></tr>
                                @forelse ($data['aset_tetap'] as $item)
                                    <tr>
                                        <td style="width: 90px;"><span class="fr-code">{{ $item['kode_akun'] }}</span></td>
                                        <td>{{ $item['nama_akun'] }}</td>
                                        <td style="text-align: right; font-weight: 600;" class="{{ $item['nominal'] < 0 ? 'fr-t-rose' : '' }}">{{ $fmt($item['nominal']) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="fr-empty">Belum ada saldo aset tetap.</td></tr>
                                @endforelse
                                <tr class="fr-row-sub">
                                    <td colspan="2">Total Aset Tetap (Nilai Buku Bersih)</td>
                                    <td style="text-align: right;" class="fr-t-blue">{{ $fmt($data['total_aset_tetap']) }}</td>
                                </tr>

                                @if (! empty($data['aset_lainnya']))
                                    <tr class="fr-row-group"><td colspan="3">III. Aset Lainnya</td></tr>
                                    @foreach ($data['aset_lainnya'] as $item)
                                        <tr>
                                            <td style="width: 90px;"><span class="fr-code">{{ $item['kode_akun'] }}</span></td>
                                            <td>{{ $item['nama_akun'] }}</td>
                                            <td style="text-align: right; font-weight: 600;">{{ $fmt($item['nominal']) }}</td>
                                        </tr>
                                    @endforeach
                                    <tr class="fr-row-sub">
                                        <td colspan="2">Total Aset Lainnya</td>
                                        <td style="text-align: right;" class="fr-t-blue">{{ $fmt($data['total_aset_lainnya']) }}</td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                    <div class="fr-col-foot">
                        <span>Total Aktiva</span>
                        <span class="fr-t-blue" style="font-size: 16px;">{{ $fmt($data['total_aktiva']) }}</span>
                    </div>
                </div>
            </div>

            {{-- PASIVA --}}
            <div class="fr-card">
                <button
                    type="button"
                    class="fr-card-head nr-collapse-btn"
                    :class="!openPasiva && 'is-closed'"
                    @click="openPasiva = !openPasiva"
                    :aria-expanded="openPasiva.toString()"
                >
                    <div>
                        <div class="fr-card-title">Pasiva (Kewajiban &amp; Ekuitas)</div>
                        <div class="fr-card-sub">Kelompok Akun 200 &amp; 300 · {{ $pasivaCount }} akun</div>
                    </div>
                    <div class="nr-collapse-right">
                        <span x-show="!openPasiva" class="nr-collapse-total fr-t-violet">{{ $fmt($data['total_pasiva']) }}</span>
                        <span class="fr-pill fr-p-violet">KREDIT</span>
                        <svg class="nr-chevron" :class="openPasiva && 'is-open'" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M5 7.5L10 12.5L15 7.5" />
                        </svg>
                    </div>
                </button>

                <div x-show="openPasiva" x-collapse x-cloak>
                    <div class="fr-table-wrap">
                        <table class="fr-table">
                            <tbody>
                                <tr class="fr-row-group"><td colspan="3">I. Kewajiban Jangka Pendek</td></tr>
                                @forelse ($data['kewajiban_lancar'] as $item)
                                    <tr>
                                        <td style="width: 90px;"><span class="fr-code">{{ $item['kode_akun'] }}</span></td>
                                        <td>{{ $item['nama_akun'] }}</td>
                                        <td style="text-align: right; font-weight: 600;">{{ $fmt($item['nominal']) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="fr-empty">Belum ada saldo kewajiban lancar.</td></tr>
                                @endforelse
                                <tr class="fr-row-sub">
                                    <td colspan="2">Total Kewajiban Lancar</td>
                                    <td style="text-align: right;" class="fr-t-amber">{{ $fmt($data['total_kewajiban_lancar']) }}</td>
                                </tr>

                                @if (! empty($data['kewajiban_jangka_panjang']))
                                    <tr class="fr-row-group"><td colspan="3">II. Kewajiban Jangka Panjang</td></tr>
                                    @foreach ($data['kewajiban_jangka_panjang'] as $item)
                                        <tr>
                                            <td style="width: 90px;"><span class="fr-code">{{ $item['kode_akun'] }}</span></td>
                                            <td>{{ $item['nama_akun'] }}</td>
                                            <td style="text-align: right; font-weight: 600;">{{ $fmt($item['nominal']) }}</td>
                                        </tr>
                                    @endforeach
                                    <tr class="fr-row-sub">
                                        <td colspan="2">Total Kewajiban Jangka Panjang</td>
                                        <td style="text-align: right;" class="fr-t-amber">{{ $fmt($data['total_kewajiban_jangka_panjang']) }}</td>
                                    </tr>
                                @endif

                                <tr class="fr-row-major">
                                    <td colspan="2">Total Kewajiban (Liabilities)</td>
                                    <td style="text-align: right;">{{ $fmt($data['total_kewajiban']) }}</td>
                                </tr>

                                <tr class="fr-row-group"><td colspan="3">III. Ekuitas / Modal (Equity)</td></tr>
                                @forelse ($data['ekuitas_items'] as $item)
                                    <tr>
                                        <td style="width: 90px;"><span class="fr-code">{{ $item['kode_akun'] }}</span></td>
                                        <td>{{ $item['nama_akun'] }}</td>
                                        <td style="text-align: right; font-weight: 600;" class="{{ $item['nominal'] < 0 ? 'fr-t-rose' : '' }}">{{ $fmt($item['nominal']) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="fr-empty">Belum ada saldo ekuitas.</td></tr>
                                @endforelse
                                <tr class="fr-row-sub">
                                    <td colspan="2">Total Ekuitas (Modal)</td>
                                    <td style="text-align: right;" class="fr-t-violet">{{ $fmt($data['total_ekuitas']) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="fr-col-foot">
                        <span>Total Pasiva (Kewajiban + Ekuitas)</span>
                        <span class="fr-t-violet" style="font-size: 16px;">{{ $fmt($data['total_pasiva']) }}</span>
                    </div>
                </div>
            </div>
        </div>

        @include('filament.admin.partials.finance-bank-balances-card', ['bankSummary' => $data['cash_bank_summary'] ?? null])
    </div>
</x-filament-panels::page>
