<?php
/**
 * Author : Arthit P 2025; KETL Test Engineering
 * PCA Report — queries SQL205\PSQL205 / KETL_Tester / Philips_SRC_PCA_Test
 * Features: Search/filter, stats, yield analysis, daily chart, CSV export
 *           TSV Viewer Modal — parses #PROP #UNIT #TESTDATA #STATUS sections
 *
 * v2 changelog:
 *   + Software Name   — parsed from TestPlan col[2] in #PROP section
 *   + Software Version — parsed from TestPlan col[3] in #PROP section
 *   + Cycle Time (s)  — parsed from #STOP TestTime= value
 *   + Test Mode       — parsed from TestMode col[2] in #PROP section
 *   Column order: …Station | SW Name | SW Version | … | Defect Type | Cycle Time | Filename | Meas. Data | Test Mode
 */

ob_start();

// ======================================================================
// STEP 2: Read GET params
// ======================================================================
$serialPattern = isset($_GET['serial_pattern']) ? trim($_GET['serial_pattern']) : '';
$pnPattern     = isset($_GET['pn_pattern'])     ? trim($_GET['pn_pattern'])     : '';
$defect_type   = isset($_GET['defect_type'])    ? trim($_GET['defect_type'])    : '';
$startDate     = isset($_GET['start_date'])     ? trim($_GET['start_date'])     : '';
$endDate       = isset($_GET['end_date'])       ? trim($_GET['end_date'])       : '';
$startTime     = isset($_GET['start_time'])     ? trim($_GET['start_time'])     : '08:00';
$endTime       = isset($_GET['end_time'])       ? trim($_GET['end_time'])       : '20:00';
$statusFilter  = isset($_GET['status_filter'])  ? trim($_GET['status_filter'])  : '';
$testerFilter  = isset($_GET['tester_filter'])  ? trim($_GET['tester_filter'])  : '';

// ======================================================================
// DB Config
// ======================================================================
$serverName = 'SQL205\PSQL205';
$connectionInfo = [
    'Database'             => 'KETL_Tester',
    'UID'                  => 'TesterFullAccess',
    'PWD'                  => 'Tester2Full!',
    'CharacterSet'         => 'UTF-8',
    'ReturnDatesAsStrings' => true,
    'LoginTimeout'         => 60,
    'ConnectionPooling'    => true,
];
// QueryTimeout ตั้งผ่าน sqlsrv_configure() — ห้ามส่งเป็น arg ที่ 3 ของ sqlsrv_query()
// เพราะ arg ที่ 3 คือ params[] สำหรับ prepared statement เท่านั้น
sqlsrv_configure('QueryTimeout', 300);

// ======================================================================
// QUERY BUILDER
// ======================================================================
function buildPcaQuery(
    $serialPattern, $pnPattern, $defect_type,
    $startDate, $endDate, $statusFilter,
    $testerFilter, $startTime, $endTime,
    $isLoggedIn
) {
    $topLimit = $isLoggedIn ? '' : 'TOP (500)';
    $conditions = [];

    if (!empty($startDate)) {
        $sd = str_replace("'", "''", $startDate);
        $st = str_replace("'", "''", $startTime);
        $conditions[] = "dtime_stamp >= '$sd $st:00'";
    }
    if (!empty($endDate)) {
        $ed = str_replace("'", "''", $endDate);
        $et = str_replace("'", "''", $endTime);
        $conditions[] = "dtime_stamp <= '$ed $et:59'";
    }
    if (!empty($serialPattern)) {
        $s = str_replace("'", "''", $serialPattern);
        $conditions[] = "Serial LIKE '%$s%'";
    }
    if (!empty($pnPattern)) {
        $p = str_replace("'", "''", $pnPattern);
        $conditions[] = "Model LIKE '$p'";
    }
    if (!empty($defect_type)) {
        $d = str_replace("'", "''", $defect_type);
        $conditions[] = "defect_type LIKE '%$d%'";
    }
    if (!empty($statusFilter)) {
        $sf = str_replace("'", "''", $statusFilter);
        $conditions[] = "result = '$sf'";
    }
    if (!empty($testerFilter)) {
        $tf = str_replace("'", "''", $testerFilter);
        $conditions[] = "Station LIKE '$tf%'";
    }

    $where = empty($conditions) ? '1=1' : implode("\n        AND ", $conditions);

    return "SELECT $topLimit
        id,
        Serial,
        Model,
        Station,
        [data],
        result,
        defect_type,
        dtime_stamp,
        filename
    FROM [KETL_Tester].[dbo].[Philips_SRC_PCA_Test]
    WHERE $where
    ORDER BY dtime_stamp ASC";
}

// ======================================================================
// TSV Simple parser (for CSV export helper)
// ======================================================================
function parseTsvSimple($tsvString) {
    if (empty(trim($tsvString))) return [];
    $tsvString = str_replace(["\r\n", "\r"], "\n", $tsvString);
    $lines = explode("\n", trim($tsvString));
    if (count($lines) < 1) return [];
    $headers = array_map('trim', explode("\t", $lines[0]));
    $rows = [];
    for ($i = 1; $i < count($lines); $i++) {
        $line = trim($lines[$i]);
        if ($line === '') continue;
        $cols = explode("\t", $line);
        $row  = [];
        foreach ($headers as $j => $h) {
            $row[$h] = isset($cols[$j]) ? trim($cols[$j]) : '';
        }
        $rows[] = $row;
    }
    return $rows;
}

// ======================================================================
// ★ NEW: extractTsvMeta — parse SW Name, SW Version, Test Mode, Cycle Time
//         from the raw TSV string stored in the [data] DB field
// ======================================================================
function extractTsvMeta($raw) {
    $meta = [
        'sw_name'    => '',
        'sw_version' => '',
        'test_mode'  => '',
        'cycle_time' => '',
    ];
    if (empty($raw)) return $meta;

    // Normalise line endings and strip null bytes
    $raw   = str_replace(["\r\n", "\r", "\x00"], ["\n", "\n", ""], $raw);
    $lines = explode("\n", $raw);

    foreach ($lines as $line) {
        $line = rtrim($line);
        if ($line === '') continue;
        $cols = explode("\t", $line);

        // ── #PROP section ───────────────────────────────────────────
        // TestPlan  str  Pinnacle.tp  V09.00.00V3
        if (isset($cols[0]) && trim($cols[0]) === 'TestPlan') {
            $meta['sw_name']    = isset($cols[2]) ? trim($cols[2]) : '';
            $meta['sw_version'] = isset($cols[3]) ? trim($cols[3]) : '';
        }

        // TestMode  str  Debug
        if (isset($cols[0]) && trim($cols[0]) === 'TestMode') {
            // cols[1] = "str", cols[2] = actual value
            if (isset($cols[2]) && trim($cols[2]) !== '') {
                $meta['test_mode'] = trim($cols[2]);
            }
        }

        // ── #STOP line ──────────────────────────────────────────────
        // #STOP  TestTime=93.436
        if (isset($cols[0]) && strpos(trim($cols[0]), '#STOP') === 0) {
            foreach ($cols as $c) {
                if (strpos(trim($c), 'TestTime=') === 0) {
                    $meta['cycle_time'] = trim(substr(trim($c), strlen('TestTime=')));
                    break;
                }
            }
        }
    }

    return $meta;
}

