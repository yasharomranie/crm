<?php

namespace App\Domain\ManagementSecretariat;

use App\Models\User;
use App\Models\ManagementDirective;
use App\Models\SecretariatNotificationOutbox;
use App\Models\SecretariatNotificationSetting;
use App\Notifications\SecretariatDirectiveReminder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

final class SecretariatAgentFollowup
{
    const ACTIVE=['issued','received','in_progress','blocked','returned'];

    public function __construct(private readonly DirectiveAccess $access) {}

    public function preview(User $actor,int $company,string $publicId): array
    {
        abort_unless($actor->can('management-secretariat-assistant.access') && $this->access->canIssue($actor,$company),403);
        $directive=$this->access->visible($actor)->where('company_id',$company)->where('public_id',$publicId)->firstOrFail();
        $recipient=$this->target($directive);
        return ['id'=>$directive->public_id,'title'=>$directive->title,'recipient'=>$recipient->name,'recipient_id'=>$recipient->id,'status'=>$directive->status->value];
    }

    private function target(ManagementDirective $directive): User
    {
        $recipient=$directive->assignee;
        if (!in_array($directive->status->value,self::ACTIVE,true) || !$recipient || !$recipient->is_active ||
            !$recipient->can('management-secretariat-dashboard.access') || !$this->access->canView($recipient,$directive)) {
            throw ValidationException::withMessages(['question'=>'این دستور مسئول فعال و قابل پیگیری ندارد یا منتظر اقدام دیگری است.']);
        }
        return $recipient;
    }

    public function send(User $actor,int $company,array $preview): bool
    {
        abort_unless($actor->can('management-secretariat-assistant.access') && $this->access->canIssue($actor,$company),403);
        return DB::transaction(function () use ($actor,$company,$preview): bool {
            $directive=$this->access->visible($actor)->where('company_id',$company)->where('public_id',$preview['id'])->lockForUpdate()->firstOrFail();
            abort_unless($this->access->canIssue($actor,$company),403);
            $recipient=$this->target($directive);
            if ((int)$recipient->id!==(int)$preview['recipient_id'] || $directive->status->value!==$preview['status'] || $directive->title!==$preview['title']) {
                throw ValidationException::withMessages(['question'=>'دستور پس از پیش‌نمایش تغییر کرده است. دوباره بررسی کنید.']);
            }
            $setting=SecretariatNotificationSetting::where('company_id',$company)->lockForUpdate()->first();
            $now=now()->timezone('Asia/Tehran');
            if (!$setting?->is_enabled || !$setting->database_enabled || !app(ReminderEngine::class)->withinWindow($setting,$now)) {
                throw ValidationException::withMessages(['question'=>'یادآوری داخلی در سیاست سازمان یا ساعات کاری مجاز نیست.']);
            }
            $window='date:'.$now->toDateString();
            $fingerprint=hash('sha256',implode('|',[$directive->id,$recipient->id,'database','manual_followup',$window]));
            if (SecretariatNotificationOutbox::where('fingerprint',$fingerprint)->exists()) { return false; }
            Notification::sendNow($recipient,new SecretariatDirectiveReminder('manual_followup',$directive->public_id,'database'));
            SecretariatNotificationOutbox::forceCreate([
                'directive_id'=>$directive->id,'recipient_id'=>$recipient->id,'channel'=>'database','kind'=>'manual_followup',
                'window_key'=>$window,'fingerprint'=>$fingerprint,'state'=>'accepted','result_code'=>'database_written','resolved_at'=>$now,
            ]);
            $directive->events()->create(['actor_id'=>$actor->id,'event_type'=>'manual_followup_requested','occurred_at'=>$now]);
            return true;
        });
    }
}
