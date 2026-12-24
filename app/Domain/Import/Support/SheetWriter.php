<?php

namespace App\Domain\Import\Support;

use RuntimeException;
use ZipArchive;

/**
 * Writes a plain one-sheet Excel file: the templates people fill in.
 * Every cell is text, so Excel leaves codes and dates as they are.
 */
class SheetWriter
{
    /**
     * @param  list<list<string>>  $rows  the first one is shown in bold
     */
    public function write(array $rows, bool $rtl = false): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'sheet');
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not write the sheet.');
        }

        foreach ($this->parts($rows, $rtl) as $name => $contents) {
            $zip->addFromString($name, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n".$contents);
        }

        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    /**
     * @param  list<list<string>>  $rows
     * @return array<string, string>
     */
    private function parts(array $rows, bool $rtl): array
    {
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $package = 'http://schemas.openxmlformats.org/package/2006';
        $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
        $lines = '';

        foreach ($rows as $i => $row) {
            $cells = '';

            foreach ($row as $c => $value) {
                $cells .= '<c r="'.chr(65 + $c).($i + 1).'" t="inlineStr" s="'.($i === 0 ? 1 : 2).'"><is><t xml:space="preserve">'.htmlspecialchars($value, ENT_XML1 | ENT_QUOTES).'</t></is></c>';
            }

            $lines .= '<row r="'.($i + 1).'">'.$cells.'</row>';
        }

        $columns = max(1, count($rows[0] ?? []));

        return [
            '[Content_Types].xml' => "<Types xmlns=\"{$package}/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/><Override PartName=\"/xl/workbook.xml\" ContentType=\"{$type}.sheet.main+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"{$type}.styles+xml\"/><Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"{$type}.worksheet+xml\"/></Types>",
            '_rels/.rels' => "<Relationships xmlns=\"{$package}/relationships\"><Relationship Id=\"rId1\" Type=\"{$office}/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>",
            'xl/_rels/workbook.xml.rels' => "<Relationships xmlns=\"{$package}/relationships\"><Relationship Id=\"rId1\" Type=\"{$office}/worksheet\" Target=\"worksheets/sheet1.xml\"/><Relationship Id=\"rId2\" Type=\"{$office}/styles\" Target=\"styles.xml\"/></Relationships>",
            'xl/workbook.xml' => "<workbook xmlns=\"{$main}\" xmlns:r=\"{$office}\"><sheets><sheet name=\"Taskora\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>",
            // Style 1 is the bold header; 2 is text (format 49), which the
            // columns use too, for the rows people add.
            'xl/styles.xml' => "<styleSheet xmlns=\"{$main}\"><fonts count=\"2\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><name val=\"Calibri\"/></font></fonts><fills count=\"2\"><fill><patternFill patternType=\"none\"/></fill><fill><patternFill patternType=\"gray125\"/></fill></fills><borders count=\"1\"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count=\"1\"><xf numFmtId=\"0\" fontId=\"0\" fillId=\"0\" borderId=\"0\"/></cellStyleXfs><cellXfs count=\"3\"><xf numFmtId=\"0\" fontId=\"0\" fillId=\"0\" borderId=\"0\" xfId=\"0\"/><xf numFmtId=\"49\" fontId=\"1\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyNumberFormat=\"1\" applyFont=\"1\"/><xf numFmtId=\"49\" fontId=\"0\" fillId=\"0\" borderId=\"0\" xfId=\"0\" applyNumberFormat=\"1\"/></cellXfs></styleSheet>",
            'xl/worksheets/sheet1.xml' => "<worksheet xmlns=\"{$main}\"><sheetViews><sheetView workbookViewId=\"0\"".($rtl ? ' rightToLeft="1"' : '')."/></sheetViews><cols><col min=\"1\" max=\"{$columns}\" width=\"22\" style=\"2\" customWidth=\"1\"/></cols><sheetData>{$lines}</sheetData></worksheet>",
        ];
    }
}
