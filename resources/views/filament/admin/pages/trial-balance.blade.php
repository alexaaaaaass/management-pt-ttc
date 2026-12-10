<x-filament-panels::page>
    @php
        $data = $this->trialBalanceData;
        $fmt = fn ($val, $dec = 2) => 'Rp ' . number_format((float) $val, $dec, ',', '.');
        $hasFilter = $this->selectedGroup !== '' || trim($this->searchQuery) !== '';
    @endphp

    @include('filament.admin.partials.finance-report-styles')

    <div class="fr-page">
        @include('filament.admin.partials.finance-report-tabs')

        {{-- Minimalist Mode & Filter Control Bar --}}
        <div class="fr-bar">
            <div class="fr-seg" role="tablist">
                <button type="button" wire:click="setOnlyActive(true)" class="fr-seg-btn {{ $this->onlyActiveAccounts ? 'is-active' : '' }}">
                    <span>Akun Aktif</span>
                    <span class="fr-seg-count">{{ $data['active_coa_count'] }}</span>
                </button>
                <button type="button" wire:click="setOnlyActive(false)" class="fr-seg-btn {{ ! $this->onlyActiveAccounts ? 'is-active' : '' }}">
                    <span>Semua COA</span>
                    <span class="fr-seg-count">{{ $data['total_coa_db'] }}</span>
                </button>
            </div>

            <div class="fr-bar-group">
                <select wire:model.live="selectedGroup" class="fr-input" style="min-width: 190px;">
                    <option value="">Semua Kelompok Akun</option>
                    <option value="1">1 · Aset / Aktiva</option>
                    <option value="2">2 · Kewajiban / Utang</option>
                    <option value="3">3 · Ekuitas / Modal</option>
                    <option value="4">4 · Pendapatan Usaha</option>
                    <option value="5">5 · Harga Pokok (HPP)</option>
                    <option value="6">6 · Beban Operasional</option>
                </select>

                <input
                    type="text"
                    wire:model.live.debounce.300ms="searchQuery"
                    placeholder="Cari kode atau nama akun..."
                    class="fr-input"
                    style="min-width: 210px;"
                />

                @if ($hasFilter)
                    <button type="button" wire:click="resetFilters" class="fr-chip-btn" style="background: var(--fr-b-rose-bg); color: var(--fr-b-rose-fg); border-color: transparent;">
                        Reset
                    </button>
                @endif
            </div>
        </div>

        {{-- 4 Executive KPI Cards --}}
        <div class="fr-kpi-grid">
            <div class="fr-kpi">
                <div class="fr-kpi-head">
                    <span class="fr-dot" style="background: var(--fr-blue);"></span>
                    <span class="fr-kpi-label">Total Mutasi Debit</span>
                </div>
                <div class="fr-kpi-val" style="color: var(--fr-blue);">{{ $fmt($data['grand_mut_debit'], 2) }}</div>
                <div class="fr-kpi-sub">Akumulasi debit berjalan</div>
            </div>

            <div class="fr-kpi">
                <div class="fr-kpi-head">
                    <span class="fr-dot" style="background: var(--fr-violet);"></span>
                    <span class="fr-kpi-label">Total Mutasi Kredit</span>
                </div>
                <div class="fr-kpi-val" style="color: var(--fr-violet);">{{ $fmt($data['grand_mut_kredit'], 2) }}</div>
                <div class="fr-kpi-sub">Akumulasi kredit berjalan</div>
            </div>

            <div class="fr-kpi {{ $data['is_balanced'] ? 'is-positive' : '' }}">
                <div class="fr-kpi-top">
                    <div class="fr-kpi-head">
                        <span class="fr-dot" style="background: var(--fr-emerald);"></span>
                        <span class="fr-kpi-label">Total Saldo Akhir</span>
                    </div>
                    <span class="fr-pill {{ $data['is_balanced'] ? 'fr-p-emerald' : 'fr-p-amber' }}">
                        {{ $data['is_balanced'] ? 'Seimbang' : 'Per Kelompok' }}
                    </span>
                </div>
                <div class="fr-kpi-val" style="color: var(--fr-emerald);">{{ $fmt($data['grand_end_debit'] ?: $data['grand_end_kredit'], 2) }}</div>
                <div class="fr-kpi-sub">Selisih D vs K: {{ $fmt($data['selisih_akhir'], 2) }}</div>
            </div>

            <div class="fr-kpi">
                <div class="fr-kpi-head">
                    <span class="fr-dot" style="background: var(--fr-amber);"></span>
                    <span class="fr-kpi-label">Akun Ditampilkan</span>
                </div>
                <div class="fr-kpi-val">{{ $data['shown_count'] }} <span style="font-size: 13px; font-weight: 500; color: var(--fr-text-muted);">akun</span></div>
                <div class="fr-kpi-sub">{{ $data['active_coa_count'] }} aktif dari {{ $data['total_coa_db'] }} Master COA</div>
            </div>
        </div>

        {{-- Trial Balance Table --}}
        <div class="fr-card">
            <div class="fr-table-wrap">
                <table class="fr-table">
                    <thead>
                        <tr>
                            <th style="text-align: left; width: 100px;">Kode</th>
                            <th style="text-align: left;">Nama Akun COA</th>
                            <th style="text-align: center;">Kelompok</th>
                            <th style="text-align: right;">Saldo Awal</th>
                            <th style="text-align: right;">Mutasi Debit</th>
                            <th style="text-align: right;">Mutasi Kredit</th>
                            <th style="text-align: right;">Saldo Akhir</th>
                            <th style="text-align: right;" class="fr-hide-print">Buku Besar</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data['rows'] as $row)
                            @php
                                $openVal = $row['open_debit'] ?: $row['open_kredit'];
                                $endVal = $row['end_debit'] ?: $row['end_kredit'];
                            @endphp
                            <tr>
                                <td><span class="fr-code">{{ $row['kode_akun'] }}</span></td>
                                <td style="font-weight: 600;">{{ $row['nama_akun'] }}</td>
                                <td style="text-align: center;">
                                    <span class="fr-pill {{ $row['group_pill'] }}">{{ $row['group_label'] }}</span>
                                </td>
                                <td style="text-align: right;" class="{{ $openVal > 0 ? '' : 'fr-t-muted' }}">
                                    {{ $openVal > 0 ? $fmt($openVal, 2) : '—' }}
                                </td>
                                <td style="text-align: right;" class="{{ $row['mut_debit'] > 0 ? 'fr-t-blue' : 'fr-t-muted' }}">
                                    {{ $row['mut_debit'] > 0 ? $fmt($row['mut_debit'], 2) : '—' }}
                                </td>
                                <td style="text-align: right;" class="{{ $row['mut_kredit'] > 0 ? 'fr-t-violet' : 'fr-t-muted' }}">
                                    {{ $row['mut_kredit'] > 0 ? $fmt($row['mut_kredit'], 2) : '—' }}
                                </td>
                                <td style="text-align: right;" class="{{ $endVal > 0 ? 'fr-t-emerald' : 'fr-t-muted' }}">
                                    {{ $endVal > 0 ? $fmt($endVal, 2) : '—' }}
                                </td>
                                <td style="text-align: right; white-space: nowrap;" class="fr-hide-print">
                                    @if ($row['tx_count'] > 0)
                                        <a href="{{ url('/admin/coa-ledgers?coa_id=' . $row['id']) }}" class="fr-act-link">
                                            {{ $row['tx_count'] }}x &rarr;
                                        </a>
                                    @else
                                        <span class="fr-t-muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="fr-empty">Tidak ada akun COA yang sesuai dengan filter.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="3" style="color: var(--fr-text-secondary);">Total Neraca Saldo ({{ $data['shown_count'] }} akun)</td>
                            <td style="text-align: right;">{{ ($data['grand_open_debit'] ?: $data['grand_open_kredit']) > 0 ? $fmt($data['grand_open_debit'] ?: $data['grand_open_kredit'], 2) : '—' }}</td>
                            <td style="text-align: right;" class="fr-t-blue">{{ $fmt($data['grand_mut_debit'], 2) }}</td>
                            <td style="text-align: right;" class="fr-t-violet">{{ $fmt($data['grand_mut_kredit'], 2) }}</td>
                            <td style="text-align: right;" class="fr-t-emerald">{{ $fmt($data['grand_end_debit'] ?: $data['grand_end_kredit'], 2) }}</td>
                            <td class="fr-hide-print"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        @include('filament.admin.partials.finance-bank-balances-card', ['bankSummary' => $data['cash_bank_summary'] ?? null])
    </div>
</x-filament-panels::page>
