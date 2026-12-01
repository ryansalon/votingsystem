<?php

namespace App\Services;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class RegistrarSpreadsheetService
{
    private const MAX_XML_BYTES = 20_971_520; // 20 MB uncompressed guard against zip bombs
    private const MAX_COLUMNS = 64;
    private const MAX_ROWS = 10_000;

    private const HEADER_ALIASES = [
        'student_id' => ['student_id', 'studentid', 'student_no', 'student_number', 'id_number', 'id_no', 'stud_id', 'id'],
        'first_name' => ['first_name', 'firstname', 'given_name', 'fname'],
        'middle_name' => ['middle_name', 'middlename', 'middle_initial', 'mi', 'm_i', 'mname'],
        'last_name' => ['last_name', 'lastname', 'surname', 'family_name', 'lname'],
        'institute_name' => ['institute_name', 'institute', 'college', 'department', 'dept'],
        'program_name' => ['program_name', 'program', 'course', 'degree', 'course_program'],
        'year_level' => ['year_level', 'year', 'yr_level', 'yr', 'level'],
        'school_year' => ['school_year', 'sy', 'academic_year', 'ay'],
        'semester' => ['semester', 'sem', 'term'],
        'password' => ['password', 'initial_password', 'temp_password', 'default_password'],
    ];

    /**
     * Parse all rows from an uploaded Excel (.xlsx) or CSV (.csv/.txt) file.
     *
     * @return array<int, array<int, string>>
     */
    public function parseRows(string $path, string $extension): array
    {
        $ext = strtolower(trim($extension));
        if ($ext === 'xlsx') {
            return $this->parseXlsx($path);
        }

        return $this->parseCsv($path);
    }

    /**
     * Normalize a raw spreadsheet header string to a canonical student column name.
     */
    public function normalizeHeader(string $raw): string
    {
        $clean = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        $key = strtolower(trim($clean));
        $key = preg_replace('/[^a-z0-9]+/', '_', $key) ?? $key;
        $key = trim($key, '_');

        foreach (self::HEADER_ALIASES as $canonical => $aliases) {
            if (in_array($key, $aliases, true)) {
                return $canonical;
            }
        }

        return $key;
    }

