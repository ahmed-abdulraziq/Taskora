<?php

namespace App\Domain\Import\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use XMLReader;
use ZipArchive;

/**
 * Reads the first sheet of an Excel file (.xlsx) or a CSV into rows of
 * text. Files come from people, so every part of one is read up to a
 * limit: a small file can unpack into a huge one.
 */
class SheetReader
{
    public const MAX_COLUMNS = 50;

    /** Lines looked at, empty ones included. */
    private const MAX_LINES = 5000;

    /** Unpacked size of one part of an Excel file. */
    private const MAX_PART_BYTES = 20 * 1024 * 1024;

    /** All the text kept from one file. */
    private const MAX_TEXT_BYTES = 1024 * 1024;

    private const RELATIONS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * The lines with something in them, by their number in the file.
     *
     * @return array<int, list<string>>
     */
    public function read(UploadedFile $file, int $maxRows): array
    {
        $path = (string) $file->getRealPath();
        $lines = file_get_contents($path, false, null, 0, 4) === "PK\x03\x04" ? $this->xlsx($path) : $this->csv($path);
        $rows = [];
        $bytes = 0;

        foreach ($lines as $number => $cells) {
            if ($number > self::MAX_LINES) {
                $this->fail('too_many', ['max' => $maxRows]);
            }

            $cells = array_map($this->clean(...), array_slice($cells, 0, self::MAX_COLUMNS));

            if (implode('', $cells) === '') {
                continue;
            }

            $bytes += strlen(implode('', $cells));
            $rows[$number] = $cells;

            if (count($rows) > $maxRows) {
                $this->fail('too_many', ['max' => $maxRows]);
            }

            if ($bytes > self::MAX_TEXT_BYTES) {
                $this->fail('too_big');
            }
        }

        return $rows;
    }

