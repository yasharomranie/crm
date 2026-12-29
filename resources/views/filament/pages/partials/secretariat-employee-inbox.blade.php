<x-filament::section>
    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.75rem">
        <div>
            <h2 style="font-size:1.35rem;font-weight:700">دستورهای من</h2>
            <p class="text-sm text-gray-500">کارهای ارجاع‌شده به شما؛ ابتدا دستورهای فوری و مهم را بررسی کنید.</p>
        </div>
        @if(count($this->companies())>1)
            <label>سازمان <select wire:model.live="companyFilter" class="rounded-md dark:bg-gray-800"><option value="">همه سازمان‌های مجاز</option>@foreach($this->companies() as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
        @endif
    </div>
</x-filament::section>
<div class="sm-employee-filters" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,125px),1fr));gap:.5rem">
    @foreach(['active'=>'کارهای باز','new'=>'دستور جدید','working'=>'در حال انجام','review'=>'منتظر تأیید','history'=>'سوابق'] as $value=>$label)
        <button type="button" wire:key="inbox-filter-{{ $value }}" wire:click="setInboxFilter('{{ $value }}')" aria-pressed="{{ $this->inboxFilter===$value?'true':'false' }}" class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 shadow-sm" style="padding:.85rem;text-align:right;{{ $this->inboxFilter===$value?'outline:1px solid var(--sm-focus);outline-offset:-1px;background:var(--sm-selected);':'' }}">
            <span class="text-sm">{{ $label }}</span>
            <strong style="display:block;font-size:1.5rem;margin-top:.25rem;{{ $value==='new'&&$inbox['counts'][$value]>0?'color:#dc2626;':'' }}">{{ \Illuminate\Support\Number::toPersian($inbox['counts'][$value]) }}</strong>
        </button>
    @endforeach
</div>
@if($selected)
    @include('filament.pages.partials.secretariat-selected-directive',['directive'=>$selected])
@endif
<x-filament::section heading="فهرست دستورهای کاری">
    <div style="display:grid;gap:.75rem" id="secretariat-employee-list">
        @forelse($inbox['rows'] as $directive)
            @php($priority=['critical'=>'بحرانی','urgent'=>'فوری','important'=>'مهم','normal'=>'عادی'][$directive->priority]??'عادی')
            @php($priorityColor=match($directive->priority){'critical'=>'#b91c1c','urgent'=>'#c2410c','important'=>'#854d0e',default=>'#475569'})
            <article wire:key="employee-directive-{{ $directive->public_id }}" class="rounded-xl border border-gray-200 dark:border-gray-700" style="border-inline-start:4px solid {{ $priorityColor }};padding:1rem;display:grid;gap:.6rem;min-width:0">
                <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem">
                    <button class="text-primary-600 font-semibold text-start" type="button" wire:click="openDirective('{{ $directive->public_id }}')" style="font-size:1.05rem;overflow-wrap:anywhere">{{ $directive->title }}</button>
                    <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap">
                        <span style="font-size:.8rem;border:1px solid {{ $priorityColor }};border-radius:1rem;padding:.2rem .55rem">{{ $priority }}</span>
                        <span class="text-sm font-medium">{{ $directive->status->label() }}</span>
                    </div>
                </div>
                <div class="text-sm text-gray-500" style="display:flex;flex-wrap:wrap;gap:.5rem 1rem">
                    <span>صادرکننده: {{ $directive->issuer?->name ?? '—' }}</span>
                    <span>مهلت: {{ $directive->due_at?->toJalali() ?? 'بدون مهلت' }}</span>
                    @if($directive->isOverdue())<strong style="color:#dc2626">معوق</strong>@endif
                    @if($directive->progress>0)<span>پیشرفت: {{ \Illuminate\Support\Number::toPersian($directive->progress) }}٪</span>@endif
                </div>
                <div>
                    <x-filament::button size="sm" wire:click="openDirective('{{ $directive->public_id }}')">{{ match($directive->status->value){'issued'=>'مشاهده و اعلام دریافت','received'=>'مشاهده و شروع کار','in_progress','blocked','returned'=>'ادامه کار و ثبت گزارش',default=>'مشاهده جزئیات'} }}</x-filament::button>
                </div>
            </article>
        @empty
            <p class="text-gray-500" style="padding-block:1.5rem;text-align:center">در این بخش دستوری برای شما وجود ندارد.</p>
        @endforelse
    </div>
    <div style="display:flex;align-items:center;flex-wrap:wrap;gap:.5rem;margin-top:.75rem">
        @if($this->resultPage>1)<x-filament::button wire:click="previousResults" color="gray" size="sm">صفحه قبل</x-filament::button>@endif
        @if($this->resultPage*20<$inbox['matching'])<x-filament::button wire:click="nextResults" color="gray" size="sm">صفحه بعد</x-filament::button>@endif
        <span class="text-xs text-gray-500">{{ \Illuminate\Support\Number::toPersian($inbox['matching']) }} دستور</span>
    </div>
</x-filament::section>
@if($mySubtasks->isNotEmpty())
    <x-filament::section heading="زیرکارهای ارجاع‌شده به من">
        @foreach($mySubtasks as $subtask)
            <div wire:key="employee-subtask-{{ $subtask->id }}" style="padding:.75rem;border-bottom:1px solid #8883;display:grid;gap:.5rem">
                <strong>{{ $subtask->title }}</strong><span class="text-sm text-gray-500">مهلت: {{ $subtask->due_at?->toJalali() ?? '—' }}</span>
                @if($subtask->completed_at)<span>انجام شده</span>@else
                    <input wire:model="subtaskNotes.{{ $subtask->id }}" class="rounded-md dark:bg-gray-800" placeholder="نتیجه انجام">
                    <x-filament::button wire:click="completeWorkItem({{ $subtask->id }})" size="sm">ثبت نتیجه</x-filament::button>
                @endif
            </div>
        @endforeach
    </x-filament::section>
@endif
