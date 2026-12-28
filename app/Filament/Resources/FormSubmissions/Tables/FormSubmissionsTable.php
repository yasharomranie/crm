<?php

namespace App\Filament\Resources\FormSubmissions\Tables;

use App\Enums\FormSubmissionStatus;
use App\Filament\Resources\FormSubmissions\FormSubmissionResource;
use App\Models\FormSubmission;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class FormSubmissionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference_code')->label('شماره پیگیری')->fontFamily('mono')->searchable(),
                TextColumn::make('formTemplate.title')->label('نوع فرم')->searchable(),
                TextColumn::make('status')->label('وضعیت')->badge(),
                TextColumn::make('department.name')->label('دپارتمان')->placeholder('—'),
                TextColumn::make('submitter.name')->label('ثبت‌کننده'),
                TextColumn::make('workflowInstance.currentStep.name')->label('در انتظار')->placeholder('—'),
                TextColumn::make('submitted_at')->label('تاریخ ثبت')->jalaliDateTime('Y/m/d H:i')->sortable()->placeholder('هنوز ثبت نشده'),
                TextColumn::make('updated_at')->label('آخرین ذخیره')->jalaliDateTime('Y/m/d H:i')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('submitted_at', 'desc')
            ->filters([
                SelectFilter::make('status')->label('وضعیت')->options(FormSubmissionStatus::class),
            ])
            ->recordActions([
                ViewAction::make()->label('بررسی')
                    ->hidden(fn (FormSubmission $record) => $record->isUnsubmittedDraft()),
                // A draft is reopened in the create form, with everything
                // already typed in; only its owner ever sees one listed.
                Action::make('continueDraft')
                    ->label('ادامهٔ پیش‌نویس')
                    ->icon('heroicon-o-pencil-square')
                    ->url(fn (FormSubmission $record) => FormSubmissionResource::getUrl('create', ['draft' => $record->id]))
                    ->visible(fn (FormSubmission $record) => $record->isUnsubmittedDraft()),
                Action::make('deleteDraft')
                    ->label(fn(FormSubmission $record)=>\Illuminate\Support\Facades\Schema::hasTable('secretariat_agenda_entries') && \App\Models\SecretariatAgendaEntry::where('form_submission_id',$record->id)->exists()?'لغو پیش‌نویس کمیسیون':'حذف پیش‌نویس')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->action(function (FormSubmission $record): void {
                        if ($record->isUnsubmittedDraft() && (int) $record->submitted_by === (int) auth()->id()) {
                            if (\Illuminate\Support\Facades\Schema::hasTable('secretariat_agenda_entries') && \App\Models\SecretariatAgendaEntry::where('form_submission_id',$record->id)->exists()) {
                                app(\App\Domain\ManagementSecretariat\CommissionAgenda::class)->cancelDraft(auth()->user(),$record);
                                \Filament\Notifications\Notification::make()->title('پیش‌نویس کمیسیون لغو شد؛ سابقه خصوصی حفظ و دستورها به صف برگشتند.')->success()->send();
                                return;
                            }
                            \Illuminate\Support\Facades\DB::transaction(function() use ($record): void {
                                $locked=FormSubmission::whereKey($record->id)->lockForUpdate()->firstOrFail();
                                abort_unless($locked->isUnsubmittedDraft() && (int)$locked->submitted_by===(int)auth()->id(),403);
                                $locked->values()->delete();
                                $locked->delete();
                            });
                        }
                    })
                    ->visible(fn (FormSubmission $record) => $record->isUnsubmittedDraft() && (int) $record->submitted_by === (int) auth()->id()),
            ]);
    }
}
