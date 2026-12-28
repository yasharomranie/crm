<?php

namespace App\Notifications;

use App\Filament\Pages\ManagementSecretariatReports;
use Illuminate\Notifications\Notification;

class SecretariatReportReady extends Notification
{
    public function via(object $notifiable): array { return ['database']; }
    public function toDatabase(object $notifiable): array
    {
        return ['type'=>'secretariat_report_ready','message'=>'گزارش زمان‌بندی‌شده دبیرخانه آماده بررسی است.','url'=>ManagementSecretariatReports::getUrl()];
    }
}
