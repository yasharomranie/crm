<?php

namespace App\Domain\ManagementSecretariat;

use App\Models\User;
use App\Models\SecretariatNotificationSetting;
use App\Models\SecretariatNotificationOutbox;
use Illuminate\Support\Facades\Schema;

final class SecretariatConversation
{
    const QUESTIONS=[
        'all'=>'وضعیت کلی دستورهای سازمان چیست؟',
        'overdue'=>'چه دستورهایی عقب افتاده‌اند؟',
        'review'=>'چه دستورهایی منتظر تأیید من هستند؟',
        'blocked'=>'کدام دستورها دارای مانع هستند؟',
        'without_report'=>'چه دستورهایی بدون گزارش مانده‌اند؟',
        'commission'=>'وضعیت دستورهای کمیسیون‌ها چیست؟',
        'critical'=>'چه دستورهایی بحرانی هستند؟',
        'upcoming'=>'چه دستورهایی در هفته آینده موعد دارند؟',
        'operations'=>'وضعیت پیگیری خودکار دبیر چیست؟',
        'daily'=>'هر روز ساعت هشت گزارش روزانه بده',
    ];

    public function interpret(string $question, ?array $last, string $period): array
    {
        $q=trim(preg_replace('/\s+/u',' ',strtr($question,['ي'=>'ی','ك'=>'ک','‌'=>' ']))??'');
        $answer=function($mode,$reply,$query='') use (&$period): array { return compact('mode','reply','query','period'); };
        if ((str_contains($q,'هر روز') || (str_contains($q,'روزانه') && preg_match('/(تنظیم|ثبت|برنامه)/u',$q))) && str_contains($q,'گزارش') && preg_match('/(بده|بفرست|ارسال|تنظیم|ثبت|برنامه)/u',$q) && !preg_match('/(پیامک|بله|واتس|تلگرام|ایمیل)/u',$q)) {
            return $answer('schedule','می‌توانم یک گزارش شخصی روزانه برای همین سازمان در کارتابل داخلی شما برنامه‌ریزی کنم. ساعت پیش‌فرض ۰۸:۰۰ تهران است؛ قبل از فعال شدن، پیش‌نمایش را تأیید کنید.');
        }
        if (preg_match('/^(لطفاً\s+)?(پیگیری کن|پیگیری بکن|یادآوری کن)[؟.\s]*$/u',$q)) {
            return $answer('followup','دستورهای باز و قابل پیگیری را نمایش می‌دهم. مسئول مربوط را از فهرست انتخاب کنید تا پیش‌نمایش یادآوری داخلی آماده شود.','دستورهای باز نیازمند پیگیری');
        }
        // A conversational 'tell me' about report data is not an instruction to contact someone.
        // Explicit action verbs and a third-party recipient still take the non-executing action path.
        $readTell=preg_match('/(?:^|\s)بگو[؟.!\s]*$/u',$q)
            && preg_match('/(عقب افتاد|معوق|بحرانی|بدون گزارش|منتظر تأیید|منتظر تایید|موعد|وضعیت|عملکرد|گزارش)/u',$q)
            && !preg_match('/(?:^|\s)به\s+(?!من(?:\s|$))/u',$q);
        if ((!$readTell && preg_match('/بگو/u',$q)) || preg_match('/(دستور بده|انجام بده|بفرست|ثبت کن|عوض کن|تغییر بده|ارسال کن|ارسال شود)/u',$q) || preg_match('/(ثبت|ایجاد|ارسال|ابلاغ|ارجاع|تمدید|تغییر|حذف|بستن|تأیید|تایید)\s+(کن|بکن|بده|بزن|دستور|پیام|مهلت|مسئول)/u',$q) || preg_match('/(پیگیری|یادآوری)\s+(کن|بکن|بفرست)/u',$q)) {
            return $answer('action','این درخواست اجرایی است. در این نسخه هنوز عملیات از داخل گفت‌وگو اجرا نمی‌شود. می‌توانید وضعیت پیگیری خودکار را بررسی کنید یا از ثبت دستور و گزارش‌های دوره‌ای استفاده کنید. هیچ دستوری تغییر نکرد و پیامی ارسال نشد.');
        }
        if (preg_match('/(پیگیری خودکار|وضعیت دبیر|پیام های پیگیری|یادآوری ها|عملکرد خودت|گزارش اقدامات دبیر|چه کار.*کردی|چه کار.*انجام دادی|چه پیگیری.*انجام دادی|پیگیری.*انجام دادی)/u',$q)) {
            return $answer('operations','پرونده‌های باز، آخرین پاسخ ثبت‌شده و اقدامات خودکار دبیر را بررسی کردم. موارد نیازمند تصمیم در زیر مشخص‌اند؛ پذیرش پیام به معنی خوانده‌شدن آن نیست.');
        }
        if (preg_match('/^(سلام|درود|خسته نباشی|صبح بخیر|وقت بخیر)[!؟.\s]*$/u',$q)) {
            return $answer('hello','سلام! من دبیر پیگیری مدیریت هستم. از من درباره دستورهای معوق، موانع، کمیسیون‌ها و موارد نیازمند تصمیم بپرسید.');
        }
        if (preg_match('/^(فقط\s+)?(فردا|پس فردا|امروز)[؟.\s]*$/u',$q) && in_array($last['mode']??null,['report','followup'],true) && !empty($last['query'])) {
            // Carry forward the named scope, but replace the old deadline expression.
            $previous=preg_replace('/(پس فردا|فردا|امروز|هفته آینده|هفته بعد|این هفته|این ماه)/u','',$last['query']);
            return $answer('report','فقط موعد درخواستی را بررسی می‌کنم.',mb_substr(trim($previous).' با موعد '.$q,0,500));
        }
        $periodExplicit=false;
        $deadlineFocus=in_array(SecretariatQuestion::focus($q),SecretariatQuestion::DUE,true);
        foreach (['today'=>'امروز','week'=>'این هفته','month'=>'این ماه','all'=>'همه تاریخ'] as $value=>$label) {
            if (!$deadlineFocus && str_contains($q,$label)) { $period=$value; $periodExplicit=true; break; }
        }
        $follow=preg_match('/^(فقط\s+)?(همین|همان|این موارد|این ها|اون ها|آن ها|جزئیات|بیشتر|حالا|فقط امروز|فقط این هفته|فقط این ماه)/u',$q);
        if ($follow && ($last['mode']??null)==='report' && !empty($last['query'])) {
            if (!$periodExplicit) { $period=$last['period']; }
            // Inherit only a bounded previous report question, not executable context.
            if (preg_match('/^(فقط\s+)?(جزئیات|بیشتر|همین موارد|همان موارد|این موارد|امروز|این هفته|این ماه|همین ها|فقط امروز|فقط این هفته|فقط این ماه)[؟.\s]*$/u',$q)) {
                return $answer('report','گزارش قبلی را با داده‌های تازه و بازه درخواستی بررسی کردم.',$last['query']);
            }
        }
        if (!preg_match('/(دستور|گزارش|کار|معوق|عقب|بحرانی|فوری|مانع|مسدود|کمیسیون|تأیید|تایید|موعد|مسئول|عملکرد|وضعیت)/u',$q)) {
            return $answer('clarify','برای اینکه پاسخ دقیق بدهم، بگویید درباره کدام دستور، وضعیت یا واحد می‌پرسید. مثلاً «چه دستورهایی معوق‌اند؟».');
        }
        return $answer('report',$deadlineFocus?'فقط دستورهای باز با سررسید خواسته‌شده را بررسی کردم.':'نتیجه دقیق درخواست شما از داده‌های مجاز CRM:', $question);
    }

