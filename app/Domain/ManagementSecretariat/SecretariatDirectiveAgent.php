<?php

namespace App\Domain\ManagementSecretariat;

use App\Models\Department;
use App\Models\ManagementDirective;
use App\Models\SecretariatCommission;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Morilog\Jalali\Jalalian;

/**
 * Deterministic, scoped conversational tool. Parsing only prepares a private
 * preview; the only database mutation is execute() after an explicit UI confirmation.
 * No external model or channel participates in directive creation.
 */
final class SecretariatDirectiveAgent
{
    public const PRIORITIES = ['normal'=>'عادی', 'important'=>'مهم', 'urgent'=>'فوری', 'critical'=>'بحرانی'];
    public const ROUTES = ['direct'=>'مستقیم به مسئول اجرا', 'commission'=>'ارجاع به کمیسیون'];
    public const LABELS = [
        'title'=>'عنوان', 'description'=>'شرح دستور', 'expected_result'=>'معیار تحویل',
        'route'=>'مسیر', 'assigned_to'=>'مسئول', 'commission_id'=>'کمیسیون',
        'due_at'=>'مهلت', 'priority'=>'اولویت', 'department_id'=>'واحد',
        'supervisor_id'=>'ناظر', 'confidential'=>'محرمانگی',
    ];

    public function __construct(private readonly DirectiveAccess $access) {}

    public function allowed(User $user, int $company): bool
    {
        return $user->is_active && $user->can('management-secretariat-assistant.access')
            && $user->can('management-directive-create.access') && $this->access->canIssue($user, $company);
    }

    private function normalize(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', strtr($text, [
            'ي'=>'ی','ك'=>'ک','‌'=>' ', '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        ])) ?? '');
    }

    /** Do not interpret questions/negation or a command to send messages as a write. */
    public function recognizes(string $question): bool
    {
        $q = $this->normalize($question);
        if (preg_match('/(ثبت نکن|صادر نکن|ایجاد نکن|نمی خوام|نمی خواهم|چطور|چگونه|چجوری|آیا|چرا|راهنمای)/u', $q)) {
            return false;
        }
        return (bool) preg_match('/(?:^|\s)(?:دستور(?:\s+(?:کار|جدید|مدیریت|کاری|را|رو))*\s+(?:ثبت|ایجاد|صادر|ابلاغ)(?:\s+(?:کن|بکن|بزن|کنی))?|(?:ثبت|ایجاد|صدور)\s+(?:یک\s+|یه\s+)?دستور|دستور\s+بده|(?:به|برای)\s+.{1,80}\s+دستور\s+(?:بده|ثبت کن)|دستور\s+(?:به|برای)\s+.{1,80}\s+(?:(?:ثبت|صادر|ایجاد|ابلاغ)\s+کن|بده))/u', $q);
    }

    /**
     * Local, conservative conversion of a natural delegation into a draft request.
     * It never authorizes or sends a message; the existing preview still controls execution.
     */
    public function canonicalAssignment(string $message): ?string
    {
        $q=$this->normalize($message);
        if(mb_strlen($q)>1500 || preg_match('/(ثبت نکن|دستور نده|واگذار نکن|نگو|نمی خوام|نمی خواهم|چطور|چگونه|چجوری|آیا|چرا|پیامک|واتس|تلگرام|ایمیل|در بله|توی بله|[؟?])/u',$q)) return null;
        $q=preg_replace('/^(?:لطفا|لطفاً)\s+/u','',$q)??$q;
        $person='';$work='';
        if(preg_match('/^به\s+(.{2,100}?)\s+بگو(?:\s+که)?\s+(.{3,900})$/u',$q,$m)) {
            [$person,$work]=[$m[1],$m[2]];
        } elseif(preg_match('/^(.{3,900}?)\s+(?:رو|را)\s+به\s+(.{2,100}?)\s+(?:بسپار|واگذار کن)$/u',$q,$m)) {
            [$work,$person]=[$m[1],$m[2]];
        } elseif(preg_match('/^برای\s+(.{2,100}?)\s+(?:یه|یک)\s+کار\s+ثبت کن\s+(?:که\s+)?(.{3,900})$/u',$q,$m)) {
            [$person,$work]=[$m[1],$m[2]];
        }
        if($person===''||$work===''||preg_match('/^(?:وضعیت|چی شد|چه شد|کی|چند|کجاست|بپرس)(?:\s|$)/u',$work)) return null;
        return 'دستور ثبت کن برای '.trim($person).' که '.trim($work);
    }

