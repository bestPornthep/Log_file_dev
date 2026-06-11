<?php
/**
 * Author : Arthit P 2025; Test Engineering
 * PHP Code สำหรับดึงข้อมูล XML จาก MSSQL Database
 * พร้อม Search Box และ Date Range Filter และ Daily Chart
 * Modified: Added Nest ID extraction and display
 * Fixed: TRY_CAST to handle malformed XML rows (Error 9417)
 * Modified: Split EVO PRE TEST / POST TEST via TestSoftwareName XML tag
 * Fixed: CSV Export not working (header already sent issue)
 * FIX v2: ob_start + export handler must run BEFORE session_start/HTML
 * Modified: Added Product Level dropdown (HLA / PCA)
 */

// ======================================================================
// STEP 1: Buffer ALL output from the very first line
// ======================================================================
ob_start();

// ======================================================================
// STEP 2: Read GET params needed for export check BEFORE session_start
// ======================================================================
$serialPattern      = isset($_GET['serial_pattern'])        ? $_GET['serial_pattern']        : '';
$pnPattern          = isset($_GET['pn_pattern'])            ? $_GET['pn_pattern']            : '';
$defect_type        = isset($_GET['defect_type'])           ? $_GET['defect_type']           : '';
$startDate          = isset($_GET['start_date'])            ? $_GET['start_date']            : '';
$endDate            = isset($_GET['end_date'])              ? $_GET['end_date']              : '';
$startTime          = isset($_GET['start_time'])            ? $_GET['start_time']            : '08:00';
$endTime            = isset($_GET['end_time'])              ? $_GET['end_time']              : '20:00';
$statusFilter       = isset($_GET['status_filter'])         ? $_GET['status_filter']         : '';
$testerFilter       = isset($_GET['tester_filter'])         ? $_GET['tester_filter']         : '';
$softwareNameFilter = isset($_GET['software_name_filter'])  ? $_GET['software_name_filter']  : '';
$productLevel       = isset($_GET['product_level'])         ? $_GET['product_level']         : 'HLA';

// If PCA selected and search is triggered, redirect to pca_report.php
if ($productLevel === 'PCA') {
    $hasSearchParams = !empty($serialPattern) || !empty($pnPattern) || !empty($defect_type)
                    || !empty($startDate) || !empty($endDate)
                    || !empty($statusFilter) || !empty($testerFilter);
    if ($hasSearchParams || isset($_GET['search_triggered'])) {
        $pcaParams = http_build_query(array_filter([
            'serial_pattern' => $serialPattern,
            'pn_pattern'     => $pnPattern,
            'defect_type'    => $defect_type,
            'start_date'     => $startDate,
            'end_date'       => $endDate,
            'start_time'     => $startTime,
            'end_time'       => $endTime,
            'status_filter'  => $statusFilter,
            'tester_filter'  => $testerFilter,
        ], function($v) { return $v !== ''; }));
        ob_end_clean();
        header('Location: pca_report.php' . ($pcaParams ? '?' . $pcaParams : ''));
        exit;
    }
}

$enableAccess = 0;

$serverName = "nts3117";
$connectionInfo = array(
    "Database"             => "KETL_Philips_FCT",
    "UID"                  => "Philips_FCT",
    "PWD"                  => "KETL#Philps_FCT_01!",
    "CharacterSet"         => "UTF-8",
    "ReturnDatesAsStrings" => true,
    "LoginTimeout"         => 60,
    "ConnectionPooling"    => true,
);
$queryOptions = array("QueryTimeout" => 300);

// แสดง Nest ID เฉพาะเมื่อเลือก US MODEM TEST (tester prefix 3100386)
$showNest = (strpos($testerFilter, '3100386') === 0);

// ======================================================================
// FUNCTIONS (defined early so export handler can use them)
// ======================================================================
function buildQuery(
    $serialPattern, $pnPattern, $defect_type,
    $startDate, $endDate, $statusFilter,
    $testerFilter = '', $startTime = '08:00', $endTime = '20:00',
    $isLoggedIn = false, $showNest = false,
    $softwareNameFilter = ''
) {
    $topLimit = $isLoggedIn ? '' : 'TOP (200)';

    $nestColumn = $showNest
        ? ",\n        ParsedXML.value(
            '(//*[local-name()=\"TR\"][*[local-name()=\"N\" and text()=\"Report Nest ID\"]]/*[local-name()=\"V\"])[1]',
            'VARCHAR(50)'
        ) AS nest_id"
        : ",\n        NULL AS nest_id";

    $preConditions = array();
    $preConditions[] = "Serial NOT LIKE ''";
    $preConditions[] = "QualityReport IS NOT NULL";
    $preConditions[] = "QualityReport LIKE '%<ReportingStation>%'";

    if (!empty($startDate)) {
        $sd = str_replace("'", "''", $startDate);
        $st = str_replace("'", "''", $startTime);
        $preConditions[] = "dtime_stamp >= '$sd $st:00'";
    }
    if (!empty($endDate)) {
        $ed = str_replace("'", "''", $endDate);
        $et = str_replace("'", "''", $endTime);
        $preConditions[] = "dtime_stamp <= '$ed $et:59'";
    }
    if (!empty($serialPattern)) {
        $s = str_replace("'", "''", $serialPattern);
        $preConditions[] = "Serial LIKE '$s'";
    }
    if (!empty($pnPattern)) {
        $p = str_replace("'", "''", $pnPattern);
        $preConditions[] = "Material LIKE '$p'";
    }
    if (!empty($softwareNameFilter)) {
        $snf_pre = str_replace("'", "''", $softwareNameFilter);
        $preConditions[] = "QualityReport LIKE '%$snf_pre%'";
    }

    $preWhere = implode("\n          AND ", $preConditions);

    $sql = "WITH ValidXML AS (
        SELECT
            record_input_id,
            Material,
            Serial,
            dtime_stamp,
            QualityReport,
            TRY_CAST(QualityReport AS XML) AS ParsedXML
        FROM Raw_Input_Complete_Record
        WHERE $preWhere
          AND TRY_CAST(QualityReport AS XML) IS NOT NULL
    )
    SELECT $topLimit
        record_input_id,
        Material,
        Serial,
        dtime_stamp,
        QualityReport,
        ParsedXML.value('(//*[local-name()=\"TestSystemPartNumber\"])[1]',  'VARCHAR(50)')  AS testerID,
        ParsedXML.value('(//*[local-name()=\"TestSoftwareName\"])[1]',      'VARCHAR(150)') AS softwareName,
        ParsedXML.value('(//*[local-name()=\"TestSoftwareRevision\"])[1]',  'VARCHAR(50)')  AS softwareRev,
        ParsedXML.value('(//*[local-name()=\"Status\"])[1]',                'VARCHAR(50)')  AS status_value,
        ParsedXML.value('(//*[local-name()=\"DefectTypeText\"])[1]',        'VARCHAR(255)') AS defect_type_text,
        ParsedXML.value('(//*[local-name()=\"ElapsedTestTime\"])[1]',       'VARCHAR(50)')  AS test_time
        $nestColumn
    FROM ValidXML
    WHERE ParsedXML.exist('//*[local-name()=\"Status\" and (text()=\"PASS\" or text()=\"FAIL\")]') = 1";

    $postConditions = array();

    if (!empty($defect_type)) {
        $d = str_replace("'", "''", $defect_type);
        $postConditions[] = "ParsedXML.value('(//*[local-name()=\"DefectTypeText\"])[1]', 'VARCHAR(255)') LIKE '%$d%'";
    }
    if (!empty($statusFilter)) {
        $sf = str_replace("'", "''", $statusFilter);
        $postConditions[] = "ParsedXML.value('(//*[local-name()=\"Status\"])[1]', 'VARCHAR(50)') = '$sf'";
    }
    if (!empty($testerFilter)) {
        $tf = str_replace("'", "''", $testerFilter);
        $postConditions[] = "ParsedXML.value('(//*[local-name()=\"TestSystemPartNumber\"])[1]', 'VARCHAR(50)') LIKE '$tf%'";
    }
    if (!empty($softwareNameFilter)) {
        $snf = str_replace("'", "''", $softwareNameFilter);
        $postConditions[] = "ParsedXML.value('(//*[local-name()=\"TestSoftwareName\"])[1]', 'VARCHAR(150)') LIKE '%$snf%'";
    }

    if (!empty($postConditions)) {
        $sql .= " AND " . implode(" AND ", $postConditions);
    }

    $sql .= " ORDER BY dtime_stamp ASC";
    return $sql;
}

