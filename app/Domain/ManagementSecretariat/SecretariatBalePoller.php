<?php

namespace App\Domain\ManagementSecretariat;

use App\Models\SecretariatBaleSetting as Setting;
use App\Models\SecretariatBaleLink as Link;
use App\Models\SecretariatMembership;
use App\Models\SecretariatCommission;
use App\Models\SecretariatBaleUpdate as Receipt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;

final class SecretariatBalePoller
{
    public function __construct(private readonly BaleApi $api,private readonly SecretariatBaleBinding $binding,private readonly SecretariatAssistant $assistant,private readonly DirectiveAccess $access,private readonly SecretariatBaleActions $actions) {}

    public function poll(): int
    {
        if (! Schema::hasTable('secretariat_bale_settings')) { return 0; }
        $count=0;
        if (Schema::hasTable('secretariat_bale_actions')) {
            \App\Models\SecretariatBaleAction::whereNotNull('payload')->where('expires_at','<',now())->update(['payload'=>null]);
        }
        foreach (Setting::where('is_enabled',true)->get() as $setting) {
            $result=$this->api->request($setting,'getUpdates',['offset'=>$setting->next_offset,'limit'=>25,'timeout'=>0]);
            $updates=$result['result']??null;
            $setting->forceFill(['last_checked_at'=>now(),'last_result'=>is_array($updates)?'ok':'unavailable'])->save();
            if (! is_array($updates)) { continue; }
            $updates=array_values(array_filter($updates,fn($row)=>is_array($row) && is_int($row['update_id']??null)));
            usort($updates,fn($a,$b)=>($a['update_id']??0)<=>($b['update_id']??0));
            foreach ($updates as $update) {
                if (is_array($update)) { $count+=(int)$this->process($setting,$update); }
            }
        }
        return $count;
    }

