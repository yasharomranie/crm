<x-filament-panels::page>
    <div class="secretariat-app" dir="rtl" data-secretariat-page="assistant">
        @include('filament.pages.partials.secretariat-mobile-styles')
        <div class="sm-content">
<div class="sm-chat-page" dir="rtl">
@include('filament.pages.partials.secretariat-agent-styles')
@php
$validCompany = $operations !== null;
$counts = $operations['counts'] ?? [];
$latest = $history ? end($history) : null;
$questions = \App\Domain\ManagementSecretariat\SecretariatConversation::QUESTIONS;
@endphp
<div class="sa-shell" x-data="{ rail: false, settings: false, operationsOpen: false, mood: 'idle', timer: null, react(state) { clearTimeout(this.timer); this.mood = state; if (['listening','success','concerned','answered'].includes(state)) this.timer = setTimeout(() => { this.mood = 'idle' }, state === 'success' ? 3500 : 2400) } }" x-on:secretariat-agent-reply.window="react($event.detail.state || 'idle')" x-on:keydown.escape.window="rail = false; settings = false; operationsOpen = false" x-on:secretariat-agent-typing.window="react('listening')">
    <button class="sa-overlay" type="button" x-cloak x-show="rail || settings || operationsOpen" x-on:click="rail = false; settings = false; operationsOpen = false" aria-label="بستن پنل"></button>
    <aside class="sa-rail" :class="{ 'sa-rail-open': rail }" aria-label="تاریخچه گفت‌وگو">
        <div class="sa-rail-head"><strong>گفت‌وگوهای من</strong><button class="sa-icon sa-close" type="button" x-on:click="rail = false" aria-label="بستن تاریخچه">×</button></div>
        <button class="sa-new" type="button" wire:click="newConversation" x-on:click="rail = false; react('idle')" wire:loading.attr="disabled" @disabled(!$validCompany)>＋ گفت‌وگوی تازه</button>
        @forelse(array_reverse($history,true) as $index=>$entry)
            <button type="button" class="sa-history" wire:key="history-{{ $index }}" wire:click="revisit({{ $index }})" x-on:click="rail = false" wire:loading.attr="disabled">{{ \Illuminate\Support\Str::limit($entry['asked'],80) }}</button>
        @empty
            <p class="sa-muted">گفت‌وگوی تازه‌ای را آغاز کنید.</p>
        @endforelse
        <p class="sa-muted sa-note">پرسش‌ها در همین نشست مرورگر نگهداری می‌شوند. گزارش قبلی با دسترسی و داده فعلی دوباره تهیه می‌شود.</p>
    </aside>
    <main class="sa-main">
        <header class="sa-header">
            <button type="button" class="sa-icon sa-mobile-history" x-on:click="rail = true" :aria-expanded="rail" aria-label="تاریخچه گفت‌وگو"><x-heroicon-o-bars-3 class="sa-header-icon" aria-hidden="true" /></button>
            <div class="sa-avatar" aria-hidden="true" wire:key="secretariat-persistent-mascot" :data-mood="mood" wire:loading.class="sa-busy" wire:target="ask,quickQuestion,revisit,prepareFollowup,confirmFollowup,confirmDailyReport,startDirective,selectDirectiveOption,editDirectiveField,confirmDirective,cancelDirective,deferDirectiveDue,chooseTargetDirective,prepareTargetFollowup,chooseWorkDirective,chooseWorkAssignee,attachWorkEvidence,editWorkField,confirmWork,cancelWork,startWorkAction,startWorkActionFor">
                <div class="sa-face-stack">
                    @foreach(['idle'=>'mascot-triangle-v1.webp','listening'=>'mascot-triangle-listening-v1.webp','thinking'=>'mascot-triangle-thinking-v1.webp','working'=>'mascot-triangle-working-v1.webp','success'=>'mascot-triangle-success-v1.webp','concerned'=>'mascot-triangle-concerned-v1.webp'] as $face=>$assetFile)
                    <img class="sa-face sa-face-{{ $face }}" src="{{ asset('icons/'.$assetFile) }}" alt="" width="84" height="84" loading="eager" decoding="async" wire:key="dabir-face-{{ $face }}">
                    @endforeach
                    <span class="sa-work-flag" style="display:none" wire:loading wire:target="confirmFollowup,confirmDailyReport,confirmDirective,confirmWork"></span>
                </div>
            </div>
            <div class="sa-identity"><strong>دبیر هوشمند</strong>
                <span wire:loading.remove wire:target="ask,quickQuestion,revisit,prepareFollowup,confirmFollowup,confirmDailyReport,startDirective,selectDirectiveOption,editDirectiveField,confirmDirective,cancelDirective,deferDirectiveDue,chooseTargetDirective,prepareTargetFollowup,chooseWorkDirective,chooseWorkAssignee,attachWorkEvidence,editWorkField,confirmWork,cancelWork,startWorkAction,startWorkActionFor" role="status"><i class="sa-online-dot"></i><span x-text="({idle:'آماده‌ام، در کنارتان هستم',listening:'گوش می‌دهم…',waiting:'منتظر تأیید شما',success:'انجام شد!',concerned:'نیاز به توجه شما',answered:'پاسخ آماده است'})[mood] || 'آماده‌ام'">آماده‌ام</span></span>
                <span style="display:none" wire:loading wire:target="ask,quickQuestion,revisit,prepareFollowup,startDirective,selectDirectiveOption,editDirectiveField,cancelDirective,deferDirectiveDue,chooseTargetDirective,prepareTargetFollowup,chooseWorkDirective,chooseWorkAssignee,attachWorkEvidence,editWorkField,confirmWork,cancelWork,startWorkAction,startWorkActionFor" role="status">در حال بررسی درخواست…</span>
                <span style="display:none" wire:loading wire:target="confirmFollowup,confirmDailyReport,confirmDirective,confirmWork" role="status">در حال انجام عملیات تأییدشده…</span>
            </div>
            <div class="sa-header-actions"><button class="sa-icon" type="button" x-on:click="settings = !settings; operationsOpen = false" :aria-expanded="settings" aria-label="تنظیمات و محدوده سازمان"><x-heroicon-o-cog-6-tooth class="sa-header-icon" aria-hidden="true" /></button><button class="sa-icon" type="button" x-on:click="operationsOpen = !operationsOpen; settings = false" :aria-expanded="operationsOpen" aria-label="میز عملیات دبیر"><x-heroicon-o-ellipsis-horizontal class="sa-header-icon" aria-hidden="true" /></button></div>
        </header>
        <div class="sa-scope" x-cloak x-show="settings || {{ $validCompany ? 'false' : 'true' }}">
            <div class="sa-drawer-title"><strong>محدوده گفت‌وگو</strong><button class="sa-icon sa-close" type="button" x-on:click="settings = false" aria-label="بستن تنظیمات">×</button></div>
            <label>سازمان <span class="sm-required">الزامی</span>
                <select wire:model.live="company" x-on:change="react('idle')"><option value="">انتخاب سازمان</option>@foreach($companies as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
            </label>
            <details class="sa-filters"><summary>محدوده گزارش</summary>
                <div class="sa-filter-grid">
                    <label>واحد<select wire:model="department"><option value="">همه واحدهای مجاز</option>@foreach($choices['department'] as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                    <label>مسئول<select wire:model="assignee"><option value="">همه مسئولان مجاز</option>@foreach($choices['assignee'] as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                    <label>بازه ثبت دستور<select wire:model="period"><option value="all">همه</option><option value="today">امروز</option><option value="week">این هفته</option><option value="month">این ماه</option></select></label>
                </div>
                <label class="sa-check"><input type="checkbox" wire:model="analyzeWithAi"> تحلیل تکمیلی مدل (فقط اعداد، بدون نام و متن)</label>
            </details>
        </div>
        <section class="sa-transcript" aria-label="گفت‌وگو" aria-live="polite" x-data x-ref="transcript" x-on:secretariat-agent-reply.window="$nextTick(() => { $el.scrollTop = $el.scrollHeight })">
            @if(!$latest)
            <div class="sa-welcome">
                <img src="{{ asset('icons/mascot-triangle-v1.webp') }}" alt="" class="sa-hero">
                <span class="sa-greeting">سلام، خوش آمدید! ✨</span><h2>امروز چطور کمکتان کنم؟</h2>
                <p>من کنار شما هستم تا کارها از قلم نیفتند. @if($canCreateDirective) دستور تازه‌تان را به زبان خودتان بگویید؛ من اطلاعات لازم را یک‌به‌یک می‌پرسم. @endif درباره پیگیری‌ها یا گزارش‌ها هم می‌توانید بپرسید؛ مثلاً «وضعیت دستور: عنوان دقیق» یا «پیگیری دستور: عنوان دقیق». @if($canWork) برای کارهای خودتان بنویسید «گزارش پیشرفت دستور: عنوان دقیق» یا «درخواست تمدید دستور: عنوان دقیق». @endif</p>
                @if($entryBriefing)
                <div class="sa-evidence" aria-label="اولویت‌های فعلی شما">
                    <strong>در کارتابل فعلی شما این موارد نیازمند اقدام‌اند:</strong>
                    <div class="sa-quick">
                        @foreach($entryBriefing as $entry)
                        <button type="button" wire:click="startWorkAction('{{ $entry['kind'] }}')" wire:loading.attr="disabled">{{ $entry['count'] }} {{ $entry['label'] }}</button>
                        @endforeach
                    </div>
                    <small class="sa-muted">شمارش زنده از وضعیت مجاز شما؛ هنوز هیچ عملیاتی انجام نشده است.</small>
                </div>
                @endif
                <div class="sa-quick">
                    @if($canCreateDirective)<button type="button" wire:click="startDirective" wire:loading.attr="disabled">＋ ثبت دستور با دبیر</button>@endif
                    @foreach($workActionOptions as $kind=>$label)<button type="button" wire:click="startWorkAction('{{ $kind }}')" wire:loading.attr="disabled">{{ $label }}</button>@endforeach
                    @foreach(['overdue'=>'دستورهای عقب‌افتاده','review'=>'منتظر تصمیم من','without_report'=>'بدون گزارش','operations'=>'وضعیت پیگیری خودکار','commission'=>'وضعیت کمیسیون‌ها','all'=>'خلاصه عملکرد','daily'=>'برنامه گزارش روزانه'] as $key=>$label)
                    <button type="button" wire:click="quickQuestion('{{ $key }}')" wire:loading.attr="disabled" @disabled(!$validCompany)>{{ $label }} <x-heroicon-o-arrow-up-left class="sa-quick-icon" aria-hidden="true" /></button>
                    @endforeach
                </div>
            </div>
            @endif
            @if($validCompany && count($history)>1)
                @foreach(array_slice($history,0,-1,true) as $index=>$previous)
                    <div class="sa-user-msg"><small>شما</small><p>{{ $previous['asked'] }}</p></div>
                    <div class="sa-agent-msg sa-prior"><div class="sa-agent-label"><img src="{{ asset('icons/mascot-triangle-v1.webp') }}" alt=""> <strong>دبیر هوشمند</strong></div>@if(in_array($previous['mode']??null,['directive','work'],true))<p>{{ $previous['reply'] ?? 'مرحله قبلی ثبت دستور؛ اجرای مجدد خودکار ندارد.' }}</p>@else<p class="sa-muted">گفت‌وگوی قبلی؛ برای مشاهده نتیجه با داده و مجوز فعلی دوباره بررسی کنید.</p><button class="sa-history" type="button" wire:click="revisit({{ $index }})" wire:loading.attr="disabled">بررسی دوباره</button>@endif</div>
                @endforeach
            @endif
            @if($validCompany && $latest)
                <div class="sa-user-msg"><small>شما</small><p>{{ $latest['asked'] }}</p></div>
                @if(!$reply && !in_array($latest['mode']??null,['directive','work'],true))
                    <button class="sa-history" type="button" wire:click="revisit({{ count($history)-1 }})" wire:loading.attr="disabled">بررسی دوباره آخرین درخواست</button>
                @endif
                @if($reply)
                <article class="sa-agent-msg">
                    <div class="sa-agent-label"><img src="{{ asset('icons/mascot-triangle-v1.webp') }}" alt=""> <strong>دبیر هوشمند</strong></div>
                    <p>{{ $reply }}</p>
                    @include('filament.pages.partials.secretariat-directive-chat')
                    @include('filament.pages.partials.secretariat-target-chat')
                    @include('filament.pages.partials.secretariat-work-chat')
                    @if($scopeChanged)<p role="alert">محدوده دسترسی تغییر کرده است. گزارش تازه‌ای درخواست کنید.</p>@endif
                    @if($result)
                        <p>{{ $result['summary'] }}</p>
                        <small class="sa-muted">محدوده: {{ $result['scopeNote'] }} | بازه ثبت: {{ ['all'=>'همه','today'=>'امروز','week'=>'این هفته','month'=>'این ماه'][$askedPeriod] ?? 'همه' }}</small>
                        @foreach($result['scopeWarnings'] as $warning)<p role="alert" class="sa-warning">{{ $warning }}</p>@endforeach
                        @if(!($result['scopeAmbiguous']??false))
                        @if($result['focus']==='all')
                        <div class="sa-kpis">
                            @foreach(['overdue'=>'معوق','review'=>'منتظر تأیید شما','blocked'=>'دارای مانع','without_report'=>'بدون گزارش'] as $key=>$label)
                            <div><strong>{{ $result['metrics'][$key] }}</strong><span>{{ $label }}</span></div>
                            @endforeach
                        </div>
                        @else
                        <div class="sa-direct-count"><strong>{{ $result['matching'] }}</strong><span>{{ $result['label'] }}</span></div>
                        @endif
                        @if(!empty($result['groups']))
                        <div class="sa-evidence"><strong>تفکیک موارد منطبق</strong>@foreach($result['groups'] as $group)<div class="sa-op-row"><span>{{ $group['name'] }}</span><strong>{{ $group['total'] }}</strong></div>@endforeach</div>
                        @endif
                        @if($result['focus']==='commission')<div class="sa-evidence">@foreach($result['snapshot']['commissions'] as $entry)<p>{{ $entry->commission?->name }}: {{ $entry->queued_count }} در صف، {{ $entry->attached_count }} در جلسه، {{ $entry->final_count }} نهایی</p>@endforeach</div>@endif
                        <details class="sa-evidence"><summary>دستورهای مرتبط ({{ $result['rows']->count() }} از {{ $result['matching'] }} مورد)</summary>
                            @forelse($result['rows'] as $row)
                            <div class="sa-record"><strong>{{ $row->title }}</strong><span>{{ $row->status->label() }} · {{ $row->assignee?->name ?? 'بدون مسئول' }}</span><small>موعد: {{ $row->due_at ? \Morilog\Jalali\Jalalian::fromCarbon($row->due_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d H:i') : '—' }} | {{ $row->public_id }}</small>
                            @if($canFollowup && $row->assignee && in_array($row->status->value,\App\Domain\ManagementSecretariat\SecretariatAgentFollowup::ACTIVE,true))
                            <button class="sa-history" type="button" wire:click="prepareFollowup('{{ $row->public_id }}')" wire:loading.attr="disabled">درخواست پیگیری داخلی</button>
                            @endif
                            </div>
                            @empty<p class="sa-muted">دستور منطبق موجود نیست.</p>@endforelse
                        </details>
                        @endif
                        @if($suggestion && $aiStatus==='ai')
                        <div class="sa-model"><strong>تحلیل تکمیلی مدل</strong><p style="white-space:pre-wrap">{{ $suggestion }}</p></div>
                        @elseif($aiStatus!=='not_requested')
                        <p class="sa-warning">{{ ['ambiguous_scope'=>'ابتدا محدوده گزارش را مشخص کنید.','provider_unavailable'=>'ارائه‌دهنده هوش مصنوعی فعال نیست.','policy_disabled'=>'سیاست تحلیل آماری سازمان غیرفعال است.','global_cap'=>'سقف مصرف مدل پر شده است.','limit_or_policy'=>'سقف روزانه یا سیاست سازمان اجازه تحلیل مدل را نداد.','provider_failed'=>'ارتباط با مدل موفق نشد.','empty'=>'مدل پاسخی ارائه نکرد.'][$aiStatus] ?? 'تحلیل مدل در دسترس نبود.' }} گزارش بالا از داده واقعی سیستم تهیه شده است.</p>
                        @endif
                        @if($previewVisible)
                        <div class="sa-model"><strong>پیش‌نمایش پیگیری</strong><p>دستور: {{ $followupPreview['title'] }}<br>گیرنده: {{ $followupPreview['recipient'] }}<br>ارسال فقط در کارتابل داخلی، در ساعات مجاز و حداکثر یک بار در روز برای همین دستور.</p>
                            <div class="sa-quick"><button type="button" wire:click="confirmFollowup" wire:loading.attr="disabled">تأیید و ثبت یادآوری</button><button type="button" wire:click="cancelFollowup" wire:loading.attr="disabled">لغو</button></div>
                        </div>
                        @endif
                        <div class="sa-quick sa-follow"><button type="button" wire:click="quickQuestion('operations')" wire:loading.attr="disabled">وضعیت پیگیری</button><button type="button" wire:click="quickQuestion('review')" wire:loading.attr="disabled">تصمیم‌های من</button></div>
                    @endif
                    @if($followupDesk)
                        @include('filament.pages.partials.secretariat-followup-desk',['desk'=>$followupDesk])
                    @endif
                    @if($latest['mode']==='schedule' && $scheduleCompany===$company)
                        <div class="sa-model"><strong>پیش‌نمایش عملیات واقعی</strong><p>خلاصه کل دستورهای مجاز سازمان، هر روز ساعت ۰۸:۰۰ تهران، فقط در کارتابل خودتان. در صورت اجرای زمان‌بندی سرور پس از ساعت ۸ ممکن است اولین گزارش همین امروز ایجاد شود. بله، پیامک و مدل خارجی خاموش می‌مانند.</p>
                            <div class="sa-quick"><button type="button" wire:click="confirmDailyReport" wire:loading.attr="disabled">تأیید و فعال‌سازی</button><button type="button" wire:click="cancelDailyReport" wire:loading.attr="disabled">لغو</button></div>
                        </div>
                    @endif
                    @if($latest['mode']==='action')
                    <div class="sa-quick sa-follow">
                        @if(\App\Filament\Pages\ManagementDirectiveCreate::canAccess())<a href="{{ \App\Filament\Pages\ManagementDirectiveCreate::getUrl() }}">ثبت دستور</a>@endif
                        @if(\App\Filament\Pages\ManagementSecretariatReports::canAccess())<a href="{{ \App\Filament\Pages\ManagementSecretariatReports::getUrl() }}">تنظیم گزارش دوره‌ای</a>@endif
                    </div>
                    @endif
                </article>
                @endif
            @endif
            <div class="sa-loading" style="display:none" wire:loading wire:target="ask,quickQuestion,revisit,prepareFollowup,confirmFollowup,confirmDailyReport,startDirective,selectDirectiveOption,editDirectiveField,confirmDirective,cancelDirective,deferDirectiveDue,chooseTargetDirective,prepareTargetFollowup,chooseWorkDirective,chooseWorkAssignee,attachWorkEvidence,editWorkField,confirmWork,cancelWork,startWorkAction,startWorkActionFor" role="status"><i></i><i></i><i></i><span>در حال بررسی…</span></div>
        </section>
        <div class="sa-bottom">
        @if($latest && $validCompany && !$draft && !$workDraft)<div class="sa-suggestions">@if($canCreateDirective)<button type="button" wire:click="startDirective" wire:loading.attr="disabled">＋ دستور تازه</button>@endif @foreach($workActionOptions as $kind=>$label)<button type="button" wire:click="startWorkAction('{{ $kind }}')" wire:loading.attr="disabled">{{ $label }}</button>@endforeach<button type="button" wire:click="quickQuestion('overdue')" wire:loading.attr="disabled">کارهای عقب‌افتاده</button><button type="button" wire:click="quickQuestion('review')" wire:loading.attr="disabled">منتظر تصمیم من</button><button type="button" wire:click="quickQuestion('operations')" wire:loading.attr="disabled">پیگیری خودکار</button></div>@endif
        <form wire:submit="ask" class="sa-composer">
            <label for="sa-question" class="sa-sr">پیام شما به دبیر</label>
            <textarea id="sa-question" rows="1" wire:model="question" x-on:input="$dispatch('secretariat-agent-typing')" x-on:keydown.enter="if (!$event.shiftKey && !$event.isComposing && $el.value.trim() && !$el.form.querySelector('button[type=submit]').disabled) { $event.preventDefault(); $el.form.requestSubmit() }" maxlength="6000" placeholder="{{ ($draftStage || $workStage) ? 'پاسخ یا اصلاح را بنویسید…' : 'از دبیر هوشمند بپرسید…' }}" @disabled(!$validCompany)></textarea>
            <button type="submit" class="sa-send" wire:loading.attr="disabled" wire:target="ask,quickQuestion,revisit,confirmDirective,selectDirectiveOption,cancelDirective,startDirective,confirmWork,chooseWorkDirective,chooseWorkAssignee,attachWorkEvidence,cancelWork,startWorkActionFor" @disabled(!$validCompany) aria-label="ارسال پیام"><span aria-hidden="true">↑</span></button>
            @foreach($errors->all() as $error)<p role="alert" class="sa-warning">{{ $error }}</p>@endforeach
        </form>
        <p class="sa-muted sa-footer">از اطلاعات مجاز CRM استفاده می‌کنم؛ عملیات نیازمند تأیید شماست.</p>
        </div>
    </main>
    <aside class="sa-ops" x-cloak x-show="operationsOpen" aria-label="میز عملیات"><div class="sa-drawer-title"><h3>میز عملیات دبیر</h3><button class="sa-icon sa-close" type="button" x-on:click="operationsOpen = false" aria-label="بستن میز عملیات">×</button></div>
        <span class="sa-status {{ ($operations['enabled']??false) ? 'sa-on' : '' }}">{{ !$validCompany?'سازمان انتخاب نشده':(!$operations['available']?'زیرساخت نصب نشده':($operations['enabled']?'سیاست پیگیری فعال':'سیاست پیگیری خاموش')) }}</span>
        @if($validCompany && $operations['available'])
            <p class="sa-muted">کانال‌های تنظیم‌شده: {{ implode('، ',$operations['channels']) ?: 'هیچ‌کدام' }}</p>
            <h4>پیگیری‌های ثبت‌شده امروز</h4>
            @foreach(['pending'=>'در انتظار','sending'=>'در حال ارسال','accepted'=>'پذیرفته‌شده','attempted'=>'تلاش پوش','uncertain'=>'نامطمئن','skipped'=>'رد یا متوقف'] as $key=>$label)
            <div class="sa-op-row"><span>{{ $label }}</span><strong>{{ $counts[$key]??0 }}</strong></div>
            @endforeach
            @if($operations['last'])<small class="sa-muted">آخرین نتیجه ثبت‌شده: {{ \Morilog\Jalali\Jalalian::fromCarbon(\Illuminate\Support\Carbon::parse($operations['last'])->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</small>@endif
            <p class="sa-note sa-muted">فقط آمار دستورهای مجاز. پذیرش پیام به معنی دریافت روی دستگاه نیست.</p>
        @endif
        @if(\App\Filament\Pages\ManagementSecretariatReports::canAccess())<a class="sa-ops-link" href="{{ \App\Filament\Pages\ManagementSecretariatReports::getUrl() }}">برنامه گزارش و پیام‌رسان ←</a>@endif
        @if(\App\Filament\Pages\ManagementSecretariatDashboard::canAccess())<a class="sa-ops-link" href="{{ \App\Filament\Pages\ManagementSecretariatDashboard::getUrl() }}">داشبورد دستورها ←</a>@endif
    </aside>
</div>
</div>
@include('filament.pages.partials.secretariat-training-play',['trainingSection'=>'assistant'])
        </div>
        @include('filament.pages.partials.secretariat-mobile-nav',['active'=>'assistant'])
    </div>
</x-filament-panels::page>

