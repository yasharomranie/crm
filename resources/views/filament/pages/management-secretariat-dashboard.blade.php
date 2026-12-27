<x-filament-panels::page>
    <div dir="rtl" style="display:grid;gap:1rem">
        <x-filament::section>
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:1rem">
                <div>
                    <h2 style="font-size:1.25rem;font-weight:700">مرکز کنترل دستورات مدیریت</h2>
                    <p class="text-sm text-gray-500">آمار واقعی دستورات در محدوده مجاز شما</p>
                </div>
                <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
                    <label class="text-sm">سازمان
                        <select wire:model.live="companyFilter" class="rounded-md border-gray-300 dark:bg-gray-800">
                            <option value="">همه سازمان‌های مجاز</option>
                            @foreach ($this->companies() as $id => $label)
                                <option value="{{ $id }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    @if (\App\Filament\Pages\ManagementDirectiveCreate::canAccess())
                        <x-filament::button tag="a" :href="\App\Filament\Pages\ManagementDirectiveCreate::getUrl()">ثبت دستور جدید</x-filament::button>
                    @endif
                </div>
            </div>
        </x-filament::section>
        @if ($selected)
            @include('filament.pages.partials.management-directive-detail', ['directive' => $selected])
        @endif
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:.75rem">
            @foreach (['open'=>'فعال','new'=>'منتظر دریافت','in_progress'=>'در حال انجام','overdue'=>'معوق','critical'=>'بحرانی','review'=>'منتظر تأیید من','closed'=>'مختومه'] as $key => $label)
                <x-filament::section>
                    <div class="text-sm text-gray-500">{{ $label }}</div>
                    <div style="font-size:1.8rem;font-weight:700;{{ in_array($key,['overdue','critical']) ? 'color:#dc2626' : '' }}">{{ \Illuminate\Support\Number::format($snapshot[$key]) }}</div>
                </x-filament::section>
            @endforeach
        </div>
        @if ($mySubtasks->isNotEmpty())
            <x-filament::section heading="زیرکارهای ارجاع‌شده به من">
                @foreach ($mySubtasks as $subtask)
                    <div wire:key="my-subtask-{{ $subtask->id }}" style="padding:.75rem;border-bottom:1px solid #ddd">
                        <strong>{{ $subtask->title }}</strong> · {{ $subtask->due_at?->toJalali() ?? '—' }}
                        @if ($subtask->completed_at)<span>انجام شده</span>@else
                            <input wire:model="subtaskNotes.{{ $subtask->id }}" class="rounded-md dark:bg-gray-800" placeholder="نتیجه انجام">
                            <x-filament::button wire:click="completeWorkItem({{ $subtask->id }})">ثبت نتیجه</x-filament::button>
                        @endif
                    </div>
                @endforeach
            </x-filament::section>
        @endif
        <x-filament::section heading="موارد معوق">
            <div style="overflow:auto">
                <table style="width:100%;text-align:right;white-space:nowrap;line-height:2.5">
                    <thead><tr>@foreach (['دستور','واحد','مسئول','مهلت','وضعیت'] as $heading)<th style="padding-inline:.5rem">{{ $heading }}</th>@endforeach</tr></thead>
                    <tbody>
                    @forelse ($snapshot['overdue_rows'] as $directive)
                        <tr class="border-t border-gray-200 dark:border-gray-700">
                            <td style="padding:.5rem;white-space:normal"><button type="button" class="text-primary-600 font-medium" wire:click="openDirective('{{ $directive->public_id }}')">{{ $directive->title }}</button></td>
                            <td>{{ $directive->department?->name ?? '—' }}</td>
                            <td>{{ $directive->assignee?->name ?? '—' }}</td>
                            <td dir="ltr">{{ $directive->due_at?->toJalali() }}</td>
                            <td>{{ $directive->status->label() }}</td>
                        </tr>
                    @empty <tr><td colspan="5" class="text-gray-500">دستور معوقی در محدوده مجاز شما یافت نشد.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:1rem">
            @foreach (['by_department'=>['عملکرد واحدها','department'],'by_assignee'=>['حجم کار مسئولان','assignee']] as $key => [$title,$relation])
                <x-filament::section :heading="$title">
                    <div style="overflow:auto">
                        <table style="width:100%;text-align:right;line-height:2.5">
                            <thead><tr><th>نام</th><th>باز</th><th>معوق</th></tr></thead>
                            <tbody>
                            @forelse ($snapshot[$key] as $entry)
                                <tr class="border-t border-gray-200 dark:border-gray-700"><td>{{ $entry->{$relation}?->name ?? 'تعیین نشده' }}</td><td>{{ \Illuminate\Support\Number::format((int) $entry->open_count) }}</td><td>{{ \Illuminate\Support\Number::format((int) $entry->overdue_count) }}</td></tr>
                            @empty <tr><td colspan="3" class="text-gray-500">داده‌ای ثبت نشده است.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>
            @endforeach
        </div>
        <x-filament::section heading="آخرین دستورات">
            <div style="overflow:auto">
                <table style="width:100%;text-align:right;line-height:2.5">
                    <thead><tr><th>دستور</th><th>مسئول</th><th>وضعیت</th></tr></thead>
                    <tbody>
                    @forelse ($snapshot['recent'] as $directive)
                        <tr class="border-t border-gray-200 dark:border-gray-700"><td><button type="button" class="text-primary-600 font-medium" wire:click="openDirective('{{ $directive->public_id }}')">{{ $directive->title }}</button></td><td>{{ $directive->assignee?->name ?? '—' }}</td><td>{{ $directive->status->label() }}</td></tr>
                    @empty <tr><td colspan="3" class="text-gray-500">دستوری در محدوده دسترسی شما وجود ندارد.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
