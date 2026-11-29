<?php

namespace App\Services\V2\Export;

use RuntimeException;
use ZipArchive;

/**
 * Penulis XLSX nyata (OOXML) memakai ZipArchive.
 *
 * Dua lembar wajib: Ringkasan dan Detail. Tidak memakai library Excel
 * tambahan dan tidak menghasilkan CSV yang hanya berganti ekstensi.
 */
final class XlsxWriter
{
    private const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const NS_REL_DOC = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const NS_PACKAGE_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';

    public function __construct(private readonly ?string $temporaryDirectory = null)
    {
    }

    /**
     * @param  list<list<mixed>>  $summaryRows
     * @param  list<list<mixed>>  $detailRows
     */
    public function write(array $summaryRows, array $detailRows): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP zip diperlukan untuk ekspor XLSX.');
        }

        $path = tempnam($this->temporaryDirectory ?? sys_get_temp_dir(), 'bi-xlsx-');

        if ($path === false) {
            throw new RuntimeException('Gagal membuat berkas temporer XLSX.');
        }

        $zip = new ZipArchive();
        $zipOpened = false;

        // Semua jalur keluar — sukses atau gagal — harus menghapus berkas temporer.
        try {
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Gagal membuat berkas XLSX.');
            }

            $zipOpened = true;

            $files = [
                '[Content_Types].xml' => $this->contentTypes(),
                '_rels/.rels' => $this->rootRelations(),
                'docProps/app.xml' => $this->appProperties(),
                'xl/workbook.xml' => $this->workbook(),
                'xl/_rels/workbook.xml.rels' => $this->workbookRelations(),
                'xl/styles.xml' => $this->styles(),
                'xl/worksheets/sheet1.xml' => $this->sheet($summaryRows),
                'xl/worksheets/sheet2.xml' => $this->sheet($detailRows),
            ];

            foreach ($files as $name => $content) {
                if (! $zip->addFromString($name, $content)) {
                    throw new RuntimeException('Gagal menulis '.$name.' ke XLSX.');
                }
            }

            if (! $zip->close()) {
                $zipOpened = false;
                throw new RuntimeException('Gagal menutup berkas XLSX.');
            }

            $zipOpened = false;

            $binary = file_get_contents($path);

            if ($binary === false) {
                throw new RuntimeException('Gagal membaca berkas XLSX yang dihasilkan.');
            }

            return $binary;
        } finally {
            if ($zipOpened) {
                @$zip->close();
            }

            @unlink($path);
        }
    }

    private function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            .'</Types>';
    }

    private function rootRelations(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="'.$this->nsPackageRel().'">'
            .'<Relationship Id="rId1" Type="'.$this->nsRelDoc().'/officeDocument" Target="xl/workbook.xml"/>'
            .'<Relationship Id="rId2" Type="'.$this->nsRelDoc().'/extended-properties" Target="docProps/app.xml"/>'
            .'</Relationships>';
    }

    private function appProperties(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" '
            .'xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
            .'<Application>Pemuda Laundry BI V2</Application></Properties>';
    }

    private function workbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="'.$this->nsMain().'" xmlns:r="'.$this->nsRelDoc().'">'
            .'<sheets>'
            .'<sheet name="Ringkasan" sheetId="1" r:id="rId1"/>'
            .'<sheet name="Detail" sheetId="2" r:id="rId2"/>'
            .'</sheets></workbook>';
    }

    private function workbookRelations(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="'.$this->nsPackageRel().'">'
            .'<Relationship Id="rId1" Type="'.$this->nsRelDoc().'/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="'.$this->nsRelDoc().'/worksheet" Target="worksheets/sheet2.xml"/>'
            .'<Relationship Id="rId3" Type="'.$this->nsRelDoc().'/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="'.$this->nsMain().'">'
            .'<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs>'
            .'</styleSheet>';
    }

    /**
     * @param  list<list<mixed>>  $rows
     */
    private function sheet(array $rows): string
    {
        $maxColumns = 1;

        foreach ($rows as $row) {
            $maxColumns = max($maxColumns, count($row));
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="'.$this->nsMain().'">'
            .'<dimension ref="A1:'.$this->columnName($maxColumns).max(1, count($rows)).'"/>'
            .'<sheetViews><sheetView workbookViewId="0"/></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="15"/>'
            .'<sheetData>';

        foreach ($rows as $rowIndex => $row) {
            $xml .= '<row r="'.($rowIndex + 1).'">';

            foreach ($row as $columnIndex => $value) {
                $reference = $this->columnName($columnIndex + 1).($rowIndex + 1);
                $xml .= $this->cell($reference, $value);
            }

            $xml .= '</row>';
        }

        return $xml.'</sheetData></worksheet>';
    }

    private function cell(string $reference, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '<c r="'.$reference.'"/>';
        }

        if (is_bool($value)) {
            return '<c r="'.$reference.'" t="inlineStr"><is><t>'.($value ? 'Ya' : 'Tidak').'</t></is></c>';
        }

        if (is_int($value) || is_float($value)) {
            return '<c r="'.$reference.'"><v>'.(string) $value.'</v></c>';
        }

        if (is_array($value) || is_object($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        }

        return '<c r="'.$reference.'" t="inlineStr"><is><t xml:space="preserve">'.$this->e((string) $value).'</t></is></c>';
    }

    private function columnName(int $index): string
    {
        $name = '';

        while ($index > 0) {
            $index--;
            $name = chr(65 + ($index % 26)).$name;
            $index = intdiv($index, 26);
        }

        return $name === '' ? 'A' : $name;
    }

    private function e(string $value): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value) ?? $value;

        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function nsMain(): string
    {
        return self::NS_MAIN;
    }

    private function nsRelDoc(): string
    {
        return self::NS_REL_DOC;
    }

    private function nsPackageRel(): string
    {
        return self::NS_PACKAGE_REL;
    }
}