// ======================================================================
// CSV Export
// ======================================================================
function outputPcaCsv($results, $metaMap = [], $filename = 'pca_report.csv') {
    if (empty($results)) {
        ob_end_clean();
        header('Content-Type: text/plain; charset=utf-8');
        echo 'No data to export.';
        exit;
    }
    ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    fputs($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

    // ★ Updated headers — added SW Name, SW Version, Cycle Time, Test Mode
    $baseHeaders = [
        'No.', 'Serial', 'Model', 'Station',
        'Software Name', 'Software Version',
        'Result', 'Defect Type',
        'Cycle Time (s)',
        'Filename', 'Date Time',
        'Test Mode',
    ];
    fputcsv($out, $baseHeaders);

    $rowNum = 1;
    foreach ($results as $row) {
        $id   = $row['id'] ?? '';
        $meta = isset($metaMap[$id]) ? $metaMap[$id]
              : ['sw_name'=>'','sw_version'=>'','test_mode'=>'','cycle_time'=>''];

        fputcsv($out, [
            $rowNum++,
            $row['Serial']      ?? '',
            $row['Model']       ?? '',
            $row['Station']     ?? '',
            $meta['sw_name'],
            $meta['sw_version'],
            $row['result']      ?? '',
            $row['defect_type'] ?? '',
            $meta['cycle_time'],
            $row['filename']    ?? '',
            $row['dtime_stamp'] ?? '',
            $meta['test_mode'],
        ]);
    }
    fclose($out);
    exit;
}

// ======================================================================
// STEP 3: Export handler
// ======================================================================
$hasSearchParams = !empty($serialPattern) || !empty($pnPattern) || !empty($defect_type)
                || !empty($startDate)     || !empty($endDate)
                || !empty($statusFilter)  || !empty($testerFilter);

if (isset($_GET['export']) && $hasSearchParams) {
    session_start();
    $isLoggedIn = isset($_SESSION['pca_access']) && $_SESSION['pca_access'] === true;
    if (!$isLoggedIn && isset($_COOKIE['pca_access']) && $_COOKIE['pca_access'] === 'pca_tech_token') {
        $isLoggedIn = true;
    }

    $conn = sqlsrv_connect($serverName, $connectionInfo);
    if ($conn === false) {
        ob_end_clean();
        die('PCA DB Connection failed: ' . print_r(sqlsrv_errors(), true));
    }

    // sqlsrv_query() 3rd arg is params[] for prepared statements, NOT options.
    // Set query timeout via sqlsrv_configure() instead.
    sqlsrv_configure('QueryTimeout', 300);

    $sql  = buildPcaQuery($serialPattern, $pnPattern, $defect_type, $startDate, $endDate,
                          $statusFilter, $testerFilter, $startTime, $endTime, $isLoggedIn);
    $stmt = sqlsrv_query($conn, $sql);

    if ($stmt !== false) {
        $exportResults = [];
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $exportResults[] = $row;
        }
        sqlsrv_free_stmt($stmt);
        sqlsrv_close($conn);

        // ★ Build meta map for export rows
        $exportMetaMap = [];
        foreach ($exportResults as $r) {
            $eid = $r['id'] ?? '';
            if ($eid !== '') {
                $exportMetaMap[$eid] = extractTsvMeta($r['data'] ?? '');
            }
        }

        outputPcaCsv($exportResults, $exportMetaMap, 'pca_report_' . date('Y-m-d_H-i-s') . '.csv');
    } else {
        ob_end_clean();
        die('PCA Query failed: ' . print_r(sqlsrv_errors(), true));
    }
}

// ======================================================================
// STEP 4: Session & login
// ======================================================================
session_start();
ini_set('max_execution_time', 600);

$isLoggedIn = isset($_SESSION['pca_access']) && $_SESSION['pca_access'] === true;

if (isset($_POST['pca_login'])) {
    $pw = $_POST['password'] ?? '';
    if ($pw === 'tech access') {
        $_SESSION['pca_access'] = true;
        $isLoggedIn = true;
        if (isset($_POST['remember'])) {
            setcookie('pca_access', 'pca_tech_token', time() + (30 * 24 * 60 * 60), '/');
        }
        header('Location: ' . $_SERVER['REQUEST_URI']);
        exit;
    } else {
        $loginError = 'Invalid password!';
    }
}

if (isset($_GET['logout'])) {
    session_destroy();
    setcookie('pca_access', '', time() - 3600, '/');
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

if (!$isLoggedIn && isset($_COOKIE['pca_access']) && $_COOKIE['pca_access'] === 'pca_tech_token') {
    $_SESSION['pca_access'] = true;
    $isLoggedIn = true;
}

$showResults = $hasSearchParams;

// ======================================================================
// STEP 5: Main query
// ======================================================================
$results = [];

if ($showResults) {
    $conn = sqlsrv_connect($serverName, $connectionInfo);
    if ($conn === false) {
        die('PCA DB Connection failed: ' . print_r(sqlsrv_errors(), true));
    }
    try {
        $sql  = buildPcaQuery($serialPattern, $pnPattern, $defect_type, $startDate, $endDate,
                              $statusFilter, $testerFilter, $startTime, $endTime, $isLoggedIn);
        $stmt = sqlsrv_query($conn, $sql);
        if ($stmt === false) die('PCA Query failed: ' . print_r(sqlsrv_errors(), true));
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $results[] = $row;
        }
        sqlsrv_free_stmt($stmt);
    } catch (Exception $e) {
        echo 'Error: ' . $e->getMessage();
    }
    sqlsrv_close($conn);
}

// ======================================================================
// ★ Build TSV metadata map (server-side, one pass over $results)
//    Key = row id, Value = ['sw_name', 'sw_version', 'test_mode', 'cycle_time']
// ======================================================================
$tsvMetaMap = [];
foreach ($results as $row) {
    $id  = $row['id'] ?? '';
    $raw = $row['data'] ?? '';
    if ($id !== '') {
        $tsvMetaMap[$id] = extractTsvMeta($raw);
    }
}

// ======================================================================
// Helper: build URL param string
// ======================================================================
function buildPcaParamString($extra = []) {
    global $serialPattern, $pnPattern, $defect_type, $startDate, $endDate,
           $startTime, $endTime, $statusFilter, $testerFilter;
    $base = [
        'serial_pattern' => $serialPattern,
        'pn_pattern'     => $pnPattern,
        'defect_type'    => $defect_type,
        'start_date'     => $startDate,
        'end_date'       => $endDate,
        'start_time'     => $startTime,
        'end_time'       => $endTime,
        'status_filter'  => $statusFilter,
        'tester_filter'  => $testerFilter,
    ];
    $merged = array_merge($base, $extra);
    return '?' . http_build_query(array_filter($merged, fn($v) => $v !== ''));
}

