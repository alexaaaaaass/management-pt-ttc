@php
    $approved = ! empty($sig['approved']);
    $dataUri = $sig['signature_data_uri'] ?? null;
    $signerName = $sig['name'] ?? null;
    $signerTitle = $sig['title'] ?? null;
    $approvedAt = $sig['approved_at'] ?? null;
    $imgMaxHeight = (int) ($maxHeight ?? 36);
    $imgMaxWidth = (int) ($maxWidth ?? 135);
    $fallbackName = $fallbackName ?? null;
    $emptyPlaceholder = $emptyPlaceholder ?? '                           ';
    $mode = $mode ?? 'box'; // 'box' (OC / AF) | 'cell' (PR / PO / Invoice)
@endphp

@if($mode === 'box')
    <div style="text-align: center; padding-top: 2px;">
        @if($approved && $dataUri)
            <img
                src="{{ $dataUri }}"
                alt="TTD {{ $signerName }}"
                style="max-height: {{ $imgMaxHeight }}px; max-width: {{ $imgMaxWidth }}px; width: auto; height: auto; display: inline-block;"
            >
        @elseif($approved)
            <div style="height: {{ $imgMaxHeight }}px; line-height: {{ $imgMaxHeight }}px; font-size: 8px; color: #047857; font-weight: bold;">
                APPROVED DIGITAL
            </div>
        @else
            <div style="height: {{ $imgMaxHeight }}px;">&nbsp;</div>
        @endif
    </div>
    <div style="text-align: center; font-size: 9.5px; line-height: 1.25; margin-top: 1px;">
        @if($approved && $signerName)
            <div style="font-weight: bold;">( {{ $signerName }} )</div>
            @if(! empty($signerTitle))
                <div style="font-size: 7.5px; color: #334155;">{{ $signerTitle }}</div>
            @endif
            @if($approvedAt)
                <div style="font-size: 7px; color: #475569;">Disetujui {{ $approvedAt->format('d/m/Y H:i') }}</div>
            @endif
        @else
            <div>( {{ $fallbackName ?: $emptyPlaceholder }} )</div>
        @endif
    </div>
@else
    @if($approved && $dataUri)
        <div style="text-align: center; padding: 2px 0;">
            <img
                src="{{ $dataUri }}"
                alt="TTD {{ $signerName }}"
                style="max-height: {{ $imgMaxHeight }}px; max-width: {{ $imgMaxWidth }}px; width: auto; height: auto; display: inline-block;"
            >
        </div>
    @elseif($approved)
        <div style="height: {{ $imgMaxHeight }}px; line-height: {{ $imgMaxHeight }}px; font-size: 8px; color: #047857; font-weight: bold; text-align: center;">
            APPROVED DIGITAL
        </div>
    @else
        <div style="height: {{ $imgMaxHeight }}px;">&nbsp;</div>
    @endif
@endif
