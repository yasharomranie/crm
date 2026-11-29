<?php

namespace App\Domain\Forms;

use App\Enums\FormFieldType;
use App\Enums\TableColumnType;
use App\Models\FormTemplate;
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

    private const PLACEHOLDER = '[._ـ]{2,}|…+|[☐□]|\[\s*\]|\(\s*\)';

    private const WORD_NAMESPACES = [
        'http://schemas.openxmlformats.org/wordprocessingml/2006/main',
        'http://purl.oclc.org/ooxml/wordprocessingml/main',
    ];

    /** @return array{template: FormTemplate, warnings: list<string>} */
    public function import(string $path, string $filename, int $creatorId): array
    {
        $xpath = $this->readDocument($path);
        $title = pathinfo($filename, PATHINFO_FILENAME);
        $fields = [];
        $warnings = [];
        $document = [];

        foreach ($xpath->query('/w:document/w:body/*') as $index => $block) {
            $position = $index + 1;

            if ($block->namespaceURI !== $xpath->document->documentElement->namespaceURI) {
                $warnings[] = "ساختار بخش {$position} خودکار تبدیل نشد. آن را در Word بررسی کنید.";

                continue;
            }

            if ($block->localName === 'p') {
                $text = $this->text($xpath, $block);

                if ($text === '') {
                    continue;
                }

                if (count($document) === 0 && $this->isTitle($xpath, $block, $text)) {
                    $title = $text;
                }

                $document[] = $this->paragraph($text, $position, $fields, $warnings);
            } elseif ($block->localName === 'tbl') {
                $document[] = $this->table($xpath, $block, $position, $fields, $warnings);
            } elseif ($block->localName !== 'sectPr') {
                $warnings[] = "ساختار بخش {$position} خودکار تبدیل نشد. آن را در Word بررسی کنید.";
            }

            if (count($fields) > self::MAX_FIELDS) {
                throw new InvalidArgumentException('تعداد فیلدهای سند بیش از حد مجاز است (۲۰۰ فیلد).');
            }
        }

        if ($xpath->query('//w:sdt | //w:fldSimple | //w:fldChar | //w:drawing | //w:pict | //w:object')->length > 0) {
            $warnings[] = 'سند دارای کنترل Word، فیلد داخلی یا تصویر است. ورودی‌های احتمالی این بخش‌ها را در فایل اصلی بررسی کنید.';
        }

        if ($xpath->query('//w:headerReference | //w:footerReference')->length > 0) {
            $warnings[] = 'سربرگ و پابرگ وارد نمی‌شوند. ورودی‌های احتمالی آن‌ها را در Word بررسی کنید.';
        }

        if ($fields === []) {
            throw new InvalidArgumentException('هیچ فیلد قابل تبدیل پیدا نشد. عنوان ورودی‌ها را کنار جای خالی بنویسید (مثلاً «نام: …»).');
        }

        $template = DB::transaction(function () use ($title, $creatorId, $fields, $document, $warnings): FormTemplate {
            $template = FormTemplate::create([
                'title' => mb_substr(trim($title) ?: 'قالب واردشده از Word', 0, 255),
                'description' => $warnings === [] ? null : "موارد نیازمند بررسی پس از ورود از Word:\n".implode("\n", array_slice($warnings, 0, 30))
                    .(count($warnings) > 30 ? "\nموارد بیشتری وجود دارد. سند اصلی را بررسی کنید." : ''),
                'document_template' => implode("\n", $document),
                'is_active' => false,
                'created_by' => $creatorId,
            ]);

            $template->fields()->createMany($fields);

            return $template;
        });

        return ['template' => $template, 'warnings' => $warnings];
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

        return $xpath;
    }

    private function text(DOMXPath $xpath, DOMElement $node): string
    {
        $text = '';

        foreach ($xpath->query('.//w:t | .//w:tab | .//w:br | .//w:cr', $node) as $part) {
            $text .= $part->localName === 't' ? $part->textContent : ' ';
        }

        return trim(preg_replace('/[\p{Z}\s]+/u', ' ', $text) ?? '');
    }

    private function isTitle(DOMXPath $xpath, DOMElement $block, string $text): bool
    {
        $style = $xpath->query('./w:pPr/w:pStyle/@w:val', $block)->item(0)?->nodeValue;

        return in_array(strtolower($style ?? ''), ['title', 'heading1'], true)
            || (mb_strlen($text) <= 100 && preg_match('/^(فرم|صورت[‌ ]?جلسه)\s+[^:：]+$/u', $text)
                && ! preg_match('/'.self::PLACEHOLDER.'/u', $text));
    }

    private function paragraph(string $text, int $position, array &$fields, array &$warnings): string
    {
        if (preg_match_all('/[☐□]/u', $text) > 1) {
            $warnings[] = "گزینه‌های بخش {$position} گروه‌بندی خودکار نشدند. آن‌ها را در Word بررسی کنید.";

            return '<p>'.$this->escape($text).'</p>';
        }

        $pattern = '/(?:^|(?<=[\p{Z}|؛،]))(?<label>\*?\s*[\p{L}\p{N}][\p{L}\p{M}\p{N}\x{200c}\x{200d}\x{200e}\x{200f}\p{Z}()\/*-]{0,79}?)\s*[:：]\s*(?<blank>'.self::PLACEHOLDER.')(?=\s|$|[،؛|])/u';
        preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $fragments = [];
        $cursor = 0;

        foreach ($matches as $match) {
            [$blank, $offset] = $match['blank'];
            $label = trim($match['label'][0]);
            $field = $this->field($label, count($fields), $blank === '☐' || $blank === '□');
            $fields[] = $field;
            $fragments[] = $this->escape(substr($text, $cursor, $offset - $cursor)).'{{'.$field['field_key'].'}}';
            $cursor = $offset + strlen($blank);
        }

        $remainder = substr($text, $cursor);

        if ($matches === [] && preg_match('/^(.{1,80}?)\s*[:：]$/u', $text, $match)
            && ! preg_match('/^(?:راهنما|توجه|تذکر|نکته|شرایط|دستورالعمل)$/u', trim($match[1]))) {
            $field = $this->field(trim($match[1]), count($fields));
            $fields[] = $field;
            $warnings[] = "بخش {$position} برچسب دارد و جای خالی مشخصی ندارد. فیلد ساخته‌شده را بررسی کنید.";

            return '<p>'.$this->escape($text).' {{'.$field['field_key'].'}}</p>';
        }

        if (preg_match('/'.self::PLACEHOLDER.'/u', implode('', $fragments).$remainder)) {
            $warnings[] = "جای خالی یا گزینهٔ بخش {$position} برچسب روشن ندارد. آن را در Word بررسی کنید.";
        }

        return '<p>'.implode('', $fragments).$this->escape($remainder).'</p>';
    }

    private function table(DOMXPath $xpath, DOMElement $table, int $position, array &$fields, array &$warnings): string
    {
        $rows = [];

        foreach ($xpath->query('./w:tr', $table) as $row) {
            $cells = [];

            foreach ($xpath->query('./w:tc', $row) as $cell) {
                $paragraphs = [];

                foreach ($xpath->query('./w:p', $cell) as $paragraph) {
                    $paragraphs[] = $this->text($xpath, $paragraph);
                }

                $cells[] = trim(implode(' ', $paragraphs));
            }

            $rows[] = $cells;
        }

        $headers = $rows[0] ?? [];
        $blankRows = array_slice($rows, 1);
        $complex = $xpath->query('.//w:gridSpan | .//w:vMerge | .//w:tbl | .//w:sdt', $table)->length > 0;
        $isInputTable = ! $complex && count($headers) >= 2 && count($headers) <= 30 && count($blankRows) >= 1
            && count($blankRows) <= self::MAX_FIELDS
            && count(array_filter($headers, fn (string $header): bool => $header !== '' && mb_strlen($header) <= 255)) === count($headers)
            && array_all($blankRows, fn (array $row): bool => count($row) === count($headers) && array_all($row, $this->isBlankCell(...)));

        if ($isInputTable) {
            $field = $this->field("جدول بخش {$position}", count($fields));
            $field['field_type'] = FormFieldType::Table;
            $field['table_default_rows'] = count($blankRows);
            $field['table_columns'] = array_map(fn (string $label, int $index): array => [
                'key' => 'column_'.($index + 1),
                'label' => $label,
                'type' => TableColumnType::tryFrom($this->fieldType($label)->value)?->value ?? TableColumnType::Text->value,
            ], $headers, array_keys($headers));
            $fields[] = $field;

            return '<p>{{'.$field['field_key'].'}}</p>';
        }

        $warnings[] = "جدول بخش {$position} را بررسی کنید. ممکن است بخشی از آن ورودی دستی باشد.";
        $html = '<table><tbody>';

        foreach ($rows as $row) {
            $html .= '<tr>';

            foreach ($row as $index => $cell) {
                $nextCell = $row[$index + 1] ?? null;
                $previousCell = $row[$index - 1] ?? null;

                if (! $complex && $this->isBlankCell($cell) && $previousCell !== null && ! $this->isBlankCell($previousCell) && mb_strlen($previousCell) <= 80) {
                    $field = $this->field(rtrim($previousCell, ':： '), count($fields));
                    $fields[] = $field;
                    $content = '{{'.$field['field_key'].'}}';
                } elseif ($nextCell !== null && $this->isBlankCell($nextCell)) {
                    $content = $this->escape($cell);
                } else {
                    $content = $this->paragraph($cell, $position, $fields, $warnings);
                }

                $html .= '<td>'.$content.'</td>';
            }

            $html .= '</tr>';
        }

        return $html.'</tbody></table>';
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
        $label = trim(str_replace(['ي', 'ك', '‌', '*'], ['ی', 'ک', ' ', ''], $label));

        return match (true) {
            preg_match('/^(?:تاریخ|مهلت)(?:\s|$)/u', $label) === 1 => FormFieldType::DateJalali,
            preg_match('/^امضا(?:ی|\s|$)/u', $label) === 1 => FormFieldType::Signature,
            preg_match('/^(?:تعداد|مبلغ|قیمت|درصد|متراژ)(?:\s|$)/u', $label) === 1 => FormFieldType::Number,
            preg_match('/^(?:شرح|توضیحات|نشانی|آدرس|ملاحظات)(?:\s|$)/u', $label) === 1 => FormFieldType::Textarea,
            default => FormFieldType::Text,
        };
    }

    private function escape(string $text): string
    {
        return htmlspecialchars(str_replace(['{{', '}}'], ['｛｛', '｝｝'], $text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
