<x-filament-panels::page>
<div class="secretariat-management-ui" dir="rtl">
@include('filament.pages.partials.secretariat-management-styles')
@include('filament.pages.partials.secretariat-agent-styles')
@php
$validCompany = $operations !== null;
$counts = $operations['counts'] ?? [];
$latest = $history ? end($history) : null;
$questions = \App\Domain\ManagementSecretariat\SecretariatConversation::QUESTIONS;
@endphp
<div class="sa-shell">
    <aside class="sa-rail" aria-label="تاریخچه گفت‌وگو">
        <div class="sa-rail-head"><strong>گفت‌وگوهای من</strong><span>این نشست</span></div>
        <button class="sa-new" type="button" wire:click="newConversation" wire:loading.attr="disabled" @disabled(!$validCompany)>＋ گفت‌وگوی تازه</button>
        @forelse(array_reverse($history,true) as $index=>$entry)
            <button type="button" class="sa-history" wire:key="history-{{ $index }}" wire:click="revisit({{ $index }})" wire:loading.attr="disabled">{{ \Illuminate\Support\Str::limit($entry['asked'],80) }}</button>
        @empty
            <p class="sa-muted">گفت‌وگوی تازه‌ای را آغاز کنید.</p>
        @endforelse
        <p class="sa-muted sa-note">پرسش‌ها در همین نشست مرورگر نگهداری می‌شوند. گزارش قبلی با دسترسی و داده فعلی دوباره تهیه می‌شود.</p>
    </aside>
    <main class="sa-main">
        <header class="sa-header">
            <div class="sa-avatar" aria-hidden="true" wire:key="secretariat-persistent-mascot" wire:loading.class="sa-is-thinking" wire:target="ask,quickQuestion,revisit,prepareFollowup,confirmFollowup,confirmDailyReport">
                <img class="sa-idle" src="{{ asset('icons/mascot-triangle-v1.webp') }}" alt="" width="58" height="58" loading="eager" decoding="async">
                <i class="sa-mascot-signal"><b></b><b></b><b></b></i>
            </div>
            <div class="sa-identity"><strong>دبیر هوشمند</strong><span wire:loading.remove wire:target="ask,quickQuestion,revisit">دستیار پیگیری مدیریت</span><span wire:loading wire:target="ask,quickQuestion,revisit" role="status">در حال بررسی درخواست…</span></div>
            <span class="sa-tag">FarsiWP</span>
        </header>
        <div class="sa-scope">
            <label>سازمان <span class="sm-required">الزامی</span>
                <select wire:model.live="company"><option value="">انتخاب سازمان</option>@foreach($companies as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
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
            <div class="sa-welcome {{ $latest ? 'sa-welcome-compact' : '' }}">
                <img src="{{ asset('icons/mascot-triangle-v1.webp') }}" alt="" class="sa-hero">
                <h2>سلام، چه کاری از دستم برمی‌آید؟</h2>
                <p>دستورهای نیازمند توجه را بررسی می‌کنم و گزارش واقعی محدوده مجاز شما را ارائه می‌دهم.</p>
                <div class="sa-quick">
                    @foreach(['overdue'=>'دستورهای عقب‌افتاده','review'=>'منتظر تصمیم من','without_report'=>'بدون گزارش','operations'=>'وضعیت پیگیری خودکار','commission'=>'وضعیت کمیسیون‌ها','all'=>'خلاصه عملکرد','daily'=>'برنامه گزارش روزانه'] as $key=>$label)
                    <button type="button" wire:click="quickQuestion('{{ $key }}')" wire:loading.attr="disabled" @disabled(!$validCompany)>{{ $label }} <span aria-hidden="true">↗</span></button>
                    @endforeach
                </div>
            </div>
            @if($validCompany && count($history)>1)
                @foreach(array_slice($history,0,-1,true) as $index=>$previous)
                    <div class="sa-user-msg"><small>شما</small><p>{{ $previous['asked'] }}</p></div>
                    <div class="sa-agent-msg sa-prior"><div class="sa-agent-label"><img src="{{ asset('icons/mascot-triangle-v1.webp') }}" alt=""> <strong>دبیر هوشمند</strong></div><p class="sa-muted">گفت‌وگوی قبلی؛ برای مشاهده نتیجه با داده و مجوز فعلی دوباره بررسی کنید.</p><button class="sa-history" type="button" wire:click="revisit({{ $index }})" wire:loading.attr="disabled">بررسی دوباره</button></div>
                @endforeach
            @endif
            @if($validCompany && $latest)
                <div class="sa-user-msg"><small>شما</small><p>{{ $latest['asked'] }}</p></div>
                @if(!$reply)
                    <button class="sa-history" type="button" wire:click="revisit({{ count($history)-1 }})" wire:loading.attr="disabled">بررسی دوباره آخرین درخواست</button>
                @endif
                @if($reply)
                <article class="sa-agent-msg">
                    <div class="sa-agent-label"><img src="{{ asset('icons/mascot-triangle-v1.webp') }}" alt=""> <strong>دبیر هوشمند</strong></div>
                    <p>{{ $reply }}</p>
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
                        <details class="sa-evidence" open><summary>دستورهای مرتبط ({{ $result['rows']->count() }} از {{ $result['matching'] }} مورد)</summary>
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
            <div class="sa-loading" wire:loading wire:target="ask,quickQuestion,revisit" role="status">● ● ● در حال بررسی اطلاعات…</div>
        </section>
        <form wire:submit="ask" class="sa-composer">
            <label for="sa-question" class="sa-sr">پیام شما به دبیر</label>
            <textarea id="sa-question" rows="2" wire:model="question" maxlength="500" placeholder="از دبیر هوشمند بپرسید…" @disabled(!$validCompany)></textarea>
            <button type="submit" class="sa-send" wire:loading.attr="disabled" wire:target="ask,quickQuestion,revisit" @disabled(!$validCompany)>ارسال <span aria-hidden="true">↑</span></button>
            @foreach($errors->all() as $error)<p role="alert" class="sa-warning">{{ $error }}</p>@endforeach
        </form>
        <p class="sa-muted sa-footer">پاسخ قطعی از اطلاعات CRM تهیه می‌شود. هیچ تغییر یا ارسال خارجی پنهانی انجام نمی‌گیرد.</p>
    </main>
    <aside class="sa-ops" aria-label="میز عملیات">
        <h3>میز عملیات دبیر</h3>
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
</x-filament-panels::page>
