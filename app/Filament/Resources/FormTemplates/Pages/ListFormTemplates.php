<?php

namespace App\Filament\Resources\FormTemplates\Pages;

use App\Domain\Forms\WordFormAdvisor;
use App\Domain\Forms\WordFormImporter;
use App\Enums\FormFieldType;
use App\Filament\Resources\FormTemplates\FormTemplateResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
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

    #[Locked]
    public array $wordAiReview = [];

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
                    $this->reset('wordTablePreview', 'wordFieldPreview', 'wordPreviewWarnings', 'wordAiReview');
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
                            Toggle::make('smart_review')
                                ->label('تحلیل هوشمند موارد مبهم')
                                ->helperText('قسمت‌های مبهم متن به ارائه‌دهندهٔ فعال هوش مصنوعی سازمان ارسال می‌شوند.')
                                ->default(false),
                        ])
                        ->afterValidation(fn (Step $component) => $this->previewWord($component->getChildSchema()->getState())),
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
                            Group::make()
                                ->statePath('grid_overrides')
                                ->schema(fn (): array => $this->gridReviewFields()),
                        ]),
                ])
                ->action(fn (array $data) => $this->importWord(
                    $data['document'],
                    $data['table_overrides'] ?? [],
                    $data['grid_overrides'] ?? [],
                )),
        ];
    }

    private function previewWord(array $data): void
    {
        $this->reset('wordAiReview');

        $analysis = $this->withWordUpload($data['document'], function (string $path, string $name) use ($data): array {
            $importer = app(WordFormImporter::class);
            $analysis = $importer->analyze($path, $name);

            if (! ($data['smart_review'] ?? false)) {
                return $analysis;
            }

            $review = app(WordFormAdvisor::class)->suggest($analysis);

            if ($review['warning'] !== null) {
                array_unshift($analysis['warnings'], $review['warning']);

                return $analysis;
            }

            $this->wordAiReview = ['file' => hash_file('sha256', $path), ...$review];
            $analysis = $importer->analyze($path, $name, $review['tables'], $review['blanks']);

            foreach ($review['tables'] as $position => $type) {
                $analysis['tables'][$position]['proposed_type'] = $type;
                $analysis['tables'][$position]['reason'] = 'پیشنهاد تحلیل هوشمند بر اساس عنوان و ستون‌های جدول. پیش از ساخت بررسی کنید.';
            }

            return $analysis;
        });

        $actionIndex = array_key_last($this->mountedActions);

        if ($actionIndex !== null) {
            $this->mountedActions[$actionIndex]['data']['table_overrides'] = [];
            $this->mountedActions[$actionIndex]['data']['grid_overrides'] = [];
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
            'fixed_grid' => 'ردیف ثابت با خانه‌های قابل‌پرکردن',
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
                ->live()
                ->columnSpanFull();
        }

        return $fields;
    }

    /** @return list<Section> */
    private function gridReviewFields(): array
    {
        $types = [
            'number' => FormFieldType::Number->getLabel(),
            'textarea' => FormFieldType::Textarea->getLabel(),
            'text' => FormFieldType::Text->getLabel(),
            'skip' => 'خانهٔ ثابت',
        ];
        $sections = [];

        foreach ($this->wordTablePreview as $position => $table) {
            $grid = $table['grid'] ?? null;

            if ($grid === null) {
                continue;
            }

            $rows = [];

            foreach ($grid['rows'] as $rowIndex => $row) {
                $cells = [];

                foreach ($row as $column => $cell) {
                    $header = $grid['headers'][$column];

                    $cells[] = $cell['id'] === null
                        ? TextEntry::make("fixed_{$position}_{$rowIndex}_{$column}")
                            ->label($header)
                            ->state($cell['value'])
                        : Select::make($cell['id'])
                            ->label($header)
                            ->placeholder($types[$cell['type']])
                            ->options($types);
                }

                $rows[] = Grid::make(['md' => min(count($cells), 4)])->schema($cells);
            }

            $sections[] = Section::make($table['label'])
                ->description('نوع هر خانهٔ قابل‌پرکردن را بررسی یا تغییر دهید.')
                ->collapsible()
                ->collapsed()
                ->visible(fn (Get $get): bool => ($get("../table_overrides.{$position}") ?? $table['proposed_type']) === 'fixed_grid')
                ->schema($rows);
        }

        return $sections;
    }

    private function importWord(mixed $document, array $tableOverrides, array $gridOverrides): void
    {
        $overrides = array_filter($tableOverrides, fn ($type): bool => filled($type));

        $result = $this->withWordUpload($document, function (string $path, string $name) use ($overrides, $gridOverrides): array {
            $review = ($this->wordAiReview['file'] ?? null) === hash_file('sha256', $path)
                ? $this->wordAiReview
                : [];

            return app(WordFormImporter::class)->import(
                $path,
                $name,
                auth()->id(),
                $overrides + ($review['tables'] ?? []),
                $review['blanks'] ?? [],
                array_filter($gridOverrides, fn ($type): bool => filled($type)),
            );
        });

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
