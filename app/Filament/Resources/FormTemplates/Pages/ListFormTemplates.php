<?php

namespace App\Filament\Resources\FormTemplates\Pages;

use App\Domain\Forms\WordFormImporter;
use App\Filament\Resources\FormTemplates\FormTemplateResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ListFormTemplates extends ListRecords
{
    protected static string $resource = FormTemplateResource::class;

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
                ->action(fn (array $data) => $this->importWord($data['document'])),
        ];
    }

    private function importWord(mixed $document): void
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

                $result = app(WordFormImporter::class)->import(
                    stream_get_meta_data($temporaryFile)['uri'],
                    $document->getClientOriginalName(),
                    auth()->id(),
                );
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
}
