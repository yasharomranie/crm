<?php

namespace App\Filament\Resources\FormTemplates\Pages;

use App\Domain\Forms\WordFormImporter;
use App\Enums\FormFieldType;
use App\Filament\Resources\FormTemplates\FormTemplateResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ListFormTemplates extends ListRecords
{
    protected static string $resource = FormTemplateResource::class;

    #[Locked]
    public array $wordTablePreview = [];

    #[Locked]
    public array $wordFieldPreview = [];

    #[Locked]
    public array $wordPreviewWarnings = [];

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
            Action::make('importWord')
                ->label('ورود از Word')
                ->icon('heroicon-o-arrow-up-tray')
                ->authorize(fn (): bool => FormTemplateResource::canCreate())
                ->modalHeading('ساخت قالب فرم از Word')
                ->modalDescription('فایل Word به یک قالب غیرفعال و قابل‌ویرایش تبدیل می‌شود.')
                ->modalSubmitActionLabel('ساخت قالب')
                ->beforeFormFilled(function (): void {
                    $this->reset('wordTablePreview', 'wordFieldPreview', 'wordPreviewWarnings');
                })
                ->steps([
                    Step::make('فایل Word')
                        ->schema([
                            FileUpload::make('document')
                                ->label('فایل Word')
                                ->acceptedFileTypes([
                                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                                    'application/zip',
                                ])
                                ->rules(['extensions:docx'])
                                ->maxSize(5120)
                                ->storeFiles(false)
                                ->required(),
                        ])
                        ->afterValidation(fn (Step $component) => $this->previewWord(
                            $component->getChildSchema()->getState()['document'],
                        )),
                    Step::make('پیش‌نمایش فرم')
                        ->schema([
                            TextEntry::make('detectedFields')
                                ->label('فیلدهای شناسایی‌شده')
                                ->state(fn (): array => $this->wordFieldPreview)
                                ->bulleted()
                                ->visible(fn (): bool => $this->wordFieldPreview !== []),
                            TextEntry::make('importWarnings')
                                ->label('موارد نیازمند بررسی')
                                ->state(fn (): array => $this->wordPreviewWarnings)
                                ->bulleted()
                                ->visible(fn (): bool => $this->wordPreviewWarnings !== []),
                            Group::make()
                                ->statePath('table_overrides')
                                ->schema(fn (): array => $this->tableReviewFields()),
                        ]),
                ])
                ->action(fn (array $data) => $this->importWord($data['document'], $data['table_overrides'] ?? [])),
        ];
    }

    private function previewWord(mixed $document): void
    {
        $analysis = $this->withWordUpload($document, fn (string $path, string $name): array => app(WordFormImporter::class)->analyze($path, $name));

        $actionIndex = array_key_last($this->mountedActions);

        if ($actionIndex !== null) {
            $this->mountedActions[$actionIndex]['data']['table_overrides'] = [];
        }

        $this->wordTablePreview = $analysis['tables'];
        $this->wordPreviewWarnings = array_slice($analysis['warnings'], 0, 30);
        $this->wordFieldPreview = array_map(
            fn (array $field): string => $field['label'].' — '.$field['field_type']->getLabel(),
            $analysis['fields'],
        );
    }

    /** @return list<Select|TextEntry> */
    private function tableReviewFields(): array
    {
        $labels = [
            'table' => FormFieldType::Table->getLabel(),
            'task_table' => FormFieldType::TaskTable->getLabel(),
            'skip' => 'حفظ جدول در متن سند',
        ];
        $fields = [];

        foreach ($this->wordTablePreview as $position => $table) {
            if ($table['allowed_types'] === ['skip']) {
                $fields[] = TextEntry::make("preservedTable{$position}")
                    ->label($table['label'])
                    ->state($table['reason'])
                    ->columnSpanFull();

                continue;
            }

            $fields[] = Select::make((string) $position)
                ->label($table['label'])
                ->helperText($table['reason'])
                ->placeholder($labels[$table['proposed_type']])
                ->options(array_intersect_key($labels, array_flip($table['allowed_types'])))
                ->native(false)
                ->columnSpanFull();
        }

        return $fields;
    }

    private function importWord(mixed $document, array $tableOverrides): void
    {
        $overrides = array_filter($tableOverrides, fn ($type): bool => filled($type));

        $result = $this->withWordUpload($document, fn (string $path, string $name): array => app(WordFormImporter::class)->import(
            $path,
            $name,
            auth()->id(),
            $overrides,
        ));

        $template = $result['template'];
        $warnings = count($result['warnings']);
        $notification = Notification::make()->title('قالب فرم از Word ساخته شد.');

        if ($warnings > 0) {
            $notification->warning()->body("{$warnings} مورد نیازمند بررسی در توضیحات قالب ثبت شد.");
        } else {
            $notification->success()->body('قالب غیرفعال است. پس از بازبینی، می‌توانید آن را فعال کنید.');
        }

        $notification->send();

        if (FormTemplateResource::canEdit($template)) {
            $this->redirect(FormTemplateResource::getUrl('edit', ['record' => $template]));
        }
    }

    private function withWordUpload(mixed $document, callable $process): array
    {
        FormTemplateResource::authorizeCreate();

        try {
            if (! $document instanceof TemporaryUploadedFile) {
                throw new InvalidArgumentException('یک فایل Word معتبر با پسوند docx انتخاب کنید.');
            }

            $source = $document->readStream();

            if (! is_resource($source)) {
                throw new InvalidArgumentException('فایل بارگذاری‌شده قابل خواندن نیست.');
            }

            $temporaryFile = tmpfile();

            try {
                $maxBytes = 5 * 1024 * 1024;

                if ($temporaryFile === false || ($bytes = stream_copy_to_stream($source, $temporaryFile, $maxBytes + 1)) === false
                    || $bytes === 0 || $bytes > $maxBytes) {
                    throw new InvalidArgumentException('فایل Word خالی، خراب یا بزرگ‌تر از ۵ مگابایت است.');
                }

                return $process(stream_get_meta_data($temporaryFile)['uri'], $document->getClientOriginalName());
            } finally {
                fclose($source);

                if (is_resource($temporaryFile)) {
                    fclose($temporaryFile);
                }
            }
        } catch (InvalidArgumentException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();

            throw ValidationException::withMessages(['document' => $exception->getMessage()]);
        }
    }
}
