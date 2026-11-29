<?php
/**
 * BarakMediQ - Batches & Stock Native PDF (A4 Landscape) & Genuine XLSX Exporter
 * Zero external dependencies — shared-hosting compatible (PDO + ZipArchive + Native PDF 1.4).
 */

/**
 * Shared server-side filtered batch query (used by both Batches UI and PDF/XLSX exports).
 * Returns rows with all 18 authoritative batch + medicine + supplier fields.
 */
function batchFetchFiltered($db, string $q, string $fst, int $fmid = 0, int $fsup = 0): array {
    $today    = date('Y-m-d');
    $cfg      = getSettings();
    $lowQty   = max(1, (int)($cfg['low_qty'] ?? LOW_QTY));
    $expDays  = max(1, (int)($cfg['expiry_days'] ?? EXPIRY_DAYS));
    $warnDate = date('Y-m-d', strtotime("+{$expDays} days"));

    if ($db instanceof MySQLDB) {
        $pdo = $db->pdo();
        $where = ['1=1'];
        $vals  = [];
        if ($fmid > 0) {
            $where[] = 'b.medicine_id = ?';
            $vals[]  = $fmid;
        }
        if ($fsup > 0) {
            $where[] = 'b.supplier_id = ?';
            $vals[]  = $fsup;
        }
        if ($q !== '') {
            $ql = '%' . $q . '%';
            $where[] = '(m.name LIKE ? OR b.batch_no LIKE ? OR m.generic_name LIKE ? OR m.barcode LIKE ? OR m.sku LIKE ?)';
            array_push($vals, $ql, $ql, $ql, $ql, $ql);
        }
        if ($fst === 'low') {
            $where[] = 'b.quantity > 0 AND b.quantity < ?';
            $vals[]  = $lowQty;
        } elseif ($fst === 'out') {
            $where[] = 'b.quantity = 0';
        } elseif ($fst === 'expiring') {
            $where[] = 'b.quantity > 0 AND b.expiry_date >= ? AND b.expiry_date <= ?';
            $vals[]  = $today;
            $vals[]  = $warnDate;
        } elseif ($fst === 'expired') {
            $where[] = 'b.quantity > 0 AND b.expiry_date < ?';
            $vals[]  = $today;
        } elseif ($fst === 'in_stock') {
            $where[] = 'b.quantity >= ?';
            $vals[]  = $lowQty;
        }

        $sql = "
            SELECT
                b.id, b.medicine_id, b.batch_no, b.mfg_date, b.expiry_date,
                b.quantity, b.purchase_price, b.mrp, b.selling_price, b.supplier_id,
                m.name AS med_name, m.generic_name, m.composition, m.strength,
                m.company AS manufacturer, m.dosage_form, m.gst_percent, m.rack_location,
                s.name AS supplier_name
            FROM batches b
            LEFT JOIN medicines m ON m.id = b.medicine_id
            LEFT JOIN suppliers s ON s.id = b.supplier_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY b.id DESC
        ";
        $st = $pdo->prepare($sql);
        $st->execute($vals);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $medMap = []; foreach ($db->table('medicines') as $m) $medMap[(int)$m['id']] = $m;
        $supMap = []; foreach ($db->table('suppliers') as $s) $supMap[(int)$s['id']] = $s;
        $raw = $db->table('batches');
        usort($raw, fn($a, $b) => ($b['id'] ?? 0) <=> ($a['id'] ?? 0));
        $rows = [];
        foreach ($raw as $b) {
            $mid = (int)($b['medicine_id'] ?? 0);
            $sid = (int)($b['supplier_id'] ?? 0);
            $m   = $medMap[$mid] ?? [];
            $s   = $supMap[$sid] ?? [];
            $qty = (int)($b['quantity'] ?? 0);
            $exp = (string)($b['expiry_date'] ?? '');

            if ($fmid > 0 && $mid !== $fmid) continue;
            if ($fsup > 0 && $sid !== $fsup) continue;
            if ($q !== '') {
                $ql = strtolower($q);
                $hay = strtolower(($m['name'] ?? '') . ' ' . ($b['batch_no'] ?? '') . ' ' . ($m['generic_name'] ?? '') . ' ' . ($m['barcode'] ?? '') . ' ' . ($m['sku'] ?? ''));
                if (!str_contains($hay, $ql)) continue;
            }
            if ($fst === 'low' && !($qty > 0 && $qty < $lowQty)) continue;
            if ($fst === 'out' && $qty !== 0) continue;
            if ($fst === 'expiring' && !($qty > 0 && $exp >= $today && $exp <= $warnDate)) continue;
            if ($fst === 'expired' && !($qty > 0 && $exp !== '' && $exp < $today)) continue;
            if ($fst === 'in_stock' && !($qty >= $lowQty)) continue;

            $rows[] = array_merge($b, [
                'med_name'      => $m['name'] ?? '—',
                'generic_name'  => $m['generic_name'] ?? '',
                'composition'   => $m['composition'] ?? '',
                'strength'      => $m['strength'] ?? '',
                'manufacturer'  => $m['company'] ?? '',
                'dosage_form'   => $m['dosage_form'] ?? '',
                'gst_percent'   => $m['gst_percent'] ?? 12,
                'rack_location' => $m['rack_location'] ?? '',
                'supplier_name' => $s['name'] ?? '',
            ]);
        }
    }

    // Compute authoritative status & summary totals
    $summary = [
        'total_batches' => count($rows),
        'total_units'   => 0,
        'in_stock'      => 0,
        'low_stock'     => 0,
        'out_of_stock'  => 0,
        'near_expiry'   => 0,
        'expired'       => 0,
        'total_cost'    => 0.0,
        'total_mrp'     => 0.0,
    ];

    foreach ($rows as &$r) {
        $qty = (int)($r['quantity'] ?? 0);
        $exp = (string)($r['expiry_date'] ?? '');
        $pp  = (float)($r['purchase_price'] ?? 0);
        $mrp = (float)($r['mrp'] ?? 0);
        $sp  = ($r['selling_price'] !== null && (float)$r['selling_price'] > 0) ? (float)$r['selling_price'] : $mrp;

        $summary['total_units'] += $qty;
        $summary['total_cost']  += $qty * $pp;
        $summary['total_mrp']   += $qty * $mrp;

        $isExpired = ($exp !== '' && $exp < $today && $qty > 0);
        $isNearExp = ($exp !== '' && $exp >= $today && $exp <= $warnDate && $qty > 0);

        if ($qty <= 0) {
            $status = 'Out of Stock';
            $summary['out_of_stock']++;
        } elseif ($isExpired) {
            $status = 'Expired';
            $summary['expired']++;
        } elseif ($isNearExp) {
            $status = 'Near Expiry';
            $summary['near_expiry']++;
            if ($qty < $lowQty) $summary['low_stock']++;
            else $summary['in_stock']++;
        } elseif ($qty < $lowQty) {
            $status = 'Low Stock';
            $summary['low_stock']++;
        } else {
            $status = 'In Stock';
            $summary['in_stock']++;
        }

        $r['_status']        = $status;
        $r['_is_expired']    = $isExpired;
        $r['_is_near_exp']   = $isNearExp;
        $r['_selling_price'] = $sp;
    }
    unset($r);

    return ['rows' => $rows, 'summary' => $summary];
}

