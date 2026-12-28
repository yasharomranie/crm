<?php

namespace App\Domain\ManagementSecretariat;

final class SecretariatQuestion
{
    public const DUE=['due_today','due_tomorrow','due_day_after','due_this_week','due_next_week','upcoming'];

    public static function normalize(string $question): string
    {
        return trim(preg_replace('/\s+/u',' ',strtr($question,['ي'=>'ی','ك'=>'ک','‌'=>' ','أ'=>'ا','إ'=>'ا','ؤ'=>'و','ۀ'=>'ه']))??'');
    }

    /** Do not turn a deadline question into a registration-date filter. */
    public static function focus(string $question): string
    {
        $q=self::normalize($question);
        $registration=(bool)preg_match('/(ثبت شده|ثبت کرد|صادر شده|صادر کرد|تاریخ ثبت|تاریخ صدور)/u',$q);
        $completion=(bool)preg_match('/(بسته شد|تکمیل شد|تمام شد|انجام شد|اتمام)/u',$q);
        $deadline=(bool)preg_match('/(موعد|مهلت|سررسید|ددلاین|تاریخش|تاریخ انجام|باید انجام)/u',$q);
        if ($deadline || (!$registration && !$completion && preg_match('/(کار|دستور|وظیفه)/u',$q))) {
            if (preg_match('/(پس فردا|پسفردا)/u',$q)) { return 'due_day_after'; }
            if (str_contains($q,'فردا')) { return 'due_tomorrow'; }
            if (str_contains($q,'امروز') && ($deadline || !preg_match('/(معوق|عقب افتاده|بحرانی|بدون گزارش|منتظر|فوری)/u',$q))) { return 'due_today'; }
            if (str_contains($q,'هفته آینده') || str_contains($q,'هفته بعد')) { return 'due_next_week'; }
            if ($deadline && str_contains($q,'این هفته')) { return 'due_this_week'; }
        }
        foreach ([
            'overdue'=>['عقب افتاد','عقب مونده','عقب مانده','معوق','مهلت گذشته','موعد گذشته','تاخیر','تأخیر','دیرکرد'],
            'without_report'=>['بدون گزارش','بی گزارش','گزارش نداده','گزارش نداد','گزارش نشده'],
            'missing_assignee'=>['بدون مسئول','مسئول ندارد','مسئول نداره'],
            'missing_deadline'=>['بدون مهلت','بدون موعد','موعد ندارد','مهلت ندارد'],
            'critical'=>['بحرانی'],
            'urgent'=>['فوری'],
            'review_mine'=>['تأیید','تایید','بررسی نهایی','منتظر تصمیم من'],
            'blocked'=>['مانع','مسدود','متوقف','گیر کرده'],
            'commission'=>['کمیسیون'],
            'open_negative'=>['انجام نشده','تمام نشده','بسته نشده','تکمیل نشده'],
            'closed'=>['تمام شده','تمام شد','بسته شده','بسته شد','انجام شده','تکمیل شده','انجام شد','تکمیل شد','اتمام','بسته'],
            'upcoming'=>['پیش رو','آینده','هفت روز بعد','هفت روز آینده'],
            'in_progress'=>['در حال انجام','در حال اجرا','مشغول انجام'],
            'new'=>['دستور جدید','کار جدید','دریافت نشده','منتظر دریافت'],
            'open'=>['دستورهای باز','کارهای باز','انجام نشده','تمام نشده','باز مانده','باقی مانده','باز است'],
        ] as $focus=>$words) {
            foreach ($words as $word) { if (str_contains($q,$word)) { return $focus==='open_negative'?'open':$focus; } }
        }
        return 'all';
    }

    public static function label(string $focus): string
    {
        return [
            'all'=>'تمام دستورهای منطبق','open'=>'دستور باز','overdue'=>'دستور معوق',
            'critical'=>'دستور بحرانی','urgent'=>'دستور فوری','review_mine'=>'دستور منتظر تأیید شما',
            'blocked'=>'دستور دارای مانع','commission'=>'دستور ارجاع‌شده به کمیسیون',
            'closed'=>'دستور بسته‌شده','upcoming'=>'دستور با موعد هفت روز آینده',
            'due_today'=>'دستور باز با موعد امروز','due_tomorrow'=>'دستور باز با موعد فردا',
            'due_day_after'=>'دستور باز با موعد پس‌فردا','due_this_week'=>'دستور باز با موعد این هفته',
            'due_next_week'=>'دستور باز با موعد هفته آینده','without_report'=>'دستور در جریان بدون گزارش',
            'missing_assignee'=>'دستور باز بدون مسئول','missing_deadline'=>'دستور باز بدون موعد',
            'in_progress'=>'دستور در حال اجرا','new'=>'دستور جدید منتظر دریافت',
        ][$focus]??'دستور منطبق';
    }
}