// ======================================================================
// Prepare TSV data as JSON for JS viewer (base64 encoded per row)
// ======================================================================
$tsvDataMap = [];
foreach ($results as $row) {
    $id  = $row['id'] ?? '';
    $raw = $row['data'] ?? '';
    if ($id !== '' && $raw !== '') {
        $tsvDataMap[$id] = base64_encode($raw);
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PCA Quality Report — KETL Test Engineering</title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/3.9.1/chart.min.js"></script>
    <style>
        * { box-sizing: border-box; }
        body { font-family: Arial, sans-serif; margin: 20px; background: #f5f5f5; }

        /* ---- Loading overlay ---- */
        .loading-overlay { display:none; position:fixed; top:0; left:0; width:100%; height:100%;
            background:rgba(0,0,0,.75); z-index:9999; justify-content:center; align-items:center;
            backdrop-filter:blur(3px); }
        .loading-overlay.active { display:flex; }
        .loading-content { background:#fff; padding:40px 50px; border-radius:20px;
            box-shadow:0 20px 60px rgba(0,0,0,.4); text-align:center; max-width:450px; width:90%; }
        .loading-spinner { width:70px; height:70px; margin:0 auto 25px;
            border:6px solid #f3f3f3; border-top:6px solid #28a745; border-right:6px solid #5cb85c;
            border-radius:50%; animation:spin .8s linear infinite; }
        @keyframes spin { to { transform:rotate(360deg); } }
        .loading-text { font-size:20px; color:#333; font-weight:bold; margin-bottom:15px; }
        .progress-bar-container { width:100%; height:10px; background:#e8e8e8; border-radius:10px; overflow:hidden; margin:15px 0; }
        .progress-bar { height:100%; background:linear-gradient(90deg,#28a745,#5cb85c,#28a745);
            background-size:200% 100%; border-radius:10px; animation:pgMove 1.5s ease-in-out infinite; }
        @keyframes pgMove { 0%{background-position:0%} 100%{background-position:200%} }
        .loading-dots span { animation:blink 1.4s infinite both; }
        .loading-dots span:nth-child(2) { animation-delay:.2s; }
        .loading-dots span:nth-child(3) { animation-delay:.4s; }
        @keyframes blink { 0%,80%,100%{opacity:.3} 40%{opacity:1} }

        /* ---- Layout ---- */
        .container { max-width:1600px; margin:0 auto; background:#fff; padding:20px;
            border-radius:8px; box-shadow:0 2px 10px rgba(0,0,0,.1); }
        .header-container { display:flex; justify-content:space-between; align-items:flex-start;
            margin-bottom:20px; flex-wrap:wrap; }
        .pca-badge { background:linear-gradient(135deg,#28a745,#1e7e34); color:#fff;
            padding:4px 14px; border-radius:20px; font-size:13px; font-weight:bold;
            margin-left:10px; vertical-align:middle; }
        .back-link { display:inline-block; padding:8px 16px; background:#6c757d; color:#fff;
            border-radius:4px; text-decoration:none; font-size:14px; margin-right:8px; }
        .back-link:hover { background:#545b62; }

        /* ---- Form ---- */
        .form-container { background:#f9f9f9; padding:20px; margin:20px 0;
            border-radius:5px; border:1px solid #ddd; }
        .form-row { display:flex; flex-wrap:wrap; gap:20px; align-items:end; margin-bottom:15px; }
        .form-group { display:flex; flex-direction:column; }
        .form-group label { margin-bottom:5px; font-weight:bold; color:#333; }
        .form-group input[type="text"]  { width:220px; }
        .form-group input[type="date"]  { width:150px; }
        .form-group input[type="time"]  { width:100px; }
        .form-group input, .form-group select {
            padding:8px; border:1px solid #ddd; border-radius:4px; font-size:14px; }
        .btn { padding:10px 20px; background:#28a745; color:#fff; border:none;
            border-radius:4px; cursor:pointer; font-size:14px; text-decoration:none;
            display:inline-block; }
        .btn:hover { background:#1e7e34; }
        .btn-secondary { background:#6c757d; }
        .btn-secondary:hover { background:#545b62; }
        .btn-blue { background:#007cba; }
        .btn-blue:hover { background:#005a8b; }

        /* ---- Stats ---- */
        .stats-container { display:flex; gap:20px; margin:20px 0; flex-wrap:wrap; }
        .stat-box { background:#f8f9fa; padding:15px; border-radius:5px;
            border-left:4px solid #28a745; flex:1; min-width:150px; }
        .stat-box h4 { margin:0 0 10px 0; color:#333; }
        .stat-number { font-size:24px; font-weight:bold; color:#28a745; }
        .pass { color:#28a745; font-weight:bold; }
        .fail { color:#dc3545; font-weight:bold; }

        /* ---- Table ---- */
        table { width:100%; border-collapse:collapse; margin:20px 0; font-size:13px; }
        th, td { border:1px solid #ddd; padding:7px 10px; text-align:left; vertical-align:middle; }
        th { background:#f0f0f0; font-weight:bold; position:sticky; top:0; white-space:nowrap; }
        tr:hover { background:#fafffe; }

        /* ★ New column styling */
        .col-sw-name    { color:#1a3a5c; font-size:12px; white-space:nowrap; }
        .col-sw-version { color:#6f42c1; font-weight:bold; font-size:12px; white-space:nowrap; font-family:'Courier New',monospace; }
        .col-cycle-time { color:#007cba; font-size:12px; white-space:nowrap; font-family:'Courier New',monospace; }

        /* Test Mode badge */
        .badge-debug      { display:inline-block; padding:3px 10px; border-radius:12px; font-size:11px;
                            font-weight:700; background:#fff3cd; color:#e67e22; border:1px solid #e67e22; }
        .badge-production { display:inline-block; padding:3px 10px; border-radius:12px; font-size:11px;
                            font-weight:700; background:#d4edda; color:#1e7e34; border:1px solid #28a745; }
        .badge-other      { display:inline-block; padding:3px 10px; border-radius:12px; font-size:11px;
                            font-weight:700; background:#e9ecef; color:#495057; border:1px solid #adb5bd; }

        /* ---- TSV Viewer button ---- */
        .btn-tsv-view {
            display: inline-flex; align-items: center; gap: 5px;
            padding: 5px 12px; font-size: 12px; font-weight: 600;
            background: linear-gradient(135deg, #0d6efd, #0a58ca);
            color: #fff; border: none; border-radius: 6px;
            cursor: pointer; text-decoration: none;
            transition: all .2s ease;
            box-shadow: 0 2px 6px rgba(13,110,253,.35);
            white-space: nowrap;
        }
        .btn-tsv-view:hover {
            background: linear-gradient(135deg, #0a58ca, #084298);
            box-shadow: 0 4px 12px rgba(13,110,253,.5);
            transform: translateY(-1px);
        }
        .btn-tsv-view .icon { font-size: 14px; }

        /* ====== TSV VIEWER MODAL ====== */
        #tsvViewerModal {
            display: none; position: fixed; z-index: 20000;
            inset: 0; background: rgba(0,0,0,.75);
            backdrop-filter: blur(4px);
            justify-content: center; align-items: center;
            padding: 20px;
        }
        #tsvViewerModal.active { display: flex; }

        .tsv-modal-box {
            background: #fff; border-radius: 12px; width: 100%;
            max-width: 1200px; max-height: 90vh;
            display: flex; flex-direction: column;
            box-shadow: 0 24px 64px rgba(0,0,0,.4);
            overflow: hidden;
        }

        /* Modal header */
        .tsv-modal-header {
            background: linear-gradient(135deg, #1a3a5c, #0d6efd);
            color: #fff; padding: 16px 22px;
            display: flex; justify-content: space-between; align-items: center;
            flex-shrink: 0;
        }
        .tsv-modal-header h2 { margin: 0; font-size: 16px; font-weight: 700; letter-spacing: .5px; }
        .tsv-modal-header .meta { font-size: 12px; opacity: .8; margin-top: 3px; }
        .tsv-modal-close {
            background: rgba(255,255,255,.2); border: none; color: #fff;
            width: 34px; height: 34px; border-radius: 50%; font-size: 18px;
            cursor: pointer; display: flex; align-items: center; justify-content: center;
            transition: background .2s;
        }
        .tsv-modal-close:hover { background: rgba(255,255,255,.4); }

        /* Tab bar */
        .tsv-tabs {
            display: flex; background: #f0f4f8; border-bottom: 2px solid #dee2e6;
            flex-shrink: 0; overflow-x: auto;
        }
        .tsv-tab {
            padding: 10px 20px; font-size: 13px; font-weight: 600; cursor: pointer;
            border: none; background: none; color: #6c757d; white-space: nowrap;
            border-bottom: 3px solid transparent; margin-bottom: -2px;
            transition: all .2s;
        }
        .tsv-tab:hover { color: #0d6efd; }
        .tsv-tab.active { color: #0d6efd; border-bottom-color: #0d6efd; background: #fff; }

        /* Modal body */
        .tsv-modal-body { overflow-y: auto; flex: 1; padding: 0; }
        .tsv-tab-panel { display: none; padding: 18px 22px; }
        .tsv-tab-panel.active { display: block; }

        /* ── Info grid (PROP / UNIT) ── */
        .tsv-info-grid {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 10px; margin-bottom: 16px;
        }
        .tsv-info-card {
            background: #f8f9fa; border: 1px solid #e9ecef; border-radius: 8px;
            padding: 10px 14px; display: flex; flex-direction: column; gap: 2px;
        }
        .tsv-info-card .label { font-size: 11px; color: #6c757d; text-transform: uppercase; letter-spacing: .5px; }
        .tsv-info-card .value { font-size: 14px; font-weight: 600; color: #212529; word-break: break-all; }

        /* ── TESTDATA table ── */
        .tsv-data-table-wrap { overflow-x: auto; border-radius: 8px; border: 1px solid #dee2e6; }
        .tsv-data-table { width: 100%; border-collapse: collapse; font-size: 12px; }
        .tsv-data-table thead th {
            background: #1a3a5c; color: #fff; padding: 8px 10px;
            text-align: left; white-space: nowrap; font-size: 11px;
            position: sticky; top: 0; z-index: 2;
        }
        .tsv-data-table tbody tr { border-bottom: 1px solid #f0f0f0; }
        .tsv-data-table tbody tr:hover { background: #f0f7ff; }
        .tsv-data-table tbody td { padding: 6px 10px; vertical-align: middle; }

        /* Row colours */
        .row-fail   { background: #fff5f5 !important; }
        .row-pass   { background: #f6fff8 !important; }
        .cell-fail  { color: #dc3545; font-weight: 700; }
        .cell-pass  { color: #28a745; font-weight: 700; }
        .cell-num   { color: #0d6efd; font-family: 'Courier New', monospace; }
        .cell-type  { color: #6f42c1; font-size: 11px; }
        .cell-units { color: #fd7e14; font-size: 11px; }
        .fail-badge {
            display: inline-block; background: #dc3545; color: #fff;
            border-radius: 4px; padding: 1px 6px; font-size: 10px; font-weight: 700;
            margin-left: 4px;
        }

        /* ── Filter bar ── */
        .tsv-filter-bar {
            display: flex; gap: 10px; align-items: center;
            margin-bottom: 12px; flex-wrap: wrap;
        }
        .tsv-filter-bar input {
            padding: 6px 10px; border: 1px solid #ced4da; border-radius: 6px;
            font-size: 13px; width: 220px;
        }
        .tsv-filter-bar label { font-size: 13px; display: flex; align-items: center; gap: 4px; }
        .tsv-filter-bar select {
            padding: 6px 10px; border: 1px solid #ced4da; border-radius: 6px; font-size: 13px;
        }
        .tsv-row-count { font-size: 12px; color: #6c757d; margin-left: auto; }

        /* ── STATUS badge ── */
        .status-card {
            display: inline-flex; align-items: center; gap: 10px;
            padding: 12px 24px; border-radius: 10px; font-size: 20px; font-weight: 800;
            margin-bottom: 16px; letter-spacing: 1px;
        }
        .status-card.pass { background: #d4edda; color: #155724; border: 2px solid #28a745; }
        .status-card.fail { background: #f8d7da; color: #721c24; border: 2px solid #dc3545; }
        .status-card .icon { font-size: 28px; }

        /* ── Summary bar ── */
        .tsv-summary {
            display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 16px;
        }
        .tsv-summary-chip {
            background: #e9ecef; border-radius: 20px; padding: 4px 12px;
            font-size: 12px; font-weight: 600; color: #495057;
        }
        .tsv-summary-chip.red { background: #f8d7da; color: #721c24; }
        .tsv-summary-chip.grn { background: #d4edda; color: #155724; }

        /* ── Chart ---- */
        .chart-container { background:#f8f9fa; padding:20px; border-radius:8px;
            margin:20px 0; border:1px solid #ddd; }
        .chart-wrapper { position:relative; height:400px; margin-top:15px; }
        .chart-title { font-size:18px; font-weight:bold; color:#333; margin-bottom:10px; text-align:center; }

        /* ---- Search info ---- */
        .search-info { background:#e9ecef; padding:10px; border-radius:5px; margin:10px 0; font-size:14px; }
        .no-results { text-align:center; color:#666; font-style:italic; padding:40px; }
        .export-buttons { margin:15px 0; text-align:right; }

        /* ---- Login ---- */
        .login-modal { display:none; position:fixed; z-index:10000; left:0; top:0;
            width:100%; height:100%; background:rgba(0,0,0,.7); backdrop-filter:blur(5px); }
        .login-modal.active { display:flex; justify-content:center; align-items:center; }
        .login-content { background:#fff; padding:40px; border-radius:12px;
            box-shadow:0 10px 40px rgba(0,0,0,.3); max-width:400px; width:90%; }
        .login-header { text-align:center; margin-bottom:25px; }
        .login-form { display:flex; flex-direction:column; gap:18px; }
        .form-input-group { display:flex; flex-direction:column; gap:6px; }
        .form-input-group input[type="password"] {
            padding:12px; border:2px solid #ddd; border-radius:6px; font-size:15px; }
        .form-input-group input[type="password"]:focus { outline:none; border-color:#28a745; }
        .login-btn { padding:12px; background:#28a745; color:#fff; border:none;
            border-radius:6px; font-size:16px; font-weight:bold; cursor:pointer; }
        .login-btn:hover { background:#1e7e34; }
        .login-error { background:#fee; color:#c33; padding:10px; border-radius:5px;
            border-left:4px solid #c33; font-size:14px; }

        @media (max-width:768px) { .header-container { flex-direction:column; } }
    </style>
</head>
<body>

<!-- Login Modal -->
<div id="loginModal" class="login-modal">
    <div class="login-content">
        <div class="login-header">
            <div style="font-size:48px;margin-bottom:10px;">&#128274;</div>
            <h2>PCA Report Access</h2>
            <p style="color:#666;font-size:14px;">Enter password to unlock full data access</p>
        </div>
        <?php if (isset($loginError)): ?>
        <div class="login-error">&#10060; <?php echo htmlspecialchars($loginError); ?></div>
        <?php endif; ?>
        <form method="POST" class="login-form">
            <div class="form-input-group">
                <label for="password"><strong>Password:</strong></label>
                <input type="password" id="password" name="password" placeholder="Enter access password" required autofocus>
            </div>
            <div style="display:flex;align-items:center;gap:8px;font-size:14px;">
                <input type="checkbox" id="remember" name="remember" style="width:16px;height:16px;">
                <label for="remember">Remember me for 30 days</label>
            </div>
            <button type="submit" name="pca_login" class="login-btn">Unlock Access</button>
            <div style="text-align:center;font-size:12px;color:#999;">Password hint: modem tester</div>
        </form>
    </div>
</div>

<!-- Loading overlay -->
<div id="loadingOverlay" class="loading-overlay">
    <div class="loading-content">
        <div class="loading-spinner"></div>
        <div class="loading-text">Loading PCA Data<span class="loading-dots"><span>.</span><span>.</span><span>.</span></span></div>
        <div style="font-size:14px;color:#666;margin-bottom:15px;">Querying SQL205 — PCA Test Database</div>
        <div style="font-size:12px;color:#999;margin-bottom:10px;">KETL TEST ENGINEERING</div>
        <div class="progress-bar-container"><div class="progress-bar"></div></div>
        <div style="font-size:12px;color:#999;font-style:italic;">Please wait…</div>
    </div>
</div>

<!-- ======= TSV VIEWER MODAL ======= -->
<div id="tsvViewerModal">
    <div class="tsv-modal-box">
        <!-- Header -->
        <div class="tsv-modal-header">
            <div>
                <h2>&#128202; TSV Measurement Viewer</h2>
                <div class="meta" id="tsvModalMeta">—</div>
            </div>
            <button class="tsv-modal-close" onclick="closeTsvViewer()" title="Close">&#10005;</button>
        </div>

        <!-- Tabs -->
        <div class="tsv-tabs">
            <button class="tsv-tab active" onclick="switchTab('tab-summary')">&#128203; Summary</button>
            <button class="tsv-tab"        onclick="switchTab('tab-prop')">&#9881; Properties</button>
            <button class="tsv-tab"        onclick="switchTab('tab-unit')">&#128268; Unit Info</button>
            <button class="tsv-tab"        onclick="switchTab('tab-testdata')">&#128200; Test Data</button>
            <button class="tsv-tab"        onclick="switchTab('tab-raw')">&#128196; Raw TSV</button>
        </div>

        <!-- Body -->
        <div class="tsv-modal-body">

            <!-- Tab: Summary -->
            <div id="tab-summary" class="tsv-tab-panel active">
                <div id="summaryStatus"></div>
                <div id="summaryChips" class="tsv-summary"></div>
                <div id="summaryFailList"></div>
            </div>

            <!-- Tab: Properties -->
            <div id="tab-prop" class="tsv-tab-panel">
                <h3 style="margin-top:0;color:#1a3a5c;">&#9881; Test Properties (#PROP)</h3>
                <div id="propGrid" class="tsv-info-grid"></div>
            </div>

            <!-- Tab: Unit Info -->
            <div id="tab-unit" class="tsv-tab-panel">
                <h3 style="margin-top:0;color:#1a3a5c;">&#128268; Unit Under Test (#UNIT)</h3>
                <div id="unitGrid" class="tsv-info-grid"></div>
            </div>

            <!-- Tab: Test Data -->
            <div id="tab-testdata" class="tsv-tab-panel">
                <div class="tsv-filter-bar">
                    <input type="text" id="tdSearch" placeholder="&#128269;  Filter test name…" oninput="filterTestData()">
                    <select id="tdFilter" onchange="filterTestData()">
                        <option value="all">All rows</option>
                        <option value="fail">Failures only</option>
                        <option value="measured">Has measurement</option>
                    </select>
                    <label><input type="checkbox" id="tdHideEmpty" onchange="filterTestData()"> Hide empty rows</label>
                    <span class="tsv-row-count" id="tdRowCount"></span>
                </div>
                <div class="tsv-data-table-wrap">
                    <table class="tsv-data-table" id="testDataTable">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>TestType</th>
                                <th>TestName</th>
                                <th>Type</th>
                                <th>Result</th>
                                <th>Units</th>
                                <th>LSL</th>
                                <th>USL</th>
                                <th>FailCount</th>
                                <th>TestTime (s)</th>
                                <th>FailDesc</th>
                            </tr>
                        </thead>
                        <tbody id="testDataBody"></tbody>
                    </table>
                </div>
            </div>

            <!-- Tab: Raw TSV -->
            <div id="tab-raw" class="tsv-tab-panel">
                <h3 style="margin-top:0;color:#1a3a5c;">&#128196; Raw TSV Content</h3>
                <div style="display:flex;gap:8px;margin-bottom:10px;">
                    <button class="btn" style="font-size:12px;padding:6px 14px;"
                        onclick="copyRaw()">&#128203; Copy</button>
                    <button class="btn btn-secondary" style="font-size:12px;padding:6px 14px;"
                        onclick="downloadRaw()">&#8595; Download .tsv</button>
                </div>
                <pre id="rawTsvContent"
                     style="font-family:'Courier New',monospace;font-size:11px;
                            background:#1e1e2e;color:#cdd6f4;padding:16px;
                            border-radius:8px;overflow:auto;max-height:480px;
                            white-space:pre;line-height:1.6;"></pre>
            </div>

        </div><!-- modal-body -->
    </div><!-- modal-box -->
</div><!-- tsvViewerModal -->

<div class="container">
    <!-- Header -->
    <div class="header-container">
        <div>
            <h1>
                KETL TEST ENGINEERING : PCA REPORT
                <span class="pca-badge">PCB Assembly</span>
            </h1>
            <div style="font-size:13px;color:#888;margin-top:4px;">
                Server: SQL205\PSQL205 &nbsp;|&nbsp; DB: KETL_Tester &nbsp;|&nbsp; Table: Philips_SRC_PCA_Test
            </div>
        </div>
        <div style="text-align:right;">
            <a href="index.php?product_level=PCA" class="back-link">&#8592; Back to HLA</a>
            <div style="font-size:12px;color:#999;margin-top:6px;">KETL TEST ENGINEERING</div>
        </div>
    </div>

    <!-- Search Form -->
    <div class="form-container">
        <h3 style="margin-top:0;">
            PCA Search Parameters
            <?php echo $isLoggedIn
                ? '<span style="color:#28a745;font-size:14px;">&#9989; Authenticated — Unlimited</span>'
                : '<span style="color:#ffc107;font-size:14px;">&#128275; Guest — 500 records MAX</span>'; ?>
        </h3>

        <form method="GET" action="" id="pcaSearchForm">
            <div class="form-row">
                <div class="form-group">
                    <label>Serial Pattern:</label>
                    <input type="text" name="serial_pattern"
                           value="<?php echo htmlspecialchars($serialPattern); ?>"
                           placeholder="e.g. D1802% or exact SN">
                </div>
                <div class="form-group">
                    <label>Model / Part No. Pattern:</label>
                    <input type="text" name="pn_pattern"
                           value="<?php echo htmlspecialchars($pnPattern); ?>"
                           placeholder="e.g. CAX% or full model">
                </div>
                <div class="form-group">
                    <label>Defect Type:</label>
                    <input type="text" name="defect_type"
                           value="<?php echo htmlspecialchars($defect_type); ?>"
                           placeholder="keyword search">
                </div>
                <div class="form-group">
                    <label>Station:</label>
                    <input type="text" name="tester_filter"
                           value="<?php echo htmlspecialchars($testerFilter); ?>"
                           placeholder="e.g. PINNACLE_FCT01">
                </div>
                <div class="form-group">
                    <label>Result:</label>
                    <select name="status_filter" style="padding:8px;border:1px solid #ddd;border-radius:4px;font-size:14px;width:120px;">
                        <option value="">ALL</option>
                        <option value="PASS" <?php echo $statusFilter==='PASS'?'selected':''; ?>>PASS</option>
                        <option value="FAIL" <?php echo $statusFilter==='FAIL'?'selected':''; ?>>FAIL</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Start Date:</label>
                    <input type="date" name="start_date" value="<?php echo htmlspecialchars($startDate); ?>">
                </div>
                <div class="form-group">
                    <label>Start Time:</label>
                    <input type="time" name="start_time" value="<?php echo htmlspecialchars($startTime); ?>">
                </div>
                <div class="form-group">
                    <label>End Date:</label>
                    <input type="date" name="end_date" value="<?php echo htmlspecialchars($endDate); ?>">
                </div>
                <div class="form-group">
                    <label>End Time:</label>
                    <input type="time" name="end_time" value="<?php echo htmlspecialchars($endTime); ?>">
                </div>
                <div class="form-group">
                    <button type="submit" class="btn">&#128269; Search</button>
                </div>
            </div>

            <div class="form-row">
                <button type="button" class="btn btn-secondary" onclick="pcaSetYesterday()">Yesterday</button>
                <button type="button" class="btn btn-secondary" onclick="pcaSetToday()">Today</button>
                <button type="button" class="btn btn-secondary" onclick="pcaSetThisWeek()">This Week</button>
                <button type="button" class="btn btn-secondary" onclick="pcaSetThisMonth()">This Month</button>
                <button type="button" class="btn btn-secondary" onclick="pcaClearForm()">Clear</button>
                <a href="index.php" class="btn btn-blue">&#127968; Home (HLA)</a>
            </div>
        </form>
    </div>

    <?php if ($showResults): ?>

    <div class="search-info">
        <strong>&#128269; Search:</strong>
        <?php if ($serialPattern): ?> Serial: <code><?php echo htmlspecialchars($serialPattern); ?></code><?php endif; ?>
        <?php if ($pnPattern):     ?> Model: <code><?php echo htmlspecialchars($pnPattern); ?></code><?php endif; ?>
        <?php if ($startDate):     ?> From: <code><?php echo htmlspecialchars($startDate.' '.$startTime); ?></code><?php endif; ?>
        <?php if ($endDate):       ?> To: <code><?php echo htmlspecialchars($endDate.' '.$endTime); ?></code><?php endif; ?>
        <?php if ($testerFilter):  ?> Station: <code><?php echo htmlspecialchars($testerFilter); ?></code><?php endif; ?>
        <?php if ($statusFilter):  ?> Status: <code style="color:<?php echo $statusFilter==='PASS'?'#28a745':'#dc3545';?>;"><?php echo htmlspecialchars($statusFilter); ?></code><?php endif; ?>
    </div>

    <?php if (!empty($results)): ?>

    <?php
    $totalRecords = count($results);
    $passCount = $failCount = 0;
    $serialLastTest = $firstTestRecords = [];
    $dailyStats = $stationStats = $modelStats = [];
    $defectTypeCounts = [];

    foreach ($results as $row) {
        $serial  = $row['Serial']   ?? 'Unknown';
        $model   = $row['Model']    ?? 'Unknown';
        $station = $row['Station']  ?? 'Unknown';
        $status  = strtoupper(trim($row['result'] ?? ''));
        $dt      = $row['dtime_stamp'] ?? '';
        $defect  = $row['defect_type'] ?? '';
        $key     = $model . '|' . $serial;

        if (!isset($serialLastTest[$key]) || strtotime($dt) > strtotime($serialLastTest[$key]['dt'])) {
            $serialLastTest[$key] = ['dt'=>$dt,'status'=>$status,'model'=>$model,'serial'=>$serial,'defect'=>$defect,'station'=>$station];
        }
        if (!isset($firstTestRecords[$key]) || strtotime($dt) < strtotime($firstTestRecords[$key]['dt'])) {
            $firstTestRecords[$key] = ['dt'=>$dt,'status'=>$status,'model'=>$model,'serial'=>$serial,'defect'=>$defect];
        }
        if (!empty($dt)) {
            $day = date('Y-m-d', strtotime($dt));
            if (!isset($dailyStats[$day])) $dailyStats[$day] = ['PASS'=>0,'FAIL'=>0];
            if ($status === 'PASS') $dailyStats[$day]['PASS']++;
            elseif ($status === 'FAIL') $dailyStats[$day]['FAIL']++;
        }
        if (!isset($stationStats[$station])) $stationStats[$station] = ['PASS'=>0,'FAIL'=>0];
        if ($status === 'PASS') $stationStats[$station]['PASS']++;
        elseif ($status === 'FAIL') $stationStats[$station]['FAIL']++;

        if (!isset($modelStats[$model])) $modelStats[$model] = ['PASS'=>0,'FAIL'=>0];
        if ($status === 'PASS') $modelStats[$model]['PASS']++;
        elseif ($status === 'FAIL') $modelStats[$model]['FAIL']++;

        if ($status === 'PASS') $passCount++;
        elseif ($status === 'FAIL') {
            $failCount++;
            if (!empty($defect)) $defectTypeCounts[$defect] = ($defectTypeCounts[$defect] ?? 0) + 1;
        }
    }

    $uniqueSerials = count($serialLastTest);
    $fpyTotal = count($firstTestRecords);
    $overallPass = $overallFail = 0;
    foreach ($serialLastTest as $r) {
        if ($r['status']==='PASS') $overallPass++;
        elseif ($r['status']==='FAIL') $overallFail++;
    }
    $fpyPass = $fpyFail = 0;
    foreach ($firstTestRecords as $r) {
        if ($r['status']==='PASS') $fpyPass++;
        elseif ($r['status']==='FAIL') $fpyFail++;
    }

    $overallYield = $uniqueSerials > 0 ? round($overallPass/$uniqueSerials*100,2) : 0;
    $fpyRate      = $fpyTotal > 0 ? round($fpyPass/$fpyTotal*100,2) : 0;
    $retestCount  = $totalRecords - $uniqueSerials;
    ksort($dailyStats);
    ?>

    <!-- Stats boxes -->
    <div class="stats-container">
        <div class="stat-box">
            <h4>Total Records</h4>
            <div class="stat-number"><?php echo $totalRecords; ?></div>
            <small>incl. <?php echo $retestCount; ?> retests</small>
        </div>
        <div class="stat-box" style="border-left-color:#17a2b8;">
            <h4>Unique Serials</h4>
            <div class="stat-number" style="color:#17a2b8;"><?php echo $uniqueSerials; ?></div>
        </div>
        <div class="stat-box">
            <h4>Overall Yield</h4>
            <div class="stat-number" style="color:<?php echo $overallYield>=95?'#28a745':($overallYield>=90?'#ffc107':'#dc3545'); ?>;">
                <?php echo $overallYield; ?>%
            </div>
            <small>P: <?php echo $overallPass; ?> / F: <?php echo $overallFail; ?></small>
        </div>
        <div class="stat-box" style="border-left-color:#28a745;">
            <h4>First Pass Yield</h4>
            <div class="stat-number" style="color:<?php echo $fpyRate>=95?'#28a745':($fpyRate>=90?'#ffc107':'#dc3545'); ?>;">
                <?php echo $fpyRate; ?>%
            </div>
            <small>P: <?php echo $fpyPass; ?> / F: <?php echo $fpyFail; ?></small>
        </div>
        <div class="stat-box" style="border-left-color:#6f42c1;">
            <h4>Models</h4>
            <div class="stat-number" style="color:#6f42c1;"><?php echo count($modelStats); ?></div>
        </div>
        <div class="stat-box" style="border-left-color:#fd7e14;">
            <h4>Stations</h4>
            <div class="stat-number" style="color:#fd7e14;"><?php echo count($stationStats); ?></div>
        </div>
        <?php if ($isLoggedIn): ?>
        <div class="stat-box" style="border-left-color:#28a745;">
            <h4>Data Limit</h4><div class="stat-number" style="color:#28a745;">&#8734;</div>
            <small>Unlimited</small>
        </div>
        <?php else: ?>
        <div class="stat-box" style="border-left-color:#ffc107;">
            <h4>Data Limit</h4><div class="stat-number" style="color:#ffc107;">500</div>
            <small>Guest max</small>
        </div>
        <?php endif; ?>
    </div>

    <!-- Yield analysis card -->
    <div style="background:linear-gradient(135deg,#1a6b3c,#28a745);color:#fff;padding:20px;border-radius:8px;margin:20px 0;">
        <h3 style="color:#fff;margin-top:0;">PCA Yield Analysis</h3>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:15px;">
            <?php
            $cards = [
                ['First Pass Yield (FPY)', $fpyRate,                       'First test only'],
                ['Overall Yield',          $overallYield,                  'Latest per serial'],
                ['Yield Improvement',      round($overallYield-$fpyRate,2),'From retests'],
                ['Retest Rate',            $uniqueSerials>0?round($retestCount/$uniqueSerials*100,2):0,"$retestCount retests"],
            ];
            foreach ($cards as [$label,$val,$sub]):
            ?>
            <div style="background:rgba(255,255,255,.2);padding:15px;border-radius:8px;">
                <div style="font-size:13px;opacity:.9;"><?php echo $label; ?></div>
                <div style="font-size:30px;font-weight:bold;"><?php echo $val; ?>%</div>
                <div style="font-size:12px;opacity:.8;"><?php echo $sub; ?></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if (!empty($defectTypeCounts)): ?>
    <h3>Defect Type Distribution</h3>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px;margin:15px 0;">
        <?php arsort($defectTypeCounts); foreach ($defectTypeCounts as $dt_key => $cnt):
            $pct = $failCount > 0 ? round($cnt/$failCount*100,1) : 0; ?>
        <div class="stat-box" style="border-left-color:#dc3545;">
            <strong><?php echo htmlspecialchars($dt_key); ?></strong><br>
            <span style="font-size:18px;color:#dc3545;"><?php echo $cnt; ?> units</span><br>
            <small style="color:#666;"><?php echo $pct; ?>% of failures</small>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if (count($stationStats) > 0 && $isLoggedIn): ?>
    <h3>Station Performance</h3>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;margin:15px 0;">
        <?php foreach ($stationStats as $st => $ss):
            $stTotal = $ss['PASS'] + $ss['FAIL'];
            $stYield = $stTotal > 0 ? round($ss['PASS']/$stTotal*100,1) : 0;
            $stColor = $stYield>=95?'#28a745':($stYield>=90?'#ffc107':'#dc3545');
        ?>
        <div class="stat-box" style="border-left-color:<?php echo $stColor; ?>;">
            <h4 style="color:<?php echo $stColor; ?>;"><?php echo htmlspecialchars($st); ?></h4>
            <div>Total: <strong><?php echo $stTotal; ?></strong> &nbsp;
                <span style="color:#28a745;">P:<?php echo $ss['PASS']; ?></span> /
                <span style="color:#dc3545;">F:<?php echo $ss['FAIL']; ?></span>
            </div>
            <div style="font-size:20px;font-weight:bold;color:<?php echo $stColor; ?>;"><?php echo $stYield; ?>%</div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php elseif (count($stationStats) > 0): ?>
    <div style="background:#f8f9fa;padding:20px;border-radius:8px;border:2px dashed #ddd;text-align:center;margin:15px 0;">
        <div style="font-size:32px;">&#128274;</div>
        <p style="color:#666;">Station performance detail requires authentication.</p>
        <button class="btn" onclick="showLoginModal()">Unlock</button>
    </div>
    <?php endif; ?>

    <!-- Daily Chart -->
    <?php if (count($dailyStats) > 0): ?>
    <div class="chart-container">
        <div class="chart-title">Daily Pass / Fail Trend</div>
        <div class="chart-wrapper"><canvas id="dailyChartPca"></canvas></div>
    </div>
    <script>
    (function(){
        const dData = <?php echo json_encode($dailyStats); ?>;
        const labels = Object.keys(dData);
        const passArr = labels.map(d => dData[d].PASS || 0);
        const failArr = labels.map(d => dData[d].FAIL || 0);
        const yldArr  = labels.map(d => {
            const t = (dData[d].PASS||0) + (dData[d].FAIL||0);
            return t > 0 ? +((dData[d].PASS/t)*100).toFixed(1) : 0;
        });
        new Chart(document.getElementById('dailyChartPca').getContext('2d'), {
            data: {
                labels,
                datasets: [
                    { type:'bar',  label:'PASS',    data:passArr, backgroundColor:'rgba(40,167,69,.7)',  borderColor:'rgba(40,167,69,1)',  borderWidth:1, yAxisID:'y' },
                    { type:'bar',  label:'FAIL',    data:failArr, backgroundColor:'rgba(220,53,69,.65)', borderColor:'rgba(220,53,69,1)',  borderWidth:1, yAxisID:'y' },
                    { type:'line', label:'Yield %', data:yldArr,  borderColor:'#fd7e14', backgroundColor:'rgba(253,126,20,.1)',
                      borderWidth:2, pointRadius:4, yAxisID:'y2', tension:.3 }
                ]
            },
            options: {
                responsive:true, maintainAspectRatio:false,
                plugins: {
                    title: { display:true, text:'Daily PCA Results', font:{size:16,weight:'bold'} },
                    tooltip: { mode:'index', intersect:false }
                },
                scales: {
                    x: { stacked:true, ticks:{maxRotation:45,font:{size:10}} },
                    y: { stacked:true, beginAtZero:true, title:{display:true,text:'Count'} },
                    y2:{ position:'right', beginAtZero:true, max:100, title:{display:true,text:'Yield %'},
                         grid:{drawOnChartArea:false}, ticks:{callback:v=>v+'%'} }
                }
            }
        });
    })();
    </script>
    <?php endif; ?>

    <!-- Export button -->
    <div class="export-buttons">
        <a href="<?php echo buildPcaParamString(['export'=>'csv']); ?>"
           class="btn" target="_blank" data-export="true"
           style="background:#28a745;">
            &#8595; Export CSV
        </a>
    </div>

    <!-- Results Table -->
    <h2>Search Results (<?php echo $totalRecords; ?> records)</h2>

    <div style="overflow-x:auto;">
        <table id="pcaMainTable">
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Serial</th>
                    <th>Model</th>
                    <th>Station</th>
                    <th>Software Name</th>       <!-- ★ NEW -->
                    <th>Software Version</th>    <!-- ★ NEW -->
                    <th>Date Time</th>
                    <th>Result</th>
                    <th>Defect Type</th>
                    <th>Cycle Time (s)</th>      <!-- ★ NEW -->

                    <th>Measurement Data</th>
                    <th>Test Mode</th>           <!-- ★ NEW -->
                </tr>
            </thead>
            <tbody>
            <?php $rowNum = 1; foreach ($results as $row):
                $status   = strtoupper(trim($row['result'] ?? ''));
                $rowId    = htmlspecialchars($row['id'] ?? '');
                $serial   = htmlspecialchars($row['Serial'] ?? '');
                $model    = htmlspecialchars($row['Model'] ?? '');
                $station  = htmlspecialchars($row['Station'] ?? '');
                $filename = htmlspecialchars(trim($row['filename'] ?? ''), ENT_QUOTES);
                $hasData  = !empty(trim($row['data'] ?? ''));

                // ★ Pull pre-parsed metadata for this row
                $meta     = $tsvMetaMap[$row['id'] ?? ''] ?? ['sw_name'=>'','sw_version'=>'','test_mode'=>'','cycle_time'=>''];

                // Test Mode badge CSS class
                $tmMode  = $meta['test_mode'];
                $tmClass = '';
                if ($tmMode === 'Debug')      $tmClass = 'badge-debug';
                elseif ($tmMode === 'Production') $tmClass = 'badge-production';
                elseif ($tmMode !== '')       $tmClass = 'badge-other';
            ?>
            <tr>
                <td><?php echo $rowNum++; ?></td>
                <td style="white-space:nowrap;font-weight:bold;color:#007cba;"><?php echo $serial; ?></td>
                <td><strong><?php echo $model; ?></strong></td>
                <td><?php echo $station; ?></td>

                <!-- ★ Software Name -->
                <td class="col-sw-name"><?php echo htmlspecialchars($meta['sw_name']); ?></td>

                <!-- ★ Software Version -->
                <td class="col-sw-version"><?php echo htmlspecialchars($meta['sw_version']); ?></td>

                <td style="white-space:nowrap;"><?php echo htmlspecialchars($row['dtime_stamp'] ?? ''); ?></td>
                <td><span class="<?php echo strtolower($status); ?>"><?php echo htmlspecialchars($status); ?></span></td>
                <td><?php echo htmlspecialchars($row['defect_type'] ?? 'N/A'); ?></td>

                <!-- ★ Cycle Time -->
                <td class="col-cycle-time">
                    <?php echo $meta['cycle_time'] !== '' ? htmlspecialchars($meta['cycle_time']) . ' s' : '—'; ?>
                </td>



                <td>
                    <?php if ($hasData): ?>
                    <button class="btn-tsv-view"
                            onclick="openTsvViewer(
                                '<?php echo $rowId; ?>',
                                '<?php echo $serial; ?>',
                                '<?php echo $model; ?>',
                                '<?php echo $station; ?>',
                                '<?php echo htmlspecialchars($row['dtime_stamp'] ?? '', ENT_QUOTES); ?>',
                                '<?php echo htmlspecialchars($status, ENT_QUOTES); ?>',
                                '<?php echo $filename; ?>')">
                        <span class="icon">&#128202;</span> View Data
                    </button>
                    <?php else: ?>
                    <span style="color:#bbb;font-size:12px;">— no data —</span>
                    <?php endif; ?>
                </td>

                <!-- ★ Test Mode badge (last column) -->
                <td>
                    <?php if ($tmClass !== ''): ?>
                    <span class="<?php echo $tmClass; ?>"><?php echo htmlspecialchars($tmMode); ?></span>
                    <?php else: ?>
                    <span style="color:#bbb;font-size:12px;">—</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php else: ?>
    <div class="no-results">
        <h3>No Results Found</h3>
        <p>ไม่พบข้อมูล PCA ที่ตรงกับเงื่อนไขการค้นหา กรุณาปรับเงื่อนไขใหม่</p>
    </div>
    <?php endif; ?>

    <?php endif; /* showResults */ ?>

</div><!-- container -->

<!-- ======= TSV DATA MAP (base64 encoded per row) ======= -->
<script>
const TSV_DATA_MAP = <?php echo json_encode($tsvDataMap); ?>;

// ── Base64 decode helper ──────────────────────────────────────────────
function b64decode(str) {
    try { return decodeURIComponent(escape(atob(str))); }
    catch(e) { return atob(str); }
}

// ── TSV PARSER ────────────────────────────────────────────────────────
function parsePinnacleTsv(raw) {
    const result = {
        prop: [], unit: [], testdata: [], status: null,
        startTs: '', stopTime: '', revision: '', format: ''
    };
    const lines = raw.replace(/\r\n/g, '\n').replace(/\r/g, '\n').split('\n');
    let section = null;
    let tdHeaders = null;

    for (let i = 0; i < lines.length; i++) {
        const line  = lines[i];
        const trim  = line.trim();
        if (trim === '') continue;

        if (trim.startsWith('#REVISION')) { result.revision = trim; section = null; continue; }
        if (trim.startsWith('#FORMAT'))   { result.format   = trim; section = null; continue; }
        if (trim.startsWith('#OPTIONS'))  { section = null; continue; }

        if (trim.startsWith('#START')) {
            const m = trim.match(/Timestamp=(.+)/);
            if (m) result.startTs = m[1].trim();
            section = null; continue;
        }
        if (trim.startsWith('#STOP')) {
            const m = trim.match(/TestTime=(.+)/);
            if (m) result.stopTime = m[1].trim();
            section = null; continue;
        }
        if (trim === '#PROP')             { section = 'PROP';     continue; }
        if (trim.startsWith('#UNIT'))     { section = 'UNIT';     continue; }
        if (trim.startsWith('#TESTDATA')) { section = 'TESTDATA'; tdHeaders = null; continue; }
        if (trim === '#STATUS')           { section = 'STATUS';   continue; }

        const cols = line.split('\t');

        if (section === 'PROP') {
            if (cols.length >= 3) result.prop.push({ key: cols[0].trim(), value: cols[2].trim() });
        }
        else if (section === 'UNIT') {
            if (cols.length >= 3) result.unit.push({ key: cols[0].trim(), value: cols[2].trim() });
        }
        else if (section === 'TESTDATA') {
            if (!tdHeaders) {
                if (cols[0].trim() === 'TestType') {
                    tdHeaders = cols.map(c => c.trim());
                    continue;
                }
            } else {
                result.testdata.push(cols.map(c => c.trim()));
            }
        }
        else if (section === 'STATUS') {
            result.status = cols;
        }
    }
    return result;
}

// ── State ─────────────────────────────────────────────────────────────
let _currentRawTsv   = '';
let _currentSerial   = '';
let _currentFilename = '';
let _allTestRows     = [];

// ── Open viewer ───────────────────────────────────────────────────────
function openTsvViewer(id, serial, model, station, dt, status, filename) {
    const b64 = TSV_DATA_MAP[id];
    if (!b64) { alert('No TSV data found for this record.'); return; }

    const raw = b64decode(b64);
    _currentRawTsv   = raw;
    _currentSerial   = serial;
    _currentFilename = filename || '';

    const parsed = parsePinnacleTsv(raw);

    document.getElementById('tsvModalMeta').textContent =
        `Serial: ${serial}  |  Model: ${model}  |  Station: ${station}  |  ${dt}`;

    buildSummary(parsed, serial, model, station, dt, status);
    buildInfoGrid('propGrid', parsed.prop);
    buildInfoGrid('unitGrid', parsed.unit);
    buildTestData(parsed.testdata);
    document.getElementById('rawTsvContent').textContent = raw;

    switchTab('tab-summary');
    document.getElementById('tsvViewerModal').classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeTsvViewer() {
    document.getElementById('tsvViewerModal').classList.remove('active');
    document.body.style.overflow = '';
}

document.getElementById('tsvViewerModal').addEventListener('click', function(e) {
    if (e.target === this) closeTsvViewer();
});
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeTsvViewer(); });

// ── Tab switcher ──────────────────────────────────────────────────────
function switchTab(id) {
    document.querySelectorAll('.tsv-tab-panel').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.tsv-tab').forEach(t => t.classList.remove('active'));
    document.getElementById(id).classList.add('active');
    const idx = ['tab-summary','tab-prop','tab-unit','tab-testdata','tab-raw'].indexOf(id);
    document.querySelectorAll('.tsv-tab')[idx].classList.add('active');
}

// ── Build Summary ─────────────────────────────────────────────────────
function buildSummary(parsed, serial, model, station, dt, status) {
    const isPass = status === 'PASS';
    const sb = document.getElementById('summaryStatus');
    sb.innerHTML = `<div class="status-card ${isPass?'pass':'fail'}">
        <span class="icon">${isPass ? '✅' : '❌'}</span>
        <span>${status}</span>
    </div>`;

    const failures  = parsed.testdata.filter(r => { const fc = parseFloat(r[9]); return !isNaN(fc) && fc !== 0; });
    const totalRows = parsed.testdata.filter(r => r[0] !== 'TestType').length;
    const totalTime = parsed.stopTime ? parsed.stopTime + ' s' : '—';

    const chips = document.getElementById('summaryChips');
    chips.innerHTML = [
        ['Test Steps', totalRows],
        ['Failures', failures.length, failures.length > 0 ? 'red' : 'grn'],
        ['Test Time', totalTime],
        ['Start', parsed.startTs || '—'],
        ['Station', station],
        ['Model', model],
    ].map(([label, val, cls='']) =>
        `<span class="tsv-summary-chip ${cls}">${label}: <strong>${val}</strong></span>`
    ).join('');

    const fl = document.getElementById('summaryFailList');
    if (failures.length === 0) {
        fl.innerHTML = `<div style="background:#d4edda;color:#155724;padding:14px 18px;border-radius:8px;font-weight:600;">
            ✅ All tests passed — no failures detected.</div>`;
    } else {
        let html = `<h4 style="color:#dc3545;margin-top:16px;">⚠ Failure Details (${failures.length} item${failures.length>1?'s':''})</h4>
        <div class="tsv-data-table-wrap">
        <table class="tsv-data-table">
          <thead><tr>
            <th>#</th><th>TestType</th><th>TestName</th><th>Type</th>
            <th>Result</th><th>LSL</th><th>USL</th><th>FailCount</th><th>FailDesc</th>
          </tr></thead><tbody>`;
        failures.forEach((r, i) => {
            html += `<tr class="row-fail">
                <td>${i+1}</td>
                <td>${esc(r[0])}</td>
                <td><strong>${esc(r[1])}</strong></td>
                <td class="cell-type">${esc(r[4])}</td>
                <td class="cell-num">${esc(r[5])}</td>
                <td class="cell-num">${esc(r[7])}</td>
                <td class="cell-num">${esc(r[8])}</td>
                <td class="cell-fail">${esc(r[9])}</td>
                <td>${esc(r[11] || r[12] || '')}</td>
            </tr>`;
        });
        html += '</tbody></table></div>';
        fl.innerHTML = html;
    }
}

// ── Build info grid ───────────────────────────────────────────────────
function buildInfoGrid(containerId, items) {
    const container = document.getElementById(containerId);
    if (!items || items.length === 0) {
        container.innerHTML = '<p style="color:#999;">No data found in this section.</p>';
        return;
    }
    container.innerHTML = items.map(({key, value}) =>
        `<div class="tsv-info-card">
            <span class="label">${esc(key)}</span>
            <span class="value">${esc(value) || '<span style="color:#bbb;">—</span>'}</span>
        </div>`
    ).join('');
}

// ── Build test data table ─────────────────────────────────────────────
function buildTestData(rows) {
    _allTestRows = rows.map(r => {
        const fc = parseFloat(r[9]);
        const isFail = !isNaN(fc) && fc !== 0;
        const hasResult = r[5] && r[5].trim() !== '';
        return { cols: r, isFail, hasResult };
    });
    document.getElementById('tdSearch').value      = '';
    document.getElementById('tdFilter').value      = 'all';
    document.getElementById('tdHideEmpty').checked = false;
    renderTestData(_allTestRows);
}

function filterTestData() {
    const q         = document.getElementById('tdSearch').value.toLowerCase();
    const filter    = document.getElementById('tdFilter').value;
    const hideEmpty = document.getElementById('tdHideEmpty').checked;
    const filtered  = _allTestRows.filter(({cols, isFail, hasResult}) => {
        if (filter === 'fail'     && !isFail)    return false;
        if (filter === 'measured' && !hasResult) return false;
        if (hideEmpty && !hasResult && !isFail)  return false;
        if (q) { const line = cols.join(' ').toLowerCase(); if (!line.includes(q)) return false; }
        return true;
    });
    renderTestData(filtered);
}

function renderTestData(rows) {
    const tbody  = document.getElementById('testDataBody');
    const colIdx = { testType:0, testName:1, testPoint:2, setPointName:3, dataType:4,
                     result:5, units:6, lsl:7, usl:8, failCount:9, testTime:10,
                     failDesc:11, failCode:12 };

    tbody.innerHTML = rows.map(({cols, isFail}, i) => {
        const fc  = cols[colIdx.failCount] || '';
        const res = cols[colIdx.result]    || '';
        const rowClass = isFail ? 'row-fail' : (res ? 'row-pass' : '');

        let resHtml = esc(res);
        if (res !== '') {
            const isNum = !isNaN(parseFloat(res)) && res.trim() !== '';
            resHtml = `<span class="${isNum ? 'cell-num' : ''}">${esc(res)}</span>`;
        }

        const fcHtml   = isFail ? `<span class="cell-fail">${esc(fc)}</span>` : `<span style="color:#aaa;">${esc(fc)}</span>`;
        const failDesc = cols[colIdx.failDesc] || cols[colIdx.failCode] || '';
        const failBadge = isFail && failDesc ? `<span class="fail-badge">${esc(failDesc)}</span>` : '';

        return `<tr class="${rowClass}">
            <td style="color:#999;font-size:11px;">${i+1}</td>
            <td style="font-size:11px;color:#6f42c1;">${esc(cols[0]||'')}</td>
            <td><strong>${esc(cols[1]||'')}</strong>${failBadge}</td>
            <td class="cell-type">${esc(cols[colIdx.dataType]||'')}</td>
            <td>${resHtml}</td>
            <td class="cell-units">${esc(cols[colIdx.units]||'')}</td>
            <td class="cell-num" style="font-size:11px;">${esc(cols[colIdx.lsl]||'')}</td>
            <td class="cell-num" style="font-size:11px;">${esc(cols[colIdx.usl]||'')}</td>
            <td>${fcHtml}</td>
            <td class="cell-num" style="font-size:11px;">${esc(cols[colIdx.testTime]||'')}</td>
            <td style="color:#dc3545;font-size:11px;">${esc(failDesc)}</td>
        </tr>`;
    }).join('');

    document.getElementById('tdRowCount').textContent = `Showing ${rows.length} row${rows.length!==1?'s':''}`;
}

// ── Raw copy / download ───────────────────────────────────────────────
function copyRaw() {
    navigator.clipboard.writeText(_currentRawTsv)
        .then(() => alert('Copied to clipboard!'))
        .catch(() => {});
}

function downloadRaw() {
    const blob = new Blob([_currentRawTsv], {type: 'text/tab-separated-values'});
    const a    = document.createElement('a');
    a.href     = URL.createObjectURL(blob);
    a.download = _currentFilename ? _currentFilename : (_currentSerial + '.tsv');
    a.click();
    URL.revokeObjectURL(a.href);
}

// ── HTML escape ───────────────────────────────────────────────────────
function esc(str) {
    if (str == null) return '';
    return String(str)
        .replace(/&/g,'&amp;').replace(/</g,'&lt;')
        .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// ── Loading overlay ───────────────────────────────────────────────────
document.getElementById('pcaSearchForm').addEventListener('submit', function() {
    const fd = new FormData(this);
    let has = false;
    for (const [k,v] of fd.entries()) {
        if (v && k !== 'start_time' && k !== 'end_time') { has = true; break; }
    }
    if (has) document.getElementById('loadingOverlay').classList.add('active');
});
document.querySelectorAll('a[data-export]').forEach(l => l.addEventListener('click', e => e.stopPropagation()));
window.addEventListener('load', () => document.getElementById('loadingOverlay').classList.remove('active'));

// ── Date quick buttons ────────────────────────────────────────────────
function pcaClearForm() {
    ['serial_pattern','pn_pattern','defect_type','start_date','end_date','tester_filter']
        .forEach(n => { const el = document.querySelector(`[name="${n}"]`); if (el) el.value = ''; });
    const st = document.querySelector('[name="start_time"]');
    const et = document.querySelector('[name="end_time"]');
    if (st) st.value = '08:00';
    if (et) et.value = '20:00';
    document.querySelector('[name="status_filter"]').value = '';
}
function pcaSetToday() {
    const t = new Date().toISOString().split('T')[0];
    document.querySelector('[name="start_date"]').value = t;
    document.querySelector('[name="end_date"]').value   = t;
    document.querySelector('[name="start_time"]').value = '08:00';
    document.querySelector('[name="end_time"]').value   = '20:00';
}
function pcaSetYesterday() {
    const now = new Date();
    const yest = new Date(now); yest.setDate(yest.getDate()-1);
    document.querySelector('[name="start_date"]').value = yest.toISOString().split('T')[0];
    document.querySelector('[name="end_date"]').value   = now.toISOString().split('T')[0];
    document.querySelector('[name="start_time"]').value = '08:00';
    document.querySelector('[name="end_time"]').value   = '08:00';
}
function pcaSetThisWeek() {
    const now = new Date();
    const first = new Date(now); first.setDate(now.getDate()-now.getDay());
    const last  = new Date(now); last.setDate(now.getDate()-now.getDay()+6);
    document.querySelector('[name="start_date"]').value = first.toISOString().split('T')[0];
    document.querySelector('[name="end_date"]').value   = last.toISOString().split('T')[0];
    document.querySelector('[name="start_time"]').value = '08:00';
    document.querySelector('[name="end_time"]').value   = '20:00';
}
function pcaSetThisMonth() {
    const now   = new Date();
    const first = new Date(now.getFullYear(), now.getMonth(), 1);
    const last  = new Date(now.getFullYear(), now.getMonth()+1, 0);
    document.querySelector('[name="start_date"]').value = first.toISOString().split('T')[0];
    document.querySelector('[name="end_date"]').value   = last.toISOString().split('T')[0];
    document.querySelector('[name="start_time"]').value = '08:00';
    document.querySelector('[name="end_time"]').value   = '20:00';
}

// ── Login modal ───────────────────────────────────────────────────────
function showLoginModal() {
    document.getElementById('loginModal').classList.add('active');
    setTimeout(() => document.getElementById('password').focus(), 100);
}
function hideLoginModal() { document.getElementById('loginModal').classList.remove('active'); }
document.getElementById('loginModal').addEventListener('click', e => { if (e.target === e.currentTarget) hideLoginModal(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape') hideLoginModal(); });
<?php if (isset($loginError)): ?>
window.addEventListener('load', showLoginModal);
<?php endif; ?>
</script>
</body>
</html>