/**
 * Genuine 2-Sheet OpenXML (.xlsx) Export with Bold Navy Header, Frozen Row, AutoFilter & Currency Formatting.
 */
function batchExportXlsx(array $rows, array $summary, string $filterDesc): void {
    $store = storeName();
    $genAt = date('d M Y, h:i A');

    $strings = [];
    $strIdx  = [];
    $si = function (string $val) use (&$strings, &$strIdx): int {
        if (!isset($strIdx[$val])) {
            $strIdx[$val] = count($strings);
            $strings[] = $val;
        }
        return $strIdx[$val];
    };

    $colRef = function (int $c): string {
        $s = '';
        $c++;
        while ($c > 0) {
            $m = ($c - 1) % 26;
            $s = chr(65 + $m) . $s;
            $c = (int)(($c - 1) / 26);
        }
        return $s;
    };

    $headers = [
        'S.No', 'Medicine Name', 'Generic Name', 'Composition', 'Strength',
        'Manufacturer', 'Dosage Form', 'Batch Number', 'Mfg Date', 'Expiry Date',
        'Available Qty', 'Purchase Price', 'MRP', 'Selling Price', 'GST %',
        'Supplier Name', 'Rack / Location', 'Batch Status'
    ];

    $colWidths = [7, 26, 20, 24, 12, 20, 14, 16, 12, 12, 13, 14, 13, 14, 9, 20, 14, 15];

    // Style IDs:
    // 0: default, 1: bold navy header (white text, #0B2545 fill), 2: currency (#,##0.00), 3: integer (#,##0), 4: bold label
    $sheet1 = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<cols>';
    foreach ($colWidths as $i => $w) {
        $sheet1 .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
    }
    $sheet1 .= '</cols><sheetData>';

    // Header row
    $sheet1 .= '<row r="1" ht="22" customHeight="1">';
    foreach ($headers as $ci => $h) {
        $sheet1 .= '<c r="' . $colRef($ci) . '1" t="s" s="1"><v>' . $si($h) . '</v></c>';
    }
    $sheet1 .= '</row>';

    // Data rows
    $rNum = 2;
    foreach ($rows as $idx => $r) {
        $sheet1 .= '<row r="' . $rNum . '">';
        $cells = [
            ['v' => $idx + 1, 't' => 'n', 's' => 3],
            ['v' => csvSafe($r['med_name'] ?? '—'), 't' => 's', 's' => 0],
            ['v' => csvSafe($r['generic_name'] ?? ''), 't' => 's', 's' => 0],
            ['v' => csvSafe($r['composition'] ?? ''), 't' => 's', 's' => 0],
            ['v' => csvSafe($r['strength'] ?? ''), 't' => 's', 's' => 0],
            ['v' => csvSafe($r['manufacturer'] ?? ''), 't' => 's', 's' => 0],
            ['v' => csvSafe($r['dosage_form'] ?? ''), 't' => 's', 's' => 0],
            ['v' => csvSafe((string)($r['batch_no'] ?? '')), 't' => 's', 's' => 0],
            ['v' => (string)($r['mfg_date'] ?? ''), 't' => 's', 's' => 0],
            ['v' => (string)($r['expiry_date'] ?? ''), 't' => 's', 's' => 0],
            ['v' => (int)($r['quantity'] ?? 0), 't' => 'n', 's' => 3],
            ['v' => round((float)($r['purchase_price'] ?? 0), 2), 't' => 'n', 's' => 2],
            ['v' => round((float)($r['mrp'] ?? 0), 2), 't' => 'n', 's' => 2],
            ['v' => round((float)($r['_selling_price'] ?? 0), 2), 't' => 'n', 's' => 2],
            ['v' => round((float)($r['gst_percent'] ?? 0), 2), 't' => 'n', 's' => 2],
            ['v' => csvSafe($r['supplier_name'] ?? ''), 't' => 's', 's' => 0],
            ['v' => csvSafe($r['rack_location'] ?? ''), 't' => 's', 's' => 0],
            ['v' => $r['_status'], 't' => 's', 's' => 0],
        ];
        foreach ($cells as $ci => $c) {
            $ref = $colRef($ci) . $rNum;
            if ($c['t'] === 'n') {
                $sheet1 .= '<c r="' . $ref . '" s="' . $c['s'] . '"><v>' . $c['v'] . '</v></c>';
            } else {
                $sheet1 .= '<c r="' . $ref . '" t="s" s="' . $c['s'] . '"><v>' . $si((string)$c['v']) . '</v></c>';
            }
        }
        $sheet1 .= '</row>';
        $rNum++;
    }
    $lastRow = max(1, $rNum - 1);
    $sheet1 .= '</sheetData><autoFilter ref="A1:R' . $lastRow . '"/></worksheet>';

    // Sheet 2: Summary
    $sumRows = [
        ['BarakMediQ — Batches & Stock Summary', ''],
        ['Store Name', $store],
        ['Generated At', $genAt],
        ['Applied Filters', $filterDesc],
        ['', ''],
        ['Total Batch Records', (int)$summary['total_batches'], 'n', 3],
        ['Total Available Stock Units', (int)$summary['total_units'], 'n', 3],
        ['In Stock Batches', (int)$summary['in_stock'], 'n', 3],
        ['Low Stock Batches', (int)$summary['low_stock'], 'n', 3],
        ['Out of Stock Batches', (int)$summary['out_of_stock'], 'n', 3],
        ['Near Expiry Batches', (int)$summary['near_expiry'], 'n', 3],
        ['Expired Batches (With Stock)', (int)$summary['expired'], 'n', 3],
        ['Total Stock Purchase Value', round((float)$summary['total_cost'], 2), 'n', 2],
        ['Total Stock MRP Value', round((float)$summary['total_mrp'], 2), 'n', 2],
    ];
    $sheet2 = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<cols><col min="1" max="1" width="32" customWidth="1"/><col min="2" max="2" width="36" customWidth="1"/></cols><sheetData>';
    foreach ($sumRows as $ri => $sr) {
        $rn = $ri + 1;
        $sheet2 .= '<row r="' . $rn . '">';
        $sheet2 .= '<c r="A' . $rn . '" t="s" s="' . ($ri === 0 ? 1 : 4) . '"><v>' . $si((string)$sr[0]) . '</v></c>';
        if (isset($sr[2]) && $sr[2] === 'n') {
            $sheet2 .= '<c r="B' . $rn . '" s="' . $sr[3] . '"><v>' . $sr[1] . '</v></c>';
        } else {
            $sheet2 .= '<c r="B' . $rn . '" t="s" s="' . ($ri === 0 ? 1 : 0) . '"><v>' . $si((string)$sr[1]) . '</v></c>';
        }
        $sheet2 .= '</row>';
    }
    $sheet2 .= '</sheetData></worksheet>';

    $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="2"><numFmt numFmtId="164" formatCode="#,##0.00"/><numFmt numFmtId="165" formatCode="#,##0"/></numFmts>'
        . '<fonts count="3">'
        . '<font><sz val="10"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="10"/><color rgb="FF0B2545"/><name val="Calibri"/></font>'
        . '</fonts>'
        . '<fills count="3">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF0B2545"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"><color rgb="FFE2E8F0"/></left><right style="thin"><color rgb="FFE2E8F0"/></right><top style="thin"><color rgb="FFE2E8F0"/></top><bottom style="thin"><color rgb="FFE2E8F0"/></bottom></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="5">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1"/>'
        . '<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1"/>'
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="1" xfId="0" applyFont="1"/>'
        . '</cellXfs></styleSheet>';

    $ssXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . count($strings) . '" uniqueCount="' . count($strings) . '">';
    foreach ($strings as $s) $ssXml .= '<si><t>' . htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></si>';
    $ssXml .= '</sst>';

    $tmp = tempnam(sys_get_temp_dir(), 'bmq_bat_') . '.xlsx';
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/><Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Batches &amp; Stock" sheetId="1" r:id="rId1"/><sheet name="Summary" sheetId="2" r:id="rId2"/></sheets></workbook>');
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet1);
    $zip->addFromString('xl/worksheets/sheet2.xml', $sheet2);
    $zip->addFromString('xl/sharedStrings.xml', $ssXml);
    $zip->addFromString('xl/styles.xml', $stylesXml);
    $zip->close();

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="BarakMediQ_Batches_Stock_' . date('Ymd_His') . '.xlsx"');
    header('Content-Length: ' . filesize($tmp));
    header('Cache-Control: private, max-age=0, must-revalidate');
    readfile($tmp);
    @unlink($tmp);
    exit;
}

