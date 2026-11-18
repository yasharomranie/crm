{{--
    A contractor answer (FormFieldType::Contractor) as stored on the submission:
    the snapshot taken when the form was saved, so editing the contractor later
    never changes it. Plain markup only - this partial is also used by the Word
    export, which cannot run CSS classes or scripts.

    Expects $snapshot: array with name, legal_type, national_id, economic_code,
    registration_number, phone, address, representative_name,
    representative_role, iban.
--}}
@php
    $toPersian = fn ($text) => \Illuminate\Support\Number::toPersian((string) $text);
    $rows = [
        'شناسهٔ ملی / کد ملی' => $toPersian($snapshot['national_id'] ?? ''),
        'کد اقتصادی' => $toPersian($snapshot['economic_code'] ?? ''),
        'شمارهٔ ثبت' => $toPersian($snapshot['registration_number'] ?? ''),
        'نمایندهٔ قانونی' => trim(($snapshot['representative_name'] ?? '').(filled($snapshot['representative_role'] ?? null) ? ' ('.$snapshot['representative_role'].')' : '')),
        'تلفن' => $toPersian($snapshot['phone'] ?? ''),
        'نشانی' => $snapshot['address'] ?? '',
        'شبا' => $snapshot['iban'] ?? '',
    ];
@endphp
<div>
    <strong>{{ $snapshot['name'] ?? '—' }}</strong>
    @if (filled($snapshot['legal_type'] ?? null))
        <span>({{ $snapshot['legal_type'] }})</span>
    @endif
    @foreach ($rows as $label => $text)
        @if (filled($text))
            <div style="font-size:90%;color:#52525b;">{{ $label }}: {{ $text }}</div>
        @endif
    @endforeach
</div>