    public function begin(User $actor, int $company, string $question = ''): array
    {
        abort_unless($this->allowed($actor, $company), 403);
        $draft = [
            'id'=>(string)Str::uuid(), 'revision'=>(string)Str::uuid(), 'actor'=>(int)$actor->id,
            'company'=>$company, 'expires'=>now()->addMinutes(30)->timestamp,
            'values'=>['confidential'=>false], 'date_hint'=>'', 'notice'=>'',
        ];
        $q = $this->normalize($question);
        if (preg_match('/(?:\sو\s|[؛;])(?:.*?)(?:گزارش (?:رو |را )?(?:بگو|بفرست)|پیامک بفرست|ارسال کن|حذف کن|تغییر بده)/u', $q)) {
            $draft['notice'] = 'درخواست ترکیبی است؛ اول فقط دستور تازه را آماده می‌کنیم. هیچ عملیات دیگری انجام نمی‌شود.';
            return $draft;
        }
        // Labelled fields can be provided in one turn, in any order.
        $this->applyLabels($actor, $draft, $question);
        // Common natural language: «دستور ثبت کن برای رضا احمدی که گزارش فروش را آماده کند تا فردا ساعت ۱۶».
        if (preg_match('/(?:برای|به)\s+(.{1,100}?)\s+(?:که|تا)\s+(.+)$/u', $q, $match)
            && !isset($draft['values']['route']) && !isset($draft['values']['title'])) {
            $target = trim(preg_replace('/\s+(?:دستور\s+)?(?:(?:ثبت|صادر|ایجاد|ابلاغ)\s+کن|بده)$/u','',$match[1])??$match[1]);
            $work = trim($match[2]);
            $date = '';
            if (preg_match('/\s+تا\s+((?:امروز|فردا|پس فردا|[0-9]{4}\/[0-9]{1,2}\/[0-9]{1,2}).*)$/u', $work, $ending, PREG_OFFSET_CAPTURE)) {
                $date = $ending[1][0];
                $work = trim(substr($work, 0, $ending[0][1]));
            }
            $draft['values']['route'] = str_contains($target,'کمیسیون') ? 'commission' : 'direct';
            $field = $draft['values']['route'] === 'commission' ? 'commission_id' : 'assigned_to';
            $target = preg_replace('/^کمیسیون\s+/u', '', $target) ?? $target;
            $this->apply($actor, $draft, $field, $target);
            if ($work !== '') {
                $draft['values']['title'] = Str::limit($work, 191, '');
                $draft['values']['description'] = $work;
            }
            if ($date !== '') $this->apply($actor, $draft, 'due_at', $date);
        } elseif (!isset($draft['values']['title']) && preg_match('/(?:ثبت|ایجاد|صادر|ابلاغ)\s+(?:کن|بکن|بزن)\s*(?:[:：]|که)\s*(.+)$/u', $q, $title)) {
            $draft['values']['title'] = Str::limit($title[1], 191, '');
            $draft['values']['description'] = $title[1];
        }
        return $draft;
    }

    public function valid(User $actor, int $company, mixed $draft): bool
    {
        return is_array($draft) && ($draft['actor']??null)===(int)$actor->id && ($draft['company']??null)===$company
            && is_string($draft['id']??null) && Str::isUuid($draft['id']) && is_string($draft['revision']??null)
            && ($draft['expires']??0)>now()->timestamp && $this->allowed($actor,$company);
    }