    public function parseYearLevel(string $raw): int
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return 0;
        }
        if (preg_match('/\b([1-6])\b/', $trimmed, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/^([1-6])(?:st|nd|rd|th)?/i', $trimmed, $m)) {
            return (int) $m[1];
        }

        return (int) $trimmed;
    }

    public function normalizeSemester(string $raw): string
    {
        $val = strtolower(trim($raw));
        if (in_array($val, ['1', '1st', '1st sem', '1st semester', 'first', 'first sem', 'first semester'], true)) {
            return '1st';
        }
        if (in_array($val, ['2', '2nd', '2nd sem', '2nd semester', 'second', 'second sem', 'second semester'], true)) {
            return '2nd';
        }

        return trim($raw);
    }

    /**
     * Build a valid Microsoft Excel (.xlsx) binary template with styled header row and sample data.
     *
     * @param array<int, string> $headers
     * @param array<int, array<int, string>> $sampleRows
     */
    public function buildXlsxTemplate(array $headers, array $sampleRows): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to generate Excel templates.');
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'cpsc_xlsx_');
        if ($tmpPath === false) {
            throw new RuntimeException('Unable to create temporary file for Excel template.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpPath);
            throw new RuntimeException('Unable to initialize Excel archive.');
        }

        $allRows = array_merge([$headers], $sampleRows);
        $sheetRowsXml = '';
        foreach ($allRows as $rIdx => $cells) {
            $rowNum = $rIdx + 1;
            $styleAttr = $rIdx === 0 ? ' s="1"' : '';
            $cellsXml = '';
            foreach ($cells as $cIdx => $val) {
                $colLetter = $this->indexToColumnLetter($cIdx);
                $escaped = htmlspecialchars((string) $val, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $cellsXml .= "<c r=\"{$colLetter}{$rowNum}\" t=\"inlineStr\"{$styleAttr}><is><t>{$escaped}</t></is></c>";
            }
            $sheetRowsXml .= "<row r=\"{$rowNum}\">{$cellsXml}</row>";
        }

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';

        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Registrar Enrollment" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';

        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF0C1A3E"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '</cellXfs>'
            . '</styleSheet>';

        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<cols>'
            . '<col min="1" max="1" width="14" customWidth="1"/>'
            . '<col min="2" max="4" width="16" customWidth="1"/>'
            . '<col min="5" max="6" width="38" customWidth="1"/>'
            . '<col min="7" max="10" width="15" customWidth="1"/>'
            . '</cols>'
            . '<sheetData>' . $sheetRowsXml . '</sheetData>'
            . '</worksheet>';

        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rels);
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
        $zip->addFromString('xl/styles.xml', $styles);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();

        $binary = (string) file_get_contents($tmpPath);
        @unlink($tmpPath);

        return $binary;
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function parseCsv(string $path): array
    {
        $handle = @fopen($path, 'r');
        if ($handle === false) {
            throw new RuntimeException('Unable to open the uploaded CSV file.');
        }

        $rows = [];
        while (($row = fgetcsv($handle)) !== false) {
            if (count($rows) >= self::MAX_ROWS) {
                fclose($handle);
                throw new RuntimeException('Uploaded spreadsheet exceeds the maximum safe row limit (' . self::MAX_ROWS . ' rows).');
            }
            $rows[] = array_map(static fn ($v) => (string) ($v ?? ''), array_slice($row, 0, self::MAX_COLUMNS));
        }
        fclose($handle);

        return $rows;
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function parseXlsx(string $path): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is not enabled on this server.');
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('The uploaded file is not a valid Excel (.xlsx) workbook.');
        }

        try {
            $sharedStrings = $this->readSharedStrings($zip);
            $sheetPath = $this->resolveFirstWorksheetPath($zip);
            $sheetXml = $this->readZipEntry($zip, $sheetPath);
            if ($sheetXml === null) {
                throw new RuntimeException('Could not locate a worksheet inside the Excel file.');
            }

            $xml = $this->loadXml($sheetXml);
            $sheetData = $xml->sheetData ?? null;
            if (!$sheetData) {
                return [];
            }

            $rows = [];
            foreach ($sheetData->row as $rowEl) {
                if (count($rows) >= self::MAX_ROWS) {
                    throw new RuntimeException('Excel worksheet exceeds the maximum safe row limit (' . self::MAX_ROWS . ' rows).');
                }
                $rowMap = [];
                $maxCol = -1;
                $fallbackCol = 0;

                foreach ($rowEl->c as $cellEl) {
                    $attrs = $cellEl->attributes();
                    $ref = (string) ($attrs['r'] ?? '');
                    $colIdx = $ref !== '' ? $this->cellRefToColumnIndex($ref) : $fallbackCol;
                    $fallbackCol = $colIdx + 1;
                    if ($colIdx < 0 || $colIdx >= self::MAX_COLUMNS) {
                        continue;
                    }
                    if ($colIdx > $maxCol) {
                        $maxCol = $colIdx;
                    }

                    $type = (string) ($attrs['t'] ?? '');
                    $rowMap[$colIdx] = $this->extractCellValue($cellEl, $type, $sharedStrings);
                }

                if ($maxCol < 0) {
                    continue;
                }

                $dense = [];
                for ($i = 0; $i <= $maxCol; $i++) {
                    $dense[] = $rowMap[$i] ?? '';
                }
                $rows[] = $dense;
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    /**
     * @return array<int, string>
     */
    private function readSharedStrings(ZipArchive $zip): array
    {
        $raw = $this->readZipEntry($zip, 'xl/sharedStrings.xml');
        if ($raw === null) {
            return [];
        }

        $xml = $this->loadXml($raw);
        $strings = [];
        foreach ($xml->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string) $si->t;
            } elseif (isset($si->r)) {
                $buf = '';
                foreach ($si->r as $run) {
                    $buf .= (string) ($run->t ?? '');
                }
                $strings[] = $buf;
            } else {
                $strings[] = '';
            }
        }

        return $strings;
    }

    private function resolveFirstWorksheetPath(ZipArchive $zip): string
    {
        $workbookRaw = $this->readZipEntry($zip, 'xl/workbook.xml');
        $relsRaw = $this->readZipEntry($zip, 'xl/_rels/workbook.xml.rels');

        if ($workbookRaw !== null && $relsRaw !== null) {
            $wb = $this->loadXml($workbookRaw);
            $wb->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $wb->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $sheets = $wb->xpath('//m:sheets/m:sheet');

            if (!empty($sheets)) {
                $rAttrs = $sheets[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                $relId = (string) ($rAttrs['id'] ?? '');
                if ($relId !== '') {
                    $rels = $this->loadXml($relsRaw);
                    foreach ($rels->Relationship as $rel) {
                        if ((string) ($rel['Id'] ?? '') === $relId) {
                            $target = ltrim(str_replace('\\', '/', (string) ($rel['Target'] ?? '')), '/');
                            if ($target !== '') {
                                return str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                            }
                        }
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private function readZipEntry(ZipArchive $zip, string $entryName): ?string
    {
        $stat = $zip->statName($entryName);
        if ($stat === false) {
            return null;
        }
        if (($stat['size'] ?? 0) > self::MAX_XML_BYTES) {
            throw new RuntimeException('Excel worksheet exceeds the maximum safe uncompressed size.');
        }

        $content = $zip->getFromName($entryName);
        return $content === false ? null : $content;
    }

    private function loadXml(string $raw): SimpleXMLElement
    {
        if (preg_match('/<!(?:DOCTYPE|ENTITY)\b/i', $raw) === 1) {
            throw new RuntimeException('Unsafe XML declaration rejected inside Excel workbook.');
        }

        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($raw, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (!$xml instanceof SimpleXMLElement) {
            throw new RuntimeException('Invalid XML structure inside the Excel workbook.');
        }

        return $xml;
    }

    /**
     * @param array<int, string> $sharedStrings
     */
    private function extractCellValue(SimpleXMLElement $cellEl, string $type, array $sharedStrings): string
    {
        if ($type === 's') {
            $idx = (int) ($cellEl->v ?? -1);
            return $sharedStrings[$idx] ?? '';
        }

        if ($type === 'inlineStr') {
            if (isset($cellEl->is->t)) {
                return (string) $cellEl->is->t;
            }
            if (isset($cellEl->is->r)) {
                $buf = '';
                foreach ($cellEl->is->r as $run) {
                    $buf .= (string) ($run->t ?? '');
                }
                return $buf;
            }
            return '';
        }

        return (string) ($cellEl->v ?? '');
    }

    private function cellRefToColumnIndex(string $ref): int
    {
        if (!preg_match('/^([A-Z]+)/i', $ref, $m)) {
            return 0;
        }
        $letters = strtoupper($m[1]);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }

    private function indexToColumnLetter(int $index): string
    {
        $letter = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letter = chr(ord('A') + $rem) . $letter;
            $n = intdiv($n - 1, 26);
        }

        return $letter;
    }
}
