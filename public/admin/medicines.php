<?php
/**
 * BarakMediQ — Enterprise Medicines Master Module
 * Developed by Rakibul Ariyan
 */
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT . '/config/app.php';
require_once ROOT . '/views/layout_admin.php';
requireStaff();

$cats = array_column($db->table('categories'), 'name');
sort($cats);
$dosageForms = ['Tablet', 'Capsule', 'Syrup', 'Injection', 'Ointment', 'Cream', 'Drops', 'Inhaler', 'Powder', 'Gel', 'Suspension', 'Other'];
$errors = [];
$importPreview = [];
$importSummary = null;

// ── ADD / EDIT MEDICINE ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $act = post('action');
    $id  = postInt('id');

    if (in_array($act, ['add', 'edit'], true)) {
        $name        = trim(post('name'));
        $generic     = trim(post('generic'));
        $composition = trim(post('composition'));
        $strength    = trim(post('strength'));
        $dosageForm  = trim(post('dosage_form'));
        $company     = trim(post('company'));
        $cat         = trim(post('category'));
        $catOther    = trim(post('category_other'));
        $hsn         = trim(post('hsn'));
        $gst         = postFloat('gst_pct', 12);
        $barcode     = trim(post('barcode'));
        $sku         = trim(post('sku'));
        $minStock    = max(0, postInt('min_stock', 10));
        $rack        = trim(post('rack'));
        $status      = post('status', 'active') === 'inactive' ? 'inactive' : 'active';
        $desc        = trim(post('description'));
        $notes       = trim(post('notes'));

        if ($cat === 'Other' && $catOther !== '') {
            $catFinal = $catOther;
            if (!$db->findOne('categories', fn($c) => strtolower($c['name']) === strtolower($catFinal))) {
                $db->insert('categories', ['name' => $catFinal, 'type' => 'custom']);
                $cats[] = $catFinal;
                sort($cats);
            }
            $cat = $catFinal;
        }

        if ($name === '')    $errors[] = 'Medicine name is required.';
        if ($company === '') $errors[] = 'Manufacturer is required.';
        if ($gst < 0 || $gst > 28) $errors[] = 'GST rate must be between 0% and 28%.';

        // Allow same name/generic across different strengths, dosage forms, or manufacturers.
        // Warn only when exact variant identity (name + generic + strength + dosage_form + manufacturer) matches.
        $dupVariantWarn = '';
        if ($name !== '' && post('confirm_duplicate') !== '1') {
            $norm = fn($v) => strtolower(trim((string)$v));
            $dupVariant = $db->findOne('medicines', fn($m) =>
                empty($m['deleted_at'])
                && (int)$m['id'] !== $id
                && $norm($m['name'] ?? '') === $norm($name)
                && $norm($m['generic_name'] ?? '') === $norm($generic)
                && $norm($m['strength'] ?? '') === $norm($strength)
                && $norm($m['dosage_form'] ?? '') === $norm($dosageForm ?: $cat)
                && $norm($m['company'] ?? '') === $norm($company)
            );
            if ($dupVariant) {
                $dupVariantWarn = 'Possible duplicate variant: "' . ($dupVariant['name'] ?? '') . '" with matching generic, strength, dosage form, and manufacturer already exists (ID #' . (int)$dupVariant['id'] . '). Check "Confirm save anyway" to proceed.';
                $errors[] = $dupVariantWarn;
            }
        }
        if ($barcode !== '') {
            $dupBarcode = $db->findOne('medicines', fn($m) =>
                empty($m['deleted_at']) && strtolower(trim((string)($m['barcode'] ?? ''))) === strtolower($barcode) && (int)$m['id'] !== $id
            );
            if ($dupBarcode) $errors[] = 'Barcode "' . $barcode . '" is already assigned to "' . ($dupBarcode['name'] ?? 'another medicine') . '".';
        }
        if ($sku !== '') {
            $dupSku = $db->findOne('medicines', fn($m) =>
                empty($m['deleted_at']) && strtolower(trim((string)($m['sku'] ?? ''))) === strtolower($sku) && (int)$m['id'] !== $id
            );
            if ($dupSku) $errors[] = 'SKU "' . $sku . '" is already assigned to "' . ($dupSku['name'] ?? 'another medicine') . '".';
        }

        if (empty($errors)) {
            $data = [
                'name'          => $name,
                'generic_name'  => $generic,
                'composition'   => $composition,
                'strength'      => $strength,
                'company'       => $company,
                'category'      => $cat,
                'dosage_form'   => $dosageForm ?: $cat,
                'hsn_code'      => $hsn,
                'barcode'       => $barcode !== '' ? $barcode : null,
                'sku'           => $sku !== '' ? $sku : null,
                'gst_percent'   => $gst,
                'rack_location' => $rack,
                'min_stock'     => $minStock,
                'status'        => $status,
                'description'   => $desc,
                'notes'         => $notes,
                'updated_at'    => date('Y-m-d H:i:s'),
            ];
            if ($act === 'edit' && $id) {
                $db->update('medicines', fn($m) => (int)$m['id'] === $id, $data);
                setFlash('success', '"' . $name . '" updated.');
            } else {
                $data['created_at'] = date('Y-m-d H:i:s');
                $db->insert('medicines', $data);
                setFlash('success', '"' . $name . '" added.');
            }
            header('Location: index.php?p=medicines');
            exit;
        }
    }

    // ── TOGGLE ACTIVE / INACTIVE (ARCHIVE) ────────────────────────
    if ($act === 'toggle_status' && $id) {
        $med = $db->findOne('medicines', fn($m) => (int)$m['id'] === $id && empty($m['deleted_at']));
        if ($med) {
            $next = ($med['status'] ?? 'active') === 'active' ? 'inactive' : 'active';
            $db->update('medicines', fn($m) => (int)$m['id'] === $id, [
                'status'     => $next,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            setFlash('success', '"' . ($med['name'] ?? 'Medicine') . '" marked as ' . $next . '.');
        }
        header('Location: index.php?p=medicines');
        exit;
    }

    // ── IMPORT PREVIEW ────────────────────────────────────────────
    if ($act === 'import_preview' && isset($_FILES['import_file'])) {
        $f = $_FILES['import_file'];
        if ($f['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Upload failed (code ' . $f['error'] . ').';
        } else {
            $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            $parsed = ['rows' => [], 'error' => ''];
            if ($ext === 'csv' || $ext === 'txt') {
                $parsed = parseCsvMedicines($f['tmp_name']);
            } elseif ($ext === 'xlsx') {
                $parsed = parseXlsxMedicines($f['tmp_name']);
            } else {
                $errors[] = 'Only CSV or XLSX files are accepted.';
            }
            if (!empty($parsed['error'])) {
                $errors[] = $parsed['error'];
            } elseif (empty($parsed['rows']) && empty($errors)) {
                $errors[] = 'No data rows found. Required header: name (optional: generic, composition, strength, company, category, dosage_form, hsn, barcode, gst, rack, min_stock).';
            }

            if (!empty($parsed['rows']) && empty($errors)) {
                $existingMeds = array_values(array_filter($db->table('medicines'), fn($m) => empty($m['deleted_at'])));
                $norm = fn($v) => strtolower(trim((string)$v));
                $variantKey = fn($n, $g, $s, $df, $co) => $norm($n) . '|' . $norm($g) . '|' . $norm($s) . '|' . $norm($df) . '|' . $norm($co);

                $dbVariants = [];
                $dbBarcodes = [];
                foreach ($existingMeds as $em) {
                    $dbVariants[$variantKey($em['name'] ?? '', $em['generic_name'] ?? '', $em['strength'] ?? '', $em['dosage_form'] ?? '', $em['company'] ?? '')] = true;
                    $bc = strtolower(trim((string)($em['barcode'] ?? '')));
                    if ($bc !== '') $dbBarcodes[$bc] = true;
                }
                $seenVariants = [];
                $seenBarcodes = [];
                $validDosageMap = [];
                foreach (DOSAGE_FORMS as $df) $validDosageMap[strtolower($df)] = $df;

                $validCnt = 0; $dupCnt = 0; $errCnt = 0;

                foreach ($parsed['rows'] as $row) {
                    $vKey = $variantKey($row['name'], $row['generic'], $row['strength'], $row['dosage_form'], $row['company']);
                    $bKey = strtolower($row['barcode']);
                    $dfKey = strtolower($row['dosage_form']);
                    $row['_status'] = 'valid';
                    $row['_reason'] = 'Ready';

                    if ($row['name'] === '') {
                        $row['_status'] = 'error';
                        $row['_reason'] = 'Missing medicine name';
                        $errCnt++;
                    } elseif (empty($row['gst_valid'])) {
                        $row['_status'] = 'error';
                        $row['_reason'] = 'Invalid GST "' . $row['gst_raw'] . '" for "' . $row['name'] . '" (must be 0–28%)';
                        $errCnt++;
                    } elseif ($row['min_stock_raw'] !== '' && (!is_numeric($row['min_stock_raw']) || (int)$row['min_stock_raw'] < 0 || (string)(int)$row['min_stock_raw'] !== (string)trim((string)$row['min_stock_raw']))) {
                        $row['_status'] = 'error';
                        $row['_reason'] = 'Invalid min_stock (' . $row['min_stock_raw'] . ')';
                        $errCnt++;
                    } elseif ($dfKey !== '' && !isset($validDosageMap[$dfKey])) {
                        $row['_status'] = 'error';
                        $row['_reason'] = 'Invalid dosage_form (' . $row['dosage_form'] . ')';
                        $errCnt++;
                    } elseif (isset($dbVariants[$vKey]) || isset($seenVariants[$vKey])) {
                        $row['_status'] = 'duplicate';
                        $row['_reason'] = isset($dbVariants[$vKey]) ? 'Variant exists in database' : 'Duplicate variant in file';
                        $dupCnt++;
                    } elseif ($bKey !== '' && (isset($dbBarcodes[$bKey]) || isset($seenBarcodes[$bKey]))) {
                        $row['_status'] = 'duplicate';
                        $row['_reason'] = isset($dbBarcodes[$bKey]) ? 'Barcode exists in database' : 'Duplicate barcode in file';
                        $dupCnt++;
                    } else {
                        if ($dfKey !== '') $row['dosage_form'] = $validDosageMap[$dfKey];
                        $seenVariants[$vKey] = true;
                        if ($bKey !== '') $seenBarcodes[$bKey] = true;
                        $validCnt++;
                    }
                    $importPreview[] = $row;
                }
                $importSummary = ['total' => count($importPreview), 'valid' => $validCnt, 'duplicate' => $dupCnt, 'error' => $errCnt];
                $_SESSION['med_import'] = $importPreview;
                $_SESSION['med_import_summary'] = $importSummary;
            }
        }
    }

    // ── IMPORT CONFIRM (TRANSACTIONAL) ────────────────────────────
    if ($act === 'import_confirm' && !empty($_SESSION['med_import'])) {
        $rows = $_SESSION['med_import'];
        $imp = 0; $skipped = 0;
        $inTx = false;
        try {
            if ($db instanceof MySQLDB) {
                $db->pdo()->beginTransaction();
                $inTx = true;
            }
            foreach ($rows as $r) {
                if (($r['_status'] ?? 'valid') !== 'valid') { $skipped++; continue; }
                $catVal = $r['category'] !== '' ? $r['category'] : $r['dosage_form'];
                if ($catVal !== '' && !in_array($catVal, $cats, true)) {
                    if (!$db->findOne('categories', fn($c) => strtolower($c['name']) === strtolower($catVal))) {
                        $db->insert('categories', ['name' => $catVal, 'type' => 'custom']);
                        $cats[] = $catVal;
                    }
                }
                $db->insert('medicines', [
                    'name'          => $r['name'],
                    'generic_name'  => $r['generic'],
                    'composition'   => $r['composition'],
                    'strength'      => $r['strength'],
                    'company'       => $r['company'],
                    'category'      => $catVal,
                    'dosage_form'   => $r['dosage_form'] ?: $catVal,
                    'hsn_code'      => $r['hsn'],
                    'barcode'       => $r['barcode'] !== '' ? $r['barcode'] : null,
                    'gst_percent'   => $r['gst'] !== null && $r['gst'] !== '' ? (float)$r['gst'] : null,
                    'rack_location' => $r['rack'],
                    'min_stock'     => max(0, (int)$r['min_stock']),
                    'status'        => ($r['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
                    'description'   => (string)($r['description'] ?? ''),
                    'created_at'    => date('Y-m-d H:i:s'),
                ]);
                $imp++;
            }
            if ($inTx) $db->pdo()->commit();
            unset($_SESSION['med_import'], $_SESSION['med_import_summary']);
            setFlash('success', "Import complete: {$imp} added, {$skipped} skipped.");
        } catch (Throwable $e) {
            if ($inTx && $db->pdo()->inTransaction()) $db->pdo()->rollBack();
            setFlash('danger', 'Import failed and was rolled back: ' . $e->getMessage());
        }
        header('Location: index.php?p=medicines');
        exit;
    }

    if ($act === 'import_cancel') {
        unset($_SESSION['med_import'], $_SESSION['med_import_summary']);
        header('Location: index.php?p=medicines');
        exit;
    }

    if ($act === 'sample_csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="medicines_sample.csv"');
        echo "\xEF\xBB\xBF";
        $fp = fopen('php://output', 'w');
        fputcsv($fp, ['name', 'generic', 'composition', 'strength', 'company', 'dosage_form', 'hsn', 'barcode', 'gst', 'rack', 'min_stock', 'status', 'description']);
        fputcsv($fp, ['Paracetamol 500mg', 'Paracetamol', 'Paracetamol', '500mg', 'ABC Pharmaceuticals', 'Tablet', '30049099', '8901234567890', '5', 'A-12', '20', 'active', 'GST 5% example']);
        fputcsv($fp, ['Amoxicillin 250mg', 'Amoxicillin', 'Amoxicillin', '250mg', 'XYZ Pharma', 'Capsule', '30041000', '8901234567891', '12%', 'B-04', '15', 'active', 'GST 12% example (percent sign allowed)']);
        fputcsv($fp, ['Cetirizine 10mg', 'Cetirizine', 'Cetirizine', '10mg', 'ABC Pharmaceuticals', 'Tablet', '30049099', '8901234567892', '0', 'A-15', '10', 'active', 'GST 0% exempt example']);
        fputcsv($fp, ['Vitamin C 500mg', 'Ascorbic Acid', 'Ascorbic Acid', '500mg', 'HealthCare Labs', 'Tablet', '30045010', '8901234567893', '', 'C-02', '15', 'active', 'Leave gst blank if not applicable']);
        fclose($fp);
        exit;
    }

    // ── SOFT DELETE (SINGLE) ──────────────────────────────────────
    if ($act === 'delete' && $id) {
        $med = $db->findOne('medicines', fn($m) => (int)$m['id'] === $id && empty($m['deleted_at']));
        if ($med) {
            _medSoftDeleteIds($db, [$id]);
            setFlash('success', '"' . ($med['name'] ?? 'Medicine') . '" moved to Trash.');
        } else {
            setFlash('danger', 'Medicine not found or already in Trash.');
        }
        header('Location: index.php?p=medicines');
        exit;
    }

    // ── BULK SOFT DELETE ──────────────────────────────────────────
    if ($act === 'bulk_delete') {
        $ids = _medParseSelectedIds(!empty($_POST['ids']) ? $_POST['ids'] : ($_POST['ids_csv'] ?? []));
        if (empty($ids)) {
            setFlash('danger', 'Please select at least one medicine to delete.');
        } else {
            $cnt = _medSoftDeleteIds($db, $ids);
            if ($cnt > 0) {
                setFlash('success', $cnt . ' medicine(s) moved to Trash.');
            } else {
                setFlash('danger', 'No eligible active medicines were selected.');
            }
        }
        header('Location: index.php?p=medicines');
        exit;
    }

    // ── RESTORE (SINGLE) ──────────────────────────────────────────
    if ($act === 'restore' && $id) {
        $res = _medRestoreIds($db, [$id]);
        if ($res['restored'] > 0) {
            setFlash('success', 'Medicine restored to active list.');
        } elseif (!empty($res['conflicts'])) {
            setFlash('danger', 'Cannot restore: ' . implode('; ', $res['conflicts']));
        } else {
            setFlash('danger', 'Medicine not found in Trash.');
        }
        header('Location: index.php?p=medicines&view=trash');
        exit;
    }

    // ── BULK RESTORE ──────────────────────────────────────────────
    if ($act === 'bulk_restore') {
        $ids = _medParseSelectedIds(!empty($_POST['ids']) ? $_POST['ids'] : ($_POST['ids_csv'] ?? []));
        if (empty($ids)) {
            setFlash('danger', 'Please select at least one medicine to restore.');
        } else {
            $res = _medRestoreIds($db, $ids);
            $parts = [];
            if ($res['restored'] > 0) $parts[] = $res['restored'] . ' medicine(s) restored.';
            if (!empty($res['conflicts'])) $parts[] = count($res['conflicts']) . ' skipped due to conflicts (' . implode('; ', array_slice($res['conflicts'], 0, 3)) . (count($res['conflicts']) > 3 ? '...' : '') . ').';
            setFlash($res['restored'] > 0 ? 'success' : 'danger', implode(' ', $parts) ?: 'No medicines restored.');
        }
        header('Location: index.php?p=medicines&view=trash');
        exit;
    }

    // ── PERMANENT DELETE (SINGLE, ADMIN ONLY) ─────────────────────
    if ($act === 'force_delete' && $id) {
        if (!isAdmin()) {
            setFlash('danger', 'Unauthorized: Only administrators can permanently delete medicines.');
        } else {
            $res = _medForceDeleteIds($db, [$id]);
            if ($res['deleted'] > 0) {
                setFlash('success', 'Medicine permanently deleted.');
            } elseif (!empty($res['blocked'])) {
                setFlash('danger', 'Cannot permanently delete: ' . $res['blocked'][0]);
            } else {
                setFlash('danger', 'Medicine not found in Trash.');
            }
        }
        header('Location: index.php?p=medicines&view=trash');
        exit;
    }

    // ── BULK PERMANENT DELETE (ADMIN ONLY) ────────────────────────
    if ($act === 'bulk_force_delete') {
        if (!isAdmin()) {
            setFlash('danger', 'Unauthorized: Only administrators can permanently delete medicines.');
        } else {
            $ids = _medParseSelectedIds(!empty($_POST['ids']) ? $_POST['ids'] : ($_POST['ids_csv'] ?? []));
            if (empty($ids)) {
                setFlash('danger', 'Please select at least one medicine to permanently delete.');
            } else {
                $res = _medForceDeleteIds($db, $ids);
                if ($res['deleted'] > 0 && empty($res['blocked'])) {
                    setFlash('success', $res['deleted'] . ' medicine(s) permanently deleted.');
                } elseif ($res['deleted'] > 0 && !empty($res['blocked'])) {
                    setFlash('warning', $res['deleted'] . ' medicine(s) permanently deleted. ' . count($res['blocked']) . ' blocked due to existing records: ' . implode('; ', array_slice($res['blocked'], 0, 3)) . (count($res['blocked']) > 3 ? '...' : ''));
                } elseif (!empty($res['blocked'])) {
                    setFlash('danger', 'No medicines deleted. Blocked due to existing records: ' . implode('; ', array_slice($res['blocked'], 0, 3)) . (count($res['blocked']) > 3 ? '...' : ''));
                } else {
                    setFlash('danger', 'No matching trashed medicines found.');
                }
            }
        }
        header('Location: index.php?p=medicines&view=trash');
        exit;
    }
}

/**
 * Parse and validate positive integer medicine IDs from form submission.
 */
function _medParseSelectedIds($raw): array {
    if (is_string($raw)) $raw = explode(',', $raw);
    if (!is_array($raw)) return [];
    $ids = [];
    foreach ($raw as $v) {
        $iv = (int)$v;
        if ($iv > 0) $ids[$iv] = $iv;
    }
    return array_values($ids);
}

/**
 * Bulk-check dependent inventory/transaction records for a list of medicine IDs.
 * Returns [medicine_id => ['batches', 'sales', 'purchase orders', 'stock adjustments']].
 */
function _medBulkDependencyMap($db, array $ids): array {
    $ids = array_values(array_filter(array_map('intval', $ids), fn($x) => $x > 0));
    if (empty($ids)) return [];
    $deps = [];
    if ($db instanceof MySQLDB) {
        $pdo = $db->pdo();
        $ph  = implode(',', array_fill(0, count($ids), '?'));
        $tables = [
            'batches'           => 'batches',
            'sales_items'       => 'historical sales',
            'po_items'          => 'purchase orders',
            'stock_adjustments' => 'stock adjustments',
        ];
        foreach ($tables as $tbl => $label) {
            try {
                $st = $pdo->prepare("SELECT DISTINCT medicine_id FROM `{$tbl}` WHERE medicine_id IN ({$ph})");
                foreach ($ids as $i => $mid) $st->bindValue($i + 1, $mid, PDO::PARAM_INT);
                $st->execute();
                foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $foundId) {
                    $deps[(int)$foundId][] = $label;
                }
            } catch (Throwable $e) {}
        }
        return $deps;
    }
    $idSet = array_flip($ids);
    $tables = [
        'batches'           => 'batches',
        'sales_items'       => 'historical sales',
        'po_items'          => 'purchase orders',
        'stock_adjustments' => 'stock adjustments',
    ];
    foreach ($tables as $tbl => $label) {
        foreach ($db->table($tbl) as $row) {
            $mid = (int)($row['medicine_id'] ?? 0);
            if ($mid > 0 && isset($idSet[$mid])) {
                $deps[$mid][$label] = $label;
            }
        }
    }
    foreach ($deps as $mid => $list) $deps[$mid] = array_values($list);
    return $deps;
}

/**
 * Soft-delete active medicines by setting deleted_at in bulk.
 */
function _medSoftDeleteIds($db, array $ids): int {
    if (empty($ids)) return 0;
    $now = date('Y-m-d H:i:s');
    if ($db instanceof MySQLDB) {
        $pdo = $db->pdo();
        $ph  = implode(',', array_fill(0, count($ids), '?'));
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("UPDATE `medicines` SET `deleted_at` = ?, `updated_at` = ? WHERE `deleted_at` IS NULL AND `id` IN ({$ph})");
            $st->bindValue(1, $now);
            $st->bindValue(2, $now);
            foreach ($ids as $i => $mid) $st->bindValue($i + 3, (int)$mid, PDO::PARAM_INT);
            $st->execute();
            $cnt = $st->rowCount();
            $pdo->commit();
            return $cnt;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
    $idSet = array_flip($ids);
    return $db->update('medicines', fn($m) => isset($idSet[(int)($m['id'] ?? 0)]) && empty($m['deleted_at']), [
        'deleted_at' => $now,
        'updated_at' => $now,
    ]);
}

/**
 * Restore trashed medicines, checking for active barcode/SKU/variant conflicts.
 */
function _medRestoreIds($db, array $ids): array {
    if (empty($ids)) return ['restored' => 0, 'conflicts' => []];
    $now = date('Y-m-d H:i:s');
    $norm = fn($v) => strtolower(trim((string)$v));
    $variantKey = fn($m) => $norm($m['name'] ?? '') . '|' . $norm($m['generic_name'] ?? '') . '|' . $norm($m['strength'] ?? '') . '|' . $norm($m['dosage_form'] ?? '') . '|' . $norm($m['company'] ?? '');

    $activeVariants = [];
    $activeBarcodes = [];
    $activeSkus     = [];
    $trashedRows    = [];
    $idSet          = array_flip($ids);

    foreach ($db->table('medicines') as $m) {
        $mid = (int)($m['id'] ?? 0);
        if (empty($m['deleted_at'])) {
            $activeVariants[$variantKey($m)] = true;
            $bc = $norm($m['barcode'] ?? '');
            $sk = $norm($m['sku'] ?? '');
            if ($bc !== '') $activeBarcodes[$bc] = true;
            if ($sk !== '') $activeSkus[$sk] = true;
        } elseif (isset($idSet[$mid])) {
            $trashedRows[] = $m;
        }
    }

    $eligibleIds = [];
    $conflicts   = [];
    foreach ($trashedRows as $tm) {
        $mid = (int)$tm['id'];
        $lbl = ($tm['name'] ?? ('#' . $mid));
        $vk  = $variantKey($tm);
        $bc  = $norm($tm['barcode'] ?? '');
        $sk  = $norm($tm['sku'] ?? '');
        if ($bc !== '' && isset($activeBarcodes[$bc])) {
            $conflicts[] = "\"{$lbl}\" (barcode {$tm['barcode']} already active)";
            continue;
        }
        if ($sk !== '' && isset($activeSkus[$sk])) {
            $conflicts[] = "\"{$lbl}\" (SKU {$tm['sku']} already active)";
            continue;
        }
        if (isset($activeVariants[$vk])) {
            $conflicts[] = "\"{$lbl}\" (identical active variant exists)";
            continue;
        }
        $eligibleIds[] = $mid;
        $activeVariants[$vk] = true;
        if ($bc !== '') $activeBarcodes[$bc] = true;
        if ($sk !== '') $activeSkus[$sk] = true;
    }

    $restored = 0;
    if (!empty($eligibleIds)) {
        if ($db instanceof MySQLDB) {
            $pdo = $db->pdo();
            $ph  = implode(',', array_fill(0, count($eligibleIds), '?'));
            $pdo->beginTransaction();
            try {
                $st = $pdo->prepare("UPDATE `medicines` SET `deleted_at` = NULL, `updated_at` = ? WHERE `deleted_at` IS NOT NULL AND `id` IN ({$ph})");
                $st->bindValue(1, $now);
                foreach ($eligibleIds as $i => $mid) $st->bindValue($i + 2, (int)$mid, PDO::PARAM_INT);
                $st->execute();
                $restored = $st->rowCount();
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        } else {
            $elSet = array_flip($eligibleIds);
            $restored = $db->update('medicines', fn($m) => isset($elSet[(int)($m['id'] ?? 0)]) && !empty($m['deleted_at']), [
                'deleted_at' => null,
                'updated_at' => $now,
            ]);
        }
    }
    return ['restored' => $restored, 'conflicts' => $conflicts];
}

/**
 * Permanently delete trashed medicines that have no dependent records.
 */
function _medForceDeleteIds($db, array $ids): array {
    if (empty($ids)) return ['deleted' => 0, 'blocked' => []];
    $idSet = array_flip($ids);
    $trashed = [];
    foreach ($db->table('medicines') as $m) {
        $mid = (int)($m['id'] ?? 0);
        if (isset($idSet[$mid]) && !empty($m['deleted_at'])) {
            $trashed[$mid] = $m;
        }
    }
    if (empty($trashed)) return ['deleted' => 0, 'blocked' => []];

    $deps = _medBulkDependencyMap($db, array_keys($trashed));
    $eligibleIds = [];
    $blocked     = [];
    foreach ($trashed as $mid => $m) {
        if (!empty($deps[$mid])) {
            $blocked[] = '"' . ($m['name'] ?? ('#' . $mid)) . '" (linked to ' . implode(', ', $deps[$mid]) . ')';
        } else {
            $eligibleIds[] = $mid;
        }
    }

    $deleted = 0;
    if (!empty($eligibleIds)) {
        if ($db instanceof MySQLDB) {
            $pdo = $db->pdo();
            $ph  = implode(',', array_fill(0, count($eligibleIds), '?'));
            $pdo->beginTransaction();
            try {
                $st = $pdo->prepare("DELETE FROM `medicines` WHERE `deleted_at` IS NOT NULL AND `id` IN ({$ph})");
                foreach ($eligibleIds as $i => $mid) $st->bindValue($i + 1, (int)$mid, PDO::PARAM_INT);
                $st->execute();
                $deleted = $st->rowCount();
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        } else {
            $elSet = array_flip($eligibleIds);
            $deleted = $db->delete('medicines', fn($m) => isset($elSet[(int)($m['id'] ?? 0)]) && !empty($m['deleted_at']));
        }
    }
    return ['deleted' => $deleted, 'blocked' => $blocked];
}

/**
 * Parse and validate GST percentage from CSV/XLSX import cell.
 * Accepts numeric values or values with trailing '%' (e.g. 12, 12%, 12.00).
 * Empty string preserves NULL (never silently defaults to 12%).
 */
function _medParseGst($raw): array {
    $rawStr = trim((string)($raw ?? ''));
    if ($rawStr === '') {
        return ['valid' => true, 'empty' => true, 'value' => null, 'raw' => ''];
    }
    $clean = trim((string)preg_replace('/\s*%$/', '', $rawStr));
    if ($clean !== '' && is_numeric($clean)) {
        $num = round((float)$clean, 2);
        if ($num >= 0 && $num <= 28) {
            return ['valid' => true, 'empty' => false, 'value' => $num, 'raw' => $rawStr];
        }
    }
    return ['valid' => false, 'empty' => false, 'value' => null, 'raw' => $rawStr];
}

// ── PARSERS (CSV & DOMDocument XLSX) ──────────────────────────────
function mapImportRow(array $map): array {
    $name   = trim((string)($map['name'] ?? $map['medicine_name'] ?? $map['medicine'] ?? ''));
    $gstRaw = trim((string)($map['gst'] ?? $map['gst_percent'] ?? $map['gst_rate'] ?? $map['gst_pct'] ?? $map['gst%'] ?? ''));
    $gstParsed = _medParseGst($gstRaw);
    $msRaw  = trim((string)($map['min_stock'] ?? ''));
    $stRaw  = strtolower(trim((string)($map['status'] ?? 'active')));
    return [
        'name'          => $name,
        'generic'       => trim((string)($map['generic'] ?? $map['generic_name'] ?? '')),
        'composition'   => trim((string)($map['composition'] ?? '')),
        'strength'      => trim((string)($map['strength'] ?? '')),
        'company'       => trim((string)($map['company'] ?? $map['manufacturer'] ?? '')),
        'category'      => trim((string)($map['category'] ?? '')),
        'dosage_form'   => trim((string)($map['dosage_form'] ?? $map['form'] ?? $map['category'] ?? '')),
        'hsn'           => trim((string)($map['hsn'] ?? $map['hsn_code'] ?? '')),
        'barcode'       => trim((string)($map['barcode'] ?? $map['sku'] ?? '')),
        'gst_raw'       => $gstRaw,
        'gst_valid'     => $gstParsed['valid'],
        'gst'           => $gstParsed['value'],
        'rack'          => trim((string)($map['rack'] ?? $map['rack_location'] ?? '')),
        'min_stock_raw' => $msRaw,
        'min_stock'     => $msRaw === '' ? 10 : (is_numeric($msRaw) ? max(0, (int)$msRaw) : 10),
        'status'        => $stRaw === 'inactive' ? 'inactive' : 'active',
        'description'   => trim((string)($map['description'] ?? '')),
    ];
}

function parseCsvMedicines(string $path): array {
    $handle = fopen($path, 'r');
    if (!$handle) return ['rows' => [], 'error' => 'Unable to read CSV file.'];
    $header = fgetcsv($handle);
    if (!$header) { fclose($handle); return ['rows' => [], 'error' => 'CSV file is empty.']; }
    $header = array_map(fn($h) => strtolower(trim((string)preg_replace('/^\xEF\xBB\xBF/', '', (string)$h))), $header);
    if (!in_array('name', $header, true) && !in_array('medicine_name', $header, true) && !in_array('medicine', $header, true)) {
        fclose($handle);
        return ['rows' => [], 'error' => 'Missing required "name" column header in CSV.'];
    }
    $rows = [];
    while (($row = fgetcsv($handle)) !== false) {
        if (count(array_filter($row, fn($v) => trim((string)$v) !== '')) === 0) continue;
        $map = [];
        foreach ($header as $i => $col) $map[$col] = $row[$i] ?? '';
        $rows[] = mapImportRow($map);
    }
    fclose($handle);
    return ['rows' => $rows, 'error' => ''];
}

function colLettersToIndex(string $letters): int {
    $idx = 0;
    for ($i = 0; $i < strlen($letters); $i++) {
        $idx = $idx * 26 + (ord($letters[$i]) - 64);
    }
    return $idx - 1;
}

function parseXlsxMedicines(string $path): array {
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) return ['rows' => [], 'error' => 'Unable to open XLSX archive.'];
    $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
    $sheetXml  = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    if (!$sheetXml) return ['rows' => [], 'error' => 'Worksheet sheet1.xml not found in XLSX.'];

    $prevErr = libxml_use_internal_errors(true);
    $strings = [];
    if ($sharedXml) {
        $ssDom = new DOMDocument();
        if ($ssDom->loadXML($sharedXml, LIBXML_NONET)) {
            foreach ($ssDom->getElementsByTagName('si') as $si) {
                $strings[] = $si->textContent;
            }
        }
    }

    $dom = new DOMDocument();
    if (!$dom->loadXML($sheetXml, LIBXML_NONET)) {
        libxml_clear_errors();
        libxml_use_internal_errors($prevErr);
        return ['rows' => [], 'error' => 'Invalid XML inside XLSX worksheet.'];
    }

    $header = [];
    $rows = [];
    foreach ($dom->getElementsByTagName('row') as $ri => $rowNode) {
        $cells = [];
        $maxCol = -1;
        foreach ($rowNode->getElementsByTagName('c') as $cNode) {
            $ref = $cNode->getAttribute('r');
            $colLetters = preg_replace('/\d+/', '', $ref);
            $cIdx = colLettersToIndex($colLetters ?: 'A');
            $maxCol = max($maxCol, $cIdx);
            $type = $cNode->getAttribute('t');
            $val = '';
            if ($type === 'inlineStr') {
                $isNodes = $cNode->getElementsByTagName('is');
                if ($isNodes->length > 0) $val = $isNodes->item(0)->textContent;
            } else {
                $vNodes = $cNode->getElementsByTagName('v');
                if ($vNodes->length > 0) {
                    $raw = $vNodes->item(0)->textContent;
                    $val = ($type === 's' && isset($strings[(int)$raw])) ? $strings[(int)$raw] : $raw;
                }
            }
            $cells[$cIdx] = trim($val);
        }
        if ($maxCol < 0) continue;
        $ordered = [];
        for ($k = 0; $k <= $maxCol; $k++) $ordered[] = $cells[$k] ?? '';
        if ($ri === 0) {
            $header = array_map(fn($h) => strtolower(trim($h)), $ordered);
            continue;
        }
        if (count(array_filter($ordered, fn($v) => $v !== '')) === 0) continue;
        $map = [];
        foreach ($header as $i => $h) $map[$h] = $ordered[$i] ?? '';
        $rows[] = mapImportRow($map);
    }

    libxml_clear_errors();
    libxml_use_internal_errors($prevErr);

    if (!in_array('name', $header, true) && !in_array('medicine_name', $header, true) && !in_array('medicine', $header, true)) {
        return ['rows' => [], 'error' => 'Missing required "name" column header in XLSX.'];
    }
    return ['rows' => $rows, 'error' => ''];
}

// ── FILTER & STOCK HELPERS (Shared by Export & List) ─────────────
function _medStockMap($db): array {
    $map = [];
    $todayStr = date('Y-m-d');
    foreach ($db->table('batches') as $bx) {
        $qty = (int)($bx['quantity'] ?? 0);
        if ($qty > 0 && (($bx['expiry_date'] ?? '') === '' || ($bx['expiry_date'] ?? '') >= $todayStr)) {
            $bmid = (int)($bx['medicine_id'] ?? 0);
            $map[$bmid] = ($map[$bmid] ?? 0) + $qty;
        }
    }
    return $map;
}

function _medFilteredAll($db, string $q, string $fcat, string $fstatus, bool $trash = false): array {
    if ($db instanceof MySQLDB) {
        $pdo = $db->pdo();
        $where = [$trash ? 'deleted_at IS NOT NULL' : 'deleted_at IS NULL']; $vals = [];
        if ($q !== '') {
            $ql = '%' . $q . '%';
            $where[] = '(name LIKE ? OR company LIKE ? OR generic_name LIKE ? OR composition LIKE ? OR barcode LIKE ? OR sku LIKE ?)';
            array_push($vals, $ql, $ql, $ql, $ql, $ql, $ql);
        }
        if (!$trash && $fcat !== '')    { $where[] = '(category=? OR dosage_form=?)'; $vals[] = $fcat; $vals[] = $fcat; }
        if (!$trash && $fstatus !== '') { $where[] = 'status=?'; $vals[] = $fstatus; }
        $orderBy = $trash ? 'deleted_at DESC, id DESC' : 'name ASC, id ASC';
        $st = $pdo->prepare("SELECT * FROM medicines WHERE " . implode(' AND ', $where) . " ORDER BY {$orderBy}");
        $st->execute($vals);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
    $meds = array_values(array_filter($db->table('medicines'), fn($m) => $trash ? !empty($m['deleted_at']) : empty($m['deleted_at'])));
    if ($trash) {
        usort($meds, fn($a, $b) => strcmp((string)($b['deleted_at'] ?? ''), (string)($a['deleted_at'] ?? '')) ?: ((int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0)));
    } else {
        usort($meds, fn($a, $b) => strcasecmp($a['name'] ?? '', $b['name'] ?? ''));
    }
    if ($q !== '') {
        $ql = strtolower($q);
        $meds = array_values(array_filter($meds, fn($m) =>
            str_contains(strtolower($m['name'] ?? ''), $ql) ||
            str_contains(strtolower($m['company'] ?? ''), $ql) ||
            str_contains(strtolower($m['generic_name'] ?? ''), $ql) ||
            str_contains(strtolower($m['composition'] ?? ''), $ql) ||
            str_contains(strtolower($m['barcode'] ?? ''), $ql) ||
            str_contains(strtolower($m['sku'] ?? ''), $ql)
        ));
    }
    if (!$trash && $fcat !== '')    $meds = array_values(array_filter($meds, fn($m) => ($m['category'] ?? '') === $fcat || ($m['dosage_form'] ?? '') === $fcat));
    if (!$trash && $fstatus !== '') $meds = array_values(array_filter($meds, fn($m) => ($m['status'] ?? 'active') === $fstatus));
    return $meds;
}

$q       = trim(get('q', ''));
$fcat    = trim(get('fcat', ''));
$fstatus = trim(get('fstatus', ''));

// ── EXPORT CSV (Filtered, Formula-Injection Safe, No Internal Notes) ──
if (get('action') === 'export_csv') {
    $allMeds = _medFilteredAll($db, $q, $fcat, $fstatus);
    $stMap   = _medStockMap($db);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="medicines_export_' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF";
    $fp = fopen('php://output', 'w');
    fputcsv($fp, ['medicine_id', 'name', 'generic', 'composition', 'strength', 'manufacturer', 'dosage_form', 'hsn', 'gst', 'barcode', 'rack', 'current_stock', 'min_stock', 'status', 'description', 'created_at', 'updated_at']);
    foreach ($allMeds as $m) {
        $mid = (int)($m['id'] ?? 0);
        $bcSku = (string)($m['barcode'] ?? '');
        if ($bcSku === '' && !empty($m['sku'])) $bcSku = (string)$m['sku'];
        fputcsv($fp, [
            $mid,
            csvSafe($m['name'] ?? ''),
            csvSafe($m['generic_name'] ?? ''),
            csvSafe($m['composition'] ?? ''),
            csvSafe($m['strength'] ?? ''),
            csvSafe($m['company'] ?? ''),
            csvSafe($m['dosage_form'] ?? ''),
            csvSafe($m['hsn_code'] ?? ''),
            ($m['gst_percent'] !== null && $m['gst_percent'] !== '') ? (float)$m['gst_percent'] : '',
            csvSafe($bcSku),
            csvSafe($m['rack_location'] ?? ''),
            (int)($stMap[$mid] ?? 0),
            (int)($m['min_stock'] ?? 10),
            csvSafe($m['status'] ?? 'active'),
            csvSafe($m['description'] ?? ''),
            csvSafe($m['created_at'] ?? ''),
            csvSafe($m['updated_at'] ?? ''),
        ]);
    }
    fclose($fp);
    exit;
}

// ── EXPORT XLSX (Filtered, Formula-Injection Safe, No Internal Notes) ─
if (get('action') === 'export_xlsx') {
    $allMeds = _medFilteredAll($db, $q, $fcat, $fstatus);
    $stMap   = _medStockMap($db);
    $rows = [['medicine_id', 'name', 'generic', 'composition', 'strength', 'manufacturer', 'dosage_form', 'hsn', 'gst', 'barcode', 'rack', 'current_stock', 'min_stock', 'status', 'description', 'created_at', 'updated_at']];
    foreach ($allMeds as $m) {
        $mid = (int)($m['id'] ?? 0);
        $bcSku = (string)($m['barcode'] ?? '');
        if ($bcSku === '' && !empty($m['sku'])) $bcSku = (string)$m['sku'];
        $rows[] = [
            $mid,
            csvSafe($m['name'] ?? ''),
            csvSafe($m['generic_name'] ?? ''),
            csvSafe($m['composition'] ?? ''),
            csvSafe($m['strength'] ?? ''),
            csvSafe($m['company'] ?? ''),
            csvSafe($m['dosage_form'] ?? ''),
            csvSafe($m['hsn_code'] ?? ''),
            ($m['gst_percent'] !== null && $m['gst_percent'] !== '') ? (float)$m['gst_percent'] : '',
            csvSafe($bcSku),
            csvSafe($m['rack_location'] ?? ''),
            (int)($stMap[$mid] ?? 0),
            (int)($m['min_stock'] ?? 10),
            csvSafe($m['status'] ?? 'active'),
            csvSafe($m['description'] ?? ''),
            csvSafe($m['created_at'] ?? ''),
            csvSafe($m['updated_at'] ?? ''),
        ];
    }
    $tmpXlsx = tempnam(sys_get_temp_dir(), 'drx') . '.xlsx';
    $zip = new ZipArchive();
    $zip->open($tmpXlsx, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Medicines" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $strings = []; $strIdx = [];
    $getIdx = function ($val) use (&$strings, &$strIdx) {
        $val = (string)$val;
        if (!isset($strIdx[$val])) { $strIdx[$val] = count($strings); $strings[] = $val; }
        return $strIdx[$val];
    };
    $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
    foreach ($rows as $ri => $row) {
        $sheetXml .= '<row r="' . ($ri + 1) . '">';
        foreach ($row as $ci => $cell) {
            $col = chr(65 + $ci);
            $ref = $col . ($ri + 1);
            if (is_numeric($cell) && !str_starts_with((string)$cell, '0')) {
                $sheetXml .= '<c r="' . $ref . '" t="n"><v>' . htmlspecialchars((string)$cell, ENT_XML1) . '</v></c>';
            } else {
                $sheetXml .= '<c r="' . $ref . '" t="s"><v>' . $getIdx($cell) . '</v></c>';
            }
        }
        $sheetXml .= '</row>';
    }
    $sheetXml .= '</sheetData></worksheet>';
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
    $ssXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . count($strings) . '" uniqueCount="' . count($strings) . '">';
    foreach ($strings as $s) $ssXml .= '<si><t>' . htmlspecialchars($s, ENT_XML1) . '</t></si>';
    $ssXml .= '</sst>';
    $zip->addFromString('xl/sharedStrings.xml', $ssXml);
    $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs></styleSheet>');
    $zip->close();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="medicines_export_' . date('Ymd') . '.xlsx"');
    header('Content-Length: ' . filesize($tmpXlsx));
    readfile($tmpXlsx);
    unlink($tmpXlsx);
    exit;
}

// ── FILTER & PAGINATE LIST ────────────────────────────────────────
$isTrash = get('view', '') === 'trash';
$rawQ    = get('q', get('search', ''));
$q       = trim((string)preg_replace('/\s+/', ' ', (string)$rawQ));
$fcat    = $isTrash ? '' : trim((string)get('fcat', get('category', '')));
$fstatus = $isTrash ? '' : trim((string)get('fstatus', get('status', '')));
$perPage = getInt('per_page', 25);
if (!in_array($perPage, [25, 50, 100], true)) $perPage = 25;
$page    = max(1, getInt('page', 1));

if ($db instanceof MySQLDB) {
    $pdo   = $db->pdo();
    $where = [$isTrash ? 'deleted_at IS NOT NULL' : 'deleted_at IS NULL'];
    $vals  = [];
    if ($q !== '') {
        $ql = '%' . $q . '%';
        $where[] = '(name LIKE ? OR generic_name LIKE ? OR composition LIKE ? OR strength LIKE ? OR company LIKE ? OR barcode LIKE ? OR sku LIKE ? OR hsn_code LIKE ?)';
        array_push($vals, $ql, $ql, $ql, $ql, $ql, $ql, $ql, $ql);
    }
    if (!$isTrash && $fcat !== '')    { $where[] = '(category=? OR dosage_form=?)'; $vals[] = $fcat; $vals[] = $fcat; }
    if (!$isTrash && $fstatus !== '') { $where[] = 'status=?';   $vals[] = $fstatus; }
    $whereSQL = implode(' AND ', $where);
    $orderSQL = $isTrash ? 'deleted_at DESC, id DESC' : 'name ASC, id ASC';
    $cntSt = $pdo->prepare("SELECT COUNT(*) FROM medicines WHERE {$whereSQL}");
    $cntSt->execute($vals);
    $total  = (int)$cntSt->fetchColumn();
    $pages  = max(1, (int)ceil($total / $perPage));
    if ($page > $pages) $page = $pages;
    $offset = ($page - 1) * $perPage;
    $st = $pdo->prepare("SELECT * FROM medicines WHERE {$whereSQL} ORDER BY {$orderSQL} LIMIT ? OFFSET ?");
    foreach ($vals as $idx => $v) {
        $st->bindValue($idx + 1, $v);
    }
    $st->bindValue(count($vals) + 1, $perPage, PDO::PARAM_INT);
    $st->bindValue(count($vals) + 2, $offset, PDO::PARAM_INT);
    $st->execute();
    $meds = $st->fetchAll(PDO::FETCH_ASSOC);
    $pag  = ['items' => $meds, 'total' => $total, 'pages' => $pages, 'current' => $page, 'per_page' => $perPage];
} else {
    $meds = _medFilteredAll($db, $q, $fcat, $fstatus, $isTrash);
    $pag = paginate($meds, $page, $perPage);
    $pag['per_page'] = $perPage;
}

$edit = null;
if (!$isTrash && get('action') === 'edit' && getInt('id')) {
    $edit = $db->findOne('medicines', fn($m) => (int)$m['id'] === getInt('id') && empty($m['deleted_at']));
}
if (!empty($_SESSION['med_import']) && empty($importPreview)) {
    $importPreview = $_SESSION['med_import'];
    $importSummary = $_SESSION['med_import_summary'] ?? null;
}

// Compute valid inventory stock ONLY for medicines on the current page (aggregated SQL)
$medStockMap = [];
$todayStr = date('Y-m-d');
$pageIds = array_values(array_filter(array_map(fn($m) => (int)($m['id'] ?? 0), $pag['items'])));
if (!empty($pageIds)) {
    if ($db instanceof MySQLDB) {
        $ph = implode(',', array_fill(0, count($pageIds), '?'));
        $stStk = $db->pdo()->prepare("
            SELECT medicine_id, COALESCE(SUM(quantity), 0) AS stock
            FROM batches
            WHERE medicine_id IN ({$ph})
              AND quantity > 0
              AND (expiry_date IS NULL OR expiry_date >= ?)
            GROUP BY medicine_id
        ");
        foreach ($pageIds as $i => $pidVal) {
            $stStk->bindValue($i + 1, $pidVal, PDO::PARAM_INT);
        }
        $stStk->bindValue(count($pageIds) + 1, $todayStr);
        $stStk->execute();
        foreach ($stStk->fetchAll(PDO::FETCH_ASSOC) as $sr) {
            $medStockMap[(int)$sr['medicine_id']] = (int)$sr['stock'];
        }
    } else {
        $idSet = array_flip($pageIds);
        foreach ($db->table('batches') as $bx) {
            $bmid = (int)($bx['medicine_id'] ?? 0);
            if (!isset($idSet[$bmid])) continue;
            $qty = (int)($bx['quantity'] ?? 0);
            if ($qty > 0 && (($bx['expiry_date'] ?? '') === '' || ($bx['expiry_date'] ?? '') >= $todayStr)) {
                $medStockMap[$bmid] = ($medStockMap[$bmid] ?? 0) + $qty;
            }
        }
    }
}

function _renderMedicineRowsHtml(array $items, array $medStockMap, bool $isTrash = false): string {
    ob_start();
    $canForceDelete = isAdmin();
    foreach ($items as $m):
        $mid      = (int)$m['id'];
        $stock    = $medStockMap[$mid] ?? 0;
        $minStk   = (int)($m['min_stock'] ?? 10);
        $isActive = ($m['status'] ?? 'active') === 'active';
        $compStr  = trim(($m['composition'] ?? '') . (!empty($m['strength']) ? ' (' . $m['strength'] . ')' : ''));
        $formLbl  = $m['dosage_form'] ?: ($m['category'] ?? '');
        $bcVal    = trim((string)($m['barcode'] ?? ''));
    ?>
      <tr>
        <td style="text-align:center;width:40px">
          <input type="checkbox" class="med-row-chk" value="<?= $mid ?>" data-name="<?= e($m['name']) ?>" aria-label="Select <?= e($m['name']) ?>">
        </td>
        <td class="med-col-sticky">
          <div class="fw-600 med-wrap-cell"><?= e($m['name']) ?></div>
          <?php if (!empty($m['description'])): ?>
            <div class="text-xs text-muted med-desc-cell" title="<?= e($m['description']) ?>"><?= e($m['description']) ?></div>
          <?php endif; ?>
        </td>
        <td class="text-sm med-wrap-cell"><?= e($m['generic_name'] ?: '—') ?></td>
        <td class="text-sm med-wrap-cell"><?= e($compStr ?: '—') ?></td>
        <td class="text-sm med-wrap-cell"><?= e($m['company'] ?: '—') ?></td>
        <td><?php if ($formLbl !== ''): ?><span class="chip chip-blue"><?= e($formLbl) ?></span><?php else: ?><span class="text-muted">—</span><?php endif; ?></td>
        <?php if ($isTrash): ?>
        <td class="text-sm text-muted"><?= !empty($m['deleted_at']) ? e(dateTimeF((string)$m['deleted_at'])) : '—' ?></td>
        <td class="tr">
          <div class="med-actions-group">
            <button type="button" class="btn btn-primary btn-sm js-med-action" data-med-action="restore" data-med-id="<?= $mid ?>" data-med-name="<?= e($m['name']) ?>" aria-label="Restore <?= e($m['name']) ?>">Restore</button>
            <?php if ($canForceDelete): ?>
            <button type="button" class="btn btn-danger btn-sm js-med-action" data-med-action="force_delete" data-med-id="<?= $mid ?>" data-med-name="<?= e($m['name']) ?>" aria-label="Permanently Delete <?= e($m['name']) ?>">Permanently Delete</button>
            <?php endif; ?>
          </div>
        </td>
        <?php else: ?>
        <td class="text-sm tr"><?= ($m['gst_percent'] !== null && $m['gst_percent'] !== '') ? (e($m['gst_percent']) . '%') : '<span class="text-muted">—</span>' ?></td>
        <td class="text-xs"><?php if ($bcVal !== ''): ?><span class="med-barcode"><?= e($bcVal) ?></span><?php else: ?><span class="text-muted">—</span><?php endif; ?></td>
        <td class="text-sm text-muted"><?= e($m['rack_location'] ?: '—') ?></td>
        <td>
          <?php if ($stock <= 0): ?>
            <span class="chip chip-red"><span aria-hidden="true">&#x25CF;</span> Out of Stock</span>
          <?php elseif ($stock <= $minStk): ?>
            <span class="chip chip-orange"><span aria-hidden="true">&#x25B2;</span> Low: <?= $stock ?></span>
            <div class="text-xs text-muted" style="margin-top:2px">Min: <?= $minStk ?></div>
          <?php else: ?>
            <span class="chip chip-green"><span aria-hidden="true">&#x25CF;</span> <?= $stock ?> in stock</span>
          <?php endif; ?>
        </td>
        <td><span class="chip <?= $isActive ? 'chip-green' : 'chip-gray' ?>"><span aria-hidden="true"><?= $isActive ? '&#x25CF;' : '&#x25CB;' ?></span> <?= $isActive ? 'Active' : 'Inactive' ?></span></td>
        <td class="tr">
          <div class="med-actions-group">
            <a href="index.php?p=medicines&amp;action=edit&amp;id=<?= $mid ?>" class="btn btn-ghost btn-sm" aria-label="Edit <?= e($m['name']) ?>">Edit</a>
            <form method="POST" style="display:inline">
              <?= csrfField() ?><input type="hidden" name="action" value="toggle_status"><input type="hidden" name="id" value="<?= $mid ?>">
              <button type="submit" class="btn btn-ghost btn-sm" aria-label="<?= $isActive ? 'Archive' : 'Activate' ?> <?= e($m['name']) ?>"><?= $isActive ? 'Archive' : 'Activate' ?></button>
            </form>
            <button type="button" class="btn btn-danger btn-sm js-med-action" data-med-action="delete" data-med-id="<?= $mid ?>" data-med-name="<?= e($m['name']) ?>" aria-label="Delete <?= e($m['name']) ?>">Delete</button>
          </div>
        </td>
        <?php endif; ?>
      </tr>
    <?php endforeach;
    return ob_get_clean();
}

// ── LIVE AJAX SEARCH ENDPOINT ─────────────────────────────────────
if (get('ajax') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    $totalRec = (int)$pag['total'];
    $startRec = $totalRec > 0 ? (($pag['current'] - 1) * $perPage + 1) : 0;
    $endRec   = min($totalRec, $pag['current'] * $perPage);
    $basePgUrl = 'index.php?p=medicines' . ($isTrash ? '&view=trash' : '') . '&q=' . urlencode($q) . '&fcat=' . urlencode($fcat) . '&fstatus=' . urlencode($fstatus) . '&per_page=' . $perPage;
    echo json_encode([
        'ok'          => true,
        'view'        => $isTrash ? 'trash' : 'active',
        'q'           => $q,
        'fcat'        => $fcat,
        'fstatus'     => $fstatus,
        'total'       => $totalRec,
        'page'        => (int)$pag['current'],
        'pages'       => (int)$pag['pages'],
        'per_page'    => $perPage,
        'start_rec'   => $startRec,
        'end_rec'     => $endRec,
        'empty'       => empty($pag['items']),
        'tbody_html'  => _renderMedicineRowsHtml($pag['items'], $medStockMap, $isTrash),
        'pager_html'  => pagerHtml($pag, $basePgUrl),
        'export_qs'   => '&q=' . urlencode($q) . '&fcat=' . urlencode($fcat) . '&fstatus=' . urlencode($fstatus),
    ]);
    exit;
}

adminHeader($isTrash ? 'Medicine Trash' : 'Medicines', 'medicines');
$cats = array_column($db->table('categories'), 'name');
sort($cats);
if ($db instanceof MySQLDB) {
    $totalRegistered = (int)$db->pdo()->query("SELECT COUNT(*) FROM medicines WHERE deleted_at IS NULL")->fetchColumn();
    $trashCount      = (int)$db->pdo()->query("SELECT COUNT(*) FROM medicines WHERE deleted_at IS NOT NULL")->fetchColumn();
} else {
    $allMedsCount    = $db->table('medicines');
    $totalRegistered = count(array_filter($allMedsCount, fn($m) => empty($m['deleted_at'])));
    $trashCount      = count(array_filter($allMedsCount, fn($m) => !empty($m['deleted_at'])));
}
?>
<div class="page-hdr">
  <div>
    <div class="page-title"><?= $isTrash ? 'Medicine Trash' : 'Medicines' ?></div>
    <div class="page-sub"><?= $isTrash ? ($trashCount . ' deleted medicine(s) in Trash') : ($totalRegistered . ' registered medicine(s)') ?></div>
  </div>
  <div class="page-actions flex gap-2 flex-wrap">
    <?php if ($isTrash): ?>
      <a href="index.php?p=medicines" class="btn btn-ghost">
        <i class="fa-solid fa-arrow-left me-1"></i> Back to Medicines
      </a>
    <?php else: ?>
      <a href="index.php?p=medicines&amp;view=trash" class="btn btn-ghost">
        <i class="fa-regular fa-trash-can me-1"></i> Trash<?= $trashCount > 0 ? ' <span class="chip chip-red" style="margin-left:4px;padding:1px 6px;font-size:.7rem">' . $trashCount . '</span>' : '' ?>
      </a>
      <div style="position:relative;display:inline-block" id="exportWrap">
        <button class="btn btn-ghost" onclick="toggleExportMenu()" type="button" aria-haspopup="true" aria-expanded="false" id="exportBtn">
          <svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" style="vertical-align:middle;margin-right:4px"><path d="M3 17h14M10 3v10M6 9l4 4 4-4"/></svg>Export
          <svg viewBox="0 0 12 8" width="10" height="10" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-left:2px"><polyline points="1 1 6 7 11 1"/></svg>
        </button>
        <div id="exportMenu" style="display:none;position:absolute;right:0;top:calc(100% + 4px);background:var(--erp-surface,#fff);border:1.5px solid var(--navy);border-radius:var(--rl);box-shadow:0 6px 20px rgba(10,35,66,.13);z-index:9999;min-width:165px;overflow:hidden">
          <?php $expQs = '&q=' . urlencode($q) . '&fcat=' . urlencode($fcat) . '&fstatus=' . urlencode($fstatus); ?>
          <a id="medExportCsvLink" href="index.php?p=medicines&amp;action=export_csv<?= e($expQs) ?>" style="display:flex;align-items:center;gap:8px;padding:10px 14px;font-size:.82rem;color:var(--erp-text,var(--g8));text-decoration:none;border-bottom:1px solid var(--erp-border,var(--g2))">Export as CSV</a>
          <a id="medExportXlsxLink" href="index.php?p=medicines&amp;action=export_xlsx<?= e($expQs) ?>" style="display:flex;align-items:center;gap:8px;padding:10px 14px;font-size:.82rem;color:var(--erp-text,var(--g8));text-decoration:none">Export as Excel (.xlsx)</a>
        </div>
      </div>
      <button type="button" class="btn btn-ghost" onclick="toggleImport()" id="importToggleBtn">
        <svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" style="vertical-align:middle;margin-right:4px"><path d="M3 3h14M10 17V7M6 11l4-4 4 4"/></svg>Import
      </button>
      <button type="button" class="btn btn-primary" onclick="openModal('mModal')">
        <svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" style="vertical-align:middle;margin-right:4px"><line x1="10" y1="4" x2="10" y2="16"/><line x1="4" y1="10" x2="16" y2="10"/></svg>Add Medicine
      </button>
    <?php endif; ?>
  </div>
</div>

<!-- ── Collapsed-by-Default Inline Import Panel ── -->
<div id="importPanel" style="display:none;margin-bottom:16px">
  <div class="card">
    <div class="card-hdr">
      <div class="card-title">Import Medicines (CSV / XLSX)</div>
      <button type="button" class="btn btn-ghost btn-sm" onclick="toggleImport()">Close</button>
    </div>
    <div class="card-body">
      <?php if (empty($importPreview)): ?>
        <form method="POST" enctype="multipart/form-data">
          <?= csrfField() ?><input type="hidden" name="action" value="import_preview">
          <div style="display:grid;grid-template-columns:1fr auto auto;gap:10px;align-items:flex-end;flex-wrap:wrap">
            <div class="form-group" style="margin:0">
              <label class="form-label" for="importFile">Select File (.csv or .xlsx) <span class="req">*</span></label>
              <input class="form-control" id="importFile" type="file" name="import_file" accept=".csv,.xlsx,.txt" required>
            </div>
            <button type="submit" class="btn btn-primary">Preview</button>
            <button type="submit" form="sampleCsvForm" formnovalidate class="btn btn-ghost">Download Sample CSV</button>
          </div>
          <div class="form-hint" style="margin-top:8px">Required header: <strong>name</strong>. Optional: generic, composition, strength, company, category, dosage_form, hsn, barcode, <strong>gst</strong> (0–28%, e.g. 5, 12%, 0, or leave blank), rack, min_stock.</div>
        </form>
        <form id="sampleCsvForm" method="POST" style="display:none"><?= csrfField() ?><input type="hidden" name="action" value="sample_csv"></form>
      <?php else: ?>
        <div class="flex items-center justify-between flex-wrap gap-2 mb-2">
          <div>
            <strong><?= count($importPreview) ?></strong> row(s) parsed:
            <span class="chip chip-green"><?= (int)($importSummary['valid'] ?? 0) ?> valid</span>
            <span class="chip chip-orange"><?= (int)($importSummary['duplicate'] ?? 0) ?> duplicate</span>
            <span class="chip chip-red"><?= (int)($importSummary['error'] ?? 0) ?> error</span>
          </div>
        </div>
        <div class="table-wrap" style="max-height:260px;overflow-y:auto">
          <table class="tbl">
            <thead><tr><th>Status</th><th>Name</th><th>Manufacturer</th><th>Barcode</th><th>GST%</th><th>Details</th></tr></thead>
            <tbody>
            <?php foreach (array_slice($importPreview, 0, 50) as $r):
              $st = $r['_status'] ?? 'valid';
              $chipCls = $st === 'valid' ? 'chip-green' : ($st === 'duplicate' ? 'chip-orange' : 'chip-red');
            ?>
              <tr>
                <td><span class="chip <?= $chipCls ?>"><?= e(ucfirst($st)) ?></span></td>
                <td class="fw-600"><?= e($r['name'] ?: '—') ?></td>
                <td><?= e($r['company'] ?: '—') ?></td>
                <td class="mono text-xs"><?= e($r['barcode'] ?: '—') ?></td>
                <td><?= ($r['gst'] !== null && $r['gst'] !== '') ? (e($r['gst']) . '%') : (!empty($r['gst_raw']) ? e($r['gst_raw']) : '<span class="text-muted">—</span>') ?></td>
                <td class="text-xs text-muted"><?= e($r['_reason'] ?? '') ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (count($importPreview) > 50): ?>
              <tr><td colspan="6" class="tc text-muted text-sm">...and <?= count($importPreview) - 50 ?> more rows</td></tr>
            <?php endif; ?>
            </tbody>
          </table>
        </div>
        <div class="flex gap-2" style="margin-top:12px">
          <?php if (($importSummary['valid'] ?? 0) > 0): ?>
            <form method="POST"><?= csrfField() ?><input type="hidden" name="action" value="import_confirm"><button type="submit" class="btn btn-primary">Confirm Import (<?= (int)$importSummary['valid'] ?> valid)</button></form>
          <?php endif; ?>
          <form method="POST"><?= csrfField() ?><input type="hidden" name="action" value="import_cancel"><button type="submit" class="btn btn-ghost">Cancel</button></form>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- ── Live Search & Automatic Filter Toolbar ── -->
<div class="card mb-2">
  <div class="card-body" style="padding:10px 16px">
    <form method="GET" class="med-toolbar" id="medFilterForm" onsubmit="return false">
      <input type="hidden" name="p" value="medicines">
      <?php if ($isTrash): ?><input type="hidden" name="view" value="trash"><?php endif; ?>
      <input type="hidden" name="per_page" id="medPerPageHidden" value="<?= (int)$perPage ?>">
      <div class="med-search-box">
        <i class="fa-solid fa-magnifying-glass med-search-ico" aria-hidden="true"></i>
        <label for="lsearch" class="visually-hidden">Search <?= $isTrash ? 'deleted ' : '' ?>medicines</label>
        <input type="text" class="form-control" name="q" id="lsearch" value="<?= e($q) ?>" placeholder="<?= $isTrash ? 'Search deleted medicines by name, generic, composition, manufacturer or barcode...' : 'Search name, generic, composition, strength, manufacturer, barcode or HSN...' ?>" autocomplete="off">
        <button type="button" id="medClearSearch" class="med-search-clear<?= $q !== '' ? ' visible' : '' ?>" aria-label="Clear search" title="Clear search">&#x2715;</button>
      </div>
      <?php if (!$isTrash): ?>
      <select class="form-control" name="fcat" id="medFilterCat" aria-label="Filter by category" style="width:auto;min-width:145px">
        <option value="">All Categories</option>
        <?php foreach ($cats as $c): ?><option value="<?= e($c) ?>" <?= $fcat === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
      </select>
      <select class="form-control" name="fstatus" id="medFilterStatus" aria-label="Filter by status" style="width:auto;min-width:120px">
        <option value="">All Status</option>
        <option value="active" <?= $fstatus === 'active' ? 'selected' : '' ?>>Active</option>
        <option value="inactive" <?= $fstatus === 'inactive' ? 'selected' : '' ?>>Inactive</option>
      </select>
      <?php endif; ?>
      <span id="medSearchSpinner" class="chip chip-blue" style="display:none"><i class="fa-solid fa-spinner fa-spin me-1"></i> Searching...</span>
      <button type="button" id="medClearAllBtn" class="btn btn-ghost btn-sm" style="<?= ($q !== '' || $fcat !== '' || $fstatus !== '') ? '' : 'display:none' ?>">Clear Filters</button>
    </form>
  </div>
</div>

<!-- ── Bulk Actions Toolbar ── -->
<div class="card mb-2" id="medBulkBar" style="display:none;border-color:var(--navy)">
  <div class="card-body flex items-center justify-between flex-wrap gap-2" style="padding:10px 16px">
    <div class="flex items-center gap-2">
      <span class="chip chip-blue" id="medSelCounter">0 medicines selected</span>
      <button type="button" class="btn btn-ghost btn-sm" id="medClearSelBtn">Clear Selection</button>
    </div>
    <div class="flex items-center gap-2 flex-wrap">
      <?php if ($isTrash): ?>
        <button type="button" class="btn btn-primary btn-sm js-med-bulk" id="medBulkRestoreBtn" data-med-bulk="bulk_restore" disabled>
          <i class="fa-solid fa-rotate-left me-1"></i> Bulk Restore
        </button>
        <?php if (isAdmin()): ?>
        <button type="button" class="btn btn-danger btn-sm js-med-bulk" id="medBulkForceDelBtn" data-med-bulk="bulk_force_delete" disabled>
          <i class="fa-solid fa-trash me-1"></i> Bulk Permanently Delete
        </button>
        <?php endif; ?>
      <?php else: ?>
        <button type="button" class="btn btn-danger btn-sm js-med-bulk" id="medBulkDeleteBtn" data-med-bulk="bulk_delete" disabled>
          <i class="fa-regular fa-trash-can me-1"></i> Bulk Delete
        </button>
      <?php endif; ?>
    </div>
  </div>
</div>

<div id="medLiveStatus" class="visually-hidden" aria-live="polite" aria-atomic="true"></div>
<div id="medAjaxError" class="alert alert-danger mb-2" role="alert" style="display:none">
  <span class="alert-body" id="medAjaxErrorText">Unable to load medicines. Please try again.</span>
  <button type="button" class="alert-close" aria-label="Close error" onclick="this.parentElement.style.display='none'">&#x2715;</button>
</div>

<!-- ── Medicines Master / Trash Table ── -->
<div class="card">
  <div class="card-hdr">
    <div class="card-title"><?= $isTrash ? 'Deleted Medicines (Trash)' : 'Medicine Master List' ?></div>
    <span class="text-sm text-muted" id="medHeaderCount"><?= number_format((int)$pag['total']) ?> result(s)</span>
  </div>
  <div class="card-body p0" id="medListBody">
    <div id="medEmptyState" class="empty-state" style="padding:36px 20px;<?= empty($pag['items']) ? '' : 'display:none' ?>">
      <p><?= $isTrash ? 'Trash is empty or no deleted medicines match your search.' : 'No medicines found matching your search.' ?></p>
      <button type="button" class="btn btn-primary btn-sm" id="medEmptyClearBtn" style="<?= ($q !== '' || $fcat !== '' || $fstatus !== '') ? '' : 'display:none' ?>">Clear Search</button>
    </div>
    <div id="medTableSection" style="<?= empty($pag['items']) ? 'display:none' : '' ?>">
      <div class="table-wrap med-table-wrap" id="medTableWrap">
        <table class="tbl med-master-tbl" id="lsearchTbl">
          <thead>
            <tr>
              <th style="width:40px;text-align:center">
                <input type="checkbox" id="medSelectAll" aria-label="Select all medicines on current page">
              </th>
              <th class="med-col-sticky"><?= $isTrash ? 'Deleted Medicine Name' : 'Medicine Name' ?></th>
              <th>Generic Name</th>
              <th>Composition / Strength</th>
              <th>Manufacturer</th>
              <th>Dosage Form</th>
              <?php if ($isTrash): ?>
              <th>Deleted Date</th>
              <th class="tr">Actions</th>
              <?php else: ?>
              <th class="tr">GST</th>
              <th>Barcode</th>
              <th>Rack</th>
              <th>Current Stock</th>
              <th>Status</th>
              <th class="tr">Actions</th>
              <?php endif; ?>
            </tr>
          </thead>
          <tbody id="medTbody">
          <?= _renderMedicineRowsHtml($pag['items'], $medStockMap, $isTrash) ?>
          </tbody>
        </table>
      </div>
      <?php
        $totalRec = (int)$pag['total'];
        $startRec = $totalRec > 0 ? (($pag['current'] - 1) * $perPage + 1) : 0;
        $endRec   = min($totalRec, $pag['current'] * $perPage);
        $basePgUrl = 'index.php?p=medicines' . ($isTrash ? '&view=trash' : '') . '&q=' . urlencode($q) . '&fcat=' . urlencode($fcat) . '&fstatus=' . urlencode($fstatus) . '&per_page=' . $perPage;
      ?>
      <div class="med-pager-bar" id="medPagerBar">
        <div class="med-pager-meta">
          <span class="text-sm text-muted" id="medSummaryText">Showing <strong><?= number_format($startRec) ?>&ndash;<?= number_format($endRec) ?></strong> of <strong><?= number_format($totalRec) ?></strong> medicines</span>
          <div class="med-pagesize-form">
            <label for="medPerPage" class="text-xs text-muted">Show</label>
            <select id="medPerPage" name="per_page" class="form-control form-control-sm" aria-label="Records per page">
              <?php foreach ([25, 50, 100] as $psOpt): ?>
                <option value="<?= $psOpt ?>" <?= $perPage === $psOpt ? 'selected' : '' ?>><?= $psOpt ?></option>
              <?php endforeach; ?>
            </select>
            <span class="text-xs text-muted">per page</span>
          </div>
        </div>
        <div class="med-pager-controls" id="medPagerControls">
          <?= pagerHtml($pag, $basePgUrl) ?>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- ── Organized 4-Section Add/Edit Medicine Modal ── -->
<div class="modal-overlay <?= ($edit || !empty($errors)) ? 'open' : '' ?>" id="mModal" role="dialog" aria-modal="true" aria-labelledby="medModalTitle">
  <div class="modal modal-lg">
    <div class="modal-hdr">
      <span class="modal-title" id="medModalTitle"><?= $edit ? 'Edit' : 'Add' ?> Medicine</span>
      <button type="button" class="modal-x" aria-label="Close modal" onclick="closeModal('mModal')">&#x2715;</button>
    </div>
    <form method="POST">
      <div class="modal-body med-modal-body">
        <?= csrfField() ?><input type="hidden" name="action" value="<?= $edit ? 'edit' : 'add' ?>">
        <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
        <?php foreach ($errors as $er): ?><div class="alert alert-danger" role="alert"><span class="alert-body"><?= e($er) ?></span></div><?php endforeach; ?>
        <?php if (!empty($dupVariantWarn)): ?>
          <label class="flex items-center gap-2 mb-2 text-sm fw-600" style="cursor:pointer">
            <input type="checkbox" name="confirm_duplicate" value="1">
            <span>Confirm save anyway (allow identical variant)</span>
          </label>
        <?php endif; ?>

        <div class="med-sec-hdr">1. Basic Information</div>
        <div class="form-row-2">
          <div class="form-group"><label class="form-label" for="mName">Medicine Name <span class="req">*</span></label><input class="form-control" id="mName" type="text" name="name" value="<?= e($edit['name'] ?? post('name')) ?>" required autofocus></div>
          <div class="form-group"><label class="form-label" for="mGen">Generic Name</label><input class="form-control" id="mGen" type="text" name="generic" value="<?= e($edit['generic_name'] ?? post('generic')) ?>"></div>
        </div>
        <div class="form-row-3">
          <div class="form-group"><label class="form-label" for="mComp">Composition</label><input class="form-control" id="mComp" type="text" name="composition" value="<?= e($edit['composition'] ?? post('composition')) ?>" placeholder="e.g. Paracetamol IP"></div>
          <div class="form-group"><label class="form-label" for="mStr">Strength</label><input class="form-control" id="mStr" type="text" name="strength" value="<?= e($edit['strength'] ?? post('strength')) ?>" placeholder="e.g. 500mg"></div>
          <div class="form-group"><label class="form-label" for="mForm">Dosage Form</label>
            <select class="form-control" id="mForm" name="dosage_form">
              <option value="">Select form</option>
              <?php $curForm = $edit['dosage_form'] ?? ($edit['category'] ?? post('dosage_form')); ?>
              <?php foreach ($dosageForms as $df): ?><option value="<?= e($df) ?>" <?= $curForm === $df ? 'selected' : '' ?>><?= e($df) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="med-sec-hdr">2. Manufacturer &amp; Classification</div>
        <div class="form-row-2">
          <div class="form-group"><label class="form-label" for="mCo">Manufacturer <span class="req">*</span></label><input class="form-control" id="mCo" type="text" name="company" value="<?= e($edit['company'] ?? post('company')) ?>" required></div>
          <div class="form-group"><label class="form-label" for="catSelect">Category</label>
            <select class="form-control" name="category" id="catSelect" onchange="toggleOtherCat()">
              <option value="">None</option>
              <?php foreach ($cats as $c): ?><option value="<?= e($c) ?>" <?= ($edit['category'] ?? post('category')) === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
              <option value="Other">--- Other (Custom) ---</option>
            </select>
            <div id="otherCatWrap" style="display:none;margin-top:6px">
              <input class="form-control" type="text" name="category_other" id="catOther" placeholder="Enter custom category..." value="<?= e(post('category_other')) ?>">
            </div>
          </div>
        </div>
        <div class="form-row-2">
          <div class="form-group"><label class="form-label" for="mHsn">HSN Code</label><input class="form-control" id="mHsn" type="text" name="hsn" value="<?= e($edit['hsn_code'] ?? post('hsn')) ?>" placeholder="30049099"></div>
          <div class="form-group"><label class="form-label" for="mGst">GST Rate</label>
            <select class="form-control" id="mGst" name="gst_pct">
              <?php foreach ([0, 5, 12, 18, 28] as $g): ?><option value="<?= $g ?>" <?= (float)($edit['gst_percent'] ?? post('gst_pct', '12')) == (float)$g ? 'selected' : '' ?>><?= $g ?>%</option><?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="med-sec-hdr">3. Inventory Identification</div>
        <div class="form-row-3">
          <div class="form-group"><label class="form-label" for="mBar">Barcode</label><input class="form-control" id="mBar" type="text" name="barcode" value="<?= e($edit['barcode'] ?? post('barcode')) ?>" placeholder="Scan or enter barcode"></div>
          <div class="form-group"><label class="form-label" for="mSku">SKU</label><input class="form-control" id="mSku" type="text" name="sku" value="<?= e($edit['sku'] ?? post('sku')) ?>" placeholder="e.g. PCM-500-TAB"></div>
          <div class="form-group"><label class="form-label" for="mMin">Minimum Stock Level</label><input class="form-control" id="mMin" type="number" min="0" name="min_stock" value="<?= (int)($edit['min_stock'] ?? post('min_stock', 10)) ?>"></div>
        </div>
        <div class="form-row-2">
          <div class="form-group"><label class="form-label" for="mRack">Rack / Storage Location</label><input class="form-control" id="mRack" type="text" name="rack" value="<?= e($edit['rack_location'] ?? post('rack')) ?>" placeholder="A-12"></div>
          <div class="form-group"><label class="form-label" for="mStat">Status</label>
            <select class="form-control" id="mStat" name="status">
              <option value="active" <?= ($edit['status'] ?? post('status', 'active')) === 'active' ? 'selected' : '' ?>>Active (Available in POS)</option>
              <option value="inactive" <?= ($edit['status'] ?? post('status', 'active')) === 'inactive' ? 'selected' : '' ?>>Inactive (Archived)</option>
            </select>
          </div>
        </div>

        <div class="med-sec-hdr">4. Additional Information</div>
        <div class="form-row-2">
          <div class="form-group"><label class="form-label" for="mDesc">Description</label><textarea class="form-control" id="mDesc" name="description" rows="2"><?= e($edit['description'] ?? post('description')) ?></textarea></div>
          <div class="form-group"><label class="form-label" for="mNotes">Internal Notes</label><textarea class="form-control" id="mNotes" name="notes" rows="2"><?= e($edit['notes'] ?? post('notes')) ?></textarea></div>
        </div>
      </div>
      <div class="modal-foot med-modal-foot">
        <button type="button" class="btn btn-ghost" onclick="closeModal('mModal')">Cancel</button>
        <button type="submit" class="btn btn-primary"><?= $edit ? 'Save Changes' : 'Add Medicine' ?></button>
      </div>
    </form>
  </div>
</div>

<?php if ($edit || !empty($errors)): ?><script>document.addEventListener('DOMContentLoaded',function(){openModal('mModal');});</script><?php endif; ?>
<?php if (!empty($importPreview) || (isset($_POST['action']) && $_POST['action'] === 'import_preview')): ?><script>document.addEventListener('DOMContentLoaded',function(){toggleImport(true);});</script><?php endif; ?>

<script>
function toggleExportMenu() {
  var m = document.getElementById('exportMenu');
  var b = document.getElementById('exportBtn');
  var show = m.style.display === 'none';
  m.style.display = show ? 'block' : 'none';
  if (b) b.setAttribute('aria-expanded', show ? 'true' : 'false');
}
document.addEventListener('click', function (e) {
  var w = document.getElementById('exportWrap');
  if (w && !w.contains(e.target)) {
    document.getElementById('exportMenu').style.display = 'none';
    var b = document.getElementById('exportBtn');
    if (b) b.setAttribute('aria-expanded', 'false');
  }
});
function toggleImport(forceOpen) {
  var p = document.getElementById('importPanel');
  if (!p) return;
  p.style.display = (forceOpen === true || p.style.display === 'none') ? 'block' : 'none';
}
function toggleOtherCat() {
  var sel = document.getElementById('catSelect');
  var wrap = document.getElementById('otherCatWrap');
  var inp = document.getElementById('catOther');
  if (!sel || !wrap) return;
  if (sel.value === 'Other') { wrap.style.display = 'block'; if (inp) inp.focus(); }
  else { wrap.style.display = 'none'; if (inp) inp.value = ''; }
}
document.addEventListener('DOMContentLoaded', function () {
  toggleOtherCat();
  var _origCloseMed = window.closeModal;
  window.closeModal = function (id) {
    if (id === 'mModal') {
      var url = new URL(window.location.href);
      url.searchParams.delete('action');
      url.searchParams.delete('id');
      window.history.replaceState({}, '', url.toString());
      var form = document.querySelector('#mModal form');
      if (form) {
        form.querySelectorAll('input[type=text],input[type=number],textarea').forEach(function (el) { el.value = el.name === 'min_stock' ? '10' : ''; });
        form.querySelectorAll('select').forEach(function (el) { el.selectedIndex = 0; });
        var actInput = form.querySelector('input[name="action"]');
        if (actInput) actInput.value = 'add';
        var idInput = form.querySelector('input[name="id"]');
        if (idInput) idInput.remove();
        var title = document.getElementById('medModalTitle');
        if (title) title.textContent = 'Add Medicine';
        var submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.textContent = 'Add Medicine';
      }
      toggleOtherCat();
    }
    if (typeof _origCloseMed === 'function') _origCloseMed(id);
  };

  // ── Live AJAX Search, Auto-Filtering & Pagination (300ms Debounce + AbortController) ──
  var searchInput   = document.getElementById('lsearch');
  var clearSearchBtn= document.getElementById('medClearSearch');
  var clearAllBtn   = document.getElementById('medClearAllBtn');
  var emptyClearBtn = document.getElementById('medEmptyClearBtn');
  var catSel        = document.getElementById('medFilterCat');
  var statusSel     = document.getElementById('medFilterStatus');
  var perPageSel    = document.getElementById('medPerPage');
  var spinner       = document.getElementById('medSearchSpinner');
  var liveRegion    = document.getElementById('medLiveStatus');
  var errBanner     = document.getElementById('medAjaxError');
  var errText       = document.getElementById('medAjaxErrorText');
  var tblWrap       = document.getElementById('medTableWrap');
  var tblSection    = document.getElementById('medTableSection');
  var emptyState    = document.getElementById('medEmptyState');
  var tbody         = document.getElementById('medTbody');
  var pagerControls = document.getElementById('medPagerControls');
  var summaryText   = document.getElementById('medSummaryText');
  var headerCount   = document.getElementById('medHeaderCount');

  var debounceTimer = null;
  var activeAbort   = null;
  var reqSeq        = 0;
  var lastKey       = '';

  function currentFilterState(pageOverride) {
    var qVal = (searchInput ? searchInput.value : '').replace(/\s+/g, ' ').trim();
    var cVal = catSel ? catSel.value : '';
    var sVal = statusSel ? statusSel.value : '';
    var ppVal= perPageSel ? parseInt(perPageSel.value || '25', 10) : 25;
    var pgVal= pageOverride || 1;
    return { q: qVal, fcat: cVal, fstatus: sVal, per_page: ppVal, page: pgVal };
  }

  function updateClearButtons(st) {
    if (clearSearchBtn) clearSearchBtn.classList.toggle('visible', (searchInput ? searchInput.value.length > 0 : false));
    if (clearAllBtn) clearAllBtn.style.display = (st.q !== '' || st.fcat !== '' || st.fstatus !== '') ? '' : 'none';
  }

  function setLoadingState(on) {
    if (spinner) spinner.style.display = on ? 'inline-flex' : 'none';
    if (tblWrap) tblWrap.classList.toggle('med-tbl-loading', on);
  }

  function fetchMedicines(st, pushHistory) {
    var key = JSON.stringify(st);
    if (key === lastKey && !pushHistory) return;
    lastKey = key;

    if (activeAbort && typeof activeAbort.abort === 'function') {
      activeAbort.abort();
    }
    activeAbort = typeof AbortController !== 'undefined' ? new AbortController() : null;
    var mySeq = ++reqSeq;

    setLoadingState(true);
    if (errBanner) errBanner.style.display = 'none';

    var isTrashView = <?= $isTrash ? 'true' : 'false' ?>;
    var qs = new URLSearchParams({
      p: 'medicines',
      q: st.q,
      fcat: st.fcat,
      fstatus: st.fstatus,
      per_page: String(st.per_page),
      page: String(st.page),
      ajax: '1'
    });
    if (isTrashView) qs.set('view', 'trash');

    var fetchOpts = { headers: { 'X-Requested-With': 'XMLHttpRequest' } };
    if (activeAbort) fetchOpts.signal = activeAbort.signal;

    fetch('index.php?' + qs.toString(), fetchOpts)
      .then(function (r) {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
      })
      .then(function (res) {
        if (mySeq !== reqSeq) return; // Ignore outdated response
        setLoadingState(false);

        if (!res || !res.ok) {
          throw new Error((res && res.error) ? res.error : 'Invalid server response');
        }

        // Sync URL without reload
        var urlQs = new URLSearchParams({ p: 'medicines' });
        if (res.view === 'trash') urlQs.set('view', 'trash');
        if (res.q) urlQs.set('q', res.q);
        if (res.fcat) urlQs.set('fcat', res.fcat);
        if (res.fstatus) urlQs.set('fstatus', res.fstatus);
        if (res.per_page !== 25) urlQs.set('per_page', String(res.per_page));
        if (res.page > 1) urlQs.set('page', String(res.page));
        var nextUrl = 'index.php?' + urlQs.toString();
        if (pushHistory) window.history.pushState(st, '', nextUrl);
        else window.history.replaceState(st, '', nextUrl);

        // Sync Export links
        var csvLnk = document.getElementById('medExportCsvLink');
        var xlsxLnk = document.getElementById('medExportXlsxLink');
        if (csvLnk) csvLnk.href = 'index.php?p=medicines&action=export_csv' + (res.export_qs || '');
        if (xlsxLnk) xlsxLnk.href = 'index.php?p=medicines&action=export_xlsx' + (res.export_qs || '');

        if (headerCount) headerCount.textContent = Number(res.total).toLocaleString() + ' result(s)';

        if (res.empty) {
          if (tblSection) tblSection.style.display = 'none';
          if (emptyState) emptyState.style.display = '';
          if (tbody) tbody.innerHTML = '';
          if (pagerControls) pagerControls.innerHTML = '';
        } else {
          if (emptyState) emptyState.style.display = 'none';
          if (tblSection) tblSection.style.display = '';
          if (tbody) tbody.innerHTML = res.tbody_html;
          if (pagerControls) pagerControls.innerHTML = res.pager_html || '';
          if (summaryText) {
            summaryText.innerHTML = 'Showing <strong>' + Number(res.start_rec).toLocaleString() + '&ndash;' + Number(res.end_rec).toLocaleString() + '</strong> of <strong>' + Number(res.total).toLocaleString() + '</strong> medicines';
          }
        }
        if (liveRegion) liveRegion.textContent = res.total + ' medicines found.';
        if (window.medSyncCheckboxes) window.medSyncCheckboxes();
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') return;
        if (mySeq !== reqSeq) return;
        setLoadingState(false);
        if (errBanner && errText) {
          errText.textContent = 'Search request failed. Please check your connection and try again.';
          errBanner.style.display = '';
        }
      });
  }

  if (searchInput) {
    lastKey = JSON.stringify(currentFilterState(<?= (int)$pag['current'] ?>));
    searchInput.addEventListener('input', function () {
      var st = currentFilterState(1);
      updateClearButtons(st);
      if (debounceTimer) clearTimeout(debounceTimer);
      debounceTimer = setTimeout(function () {
        fetchMedicines(st, true);
      }, 300);
    });
  }

  [catSel, statusSel, perPageSel].forEach(function (el) {
    if (!el) return;
    el.addEventListener('change', function () {
      var st = currentFilterState(1);
      updateClearButtons(st);
      fetchMedicines(st, true);
    });
  });

  function clearOnlySearch() {
    if (searchInput) searchInput.value = '';
    var st = currentFilterState(1);
    updateClearButtons(st);
    fetchMedicines(st, true);
    if (searchInput) searchInput.focus();
  }

  function clearAllFilters() {
    if (searchInput) searchInput.value = '';
    if (catSel) catSel.value = '';
    if (statusSel) statusSel.value = '';
    var st = currentFilterState(1);
    updateClearButtons(st);
    fetchMedicines(st, true);
  }

  if (clearSearchBtn) clearSearchBtn.addEventListener('click', clearOnlySearch);
  if (emptyClearBtn)  emptyClearBtn.addEventListener('click', clearAllFilters);
  if (clearAllBtn)    clearAllBtn.addEventListener('click', clearAllFilters);

  if (pagerControls) {
    pagerControls.addEventListener('click', function (e) {
      var a = e.target.closest('a');
      if (!a) return;
      e.preventDefault();
      var u = new URL(a.href, window.location.href);
      var targetPg = parseInt(u.searchParams.get('page') || '1', 10);
      var st = currentFilterState(targetPg);
      fetchMedicines(st, true);
    });
  }

  window.addEventListener('popstate', function (e) {
    var u = new URL(window.location.href);
    if (searchInput) searchInput.value = u.searchParams.get('q') || u.searchParams.get('search') || '';
    if (catSel) catSel.value = u.searchParams.get('fcat') || u.searchParams.get('category') || '';
    if (statusSel) statusSel.value = u.searchParams.get('fstatus') || u.searchParams.get('status') || '';
    if (perPageSel) perPageSel.value = u.searchParams.get('per_page') || '25';
    var pg = parseInt(u.searchParams.get('page') || '1', 10);
    var st = currentFilterState(pg);
    updateClearButtons(st);
    fetchMedicines(st, false);
  });
});

/* ── Bulk Selection & Professional Confirmation Modal ── */
(function () {
  var selectedIds = new Set();
  var selectAllEl = document.getElementById('medSelectAll');
  var bulkBar     = document.getElementById('medBulkBar');
  var selCounter  = document.getElementById('medSelCounter');
  var clearSelBtn = document.getElementById('medClearSelBtn');
  var tbody       = document.getElementById('medTbody');

  var bulkBtns = [
    document.getElementById('medBulkDeleteBtn'),
    document.getElementById('medBulkRestoreBtn'),
    document.getElementById('medBulkForceDelBtn')
  ].filter(Boolean);

  function updateBulkUI() {
    var count = selectedIds.size;
    if (selCounter) {
      selCounter.textContent = count + (count === 1 ? ' medicine selected' : ' medicines selected');
    }
    if (bulkBar) {
      bulkBar.style.display = count > 0 ? '' : 'none';
    }
    bulkBtns.forEach(function (b) { b.disabled = count === 0; });

    if (selectAllEl && tbody) {
      var rowChks = tbody.querySelectorAll('.med-row-chk');
      var checkedOnPage = 0;
      rowChks.forEach(function (c) {
        c.checked = selectedIds.has(String(c.value));
        if (c.checked) checkedOnPage++;
      });
      selectAllEl.checked = rowChks.length > 0 && checkedOnPage === rowChks.length;
      selectAllEl.indeterminate = checkedOnPage > 0 && checkedOnPage < rowChks.length;
    }
  }

  window.medSyncCheckboxes = updateBulkUI;

  if (tbody) {
    tbody.addEventListener('change', function (e) {
      if (!e.target.classList.contains('med-row-chk')) return;
      var val = String(e.target.value);
      if (e.target.checked) selectedIds.add(val);
      else selectedIds.delete(val);
      updateBulkUI();
    });
  }

  if (selectAllEl && tbody) {
    selectAllEl.addEventListener('change', function () {
      var checked = selectAllEl.checked;
      tbody.querySelectorAll('.med-row-chk').forEach(function (c) {
        var val = String(c.value);
        c.checked = checked;
        if (checked) selectedIds.add(val);
        else selectedIds.delete(val);
      });
      updateBulkUI();
    });
  }

  if (clearSelBtn) {
    clearSelBtn.addEventListener('click', function () {
      selectedIds.clear();
      updateBulkUI();
    });
  }

  function openConfirm(opts) {
    var modal = document.getElementById('medConfirmModal');
    var titleEl = document.getElementById('medConfirmTitle');
    var msgEl   = document.getElementById('medConfirmMsg');
    var warnEl  = document.getElementById('medConfirmWarn');
    var okBtn   = document.getElementById('medConfirmOkBtn');
    var form    = document.getElementById('medActionForm');
    var actInp  = document.getElementById('medActionName');
    var idInp   = document.getElementById('medActionId');
    var idsWrap = document.getElementById('medActionIdsWrap');
    if (!modal || !form) return;

    titleEl.textContent = opts.title;
    msgEl.textContent   = opts.message;
    if (warnEl) {
      if (opts.warning) {
        warnEl.textContent = opts.warning;
        warnEl.style.display = '';
      } else {
        warnEl.style.display = 'none';
      }
    }
    okBtn.textContent = opts.btnLabel;
    okBtn.className   = 'btn ' + (opts.btnClass || 'btn-danger');

    var idsCsvInp = document.getElementById('medActionIdsCsv');
    actInp.value = opts.action;
    idInp.value  = opts.id || '';
    idsWrap.innerHTML = '';
    if (idsCsvInp) idsCsvInp.value = (opts.ids && opts.ids.length) ? opts.ids.join(',') : '';
    if (opts.ids && opts.ids.length) {
      opts.ids.forEach(function (idVal) {
        var h = document.createElement('input');
        h.type = 'hidden';
        h.name = 'ids[]';
        h.value = idVal;
        idsWrap.appendChild(h);
      });
    }
    modal.classList.add('open');
  }

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.js-med-action');
    if (!btn) return;
    e.preventDefault();
    var act  = btn.getAttribute('data-med-action');
    var id   = parseInt(btn.getAttribute('data-med-id') || '0', 10);
    var name = btn.getAttribute('data-med-name') || 'Medicine';
    if (act && id > 0) {
      window.medConfirmSingle(act, id, name);
    }
  });

  bulkBtns.forEach(function (b) {
    b.addEventListener('click', function (e) {
      e.preventDefault();
      var bAct = b.getAttribute('data-med-bulk');
      if (bAct) window.medConfirmBulk(bAct);
    });
  });

  if (tbody) {
    tbody.querySelectorAll('.med-row-chk:checked').forEach(function (c) {
      selectedIds.add(String(c.value));
    });
    updateBulkUI();
  }

  window.medConfirmSingle = function (action, id, name) {
    if (action === 'delete') {
      openConfirm({
        action: 'delete',
        id: id,
        title: 'Move Medicine to Trash',
        message: 'Move "' + name + '" to Trash? It will be removed from the active list and can be restored anytime.',
        warning: 'All historical sales, batches, purchase orders, and stock ledgers are preserved.',
        btnLabel: 'Move to Trash',
        btnClass: 'btn-danger'
      });
    } else if (action === 'restore') {
      openConfirm({
        action: 'restore',
        id: id,
        title: 'Restore Medicine',
        message: 'Restore "' + name + '" back to the active Medicine Master List?',
        btnLabel: 'Restore',
        btnClass: 'btn-primary'
      });
    } else if (action === 'force_delete') {
      openConfirm({
        action: 'force_delete',
        id: id,
        title: 'Permanently Delete Medicine',
        message: 'Permanently delete "' + name + '" from the database?',
        warning: 'Warning: Permanent deletion cannot be undone. If this medicine has batches, sales, purchase orders, or stock adjustments, deletion will be blocked.',
        btnLabel: 'Permanently Delete',
        btnClass: 'btn-danger'
      });
    }
  };

  window.medConfirmBulk = function (action) {
    if (tbody) {
      tbody.querySelectorAll('.med-row-chk:checked').forEach(function (c) {
        selectedIds.add(String(c.value));
      });
    }
    var ids = Array.from(selectedIds);
    if (!ids.length) return;
    var n = ids.length;
    if (action === 'bulk_delete') {
      openConfirm({
        action: 'bulk_delete',
        ids: ids,
        title: 'Bulk Move to Trash',
        message: 'Move ' + n + ' selected medicine(s) to Trash? You can restore them later from Trash.',
        warning: 'Historical sales, batches, purchase orders, and financial reports are preserved.',
        btnLabel: 'Move ' + n + ' to Trash',
        btnClass: 'btn-danger'
      });
    } else if (action === 'bulk_restore') {
      openConfirm({
        action: 'bulk_restore',
        ids: ids,
        title: 'Bulk Restore Medicines',
        message: 'Restore ' + n + ' selected medicine(s) to the active Medicine Master List?',
        btnLabel: 'Restore ' + n + ' Medicine(s)',
        btnClass: 'btn-primary'
      });
    } else if (action === 'bulk_force_delete') {
      openConfirm({
        action: 'bulk_force_delete',
        ids: ids,
        title: 'Bulk Permanently Delete',
        message: 'Permanently delete ' + n + ' selected medicine(s) from the database?',
        warning: 'Warning: Permanent deletion cannot be undone. Any medicine linked to batches, sales, purchase orders, or stock adjustments will be skipped safely.',
        btnLabel: 'Permanently Delete (' + n + ')',
        btnClass: 'btn-danger'
      });
    }
  };
})();
</script>

<!-- ── Professional Confirmation Modal & Hidden Action Form ── -->
<div class="modal-overlay" id="medConfirmModal" role="dialog" aria-modal="true" aria-labelledby="medConfirmTitle">
  <div class="modal">
    <div class="modal-hdr">
      <span class="modal-title" id="medConfirmTitle">Confirm Action</span>
      <button type="button" class="modal-x" aria-label="Close modal" onclick="closeModal('medConfirmModal')">&#x2715;</button>
    </div>
    <form method="POST" action="index.php?p=medicines<?= $isTrash ? '&amp;view=trash' : '' ?>" id="medActionForm">
      <?= csrfField() ?>
      <input type="hidden" name="action" id="medActionName" value="">
      <input type="hidden" name="id" id="medActionId" value="">
      <input type="hidden" name="ids_csv" id="medActionIdsCsv" value="">
      <div id="medActionIdsWrap"></div>
      <div class="modal-body">
        <p id="medConfirmMsg" class="mb-2" style="margin:0 0 10px;line-height:1.55"></p>
        <div id="medConfirmWarn" style="display:none;margin:0;padding:10px 12px;border-radius:8px;background:#fffbeb;border:1px solid #fde68a;color:#92400e;font-size:.82rem;line-height:1.45"></div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-ghost" onclick="closeModal('medConfirmModal')">Cancel</button>
        <button type="submit" class="btn btn-danger" id="medConfirmOkBtn">Confirm</button>
      </div>
    </form>
  </div>
</div>
<?php adminFooter(); ?>