    public function stage(array $draft): string
    {
        if (isset($draft['editing'])) return $draft['editing'];
        $values = $draft['values'];
        foreach (['title','description','expected_result','route'] as $field) {
            if (empty($values[$field])) return $field;
        }
        if ($values['route']==='commission') {
            if (empty($values['commission_id'])) return 'commission_id';
        } elseif (empty($values['assigned_to'])) return 'assigned_to';
        if (!array_key_exists('due_at',$values) || ($values['route']==='direct' && !$values['due_at'])) return 'due_at';
        if (empty($values['priority'])) return 'priority';
        if (!empty($draft['invalid'])) return (string)array_key_first($draft['invalid']);
        return 'ready';
    }

    public function prompt(array $draft): string
    {
        $prefix = $draft['notice'] ? $draft['notice'].' ' : '';
        $stage = $this->stage($draft);
        $prompt = match ($stage) {
            'title'=>'عنوان کوتاه دستور چه باشد؟',
            'description'=>'دقیقاً چه کاری باید انجام شود؟ شرح کار را بنویسید.',
            'expected_result'=>'چه خروجی یا گزارش مشخصی معیار تحویل این کار است؟',
            'route'=>'دستور را مستقیم به یک مسئول می‌دهید یا برای بررسی به کمیسیون می‌فرستید؟',
            'assigned_to'=>'مسئول اصلی کیست؟ نام کامل را بنویسید یا از افراد مجاز انتخاب کنید.',
            'commission_id'=>'کدام کمیسیون مقصد است؟ نام دقیق را وارد یا انتخاب کنید.',
            'due_at'=>($draft['date_hint'] ? 'ساعت دقیق برای '.$draft['date_hint'].' را بفرمایید. ' : 'مهلت دقیق را وارد کنید؛ مثلاً فردا ساعت 16:30 یا تاریخ شمسی به همراه ساعت. ')
                .($draft['values']['route']==='commission' ? 'اگر مهلت را کمیسیون تعیین می‌کند، گزینه مربوط را بزنید.' : ''),
            'priority'=>'اولویت دستور را مشخص کنید: عادی، مهم، فوری یا بحرانی.',
            'department_id'=>'واحد مربوط را انتخاب کنید یا «ندارد» بنویسید.',
            'supervisor_id'=>'ناظر را انتخاب کنید یا «ندارد» بنویسید.',
            'confidential'=>'دستور محرمانه است یا غیرمحرمانه؟',
            default=>'همه اطلاعات لازم آماده است. جزئیات را بررسی کنید؛ تنها با تأیید نهایی، دستور واقعاً ثبت می‌شود. در صورت نیاز می‌توانید هر بخش را اصلاح کنید.',
        };
        return $prefix.$prompt;
    }

    /** Returns only currently scoped options, not guessed candidates from AI. */
    public function choices(User $actor, int $company, string $field): array
    {
        if (!$this->allowed($actor,$company)) return [];
        return match($field) {
            'route'=>self::ROUTES,
            'priority'=>self::PRIORITIES,
            'confidential'=>['0'=>'عادی (غیرمحرمانه)','1'=>'محرمانه'],
            'department_id'=>Department::where('company_id',$company)->orderBy('name')->pluck('name','id')->all(),
            'commission_id'=>SecretariatCommission::where('company_id',$company)->where('is_active',true)
                ->whereHas('template',fn($q)=>$q->where('is_active',true))->orderBy('name')->pluck('name','id')->all(),
            'assigned_to','supervisor_id'=>SecretariatMembership::where('company_id',$company)->where('is_active',true)
                ->where('user_id','!=',$actor->id)->whereHas('user',fn($q)=>$q->where('is_active',true))
                ->with('user:id,name,department_id','user.department:id,name,company_id')->get()
                ->sortBy(fn($m)=>$m->user->name)->mapWithKeys(fn($m)=>[$m->user_id=>$m->user->name.' — '.((int)$m->user->department?->company_id===$company ? $m->user->department->name : 'بدون واحد این سازمان').' · #'.$m->user_id])->all(),
            default=>[],
        };
    }

