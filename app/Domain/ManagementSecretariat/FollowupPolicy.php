<?php

namespace App\Domain\ManagementSecretariat;

use Illuminate\Support\Carbon;

final class FollowupPolicy
{
    /** A first follow-up occurs halfway to escalation, without changing the configured escalation deadline. */
    public const RECURRING=['receipt_followup','stale_report','stale_report_escalation','unreceived','overdue','due_today','due_tomorrow','escalation','blocked_review','extension_review','missing_assignee','inactive_assignee','missing_deadline'];

    public static function stage(?Carbon $anchor,Carbon $now,int $hours): string
    {
        if (!$anchor) { return 'unknown'; }
        $threshold=max(1,min(168,$hours));
        $age=$now->getTimestamp()-$anchor->getTimestamp();
        if ($age >= $threshold*3600) { return 'escalate'; }
        if ($age >= max(1,(int)ceil($threshold/2))*3600) { return 'followup'; }
        return 'waiting';
    }

    /** Choose one recurring reason for a recipient, never suppress an initial assignment or review. */
    public static function consolidate(array $candidates): array
    {
        $priority=['extension_review'=>100,'blocked_review'=>95,'escalation'=>90,'inactive_assignee'=>85,'missing_assignee'=>85,'unreceived'=>80,'stale_report_escalation'=>75,'overdue'=>70,'receipt_followup'=>72,'stale_report'=>55,'missing_deadline'=>45,'due_today'=>40,'due_tomorrow'=>30];
        $immediate=[];$recurring=[];
        foreach($candidates as [$recipient,$kind,$window]) {
            if (!$recipient) { continue; }
            $recipient=(int)$recipient;
            if (!in_array($kind,self::RECURRING,true)) { $immediate[$recipient.'|'.$kind.'|'.$window]=[$recipient,$kind,$window]; continue; }
            if (!isset($recurring[$recipient]) || ($priority[$kind]??0)>($priority[$recurring[$recipient][1]]??0)) {
                $recurring[$recipient]=[$recipient,$kind,$window];
            }
        }
        return array_merge(array_values($immediate),array_values($recurring));
    }

    public static function label(string $kind): string
    {
        return [
            'assigned'=>'ابلاغ دستور جدید','receipt_followup'=>'پیگیری اعلام دریافت',
            'unreceived'=>'ارجاع عدم اعلام دریافت به مدیر','stale_report'=>'درخواست گزارش پیشرفت',
            'stale_report_escalation'=>'ارجاع گزارش دریافت‌نشده به مدیر','overdue'=>'پیگیری دستور معوق',
            'due_today'=>'یادآوری موعد امروز','due_tomorrow'=>'یادآوری موعد فردا','review'=>'یادآوری بررسی گزارش مدیر',
            'blocked_review'=>'ارجاع مانع اجرایی به مدیر','extension_review'=>'درخواست تصمیم درباره تمدید',
            'escalation'=>'ارجاع تأخیر به مدیر','inactive_assignee'=>'تعیین مسئول فعال','missing_assignee'=>'تعیین مسئول اجرا',
            'missing_deadline'=>'تعیین مهلت اجرا','manual_followup'=>'پیگیری دستی مدیر',
        ][$kind]??'پیگیری ثبت‌شده';
    }
}
