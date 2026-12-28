<?php

namespace App\Enums;

enum ManagementDirectiveStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case AwaitingCommission = 'awaiting_commission';
    case Received = 'received';
    case InProgress = 'in_progress';
    case Blocked = 'blocked';
    case AwaitingReview = 'awaiting_review';
    case Returned = 'returned';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function isTerminal(): bool
    {
        return in_array($this, [self::Closed, self::Cancelled], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'پیش‌نویس',
            self::Issued => 'منتظر دریافت',
            self::AwaitingCommission => 'منتظر بررسی کمیسیون',
            self::Received => 'دریافت‌شده',
            self::InProgress => 'در حال انجام',
            self::Blocked => 'دارای مانع',
            self::AwaitingReview => 'منتظر بررسی',
            self::Returned => 'برگشت برای اصلاح',
            self::Closed => 'تأیید و مختومه',
            self::Cancelled => 'لغوشده',
        };
    }
}