    public function advance(User $actor, int $company, array $draft, string $answer): array
    {
        abort_unless($this->valid($actor,$company,$draft),403);
        $draft['notice']='';
        $text = trim($answer);
        $normalized = $this->normalize($text);
        if (preg_match('/^(لغو(?: دستور)?|بی خیال|انصراف|کنسل(?: کن)?|شروع از اول|ثبت نکن|دستور ثبت نکن|نمی خوام ثبت بشه|نمی خواهم ثبت شود)[.!؟?]*$/u',$normalized)) {
            $draft['cancelled']=true;
        } elseif (!$this->applyLabels($actor,$draft,$text)) {
            $field = $this->stage($draft);
            if ($field==='ready') {
                $draft['notice']='قبل از صدور، با دکمهٔ تأیید نهایی اقدام کنید. برای تغییر بنویسید «اصلاح عنوان: ...» یا «اصلاح مسئول: ...».';
            } else {
                $this->apply($actor,$draft,$field,$text);
            }
        }
        return $this->renew($draft);
    }

    private function renew(array $draft): array
    {
        $draft['revision']=(string)Str::uuid();
        $draft['expires']=now()->addMinutes(30)->timestamp;
        return $draft;
    }

    public function edit(User $actor,int $company,array $draft,string $field): array
    {
        abort_unless($this->valid($actor,$company,$draft),403);
        abort_unless(isset(self::LABELS[$field]),422);
        if ($field==='assigned_to') abort_unless(($draft['values']['route']??null)==='direct',422);
        if ($field==='commission_id') abort_unless(($draft['values']['route']??null)==='commission',422);
        $draft['editing']=$field;
        $draft['notice']='';
        return $this->renew($draft);
    }

    public function choose(User $actor, int $company, array $draft, string $field, string $choice): array
    {
        abort_unless($this->valid($actor,$company,$draft),403);
        $options=$this->choices($actor,$company,$field);
        abort_unless($field===$this->stage($draft) && array_key_exists($choice,$options),422);
        return $this->advance($actor,$company,$draft,$field.': '.$choice);
    }

    private function applyLabels(User $actor,array &$draft,string $answer): bool
    {
        $fields = array_flip(self::LABELS) + ['شرح'=>'description','نتیجه'=>'expected_result','تاریخ'=>'due_at','نحوه ارجاع'=>'route','مسئول اجرا'=>'assigned_to','زمان'=>'due_at'];
        $fields += array_combine(array_keys(self::LABELS),array_keys(self::LABELS));
        // A label starts a new field only after a separator, not inside a work description.
        $parts=preg_split('/[؛;\r\n]+/u', $answer)?:[];
        $parsed=[];
        foreach($parts as $part) {
            if (preg_match('/^\s*(?:اصلاح|تغییر|ثبت)?\s*([^:：]{1,28})[:：]\s*(.+)$/us',$part,$m)) {
                $field=$fields[$this->normalize($m[1])]??null;
                if ($field!==null) {
                    $parsed[$field]=trim($m[2]);
                }
            }
        }
        if (isset($parsed['route'])) { $this->apply($actor,$draft,'route',$parsed['route']); unset($parsed['route']); $matched=true; }
        else $matched=(bool)$parsed;
        foreach ($parsed as $field=>$value) $this->apply($actor,$draft,$field,$value);
        return $matched;
    }

    private function apply(User $actor, array &$draft, string $field, string $answer): void
    {
        $prior=$draft['notice'];
        $draft['notice']='';
        $this->applyValue($actor,$draft,$field,$answer);
        if ($draft['notice']!=='') {
            // Invalid correction may never leave a previously complete preview issuable.
            $errorField=$field;
            if (($field==='assigned_to' && ($draft['values']['route']??null)==='commission') ||
                ($field==='commission_id' && ($draft['values']['route']??null)==='direct')) $errorField='route';
            $draft['invalid'][$errorField]=$draft['notice'];
        } else {
            unset($draft['invalid'][$field]);
            if (isset($draft['editing']) && $draft['editing']===$field) unset($draft['editing']);
            $draft['notice']=$prior;
        }
    }