    /** Evidence from the real existing reminder engine; no outbound delivery is initiated here. */
    public function operations(User $user,int $company): array
    {
        $access=app(DirectiveAccess::class);
        abort_unless($access->membership($user,$company),403);
        $result=['available'=>false,'enabled'=>false,'channels'=>[],'counts'=>[],'last'=>null];
        if (!Schema::hasTable('secretariat_notification_settings') || !Schema::hasTable('secretariat_notification_outbox')) { return $result; }
        $setting=SecretariatNotificationSetting::where('company_id',$company)->first();
        $result['available']=true;
        $result['enabled']=(bool)$setting?->is_enabled;
        $result['channels']=array_values(array_filter([$setting?->database_enabled?'داخلی':null,$setting?->push_enabled?'پوش':null,$setting?->sms_enabled?'پیامک':null]));
        $scope=$access->visible($user)->where('company_id',$company)->select('id');
        $base=SecretariatNotificationOutbox::whereIn('directive_id',$scope)->where('created_at','>=',now()->timezone('Asia/Tehran')->startOfDay()->timezone(config('app.timezone','Asia/Tehran')));
        if (!$access->membership($user,$company)?->role->canIssue()) { $base->where('recipient_id',$user->id); }
        $result['counts']=(clone $base)->selectRaw('state, COUNT(*) AS total')->groupBy('state')->pluck('total','state')->map(fn($n)=>(int)$n)->all();
        $result['last']=(clone $base)->max('resolved_at');
        return $result;
    }
}
