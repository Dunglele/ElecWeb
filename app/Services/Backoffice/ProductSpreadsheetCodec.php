<?php

namespace App\Services\Backoffice;

use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use ZipArchive;

class ProductSpreadsheetCodec
{
    public const MAX_ROWS = 500;

    public const MAX_COLUMNS = 64;

    public const MAX_ZIP_ENTRIES = 100;

    public const MAX_ENTRY_UNCOMPRESSED_BYTES = 5_242_880; // 5 MB

    public const MAX_TOTAL_UNCOMPRESSED_BYTES = 10_485_760; // 10 MB

    public const MAX_COMPRESSION_RATIO = 100.0;

    public const MAX_CELLS = 35_000;

    /**
     * Read CSV/TXT/XLSX into a 2D string matrix (first row is header).
     * Rejects zip bombs, encrypted XLSX, XXE, invalid cell coordinates, and >500 data rows explicitly.
     *
     * @return list<list<string>>
     */
    public function readMatrix(UploadedFile $file): array
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $path = $file->getRealPath();

        if ($path === false || ! is_readable($path)) {
            throw new InvalidArgumentException('Không thể đọc tệp bảng tính đã tải lên.');
        }

        if ($ext === 'xlsx') {
            return $this->readXlsxMatrix($path);
        }

        if (in_array($ext, ['csv', 'txt'], true)) {
            $content = file_get_contents($path);
            if ($content === false) {
                throw new InvalidArgumentException('Không thể đọc nội dung tệp CSV.');
            }

            return $this->parseCsvMatrix($content);
        }