    private function applyValue(User $actor, array &$draft, string $field, string $answer): void
    {
        $q=$this->normalize($answer);
        $company=$draft['company'];
        $v=&$draft['values'];
        if (in_array($field,['title','description','expected_result'],true)) {
            $limit=$field==='title'?191:($field==='description'?12000:6000);
            if ($q==='' || mb_strlen($answer)>$limit) { $draft['notice']='متن این بخش معتبر نیست یا بیش از اندازه طولانی است.'; return; }
            $v[$field]=trim($answer); return;
        }
        if ($field==='route') {
            $choice=match(true) {
                in_array($q,['direct','مستقیم','مسئول اجرا','مستقیم به مسئول اجرا'],true)=>'direct',
                in_array($q,['commission','کمیسیون','ارجاع به کمیسیون'],true)=>'commission',
                default=>null,
            };
            if(!$choice) { $draft['notice']='فقط مسیر مستقیم یا کمیسیون را مشخص کنید.'; return; }
            if (($v['route']??null)!==$choice) unset($v['assigned_to'],$v['commission_id'],$draft['invalid']['assigned_to'],$draft['invalid']['commission_id']);
            $v['route']=$choice; return;
        }
        if ($field==='priority') {
            $choice = array_search($q, self::PRIORITIES,true);
            if ($choice===false && isset(self::PRIORITIES[$q])) $choice=$q;
            if ($choice===false) { $draft['notice']='این اولویت شناخته نشد.'; return; }
            $v[$field]=$choice; return;
        }
        if ($field==='confidential') {
            if (in_array($q,['1','بله','محرمانه'],true)) $v[$field]=true;
            elseif (in_array($q,['0','خیر','نه','عادی','غیرمحرمانه','غیر محرمانه'],true)) $v[$field]=false;
            else $draft['notice']='محرمانه یا غیرمحرمانه را مشخص کنید.';
            return;
        }
        if ($field==='due_at') {
            if (in_array($q,['بدون مهلت','کمیسیون تعیین کند','موعد را کمیسیون تعیین کند'],true) && ($v['route']??null)==='commission') {
                $v[$field]=null; $draft['date_hint']=''; return;
            }
            if (preg_match('/^(امروز|فردا|پس فردا|\d{4}\/\d{1,2}\/\d{1,2})$/u',$q)) {
                $draft['date_hint']=$q; $draft['notice']='روز مشخص شد؛ ساعت دقیق لازم است.'; return;
            }
            if ($draft['date_hint'] && preg_match('/^(?:ساعت\s*)?\d{1,2}(?::\d{2})?$/u',$q)) $q=$draft['date_hint'].' '.$q;
            try {
                $due=$this->parseDueDate($q);
                if (!Carbon::parse($due)->isFuture()) throw ValidationException::withMessages(['due_at'=>'مهلت باید در آینده باشد.']);
                $v[$field]=$due; $draft['date_hint']='';
            } catch (ValidationException $e) { $draft['notice']=$e->validator->errors()->first(); }
            return;
        }
        if (in_array($field,['assigned_to','supervisor_id','commission_id','department_id'],true)) {
            if (in_array($field,['supervisor_id','department_id'],true) && in_array($q,['ندارد','هیچ','بدون','حذف'],true)) { $v[$field]=null; return; }
            if ($field==='assigned_to' && ($v['route']??'direct')==='commission') {
                $draft['notice']='مسیر فعلی کمیسیون است؛ اگر مسئول مستقیم مدنظر است ابتدا مسیر را اصلاح کنید.'; return;
            }
            if ($field==='commission_id' && ($v['route']??'commission')==='direct') {
                $draft['notice']='برای ارجاع به کمیسیون ابتدا مسیر را اصلاح کنید.'; return;
            }
            $options=$this->choices($actor,$company,$field);
            $matches=[];
            if (ctype_digit($q)&&isset($options[(int)$q])) $matches=[(int)$q];
            else foreach ($options as $id=>$name) {
                $plain=explode(' — ',$name,2)[0];
                if ($this->normalize($name)===$q || $this->normalize($plain)===$q) $matches[]=(int)$id;
            }
            if (count($matches)===1) { $v[$field]=$matches[0]; return; }
            $draft['notice']=count($matches)>1?'چند نفر یا مقصد با این نام وجود دارند؛ گزینه دقیق را انتخاب کنید.':'نام در گزینه‌های فعال و مجاز همین سازمان پیدا نشد؛ نام کامل را وارد یا از گزینه‌ها انتخاب کنید.';
            return;
        }
    }

