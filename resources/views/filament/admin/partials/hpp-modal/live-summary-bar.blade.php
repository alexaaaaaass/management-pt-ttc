@include('filament.admin.partials.hpp-modal.styles')

@php
    $fmt = fn ($val, $dec = 2) => 'Rp ' . (\App\Support\MoneyHelper::format($val, $dec) ?? '0');
    $targetFormatted = number_format((float) ($calc['target_order'] ?? 0), 0, ',', '.');
    $marginPct = (float) ($marginPersen ?? 0);
    $sisaRepeat = (float) ($calc['sisa_repeat'] ?? 0);
    $layoutFits = $sisaRepeat >= 0;
@endphp

<div class="hpp-ui">
    <div class="hpp-live-bar">
        <div class="hpp-live-cell">
            <div class="hpp-live-label">HPP Pokok / Etiket</div>
            <div class="hpp-live-val is-focal">{{ $fmt($calc['hpp_per_etiket'] ?? 0, 2) }}</div>
            <div class="hpp-live-sub">{{ $printingName }}</div>
        </div>

        <div class="hpp-live-cell">
            <div class="hpp-live-label">Harga Indikatif ({{ number_format($marginPct, 1, ',', '.') }}%)</div>
            <div class="hpp-live-val is-pos">{{ $fmt($calc['harga_jual_indikatif'] ?? 0, 2) }}</div>
            <div class="hpp-live-sub">Per pcs sebelum PPN</div>
        </div>

        <div class="hpp-live-cell">
            <div class="hpp-live-label">Total Biaya Order</div>
            <div class="hpp-live-val">{{ $fmt($calc['total_biaya_order'] ?? 0, 0) }}</div>
            <div class="hpp-live-sub">Target {{ $targetFormatted }} Pcs</div>
        </div>

        <div class="hpp-live-cell">
            <div class="hpp-live-label">Status Layout &amp; BOM</div>
            <div class="hpp-live-badges">
                @if($layoutFits)
                    <span class="hpp-pill hpp-pill-emerald">Layout Muat ({{ number_format($sisaRepeat, 2, ',', '.') }} cm)</span>
                @else
                    <span class="hpp-pill hpp-pill-rose">Oversize ({{ number_format($sisaRepeat, 2, ',', '.') }} cm)</span>
                @endif

                @if(($zeroBomCount ?? 0) > 0)
                    <span class="hpp-pill hpp-pill-amber">{{ $zeroBomCount }} BOM Qty = 0</span>
                @else
                    <span class="hpp-pill hpp-pill-blue">{{ $bomCount ?? 0 }} Item BOM</span>
                @endif
            </div>
        </div>
    </div>
</div>
