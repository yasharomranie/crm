@props(['size' => 64, 'state' => 'idle', 'animated' => false])

@php
    $pixels = max(16, min(512, (int) $size));
    $mode = $state === 'thinking' ? 'thinking' : 'idle';
    $source = $mode === 'thinking' ? 'icons/mascot-triangle-thinking-v1.webp' : 'icons/mascot-triangle-v1.webp';
@endphp
<img
    src="{{ asset($source) }}"
    alt=""
    aria-hidden="true"
    width="{{ $pixels }}"
    height="{{ $pixels }}"
    {{ $attributes->class(['fw-mascot-image', 'fw-mascot-thinking' => $animated && $mode === 'thinking', 'fw-mascot-idle' => $animated && $mode === 'idle']) }}
    style="width:{{ $pixels }}px;height:{{ $pixels }}px;object-fit:contain;display:inline-block;flex-shrink:0;vertical-align:middle;"
>