    public function parseDueDate(string $q): string
    {
        $q=$this->normalize($q);
        $q=preg_replace('/\s+ساعت\s*/u',' ',$q)??$q;
        if (preg_match('/^(امروز|فردا|پس فردا)\s+(\d{1,2})(?::(\d{2}))?$/u',$q,$m)) {
            $hour=(int)$m[2];$min=(int)($m[3]??0);
            if($hour>23||$min>59) throw ValidationException::withMessages(['due_at'=>'ساعت معتبر نیست.']);
            $days=['امروز'=>0,'فردا'=>1,'پس فردا'=>2][$m[1]];
            return now('Asia/Tehran')->addDays($days)->setTime($hour,$min,0)->toIso8601String();
        }
        if (preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})\s+(\d{1,2})(?::(\d{2}))?$/u',$q,$m)) {
            return DirectiveDates::parse(sprintf('%04d/%02d/%02d %02d:%02d',$m[1],$m[2],$m[3],$m[4],$m[5]??0),'due_at');
        }
        throw ValidationException::withMessages(['due_at'=>'تاریخ و ساعت دقیق را بنویسید؛ مثلاً فردا ساعت 16:30 یا ۱۴۰۵/۱۰/۱۰ ۱۶:۳۰.']);
    }

    public function preview(User $actor, int $company, array $draft): array
    {
        abort_unless($this->valid($actor,$company,$draft),403);
        $v=$draft['values'];$rows=[];
        $v += ['department_id'=>null,'supervisor_id'=>null];
        foreach (self::LABELS as $field=>$label) {
            if (!array_key_exists($field,$v)) continue;
            $value=$v[$field];
            if (in_array($field,['assigned_to','supervisor_id','commission_id','department_id'],true)) {
                $value=$value ? ($this->choices($actor,$company,$field)[$value]??'دیگر معتبر نیست؛ اصلاح کنید'):'—';
            } elseif ($field==='route') $value=self::ROUTES[$value]??'—';
            elseif ($field==='priority') $value=self::PRIORITIES[$value]??'—';
            elseif ($field==='confidential') $value=$value?'محرمانه':'غیرمحرمانه';
            elseif ($field==='due_at') $value=$value?Jalalian::fromCarbon(Carbon::parse($value)->timezone('Asia/Tehran'))->format('Y/m/d H:i'):'تعیین در کمیسیون';
            $rows[]=compact('label','value','field');
        }
        return $rows;
    }

    /** Exactly once for the prepared operation even when two confirmation requests race. */
    public function execute(User $actor,int $company,array $draft): ManagementDirective
    {
        abort_unless($this->valid($actor,$company,$draft) && $this->stage($draft)==='ready' && !($draft['cancelled']??false),403);
        return DB::transaction(function () use ($actor,$company,$draft): ManagementDirective {
            $fresh=User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->allowed($fresh,$company),403);
            $id=$draft['id'];
            $existing=ManagementDirective::where('public_id',$id)->first();
            if($existing) {
                abort_unless((int)$existing->company_id===$company && (int)$existing->issued_by===(int)$fresh->id,403);
                return $existing;
            }
            $v=$draft['values'];$commission=$v['route']==='commission';
            $data=array_intersect_key($v,array_flip(['title','description','expected_result','assigned_to','supervisor_id','department_id','priority','confidential','due_at']));
            $data['company_id']=$company;
            if ($commission) unset($data['assigned_to']);
            $directive=app(DirectiveCreator::class)->create($fresh,$data,!$commission,$id);
            if ($commission) {
                $target=SecretariatCommission::whereKey($v['commission_id'])->where('company_id',$company)->where('is_active',true)
                    ->whereHas('template',fn($q)=>$q->where('is_active',true))->first();
                if(!$target) throw ValidationException::withMessages(['commission_id'=>'کمیسیون مقصد دیگر معتبر نیست.']);
                app(CommissionAgenda::class)->queue($fresh,$directive,$target);
            }
            return $directive->fresh();
        },3);
    }
}
