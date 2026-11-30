<?php

namespace App\Domain\Forms;

use App\Enums\FormFieldType;
use App\Enums\TableColumnType;
use App\Models\FormTemplate;
use App\Support\IranianIdentity;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use ZipArchive;

class WordFormImporter
{
    private const MAX_DOCUMENT_BYTES = 2 * 1024 * 1024;

    private const MAX_FIELDS = 200;

    private const GRID_TYPES = ['number', 'textarea', 'text', 'skip'];

    private const PLACEHOLDER = '[._ـ·․⋅]{2,}|…+|[☐□]|\[[ ]*\]|\([ ]*\)|\t';

    private const MC_NAMESPACE = 'http://schemas.openxmlformats.org/markup-compatibility/2006';

    private const WORD_NAMESPACES = [
        'http://schemas.openxmlformats.org/wordprocessingml/2006/main',
        'http://purl.oclc.org/ooxml/wordprocessingml/main',
    ];

    /**
     * @param  array<int, string>  $tableOverrides
     * @param  array<string, string>  $gridOverrides
     * @return array{template: FormTemplate, warnings: list<string>}
     */
    public function import(string $path, string $filename, int $creatorId, array $tableOverrides = [], array $blankSuggestions = [], array $gridOverrides = []): array
    {
        $draft = $this->analyze($path, $filename, $tableOverrides, $blankSuggestions, $gridOverrides);

        if ($draft['fields'] === []) {
            throw new InvalidArgumentException('هیچ فیلد قابل تبدیل پیدا نشد. عنوان ورودی‌ها را کنار جای خالی بنویسید (مثلاً «نام: …»).');
        }

        $warnings = $draft['warnings'];
        $template = DB::transaction(function () use ($draft, $creatorId, $warnings): FormTemplate {
            $template = FormTemplate::create([
                'title' => $draft['title'],
                'description' => $warnings === [] ? null : 'موارد نیازمند بررسی پس از ورود از Word:
'.implode('
', array_slice($warnings, 0, 30))
                    .(count($warnings) > 30 ? '
موارد بیشتری وجود دارد. سند اصلی را بررسی کنید.' : ''),
                'document_template' => $draft['document_template'],
                'is_active' => false,
                'created_by' => $creatorId,
            ]);

            $template->fields()->createMany($draft['fields']);

            return $template;
        });

        return ['template' => $template, 'warnings' => $warnings];
    }

    /**
     * @param  array<int, string>  $tableOverrides
     * @param  array<string, string>  $gridOverrides
     * @return array{title: string, document_template: string, fields: list<array<string, mixed>>, warnings: list<string>, tables: array<int, array{label: string, proposed_type: string, selected_type: string, reason: string, allowed_types: list<string>, context: string, grid: ?array{headers: list<string>, rows: list<list<array{label: string, value: string, type: ?string, id: ?string}>>}}>, candidates: array<string, array{before: string, after: string}>}
     */
    public function analyze(string $path, string $filename, array $tableOverrides = [], array $blankSuggestions = [], array $gridOverrides = []): array
    {
        $xpath = $this->readDocument($path);
        $title = pathinfo($filename, PATHINFO_FILENAME);
        $fields = [];
        $warnings = [];
        $document = [];
        $tables = [];
        $candidates = [];
        $precedingText = '';
        $previousHasInput = false;
        $gridCellIds = [];

        foreach ($gridOverrides as $type) {
            if (! in_array($type, self::GRID_TYPES, true)) {
                throw new InvalidArgumentException('نوع انتخاب‌شده برای خانهٔ جدول معتبر نیست.');
            }
        }

        $position = 0;

        foreach ($this->blocks($xpath, $xpath->query('/w:document/w:body')->item(0)) as $block) {
            $position++;

            if ($block->namespaceURI !== $xpath->document->documentElement->namespaceURI) {
                $warnings[] = "ساختار بخش {$position} خودکار تبدیل نشد. آن را در Word بررسی کنید.";
                $precedingText = '';
                $previousHasInput = false;

                continue;
            }

            if ($block->localName === 'p') {
                $text = $this->text($xpath, $block);

                if ($text === '') {
                    continue;
                }

                if ($previousHasInput && $this->isContinuation($text)) {
                    continue;
                }

                if ($document === []) {
                    $title = $this->titleFromParagraph($xpath, $block, $text) ?? $title;
                }

                $fieldCount = count($fields);
                $document[] = $this->paragraph($text, $position, $precedingText, $fields, $warnings, $candidates, $blankSuggestions);
                $previousHasInput = count($fields) > $fieldCount;
                $precedingText = trim($text);
            } elseif ($block->localName === 'tbl') {
                [$table, $html] = $this->table($xpath, $block, $position, $precedingText, $tableOverrides[$position] ?? null, $gridOverrides, $fields, $warnings);
                $tables[$position] = $table;

                foreach ($table['grid']['rows'] ?? [] as $row) {
                    foreach ($row as $cell) {
                        if ($cell['id'] !== null) {
                            $gridCellIds[$cell['id']] = true;
                        }
                    }
                }

                $document[] = $html;
                $precedingText = '';
                $previousHasInput = false;
            } elseif ($block->localName !== 'sectPr') {
                $warnings[] = "ساختار بخش {$position} خودکار تبدیل نشد. آن را در Word بررسی کنید.";
                $precedingText = '';
                $previousHasInput = false;
            }

            if (count($fields) > self::MAX_FIELDS) {
                throw new InvalidArgumentException('تعداد فیلدهای سند بیش از حد مجاز است (۲۰۰ فیلد).');
            }
        }

        if (array_diff_key($tableOverrides, $tables) !== []) {
            throw new InvalidArgumentException('جدول انتخاب‌شده در فایل Word پیدا نشد.');
        }

        if (array_diff_key($gridOverrides, $gridCellIds) !== []) {
            throw new InvalidArgumentException('خانهٔ انتخاب‌شده برای ورود داده در جدول پیدا نشد.');
        }

        if ($xpath->query('//w:sdt | //w:fldSimple | //w:fldChar | //w:drawing[not(.//w:txbxContent)] | //w:pict[not(.//w:txbxContent)] | //w:object')->length > 0) {
            $warnings[] = 'سند دارای کنترل Word، فیلد داخلی یا تصویر است. ورودی‌های احتمالی این بخش‌ها را در فایل اصلی بررسی کنید.';
        }

        if ($xpath->query('//w:headerReference | //w:footerReference')->length > 0) {
            $warnings[] = 'سربرگ و پابرگ وارد نمی‌شوند. ورودی‌های احتمالی آن‌ها را در Word بررسی کنید.';
        }

        return [
            'title' => mb_substr(trim($title) ?: 'قالب واردشده از Word', 0, 255),
            'document_template' => implode('
', $document),
            'fields' => $fields,
            'warnings' => $warnings,
            'tables' => $tables,
            'candidates' => $candidates,
        ];
    }

    private function readDocument(string $path): DOMXPath
    {
        if (! class_exists(ZipArchive::class) || ! class_exists(DOMDocument::class)) {
            throw new InvalidArgumentException('امکان خواندن Word روی سرور فعال نیست.');
        }

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new InvalidArgumentException('فایل انتخاب‌شده یک سند Word قابل خواندن نیست.');
        }

        try {
            $entry = $zip->statName('word/document.xml');

            if ($entry === false || $entry['size'] > self::MAX_DOCUMENT_BYTES) {
                throw new InvalidArgumentException('محتوای اصلی Word پیدا نشد یا بیش از حد مجاز است.');
            }

            $xml = $zip->getFromName('word/document.xml', self::MAX_DOCUMENT_BYTES + 1);
        } finally {
            $zip->close();
        }

        $dom = new DOMDocument;

        if ($xml === false || $xml === '' || strlen($xml) > self::MAX_DOCUMENT_BYTES || ! $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            || $dom->doctype !== null || ! in_array($dom->documentElement?->namespaceURI, self::WORD_NAMESPACES, true)) {
            throw new InvalidArgumentException('ساختار داخلی فایل Word معتبر نیست.');
        }

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', $dom->documentElement->namespaceURI);

        if ($xpath->query('/w:document/w:body')->length !== 1) {
            throw new InvalidArgumentException('بدنهٔ سند Word پیدا نشد.');
        }

        $this->selectCompatibleMarkup($xpath);

        return $xpath;
    }

    /** Select one Word representation per alternate-content wrapper. */
    private function selectCompatibleMarkup(DOMXPath $xpath): void
    {
        $xpath->registerNamespace('mc', self::MC_NAMESPACE);
        $alternates = iterator_to_array($xpath->query('//mc:AlternateContent'), false);

        foreach (array_reverse($alternates) as $alternate) {
            $chosen = $xpath->query('(./mc:Choice | ./mc:Fallback)[.//w:p or .//w:tbl or .//w:txbxContent]', $alternate)->item(0)
                ?? $xpath->query('./mc:Choice | ./mc:Fallback', $alternate)->item(0);

            while ($chosen?->firstChild !== null) {
                $alternate->parentNode->insertBefore($chosen->firstChild, $alternate);
            }

            $alternate->parentNode->removeChild($alternate);
        }
    }

    /** @return \Generator<int, DOMElement> */
    private function blocks(DOMXPath $xpath, DOMElement $container): \Generator
    {
        foreach ($xpath->query('./*', $container) as $block) {
            yield $block;

            if ($block->localName !== 'p' || $block->namespaceURI !== $container->namespaceURI) {
                continue;
            }

            $depth = $xpath->query('ancestor::w:txbxContent', $block)->length + 1;

            foreach ($xpath->query('.//w:txbxContent[count(ancestor::w:txbxContent) = '.($depth - 1).']', $block) as $textbox) {
                yield from $this->blocks($xpath, $textbox);
            }
        }
    }

    private function text(DOMXPath $xpath, DOMElement $node): string
    {
        $text = '';
        $tabIndex = 0;
        $tabStops = [];

        foreach ($xpath->query('./w:pPr/w:tabs/w:tab[not(@w:val="clear")]', $node) as $stop) {
            $tabStops[] = in_array($stop->getAttributeNS($stop->namespaceURI, 'leader'), ['dot', 'hyphen', 'underscore', 'middleDot', 'heavy'], true);
        }

        $depth = $xpath->query('ancestor::w:txbxContent', $node)->length;
        $parts = '(.//w:t | .//w:r/w:tab | .//w:r/w:br | .//w:r/w:cr | .//w:r/w:sym)[count(ancestor::w:txbxContent) = '.$depth.']';

        foreach ($xpath->query($parts, $node) as $part) {
            $text .= match ($part->localName) {
                't' => str_replace(["\t", "\r", "\n"], ' ', $part->textContent),
                'tab' => ($tabStops[$tabIndex++] ?? false) ? "\t" : '  ',
                'sym' => $this->symbol($part),
                default => "\n",
            };
        }

        return trim(preg_replace('/ {2,}/u', '  ', preg_replace('/\p{Z}/u', ' ', $text) ?? '') ?? '', " \r\n");
    }

    private function symbol(DOMElement $node): string
    {
        $font = strtolower($node->getAttributeNS($node->namespaceURI, 'font'));
        $code = strtoupper($node->getAttributeNS($node->namespaceURI, 'char'));

        return $font === 'wingdings 2' && in_array($code, ['F0A3', '00A3'], true) ? '☐' : ' ';
    }

    private function titleFromParagraph(DOMXPath $xpath, DOMElement $block, string $text): ?string
    {
        if (preg_match('/^(?:"|«)((?:فرم|صورت[‌ ]?جلسه)\s+[^"»]{1,90})(?:"|»)/u', $text, $quoted)) {
            return trim($quoted[1]);
        }

        $style = $xpath->query('./w:pPr/w:pStyle/@w:val', $block)->item(0)?->nodeValue;

        if (in_array(strtolower($style ?? ''), ['title', 'heading1'], true)
            || (mb_strlen($text) <= 100 && preg_match('/^(فرم|صورت[‌ ]?جلسه)\s+[^:：]+$/u', $text)
                && ! preg_match('/'.self::PLACEHOLDER.'/u', $text))) {
            return trim($text);
        }

        return null;
    }

    private function isContinuation(string $text): bool
    {
        return preg_match('/^[\s._ـ·․⋅…]{4,}$/u', trim($text)) === 1;
    }

    private function paragraph(string $text, int $position, string $precedingText, array &$fields, array &$warnings, array &$candidates, array $suggestions): string
    {
        $choice = $this->choiceField($text, count($fields));

        if ($choice !== null) {
            $fields[] = $choice;

            return '<p>'.$this->escape($text).' {{'.$choice['field_key'].'}}</p>';
        }

        $unresolvedCheckboxGroup = preg_match('/^[☐□]/u', $text) === 1
            || preg_match('/\((?:انتخاب تکی|انتخاب یک گزینه|لیست کشویی|فهرست کشویی)\)/u', $text) === 1;

        if ($unresolvedCheckboxGroup) {
            $warnings[] = "گزینه‌های بخش {$position} گروه‌بندی خودکار نشدند. آن‌ها را در Word بررسی کنید.";
        }

        preg_match_all('/'.self::PLACEHOLDER.'/u', $text, $matches, PREG_OFFSET_CAPTURE);
        $fragments = [];
        $cursor = 0;
        $previousEnd = 0;
        $hasUnrecognizedBlank = false;
        $recognizedField = false;

        foreach ($matches[0] as $index => [$blank, $offset]) {
            $prefix = substr($text, $previousEnd, $offset - $previousEnd);
            $previousEnd = $offset + strlen($blank);

            $checkbox = in_array($blank, ['☐', '□'], true);

            if ($checkbox && $unresolvedCheckboxGroup) {
                continue;
            }

            if ($recognizedField && trim($prefix) === '' && $this->isContinuation($blank)) {
                $fragments[] = $this->escape(substr($text, $cursor, $offset - $cursor));
                $cursor = $previousEnd;

                continue;
            }

            if (! preg_match('/(?:^|[|\n؛،"»]| {2}|\/{2,}|(?<=[.!?؟]) )\s*(?<label>\*?[\p{L}\p{N}](?:(?! {2}|\/{2})[\p{L}\p{M}\p{N}\x{200c}-\x{200f} ،()\/*-]){0,79}?) *(?<colon>[:：]?) *$/u', $prefix, $label)
                || ($label['colon'] === '' && $blank === '…' && ! str_ends_with($prefix, ' '))) {
                $id = "{$position}:{$index}";

                if (count($candidates) < 24 && ! $checkbox) {
                    $candidates[$id] = [
                        'before' => mb_substr(trim($text) === $blank ? $precedingText : substr($text, 0, $offset), -100),
                        'after' => mb_substr(substr($text, $previousEnd), 0, 70),
                    ];
                }

                if (! isset($candidates[$id], $suggestions[$id])) {
                    $hasUnrecognizedBlank = true;

                    continue;
                }

                $field = $this->field($suggestions[$id]['label'], count($fields));
                $field['field_type'] = FormFieldType::from($suggestions[$id]['type']);
            } else {
                $field = $this->field(trim($label['label']), count($fields), $checkbox);

                if ($field['field_type'] === FormFieldType::Text && mb_strlen($blank) >= 45 && $this->isContinuation($blank)) {
                    $field['field_type'] = FormFieldType::Textarea;
                }
            }

            $fields[] = $field;
            $recognizedField = true;
            $fragments[] = $this->escape(substr($text, $cursor, $offset - $cursor)).'{{'.$field['field_key'].'}}';
            $cursor = $offset + strlen($blank);
        }

        $remainder = substr($text, $cursor);

        if ($matches[0] === [] && preg_match('/^(.{1,80}?)\s*[:：]$/u', $text, $match)
            && ! preg_match('/^(?:راهنما|توجه|تذکر|نکته|شرایط|دستورالعمل|جدول)$|^پر کردن /u', trim($match[1]))
            && ! $this->isTaskHeading($match[1])) {
            $field = $this->field(trim($match[1]), count($fields));
            $fields[] = $field;
            $warnings[] = "بخش {$position} برچسب دارد و جای خالی مشخصی ندارد. فیلد ساخته‌شده را بررسی کنید.";

            return '<p>'.$this->escape($text).' {{'.$field['field_key'].'}}</p>';
        }

        if ($hasUnrecognizedBlank) {
            $warnings[] = "جای خالی یا گزینهٔ بخش {$position} برچسب روشن ندارد. آن را در Word بررسی کنید.";
        }

        return '<p>'.implode('', $fragments).$this->escape($remainder).'</p>';
    }

    /** @return array<string, mixed>|null */
    private function choiceField(string $text, int $index): ?array
    {
        if (! preg_match('/^(?<label>[^\r\n:：]{1,80}?)\s*\((?<mode>انتخاب تکی|انتخاب یک گزینه|لیست کشویی|فهرست کشویی)\)\s*[:：]\s*(?<options>[^\r\n]+)$/u', $text, $matches)) {
            return null;
        }

        $options = preg_split('/[☐□|؛]/u', $matches['options']);
        $options = array_values(array_filter(array_map('trim', $options), fn (string $option): bool => $option !== ''));

        if (count($options) < 2 || count($options) > 30 || count(array_unique($options)) !== count($options)
            || ! array_all($options, fn (string $option): bool => mb_strlen($option) <= 255 && ! preg_match('/'.self::PLACEHOLDER.'/u', $option))) {
            return null;
        }

        $field = $this->field(trim($matches['label']), $index);
        $field['field_type'] = in_array($matches['mode'], ['انتخاب تکی', 'انتخاب یک گزینه'], true)
            ? FormFieldType::Radio
            : FormFieldType::Select;
        $field['options'] = [];

        foreach ($options as $position => $option) {
            $field['options']['option_'.($position + 1)] = $option;
        }

        return $field;
    }

    private function table(
        DOMXPath $xpath,
        DOMElement $table,
        int $position,
        string $precedingText,
        mixed $override,
        array $gridOverrides,
        array &$fields,
        array &$warnings,
    ): array {
        $rows = [];

        foreach ($xpath->query('./w:tr', $table) as $row) {
            $cells = [];

            foreach ($xpath->query('./w:tc', $row) as $cell) {
                $paragraphs = [];

                foreach ($xpath->query('./w:p', $cell) as $paragraph) {
                    $paragraphs[] = $this->text($xpath, $paragraph);
                }

                $cells[] = trim(implode("\n", $paragraphs), " \r\n");
            }

            $rows[] = $cells;
        }

        $label = "جدول بخش {$position}";
        $complex = $xpath->query('./w:tr/w:tc/w:tcPr/w:gridSpan | .//w:vMerge | .//w:hMerge | .//w:tbl | .//w:sdt | .//w:drawing | .//w:pict', $table)->length > 0;
        $headers = $complex ? null : $this->repeatableHeaders($rows);
        $grid = $complex || $headers !== null ? null : $this->fixedGrid($rows, $position, $gridOverrides);
        $proposed = 'skip';
        $allowed = ['skip'];
        $taskMappings = [];
        $reason = 'جدول ثابت یا مبهم است؛ محتوای آن در متن سند می‌ماند.';

        if ($headers !== null) {
            $proposed = FormFieldType::Table->value;
            $allowed[] = $proposed;
            $reason = 'سرستون‌های مشخص و ردیف‌های خالی برای ورود اطلاعات دارد.';

            if ($this->supportsTaskTable($headers)) {
                $allowed[] = FormFieldType::TaskTable->value;
                $taskMappings = $this->taskMappingWarnings($headers);

                if ($this->hasTaskIntent($headers, $precedingText)) {
                    $proposed = FormFieldType::TaskTable->value;
                    $reason = 'عنوان اقدامات یا مصوبات و ستون‌های شرح و مسئول نشان می‌دهند ردیف‌ها قابل تبدیل به وظیفه هستند.';
                }
            }
        } elseif ($grid !== null) {
            $proposed = 'fixed_grid';
            $allowed[] = $proposed;
            $reason = 'عنوان ردیف‌ها و ستون‌ها ثابت است و هر خانهٔ خالی پاسخ جداگانه دارد.';
        }

        $selected = $override ?? $proposed;

        if (! in_array($selected, $allowed, true)) {
            throw new InvalidArgumentException("نوع انتخاب‌شده برای جدول بخش {$position} با ساختار فایل سازگار نیست.");
        }

        if ($selected === FormFieldType::TaskTable->value && $taskMappings !== []) {
            $reason .= ' '.implode(' ', $taskMappings);
        }

        $previewHeaders = array_slice(array_filter($rows[0] ?? [], fn (string $header): bool => $header !== ''), 0, 6);
        $metadata = [
            'label' => $label.($previewHeaders === [] ? '' : ' — '.implode('، ', array_map(fn (string $header): string => mb_strimwidth($header, 0, 40, '…'), $previewHeaders))),
            'proposed_type' => $proposed,
            'selected_type' => $selected,
            'reason' => $reason,
            'allowed_types' => $allowed,
            'context' => mb_substr($precedingText, 0, 100),
            'grid' => $grid,
        ];

        if ($selected === 'skip') {
            if ($proposed === 'skip') {
                $warnings[] = "جدول بخش {$position} به‌عنوان متن سند نگه داشته شد. اگر ورودی دارد، ساختارش را در Word بررسی کنید.";
            }

            return [$metadata, $this->staticTable($rows)];
        }

        if ($selected === 'fixed_grid') {
            return [$metadata, $this->renderFixedGrid($rows, $grid['rows'], $fields)];
        }

        $field = $this->field($label, count($fields));
        $field['field_type'] = FormFieldType::from($selected);

        if ($field['field_type'] === FormFieldType::Table) {
            $field['table_default_rows'] = count($rows) - 1;
            $field['table_columns'] = array_map(fn (string $header, int $index): array => [
                'key' => 'column_'.($index + 1),
                'label' => $header,
                'type' => TableColumnType::tryFrom($this->fieldType($header)->value)?->value ?? TableColumnType::Text->value,
            ], $headers, array_keys($headers));
        } else {
            $warnings[] = "جدول بخش {$position} وظیفه‌ساز است. پس از تأیید نهایی فرم، ردیف‌ها برای مسئول‌های انتخاب‌شده وظیفه می‌سازند.";

            foreach ($taskMappings as $mapping) {
                $warnings[] = "جدول بخش {$position}: {$mapping}";
            }
        }

        $fields[] = $field;

        return [$metadata, '<p>{{'.$field['field_key'].'}}</p>'];
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  array<string, string>  $gridOverrides
     * @return array{headers: list<string>, rows: list<list<array{label: string, value: string, type: ?string, id: ?string}>>}|null
     */
    private function fixedGrid(array $rows, int $position, array $gridOverrides): ?array
    {
        $headers = $rows[0] ?? [];
        $bodyRows = array_slice($rows, 1);
        $columnCount = count($headers);

        if ($columnCount < 3 || count($bodyRows) < 2 || count($bodyRows) * ($columnCount - 1) > self::MAX_FIELDS
            || ! in_array($this->normalizedLabel($headers[0]), ['موضوع', 'شاخص', 'عنوان', 'معیار', 'مورد'], true)) {
            return null;
        }

        $columnLabels = array_map(fn (string $header): string => trim(preg_replace('/\s*(?:'.self::PLACEHOLDER.')\s*$/u', '', $header) ?? $header), $headers);

        if (! array_all($columnLabels, fn (string $header): bool => $header !== '' && mb_strlen($header) <= 100)
            || count(array_unique(array_map($this->normalizedLabel(...), $columnLabels))) !== $columnCount) {
            return null;
        }

        $gridRows = [];
        $seenLabels = [];

        foreach ($bodyRows as $rowIndex => $row) {
            $rowLabel = $row[0] ?? '';
            $normalized = $this->normalizedLabel($rowLabel);

            if (count($row) !== $columnCount || mb_strlen($rowLabel) > 150 || isset($seenLabels[$normalized])
                || preg_match('/\p{L}/u', $rowLabel) !== 1 || ! array_any(array_slice($row, 1), $this->isBlankCell(...))) {
                return null;
            }

            $seenLabels[$normalized] = true;
            $cells = [];

            foreach ($row as $columnIndex => $value) {
                $id = $columnIndex > 0 && $this->isBlankCell($value) ? "{$position}:{$rowIndex}:{$columnIndex}" : null;
                $label = $columnIndex > 0 ? $rowLabel.' — '.$columnLabels[$columnIndex] : $rowLabel;

                $cells[] = [
                    'label' => $label,
                    'value' => $value,
                    'id' => $id,
                    'type' => $id === null ? null : ($gridOverrides[$id] ?? $this->gridFieldType($rowLabel, $columnLabels[$columnIndex])->value),
                ];
            }

            $gridRows[] = $cells;
        }

        return ['headers' => $headers, 'rows' => $gridRows];
    }

    private function gridFieldType(string $rowLabel, string $columnLabel): FormFieldType
    {
        $columnType = $this->fieldType(preg_replace('/[:：]/u', ' ', $columnLabel) ?? $columnLabel);

        if (in_array($columnType, [FormFieldType::Textarea, FormFieldType::Number], true)) {
            return $columnType;
        }

        $row = $this->normalizedLabel($rowLabel);

        return preg_match('/(?:^|[ (])(?:تعداد|مبلغ|درصد|قیمت|متراژ)(?:\s|$)/u', $row) === 1
            ? FormFieldType::Number
            : FormFieldType::Text;
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  list<list<array{label: string, value: string, type: ?string, id: ?string}>>  $gridRows
     * @param  list<array<string, mixed>>  $fields
     */
    private function renderFixedGrid(array $rows, array $gridRows, array &$fields): string
    {
        $tags = [];

        foreach ($gridRows as $rowIndex => $row) {
            foreach ($row as $columnIndex => $cell) {
                if ($cell['type'] === null || $cell['type'] === 'skip') {
                    continue;
                }

                $field = $this->field($cell['label'], count($fields));
                $field['field_type'] = FormFieldType::from($cell['type']);
                $fields[] = $field;
                $tags[$rowIndex + 1][$columnIndex] = '{{'.$field['field_key'].'}}';
            }
        }

        return $this->staticTable($rows, $tags);
    }

    /**
     * @param  list<list<string>>  $rows
     * @return list<string>|null
     */
    private function repeatableHeaders(array $rows): ?array
    {
        $headers = $rows[0] ?? [];
        $rowCount = count($rows) - 1;

        if (count($headers) < 1 || count($headers) > 30 || $rowCount < 1 || $rowCount > self::MAX_FIELDS
            || ! array_all($headers, fn (string $header): bool => ! $this->isBlankCell($header) && mb_strlen($header) <= 255)
            || count(array_unique(array_map($this->normalizedLabel(...), $headers))) !== count($headers)) {
            return null;
        }

        $index = array_find_key($headers, fn (string $header): bool => in_array($this->normalizedLabel($header), ['ردیف', 'شماره ردیف', '#'], true));

        foreach (array_slice($rows, 1) as $rowIndex => $row) {
            if (count($row) !== count($headers)) {
                return null;
            }

            if ($index !== null && preg_match('/^\p{Nd}+$/u', $row[$index]) === 1
                && IranianIdentity::digits($row[$index]) === (string) ($rowIndex + 1)) {
                $row[$index] = '';
            }

            if (! array_all($row, $this->isBlankCell(...))) {
                return null;
            }
        }

        if ($index !== null) {
            unset($headers[$index]);
        }

        return $headers === [] || (count($headers) === 1 && $rowCount === 1) ? null : array_values($headers);
    }

    private function supportsTaskTable(array $headers): bool
    {
        $columns = array_map(fn (string $header): ?string => match (true) {
            preg_match('/^(?:شرح(?: (?:وظیفه|مصوبه|اقدام))?|عنوان (?:وظیفه|مصوبه|اقدام)|(?:وظیفه|مصوبه|اقدام)(?: لازم)?)$/u', $this->normalizedLabel($header)) === 1 => 'title',
            preg_match('/^(?:مسئول|مسوول)(?: (?:اجرا|پیگیری|انجام|اقدام|وظیفه|مصوبه))?$/u', $this->normalizedLabel($header)) === 1 => 'assignee',
            preg_match('/^(?:مهلت(?: (?:اجرا|پیگیری|انجام))?|تاریخ (?:موعد|انجام|اجرا|سررسید|پایان)|موعد(?: انجام)?|پایان)$/u', $this->normalizedLabel($header)) === 1 => 'due',
            preg_match('/^اولویت(?: (?:اجرا|انجام))?$/u', $this->normalizedLabel($header)) === 1 => 'priority',
            preg_match('/^(?:توضیح(?:ات)?|یادداشت|ملاحظات|توضیحات و (?:درجه )?اولویت)$/u', $this->normalizedLabel($header)) === 1 => 'note',
            preg_match('/^(?:تاریخ )?شروع$/u', $this->normalizedLabel($header)) === 1 => 'unsupported_start',
            default => null,
        }, $headers);

        return ! in_array(null, $columns, true)
            && count(array_unique($columns)) === count($columns)
            && in_array('title', $columns, true)
            && in_array('assignee', $columns, true);
    }

    /**
     * @param  list<string>  $headers
     * @return list<string>
     */
    private function taskMappingWarnings(array $headers): array
    {
        $warnings = [];

        foreach (array_map($this->normalizedLabel(...), $headers) as $header) {
            if (preg_match('/^(?:تاریخ )?شروع$/u', $header)) {
                $warnings[] = 'جدول وظیفه‌ساز فیلد «شروع» ندارد. برای ثبت تاریخ شروع، جدول معمولی را انتخاب کنید.';
            } elseif (in_array($header, ['پایان', 'تاریخ پایان'], true)) {
                $warnings[] = 'ستون «پایان» به «مهلت» تبدیل می‌شود.';
            } elseif (preg_match('/^توضیحات و (?:درجه )?اولویت$/u', $header)) {
                $warnings[] = 'ستون «توضیحات و درجه اولویت» به دو فیلد «توضیح» و «اولویت» تبدیل می‌شود.';
            }
        }

        return $warnings;
    }

    private function hasTaskIntent(array $headers, string $precedingText): bool
    {
        return $this->isTaskHeading($precedingText)
            || array_any($headers, fn (string $header): bool => preg_match('/(?:^| )(?:وظیفه|مصوبه|اقدام)(?: |$)/u', $this->normalizedLabel($header)) === 1);
    }

    private function isTaskHeading(string $text): bool
    {
        $heading = mb_substr($this->normalizedLabel($text), 0, 100);

        return preg_match('/(?:^|[-–—]) *(?:جدول )?(?:مصوبات|اقدامات|وظایف|دستور ?کار(?:های|ها)?)(?:\s|[:：]|$)/u', $heading) === 1;
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  array<int, array<int, string>>  $tags
     */
    private function staticTable(array $rows, array $tags = []): string
    {
        $html = '<table><tbody>';

        foreach ($rows as $rowIndex => $row) {
            $html .= '<tr>';

            foreach ($row as $columnIndex => $cell) {
                $html .= '<td>'.($tags[$rowIndex][$columnIndex] ?? $this->escape($cell)).'</td>';
            }

            $html .= '</tr>';
        }

        return $html.'</tbody></table>';
    }

    private function normalizedLabel(string $label): string
    {
        return trim(preg_replace('/\s+/u', ' ', strtr($label, ['ي' => 'ی', 'ك' => 'ک', '‌' => ' '])) ?? '');
    }

    private function isBlankCell(string $text): bool
    {
        return $text === '' || preg_match('/^(?:'.self::PLACEHOLDER.')$/u', $text) === 1;
    }

    private function field(string $label, int $index, bool $checkbox = false): array
    {
        $required = str_contains($label, '*') || preg_match('/[(（]\s*الزامی\s*[)）]/u', $label) === 1;
        $cleanLabel = trim(preg_replace('/\*|[(（]\s*الزامی\s*[)）]/u', '', $label) ?? $label);

        return [
            'field_key' => 'field_'.($index + 1),
            'label' => mb_substr($cleanLabel !== '' ? $cleanLabel : $label, 0, 255),
            'field_type' => $checkbox ? FormFieldType::Checkbox : $this->fieldType($label),
            'sort_order' => $index,
            'is_required' => $required,
        ];
    }

    private function fieldType(string $label): FormFieldType
    {
        $label = trim(str_replace('*', '', $this->normalizedLabel($label)));

        return match (true) {
            preg_match('/^(?:انتخاب پیمانکار|پیمانکار از فهرست)(?:\s|$)/u', $label) === 1 => FormFieldType::Contractor,
            preg_match('/^(?:GPS|مختصات جغرافیایی|موقعیت مکانی)(?:\s|$)/iu', $label) === 1 => FormFieldType::Gps,
            preg_match('/^(?:بارگذاری|آپلود|پیوست فایل|فایل پیوست)(?:\s|$)/u', $label) === 1 => FormFieldType::File,
            preg_match('/^(?:(?:تاریخ|مهلت)(?:\s|$)|شروع$|پایان$)/u', $label) === 1 => FormFieldType::DateJalali,
            preg_match('/^(?:نام و )?امضا(?:ی|ء|\s|$)/u', $label) === 1 => FormFieldType::Signature,
            preg_match('/(?:^| )علت(?: |$)/u', $label) === 1 => FormFieldType::Textarea,
            preg_match('/^(?:تعداد|مبلغ|قیمت|درصد|متراژ)(?:\s|$)/u', $label) === 1 => FormFieldType::Number,
            preg_match('/^(?:شرح|توضیحات|نشانی|آدرس|ملاحظات)(?:\s|$)/u', $label) === 1 => FormFieldType::Textarea,
            default => FormFieldType::Text,
        };
    }

    private function escape(string $text): string
    {
        return str_replace(["\n", "\t"], ['<br>', ' … '], htmlspecialchars(str_replace(['{{', '}}'], ['｛｛', '｝｝'], $text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }
}