function outputJson($results) {
    ob_end_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

function outputCsv($results, $filename = 'quality_report.csv') {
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
    header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    fputs($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($output, [
        'No.', 'Material', 'TesterID', 'Nest ID',
        'Software Name', 'Software Version',
        'Serial', 'Date Time', 'Status', 'Defect Type', 'TestCycleTime'
    ]);
    $rowNumber = 1;
    foreach ($results as $row) {
        fputcsv($output, [
            $rowNumber++,
            $row['Material']          ?? '',
            $row['testerID']          ?? '',
            $row['nest_id']           ?? 'N/A',
            $row['softwareName']      ?? '',
            $row['softwareRev']       ?? '',
            $row['Serial']            ?? '',
            $row['dtime_stamp']       ?? '',
            $row['status_value']      ?? '',
            $row['defect_type_text']  ?? '',
            $row['test_time']         ?? '',
        ]);
    }
    fclose($output);
    exit;
}

// ======================================================================
// STEP 3: Handle export BEFORE session_start / any HTML output
// ======================================================================
$hasSearchParams = !empty($serialPattern) || !empty($pnPattern)  || !empty($defect_type)
                || !empty($startDate)     || !empty($endDate)
                || !empty($statusFilter)  || !empty($testerFilter);

if (isset($_GET['export']) && $hasSearchParams) {
    session_start();
    $isLoggedIn = (isset($_SESSION['tester_access']) && $_SESSION['tester_access'] === true);
    if ($enableAccess == 1) $isLoggedIn = true;

    if (!isset($_COOKIE['tester_access']) || $_COOKIE['tester_access'] !== 'tech_access_token') {
    } else {
        $isLoggedIn = true;
    }

    $conn = sqlsrv_connect($serverName, $connectionInfo);
    if ($conn === false) {
        ob_end_clean();
        die("Connection failed: " . print_r(sqlsrv_errors(), true));
    }

    $sql  = buildQuery(
        $serialPattern, $pnPattern, $defect_type,
        $startDate, $endDate, $statusFilter,
        $testerFilter, $startTime, $endTime,
        $isLoggedIn, $showNest, $softwareNameFilter
    );
    $stmt = sqlsrv_query($conn, $sql, $queryOptions);

    if ($stmt !== false) {
        $exportResults = array();
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $exportResults[] = $row;
        }
        sqlsrv_free_stmt($stmt);
        sqlsrv_close($conn);

        if ($_GET['export'] === 'json') {
            outputJson($exportResults);
        } elseif ($_GET['export'] === 'csv') {
            outputCsv($exportResults, 'quality_report_' . date('Y-m-d_H-i-s') . '.csv');
        }
    } else {
        ob_end_clean();
        die("Query failed: " . print_r(sqlsrv_errors(), true));
    }
    sqlsrv_close($conn);
    exit;
}

// ======================================================================
// STEP 4: Normal page — session + login logic
// ======================================================================
session_start();
ini_set('max_execution_time', 600);

if ($enableAccess == 1) {
    $_SESSION['tester_access'] = true;
}
$isLoggedIn = isset($_SESSION['tester_access']) && $_SESSION['tester_access'] === true;

if (isset($_POST['login'])) {
    $password = $_POST['password'] ?? '';
    if ($password === 'tech access') {
        $_SESSION['tester_access'] = true;
        $isLoggedIn = true;
        if (isset($_POST['remember'])) {
            setcookie('tester_access', 'tech_access_token', time() + (30 * 24 * 60 * 60), '/');
        }
        header('Location: ' . $_SERVER['REQUEST_URI']);
        exit;
    } else {
        $loginError = "Invalid password! Please try again.";
    }
}

if (isset($_GET['logout'])) {
    session_destroy();
    setcookie('tester_access', '', time() - 3600, '/');
    header('Location: ' . strtok($_SERVER["REQUEST_URI"], '?'));
    exit;
}

if (!$isLoggedIn && isset($_COOKIE['tester_access']) && $_COOKIE['tester_access'] === 'tech_access_token') {
    $_SESSION['tester_access'] = true;
    $isLoggedIn = true;
}

$showResults = !empty($serialPattern) || !empty($pnPattern) || !empty($defect_type)
            || !empty($startDate)     || !empty($endDate)
            || !empty($statusFilter)  || !empty($testerFilter);

// ======================================================================
// Helper functions (page display)
// ======================================================================
function getTesterName($testerValue, $softwareNameFilter = '') {
    if ($testerValue === '3100587') {
        if (!empty($softwareNameFilter) && stripos($softwareNameFilter, 'pre') !== false)  return 'EVO PRE TEST';
        if (!empty($softwareNameFilter) && stripos($softwareNameFilter, 'post') !== false) return 'EVO POST TEST';
    }
    $testerMap = array(
        'ALL'     => 'All Testers',
        '3100709' => 'DS2 AIO',
        '3101078' => 'DS1 SOUND TEST',
        '3101071' => 'DS1 POST TEST',
        '3101070' => 'DS1 HUMIDIFIER TEST',
        '3100386' => 'DS1 US MODEM TEST',
        '3100688' => 'DS1 CAT M1 MODEM',
        '3101002' => 'DS1 HIPOT/SAFETY TEST',
        '3100589' => 'EVO OBM',
        '3100587' => 'EVO PRE/POST TEST',
        '3100588' => 'EVO FINAL CONFIG',
        '3100585' => 'EVO HIPOT',
        '3100584' => 'EVO SOUND TEST',
        '3101013' => 'EVO BRAZIL HIPOT',
        '3100897' => 'EVO BRAZIL LEAKAGE',
    );
    return isset($testerMap[$testerValue]) ? $testerMap[$testerValue] : $testerValue;
}

function getTesterDescription($testerID) {
    $testerDescMap = array(
        '3100709' => 'DS2 AIO',
        '3101078' => 'DS1 SOUND TEST',
        '3101071' => 'DS1 POST TEST',
        '3101070' => 'DS1 HUMIDIFIER TEST',
        '3100386' => 'DS1 US MODEM TEST',
        '3100688' => 'DS1 CAT M1 MODEM',
        '3101002' => 'DS1 HIPOT/SAFETY TEST',
        '3100589' => 'EVO OBM',
        '3100587' => 'EVO PRE/POST TEST',
        '3100588' => 'EVO FINAL CONFIG',
        '3100585' => 'EVO HIPOT',
        '3100584' => 'EVO SOUND TEST',
        '3101013' => 'EVO BRAZIL HIPOT',
        '3100897' => 'EVO BRAZIL LEAKAGE',
    );
    foreach ($testerDescMap as $prefix => $description) {
        if (strpos($testerID, $prefix) === 0) return $description;
    }
    return 'Unknown Tester';
}

function getPartNumberColor($partNumber, $allPartNumbers, $baseHue = 200) {
    $index    = array_search($partNumber, $allPartNumbers);
    $hueStep  = 360 / max(count($allPartNumbers), 1);
    $hue      = ($baseHue + ($index * $hueStep)) % 360;
    return [
        'background' => "hsla($hue, 70%, 50%, 0.8)",
        'border'     => "hsla($hue, 70%, 40%, 1)",
    ];
}

function getNestBadgeStyle($nestValue) {
    if (empty($nestValue)) return 'background:#e9ecef;color:#666;';
    if (preg_match('/\d+/', $nestValue, $m)) {
        $nestColors = [
            '1' => 'background:#007cba;color:#fff;',
            '2' => 'background:#9c27b0;color:#fff;',
            '3' => 'background:#e65100;color:#fff;',
            '4' => 'background:#1b5e20;color:#fff;',
        ];
        return $nestColors[$m[0]] ?? 'background:#555;color:#fff;';
    }
    return 'background:#555;color:#fff;';
}

function getSoftwareBadgeClass($softwareName) {
    if (empty($softwareName)) return 'software-badge-other';
    $lower = strtolower($softwareName);
    if (strpos($lower, 'pre') !== false)  return 'software-badge-pre';
    if (strpos($lower, 'post') !== false) return 'software-badge-post';
    return 'software-badge-other';
}

function buildParamString($extra = array()) {
    global $serialPattern, $pnPattern, $defect_type,
           $startDate, $endDate, $startTime, $endTime,
           $statusFilter, $testerFilter, $softwareNameFilter, $productLevel;

    $base = [
        'product_level'        => $productLevel,
        'serial_pattern'       => $serialPattern,
        'pn_pattern'           => $pnPattern,
        'defect_type'          => $defect_type,
        'start_date'           => $startDate,
        'end_date'             => $endDate,
        'start_time'           => $startTime,
        'end_time'             => $endTime,
        'status_filter'        => $statusFilter,
        'tester_filter'        => $testerFilter,
        'software_name_filter' => $softwareNameFilter,
    ];
    $merged = array_merge($base, $extra);
    return '?' . http_build_query(array_filter($merged, function($v) { return $v !== ''; }));
}

// ======================================================================
// STEP 5: Main DB query for page display
// ======================================================================
$results = array();

if ($showResults) {
    $conn = sqlsrv_connect($serverName, $connectionInfo);
    if ($conn === false) die("Connection failed: " . print_r(sqlsrv_errors(), true));

    try {
        $sql  = buildQuery(
            $serialPattern, $pnPattern, $defect_type,
            $startDate, $endDate, $statusFilter,
            $testerFilter, $startTime, $endTime,
            $isLoggedIn, $showNest, $softwareNameFilter
        );
        $stmt = sqlsrv_query($conn, $sql);
        if ($stmt === false) die("Query failed: " . print_r(sqlsrv_errors(), true));

        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $results[] = $row;
        }
        sqlsrv_free_stmt($stmt);
    } catch (Exception $e) {
        echo "Error: " . $e->getMessage();
    }
    sqlsrv_close($conn);
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<!--  Author : Arthit P. 2025; KETL Test Engineering -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quality Report Search</title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/3.9.1/chart.min.js"></script>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background-color: #f5f5f5; }
        .loading-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.75); z-index: 9999; justify-content: center; align-items: center; backdrop-filter: blur(3px); }
        .loading-overlay.active { display: flex; }
        .loading-content { background: white; padding: 40px 50px; border-radius: 20px; box-shadow: 0 20px 60px rgba(0,0,0,0.4); text-align: center; max-width: 450px; width: 90%; animation: slideIn 0.3s ease-out; }
        @keyframes slideIn { from { opacity: 0; transform: translateY(-30px); } to { opacity: 1; transform: translateY(0); } }
        .loading-spinner { width: 70px; height: 70px; margin: 0 auto 25px; border: 6px solid #f3f3f3; border-top: 6px solid #007cba; border-right: 6px solid #00a8e8; border-radius: 50%; animation: spin 0.8s linear infinite; }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
        .loading-text { font-size: 20px; color: #333; margin-bottom: 15px; font-weight: bold; }
        .loading-subtext { font-size: 14px; color: #666; margin-bottom: 30px; line-height: 1.5; }
        .progress-bar-container { width: 100%; height: 10px; background: #e8e8e8; border-radius: 10px; overflow: hidden; margin-bottom: 20px; }
        .progress-bar { height: 100%; background: linear-gradient(90deg, #007cba 0%, #00a8e8 50%, #007cba 100%); background-size: 200% 100%; border-radius: 10px; animation: progressMove 1.5s ease-in-out infinite; width: 100%; }
        @keyframes progressMove { 0% { background-position: 0% 0%; } 100% { background-position: 200% 0%; } }
        .loading-dots { display: inline-block; font-size: 20px; color: #007cba; font-weight: bold; }
        .loading-dots span { animation: blink 1.4s infinite both; }
        .loading-dots span:nth-child(2) { animation-delay: 0.2s; }
        .loading-dots span:nth-child(3) { animation-delay: 0.4s; }
        @keyframes blink { 0%, 80%, 100% { opacity: 0.3; } 40% { opacity: 1; } }
        .loading-footer { font-size: 12px; color: #999; margin-top: 15px; font-style: italic; }

        .serial-link { color: #007cba; text-decoration: none; font-weight: bold; cursor: pointer; transition: all 0.3s; display: inline-flex; align-items: center; gap: 5px; }
        .serial-link:hover { color: #005a8b; text-decoration: underline; }
        .serial-link svg { opacity: 0; transition: opacity 0.3s; width: 14px; height: 14px; fill: currentColor; }
        .serial-link:hover svg { opacity: 1; }

        .nest-badge { display: inline-block; padding: 2px 10px; border-radius: 12px; font-size: 12px; font-weight: bold; letter-spacing: 0.5px; white-space: nowrap; }
        .nest-breakdown { margin-top: 10px; border-top: 1px solid #ddd; padding-top: 8px; }
        .nest-breakdown-row { display: flex; justify-content: space-between; align-items: center; padding: 3px 0; font-size: 13px; }
        .nest-breakdown-row:not(:last-child) { border-bottom: 1px solid #f0f0f0; }

        .software-badge { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 11px; font-weight: bold; white-space: nowrap; }
        .software-badge-pre  { background: #0d6efd; color: #fff; }
        .software-badge-post { background: #6f42c1; color: #fff; }
        .software-badge-other{ background: #6c757d; color: #fff; }

        .container { max-width: 1200px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .header-container { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 20px; flex-wrap: wrap; }
        .logo-container { text-align: center; margin-left: 20px; }
        .logo-container img { height: 35px; margin-bottom: 5px; max-width: 200px; }
        .logo-text { font-size: 12px; color: gray; font-weight: bold; }
        @media (max-width: 768px) { .header-container { flex-direction: column; align-items: center; text-align: center; } .logo-container { margin-left: 0; margin-top: 15px; } }

        .form-container { background: #f9f9f9; padding: 20px; margin: 20px 0; border-radius: 5px; border: 1px solid #ddd; }
        .form-row { display: flex; flex-wrap: wrap; gap: 20px; align-items: end; margin-bottom: 15px; }
        .form-group { display: flex; flex-direction: column; }
        .form-group label { margin-bottom: 5px; font-weight: bold; color: #333; }
        .form-group input { padding: 8px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; }
        .form-group input[type="text"] { width: 250px; }
        .form-group input[type="date"] { width: 150px; }
        .form-group input[type="time"] { width: 100px; }
        .btn { padding: 10px 20px; background: #007cba; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; text-decoration: none; display: inline-block; }
        .btn:hover { background: #005a8b; }
        .btn-secondary { background: #6c757d; }
        .btn-secondary:hover { background: #545b62; }
        .btn-success { background: #28a745; }
        .btn-success:hover { background: #1e7e34; }

        /* Product Level Selector */
        .product-level-bar {
            display: flex; align-items: center; gap: 12px;
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%);
            padding: 10px 18px; border-radius: 6px; margin-bottom: 15px;
        }
        .product-level-bar label { color: #aad4f5; font-weight: bold; font-size: 13px; white-space: nowrap; }
        .product-level-select {
            padding: 7px 14px; border-radius: 20px; border: 2px solid #007cba;
            background: #0d2137; color: #fff; font-size: 14px; font-weight: bold;
            cursor: pointer; outline: none; min-width: 130px;
        }
        .product-level-select:focus { border-color: #00a8e8; }
        .product-badge {
            padding: 4px 14px; border-radius: 20px; font-size: 12px; font-weight: bold;
        }
        .product-badge-hla { background: #007cba; color: #fff; }
        .product-badge-pca { background: #28a745; color: #fff; }
        .pca-redirect-note {
            font-size: 12px; color: #ffc107;
            display: none;
        }

        table { width: 100%; border-collapse: collapse; margin: 20px 0; font-size: 14px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f0f0f0; font-weight: bold; position: sticky; top: 0; }
        .pass { color: #28a745; font-weight: bold; }
        .fail { color: #dc3545; font-weight: bold; }
        .export-buttons { margin: 20px 0; text-align: right; }
        .stats-container { display: flex; gap: 20px; margin: 20px 0; flex-wrap: wrap; }
        .stat-box { background: #f8f9fa; padding: 15px; border-radius: 5px; border-left: 4px solid #007cba; flex: 1; min-width: 150px; }
        .stat-box h4 { margin: 0 0 10px 0; color: #333; }
        .stat-number { font-size: 24px; font-weight: bold; color: #007cba; }
        .no-results { text-align: center; color: #666; font-style: italic; padding: 40px; }
        .search-info { background: #e9ecef; padding: 10px; border-radius: 5px; margin: 10px 0; font-size: 14px; }
        .chart-container { background: #f8f9fa; padding: 20px; border-radius: 8px; margin: 20px 0; border: 1px solid #ddd; }
        .chart-wrapper { position: relative; height: 400px; margin-top: 15px; }
        .chart-title { font-size: 18px; font-weight: bold; color: #333; margin-bottom: 10px; text-align: center; }
        .chart-info { font-size: 14px; color: #666; text-align: center; margin-bottom: 15px; }
        .part-number-legend { background: #f8f9fa; padding: 15px; border-radius: 5px; margin: 10px 0; border: 1px solid #ddd; }
        .legend-item { display: inline-block; margin: 5px 10px; padding: 5px 10px; border-radius: 3px; font-size: 12px; font-weight: bold; }

        .login-modal { display: none; position: fixed; z-index: 10000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.7); backdrop-filter: blur(5px); }
        .login-modal.active { display: flex; justify-content: center; align-items: center; }
        .login-content { background: white; padding: 40px; border-radius: 12px; box-shadow: 0 10px 40px rgba(0,0,0,0.3); max-width: 400px; width: 90%; animation: slideDown 0.3s ease-out; }
        @keyframes slideDown { from { opacity: 0; transform: translateY(-50px); } to { opacity: 1; transform: translateY(0); } }
        .login-header { text-align: center; margin-bottom: 30px; }
        .login-header h2 { color: #333; margin-bottom: 10px; }
        .login-header p { color: #666; font-size: 14px; }
        .login-form { display: flex; flex-direction: column; gap: 20px; }
        .form-input-group { display: flex; flex-direction: column; gap: 8px; }
        .form-input-group label { font-weight: bold; color: #333; font-size: 14px; }
        .form-input-group input[type="password"] { padding: 12px; border: 2px solid #ddd; border-radius: 6px; font-size: 16px; transition: border-color 0.3s; }
        .form-input-group input[type="password"]:focus { outline: none; border-color: #007cba; }
        .remember-me { display: flex; align-items: center; gap: 8px; font-size: 14px; }
        .remember-me input[type="checkbox"] { width: 18px; height: 18px; cursor: pointer; }
        .login-btn { padding: 12px; background: #007cba; color: white; border: none; border-radius: 6px; font-size: 16px; font-weight: bold; cursor: pointer; transition: background 0.3s; }
        .login-btn:hover { background: #005a8b; }
        .login-error { background: #fee; color: #c33; padding: 12px; border-radius: 6px; border-left: 4px solid #c33; font-size: 14px; margin-bottom: 15px; }
        .locked-section { background: #f8f9fa; padding: 30px; border-radius: 8px; border: 2px dashed #ddd; text-align: center; margin: 20px 0; }
        .locked-section h3 { color: #666; margin-bottom: 15px; }
        .locked-icon { font-size: 48px; margin-bottom: 15px; }
        .unlock-btn { display: inline-block; padding: 12px 24px; background: #007cba; color: white; border: none; border-radius: 6px; font-size: 16px; font-weight: bold; cursor: pointer; text-decoration: none; transition: background 0.3s; }
        .unlock-btn:hover { background: #005a8b; }
        .logout-section { display: flex; justify-content: flex-end; align-items: center; gap: 15px; margin: 10px 0; padding: 10px; background: #e7f3ff; border-radius: 6px; }
        .logout-section span { color: #333; font-weight: bold; }
        .logout-btn { padding: 8px 16px; background: #dc3545; color: white; border: none; border-radius: 4px; cursor: pointer; text-decoration: none; font-size: 14px; transition: background 0.3s; }
        .logout-btn:hover { background: #c82333; }

        option.opt-pre  { color: #0d6efd; font-weight: bold; }
        option.opt-post { color: #6f42c1; font-weight: bold; }
    </style>
</head>
<body>

<div id="loginModal" class="login-modal">
    <div class="login-content">
        <div class="login-header">
            <div style="font-size: 48px; margin-bottom: 15px;">&#128274;</div>
            <h2>Tester Performance Access</h2>
            <p>Enter password to view data</p>
        </div>
        <?php if (isset($loginError)): ?>
        <div class="login-error">&#10060; <?php echo htmlspecialchars($loginError); ?></div>
        <?php endif; ?>
        <form method="POST" class="login-form">
            <div class="form-input-group">
                <label for="password">Password:</label>
                <input type="password" id="password" name="password" placeholder="Enter access password" required autofocus>
            </div>
            <div class="remember-me">
                <input type="checkbox" id="remember" name="remember">
                <label for="remember">Remember me for 30 days</label>
            </div>
            <button type="submit" name="login" class="login-btn">Unlock Access</button>
            <div style="text-align: center; font-size: 12px; color: #999; margin-top: 10px;">Password hint: modem tester</div>
        </form>
    </div>
</div>

<div id="loadingOverlay" class="loading-overlay">
    <div class="loading-content">
        <div class="loading-spinner"></div>
        <div class="loading-text">&#x0E01;&#x0E33;&#x0E25;&#x0E31;&#x0E07;&#x0E04;&#x0E49;&#x0E19;&#x0E2B;&#x0E32;&#x0E02;&#x0E49;&#x0E2D;&#x0E21;&#x0E39;&#x0E25;<span class="loading-dots"><span>.</span><span>.</span><span>.</span></span></div>
        <div class="loading-subtext">&#xE01;&#xE23;&#xE38;&#xE13;&#xE32;&#xE23;&#xE2D;&#xE2A;&#xE31;&#xE01;&#xE04;&#xE23;&#xE39;&#x0E48; &#xE23;&#xE30;&#xE1A;&#xE1A;&#xE01;&#xE33;&#xE25;&#xE31;&#xE07;&#xE1B;&#xE23;&#xE30;&#xE21;&#xE27;&#xE25;&#xE1C;&#xE25;&#xE02;&#xE49;&#xE2D;&#xE21;&#xE39;&#xE25;&#xE08;&#xE32;&#xE01;&#xE10;&#xE32;&#xE19;&#xE02;&#xE49;&#xE2D;&#xE21;&#xE39;&#xE25;<br>Fetching quality report data from server</div>
        <div class="loading-subtext">KETL TEST ENGINEERING</div>
        <div class="progress-bar-container"><div class="progress-bar"></div></div>
        <div class="loading-footer">Please wait while we process your request</div>
    </div>
</div>

<div class="container">
    <div class="header-container">
        <h1>KETL TEST ENGINEERING : TEST REPORT</h1>
        <div class="logo-container">
            <img src="../esd/images/kimball_logo.jpg" alt="Kimball Electronics(Thailand)">
            <div class="logo-text">KETL TEST ENGINEERING</div>
        </div>
    </div>

    <div class="form-container">
        <h3>Search Parameters<?php echo $isLoggedIn ? ' - No Limit (Authenticated)' : ' - 200 data MAX'; ?></h3>

        <form method="GET" action="" id="searchForm">

            <input type="hidden" id="software_name_filter" name="software_name_filter"
                   value="<?php echo htmlspecialchars($softwareNameFilter); ?>">

            <!-- ============================================================ -->
            <!-- PRODUCT LEVEL SELECTOR (NEW)                                 -->
            <!-- ============================================================ -->
            <div class="product-level-bar">
                <label for="product_level_ui">&#127970; Product Level :</label>
                <select id="product_level_ui" name="product_level" class="product-level-select"
                        onchange="onProductLevelChange(this.value)">
                    <option value="HLA" <?php echo $productLevel === 'HLA' ? 'selected' : ''; ?>>
                        HLA — Board Assembly
                    </option>
                    <option value="PCA" <?php echo $productLevel === 'PCA' ? 'selected' : ''; ?>>
                        PCA — PCB Assembly
                    </option>
                </select>
                <span id="productBadge"
                      class="product-badge <?php echo $productLevel === 'PCA' ? 'product-badge-pca' : 'product-badge-hla'; ?>">
                    <?php echo htmlspecialchars($productLevel); ?>
                </span>
                <span class="pca-redirect-note" id="pcaNote">
                    &#9654; จะ redirect ไป PCA Report เมื่อกด Search
                </span>
            </div>
            <!-- ============================================================ -->

            <div class="form-row">
                <div class="form-group">
                    <label for="serial_pattern">Serial Pattern:</label>
                    <input type="text" id="serial_pattern" name="serial_pattern"
                           value="<?php echo htmlspecialchars($serialPattern); ?>"
                           placeholder="เช่น D1802011806C44 หรือ %ABC%">
                </div>
                <div class="form-group">
                    <label for="pn_pattern">Part Number Pattern:</label>
                    <input type="text" id="pn_pattern" name="pn_pattern"
                           value="<?php echo htmlspecialchars($pnPattern); ?>"
                           placeholder="เช่น CAX521T12C หรือ CAX%">
                </div>
                <div class="form-group">
                    <label for="defect_type">Failure Pattern:</label>
                    <input type="text" id="defect_type" name="defect_type"
                           value="<?php echo htmlspecialchars($defect_type); ?>"
                           placeholder="เช่น ZONE J">
                </div>

                <div class="form-group" id="testerGroup">
                    <label for="tester_filter_ui">Test Station:</label>
                    <select id="tester_filter_ui"
                            style="padding: 8px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; width: 210px;">
                        <?php
                        $curComposite = $testerFilter;
                        if ($testerFilter === '3100587' && !empty($softwareNameFilter)) {
                            $curComposite = '3100587|' . $softwareNameFilter;
                        }
                        $opts = [
                            ''                       => 'ALL',
                            '3100709'                => 'DS2 : AIO',
                            '3101078'                => 'DS1 : SOUND TEST',
                            '3101071'                => 'DS1 : POST TEST',
                            '3101070'                => 'DS1 : HUMIDIFIER TEST',
                            '3100386'                => 'DS1 : US MODEM TEST',
                            '3100688'                => 'DS1 : CAT M1 MODEM',
                            '3101002'                => 'DS1 : HIPOT/SAFETY TEST',
                            '3100589'                => 'EVO : OBM',
                            '3100587'                => 'EVO : PRE/POST TEST (All)',
                            '3100587|Pre Test'       => 'EVO : PRE TEST only',
                            '3100587|Post Test'      => 'EVO : POST TEST only',
                            '3100588'                => 'EVO : FINAL CONFIG',
                            '3100585'                => 'EVO : HIPOT',
                            '3100584'                => 'EVO : SOUND TEST',
                            '3101013'                => 'EVO : BRAZIL HIPOT',
                            '3100897'                => 'EVO : BRAZIL LEAKAGE',
                        ];
                        foreach ($opts as $val => $label):
                            $sel = ($curComposite === $val) ? 'selected' : '';
                            $cls = '';
                            if ($val === '3100587|Pre Test')  $cls = 'class="opt-pre"';
                            if ($val === '3100587|Post Test') $cls = 'class="opt-post"';
                        ?>
                        <option value="<?php echo htmlspecialchars($val); ?>" <?php echo $sel; ?> <?php echo $cls; ?>>
                            <?php echo htmlspecialchars($label); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" id="tester_filter" name="tester_filter"
                           value="<?php echo htmlspecialchars($testerFilter); ?>">
                </div>

                <div class="form-group">
                    <label for="status_filter">Test Result:</label>
                    <select id="status_filter" name="status_filter"
                            style="padding: 8px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; width: 130px;">
                        <option value="">ALL</option>
                        <option value="PASS" <?php echo $statusFilter == 'PASS' ? 'selected' : ''; ?>>PASS</option>
                        <option value="FAIL" <?php echo $statusFilter == 'FAIL' ? 'selected' : ''; ?>>FAIL</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="start_date">Start Date:</label>
                    <input type="date" id="start_date" name="start_date"
                           value="<?php echo htmlspecialchars($startDate); ?>">
                </div>
                <div class="form-group">
                    <label for="start_time">Start Time:</label>
                    <input type="time" id="start_time" name="start_time"
                           value="<?php echo htmlspecialchars($startTime); ?>">
                </div>
                <div class="form-group">
                    <label for="end_date">End Date:</label>
                    <input type="date" id="end_date" name="end_date"
                           value="<?php echo htmlspecialchars($endDate); ?>">
                </div>
                <div class="form-group">
                    <label for="end_time">End Time:</label>
                    <input type="time" id="end_time" name="end_time"
                           value="<?php echo htmlspecialchars($endTime); ?>">
                </div>
                <div class="form-group">
                    <button type="submit" class="btn" id="searchBtn">Search</button>
                </div>
                <div class="form-group">
                    <a href="http://nts3103/philips/" class="btn btn-secondary"
                       style="background: orange; text-decoration: none; display: inline-block;">Home</a>
                </div>
            </div>

            <div class="form-row">
                <button type="button" class="btn btn-secondary" onclick="setYesterday()">Yesterday</button>
                <button type="button" class="btn btn-secondary" onclick="setToday()">Today</button>
                <button type="button" class="btn btn-secondary" onclick="setThisWeek()">This Week</button>
                <button type="button" class="btn btn-secondary" onclick="setThisMonth()">This Month</button>
                <button type="button" class="btn btn-secondary" onclick="clearForm()">Clear</button>
            </div>
            <div class="form-row">
                <a href="http://nts3103/philips/cpk_all.php" class="btn" style="background: #28a745; text-decoration: none; display: inline-block;">Analyze Cpk - All parameters</a>
                <a href="http://nts3103/philips/cpk.php"     class="btn" style="background: #28a745; text-decoration: none; display: inline-block;">Analyze Cpk - Single parameter</a>
                <a href="http://nts3103/philips/engineering" class="btn" style="background: #a7a7a7; text-decoration: none; display: inline-block;">Test Shill - Debug - Eng Mode Loginfo</a>
                <a href="http://nts3103/philips/engineering/farrlogviewer.php" class="btn" style="background: #a7a7a7; text-decoration: none; display: inline-block;">DS1 FARR Loginfo</a>
            </div>
        </form>
    </div>

    <?php if ($showResults): ?>
        <div class="search-info">
            <strong>Search Criteria:</strong>
            <?php if ($serialPattern): ?>Serial: <code><?php echo htmlspecialchars($serialPattern); ?></code><?php endif; ?>
            <?php if ($pnPattern):     ?>Part Number: <code><?php echo htmlspecialchars($pnPattern); ?></code><?php endif; ?>
            <?php if ($startDate):     ?>From: <code><?php echo htmlspecialchars($startDate . ' ' . $startTime); ?></code><?php endif; ?>
            <?php if ($endDate):       ?>To: <code><?php echo htmlspecialchars($endDate . ' ' . $endTime); ?></code><?php endif; ?>
            <?php if ($testerFilter):  ?>
                Test Station: <code style="color:#007cba;"><?php echo htmlspecialchars(getTesterName($testerFilter, $softwareNameFilter)); ?></code>
            <?php endif; ?>
            <?php if ($softwareNameFilter): ?>
                Software Filter: <code style="color:#6f42c1;"><?php echo htmlspecialchars($softwareNameFilter); ?></code>
            <?php endif; ?>
            <?php if ($statusFilter):  ?>
                Status: <code style="color:<?php echo $statusFilter=='PASS'?'#28a745':'#dc3545'; ?>;"><?php echo htmlspecialchars($statusFilter); ?></code>
            <?php endif; ?>
        </div>

        <?php if (!empty($results)): ?>

            <div class="export-buttons">
                <?php $exportBase = buildParamString(['export' => 'csv']); ?>
                <a href="<?php echo $exportBase; ?>" class="btn btn-success" target="_blank" data-export="true">
                    &#8595; Export CSV
                </a>
            </div>

<?php
// Statistics calculation (unchanged from original)
$dateRange   = array();
$dailyStats  = array();
$allPartNumbers = array();
$serialLastTest   = array();
$firstTestRecords = array();

foreach ($results as $row) {
    $serial     = $row['Serial']   ?? 'Unknown';
    $partNumber = $row['Material'] ?? 'Unknown';
    $status     = $row['status_value'];
    $datetime   = $row['dtime_stamp'];
    $uniqueKey  = $partNumber . '|' . $serial;

    if (!isset($firstTestRecords[$uniqueKey])) {
        $firstTestRecords[$uniqueKey] = ['datetime'=>$datetime,'status'=>$status,'partNumber'=>$partNumber,'serial'=>$serial,'defect_type'=>$row['defect_type_text']??''];
    } elseif (strtotime($datetime) < strtotime($firstTestRecords[$uniqueKey]['datetime'])) {
        $firstTestRecords[$uniqueKey] = ['datetime'=>$datetime,'status'=>$status,'partNumber'=>$partNumber,'serial'=>$serial,'defect_type'=>$row['defect_type_text']??''];
    }

    if (!isset($serialLastTest[$uniqueKey])) {
        $serialLastTest[$uniqueKey] = ['datetime'=>$datetime,'status'=>$status,'partNumber'=>$partNumber,'serial'=>$serial,'defect_type'=>$row['defect_type_text']??''];
    } elseif (strtotime($datetime) > strtotime($serialLastTest[$uniqueKey]['datetime'])) {
        $serialLastTest[$uniqueKey] = ['datetime'=>$datetime,'status'=>$status,'partNumber'=>$partNumber,'serial'=>$serial,'defect_type'=>$row['defect_type_text']??''];
    }

    if (!in_array($partNumber, $allPartNumbers)) $allPartNumbers[] = $partNumber;

    if (!empty($datetime)) {
        $dateOnly = date('Y-m-d', strtotime($datetime));
        if (!isset($dailyStats[$dateOnly])) $dailyStats[$dateOnly] = array();
        if (!isset($dailyStats[$dateOnly][$partNumber])) $dailyStats[$dateOnly][$partNumber] = ['PASS'=>0,'FAIL'=>0];
        if ($status=='PASS') $dailyStats[$dateOnly][$partNumber]['PASS']++;
        elseif ($status=='FAIL') $dailyStats[$dateOnly][$partNumber]['FAIL']++;
        $dateRange[] = $datetime;
    }
}

$overallPassCount = 0; $overallFailCount = 0; $overallDefectTypes = array();
foreach ($serialLastTest as $r) {
    if ($r['status']=='PASS') $overallPassCount++;
    elseif ($r['status']=='FAIL') {
        $overallFailCount++;
        if (!empty($r['defect_type'])) $overallDefectTypes[$r['defect_type']] = ($overallDefectTypes[$r['defect_type']]??0)+1;
    }
}

$overallPartNumberStats = array();
foreach ($serialLastTest as $r) {
    $pn = $r['partNumber'];
    if (!isset($overallPartNumberStats[$pn])) $overallPartNumberStats[$pn] = ['PASS'=>0,'FAIL'=>0,'TOTAL'=>0];
    if ($r['status']=='PASS') $overallPartNumberStats[$pn]['PASS']++;
    elseif ($r['status']=='FAIL') $overallPartNumberStats[$pn]['FAIL']++;
    $overallPartNumberStats[$pn]['TOTAL']++;
}

$fpyStats = array(); $fpyPassCount = 0; $fpyFailCount = 0; $fpyDefectTypes = array();
foreach ($firstTestRecords as $r) {
    $pn = $r['partNumber'];
    if ($r['status']=='PASS') $fpyPassCount++;
    elseif ($r['status']=='FAIL') {
        $fpyFailCount++;
        if (!empty($r['defect_type'])) $fpyDefectTypes[$r['defect_type']] = ($fpyDefectTypes[$r['defect_type']]??0)+1;
    }
    if (!isset($fpyStats[$pn])) $fpyStats[$pn] = ['PASS'=>0,'FAIL'=>0,'TOTAL'=>0];
    if ($r['status']=='PASS') $fpyStats[$pn]['PASS']++;
    elseif ($r['status']=='FAIL') $fpyStats[$pn]['FAIL']++;
    $fpyStats[$pn]['TOTAL']++;
}

ksort($dailyStats);

$totalCount       = count($results);
$uniqueSerialCount= count($serialLastTest);
$fpyTotalCount    = count($firstTestRecords);
$overallYieldRate = $uniqueSerialCount > 0 ? round(($overallPassCount/$uniqueSerialCount)*100,2) : 0;
$fpyRate          = $fpyTotalCount > 0 ? round(($fpyPassCount/$fpyTotalCount)*100,2) : 0;
$retestCount      = $totalCount - $uniqueSerialCount;
?>

<div class="stats-container">
    <div class="stat-box">
        <h4>Total Test Records</h4>
        <div class="stat-number"><?php echo $totalCount; ?></div>
        <small>All tests (including <?php echo $retestCount; ?> retests)</small>
    </div>
    <div class="stat-box" style="border-left-color:#17a2b8;">
        <h4>Unique Serials</h4>
        <div class="stat-number" style="color:#17a2b8;"><?php echo $uniqueSerialCount; ?></div>
        <small>Individual units tested</small>
    </div>
    <div class="stat-box">
        <h4>Overall Yield (Latest Test)</h4>
        <div class="stat-number" style="color:<?php echo $overallYieldRate>=95?'#28a745':($overallYieldRate>=90?'#ffc107':'#dc3545'); ?>;">
            <?php echo $overallYieldRate; ?>%
        </div>
        <small>PASS: <?php echo $overallPassCount; ?> / FAIL: <?php echo $overallFailCount; ?></small>
    </div>
    <div class="stat-box" style="border-left-color:#28a745;">
        <h4>First Pass Yield (FPY)</h4>
        <div class="stat-number" style="color:<?php echo $fpyRate>=95?'#28a745':($fpyRate>=90?'#ffc107':'#dc3545'); ?>;">
            <?php echo $fpyRate; ?>%
        </div>
        <small>PASS: <?php echo $fpyPassCount; ?> / FAIL: <?php echo $fpyFailCount; ?></small>
    </div>
    <div class="stat-box">
        <h4>Part Numbers</h4>
        <div class="stat-number"><?php echo count($allPartNumbers); ?></div>
        <small>unique types</small>
    </div>
    <?php if (!empty($overallDefectTypes)): ?>
    <div class="stat-box">
        <h4>Current Defect Types</h4>
        <div class="stat-number"><?php echo count($overallDefectTypes); ?></div>
        <small>in failed units</small>
    </div>
    <?php endif; ?>
    <?php if ($isLoggedIn): ?>
    <div class="stat-box" style="border-left-color:#28a745;">
        <h4>Data Limit</h4>
        <div class="stat-number" style="color:#28a745;">&#8734;</div>
        <small>Unlimited (Authenticated)</small>
    </div>
    <?php else: ?>
    <div class="stat-box" style="border-left-color:#ffc107;">
        <h4>Data Limit</h4>
        <div class="stat-number" style="color:#ffc107;">200</div>
        <small>Max records (Guest)</small>
    </div>
    <?php endif; ?>
</div>

<div style="background:linear-gradient(135deg,#667eea 0%,#764ba2 100%);color:white;padding:20px;border-radius:8px;margin:20px 0;">
    <h3 style="color:white;margin-top:0;">Yield Comparison Analysis</h3>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:15px;">
        <div style="background:rgba(255,255,255,0.2);padding:15px;border-radius:8px;">
            <div style="font-size:14px;opacity:0.9;">First Pass Yield (FPY)</div>
            <div style="font-size:32px;font-weight:bold;"><?php echo $fpyRate; ?>%</div>
            <div style="font-size:12px;opacity:0.8;">First test results only</div>
        </div>
        <div style="background:rgba(255,255,255,0.2);padding:15px;border-radius:8px;">
            <div style="font-size:14px;opacity:0.9;">Overall Yield</div>
            <div style="font-size:32px;font-weight:bold;"><?php echo $overallYieldRate; ?>%</div>
            <div style="font-size:12px;opacity:0.8;">Latest test results</div>
        </div>
        <div style="background:rgba(255,255,255,0.2);padding:15px;border-radius:8px;">
            <div style="font-size:14px;opacity:0.9;">Yield Improvement</div>
            <div style="font-size:32px;font-weight:bold;"><?php echo round($overallYieldRate-$fpyRate,2); ?>%</div>
            <div style="font-size:12px;opacity:0.8;">Gain from retests</div>
        </div>
        <div style="background:rgba(255,255,255,0.2);padding:15px;border-radius:8px;">
            <div style="font-size:14px;opacity:0.9;">Retest Rate</div>
            <div style="font-size:32px;font-weight:bold;"><?php echo $uniqueSerialCount>0?round(($retestCount/$uniqueSerialCount)*100,2):0; ?>%</div>
            <div style="font-size:12px;opacity:0.8;"><?php echo $retestCount; ?> retests</div>
        </div>
    </div>
</div>

<?php if (count($overallPartNumberStats) > 1): ?>
<h3>Part Number Performance Summary</h3>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:15px;margin:20px 0;">
    <?php foreach ($overallPartNumberStats as $pn => $ovStats):
        $ovTotal       = $ovStats['TOTAL'];
        $ovPassRate    = $ovTotal>0 ? round(($ovStats['PASS']/$ovTotal)*100,2) : 0;
        $fpyPN         = isset($fpyStats[$pn]) ? $fpyStats[$pn] : ['PASS'=>0,'FAIL'=>0,'TOTAL'=>0];
        $fpyTotal      = $fpyPN['TOTAL'];
        $fpyPNPassRate = $fpyTotal>0 ? round(($fpyPN['PASS']/$fpyTotal)*100,2) : 0;
        $colors        = getPartNumberColor($pn, $allPartNumbers);
    ?>
    <div class="stat-box" style="border-left-color:<?php echo $colors['border']; ?>;">
        <h4 style="color:<?php echo $colors['border']; ?>;"><?php echo htmlspecialchars($pn); ?></h4>
        <div style="background:#f8f9fa;padding:10px;border-radius:5px;margin:10px 0;">
            <div style="font-weight:bold;color:#007cba;margin-bottom:5px;">Overall Yield: <?php echo $ovPassRate; ?>%</div>
            <div style="display:flex;justify-content:space-between;font-size:13px;">
                <span>Unique: <?php echo $ovTotal; ?></span>
                <span style="color:#28a745;">PASS: <?php echo $ovStats['PASS']; ?></span>
                <span style="color:#dc3545;">FAIL: <?php echo $ovStats['FAIL']; ?></span>
            </div>
        </div>
        <div style="background:#e9ecef;padding:10px;border-radius:5px;">
            <div style="font-weight:bold;color:#28a745;margin-bottom:5px;">FPY: <?php echo $fpyPNPassRate; ?>%</div>
            <div style="display:flex;justify-content:space-between;font-size:13px;">
                <span>First: <?php echo $fpyTotal; ?></span>
                <span style="color:#28a745;">PASS: <?php echo $fpyPN['PASS']; ?></span>
                <span style="color:#dc3545;">FAIL: <?php echo $fpyPN['FAIL']; ?></span>
            </div>
        </div>
        <div style="font-size:12px;margin-top:10px;padding-top:10px;border-top:1px solid #ddd;">
            Improvement: <strong style="color:<?php echo ($ovPassRate-$fpyPNPassRate)>=0?'#28a745':'#dc3545'; ?>;">
                <?php echo round($ovPassRate-$fpyPNPassRate,2); ?>%
            </strong>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!empty($overallDefectTypes)): ?>
<h3>Current Defect Type Distribution (Failed Units - Latest Test)</h3>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:10px;margin:20px 0;">
    <?php arsort($overallDefectTypes); foreach ($overallDefectTypes as $type => $cnt):
        $pct = $overallFailCount>0 ? round(($cnt/$overallFailCount)*100,2) : 0; ?>
    <div class="stat-box" style="border-left-color:#dc3545;">
        <strong><?php echo htmlspecialchars($type); ?></strong><br>
        <span style="font-size:18px;color:#dc3545;"><?php echo $cnt; ?> units</span><br>
        <small style="color:#666;"><?php echo $pct; ?>% of failed units</small>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!empty($fpyDefectTypes)): ?>
<h3>FPY Defect Type Distribution (First Test Failures Only)</h3>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:10px;margin:20px 0;">
    <?php arsort($fpyDefectTypes); foreach ($fpyDefectTypes as $type => $cnt):
        $pct = $fpyFailCount>0 ? round(($cnt/$fpyFailCount)*100,2) : 0; ?>
    <div class="stat-box" style="border-left-color:#dc3545;">
        <strong><?php echo htmlspecialchars($type); ?></strong><br>
        <span style="font-size:18px;color:#dc3545;"><?php echo $cnt; ?> failures</span><br>
        <small style="color:#666;"><?php echo $pct; ?>% of FPY failures</small>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (count($allPartNumbers) > 1): ?>
<div class="part-number-legend">
    <strong>Part Number Color Legend:</strong><br>
    <?php foreach ($allPartNumbers as $pn):
        $colors = getPartNumberColor($pn, $allPartNumbers); ?>
    <span class="legend-item" style="background:<?php echo $colors['background']; ?>;color:white;">
        <?php echo htmlspecialchars($pn); ?>
    </span>
    <?php endforeach; ?>
</div>

<div class="chart-container">
    <div class="chart-title">Part Number Distribution</div>
    <div class="chart-info">Click on chart to filter by Part Number</div>
    <div class="chart-wrapper" style="height:400px;"><canvas id="partNumberChart"></canvas></div>
</div>
<script>
const totalOverallPassCount = <?php echo $overallPassCount; ?>;
const totalOverallFailCount = <?php echo $overallFailCount; ?>;
const totalUniqueSerials = <?php echo $uniqueSerialCount; ?>;
const calculatedOverallYield = totalUniqueSerials > 0 ? Number(((totalOverallPassCount/totalUniqueSerials)*100).toFixed(2)) : 0;
const partNumberData = <?php echo json_encode($overallPartNumberStats); ?>;
const allPartNumbers = <?php echo json_encode($allPartNumbers); ?>;

function getPartNumberColors(pns) {
    return pns.map((pn,i) => {
        const hue = (200 + i*(360/Math.max(pns.length,1))) % 360;
        return { background:`hsla(${hue},70%,50%,0.8)`, border:`hsla(${hue},70%,40%,1)` };
    });
}

const partNumberCtx = document.getElementById('partNumberChart').getContext('2d');
const partNumberColors = getPartNumberColors(allPartNumbers);
const partNumberLabels=[], partNumberValues=[], partNumberBg=[], partNumberBorder=[], partNumberYields=[];

allPartNumbers.forEach((pn,i) => {
    const pass=partNumberData[pn].PASS||0, fail=partNumberData[pn].FAIL||0, total=pass+fail;
    const yld=total>0?Number((pass/total*100).toFixed(1)):0;
    partNumberLabels.push(`${pn} (${yld}%)`);
    partNumberValues.push(total);
    partNumberYields.push({partNumber:pn,yield:yld,pass,fail,total});
    partNumberBg.push(partNumberColors[i].background);
    partNumberBorder.push(partNumberColors[i].border);
});

new Chart(partNumberCtx, {
    type:'doughnut',
    data:{labels:partNumberLabels,datasets:[{data:partNumberValues,backgroundColor:partNumberBg,borderColor:partNumberBorder,borderWidth:2}]},
    options:{
        responsive:true,maintainAspectRatio:false,
        plugins:{
            title:{display:true,text:`Average Part Number Yield: ${(partNumberYields.reduce((s,i)=>s+i.yield,0)/partNumberYields.length).toFixed(1)}%`,font:{size:16,weight:'bold'},color:'#333'},
            legend:{position:'right'},
            tooltip:{callbacks:{
                title:(items)=>`Part Number: ${partNumberYields[items[0].dataIndex].partNumber} - Yield: ${partNumberYields[items[0].dataIndex].yield}%`,
                label:(ctx)=>{const d=partNumberYields[ctx.dataIndex];return[`Total Records: ${d.total}`,`✅ PASS: ${d.pass} (${d.yield}%)`,`❌ FAIL: ${d.fail} (${(100-d.yield).toFixed(1)}%)`];},
                afterLabel:(ctx)=>{const d=partNumberYields[ctx.dataIndex];return['','Quality Assessment:',d.yield>=95?'✅ Excellent (≥95%)':d.yield>=90?'⚠️ Good (≥90%)':d.yield>=80?'������ Fair (≥80%)':'❌ Needs Improvement (<80%)','',`Comparison to Overall: ${d.yield>calculatedOverallYield?'+':''}${(d.yield-calculatedOverallYield).toFixed(1)}%`];},
                footer:()=>'Click to filter by this Part Number'
            },backgroundColor:'rgba(0,0,0,0.8)',titleColor:'#fff',bodyColor:'#fff',footerColor:'#fff'}
        },
        onClick:(event,elements)=>{
            if(elements&&elements.length>0){
                const url=new URL(window.location);
                url.searchParams.set('pn_pattern',allPartNumbers[elements[0].index]);
                const p=new URLSearchParams(window.location.search);
                ['serial_pattern','start_date','end_date','start_time','end_time','tester_filter','software_name_filter'].forEach(k=>{if(p.get(k))url.searchParams.set(k,p.get(k));});
                window.open(url.toString(),'_blank');
            }
        },
        onHover:(event,elements)=>{event.native.target.style.cursor=elements.length>0?'pointer':'default';}
    }
});
</script>
<?php endif; ?>

<?php if (count($dailyStats) > 0): ?>
<div class="chart-container">
    <div class="chart-title">Daily Analysis by Part Number</div>
    <div class="chart-info">Click on chart to drill down to that day</div>
    <div class="chart-wrapper"><canvas id="dailyChart"></canvas></div>
</div>
<script>
(function(){
    const dailyData=<?php echo json_encode($dailyStats); ?>;
    const dailyPartNumbers=<?php echo json_encode($allPartNumbers); ?>;
    const dailyLabels=Object.keys(dailyData);
    if(!dailyLabels.length||!dailyPartNumbers.length) return;

    function getDailyColors(pns){
        return pns.map((pn,i)=>{const hue=(200+i*(360/Math.max(pns.length,1)))%360;return{background:`hsla(${hue},70%,50%,0.8)`,border:`hsla(${hue},70%,40%,1)`};});
    }

    const dailyYieldInfo=dailyLabels.map(date=>{
        let tp=0,tf=0;const pnY={};
        dailyPartNumbers.forEach(pn=>{
            const d=((dailyData[date]||{})[pn])||{PASS:0,FAIL:0};
            const t=d.PASS+d.FAIL;
            pnY[pn]={pass:d.PASS,fail:d.FAIL,total:t,yield:t>0?Number((d.PASS/t*100).toFixed(1)):0};
            tp+=d.PASS;tf+=d.FAIL;
        });
        const tot=tp+tf;
        return{date,totalPass:tp,totalFail:tf,totalRecords:tot,yield:tot>0?Number((tp/tot*100).toFixed(1)):0,partNumbers:pnY};
    });

    const datasets=[];
    const pc=getDailyColors(dailyPartNumbers);
    dailyPartNumbers.forEach((pn,i)=>{
        const passData=dailyLabels.map(d=>((dailyData[d]||{})[pn]||{PASS:0}).PASS||0);
        const failData=dailyLabels.map(d=>((dailyData[d]||{})[pn]||{FAIL:0}).FAIL||0);
        if(passData.some(v=>v>0)||failData.some(v=>v>0)){
            datasets.push({label:pn+' (PASS)',data:passData,backgroundColor:pc[i].background.replace('0.8','0.7'),borderColor:pc[i].border,borderWidth:1,stack:pn,type:'bar'});
            datasets.push({label:pn+' (FAIL)',data:failData,backgroundColor:pc[i].background.replace('0.8','0.4'),borderColor:pc[i].border,borderWidth:1,stack:pn,type:'bar'});
        }
    });

    new Chart(document.getElementById('dailyChart').getContext('2d'),{
        type:'bar',
        data:{labels:dailyLabels.map((d,i)=>{try{const dt=new Date(d+'T00:00:00');return dt.toLocaleDateString('en-US',{month:'short',day:'numeric'})+` (${dailyYieldInfo[i].yield}%)`;}catch(e){return d;}}),datasets},
        options:{
            responsive:true,maintainAspectRatio:false,
            interaction:{intersect:false,mode:'index'},
            plugins:{
                title:{display:true,text:(()=>{const v=dailyYieldInfo.filter(d=>d.totalRecords>0);return v.length>0?`Daily Analysis - Average Daily Yield: ${(v.reduce((s,d)=>s+d.yield,0)/v.length).toFixed(1)}%`:'Daily Analysis by Part Number';})(),font:{size:16,weight:'bold'},color:'#333'},
                legend:{display:true,position:'top',labels:{font:{size:10}}},
                tooltip:{callbacks:{
                    title:(items)=>{if(!items.length)return'';const i=items[0].dataIndex;const y=dailyYieldInfo[i];return`Date: ${y.date} - Daily Yield: ${y.yield}%`;},
                    label:(ctx)=>{const v=ctx.parsed.y;return v>0?`${ctx.dataset.label}: ${v} records`:null;},
                    afterLabel:(ctx)=>{const pn=ctx.dataset.label.split(' (')[0];const i=ctx.dataIndex;const p=dailyYieldInfo[i].partNumbers[pn];return p&&p.total>0?[`${pn} Total: ${p.total}`,`${pn} Yield: ${p.yield}%`]:'';},
                },backgroundColor:'rgba(0,0,0,0.8)',titleColor:'#fff',bodyColor:'#fff',filter:(t)=>t.parsed.y>0}
            },
            scales:{x:{stacked:true,ticks:{maxRotation:45,font:{size:10}}},y:{stacked:true,beginAtZero:true,title:{display:true,text:'Number of Records'}}},
            onClick:(event,elements)=>{
                if(elements&&elements.length>0){
                    const url=new URL(window.location);
                    url.searchParams.set('start_date',dailyLabels[elements[0].dataIndex]);
                    url.searchParams.set('end_date',dailyLabels[elements[0].dataIndex]);
                    window.open(url.toString(),'_blank');
                }
            }
        }
    });
})();
</script>
<?php endif; ?>

<?php
// Tester Performance Section (unchanged from original)
$testerStats      = array();
$testerDefectTypes= array();
$allTesters       = array();
$testerNestStats  = array();

foreach ($results as $row) {
    $testerID  = $row['testerID'] ?? 'Unknown';
    $rawNest   = trim($row['nest_id'] ?? '');
    $nestLabel = !empty($rawNest) ? preg_replace('/^(Nest)\s*(\d+)$/i','Nest $2',$rawNest) : 'Unknown Nest';

    if (!in_array($testerID,$allTesters)) $allTesters[]=$testerID;

    if (!isset($testerStats[$testerID])) {
        $testerStats[$testerID]       = ['PASS'=>0,'FAIL'=>0];
        $testerDefectTypes[$testerID] = array();
        $testerNestStats[$testerID]   = array();
    }
    if (!isset($testerNestStats[$testerID][$nestLabel])) $testerNestStats[$testerID][$nestLabel]=['PASS'=>0,'FAIL'=>0];

    if ($row['status_value']=='PASS') { $testerStats[$testerID]['PASS']++; $testerNestStats[$testerID][$nestLabel]['PASS']++; }
    elseif ($row['status_value']=='FAIL') {
        $testerStats[$testerID]['FAIL']++;
        $testerNestStats[$testerID][$nestLabel]['FAIL']++;
        if (!empty($row['defect_type_text'])) {
            $dt = $row['defect_type_text'];
            $testerDefectTypes[$testerID][$dt] = ($testerDefectTypes[$testerID][$dt]??0)+1;
        }
    }
}
?>

<?php if (count($testerStats) > 0): ?>
    <?php if ($isLoggedIn): ?>
        <div class="logout-section">
            <span>&#9989; Authenticated Access</span>
            <a href="?logout=1<?php
                $p = $_GET; unset($p['logout']);
                if (!empty($p)) echo '&'.http_build_query($p);
            ?>" class="logout-btn" onclick="return confirm('Are you sure you want to logout?')">Logout</a>
        </div>

        <h3>Tester Performance Summary</h3>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:15px;margin:20px 0;">
        <?php foreach ($testerStats as $testerID => $stats):
            $total    = $stats['PASS']+$stats['FAIL'];
            $passRate = $total>0 ? round(($stats['PASS']/$total)*100,2) : 0;
            $borderColor = $passRate>=95?'#28a745':($passRate>=90?'#ffc107':'#dc3545');
            $testerName  = getTesterName($testerID, $softwareNameFilter);
            $nestData    = $testerNestStats[$testerID] ?? [];
            ksort($nestData);
        ?>
            <div class="stat-box"
                 style="border-left-color:<?php echo $borderColor; ?>;cursor:pointer;transition:all 0.3s;"
                 onclick="openTesterDetails('<?php echo htmlspecialchars($testerID,ENT_QUOTES); ?>')"
                 onmouseover="this.style.transform='translateY(-2px)';this.style.boxShadow='0 4px 8px rgba(0,0,0,0.15)';"
                 onmouseout="this.style.transform='translateY(0)';this.style.boxShadow='none';">

                <h4 style="color:<?php echo $borderColor; ?>;"><?php echo htmlspecialchars($testerName); ?></h4>
                <div style="font-size:11px;color:#666;margin-bottom:5px;">DESC: <?php echo htmlspecialchars(getTesterDescription($testerID)); ?></div>

                <div style="display:flex;justify-content:space-between;margin:5px 0;">
                    <span>Total: <strong><?php echo $total; ?></strong></span>
                    <span>Yield: <strong style="color:<?php echo $passRate>=95?'#28a745':($passRate>=90?'#ffc107':'#dc3545'); ?>;"><?php echo $passRate; ?>%</strong></span>
                </div>
                <div style="display:flex;justify-content:space-between;font-size:14px;margin-bottom:8px;">
                    <span style="color:#28a745;">PASS: <?php echo $stats['PASS']; ?></span>
                    <span style="color:#dc3545;">FAIL: <?php echo $stats['FAIL']; ?></span>
                </div>

                <?php if ($showNest && !empty($nestData)): ?>
                <div class="nest-breakdown">
                    <div style="font-size:11px;font-weight:bold;color:#555;margin-bottom:4px;text-transform:uppercase;letter-spacing:0.5px;">Nest Breakdown</div>
                    <?php foreach ($nestData as $nl => $nc):
                        $nt = $nc['PASS']+$nc['FAIL'];
                        $npr = $nt>0?round(($nc['PASS']/$nt)*100,1):0;
                        $nbs = getNestBadgeStyle($nl);
                        $nyc = $npr>=95?'#28a745':($npr>=90?'#e6a817':'#dc3545');
                    ?>
                    <div class="nest-breakdown-row">
                        <span><span class="nest-badge" style="<?php echo $nbs; ?>"><?php echo htmlspecialchars($nl); ?></span></span>
                        <span style="font-size:12px;">
                            <span style="color:#28a745;"><?php echo $nc['PASS']; ?>P</span> /
                            <span style="color:#dc3545;"><?php echo $nc['FAIL']; ?>F</span> |
                            <strong style="color:<?php echo $nyc; ?>;"><?php echo $npr; ?>%</strong>
                        </span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <div style="padding-top:8px;border-top:1px solid #ddd;font-size:11px;color:#666;margin-top:8px;">
                    <?php if ($passRate>=95) echo '&#9989; Excellent Performance'; elseif ($passRate>=90) echo '&#9888;&#65039; Good Performance'; else echo '&#10060; Needs Attention'; ?>
                </div>
                <div style="text-align:center;margin-top:8px;font-size:11px;color:#007cba;">Click to view details</div>
            </div>
        <?php endforeach; ?>
        </div>

        <script>
        function openTesterDetails(testerID) {
            const url = new URL(window.location);
            url.searchParams.set('tester_filter', testerID);
            const p = new URLSearchParams(window.location.search);
            ['serial_pattern','pn_pattern','defect_type','start_date','end_date','start_time','end_time','status_filter','software_name_filter'].forEach(k => { if(p.get(k)) url.searchParams.set(k, p.get(k)); });
            window.open(url.toString(), '_blank');
        }
        function openDefectTypeDetails(testerID, defectType) {
            const url = new URL(window.location);
            url.searchParams.set('tester_filter', testerID);
            url.searchParams.set('defect_type', defectType);
            url.searchParams.set('status_filter', 'FAIL');
            const p = new URLSearchParams(window.location.search);
            ['start_date','end_date','start_time','end_time','software_name_filter'].forEach(k => { if(p.get(k)) url.searchParams.set(k, p.get(k)); });
            window.open(url.toString(), '_blank');
        }
        </script>

        <?php
        $validTesters = array_filter($testerStats, function($s){ return ($s['PASS']+$s['FAIL'])>0; });
        if (count($validTesters) > 0) {
            $avgTesterYield=0;
            foreach($validTesters as $s){$t=$s['PASS']+$s['FAIL'];$avgTesterYield+=($s['PASS']/$t)*100;}
            $avgTesterYield=round($avgTesterYield/count($validTesters),2);
        ?>
        <div style="background:#e7f3ff;padding:15px;border-radius:5px;margin:10px 0;border-left:4px solid #007cba;">
            <strong>Average Tester Yield:</strong>
            <span style="font-size:20px;color:<?php echo $avgTesterYield>=95?'#28a745':($avgTesterYield>=90?'#ffc107':'#dc3545'); ?>;font-weight:bold;">
                <?php echo $avgTesterYield; ?>%
            </span>
            <span style="margin-left:15px;color:#666;">(<?php echo count($validTesters); ?> testers active)</span>
        </div>
        <?php } ?>

        <?php if (!empty($testerDefectTypes) && array_filter($testerDefectTypes)): ?>
        <h3 style="margin-top:30px;">Defect Type Analysis by Test Station</h3>
        <div style="background:#fff5f5;padding:20px;border-radius:8px;margin:20px 0;border:1px solid #ffcccc;">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(600px,1fr));gap:20px;">
        <?php $chartIndex=0; foreach ($testerDefectTypes as $testerID => $defects): ?>
            <?php if (!empty($defects)):
                $testerName       = getTesterName($testerID, $softwareNameFilter);
                $testerTotal      = $testerStats[$testerID]['PASS']+$testerStats[$testerID]['FAIL'];
                $testerFailTotal  = $testerStats[$testerID]['FAIL'];
                arsort($defects);
                $chartIndex++;
            ?>
            <div style="background:white;padding:20px;margin-bottom:20px;border-radius:8px;border-left:4px solid #dc3545;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px;">
                    <h4 style="margin:0;color:#dc3545;"><?php echo htmlspecialchars($testerName); ?></h4>
                    <span style="font-size:12px;color:#666;">Total Failures: <strong style="color:#dc3545;"><?php echo $testerFailTotal; ?></strong> / <?php echo $testerTotal; ?></span>
                </div>
                <div style="font-size:11px;color:#999;margin-bottom:15px;">Tester ID: <?php echo htmlspecialchars($testerID); ?> | <?php echo count($defects); ?> unique defect types | Click to view details</div>
                <div class="chart-wrapper" style="height:400px;position:relative;">
                    <canvas id="defectChart<?php echo $chartIndex; ?>"></canvas>
                </div>
            </div>
            <script>
            (function(){
                const ctx=document.getElementById('defectChart<?php echo $chartIndex; ?>').getContext('2d');
                const defectData=<?php echo json_encode($defects); ?>;
                const testerID='<?php echo htmlspecialchars($testerID,ENT_QUOTES); ?>';
                const testerName='<?php echo htmlspecialchars($testerName,ENT_QUOTES); ?>';
                const totalFails=<?php echo $testerFailTotal; ?>;
                const labels=Object.keys(defectData), values=Object.values(defectData);
                const percentages=values.map(v=>((v/totalFails)*100).toFixed(1));
                const colors=labels.map((l,i)=>`hsla(${(i*30)%360},70%,50%,0.8)`);
                const borderColors=labels.map((l,i)=>`hsla(${(i*30)%360},70%,40%,1)`);
                new Chart(ctx,{
                    type:'pie',
                    data:{labels,datasets:[{data:values,backgroundColor:colors,borderColor:borderColors,borderWidth:2}]},
                    options:{
                        responsive:true,maintainAspectRatio:false,
                        plugins:{
                            title:{display:true,text:testerName+' - Defect Type Distribution',font:{size:16,weight:'bold'},color:'#dc3545'},
                            legend:{display:true,position:'right',labels:{font:{size:12},generateLabels:(chart)=>chart.data.labels.map((l,i)=>({text:`${l}: ${values[i]} (${percentages[i]}%)`,fillStyle:colors[i],strokeStyle:borderColors[i],lineWidth:2,hidden:false,index:i}))}},
                            tooltip:{callbacks:{
                                title:(items)=>'Defect: '+labels[items[0].dataIndex],
                                label:(ctx)=>[`Occurrences: ${ctx.parsed} times`,`Percentage: ${percentages[ctx.dataIndex]}%`,`Tester: ${testerName}`],
                                footer:()=>'Click to view detailed records'
                            },backgroundColor:'rgba(0,0,0,0.8)',titleColor:'#fff',bodyColor:'#fff',footerColor:'#ffc107'}
                        },
                        onClick:(event,elements)=>{if(elements&&elements.length>0) openDefectTypeDetails(testerID,labels[elements[0].index]);},
                        onHover:(event,elements)=>{event.native.target.style.cursor=elements.length>0?'pointer':'default';}
                    }
                });
            })();
            </script>
            <?php endif; ?>
        <?php endforeach; ?>
        </div></div>
        <?php endif; ?>

    <?php else: ?>
        <div class="locked-section">
            <div class="locked-icon">&#128274;</div>
            <h3>Restricted Access</h3>
            <p style="color:#666;margin:15px 0;">This section requires authentication to view detailed tester performance.</p>
            <button class="unlock-btn" onclick="showLoginModal()">Click to Unlock</button>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- RESULTS TABLE -->
<h2>Search Results (<?php echo $totalCount; ?> records)</h2>
<div style="overflow-x:auto;">
    <table>
        <thead>
            <tr>
                <th>No.</th>
                <th>Serial</th>
                <th>Part Number</th>
                <th>Tester ID</th>
                <?php if ($showNest): ?><th>Nest</th><?php endif; ?>
                <th>Software Name</th>
                <th>Software Version</th>
                <th>Date Time</th>
                <th>Status</th>
                <th>Defect Type</th>
                <th>TestCycleTime</th>
            </tr>
        </thead>
        <tbody>
        <?php $rowNumber=1; foreach ($results as $row):
            $rawNest   = trim($row['nest_id'] ?? '');
            $nestLabel = !empty($rawNest) ? preg_replace('/^(Nest)\s*(\d+)$/i','Nest $2',$rawNest) : '';
            $badgeStyle= getNestBadgeStyle($nestLabel);
            $swName    = $row['softwareName'] ?? '';
            $swBadgeClass = getSoftwareBadgeClass($swName);
        ?>
        <tr>
            <td><?php echo $rowNumber++; ?></td>
            <td>
                <a href="javascript:void(0);" class="serial-link"
                   onclick="openXMLViewer(<?php echo htmlspecialchars($row['record_input_id']); ?>,'<?php echo htmlspecialchars($row['Serial'],ENT_QUOTES); ?>')">
                    <?php echo htmlspecialchars($row['Serial']); ?>
                    <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M15.5 14h-.79l-.28-.27A6.471 6.471 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z"/>
                    </svg>
                </a>
            </td>
            <td><strong style="color:#007cba;"><?php echo htmlspecialchars($row['Material']); ?></strong></td>
            <td><?php echo htmlspecialchars($row['testerID']); ?></td>
            <?php if ($showNest): ?>
            <td style="text-align:center;white-space:nowrap;">
                <?php if (!empty($nestLabel)): ?>
                    <span class="nest-badge" style="<?php echo $badgeStyle; ?>"><?php echo htmlspecialchars($nestLabel); ?></span>
                <?php else: ?>
                    <span style="color:#bbb;font-size:12px;">—</span>
                <?php endif; ?>
            </td>
            <?php endif; ?>
            <td>
                <?php if (!empty($swName)): ?>
                    <?php echo htmlspecialchars($swName); ?>
                <?php else: ?>
                    —
                <?php endif; ?>
            </td>
            <td><?php echo htmlspecialchars($row['softwareRev']); ?></td>
            <td><?php echo htmlspecialchars($row['dtime_stamp']); ?></td>
            <td><span class="<?php echo strtolower($row['status_value']); ?>"><?php echo htmlspecialchars($row['status_value']); ?></span></td>
            <td><?php echo htmlspecialchars($row['defect_type_text'] ?? 'N/A'); ?></td>
            <td><?php echo htmlspecialchars($row['test_time']); ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

        <?php else: ?>
            <div class="no-results">
                <h3>No Results Found</h3>
                <p>ไม่พบข้อมูลที่ตรงกับเงื่อนไขการค้นหา กรุณาลองปรับเงื่อนไขใหม่</p>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div><!-- end .container -->

<script>
// ====== Product Level Switcher ======
function onProductLevelChange(val) {
    const badge = document.getElementById('productBadge');
    const note  = document.getElementById('pcaNote');
    badge.textContent = val;
    badge.className = 'product-badge ' + (val === 'PCA' ? 'product-badge-pca' : 'product-badge-hla');
    note.style.display = val === 'PCA' ? 'inline' : 'none';
}
// init on page load
(function(){ onProductLevelChange(document.getElementById('product_level_ui').value); })();

// ====== Dropdown: parse composite value "3100587|Pre Test" ======
document.getElementById('tester_filter_ui').addEventListener('change', function() {
    const val = this.value;
    if (val.includes('|')) {
        const parts = val.split('|');
        document.getElementById('tester_filter').value        = parts[0];
        document.getElementById('software_name_filter').value = parts[1];
    } else {
        document.getElementById('tester_filter').value        = val;
        document.getElementById('software_name_filter').value = '';
    }
});

// ====== Loading overlay — skip for export links ======
document.getElementById('searchForm').addEventListener('submit', function() {
    const fd = new FormData(this);
    let has = false;
    for (let [k,v] of fd.entries()) {
        if (v && k !== 'start_time' && k !== 'end_time' && k !== 'product_level') { has = true; break; }
    }
    if (has) document.getElementById('loadingOverlay').classList.add('active');
});

document.querySelectorAll('a[data-export]').forEach(function(link) {
    link.addEventListener('click', function(e) { e.stopPropagation(); });
});

window.addEventListener('load', function() { document.getElementById('loadingOverlay').classList.remove('active'); });

// ====== Quick date buttons ======
function clearForm() {
    ['serial_pattern','pn_pattern','defect_type','start_date','end_date'].forEach(id => { document.getElementById(id).value=''; });
    document.getElementById('start_time').value='08:00';
    document.getElementById('end_time').value='20:00';
    document.getElementById('tester_filter').value='';
    document.getElementById('tester_filter_ui').value='';
    document.getElementById('software_name_filter').value='';
}
function setToday() {
    const t = new Date().toISOString().split('T')[0];
    document.getElementById('start_date').value=t;
    document.getElementById('end_date').value=t;
    document.getElementById('start_time').value='08:00';
    document.getElementById('end_time').value='20:00';
}
function setYesterday() {
    const today=new Date(), yest=new Date(today); yest.setDate(yest.getDate()-1);
    document.getElementById('start_date').value=yest.toISOString().split('T')[0];
    document.getElementById('end_date').value=today.toISOString().split('T')[0];
    document.getElementById('start_time').value='08:00';
    document.getElementById('end_time').value='08:00';
}
function setThisWeek() {
    const today=new Date();
    const first=new Date(today); first.setDate(today.getDate()-today.getDay());
    const last=new Date(today);  last.setDate(today.getDate()-today.getDay()+6);
    document.getElementById('start_date').value=first.toISOString().split('T')[0];
    document.getElementById('end_date').value=last.toISOString().split('T')[0];
    document.getElementById('start_time').value='08:00';
    document.getElementById('end_time').value='20:00';
}
function setThisMonth() {
    const today=new Date();
    const first=new Date(today.getFullYear(),today.getMonth(),1);
    const last=new Date(today.getFullYear(),today.getMonth()+1,0);
    document.getElementById('start_date').value=first.toISOString().split('T')[0];
    document.getElementById('end_date').value=last.toISOString().split('T')[0];
    document.getElementById('start_time').value='08:00';
    document.getElementById('end_time').value='20:00';
}

// ====== Login modal ======
function showLoginModal() { document.getElementById('loginModal').classList.add('active'); setTimeout(()=>document.getElementById('password').focus(),100); }
function hideLoginModal() { document.getElementById('loginModal').classList.remove('active'); }
document.getElementById('loginModal').addEventListener('click', function(e){ if(e.target===this) hideLoginModal(); });
document.addEventListener('keydown', function(e){ if(e.key==='Escape'&&document.getElementById('loginModal').classList.contains('active')) hideLoginModal(); });
<?php if (isset($loginError)): ?>
window.addEventListener('load', function(){ showLoginModal(); });
<?php endif; ?>

// ====== XML viewer popup ======
function openXMLViewer(recordId, serial) {
    const url='view_xml.php?id='+encodeURIComponent(recordId)+'&serial='+encodeURIComponent(serial);
    const w=Math.min(1400,screen.width-100), h=Math.min(900,screen.height-100);
    window.open(url,'XMLViewer_'+recordId,`width=${w},height=${h},left=${(screen.width-w)/2},top=${(screen.height-h)/2},resizable=yes,scrollbars=yes`);
}
</script>
</body>
</html>