<?php

namespace App\Services\Tools;

use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use ZipArchive;

class BomSpreadsheetParser
{
    public const MAX_ROWS = 500;

    public const MAX_COLUMNS = 64;

    public const MAX_ZIP_ENTRIES = 100;

    public const MAX_ENTRY_UNCOMPRESSED_BYTES = 5_242_880; // 5 MB

    public const MAX_TOTAL_UNCOMPRESSED_BYTES = 10_485_760; // 10 MB

    public const MAX_COMPRESSION_RATIO = 100.0;

    public const MAX_CELLS = 35_000;

    public const MAX_QTY_PER_BOARD = 1_000_000;

    /**
     * Parse an uploaded CSV/TXT/XLSX file into normalized BOM rows.
     * Rejects oversize files/rows/columns/zip-bombs with explicit validation errors (never silently truncates).
     *
     * @return list<array{line_number: int, raw_mpn: string, quantity_per_board: int, designator: ?string, raw_description: ?string}>
     */
    public function parseUploadedFile(
        UploadedFile $file,
        string $colMpn = 'MPN',
        string $colQty = 'Quantity',
        string $colDesignator = 'Designator'
    ): array {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $path = $file->getRealPath();

        if ($path === false || ! is_readable($path)) {
            throw new InvalidArgumentException('Không thể đọc tệp BOM đã tải lên.');
        }

        if ($ext === 'xlsx') {
            $matrix = $this->readXlsxMatrix($path);
        } elseif (in_array($ext, ['csv', 'txt'], true)) {
            $content = file_get_contents($path);
            if ($content === false) {
                throw new InvalidArgumentException('Không thể đọc nội dung tệp CSV.');
            }
            $matrix = $this->parseDelimitedText($content);
        } else {
            throw new InvalidArgumentException('Định dạng tệp không được hỗ trợ. Chỉ chấp nhận CSV, TXT hoặc XLSX.');
        }

        return $this->mapMatrixToBomRows($matrix, $colMpn, $colQty, $colDesignator);
    }

    /**
     * Parse pasted multiline text (CSV/TSV/semicolon, with or without header row).
     *
     * @return list<array{line_number: int, raw_mpn: string, quantity_per_board: int, designator: ?string, raw_description: ?string}>
     */
    public function parseRawLines(
        string $rawLines,
        string $colMpn = 'MPN',
        string $colQty = 'Quantity',
        string $colDesignator = 'Designator'
    ): array {
        $matrix = $this->parseDelimitedText($rawLines);

        return $this->mapMatrixToBomRows($matrix, $colMpn, $colQty, $colDesignator);
    }

    /**
     * @return list<list<string>>
     */
    private function parseDelimitedText(string $text): array
    {
        $clean = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
        $lines = preg_split('/\r\n|\r|\n/', trim($clean)) ?: [];
        $lines = array_values(array_filter($lines, static fn (string $l): bool => trim($l) !== ''));

        if ($lines === []) {
            return [];
        }

        // Allow up to MAX_ROWS + 1 (header + MAX_ROWS data rows); exact data row limit enforced in mapMatrixToBomRows
        if (count($lines) > self::MAX_ROWS + 1) {
            throw new InvalidArgumentException('Danh sách BOM vượt quá giới hạn tối đa '.self::MAX_ROWS.' dòng dữ liệu.');
        }

        $first = $lines[0];
        $delimiter = ',';
        if (substr_count($first, "\t") > substr_count($first, ',')) {
            $delimiter = "\t";
        } elseif (substr_count($first, ';') > substr_count($first, ',')) {
            $delimiter = ';';
        }

        $rows = [];
        foreach ($lines as $line) {
            $parsed = str_getcsv($line, $delimiter, '"', '\\');
            if (count($parsed) > self::MAX_COLUMNS) {
                throw new InvalidArgumentException('Số cột trong tệp BOM vượt quá giới hạn cho phép ('.self::MAX_COLUMNS.' cột).');
            }
            $rows[] = array_map(static fn ($cell): string => trim((string) $cell), $parsed);
        }

        return $rows;
    }

