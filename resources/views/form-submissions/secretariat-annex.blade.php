<!doctype html>
<html lang="fa" dir="rtl">
<head><meta charset="utf-8"><title>ضمیمه اختصاصی دستورهای مدیریت</title>
<style>body{font-family:Tahoma,sans-serif;direction:rtl;margin:24px;color:#192033;font-size:13px}table{width:100%;border-collapse:collapse;table-layout:fixed}td,th{border:1px solid #b8c2d2;padding:8px;overflow-wrap:anywhere;vertical-align:top}th{background:#e8eaf6}h1{font-size:20px}@media print{@page{size:A4 landscape;margin:12mm}button{display:none}tr{break-inside:avoid}}</style></head>
<body>
<h1>ضمیمه اختصاصی دستورهای مدیریت</h1>
<p>فرم: {{ $submission->formTemplate->title }} | شماره پیگیری: {{ $submission->reference_code }}</p>
<p>تصویر ثبت‌شده دستور و تصمیم نهایی هر ردیف، مستقل از تغییرات بعدی دستور. این ضمیمه فقط برای ردیف‌های مجاز شماست.</p>
<button onclick="window.print()">چاپ / ذخیره PDF</button>
<table><thead><tr>@foreach(['شناسه','مرجع و تاریخ','عنوان و شرح','اولویت','تصمیم و دلیل','مسئول و مهلت'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead><tbody>
@foreach($entries as $entry)
<tr>
<td>{{ $entry->snapshot['public_id']??'—' }}</td>
<td>{{ ($entry->snapshot['issuer_role']??'')==='chair'?'رئیس هیئت‌مدیره':'مدیر داخلی' }}<br>{{ isset($entry->snapshot['issued_at'])?\Illuminate\Support\Carbon::parse($entry->snapshot['issued_at'])->toJalali():'—' }}</td>
<td>{{ $entry->snapshot['title']??'—' }}<br>{{ $entry->snapshot['description']??'' }}</td>
<td>{{ ['normal'=>'عادی','important'=>'مهم','urgent'=>'فوری','critical'=>'بحرانی'][$entry->snapshot['priority']??'']??'—' }}</td>
<td>{{ ['approved_for_execution'=>'مصوب برای اجرا','deferred'=>'جلسه بعد','rejected'=>'رد با دلیل'][$entry->decision??'']??'بررسی نشده' }}<br>{{ $entry->decision_note??'—' }}</td>
<td>{{ $entry->snapshot['proposed_assignee_name']??'—' }}<br>{{ $entry->proposed_due_at?->toJalali()??'—' }}</td>
</tr>
@endforeach
</tbody></table>
</body></html>