/**
 * Pure-PHP A4 Landscape PDF 1.4 Generator (Clean White, Navy/Blue Branding, Repeated Headers, Page X of Y).
 */
function batchExportPdf(array $rows, array $summary, string $filterDesc): void {
    $store = storeName();
    $genAt = date('d M Y, h:i A');
    $W = 841.89; // A4 Landscape width (pt)
    $H = 595.28; // A4 Landscape height (pt)
    $mL = 24.0;
    $mR = 24.0;
    $usableW = $W - $mL - $mR; // 793.89 pt

    // Escape & transliterate UTF-8 to WinAnsi/ASCII safely for built-in PDF Helvetica
    $pdfText = function (string $s, int $maxChars = 0): string {
        $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = str_replace(['₹', '–', '—', '•'], ['Rs.', '-', '-', '*'], $s);
        $s = preg_replace('/[^\x20-\x7E]/', ' ', $s);
        $s = trim((string)preg_replace('/\s+/', ' ', $s));
        if ($maxChars > 3 && strlen($s) > $maxChars) {
            $s = substr($s, 0, $maxChars - 2) . '..';
        }
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    };

    // 14 compact readable columns totaling ~794pt on A4 Landscape
    $cols = [
        ['#',            24, 'L'],
        ['Medicine',    108, 'L'],
        ['Generic/Comp', 92, 'L'],
        ['Strength/Form',62, 'L'],
        ['Mfg',          58, 'L'],
        ['Batch No',     58, 'L'],
        ['Mfg/Exp',      56, 'L'],
        ['Qty',          32, 'R'],
        ['Purch',        44, 'R'],
        ['MRP/Sell',     48, 'R'],
        ['GST%',         30, 'R'],
        ['Supplier',     66, 'L'],
        ['Rack',         38, 'L'],
        ['Status',       78, 'L'],
    ];

    $pagesContent = [];
    $curStream = '';

    $drawHeaderAndSummary = function (bool $isFirstPage) use (&$curStream, $W, $H, $mL, $usableW, $store, $genAt, $filterDesc, $summary, $pdfText): float {
        // White page background
        $curStream .= "1 1 1 rg 0 0 {$W} {$H} re f\n";
        // Navy top brand bar
        $curStream .= "0.043 0.145 0.271 rg {$mL} " . ($H - 48) . " {$usableW} 28 re f\n";
        $curStream .= "BT /F2 12 Tf 1 1 1 rg " . ($mL + 10) . " " . ($H - 38) . " Td (" . $pdfText("BarakMediQ | {$store} - Batches & Stock Report") . ") Tj ET\n";
        $curStream .= "BT /F1 8.5 Tf 0.85 0.92 1 rg " . ($W - $mL - 175) . " " . ($H - 37) . " Td (" . $pdfText("Generated: {$genAt}") . ") Tj ET\n";

        $y = $H - 64;
        $curStream .= "BT /F1 8 Tf 0.25 0.32 0.42 rg {$mL} {$y} Td (" . $pdfText("Filters: {$filterDesc}", 135) . ") Tj ET\n";
        $y -= 18;

        if ($isFirstPage) {
            // Summary KPI strip
            $curStream .= "0.945 0.965 0.988 rg {$mL} " . ($y - 6) . " {$usableW} 22 re f\n";
            $curStream .= "0.82 0.86 0.91 RG 0.5 w {$mL} " . ($y - 6) . " {$usableW} 22 re S\n";
            $sumLine = sprintf(
                "Total Batches: %d  |  Available Units: %s  |  In Stock: %d  |  Low Stock: %d  |  Out of Stock: %d  |  Near Expiry: %d  |  Expired: %d",
                $summary['total_batches'], number_format($summary['total_units']),
                $summary['in_stock'], $summary['low_stock'], $summary['out_of_stock'],
                $summary['near_expiry'], $summary['expired']
            );
            $curStream .= "BT /F2 8 Tf 0.043 0.145 0.271 rg " . ($mL + 8) . " " . ($y + 2) . " Td (" . $pdfText($sumLine) . ") Tj ET\n";
            $y -= 16;
        }
        return $y;
    };

    $drawTableHeader = function (float $y) use (&$curStream, $mL, $usableW, $cols, $pdfText): float {
        $rowH = 18.0;
        $curStream .= "0.086 0.533 0.831 rg {$mL} " . ($y - $rowH) . " {$usableW} {$rowH} re f\n";
        $x = $mL;
        foreach ($cols as $col) {
            $curStream .= "BT /F2 7.5 Tf 1 1 1 rg " . ($x + 3) . " " . ($y - 12.5) . " Td (" . $pdfText($col[0]) . ") Tj ET\n";
            $x += $col[1];
        }
        return $y - $rowH;
    };

    $y = $drawHeaderAndSummary(true);
    $y = $drawTableHeader($y);

    if (empty($rows)) {
        $curStream .= "BT /F1 10 Tf 0.35 0.40 0.48 rg {$mL} " . ($y - 24) . " Td (No batch records match the selected filters.) Tj ET\n";
    } else {
        $rowH = 17.0;
        foreach ($rows as $idx => $r) {
            if ($y - $rowH < 34) {
                $pagesContent[] = $curStream;
                $curStream = '';
                $y = $drawHeaderAndSummary(false);
                $y = $drawTableHeader($y);
            }

            // Row background (highlight expired / near-expiry)
            if ($r['_is_expired']) {
                $curStream .= "0.996 0.886 0.886 rg {$mL} " . ($y - $rowH) . " {$usableW} {$rowH} re f\n";
            } elseif ($r['_is_near_exp']) {
                $curStream .= "0.996 0.953 0.780 rg {$mL} " . ($y - $rowH) . " {$usableW} {$rowH} re f\n";
            } elseif ($idx % 2 === 1) {
                $curStream .= "0.973 0.980 0.988 rg {$mL} " . ($y - $rowH) . " {$usableW} {$rowH} re f\n";
            }
            $curStream .= "0.88 0.90 0.93 RG 0.4 w {$mL} " . ($y - $rowH) . " m " . ($mL + $usableW) . " " . ($y - $rowH) . " l S\n";

            $genComp = trim(($r['generic_name'] ?? '') . (!empty($r['composition']) ? ' / ' . $r['composition'] : ''));
            $strForm = trim(($r['strength'] ?? '') . ' ' . ($r['dosage_form'] ?? ''));
            $mfgExp  = ($r['mfg_date'] ? substr($r['mfg_date'], 2, 5) : '-') . '/' . ($r['expiry_date'] ? substr($r['expiry_date'], 2, 5) : '-');
            $mrpSell = number_format((float)($r['mrp'] ?? 0), 2) . '/' . number_format((float)$r['_selling_price'], 2);

            $vals = [
                (string)($idx + 1),
                $pdfText((string)($r['med_name'] ?? '—'), 22),
                $pdfText($genComp ?: '-', 19),
                $pdfText($strForm ?: '-', 13),
                $pdfText((string)($r['manufacturer'] ?? '-'), 12),
                $pdfText((string)($r['batch_no'] ?? '-'), 12),
                $pdfText($mfgExp, 13),
                (string)(int)($r['quantity'] ?? 0),
                number_format((float)($r['purchase_price'] ?? 0), 2),
                $mrpSell,
                number_format((float)($r['gst_percent'] ?? 0), 0) . '%',
                $pdfText((string)($r['supplier_name'] ?? '-'), 13),
                $pdfText((string)($r['rack_location'] ?? '-'), 8),
                $pdfText($r['_status'], 14),
            ];

            $x = $mL;
            foreach ($cols as $ci => $col) {
                $txtColor = '0.09 0.16 0.28 rg';
                if ($ci === 13) {
                    if ($r['_is_expired'] || $r['_status'] === 'Out of Stock') $txtColor = '0.60 0.11 0.11 rg';
                    elseif ($r['_is_near_exp'] || $r['_status'] === 'Low Stock') $txtColor = '0.57 0.25 0.05 rg';
                    else $txtColor = '0.08 0.50 0.24 rg';
                }
                $curStream .= "BT /F1 7 Tf {$txtColor} " . ($x + 3) . " " . ($y - 11.5) . " Td (" . $vals[$ci] . ") Tj ET\n";
                $x += $col[1];
            }
            $y -= $rowH;
        }
    }
    $pagesContent[] = $curStream;

    // Add page numbers & build PDF 1.4 object tree
    $totalPages = count($pagesContent);
    $objs = [];
    $objs[1] = "<< /Type /Catalog /Pages 2 0 R >>";
    $pageIds = [];
    $nextId = 5; // 3=Helvetica, 4=Helvetica-Bold

    foreach ($pagesContent as $pi => $stream) {
        $pgNum = $pi + 1;
        $stream .= "BT /F1 8 Tf 0.40 0.45 0.55 rg {$mL} 14 Td (" . $pdfText("BarakMediQ ERP | Authoritative Batch Inventory") . ") Tj ET\n";
        $stream .= "BT /F1 8 Tf 0.40 0.45 0.55 rg " . ($W - $mL - 65) . " 14 Td (Page {$pgNum} of {$totalPages}) Tj ET\n";

        $pageObjId    = $nextId++;
        $contentObjId = $nextId++;
        $pageIds[]    = "{$pageObjId} 0 R";

        $objs[$pageObjId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$W} {$H}] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents {$contentObjId} 0 R >>";
        $objs[$contentObjId] = "<< /Length " . strlen($stream) . " >>\nstream\n{$stream}\nendstream";
    }

    $objs[2] = "<< /Type /Pages /Kids [" . implode(' ', $pageIds) . "] /Count {$totalPages} >>";
    $objs[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>";
    $objs[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>";
    ksort($objs);

    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objs as $id => $body) {
        $offsets[$id] = strlen($pdf);
        $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
    }
    $xrefPos = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
    foreach ($objs as $id => $_) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
    }
    $pdf .= "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="BarakMediQ_Batches_Stock_' . date('Ymd_His') . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: private, max-age=0, must-revalidate');
    echo $pdf;
    exit;
}
