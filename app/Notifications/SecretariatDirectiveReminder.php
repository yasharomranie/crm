<?php

namespace App\Notifications;

use App\Filament\Pages\ManagementSecretariatDashboard;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/** No directive title/content is sent to lock screens or external channels. */
class SecretariatDirectiveReminder extends Notification
{
    public function __construct(public readonly string $kind, public readonly string $publicId, private readonly string $channel) {}

    public function via(object $notifiable): array
    {
        return [$this->channel === 'webpush' ? WebPushChannel::class : 'database'];
    }

    private function message(): string
    {
        return match($this->kind) {
            'assigned'=>'دستور مدیریتی جدیدی برای بررسی در کارتابل دارید.',
            'receipt_followup'=>'هنوز اعلام دریافت دستور ثبت نشده است؛ لطفاً کارتابل را بررسی و دریافت را اعلام کنید.',
            'stale_report_escalation'=>'گزارش پیشرفت یکی از دستورات در مهلت پیگیری ثبت نشده است؛ بررسی مدیریتی لازم است.',
            'blocked_review'=>'مسئول اجرا مانعی را برای دستور ثبت کرده است؛ تصمیم مدیریتی لازم است.',
            'extension_review'=>'درخواست تمدید مهلت یکی از دستورات منتظر تصمیم صادرکننده است.',
            'missing_deadline'=>'یک دستور باز مهلت اجرای مشخص ندارد؛ مهلت را بررسی کنید.',
            'due_today'=>'موعد انجام یکی از دستورات امروز است.',
            'due_tomorrow'=>'موعد یکی از دستورات نزدیک است.',
            'overdue'=>'یک دستور نیازمند پیگیری مهلت است.',
            'review'=>'یک گزارش منتظر بررسی شماست.',
            'escalation'=>'یک دستور نیازمند توجه مدیریتی است.',
            'unreceived'=>'دستوری منتظر اعلام دریافت است.',
            'inactive_assignee'=>'مسئول یکی از دستورها دیگر دسترسی فعال ندارد؛ تعیین جانشین لازم است.',
            'missing_assignee'=>'یک دستور باز نیازمند تعیین مسئول پاسخگو است.',
            'manual_followup'=>'مدیر از شما درخواست پیگیری و ثبت گزارش پیشرفت یکی از دستورات را دارد. کارتابل را بررسی کنید.',
            'stale_report'=>'مدتی از آخرین گزارش اجرای دستور گذشته است. کارتابل را بررسی کنید.',
            default=>'کارتابل مدیریت را بررسی کنید.',
        };
    }

    public function toDatabase(object $notifiable): array
    {
        return ['type'=>'secretariat_reminder','message'=>$this->message(),'directive'=>$this->publicId,
            'url'=>ManagementSecretariatDashboard::getUrl()];
    }

    public function toWebPush(object $notifiable, self $notification): WebPushMessage
    {
        return (new WebPushMessage)->title('دبیر هوشمند مدیریت')->body($this->message())
            ->icon('/icons/icon-192.png')->dir('rtl')->lang('fa')
            ->data(['url'=>ManagementSecretariatDashboard::getUrl()])->options(['TTL'=>86400]);
    }
}