    /**
     * @return iterable<int, list<string>>
     */
    private function csv(string $path): iterable
    {
        $start = (string) file_get_contents($path, false, null, 0, 65536);

        // Excel's "Unicode text" and old .xls files aren't CSVs.
        if (str_contains($start, "\0")) {
            $this->fail('unreadable');
        }

        $handle = fopen($path, 'r');

        if ($handle === false) {
            $this->fail('unreadable');
        }

        $first = strtok($start, "\n") ?: '';
        // Excel in Arabic or European settings saves with semicolons.
        $counts = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t")];
        arsort($counts);
        $delimiter = (string) array_key_first($counts);
        $number = 0;

        try {
            while (($line = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
                yield ++$number => array_map(strval(...), $line);
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return iterable<int, list<string>>
     */
    private function xlsx(string $path): iterable
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            $this->fail('unreadable');
        }

        try {
            $sheet = $this->part($zip, $this->firstSheet($zip)) ?? $this->fail('unreadable');
            $strings = $this->part($zip, 'xl/sharedStrings.xml');
        } finally {
            $zip->close();
        }

        $shared = $strings === null ? [] : $this->sharedStrings($strings);
        $xml = $this->open($sheet);
        $line = 0;

        try {
            while ($xml->read()) {
                if ($xml->nodeType !== XMLReader::ELEMENT || $xml->localName !== 'row') {
                    continue;
                }

                $line = max($line + 1, (int) $xml->getAttribute('r'));

                yield $line => $xml->isEmptyElement ? [] : $this->cells($xml, $shared);
            }
        } finally {
            $xml->close();
        }
    }

    /**
     * One row's cells, with the ones the file leaves out as ''.
     *
     * @param  list<string>  $shared
     * @return list<string>
     */
    private function cells(XMLReader $xml, array $shared): array
    {
        $cells = [];
        $column = -1;
        $type = '';
        $text = '';

        while ($xml->read()) {
            $name = $xml->localName;

            if ($xml->nodeType === XMLReader::END_ELEMENT && $name === 'row') {
                break;
            }

            if ($xml->nodeType === XMLReader::ELEMENT && $name === 'c') {
                $at = $this->column((string) $xml->getAttribute('r'));
                $column = $at ?? $column + 1;
                $type = (string) $xml->getAttribute('t');
                $text = '';

                continue;
            }

            if ($xml->nodeType === XMLReader::ELEMENT && in_array($name, ['v', 't'], true)) {
                $text .= $xml->readString();
            }

            if ($xml->nodeType === XMLReader::END_ELEMENT && $name === 'c' && $column >= 0 && $column < self::MAX_COLUMNS) {
                $cells[$column] = match ($type) {
                    's' => $shared[(int) $text] ?? '',
                    'e' => '',
                    '', 'n' => $this->number($text),
                    default => $text,
                };
            }
        }

        if ($cells === []) {
            return [];
        }

        return array_values(array_replace(array_fill(0, max(array_keys($cells)) + 1, ''), $cells));
    }

    /**
     * Excel keeps 0.1 as 0.10000000000000001 and long numbers as 1.0E+14.
     */
    private function number(string $text): string
    {
        if (! is_numeric($text) || preg_match('/^-?\d{1,18}$/', $text) === 1) {
            return $text;
        }

        $value = (float) $text;

        return abs($value) < 1e15 ? rtrim(rtrim(number_format($value, 8, '.', ''), '0'), '.') : $text;
    }

    /**
     * "C7" is column 2.
     */
    private function column(string $reference): ?int
    {
        if (preg_match('/^([A-Z]{1,3})\d*$/', $reference, $match) !== 1) {
            return null;
        }

        return array_reduce(str_split($match[1]), fn (int $n, string $letter) => $n * 26 + ord($letter) - 64, 0) - 1;
    }

    private function firstSheet(ZipArchive $zip): string
    {
        $workbook = $this->simple($this->part($zip, 'xl/workbook.xml'));
        $relations = $this->simple($this->part($zip, 'xl/_rels/workbook.xml.rels'));
        $sheet = $workbook?->xpath('//*[local-name()="sheet"]')[0] ?? null;
        $id = $sheet instanceof SimpleXMLElement ? (string) ($sheet->attributes(self::RELATIONS)['id'] ?? '') : '';

        foreach ($relations?->xpath('//*[local-name()="Relationship"]') ?: [] as $relation) {
            if ($id !== '' && (string) $relation['Id'] === $id) {
                $target = (string) $relation['Target'];

                return str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /**
     * @return list<string>
     */
    private function sharedStrings(string $contents): array
    {
        $xml = $this->open($contents);
        $strings = [];
        $text = '';
        $phonetic = false;

        while ($xml->read()) {
            $name = $xml->localName;

            if ($name === 'si' && $xml->nodeType === XMLReader::ELEMENT) {
                $text = '';

                if ($xml->isEmptyElement) {
                    $strings[] = '';
                }
            } elseif ($name === 'si' && $xml->nodeType === XMLReader::END_ELEMENT) {
                $strings[] = $text;
            } elseif ($name === 'rPh') {
                $phonetic = $xml->nodeType === XMLReader::ELEMENT && ! $xml->isEmptyElement;
            } elseif ($name === 't' && $xml->nodeType === XMLReader::ELEMENT && ! $phonetic) {
                $text .= $xml->readString();
            }
        }

        $xml->close();

        return $strings;
    }

    /**
     * A part of the file, or null when it has none by that name.
     */
    private function part(ZipArchive $zip, string $name): ?string
    {
        $contents = $zip->getFromName($name, self::MAX_PART_BYTES + 1);

        if ($contents === false) {
            return null;
        }

        if (strlen($contents) > self::MAX_PART_BYTES) {
            $this->fail('too_big');
        }

        // Excel never writes one; it's how entities are made to explode.
        if (stripos($contents, '<!DOCTYPE') !== false) {
            $this->fail('unreadable');
        }

        return $contents;
    }

    private function open(string $contents): XMLReader
    {
        $xml = XMLReader::XML($contents, null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return $xml instanceof XMLReader ? $xml : $this->fail('unreadable');
    }

    private function simple(?string $contents): ?SimpleXMLElement
    {
        $xml = $contents === null ? false : simplexml_load_string($contents, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return $xml === false ? null : $xml;
    }

    private function clean(string $cell): string
    {
        // Not UTF-8: an Arabic Windows CSV.
        if (! mb_check_encoding($cell, 'UTF-8')) {
            $cell = (string) iconv('Windows-1256', 'UTF-8//IGNORE', $cell);
        }

        return trim((string) preg_replace('/^\x{FEFF}|[\x{200E}\x{200F}\x{202A}-\x{202E}]/u', '', str_replace("\u{A0}", ' ', $cell)));
    }

    /**
     * @param  array<string, int>  $replace
     */
    private function fail(string $error, array $replace = []): never
    {
        throw ValidationException::withMessages(['file' => __('imports.errors.'.$error, $replace)]);
    }
}
