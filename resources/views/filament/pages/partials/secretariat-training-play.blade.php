@if(\App\Filament\Pages\ManagementSecretariatTraining::canAccess())
    @php($trainingLessons=\App\Domain\ManagementSecretariat\SecretariatTraining::available(auth()->user(),$trainingSection))
    @if(count($trainingLessons))
        <details dir="rtl" class="rounded-xl border border-gray-200 dark:border-gray-700 p-3">
            <summary style="cursor:pointer;font-weight:600">▶ آموزش ویدیویی این بخش ({{ count($trainingLessons) }} درس)</summary>
            <div style="display:grid;gap:.5rem;margin-top:.75rem">
                @foreach($trainingLessons as $id=>$lesson)
                    <a class="text-primary-600" href="{{ \App\Filament\Pages\ManagementSecretariatTraining::getUrl() }}#lesson-{{ $id }}">{{ $lesson['ready']?'▶':'○' }} {{ $lesson['title'] }}{{ $lesson['ready']?'':' (در انتظار فیلم)' }}</a>
                @endforeach
            </div>
        </details>
    @endif
@endif