    /** Persist claim before any outbound attempt; repeated or interrupted updates cannot execute twice. */
    public function process(Setting $setting,array $update): bool
    {
        $id=$update['update_id']??null;
        if (! is_int($id) || $id<0 || ! $setting->token_fingerprint) { return false; }
        $receipt=DB::transaction(function () use ($setting,$id): ?Receipt {
            $current=Setting::whereKey($setting->id)->lockForUpdate()->firstOrFail();
            if (! $current->is_enabled || $current->token_fingerprint!==$setting->token_fingerprint || $id<$current->next_offset) { return null; }
            $receipt=Receipt::unguarded(fn()=>Receipt::firstOrCreate(['company_id'=>$current->company_id,'bot_fingerprint'=>$current->token_fingerprint,'update_id'=>$id],['state'=>'claimed']));
            $current->forceFill(['next_offset'=>max($current->next_offset,$id+1)])->save();
            return $receipt->wasRecentlyCreated?$receipt:null;
        });
        if (! $receipt) { return false; }
        $msg=$update['message']??null;
        if (! is_array($msg) || ($msg['chat']['type']??null)!=='private' || ($msg['from']['is_bot']??false) || ! is_string($msg['text']??null)) {
            $receipt->forceFill(['state'=>'ignored'])->save(); return false;
        }
        $chat=(string)($msg['chat']['id']??'');$sender=(string)($msg['from']['id']??'');
        $text=trim($msg['text']);
        if (! preg_match('/^\d{1,20}$/D',$chat) || ! preg_match('/^\d{1,20}$/D',$sender)
            || mb_strlen($text)>500 || ! is_int($msg['date']??null) || abs(now()->timestamp-$msg['date'])>600) {
            $receipt->forceFill(['state'=>'ignored'])->save(); return false;
        }
        $key='secretariat-bale:'.hash('sha256',$setting->company_id.'|'.$sender);
        if (RateLimiter::tooManyAttempts($key,8)) { $receipt->forceFill(['state'=>'limited'])->save(); return false; }
        RateLimiter::hit($key,60);
        $reply=null;$detailsShared=false;
        if (preg_match('/^\/link ([a-f0-9]{32})$/D',$text,$match)) {
            if ($this->binding->pair($setting,$match[1],$chat,$sender)) {
                $reply='درخواست اتصال دریافت شد. در پنل دبیرخانه، اتصال را تأیید کنید. هنوز اطلاعاتی در بازو قابل مشاهده نیست.';
            }
        } else {
            $user=$this->binding->recipient($setting,$chat,$sender);
            if ($user) {
                if ($text==='/help' || $text==='/start') { $reply="دبیرخانه مدیریت\n/report گزارش کلی\n/overdue معوقات\n/critical موارد بحرانی\n/commission کمیسیون\n/ask پرسش آماری\n/analyze پرسش و تحلیل اختیاری مدل\n/my فهرست شناسه دستورهای من\n/receive شناسه\n/start شناسه\n/progress شناسه درصد توضیح\n/block شناسه درصد شرح مانع\n/submit شناسه گزارش نهایی\n/decisions تصمیم‌های مجاز\n/approve شناسه دلیل\n/return شناسه شرح اصلاح\n/extend شناسه تاریخ‌و‌ساعت‌شمسی|دلیل\n/approveextension شناسه تاریخ‌و‌ساعت‌درخواستی|دلیل\n/rejectextension شناسه تاریخ‌و‌ساعت‌درخواستی|دلیل\n/reassign شناسه‌دستور شناسه‌کارمند دلیل\n/draft عنوان|شرح|خروجی\n/staff شناسه کارکنان مجاز\n/commissions شناسه کمیسیون‌های مجاز\n/issue شناسه‌کارمند تاریخ‌و‌ساعت‌شمسی|عنوان|شرح|خروجی\n/refer شناسه‌کمیسیون|عنوان|شرح|خروجی\n/task شناسه دستور (جزئیات با رضایت مستقل)\nتغییرات فقط با تأیید جداگانه ثبت می‌شوند."; }
                elseif (in_array($text,['/staff','/commissions'],true)) {
                    if (! $this->access->canIssue($user,(int)$setting->company_id)) { $reply='این فرمان مخصوص صادرکننده مجاز است.'; }
                    else {
                        $showNames=$setting->directory_enabled;
                        if ($text==='/staff') {
                            $items=SecretariatMembership::where('company_id',$setting->company_id)->where('is_active',true)->where('user_id','!=',$user->id)
                                ->whereHas('user',fn($q)=>$q->where('is_active',true))->with('user')->orderBy('user_id')->limit(50)->get();
                            $reply=$items->map(fn($m)=>$m->user_id.($showNames?' · '.$m->user->name:''))->implode("\n");
                        } else {
                            $items=SecretariatCommission::where('company_id',$setting->company_id)->where('is_active',true)->orderBy('id')->limit(50)->get();
                            $reply=$items->map(fn($m)=>$m->id.($showNames?' · '.$m->name:''))->implode("\n");
                        }
                        $reply=$reply!==''?$reply."\n".($showNames?'حداکثر ۵۰ مورد از فهرست مجاز':'فقط شناسه؛ نام‌ها در این بازو غیرفعال‌اند. برای تطبیق از پنل استفاده کنید.'):'مورد مجاز موجود نیست.';
                    }
                }
                elseif (preg_match('/^\/task ([a-f0-9-]{36})$/D',$text,$match)) {
                    $link=Link::where('company_id',$setting->company_id)->where('user_id',$user->id)->whereNotNull('confirmed_at')->first();
                    $record=$this->access->visible($user)->where('company_id',$setting->company_id)->where('public_id',$match[1])->first();
                    if (! $record) { $reply='دستور معتبر یا مجاز نیست.'; }
                    else {
                        $reply=$record->public_id."\nوضعیت: ".$record->status->label()."\nپیشرفت: ".$record->progress."٪";
                        if ($setting->directive_details_enabled && $link?->details_consent && ! $record->confidential) {
                            $detailsShared=true;
                            $reply.="\nعنوان: ".mb_substr($record->title,0,180)."\nنتیجه مورد انتظار: ".mb_substr($record->expected_result,0,400);
                        } else { $reply.="\nمتن و مستندات فقط در پنل CRM در دسترس است."; }
                    }
                }
                elseif ($text==='/decisions') { $reply=$this->actions->decisions($user,$setting); }
                elseif ($text==='/my') {
                    $drafts=$this->access->visible($user)->where('company_id',$setting->company_id)->where('assigned_to',$user->id)->whereNotIn('status',['draft','closed','cancelled'])->latest('id')->limit(10)->get();
                    $reply=$drafts->isEmpty()?'دستور باز برای شما ثبت نشده است.':$drafts->map(fn($d)=>$d->public_id.' · '.$d->status->label())->implode("\n");
                }
                elseif (str_starts_with($text,'/confirm ')) {
                    $reply=$this->actions->confirm($user,$setting,substr($text,9),$chat,$sender);
                }
                elseif (preg_match('/^\/(receive|start|progress|block|submit|draft|issue|refer|approve|return|extend|approveextension|rejectextension|reassign) /',$text)) {
                    try { $reply=$this->actions->propose($user,$setting,$text)??'قالب یا شناسه معتبر نیست.'; }
                    catch (\Throwable) { $reply='درخواست مجاز نیست یا قالب نادرست است.'; }
                }
                else {
                    $question=match($text) {'/report'=>'خلاصه عملکرد','/overdue'=>'معوق','/critical'=>'بحرانی','/commission'=>'کمیسیون', default=>null};
                    if (str_starts_with($text,'/ask ')) { $question=mb_substr($text,5,500); }
                    $analyze=str_starts_with($text,'/analyze ');
                    if ($analyze) { $question=mb_substr($text,9,500); }
                    $period='all';
                    if($question===null&&!str_starts_with($text,'/')) {
                        // Natural Persian queries are read-only. Free text never issues a command or calls the model.
                        $intent=app(SecretariatConversation::class)->interpret($text,null,'all');
                        if($intent['mode']==='report' && preg_match('/(چه|کدام|کدوم|چند|چقدر|وضعیت|خلاصه|گزارش|معوق|؟)/u',$text)) {
                            $question=$intent['query'];$period=$intent['period'];
                        } elseif($intent['mode']==='hello') {
                            $reply='سلام، من دبیر پیگیری مدیریت هستم. درباره معوقات، موانع و وضعیت دستورها به فارسی بپرسید. برای اقدام /help را ببینید.';
                        } elseif($intent['mode']==='operations') {
                            $ops=app(SecretariatConversation::class)->operations($user,(int)$setting->company_id);
                            $reply=($ops['enabled']?'سیاست پیگیری خودکار فعال است.':'سیاست پیگیری خودکار فعال نیست.')."\nپیگیری‌های مجاز امروز: ".array_sum($ops['counts'])."\nپذیرفته‌شده: ".($ops['counts']['accepted']??0)."\nدر انتظار: ".($ops['counts']['pending']??0)."\nپذیرش به معنی مشاهده کاربر نیست.";
                        } elseif(in_array($intent['mode'],['action','followup','schedule'],true)||app(SecretariatDirectiveAgent::class)->canonicalAssignment($text)) {
                            $reply='برای عملیات مشخص، فرمان‌های /help یا پنل گفتگو را استفاده کنید. هیچ دستوری تغییر نکرد و پیامی به کارکنان ارسال نشد.';
                        }
                    }
                    if ($question!==null) {
                        $filters=['period'=>$period];
                        $report=$analyze?$this->assistant->analyze($user,(int)$setting->company_id,$question,$filters):$this->assistant->evidence($user,(int)$setting->company_id,$question,$filters);
                        $reply=($report['scopeFiltered']?'آمار محدوده محدودشده در پرسش.':'آمار کل دستورهای مجاز سازمان.')."\n".$report['summary']."\nدارای مانع: ".$report['metrics']['blocked']."\nدر صف کمیسیون: ".$report['metrics']['agenda_queued']."\nبرای جزئیات وارد پنل شوید.";
                        if (!empty($report['scopeWarnings'])) { $reply.="\nنام واحد یا مسئول مبهم بود؛ برای محدود کردن دقیق از پنل استفاده کنید."; }
                        if (!empty($report['suggestion'])) { $reply.="\nپیشنهاد مدل (نیازمند بررسی):\n".$report['suggestion']; }
                    } elseif($reply===null) { $reply='برای گزارش‌ها /help را ارسال کنید یا پرسش دقیق فارسی بنویسید.'; }
                }
            }
        }
        if ($reply===null) { $receipt->forceFill(['state'=>'ignored'])->save(); return false; }
        $current=Setting::find($setting->id);
        if (! $current?->is_enabled || $current->token_fingerprint!==$setting->token_fingerprint) { $receipt->forceFill(['state'=>'revoked'])->save(); return false; }
        if (! str_starts_with($text,'/link ') && ! $this->binding->recipient($current,$chat,$sender)) { $receipt->forceFill(['state'=>'revoked'])->save(); return false; }
        if (in_array($text,['/staff','/commissions'],true) && $setting->directory_enabled && ! $current->directory_enabled) {
            $receipt->forceFill(['state'=>'revoked'])->save();return false;
        }
        if ($detailsShared) {
            $consent=Link::where('company_id',$current->company_id)->where('chat_id',$chat)->where('bale_user_id',$sender)->whereNotNull('confirmed_at')->value('details_consent');
            if (! $current->directive_details_enabled || ! $consent) {
                $receipt->forceFill(['state'=>'revoked'])->save();return false;
            }
        }
        $ok=$this->api->send($current,$chat,$reply);
        $receipt->forceFill(['state'=>$ok?'accepted':'uncertain'])->save();
        return $ok;
    }
}
