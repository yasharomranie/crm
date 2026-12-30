<div class="sa-evidence">
    <strong>پرونده پیگیری مستقل</strong>
    <p class="sa-muted">{{ $desk['policy_enabled'] ? 'سیاست سازمان فعال است' : 'سیاست سازمان خاموش است؛ ارسال خودکار انجام نمی‌شود' }} · {{ $desk['within_window']?'داخل ساعات کاری':'خارج از ساعات مجاز' }}</p>
    @if($desk['heartbeat'])
        <p class="sa-muted">آخرین بررسی ثبت‌شده توسط موتور: {{ \Morilog\Jalali\Jalalian::fromCarbon(\Illuminate\Support\Carbon::parse($desk['heartbeat']['at'])->timezone('Asia/Tehran'))->format('Y/m/d H:i') }} · {{ $desk['heartbeat']['queued'] }} مورد جدید · {{ $desk['heartbeat']['errors'] }} خطا</p>
        @if($desk['heartbeat']['stale']??false)<p class="sa-warning">بیش از ۱۵ دقیقه از آخرین بررسی ثبت‌شده گذشته است؛ زمان‌بندی سرور را بررسی کنید.</p>@endif
    @else
        <p class="sa-warning">شاهد قابل نمایش از اجرای اخیر زمان‌بندی در دسترس نیست؛ فعال بودن سیاست به‌تنهایی اثبات اجرا نیست.</p>
    @endif
    <p>شروع پیگیری پس از {{ $desk['followup_hours'] }} ساعت بی‌پاسخی؛ ارجاع به مدیر پس از {{ $desk['escalation_hours'] }} ساعت، در اولین پنجره کاری مجاز و با رعایت سقف پیام. اولویت و مهلت دستور نیز بررسی می‌شود.</p>
    <div class="sa-kpis">
        @foreach(['agent_queued'=>'پیگیری خودکار ثبت‌شده امروز','agent_accepted'=>'پذیرفته‌شده','agent_pending'=>'در انتظار','agent_uncertain'=>'نامطمئن','agent_attempted'=>'تلاش پوش','agent_skipped'=>'متوقف یا رد شده','agent_failed'=>'ناموفق'] as $key=>$label)
            <div><strong>{{ $desk['counts'][$key] }}</strong><span>{{ $label }}</span></div>
        @endforeach
    </div>
    <small class="sa-muted">تعداد رکوردهای ارسال/کانال، نه تعداد دستور یکتا. پذیرش یا تلاش پوش به معنی مشاهده کاربر نیست.</small>
    <details class="sa-evidence" open><summary>{{ count($desk['cases']) }} پرونده اولویت‌دار از {{ $desk['open_total'] }} دستور باز مجاز</summary>
        @forelse($desk['cases'] as $case)
            <article class="sa-record">
                <strong>{{ $case['title'] }}</strong><span>{{ $case['status'] }} · {{ $case['assignee'] }}</span>
                <span>آخرین پاسخ مسئول: {{ $case['response_at'] ? \Morilog\Jalali\Jalalian::fromCarbon($case['response_at']->copy()->timezone('Asia/Tehran'))->format('Y/m/d H:i') : 'پاسخی در چرخه جاری ثبت نشده' }}</span>
                <span>آخرین اقدام دبیر: {{ $case['last_kind'] ? \App\Domain\ManagementSecretariat\FollowupPolicy::label($case['last_kind']) : 'هنوز ثبت نشده' }}
                    @if($case['last_state']) · {{ ['pending'=>'در انتظار','sending'=>'در حال ارسال','accepted'=>'پذیرفته‌شده','attempted'=>'تلاش شده','uncertain'=>'نامطمئن','skipped'=>'رد یا متوقف'][$case['last_state']]??$case['last_state'] }} @endif
                </span>
                @if($case['last_at'])<small>{{ \Morilog\Jalali\Jalalian::fromCarbon($case['last_at']->copy()->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</small>@endif
                <span>مرحله پیگیری: {{ ['waiting'=>'در مهلت پاسخ','followup'=>'نیازمند پیگیری','escalate'=>'نیازمند ارجاع','unknown'=>'زمان مبنا ثبت نشده'][$case['stage']]??'نامشخص' }}</span>
                <span>اقدامات قابل بررسی طبق سیاست: {{ $case['planned'] ? implode('، ',$case['planned']) : ($desk['policy_enabled']?'در حال حاضر اقدام منطبق ثبت نشده':'پیگیری خودکار خاموش') }}</span>
                <small>شناسه: {{ $case['public_id'] }}</small>
                @if(!empty($case['actions']))
                    <div class="sa-quick" aria-label="اقدامات مجاز این دستور">
                    @foreach($case['actions'] as $kind=>$label)
                        <button type="button" wire:click="startWorkActionFor('{{ $kind }}','{{ $case['public_id'] }}')" wire:loading.attr="disabled">{{ $label }}</button>
                    @endforeach
                    </div>
                @endif
            </article>
        @empty <p>دستور باز قابل مشاهده‌ای وجود ندارد.</p> @endforelse
    </details>
</div>