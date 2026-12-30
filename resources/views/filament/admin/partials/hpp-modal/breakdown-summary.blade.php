@include('filament.admin.partials.hpp-modal.styles')

@php
    $fmt = fn ($val, $dec = 2) => 'Rp ' . (\App\Support\MoneyHelper::format($val, $dec) ?? '0');
    $totalOrder = (float) ($calc['total_biaya_order'] ?? 0);
    $hppPerPcs = (float) ($calc['hpp_per_etiket'] ?? 0);
    $hargaIndikatif = (float) ($calc['harga_jual_indikatif'] ?? 0);
    $plateSep = (float) ($calc['biaya_plate_terpisah'] ?? 0);
    $plateSeparateMode = ($calc['plate_charge_mode'] ?? 'include_in_hpp') === 'separate_charge' && $plateSep > 0;
    $targetFormatted = number_format((float) ($calc['target_order'] ?? 0), 0, ',', '.');
    $marginPct = (float) ($marginPersen ?? 0);
    $terbilang = \App\Support\MoneyHelper::terbilang($totalOrder);
@endphp

<div class="hpp-ui hpp-summary-stack">
    <div class="hpp-exec-grid">
        <div class="hpp-exec-card">
            <div class="hpp-metric-label">Total Biaya Order ({{ $targetFormatted }} Pcs)</div>
            <div class="hpp-exec-val">{{ $fmt($totalOrder, 2) }}</div>
        </div>

        <div class="hpp-exec-card is-focal">
            <div class="hpp-metric-label">HPP Pokok per Etiket</div>
            <div class="hpp-exec-val is-focal">{{ $fmt($hppPerPcs, 2) }}</div>
        </div>

        <div class="hpp-exec-card">
            <div class="hpp-metric-label">Harga Jual Indikatif (+{{ number_format($marginPct, 1, ',', '.') }}%)</div>
            <div class="hpp-exec-val is-pos">{{ $fmt($hargaIndikatif, 2) }}</div>
        </div>
    </div>

    <div class="hpp-table-wrap">
        <table class="hpp-table">
            <thead>
                <tr>
                    <th style="text-align: left;">Komponen Biaya HPP</th>
                    <th style="text-align: right;">Total Order</th>
                    <th style="text-align: right;">Per Etiket</th>
                    <th style="text-align: right;">Porsi</th>
                </tr>
            </thead>
            <tbody>
                @foreach(($calc['hpp_breakdown'] ?? []) as $row)
                    @php $isZero = abs((float) ($row['total'] ?? 0)) < 0.005; @endphp
                    <tr class="{{ $isZero ? 'is-zero' : '' }}">
                        <td>{{ $row['label'] }}</td>
                        <td style="text-align: right; font-weight: {{ $isZero ? '400' : '500' }};">{{ $fmt($row['total'] ?? 0, 2) }}</td>
                        <td style="text-align: right;">{{ $fmt($row['per_etiket'] ?? 0, 4) }}</td>
                        <td style="text-align: right;">{{ number_format((float) ($row['persen'] ?? 0), 1, ',', '.') }}%</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td>Total HPP Produksi</td>
                    <td style="text-align: right;">{{ $fmt($totalOrder, 2) }}</td>
                    <td style="text-align: right; color: var(--hpp-blue);">{{ $fmt($hppPerPcs, 2) }}</td>
                    <td style="text-align: right;">100,0%</td>
                </tr>
            </tfoot>
        </table>
    </div>

    @if($plateSeparateMode)
        <div class="hpp-alert hpp-alert-blue" style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px;">
            <div>
                <div style="font-weight: 600; color: var(--hpp-blue-fg);">Mode Biaya Plate Terpisah (Cliché Charge)</div>
                <div style="margin-top: 2px;">Biaya plate tidak dilebur ke HPP/pcs dan akan ditambahkan terpisah di Ringkasan OC &amp; PDF.</div>
            </div>
            <div style="text-align: right;">
                <div>Tagihan Plate Terpisah: <strong style="color: var(--hpp-blue-fg);">{{ $fmt($plateSep, 2) }}</strong></div>
                <div style="font-weight: 600; color: var(--hpp-text);">Total Biaya + Plate: {{ $fmt($totalOrder + $plateSep, 2) }}</div>
            </div>
        </div>
    @endif

    <div class="hpp-terbilang">
        <strong>Terbilang:</strong> {{ $terbilang }}
    </div>
</div>