    /**
     * Safely read the first worksheet of an XLSX archive with strict zip-bomb, encryption,
     * XXE/DOCTYPE, row/column/cell quotas BEFORE extracting XML payloads.
     *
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
            throw new InvalidArgumentException('Máy chủ chưa bật tiện ích PHP ZipArchive để đọc XLSX; vui lòng tải tệp CSV.');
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
                        throw new InvalidArgumentException('Tệp XLSX vượt quá giới hạn tối đa '.self::MAX_ROWS.' dòng dữ liệu.');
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

    /**
     * @param  list<list<string>>  $matrix
     * @return list<array{line_number: int, raw_mpn: string, quantity_per_board: int, designator: ?string, raw_description: ?string}>
     */
    private function mapMatrixToBomRows(
        array $matrix,
        string $colMpn,
        string $colQty,
        string $colDesignator
    ): array {
        if ($matrix === []) {
            return [];
        }

        $header = array_map(static fn (string $h): string => strtolower(trim($h)), $matrix[0]);

        $mpnAliases = array_filter([strtolower(trim($colMpn)), 'mpn', 'part number', 'manufacturer part number', 'part', 'sku']);
        $qtyAliases = array_filter([strtolower(trim($colQty)), 'quantity', 'qty', 'count', 'so luong', 'số lượng']);
        $desAliases = array_filter([strtolower(trim($colDesignator)), 'designator', 'reference', 'ref', 'refdes']);
        $descAliases = ['description', 'desc', 'comment', 'mo ta', 'mô tả'];

        $mpnIdx = $this->findColumnIndex($header, $mpnAliases);
        $qtyIdx = $this->findColumnIndex($header, $qtyAliases);
        $desIdx = $this->findColumnIndex($header, $desAliases);
        $descIdx = $this->findColumnIndex($header, $descAliases);

        $hasHeaderRow = $mpnIdx !== null || $qtyIdx !== null || $desIdx !== null;
        $startRow = $hasHeaderRow ? 1 : 0;

        $mpnIdx ??= 0;
        $qtyIdx ??= 1;
        $desIdx ??= 2;

        $rows = [];
        $lineNumber = 1;
        for ($i = $startRow, $total = count($matrix); $i < $total; $i++) {
            $row = $matrix[$i];
            $rawMpn = trim((string) ($row[$mpnIdx] ?? ''));
            if ($rawMpn === '') {
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                throw new InvalidArgumentException('Danh sách BOM vượt quá giới hạn tối đa '.self::MAX_ROWS.' dòng dữ liệu.');
            }

            $hasExplicitQtyCell = array_key_exists($qtyIdx, $row) && trim((string) $row[$qtyIdx]) !== '';
            if (! $hasExplicitQtyCell) {
                $qty = 1;
            } else {
                $rawQty = trim((string) $row[$qtyIdx]);
                $sourceRowNum = $i + 1;
                if (! preg_match('/^\d+$/', $rawQty)) {
                    throw new InvalidArgumentException("Dòng {$sourceRowNum} ({$rawMpn}): số lượng '{$rawQty}' không hợp lệ (chỉ chấp nhận số nguyên dương).");
                }
                if (strlen($rawQty) > 9 || (int) $rawQty < 1 || (int) $rawQty > self::MAX_QTY_PER_BOARD) {
                    throw new InvalidArgumentException("Dòng {$sourceRowNum} ({$rawMpn}): số lượng '{$rawQty}' vượt ngoài khoảng cho phép (1 đến ".self::MAX_QTY_PER_BOARD.').');
                }
                $qty = (int) $rawQty;
            }

            $designator = isset($row[$desIdx]) && trim((string) $row[$desIdx]) !== ''
                ? mb_substr(trim((string) $row[$desIdx]), 0, 120)
                : null;
            $description = ($descIdx !== null && isset($row[$descIdx]) && trim((string) $row[$descIdx]) !== '')
                ? mb_substr(trim((string) $row[$descIdx]), 0, 300)
                : null;

            $rows[] = [
                'line_number' => $lineNumber++,
                'raw_mpn' => mb_substr($rawMpn, 0, 120),
                'quantity_per_board' => $qty,
                'designator' => $designator,
                'raw_description' => $description,
            ];
        }

        return $rows;
    }

    /**
     * @param  list<string>  $header
     * @param  list<string>  $aliases
     */
    private function findColumnIndex(array $header, array $aliases): ?int
    {
        foreach ($aliases as $alias) {
            $idx = array_search($alias, $header, true);
            if ($idx !== false) {
                return (int) $idx;
            }
        }

        return null;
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
}
