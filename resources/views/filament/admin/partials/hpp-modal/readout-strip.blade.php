@include('filament.admin.partials.hpp-modal.styles')

@php
    $cols = (int) ($columns ?? count($metrics));
    $colsClass = 'hpp-cols-' . max(2, min(6, $cols));
@endphp

<div class="hpp-ui">
    <div class="hpp-readout">
        @if(! empty($title) || ! empty($badgeText))
            <div class="hpp-readout-head">
                <div class="hpp-readout-title">{{ $title ?? '' }}</div>
                @if(! empty($badgeText))
                    <span class="hpp-pill hpp-pill-{{ $badgeTone ?? 'blue' }}">{{ $badgeText }}</span>
                @endif
            </div>
        @endif

        <div class="hpp-readout-grid {{ $colsClass }}">
            @foreach($metrics as $metric)
                @php
                    $toneClass = match ($metric['tone'] ?? null) {
                        'accent' => 'is-accent',
                        'pos'    => 'is-pos',
                        'warn'   => 'is-warn',
                        'neg'    => 'is-neg',
                        'muted'  => 'is-muted',
                        default  => '',
                    };
                @endphp
                <div class="hpp-metric">
                    <div class="hpp-metric-label">{{ $metric['label'] }}</div>
                    <div class="hpp-metric-val {{ $toneClass }}">{{ $metric['value'] }}</div>
                    @if(! empty($metric['sub']))
                        <div class="hpp-metric-sub">{{ $metric['sub'] }}</div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
