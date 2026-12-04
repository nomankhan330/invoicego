<?php

namespace App\Services;

use Carbon\Carbon;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class BulkInvoiceSpreadsheetParser
{
    /**
     * Normalized header aliases mapped to canonical field keys.
     *
     * @var array<string, string>
     */
    protected const HEADER_ALIASES = [
        // Invoice metadata
        'invoice reference' => 'invoice_ref',
        'invoice ref' => 'invoice_ref',
        'reference' => 'invoice_ref',
        'reference no' => 'invoice_ref',
        'reference invoice no' => 'invoice_ref',
        'invoice no' => 'invoice_ref',
        'invoice number' => 'invoice_ref',

        'invoice type' => 'invoice_type',
        'invoice type standard credit note debit note' => 'invoice_type',

        'invoice date' => 'invoice_date',
        'invoice date yy mm dd' => 'invoice_date',
        'invoice date yyyy mm dd' => 'invoice_date',
        'date' => 'invoice_date',

        'invoice time' => 'invoice_time',
        'invoice time hh mm ss' => 'invoice_time',
        'time' => 'invoice_time',

        'payment mode' => 'payment_mode',
        'payment mode cash bank card' => 'payment_mode',
        'payment method' => 'payment_mode',

        // Buyer details
        'buyer ntn cnic' => 'buyer_ntn',
        'buyer ntn cnic 13 digit cnic or ntn' => 'buyer_ntn',
        'buyer ntn or cnic' => 'buyer_ntn',
        'buyer ntn' => 'buyer_ntn',
        'ntn cnic' => 'buyer_ntn',
        'ntn' => 'buyer_ntn',
        'cnic' => 'buyer_ntn',

        'buyer name' => 'buyer_name',
        'customer name' => 'buyer_name',

        'buyer province' => 'buyer_province',
        'province' => 'buyer_province',

        'buyer type' => 'buyer_type',
        'buyer type registered unregistered' => 'buyer_type',
        'registration type' => 'buyer_type',
        'buyer registration type' => 'buyer_type',

        'buyer address' => 'buyer_address',
        'address' => 'buyer_address',

        // Item details
        'sale type' => 'sale_type',

        'hs code' => 'hs_code',
        'hs code e g 0101 2100' => 'hs_code',
        'hs pct code' => 'hs_code',
        'pct code' => 'hs_code',

        'tax rate' => 'tax_rate',
        'sales tax rate' => 'tax_rate',
        'rate' => 'tax_rate',

        'product description' => 'product_description',
        'item description' => 'product_description',
        'description' => 'product_description',
        'product name' => 'product_description',

        'uom' => 'uom',
        'unit of measure' => 'uom',
        'unit' => 'uom',

        'quantity' => 'quantity',
        'qty' => 'quantity',

        'unit price' => 'unit_price',
        'price' => 'unit_price',

        'discount' => 'discount',
        'discount amount' => 'discount',

        'sales tax' => 'sales_tax',
        'sales tax amount' => 'sales_tax',
        'sales tax applicable' => 'sales_tax',

        'fixed retail price' => 'fixed_retail_price',
        'fixed or retail price' => 'fixed_retail_price',
        'fixed notified value' => 'fixed_retail_price',
        'fixed notified value or retail price' => 'fixed_retail_price',
        'retail price' => 'fixed_retail_price',

        'extra tax' => 'extra_tax',
        'extra tax amount' => 'extra_tax',

        'further tax' => 'further_tax',
        'further tax amount' => 'further_tax',

        'sro schedule no' => 'sro_schedule_no',
        'sro no' => 'sro_schedule_no',
        'sro no schedule no' => 'sro_schedule_no',

        'sro item serial no' => 'sro_item_serial',
        'sro item serial' => 'sro_item_serial',
        'item s no' => 'sro_item_serial',
        'item serial no' => 'sro_item_serial',

        'fed payable' => 'fed_payable',
        'fed payable amount' => 'fed_payable',
        'fed' => 'fed_payable',

        'st withheld' => 'st_withheld',
        'st withheld at source' => 'st_withheld',
        'sales tax withheld' => 'st_withheld',
        'sales tax withheld at source' => 'st_withheld',
    ];

    /**
     * Parse an uploaded .xlsx or .csv file into grouped invoice payloads ready for InvoiceService.
     *
     * @return array<int, array<string, mixed>>
     */
    public function parse(string $filePath, ?string $originalFilename = null): array
    {
        $rawRows = $this->isXlsxFile($filePath, $originalFilename)
            ? $this->readXlsxRows($filePath)
            : $this->readCsvRows($filePath);

        if (empty($rawRows)) {
            return [];
        }

        // Locate header row (handles Row 1 in CSV and Row 3 in the official InvoiceGO XLSX template)
        [$headerRowIdx, $colMap, $percentHeaders] = $this->detectHeaderRow($rawRows);

        if ($headerRowIdx === null || empty($colMap)) {
            return [];
        }

        $todayPkt = Carbon::now('Asia/Karachi')->format('Y-m-d');
        $nowTimePkt = Carbon::now('Asia/Karachi')->format('H:i:s');

        $hasRefColumn = isset($colMap['invoice_ref']);
        $hasFurtherTaxColumn = isset($colMap['further_tax']);
        $extraTaxIsPercentHeader = !empty($percentHeaders['extra_tax']);

        $grouped = [];
        $groupedOrder = [];
        $lastGroupKey = null;
        $autoInvoiceSeq = 0;

        for ($r = $headerRowIdx + 1; $r < count($rawRows); $r++) {
            $row = $rawRows[$r];

            $ref = $this->cellText($row, $colMap['invoice_ref'] ?? null);
            $buyerName = $this->cellText($row, $colMap['buyer_name'] ?? null);
            $buyerNtn = $this->normalizeNtnCnic($this->cellRaw($row, $colMap['buyer_ntn'] ?? null));
            $hsCode = $this->cellText($row, $colMap['hs_code'] ?? null);
            $productDesc = $this->cellText($row, $colMap['product_description'] ?? null);
            $unitPriceRaw = $this->cellRaw($row, $colMap['unit_price'] ?? null);
            $qtyRaw = $this->cellRaw($row, $colMap['quantity'] ?? null);

            // Skip completely empty rows or rows with no buyer AND no item data
            $hasBuyerData = ($buyerName !== '' || $buyerNtn !== '');
            $hasItemData = ($hsCode !== '' || $productDesc !== '' || $unitPriceRaw !== '' || $qtyRaw !== '');
            if (!$hasBuyerData && !$hasItemData && $ref === '') {
                continue;
            }

            // Skip rows that have neither an HS code nor a product description nor a buyer name
            if (!$hasBuyerData && !$hasItemData) {
                continue;
            }

            // Determine grouping key
            if ($hasRefColumn && $ref !== '') {
                $groupKey = 'ref:' . $ref;
            } elseif (!$hasBuyerData && $lastGroupKey !== null) {
                // Multi-line continuation row under the previous invoice (when Buyer columns are left blank)
                $groupKey = $lastGroupKey;
            } else {
                $autoInvoiceSeq++;
                $groupKey = 'row:' . $autoInvoiceSeq;
            }

            if (!isset($grouped[$groupKey])) {
                $invoiceDate = $this->parseDate($this->cellMeta($row, $colMap['invoice_date'] ?? null), $todayPkt);
                $invoiceTime = $this->parseTime($this->cellMeta($row, $colMap['invoice_time'] ?? null), $nowTimePkt);
                $invoiceType = $this->normalizeInvoiceType($this->cellText($row, $colMap['invoice_type'] ?? null));
                $paymentMode = $this->normalizePaymentMode($this->cellText($row, $colMap['payment_mode'] ?? null));
                $buyerProvince = $this->normalizeProvince($this->cellText($row, $colMap['buyer_province'] ?? null));
                $buyerAddress = $this->cellText($row, $colMap['buyer_address'] ?? null) ?: 'Pakistan';
                $buyerType = $this->normalizeBuyerType($this->cellText($row, $colMap['buyer_type'] ?? null), $buyerNtn);

                $grouped[$groupKey] = [
                    'ref' => $ref !== '' ? $ref : null,
                    'date' => $invoiceDate,
                    'time' => $invoiceTime,
                    'type' => $invoiceType,
                    'payment_mode' => $paymentMode,
                    'buyer_name' => $buyerName !== '' ? $buyerName : 'Bulk Buyer',
                    'buyer_ntn' => $buyerNtn,
                    'buyer_province' => $buyerProvince,
                    'buyer_address' => $buyerAddress,
                    'buyer_type' => $buyerType,
                    'items' => [],
                ];
                $groupedOrder[] = $groupKey;
            }

            $lastGroupKey = $groupKey;
            $invBuyerType = $grouped[$groupKey]['buyer_type'];

            $saleType = $this->cellText($row, $colMap['sale_type'] ?? null) ?: 'Goods at Standard Rate (Default)';
            $quantity = $this->parsePositiveFloat($qtyRaw, 1.0);
            $unitPrice = $this->parseNonNegativeFloat($unitPriceRaw, 0.0);
            $valueExclTax = round($quantity * $unitPrice, 2);

            $taxRateMeta = $this->cellMeta($row, $colMap['tax_rate'] ?? null);
            $rawTaxRateLabel = trim((string) ($taxRateMeta['raw'] ?? ''));
            $isExemptSale = stripos($saleType, 'exempt') !== false || strcasecmp($rawTaxRateLabel, 'Exempt') === 0;
            $taxRate = $isExemptSale ? 0.0 : $this->parsePercentage($taxRateMeta, 18.0);
            $discount = $this->parseNonNegativeFloat($this->cellRaw($row, $colMap['discount'] ?? null), 0.0);
            $salesTaxRaw = $this->parseNonNegativeFloat($this->cellRaw($row, $colMap['sales_tax'] ?? null), 0.0);

            // Fixed / Retail Price: protect against total line value (= qty * unitPrice) being multiplied by qty again
            $fixedRetailRaw = $this->parseNonNegativeFloat($this->cellRaw($row, $colMap['fixed_retail_price'] ?? null), 0.0);
            $fixedRetailPerUnit = $this->resolveFixedRetailPrice($fixedRetailRaw, $quantity, $unitPrice, $saleType);
            $taxableBase = $fixedRetailPerUnit > 0 ? round($fixedRetailPerUnit * $quantity, 2) : $valueExclTax;

            // Extra Tax (% if column header specifies %, otherwise direct PKR amount)
            $extraTaxMeta = $this->cellMeta($row, $colMap['extra_tax'] ?? null);
            $extraTaxAmount = 0.0;
            if ($extraTaxMeta !== null && $extraTaxMeta['raw'] !== '') {
                if ($extraTaxIsPercentHeader || !empty($extraTaxMeta['is_percent']) || str_contains((string) $extraTaxMeta['raw'], '%')) {
                    $extraRate = $this->parsePercentage($extraTaxMeta, 0.0);
                    $extraTaxAmount = $extraRate > 0 ? round(($taxableBase * $extraRate) / 100, 2) : 0.0;
                } else {
                    $extraTaxAmount = $this->parseNonNegativeFloat($extraTaxMeta['raw'], 0.0);
                }
            }

            // Further Tax (%)
            $furtherTaxMeta = $this->cellMeta($row, $colMap['further_tax'] ?? null);
            $furtherTaxRate = 0.0;
            $cancelFurtherTax = true;
            if ($furtherTaxMeta !== null && $furtherTaxMeta['raw'] !== '') {
                $parsedFurtherRate = $this->parsePercentage($furtherTaxMeta, 0.0);
                if ($parsedFurtherRate > 0) {
                    $furtherTaxRate = $parsedFurtherRate;
                    $cancelFurtherTax = false;
                } else {
                    $furtherTaxRate = 0.0;
                    $cancelFurtherTax = true;
                }
            } elseif (!$isExemptSale && !$hasFurtherTaxColumn && $invBuyerType === 'unregistered') {
                // Legacy CSV without Further Tax column defaults unregistered buyers to 4%
                $furtherTaxRate = 4.00;
                $cancelFurtherTax = false;
            } elseif (!$isExemptSale && $hasFurtherTaxColumn && $invBuyerType === 'unregistered') {
                // Blank Further Tax cell on unregistered buyer defaults to 4%
                $furtherTaxRate = 4.00;
                $cancelFurtherTax = false;
            }

            $fedPayable = $this->parseNonNegativeFloat($this->cellRaw($row, $colMap['fed_payable'] ?? null), 0.0);
            $stWithheldAmount = $this->parseNonNegativeFloat($this->cellRaw($row, $colMap['st_withheld'] ?? null), 0.0);
            $sroScheduleNo = $this->cellText($row, $colMap['sro_schedule_no'] ?? null);
            $sroItemSerial = $this->cellText($row, $colMap['sro_item_serial'] ?? null);

            $itemPayload = [
                'sale_type' => $saleType,
                'hs_code' => $hsCode !== '' ? $hsCode : '0101.2100',
                'product_description' => $productDesc !== '' ? $productDesc : 'Bulk Item',
                'uom' => $this->cellText($row, $colMap['uom'] ?? null) ?: 'NOS',
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'tax_rate' => $taxRate,
                'tax_rate_label' => $isExemptSale ? 'Exempt' : ($rawTaxRateLabel !== '' ? $rawTaxRateLabel : null),
                'retail_price' => $fixedRetailPerUnit,
                'fixed_notified_value' => $fixedRetailPerUnit,
                'discount_amount' => $discount,
                'extra_tax_amount' => $extraTaxAmount,
                'further_tax_rate' => $furtherTaxRate,
                'cancel_further_tax' => $cancelFurtherTax,
                'fed_payable_amount' => $fedPayable,
                'st_withheld_amount' => $stWithheldAmount,
                'sro_schedule_no' => $sroScheduleNo !== '' ? $sroScheduleNo : null,
                'sro_item_serial' => $sroItemSerial !== '' ? $sroItemSerial : null,
            ];

            // Only override auto-calculated sales tax when a positive explicit amount is provided
            if ($salesTaxRaw > 0) {
                $itemPayload['sales_tax_amount'] = $salesTaxRaw;
            }

            $grouped[$groupKey]['items'][] = $itemPayload;
        }

        $result = [];
        foreach ($groupedOrder as $key) {
            if (!empty($grouped[$key]['items'])) {
                $result[] = $grouped[$key];
            }
        }

        return $result;
    }

    /**
     * Detect whether the uploaded file is an .xlsx ZIP workbook.
     */
    protected function isXlsxFile(string $filePath, ?string $originalFilename = null): bool
    {
        if ($originalFilename && strtolower(pathinfo($originalFilename, PATHINFO_EXTENSION)) === 'xlsx') {
            return true;
        }

        $fh = @fopen($filePath, 'rb');
        if ($fh === false) {
            return false;
        }
        $magic = fread($fh, 4);
        fclose($fh);

        return $magic === "PK\x03\x04";
    }

    /**
     * Read all rows from the primary worksheet of an .xlsx workbook using ZipArchive + SimpleXML.
     *
     * @return array<int, array<int, array{raw: string, is_percent: bool, is_date: bool, is_time: bool}>>
     */
    protected function readXlsxRows(string $filePath): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to read .xlsx files.');
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('Unable to open the uploaded Excel (.xlsx) file. Please ensure it is a valid .xlsx workbook.');
        }

        try {
            $sharedStrings = $this->loadSharedStrings($zip);
            $styleFormats = $this->loadStyleFormats($zip);
            $sheetPath = $this->resolveFirstWorksheetPath($zip);

            $sheetXml = $this->readZipEntrySafely($zip, $sheetPath);
            if ($sheetXml === null) {
                return [];
            }

            $sheet = $this->loadXmlSafely($sheetXml);
            if ($sheet === null) {
                return [];
            }

            $rows = [];
            if (!isset($sheet->sheetData->row)) {
                return [];
            }

            foreach ($sheet->sheetData->row as $rowEl) {
                $rowCells = [];
                foreach ($rowEl->c as $cellEl) {
                    $ref = (string) ($cellEl['r'] ?? '');
                    $colIdx = $this->columnRefToIndex($ref);
                    if ($colIdx < 0) {
                        continue;
                    }

                    $cellType = (string) ($cellEl['t'] ?? '');
                    $styleIdx = isset($cellEl['s']) ? (int) $cellEl['s'] : -1;
                    $fmt = $styleFormats[$styleIdx] ?? ['is_percent' => false, 'is_date' => false, 'is_time' => false];

                    $value = '';
                    if ($cellType === 's') {
                        $ssIndex = (int) ((string) ($cellEl->v ?? -1));
                        $value = $sharedStrings[$ssIndex] ?? '';
                    } elseif ($cellType === 'inlineStr') {
                        $value = $this->extractInlineString($cellEl);
                    } elseif ($cellType === 'b') {
                        $value = ((string) ($cellEl->v ?? '0')) === '1' ? 'TRUE' : 'FALSE';
                    } else {
                        $value = (string) ($cellEl->v ?? '');
                    }

                    $rowCells[$colIdx] = [
                        'raw' => trim($value),
                        'is_percent' => $cellType === '' && $fmt['is_percent'],
                        'is_date' => $cellType === '' && $fmt['is_date'],
                        'is_time' => $cellType === '' && $fmt['is_time'],
                    ];
                }

                if (!empty($rowCells)) {
                    $rows[] = $rowCells;
                }
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    /**
     * Read all rows from a CSV file into the same cell structure as XLSX rows.
     *
     * @return array<int, array<int, array{raw: string, is_percent: bool, is_date: bool, is_time: bool}>>
     */
    protected function readCsvRows(string $filePath): array
    {
        $rows = [];
        $handle = @fopen($filePath, 'r');
        if ($handle === false) {
            return [];
        }

        $isFirst = true;
        while (($data = fgetcsv($handle, 8192, ',')) !== false) {
            if ($isFirst && isset($data[0])) {
                // Strip UTF-8 BOM if exported from Excel
                $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', $data[0]);
                $isFirst = false;
            }

            $rowCells = [];
            $hasContent = false;
            foreach ($data as $colIdx => $val) {
                $trimmed = trim((string) $val);
                if ($trimmed !== '') {
                    $hasContent = true;
                }
                $rowCells[$colIdx] = [
                    'raw' => $trimmed,
                    'is_percent' => false,
                    'is_date' => false,
                    'is_time' => false,
                ];
            }

            if ($hasContent) {
                $rows[] = $rowCells;
            }
        }

        fclose($handle);

        return $rows;
    }

    /**
     * Read a ZIP entry with a 15 MB decompressed size limit to guard against zip bombs.
     */
    protected function readZipEntrySafely(ZipArchive $zip, string $entryName, int $maxBytes = 15728640): ?string
    {
        $stat = $zip->statName($entryName);
        if (!is_array($stat)) {
            return null;
        }
        if (($stat['size'] ?? 0) > $maxBytes) {
            throw new RuntimeException('Spreadsheet XML entry exceeds safe size limits.');
        }

        $content = $zip->getFromName($entryName);
        if ($content === false || strlen($content) > $maxBytes) {
            return null;
        }

        return $content;
    }

    /**
     * Safely parse XML while rejecting DOCTYPE/ENTITY declarations (XXE / Billion Laughs guard).
     */
    protected function loadXmlSafely(string $xml): ?SimpleXMLElement
    {
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new RuntimeException('Disallowed XML entity declaration detected in uploaded spreadsheet.');
        }

        $parsed = @simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);

        return $parsed instanceof SimpleXMLElement ? $parsed : null;
    }

    /**
     * Load shared strings table from xl/sharedStrings.xml.
     *
     * @return array<int, string>
     */
    protected function loadSharedStrings(ZipArchive $zip): array
    {
        $xmlStr = $this->readZipEntrySafely($zip, 'xl/sharedStrings.xml');
        if ($xmlStr === null) {
            return [];
        }

        $xml = $this->loadXmlSafely($xmlStr);
        if ($xml === null) {
            return [];
        }

        $strings = [];
        foreach ($xml->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string) $si->t;
            } elseif (isset($si->r)) {
                $combined = '';
                foreach ($si->r as $run) {
                    $combined .= (string) ($run->t ?? '');
                }
                $strings[] = $combined;
            } else {
                $strings[] = '';
            }
        }

        return $strings;
    }

    /**
     * Parse xl/styles.xml cellXfs to classify percentage/date/time number formats per style index.
     *
     * @return array<int, array{is_percent: bool, is_date: bool, is_time: bool}>
     */
    protected function loadStyleFormats(ZipArchive $zip): array
    {
        $xmlStr = $this->readZipEntrySafely($zip, 'xl/styles.xml');
        if ($xmlStr === null) {
            return [];
        }

        $xml = $this->loadXmlSafely($xmlStr);
        if ($xml === null) {
            return [];
        }

        $customFormats = [];
        if (isset($xml->numFmts->numFmt)) {
            foreach ($xml->numFmts->numFmt as $nf) {
                $id = (int) ($nf['numFmtId'] ?? 0);
                $customFormats[$id] = (string) ($nf['formatCode'] ?? '');
            }
        }

        $styles = [];
        if (isset($xml->cellXfs->xf)) {
            $idx = 0;
            foreach ($xml->cellXfs->xf as $xf) {
                $numFmtId = (int) ($xf['numFmtId'] ?? 0);
                $code = $customFormats[$numFmtId] ?? '';
                // Remove quoted literals and locale brackets before inspecting format tokens
                $cleanCode = strtolower(preg_replace('/"[^"]*"|\[[^\]]*\]/', '', $code));

                $isPercent = in_array($numFmtId, [9, 10], true) || str_contains($cleanCode, '%');
                $isDate = in_array($numFmtId, [14, 15, 16, 17, 22], true)
                    || ($code !== '' && (str_contains($cleanCode, 'yy') || str_contains($cleanCode, 'dd')));
                $isTime = in_array($numFmtId, [18, 19, 20, 21, 45, 46, 47], true)
                    || ($code !== '' && !$isDate && (str_contains($cleanCode, 'h') || str_contains($cleanCode, 'ss')));

                $styles[$idx] = [
                    'is_percent' => $isPercent,
                    'is_date' => $isDate,
                    'is_time' => $isTime,
                ];
                $idx++;
            }
        }

        return $styles;
    }

    /**
     * Resolve the first worksheet path from xl/workbook.xml + xl/_rels/workbook.xml.rels.
     */
    protected function resolveFirstWorksheetPath(ZipArchive $zip): string
    {
        $wbXml = $this->readZipEntrySafely($zip, 'xl/workbook.xml');
        $relsXml = $this->readZipEntrySafely($zip, 'xl/_rels/workbook.xml.rels');

        if ($wbXml !== null && $relsXml !== null) {
            $wb = $this->loadXmlSafely($wbXml);
            $rels = $this->loadXmlSafely($relsXml);

            if ($wb !== null && $rels !== null) {
                $relMap = [];
                foreach ($rels->Relationship as $rel) {
                    $relMap[(string) $rel['Id']] = (string) $rel['Target'];
                }

                $firstSheet = $wb->sheets->sheet[0] ?? null;
                if ($firstSheet !== null) {
                    $rAttrs = $firstSheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                    $rId = (string) ($rAttrs['id'] ?? '');
                    if ($rId !== '' && isset($relMap[$rId])) {
                        $target = ltrim($relMap[$rId], '/');
                        if (!str_contains($target, '..')) {
                            return str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                        }
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    protected function extractInlineString(SimpleXMLElement $cellEl): string
    {
        if (isset($cellEl->is->t)) {
            return (string) $cellEl->is->t;
        }
        if (isset($cellEl->is->r)) {
            $text = '';
            foreach ($cellEl->is->r as $run) {
                $text .= (string) ($run->t ?? '');
            }

            return $text;
        }

        return '';
    }

    /**
     * Convert Excel column reference (e.g. "A4", "Y3", "AA10") to 0-based column index.
     */
    protected function columnRefToIndex(string $cellRef): int
    {
        if (!preg_match('/^([A-Za-z]+)/', $cellRef, $m)) {
            return -1;
        }

        $letters = strtoupper($m[1]);
        $index = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }

    /**
     * Scan the top rows to locate the actual column header row and build column index map.
     *
     * @return array{0: int|null, 1: array<string, int>, 2: array<string, bool>}
     */
    protected function detectHeaderRow(array $rawRows): array
    {
        $bestIdx = null;
        $bestMap = [];
        $bestPercentHeaders = [];
        $bestScore = 0;

        $limit = min(10, count($rawRows));
        for ($i = 0; $i < $limit; $i++) {
            $colMap = [];
            $percentHeaders = [];

            foreach ($rawRows[$i] as $colIdx => $cell) {
                $rawHeader = trim((string) ($cell['raw'] ?? ''));
                if ($rawHeader === '') {
                    continue;
                }

                $canonical = $this->matchHeaderCanonical($rawHeader);
                if ($canonical !== null && !isset($colMap[$canonical])) {
                    $colMap[$canonical] = $colIdx;
                    if (str_contains($rawHeader, '%')) {
                        $percentHeaders[$canonical] = true;
                    }
                }
            }

            $score = count($colMap);
            if ($score >= 4 && $score > $bestScore) {
                $bestScore = $score;
                $bestIdx = $i;
                $bestMap = $colMap;
                $bestPercentHeaders = $percentHeaders;
            }
        }

        return [$bestIdx, $bestMap, $bestPercentHeaders];
    }

    protected function matchHeaderCanonical(string $rawHeader): ?string
    {
        $normalized = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', ' ', $rawHeader)));
        if (isset(self::HEADER_ALIASES[$normalized])) {
            return self::HEADER_ALIASES[$normalized];
        }

        // Prefix/fuzzy fallback for headers with extra parenthetical hints
        foreach (self::HEADER_ALIASES as $alias => $canonical) {
            if (strlen($alias) >= 6 && str_starts_with($normalized, $alias . ' ')) {
                return $canonical;
            }
        }

        return null;
    }

    protected function cellMeta(array $row, ?int $colIdx): ?array
    {
        if ($colIdx === null || !isset($row[$colIdx])) {
            return null;
        }

        return $row[$colIdx];
    }

    protected function cellRaw(array $row, ?int $colIdx): string
    {
        if ($colIdx === null || !isset($row[$colIdx])) {
            return '';
        }

        return trim((string) ($row[$colIdx]['raw'] ?? ''));
    }

    protected function cellText(array $row, ?int $colIdx): string
    {
        return $this->cellRaw($row, $colIdx);
    }

    protected function parseDate(?array $cellMeta, string $fallback): string
    {
        $raw = trim((string) ($cellMeta['raw'] ?? ''));
        if ($raw === '') {
            return $fallback;
        }

        // Excel serial date number (e.g. 46357 => 2026-12-01)
        if (is_numeric($raw)) {
            $num = (float) $raw;
            if ($num >= 25569 && $num < 100000) {
                return Carbon::create(1899, 12, 30, 0, 0, 0, 'Asia/Karachi')
                    ->addDays((int) floor($num))
                    ->format('Y-m-d');
            }
        }

        // Handle YY.MM.DD or YYYY.MM.DD
        if (preg_match('/^(\d{2})\.(\d{1,2})\.(\d{1,2})$/', $raw, $m)) {
            return sprintf('20%02d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3]);
        }
        if (preg_match('/^(\d{4})[\.\/-](\d{1,2})[\.\/-](\d{1,2})$/', $raw, $m)) {
            return sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3]);
        }
        if (preg_match('/^(\d{1,2})[\.\/-](\d{1,2})[\.\/-](\d{4})$/', $raw, $m)) {
            return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
        }

        try {
            return Carbon::parse($raw, 'Asia/Karachi')->format('Y-m-d');
        } catch (\Throwable) {
            return $fallback;
        }
    }

    protected function parseTime(?array $cellMeta, string $fallback): string
    {
        $raw = trim((string) ($cellMeta['raw'] ?? ''));
        if ($raw === '') {
            return $fallback;
        }

        // Excel fractional day time (e.g. 0.47916666666666669 => 11:30:00)
        if (is_numeric($raw)) {
            $num = (float) $raw;
            if ($num >= 0 && $num < 1) {
                $seconds = (int) round($num * 86400) % 86400;

                return gmdate('H:i:s', $seconds);
            }
        }

        // Handle HH.MM.SS dot format
        if (preg_match('/^(\d{1,2})\.(\d{1,2})(?:\.(\d{1,2}))?$/', $raw, $m)) {
            return sprintf('%02d:%02d:%02d', (int) $m[1], (int) $m[2], (int) ($m[3] ?? 0));
        }

        try {
            return Carbon::parse($raw, 'Asia/Karachi')->format('H:i:s');
        } catch (\Throwable) {
            return $fallback;
        }
    }

    protected function normalizeInvoiceType(string $raw): string
    {
        $norm = strtolower(trim($raw));

        return match ($norm) {
            '', 'standard', 'sale', 'sale invoice', 'sales invoice' => 'standard',
            'credit_note', 'credit note' => 'credit_note',
            'debit_note', 'debit note' => 'debit_note',
            'stwh', 'stwh (sales tax withheld)' => 'stwh',
            default => 'standard',
        };
    }

    protected function normalizePaymentMode(string $raw): string
    {
        $norm = strtoupper(trim($raw));

        return match ($norm) {
            '', 'CASH' => 'Cash',
            'BANK', 'BANK TRANSFER' => 'Bank Transfer',
            'CHEQUE', 'CHECQUE', 'CHECK' => 'Cheque',
            'CREDIT NOTE' => 'Credit Note',
            'DEBIT NOTE' => 'Debit Note',
            'CARD', 'CREDIT CARD', 'DEBIT CARD' => 'Card',
            'ONLINE', 'ONLINE/OTHER', 'OTHER' => 'Online/Other',
            default => ucwords(strtolower($norm)),
        };
    }

    protected function normalizeNtnCnic(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }

        // Convert scientific notation (e.g. 3.530212345678E+12) or trailing .0 cleanly
        if (preg_match('/^[0-9]+(?:\.[0-9]+)?[eE]\+[0-9]+$/', $raw)) {
            $raw = sprintf('%.0f', (float) $raw);
        } elseif (preg_match('/^([0-9]+)\.0+$/', $raw, $m)) {
            $raw = $m[1];
        }

        return $raw;
    }

    protected function normalizeProvince(string $raw): string
    {
        $norm = strtoupper(trim($raw));

        return match ($norm) {
            '', 'PUNJAB' => 'Punjab',
            'SINDH' => 'Sindh',
            'BALOCHISTAN', 'BALUCHISTAN' => 'Balochistan',
            'KHYBER PAKHTUNKHWA', 'KPK', 'KP' => 'Khyber Pakhtunkhwa',
            'GILGIT BALTISTAN', 'GILGIT-BALTISTAN', 'GB' => 'Gilgit Baltistan',
            'CAPITAL TERRITORY', 'ISLAMABAD', 'ISLAMABAD CAPITAL TERRITORY', 'ICT' => 'Capital Territory',
            'FATA/PATA', 'FATA', 'PATA' => 'FATA/PATA',
            'AZAD JAMMU AND KASHMIR', 'AZAD KASHMIR', 'AJK' => 'Azad Jammu and Kashmir',
            default => ucwords(strtolower($norm)),
        };
    }

    protected function normalizeBuyerType(string $raw, string $buyerNtn): string
    {
        $norm = strtolower(trim($raw));
        if (in_array($norm, ['registered', 'reg', 'yes'], true)) {
            return 'registered';
        }
        if (in_array($norm, ['unregistered', 'unreg', 'no'], true)) {
            return 'unregistered';
        }

        $normalized = FbrValidationService::normalizeNtnCnic($buyerNtn);

        return FbrValidationService::isNtn($normalized) ? 'registered' : 'unregistered';
    }

    protected function parsePercentage(?array $cellMeta, float $default): float
    {
        $raw = trim((string) ($cellMeta['raw'] ?? ''));
        if ($raw === '') {
            return $default;
        }

        if (strcasecmp($raw, 'Exempt') === 0 || strcasecmp($raw, 'DTRE') === 0) {
            return 0.0;
        }

        if (str_contains($raw, '%')) {
            if (preg_match('/([0-9]+(?:\.[0-9]+)?)/', $raw, $m)) {
                return round((float) $m[1], 4);
            }

            return $default;
        }

        if (is_numeric($raw)) {
            $num = (float) $raw;
            if (!empty($cellMeta['is_percent'])) {
                return round($num * 100, 4);
            }
            // Excel stores percentages like 15% or 18% as 0.15 / 0.18
            if ($num > 0 && $num < 1) {
                return round($num * 100, 4);
            }

            return round($num, 4);
        }

        if (preg_match('/([0-9]+(?:\.[0-9]+)?)/', $raw, $m)) {
            return round((float) $m[1], 4);
        }

        return $default;
    }

    protected function parsePositiveFloat(string $raw, float $default): float
    {
        $clean = str_replace([',', ' '], '', trim($raw));
        if ($clean === '' || !is_numeric($clean)) {
            return $default;
        }
        $val = (float) $clean;

        return $val > 0 ? $val : $default;
    }

    protected function parseNonNegativeFloat(string $raw, float $default): float
    {
        $clean = str_replace([',', ' '], '', trim($raw));
        if ($clean === '' || !is_numeric($clean)) {
            return $default;
        }
        $val = (float) $clean;

        return $val >= 0 ? $val : $default;
    }

    /**
     * Protect against spreadsheets where FIXED / RETAIL PRICE holds the line total (qty * unit_price)
     * instead of per-unit MRP, which would otherwise multiply by quantity a second time.
     */
    protected function resolveFixedRetailPrice(float $fixedRaw, float $quantity, float $unitPrice, string $saleType): float
    {
        if ($fixedRaw <= 0) {
            return 0.0;
        }

        $lineTotal = round($quantity * $unitPrice, 2);
        $isThirdSchedule = stripos($saleType, '3rd schedule') !== false || stripos($saleType, 'retail') !== false;

        if ($quantity > 1 && $unitPrice > 0 && abs($fixedRaw - $lineTotal) < 0.01) {
            return $isThirdSchedule ? round($fixedRaw / $quantity, 2) : 0.0;
        }

        return $fixedRaw;
    }
}
