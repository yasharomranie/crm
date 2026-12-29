@props(['size' => 64, 'state' => 'idle', 'animated' => false])

@php
    $pixels = max(16, min(512, (int) $size));
    
    $mode = in_array($state, ['idle', 'listening', 'thinking', 'working', 'success', 'concerned'], true) ? $state : 'idle';
    $source = 'icons/mascot-triangle'.($mode === 'idle' ? '' : '-'.$mode).'-v1.webp';
@endphp
<img
    src="{{ asset($source) }}"
    alt=""
    aria-hidden="true"
    width="{{ $pixels }}"
    height="{{ $pixels }}"
    {{ $attributes->class(['fw-mascot-image', 'fw-mascot-'.$mode => $animated]) }}
    style="width:{{ $pixels }}px;height:{{ $pixels }}px;object-fit:contain;display:inline-block;flex-shrink:0;vertical-align:middle;"
>