        throw new InvalidArgumentException('Định dạng tệp không được hỗ trợ. Chỉ chấp nhận CSV, TXT hoặc XLSX.');
    }

    /**
     * Build a genuine OOXML (.xlsx) workbook binary using PHP ZipArchive (zero external Composer packages).
     * Formula-injection characters at cell start are neutralized before XML encoding.
     *
     * @param  list<string>  $headers
     * @param  list<list<string|int|float>>  $rows
     */
    public function buildXlsx(array $headers, array $rows, string $sheetName = 'Products'): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new InvalidArgumentException('Máy chủ chưa bật tiện ích PHP ZipArchive để xuất tệp XLSX.');
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'ew_xlsx_');
        if ($tmpFile === false) {
            throw new InvalidArgumentException('Không thể khởi tạo tệp tạm để xuất XLSX.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            throw new InvalidArgumentException('Không thể tạo tệp lưu trữ XLSX.');
        }

        $safeSheetName = preg_replace('/[\[\]\:\*\?\/\\\\]/', '', mb_substr($sheetName, 0, 31)) ?: 'Sheet1';

        try {
            $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
            $zip->addFromString('_rels/.rels', $this->rootRelsXml());
            $zip->addFromString('xl/workbook.xml', $this->workbookXml($safeSheetName));
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
            $zip->addFromString('xl/worksheets/sheet1.xml', $this->worksheetXml($headers, $rows));
            $zip->close();

            $binary = file_get_contents($tmpFile);
            if ($binary === false) {
                throw new InvalidArgumentException('Không thể đọc nội dung tệp XLSX vừa xuất.');
            }

            return $binary;
        } finally {
            @unlink($tmpFile);
        }
    }

    public function neutralizeSpreadsheetCell(string $val): string
    {
        if ($val !== '' && in_array($val[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$val;
        }

        return $val;
    }

    /**
     * @return list<list<string>>
     */
    private function parseCsvMatrix(string $content): array
    {
        $clean = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $lines = preg_split('/\r\n|\r|\n/', trim($clean)) ?: [];
        $lines = array_values(array_filter($lines, static fn (string $l): bool => trim($l) !== ''));

        if ($lines === []) {
            return [];
        }

        if (count($lines) > self::MAX_ROWS + 1) {
            throw new InvalidArgumentException('Tệp import vượt quá giới hạn tối đa '.self::MAX_ROWS.' dòng sản phẩm (không tự động cắt bỏ dữ liệu).');
        }

        $first = $lines[0];
        $delimiter = ',';
        if (substr_count($first, ';') > substr_count($first, ',')) {
            $delimiter = ';';
        } elseif (substr_count($first, "\t") > substr_count($first, ',')) {
            $delimiter = "\t";
        }

        $matrix = [];
        foreach ($lines as $line) {
            $cells = str_getcsv($line, $delimiter, '"', '\\');
            if (count($cells) > self::MAX_COLUMNS) {
                throw new InvalidArgumentException('Số cột trong tệp import vượt quá giới hạn cho phép ('.self::MAX_COLUMNS.' cột).');
            }
            $matrix[] = array_map(static fn ($c): string => trim((string) $c), $cells);
        }

        return $matrix;
    }

    /**
     * @return list<list<string>>
     */
    private function readXlsxMatrix(string $filePath): array
    {
        $handle = fopen($filePath, 'rb');
        $magic = $handle ? fread($handle, 4) : '';
        if ($handle) {
            fclose($handle);
        }
        if ($magic !== "PK\x03\x04") {
            throw new InvalidArgumentException('Tệp XLSX không hợp lệ (sai chữ ký ZIP).');
        }

        if (! class_exists(ZipArchive::class)) {
            throw new InvalidArgumentException('Máy chủ chưa bật tiện ích PHP ZipArchive để đọc tệp XLSX.');
        }

        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            throw new InvalidArgumentException('Không thể mở tệp XLSX.');
        }

        try {
            $this->assertSafeZipQuota($zip);

            $sharedStrings = [];
            $sharedXml = $this->readXmlEntrySafely($zip, 'xl/sharedStrings.xml', required: false);
            if ($sharedXml !== null) {
                $sst = $this->parseXmlSafely($sharedXml, 'xl/sharedStrings.xml');
                foreach ($sst->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } else {
                        $buf = '';
                        foreach ($si->r as $run) {
                            $buf .= (string) ($run->t ?? '');
                        }
                        $sharedStrings[] = $buf;
                    }
                }
            }

            $sheetXml = $this->readXmlEntrySafely($zip, 'xl/worksheets/sheet1.xml', required: true);
            $sheet = $this->parseXmlSafely((string) $sheetXml, 'xl/worksheets/sheet1.xml');

            if (! isset($sheet->sheetData)) {
                throw new InvalidArgumentException('Không thể phân tích cấu trúc sheetData của tệp XLSX.');
            }

            $matrix = [];
            $rowCount = 0;
            $cellCount = 0;

            foreach ($sheet->sheetData->row as $row) {
                $cells = [];
                foreach ($row->c as $cell) {
                    $cellCount++;
                    if ($cellCount > self::MAX_CELLS) {
                        throw new InvalidArgumentException('Tệp XLSX vượt quá giới hạn tổng số ô cho phép ('.self::MAX_CELLS.').');
                    }

                    $ref = trim((string) ($cell['r'] ?? ''));
                    if ($ref === '' || ! preg_match('/^([A-Za-z]{1,4})(\d+)$/', $ref, $matches)) {
                        throw new InvalidArgumentException("Tọa độ ô XLSX không hợp lệ: '{$ref}'.");
                    }

                    $colIdx = $this->columnLettersToIndex($matches[1]);
                    if ($colIdx >= self::MAX_COLUMNS) {
                        throw new InvalidArgumentException('Tệp XLSX có cột vượt giới hạn tối đa cho phép ('.self::MAX_COLUMNS.' cột).');
                    }

                    $type = (string) ($cell['t'] ?? '');
                    if ($type === 's') {
                        $idx = (int) ($cell->v ?? -1);
                        $value = $sharedStrings[$idx] ?? '';
                    } elseif ($type === 'inlineStr') {
                        $value = (string) ($cell->is->t ?? '');
                    } else {
                        $value = (string) ($cell->v ?? '');
                    }

                    $cells[$colIdx] = trim($value);
                }

                if ($cells !== []) {
                    $rowCount++;
                    if ($rowCount > self::MAX_ROWS + 1) {
                        throw new InvalidArgumentException('Tệp XLSX vượt quá giới hạn tối đa '.self::MAX_ROWS.' dòng sản phẩm (không tự động cắt bỏ dữ liệu).');
                    }

                    $maxCol = max(array_keys($cells));
                    $normalized = [];
                    for ($i = 0; $i <= $maxCol; $i++) {
                        $normalized[] = $cells[$i] ?? '';
                    }
                    $matrix[] = $normalized;
                }
            }

            return $matrix;
        } finally {
            $zip->close();
        }
    }

    private function assertSafeZipQuota(ZipArchive $zip): void
    {
        if ($zip->numFiles <= 0 || $zip->numFiles > self::MAX_ZIP_ENTRIES) {
            throw new InvalidArgumentException('Tệp XLSX chứa số lượng mục nén không hợp lệ (tối đa '.self::MAX_ZIP_ENTRIES.' mục).');
        }

        $totalUncompressed = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false) {
                throw new InvalidArgumentException('Không thể kiểm tra metadata nén của tệp XLSX.');
            }

            if ((int) ($stat['encryption_method'] ?? 0) !== 0) {
                throw new InvalidArgumentException('Không hỗ trợ tệp XLSX được mã hóa/đặt mật khẩu.');
            }

            $size = (int) ($stat['size'] ?? 0);
            $compSize = (int) ($stat['comp_size'] ?? 0);

            if ($size < 0 || $size > self::MAX_ENTRY_UNCOMPRESSED_BYTES) {
                throw new InvalidArgumentException('Tệp XLSX có mục vượt kích thước giải nén cho phép (tối đa 5MB/mục).');
            }

            $totalUncompressed += $size;
            if ($totalUncompressed > self::MAX_TOTAL_UNCOMPRESSED_BYTES) {
                throw new InvalidArgumentException('Tổng kích thước giải nén của tệp XLSX vượt quá 10MB.');
            }

            if ($size > 524_288 && $compSize > 0 && ($size / $compSize) > self::MAX_COMPRESSION_RATIO) {
                throw new InvalidArgumentException('Tệp XLSX bị từ chối do tỷ lệ nén bất thường (nghi ngờ zip bomb).');
            }
        }
    }

    private function readXmlEntrySafely(ZipArchive $zip, string $entryName, bool $required): ?string
    {
        $index = $zip->locateName($entryName);
        if ($index === false) {
            if ($required) {
                throw new InvalidArgumentException("Tệp XLSX thiếu thành phần bắt buộc '{$entryName}'.");
            }

            return null;
        }

        $stat = $zip->statIndex($index);
        if ($stat === false || (int) ($stat['size'] ?? 0) > self::MAX_ENTRY_UNCOMPRESSED_BYTES) {
            throw new InvalidArgumentException("Thành phần '{$entryName}' vượt quá kích thước cho phép.");
        }

        $xml = $zip->getFromIndex($index);
        if (! is_string($xml) || $xml === '') {
            if ($required) {
                throw new InvalidArgumentException("Không thể đọc nội dung '{$entryName}'.");
            }

            return null;
        }

        if (strlen($xml) > self::MAX_ENTRY_UNCOMPRESSED_BYTES) {
            throw new InvalidArgumentException("Nội dung giải nén '{$entryName}' vượt giới hạn cho phép.");
        }

        return $xml;
    }

    private function parseXmlSafely(string $xml, string $entryName): \SimpleXMLElement
    {
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new InvalidArgumentException("Tệp XLSX bị từ chối vì chứa khai báo XML không an toàn trong '{$entryName}'.");
        }

        $parsed = @simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($parsed === false) {
            throw new InvalidArgumentException("Không thể phân tích cú pháp XML trong '{$entryName}'.");
        }

        return $parsed;
    }

    private function columnLettersToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $index - 1);
    }

    private function indexToColumnLetters(int $index): string
    {
        $letters = '';
        $num = $index + 1;
        while ($num > 0) {
            $rem = ($num - 1) % 26;
            $letters = chr(ord('A') + $rem).$letters;
            $num = intdiv($num - 1, 26);
        }

        return $letters;
    }

    private function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'</Types>';
    }

    private function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function workbookXml(string $sheetName): string
    {
        $escaped = htmlspecialchars($sheetName, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.$escaped.'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    private function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'</Relationships>';
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string|int|float>>  $rows
     */
    private function worksheetXml(array $headers, array $rows): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';

        $allRows = array_merge([$headers], $rows);
        foreach ($allRows as $rIdx => $cells) {
            $rowNum = $rIdx + 1;
            $xml .= '<row r="'.$rowNum.'">';
            foreach ($cells as $cIdx => $rawVal) {
                $colRef = $this->indexToColumnLetters($cIdx).$rowNum;
                if (is_int($rawVal) || is_float($rawVal)) {
                    $xml .= '<c r="'.$colRef.'"><v>'.$rawVal.'</v></c>';
                } else {
                    $safe = $this->neutralizeSpreadsheetCell((string) $rawVal);
                    $escaped = htmlspecialchars($safe, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $xml .= '<c r="'.$colRef.'" t="inlineStr"><is><t>'.$escaped.'</t></is></c>';
                }
            }
            $xml .= '</row>';
        }

        $xml .= '</sheetData></worksheet>';

        return $xml;
    }
}
