<?php
/** Author : Arthit P 2025; Test Engineering
 * PHP Code สำหรับดึงข้อมูล XML จาก MSSQL Database
 * พร้อม Search Box และ Date Range Filter และ Daily Chart
 * Modified to read data directly from XML column
 * Modified: Added Nest ID display for US MODEM TEST station
 */

session_start();

$enableAccess = 1;

if ($enableAccess == 1 )
{
    $_SESSION['tester_access'] = true;
    $isLoggedIn = true;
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

$serverName = "SQL205\PSQL205";
$connectionInfo = array(
    "Database" => "KETL_Tester",
    "UID" => "TesterFullAccess",
    "PWD" => "Tester2Full!",
    "CharacterSet" => "UTF-8",
    "ReturnDatesAsStrings" => true
);

$serialPattern = isset($_GET['serial_pattern']) ? $_GET['serial_pattern'] : '';
$pnPattern     = isset($_GET['pn_pattern'])     ? $_GET['pn_pattern']     : '';
$defect_type   = isset($_GET['defect_type'])    ? $_GET['defect_type']    : '';
$startDate     = isset($_GET['start_date'])     ? $_GET['start_date']     : '';
$endDate       = isset($_GET['end_date'])       ? $_GET['end_date']       : '';
$startTime     = isset($_GET['start_time'])     ? $_GET['start_time']     : '08:00';
$endTime       = isset($_GET['end_time'])       ? $_GET['end_time']       : '20:00';
$statusFilter  = isset($_GET['status_filter'])  ? $_GET['status_filter']  : '';
$testerFilter  = isset($_GET['tester_filter'])  ? $_GET['tester_filter']  : '';
$showResults   = !empty($serialPattern) || !empty($pnPattern) || !empty($defect_type)
              || !empty($startDate) || !empty($endDate) || !empty($statusFilter) || !empty($testerFilter);

// แสดง Nest ID เฉพาะเมื่อเลือก US MODEM TEST (prefix 3100386)
$showNest = (strpos($testerFilter, '3100386') === 0);

// ======================================================================
// ฟังก์ชันแปลง XML → array  (เพิ่มการดึง nest_id)
// ======================================================================
function parseXMLData($xmlString) {
    if (empty($xmlString)) return null;

    try {
        if (!mb_check_encoding($xmlString, 'UTF-8')) {
            $xmlString = mb_convert_encoding($xmlString, 'UTF-8', 'auto');
        }
        $xmlString = preg_replace('/<\?xml.*?\?>/i', '', $xmlString);
        $xmlString = preg_replace('/xmlns[^=]*="[^"]*"/i', '', $xmlString);
        $xmlString = preg_replace('/xsi:[^=]*="[^"]*"/i', '', $xmlString);

        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlString);

        if ($xml === false) {
            libxml_clear_errors();
            return null;
        }

        $data = array();

        $qr = null;
        if (isset($xml->QualityReport))          $qr = $xml->QualityReport;
        elseif ($xml->getName() == 'QualityReport') $qr = $xml;

        if ($qr !== null) {
            $data['Serial']   = (string)($qr['serialNumber'] ?? $qr->Serial   ?? $xml->Serial   ?? '');
            $data['Material'] = (string)($qr['modelNumber']  ?? $qr->Material ?? $xml->Material ?? '');

            if (isset($qr->Equipment)) {
                $data['testerID']    = (string)($qr->Equipment->TestSystemPartNumber ?? '');
                $data['softwareName'] = (string)($qr->Equipment->TestSoftwareName    ?? '');
                $data['softwareRev']  = (string)($qr->Equipment->TestSoftwareRevision ?? '');
            }

            $data['status_value'] = (string)($xml->Status ?? $qr->Status ?? '');

            if (isset($qr->Outcome)) {
                $outcome = $qr->Outcome;
                $data['defect_type_text'] = (string)($outcome->DefectTypeText  ?? '');
                $data['test_time']        = (string)($outcome->ElapsedTestTime ?? '');
                $data['test_mode']        = (string)($outcome->OperationalMode ?? '');
                if (!empty($outcome->Status)) {
                    $data['status_value'] = (string)$outcome->Status;
                }
            }

            if (isset($qr->ProgressPoint)) {
                $data['dtime_stamp'] = (string)($qr->ProgressPoint->ReportingTime ?? '');
                if (!empty($data['dtime_stamp'])) {
                    try {
                        $dt = new DateTime($data['dtime_stamp']);
                        $data['dtime_stamp'] = $dt->format('Y-m-d H:i:s');
                    } catch (Exception $e) {}
                }
            }

            // ==============================================================
            // NEW: ดึง Nest ID จาก TestResultsArray
            // หา <TR> ที่มี <N>Report Nest ID</N> แล้วเอาค่าจาก <V>
            // ==============================================================
            $data['nest_id'] = '';
            if (isset($qr->TestResultsArray->TR)) {
                foreach ($qr->TestResultsArray->TR as $tr) {
                    if (isset($tr->N) && trim((string)$tr->N) === 'Report Nest ID') {
                        $raw = trim((string)($tr->V ?? ''));
                        // Normalise: "Nest1" → "Nest 1"
                        $data['nest_id'] = preg_replace('/^(Nest)\s*(\d+)$/i', 'Nest $2', $raw);
                        break;
                    }
                }
            }
        }

        if (empty($data['Serial'])       && isset($xml->Serial))   $data['Serial']       = (string)$xml->Serial;
        if (empty($data['Material'])     && isset($xml->Material)) $data['Material']     = (string)$xml->Material;
        if (empty($data['status_value']) && isset($xml->Status))   $data['status_value'] = (string)$xml->Status;

        return $data;

    } catch (Exception $e) {
        error_log("XML Parse Error: " . $e->getMessage());
        return null;
    }
}

// ======================================================================
// helpers
// ======================================================================
function getNestBadgeStyle($nestLabel) {
    if (empty($nestLabel)) return 'background:#e9ecef;color:#666;';
    if (preg_match('/\d+/', $nestLabel, $m)) {
        $map = [
            '1' => 'background:#007cba;color:#fff;',
            '2' => 'background:#9c27b0;color:#fff;',
            '3' => 'background:#e65100;color:#fff;',
            '4' => 'background:#1b5e20;color:#fff;',
        ];
        return $map[$m[0]] ?? 'background:#555;color:#fff;';
    }
    return 'background:#555;color:#fff;';
}

function buildQuery($serialPattern, $pnPattern, $defect_type, $startDate, $endDate, $statusFilter, $testerFilter = '', $startTime = '08:00', $endTime = '20:00', $isLoggedIn = false) {
    $topLimit = $isLoggedIn ? '' : 'TOP (1000)';

    $sql = "SELECT $topLimit 
        id,
        xml,
        dtime_stamp
    FROM DB_Spring_Testshill
    WHERE xml IS NOT NULL AND CAST(xml AS NVARCHAR(MAX)) LIKE '%<QualityReport%'";

    $conditions = array();

    if (!empty($serialPattern)) {
        $serialPattern_escaped = str_replace("'", "''", $serialPattern);
        $conditions[] = "CAST(xml AS NVARCHAR(MAX)) LIKE '%" . $serialPattern_escaped . "%'";
    }
    if (!empty($pnPattern)) {
        $pnPattern_escaped = str_replace("'", "''", $pnPattern);
        $conditions[] = "CAST(xml AS NVARCHAR(MAX)) LIKE '%" . $pnPattern_escaped . "%'";
    }
    if (!empty($defect_type)) {
        $defect_type_escaped = str_replace("'", "''", $defect_type);
        $conditions[] = "CAST(xml AS NVARCHAR(MAX)) LIKE '%<DefectTypeText>%" . $defect_type_escaped . "%</DefectTypeText>%'";
    }
    if (!empty($startDate)) {
        $startDate_escaped = str_replace("'", "''", $startDate);
        $startTime_escaped = str_replace("'", "''", $startTime);
        $conditions[] = "dtime_stamp >= '" . $startDate_escaped . " " . $startTime_escaped . ":00'";
    }
    if (!empty($endDate)) {
        $endDate_escaped = str_replace("'", "''", $endDate);
        $endTime_escaped = str_replace("'", "''", $endTime);
        $conditions[] = "dtime_stamp <= '" . $endDate_escaped . " " . $endTime_escaped . ":59'";
    }
    if (!empty($statusFilter)) {
        $statusFilter_escaped = str_replace("'", "''", $statusFilter);
        $conditions[] = "CAST(xml AS NVARCHAR(MAX)) LIKE '%<Status>" . $statusFilter_escaped . "</Status>%'";
    }
    if (!empty($testerFilter)) {
        $testerFilter_escaped = str_replace("'", "''", $testerFilter);
        $conditions[] = "CAST(xml AS NVARCHAR(MAX)) LIKE '%<TestSystemPartNumber>" . $testerFilter_escaped . "%</TestSystemPartNumber>%'";
    }

    if (!empty($conditions)) {
        $sql .= " AND " . implode(" AND ", $conditions);
    }
    $sql .= " ORDER BY dtime_stamp ASC";
    return $sql;
}

function outputJson($results) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

function outputCsv($results, $filename = 'quality_report.csv') {
    if (empty($results)) return;
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $filename);
    $output = fopen('php://output', 'w');
    fputs($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($output, ['No.', 'Material', 'TesterID', 'Nest ID', 'Serial', 'Date Time', 'Status', 'Defect Type', 'TestCycleTime']);
    $rowNumber = 1;
    foreach ($results as $row) {
        fputcsv($output, [
            $rowNumber++,
            $row['Material']         ?? '',
            $row['testerID']         ?? '',
            $row['nest_id']          ?? '',   // เพิ่ม Nest ID ใน CSV
            $row['Serial']           ?? '',
            $row['dtime_stamp']      ?? '',
            $row['status_value']     ?? '',
            $row['defect_type_text'] ?? '',
            $row['test_time']        ?? ''
        ]);
    }
    fclose($output);
    exit;
}

function getTesterName($testerValue) {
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
        '3100587' => 'EVO PRETEST/POSTTEST',
        '3100588' => 'EVO FINAL CONFIG',
        '3100585' => 'EVO HIPOT',
        '3100584' => 'EVO SOUND TEST'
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
        '3100587' => 'EVO PRETEST/POSTTEST',
        '3100588' => 'EVO FINAL CONFIG',
        '3100585' => 'EVO HIPOT',
        '3100584' => 'EVO SOUND TEST'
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
        'border'     => "hsla($hue, 70%, 40%, 1)"
    ];
}

// ======================================================================
// Export
// ======================================================================
$results = array();

if (isset($_GET['export']) && ($serialPattern || $pnPattern || $defect_type || $startDate || $endDate || $statusFilter || $testerFilter)) {
    $conn = sqlsrv_connect($serverName, $connectionInfo);
    if ($conn === false) die("Connection failed: " . print_r(sqlsrv_errors(), true));

    $sql  = buildQuery($serialPattern, $pnPattern, $defect_type, $startDate, $endDate, $statusFilter, $testerFilter, $startTime, $endTime, $isLoggedIn);
    $stmt = sqlsrv_query($conn, $sql);

    if ($stmt !== false) {
        $exportResults = array();
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $xmlData = parseXMLData($row['xml']);
            if ($xmlData !== null) {
                $xmlData['id'] = $row['id'];
                if (empty($xmlData['dtime_stamp']) && !empty($row['dtime_stamp']))
                    $xmlData['dtime_stamp'] = $row['dtime_stamp'];
                $exportResults[] = $xmlData;
            }
        }
        sqlsrv_free_stmt($stmt);
        sqlsrv_close($conn);

        if ($_GET['export'] == 'json') outputJson($exportResults);
        elseif ($_GET['export'] == 'csv') outputCsv($exportResults, 'quality_report_' . date('Y-m-d_H-i-s') . '.csv');
    }
}

// ======================================================================
// Main query
// ======================================================================
if ($showResults) {
    $conn = sqlsrv_connect($serverName, $connectionInfo);
    if ($conn === false) die("Connection failed: " . print_r(sqlsrv_errors(), true));

    try {
        $sql  = buildQuery($serialPattern, $pnPattern, $defect_type, $startDate, $endDate, $statusFilter, $testerFilter, $startTime, $endTime, $isLoggedIn);
        $stmt = sqlsrv_query($conn, $sql);
        if ($stmt === false) die("Query failed: " . print_r(sqlsrv_errors(), true));

        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $xmlData = parseXMLData($row['xml']);
            if ($xmlData !== null) {
                $xmlData['id']         = $row['id'];
                $xmlData['dtime_stamp'] = $row['dtime_stamp'];
                $results[] = $xmlData;
            }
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
        @keyframes slideIn { from { opacity:0; transform:translateY(-30px); } to { opacity:1; transform:translateY(0); } }
        .loading-spinner { width:70px; height:70px; margin:0 auto 25px; border:6px solid #f3f3f3; border-top:6px solid #007cba; border-right:6px solid #00a8e8; border-radius:50%; animation:spin 0.8s linear infinite; }
        @keyframes spin { 0%{transform:rotate(0deg);} 100%{transform:rotate(360deg);} }
        .loading-text { font-size:20px; color:#333; margin-bottom:15px; font-weight:bold; }
        .loading-subtext { font-size:14px; color:#666; margin-bottom:30px; line-height:1.5; }
        .progress-bar-container { width:100%; height:10px; background:#e8e8e8; border-radius:10px; overflow:hidden; margin-bottom:20px; }
        .progress-bar { height:100%; background:linear-gradient(90deg,#007cba 0%,#00a8e8 50%,#007cba 100%); background-size:200% 100%; border-radius:10px; animation:progressMove 1.5s ease-in-out infinite; }
        @keyframes progressMove { 0%{background-position:0% 0%;} 100%{background-position:200% 0%;} }
        .loading-dots { display:inline-block; font-size:20px; color:#007cba; font-weight:bold; }
        .loading-dots span { animation:blink 1.4s infinite both; }
        .loading-dots span:nth-child(2){ animation-delay:0.2s; }
        .loading-dots span:nth-child(3){ animation-delay:0.4s; }
        @keyframes blink { 0%,80%,100%{opacity:0.3;} 40%{opacity:1;} }
        .loading-footer { font-size:12px; color:#999; margin-top:15px; font-style:italic; }

        .serial-link { color:#007cba; text-decoration:none; font-weight:bold; cursor:pointer; transition:all 0.3s; display:inline-flex; align-items:center; gap:5px; }
        .serial-link:hover { color:#005a8b; text-decoration:underline; }
        .serial-link svg { opacity:0; transition:opacity 0.3s; width:14px; height:14px; fill:currentColor; }
        .serial-link:hover svg { opacity:1; }

        /* ============================================================
           Nest badge styles
           ============================================================ */
        .nest-badge {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: bold;
            letter-spacing: 0.5px;
            white-space: nowrap;
        }
        .nest-breakdown { margin-top:10px; border-top:1px solid #ddd; padding-top:8px; }
        .nest-breakdown-title { font-size:11px; font-weight:bold; color:#555; margin-bottom:4px; text-transform:uppercase; letter-spacing:0.5px; }
        .nest-breakdown-row { display:flex; justify-content:space-between; align-items:center; padding:3px 0; font-size:13px; }
        .nest-breakdown-row:not(:last-child) { border-bottom:1px solid #f0f0f0; }

        .container { max-width:1200px; margin:0 auto; background:white; padding:20px; border-radius:8px; box-shadow:0 2px 10px rgba(0,0,0,0.1); }
        .header-container { display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:20px; flex-wrap:wrap; }
        .logo-container { text-align:center; margin-left:20px; }
        .logo-container img { height:35px; margin-bottom:5px; max-width:200px; }
        .logo-text { font-size:12px; color:gray; font-weight:bold; }
        @media(max-width:768px){ .header-container{flex-direction:column;align-items:center;text-align:center;} .logo-container{margin-left:0;margin-top:15px;} }
        .form-container { background:#f9f9f9; padding:20px; margin:20px 0; border-radius:5px; border:1px solid #ddd; }
        .form-row { display:flex; flex-wrap:wrap; gap:20px; align-items:end; margin-bottom:15px; }
        .form-group { display:flex; flex-direction:column; }
        .form-group label { margin-bottom:5px; font-weight:bold; color:#333; }
        .form-group input { padding:8px; border:1px solid #ddd; border-radius:4px; font-size:14px; }
        .form-group input[type="text"]{ width:250px; }
        .form-group input[type="date"]{ width:150px; }
        .form-group input[type="time"]{ width:100px; }
        .btn { padding:10px 20px; background:#007cba; color:white; border:none; border-radius:4px; cursor:pointer; font-size:14px; text-decoration:none; display:inline-block; }
        .btn:hover { background:#005a8b; }
        .btn-secondary { background:#6c757d; }
        .btn-secondary:hover { background:#545b62; }
        .btn-success { background:#28a745; }
        .btn-success:hover { background:#1e7e34; }
        table { width:100%; border-collapse:collapse; margin:20px 0; font-size:14px; }
        th, td { border:1px solid #ddd; padding:8px; text-align:left; }
        th { background-color:#f0f0f0; font-weight:bold; position:sticky; top:0; }
        .pass { color:#28a745; font-weight:bold; }
        .fail { color:#dc3545; font-weight:bold; }
        .export-buttons { margin:20px 0; text-align:right; }
        .stats-container { display:flex; gap:20px; margin:20px 0; flex-wrap:wrap; }
        .stat-box { background:#f8f9fa; padding:15px; border-radius:5px; border-left:4px solid #007cba; flex:1; min-width:150px; }
        .stat-box h4 { margin:0 0 10px 0; color:#333; }
        .stat-number { font-size:24px; font-weight:bold; color:#007cba; }
        .no-results { text-align:center; color:#666; font-style:italic; padding:40px; }
        .search-info { background:#e9ecef; padding:10px; border-radius:5px; margin:10px 0; font-size:14px; }

        .login-modal { display:none; position:fixed; z-index:10000; left:0; top:0; width:100%; height:100%; background-color:rgba(0,0,0,0.7); backdrop-filter:blur(5px); }
        .login-modal.active { display:flex; justify-content:center; align-items:center; }
        .login-content { background:white; padding:40px; border-radius:12px; box-shadow:0 10px 40px rgba(0,0,0,0.3); max-width:400px; width:90%; animation:slideDown 0.3s ease-out; }
        @keyframes slideDown { from{opacity:0;transform:translateY(-50px);} to{opacity:1;transform:translateY(0);} }
        .login-header { text-align:center; margin-bottom:30px; }
        .login-header h2 { color:#333; margin-bottom:10px; }
        .login-header p { color:#666; font-size:14px; }
        .login-form { display:flex; flex-direction:column; gap:20px; }
        .form-input-group { display:flex; flex-direction:column; gap:8px; }
        .form-input-group label { font-weight:bold; color:#333; font-size:14px; }
        .form-input-group input[type="password"] { padding:12px; border:2px solid #ddd; border-radius:6px; font-size:16px; transition:border-color 0.3s; }
        .form-input-group input[type="password"]:focus { outline:none; border-color:#007cba; }
        .remember-me { display:flex; align-items:center; gap:8px; font-size:14px; }
        .remember-me input[type="checkbox"] { width:18px; height:18px; cursor:pointer; }
        .login-btn { padding:12px; background:#007cba; color:white; border:none; border-radius:6px; font-size:16px; font-weight:bold; cursor:pointer; transition:background 0.3s; }
        .login-btn:hover { background:#005a8b; }
        .login-error { background:#fee; color:#c33; padding:12px; border-radius:6px; border-left:4px solid #c33; font-size:14px; margin-bottom:15px; }
        .locked-section { background:#f8f9fa; padding:30px; border-radius:8px; border:2px dashed #ddd; text-align:center; margin:20px 0; }
        .locked-section h3 { color:#666; margin-bottom:15px; }
        .locked-icon { font-size:48px; margin-bottom:15px; }
        .unlock-btn { display:inline-block; padding:12px 24px; background:#007cba; color:white; border:none; border-radius:6px; font-size:16px; font-weight:bold; cursor:pointer; text-decoration:none; transition:background 0.3s; }
        .unlock-btn:hover { background:#005a8b; }
        .logout-section { display:flex; justify-content:flex-end; align-items:center; gap:15px; margin:10px 0; padding:10px; background:#e7f3ff; border-radius:6px; }
        .logout-section span { color:#333; font-weight:bold; }
        .logout-btn { padding:8px 16px; background:#dc3545; color:white; border:none; border-radius:4px; cursor:pointer; text-decoration:none; font-size:14px; transition:background 0.3s; }
        .logout-btn:hover { background:#c82333; }
    </style>
</head>
<body>

<div id="loginModal" class="login-modal">
    <div class="login-content">
        <div class="login-header">
            <div style="font-size:48px;margin-bottom:15px;">������</div>
            <h2>Tester Performance Access</h2>
            <p>Enter password to view data</p>
        </div>
        <?php if (isset($loginError)): ?>
        <div class="login-error">❌ <?php echo htmlspecialchars($loginError); ?></div>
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
            <button type="submit" name="login" class="login-btn">������ Unlock Access</button>
            <div style="text-align:center;font-size:12px;color:#999;margin-top:10px;">Password hint: modem tester</div>
        </form>
    </div>
</div>

<div id="loadingOverlay" class="loading-overlay">
    <div class="loading-content">
        <div class="loading-spinner"></div>
        <div class="loading-text">กำลังค้นหาข้อมูล<span class="loading-dots"><span>.</span><span>.</span><span>.</span></span></div>
        <div class="loading-subtext">กรุณารอสักครู่ ระบบกำลังประมวลผลข้อมูลจากฐานข้อมูล<br>Fetching quality report data from server</div>
        <div class="loading-subtext">KETL TEST ENGINEERING</div>
        <div class="progress-bar-container"><div class="progress-bar"></div></div>
        <div class="loading-footer">Please wait while we process your request</div>
    </div>
</div>

<div class="container">
    <div class="header-container">
        <h1>KETL TEST ENGINEERING : ENG MODE-TEST SHILL-TEST REPORT</h1>
        <div class="logo-container">
            <img src="../../esd/images/kimball_logo.jpg" alt="Kimball Electronics(Thailand)">
            <div class="logo-text">KETL TEST ENGINEERING</div>
        </div>
    </div>

    <div class="form-container">
        <h3>Search Parameters<?php echo $isLoggedIn ? ' - No Limit (Authenticated)' : ' - 1000 data MAX'; ?></h3>
        <form method="GET" action="" id="searchForm">
            <div class="form-row">
                <div class="form-group">
                    <label for="serial_pattern">Serial Pattern:</label>
                    <input type="text" id="serial_pattern" name="serial_pattern"
                           value="<?php echo htmlspecialchars($serialPattern); ?>"
                           placeholder="เช่น XC8000001CE4F หรือ %ABC%">
                </div>
                <div class="form-group">
                    <label for="pn_pattern">Part Number Pattern:</label>
                    <input type="text" id="pn_pattern" name="pn_pattern"
                           value="<?php echo htmlspecialchars($pnPattern); ?>"
                           placeholder="เช่น 200631C หรือ 200% หรือ %631%">
                </div>
                <div class="form-group">
                    <label for="defect_type">Failure Pattern:</label>
                    <input type="text" id="defect_type" name="defect_type"
                           value="<?php echo htmlspecialchars($defect_type); ?>"
                           placeholder="เช่น ZONE J">
                </div>
                <div class="form-group">
                    <label for="tester_filter">Test Station:</label>
                    <select id="tester_filter" name="tester_filter" style="padding:8px;border:1px solid #ddd;border-radius:4px;font-size:14px;width:180px;">
                        <option value="">ALL</option>
                        <option value="3100709" <?php echo $testerFilter=='3100709'?'selected':''; ?>>DS2:AIO</option>
                        <option value="3101078" <?php echo $testerFilter=='3101078'?'selected':''; ?>>DS1:SOUND TEST</option>
                        <option value="3101071" <?php echo $testerFilter=='3101071'?'selected':''; ?>>DS1:POST TEST</option>
                        <option value="3101070" <?php echo $testerFilter=='3101070'?'selected':''; ?>>DS1:HUMIDIFIER TEST</option>
                        <option value="3100688" <?php echo $testerFilter=='3100688'?'selected':''; ?>>DS1:CAT M1 MODEM</option>
                        <option value="3100386" <?php echo $testerFilter=='3100386'?'selected':''; ?>>DS1:US MODEM TEST</option>
                        <option value="3101002" <?php echo $testerFilter=='3101002'?'selected':''; ?>>DS1:HIPOT/SAFETY TEST</option>
                        <option value="3100589" <?php echo $testerFilter=='3100589'?'selected':''; ?>>EVO:OBM</option>
                        <option value="3100587" <?php echo $testerFilter=='3100587'?'selected':''; ?>>EVO:PRE/POST TEST</option>
                        <option value="3100588" <?php echo $testerFilter=='3100588'?'selected':''; ?>>EVO:FINAL CONFIG</option>
                        <option value="3100585" <?php echo $testerFilter=='3100585'?'selected':''; ?>>EVO:HIPOT</option>
                        <option value="3100584" <?php echo $testerFilter=='3100584'?'selected':''; ?>>EVO:SOUND TEST</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="start_date">Start Date:</label>
                    <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($startDate); ?>">
                </div>
                <div class="form-group">
                    <label for="start_time">Start Time:</label>
                    <input type="time" id="start_time" name="start_time" value="<?php echo htmlspecialchars($startTime); ?>">
                </div>
                <div class="form-group">
                    <label for="end_date">End Date:</label>
                    <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($endDate); ?>">
                </div>
                <div class="form-group">
                    <label for="end_time">End Time:</label>
                    <input type="time" id="end_time" name="end_time" value="<?php echo htmlspecialchars($endTime); ?>">
                </div>
            </div>
            <div class="form-row">
                <button type="button" class="btn btn-secondary" onclick="clearForm()">Clear</button>
                <button type="button" class="btn btn-secondary" onclick="setToday()">Today</button>
                <button type="button" class="btn btn-secondary" onclick="setThisWeek()">This Week</button>
                <button type="button" class="btn btn-secondary" onclick="setThisMonth()">This Month</button>
                <button type="submit" class="btn">Search</button>
                <a href="http://nts3103/philips/" class="btn btn-secondary" style="background:orange;text-decoration:none;display:inline-block;">Home</a>
            </div>
        </form>
    </div>

    <?php if ($showResults): ?>
        <div class="search-info">
            <strong>Search Criteria:</strong>
            <?php if ($serialPattern): ?> Serial: <code><?php echo htmlspecialchars($serialPattern); ?></code><?php endif; ?>
            <?php if ($pnPattern): ?> Part Number: <code><?php echo htmlspecialchars($pnPattern); ?></code><?php endif; ?>
            <?php if ($startDate): ?> From: <code><?php echo htmlspecialchars($startDate.' '.$startTime); ?></code><?php endif; ?>
            <?php if ($endDate): ?> To: <code><?php echo htmlspecialchars($endDate.' '.$endTime); ?></code><?php endif; ?>
            <?php if ($testerFilter): ?> Test Station: <code style="color:#007cba;"><?php echo htmlspecialchars(getTesterName($testerFilter)); ?></code><?php endif; ?>
            <?php if ($statusFilter): ?> Status: <code style="color:<?php echo $statusFilter=='PASS'?'#28a745':'#dc3545'; ?>;"><?php echo htmlspecialchars($statusFilter); ?></code><?php endif; ?>
        </div>

        <?php if (!empty($results)): ?>
            <div class="export-buttons">
                <a href="?export=csv&serial_pattern=<?php echo urlencode($serialPattern); ?>&pn_pattern=<?php echo urlencode($pnPattern); ?>&defect_type=<?php echo urlencode($defect_type); ?>&start_date=<?php echo urlencode($startDate); ?>&end_date=<?php echo urlencode($endDate); ?>&start_time=<?php echo urlencode($startTime); ?>&end_time=<?php echo urlencode($endTime); ?>&status_filter=<?php echo urlencode($statusFilter); ?>&tester_filter=<?php echo urlencode($testerFilter); ?>"
                   class="btn btn-success">Export CSV</a>
            </div>

            <?php
            $passCount      = 0;
            $failCount      = 0;
            $defectTypes    = array();
            $dailyStats     = array();
            $partNumberStats = array();
            $allPartNumbers = array();

            // NEW: สถิติ Nest ต่อ tester (เฉพาะ US MODEM TEST)
            $testerNestStats = array();

            foreach ($results as $row) {
                $status     = $row['status_value'];
                $partNumber = $row['Material'] ?? 'Unknown';
                $testerID   = $row['testerID'] ?? 'Unknown';
                $nestLabel  = trim($row['nest_id'] ?? '');

                if ($status == 'PASS') $passCount++;
                elseif ($status == 'FAIL') {
                    $failCount++;
                    if (!empty($row['defect_type_text']))
                        $defectTypes[$row['defect_type_text']] = ($defectTypes[$row['defect_type_text']] ?? 0) + 1;
                }

                if (!in_array($partNumber, $allPartNumbers)) $allPartNumbers[] = $partNumber;
                if (!isset($partNumberStats[$partNumber])) $partNumberStats[$partNumber] = ['PASS'=>0,'FAIL'=>0];
                if ($status == 'PASS') $partNumberStats[$partNumber]['PASS']++;
                elseif ($status == 'FAIL') $partNumberStats[$partNumber]['FAIL']++;

                if (!empty($row['dtime_stamp'])) {
                    $dateOnly = date('Y-m-d', strtotime($row['dtime_stamp']));
                    if (!isset($dailyStats[$dateOnly])) $dailyStats[$dateOnly] = array();
                    if (!isset($dailyStats[$dateOnly][$partNumber])) $dailyStats[$dateOnly][$partNumber] = ['PASS'=>0,'FAIL'=>0];
                    if ($status == 'PASS') $dailyStats[$dateOnly][$partNumber]['PASS']++;
                    elseif ($status == 'FAIL') $dailyStats[$dateOnly][$partNumber]['FAIL']++;
                }

                // NEW: รวบรวม Nest stats ต่อ tester
                if ($showNest) {
                    $nestKey = !empty($nestLabel) ? $nestLabel : 'Unknown Nest';
                    if (!isset($testerNestStats[$testerID])) $testerNestStats[$testerID] = array();
                    if (!isset($testerNestStats[$testerID][$nestKey])) $testerNestStats[$testerID][$nestKey] = ['PASS'=>0,'FAIL'=>0];
                    if ($status == 'PASS') $testerNestStats[$testerID][$nestKey]['PASS']++;
                    elseif ($status == 'FAIL') $testerNestStats[$testerID][$nestKey]['FAIL']++;
                }
            }

            ksort($dailyStats);
            $totalCount = count($results);
            $passRate   = $totalCount > 0 ? round(($passCount/$totalCount)*100, 2) : 0;
            ?>

            <div class="stats-container">
                <div class="stat-box">
                    <h4>Total Records</h4>
                    <div class="stat-number"><?php echo $totalCount; ?></div>
                </div>
                <div class="stat-box">
                    <h4>PASS</h4>
                    <div class="stat-number" style="color:#28a745;"><?php echo $passCount; ?></div>
                    <small><?php echo $passRate; ?>%</small>
                </div>
                <div class="stat-box">
                    <h4>FAIL</h4>
                    <div class="stat-number" style="color:#dc3545;"><?php echo $failCount; ?></div>
                    <small><?php echo round(100-$passRate,2); ?>%</small>
                </div>
                <div class="stat-box">
                    <h4>Part Numbers</h4>
                    <div class="stat-number"><?php echo count($allPartNumbers); ?></div>
                    <small>unique types</small>
                </div>
                <?php if (!empty($defectTypes)): ?>
                <div class="stat-box">
                    <h4>Defect Types</h4>
                    <div class="stat-number"><?php echo count($defectTypes); ?></div>
                    <small>unique types</small>
                </div>
                <?php endif; ?>
                <?php if ($isLoggedIn): ?>
                <div class="stat-box" style="border-left-color:#28a745;">
                    <h4>Data Limit</h4>
                    <div class="stat-number" style="color:#28a745;">∞</div>
                    <small>Unlimited (Authenticated)</small>
                </div>
                <?php else: ?>
                <div class="stat-box" style="border-left-color:#ffc107;">
                    <h4>Data Limit</h4>
                    <div class="stat-number" style="color:#ffc107;">1000</div>
                    <small>Max records (Guest)</small>
                </div>
                <?php endif; ?>
            </div>

            <?php if (count($partNumberStats) > 1): ?>
            <h3>Part Number Performance Summary</h3>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:15px;margin:20px 0;">
                <?php foreach ($partNumberStats as $partNumber => $stats): ?>
                    <?php
                    $total    = $stats['PASS'] + $stats['FAIL'];
                    $passRate = $total > 0 ? round(($stats['PASS']/$total)*100, 2) : 0;
                    $colors   = getPartNumberColor($partNumber, $allPartNumbers);
                    ?>
                <div class="stat-box" style="border-left-color:<?php echo $colors['border']; ?>;">
                    <h4 style="color:<?php echo $colors['border']; ?>;"><?php echo htmlspecialchars($partNumber); ?></h4>
                    <div style="display:flex;justify-content:space-between;margin:5px 0;">
                        <span>Total: <strong><?php echo $total; ?></strong></span>
                        <span>Yield: <strong style="color:<?php echo $passRate>=95?'#28a745':($passRate>=90?'#ffc107':'#dc3545'); ?>;"><?php echo $passRate; ?>%</strong></span>
                    </div>
                    <div style="display:flex;justify-content:space-between;font-size:14px;">
                        <span style="color:#28a745;">PASS: <?php echo $stats['PASS']; ?></span>
                        <span style="color:#dc3545;">FAIL: <?php echo $stats['FAIL']; ?></span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php
            // Tester stats
            $testerStats      = array();
            $testerDefectTypes = array();
            $allTesters       = array();

            foreach ($results as $row) {
                $testerID = $row['testerID'] ?? 'Unknown';
                if (!in_array($testerID, $allTesters)) $allTesters[] = $testerID;
                if (!isset($testerStats[$testerID])) {
                    $testerStats[$testerID]      = ['PASS'=>0,'FAIL'=>0];
                    $testerDefectTypes[$testerID] = array();
                }
                if ($row['status_value'] == 'PASS') $testerStats[$testerID]['PASS']++;
                elseif ($row['status_value'] == 'FAIL') {
                    $testerStats[$testerID]['FAIL']++;
                    if (!empty($row['defect_type_text'])) {
                        $dt = $row['defect_type_text'];
                        $testerDefectTypes[$testerID][$dt] = ($testerDefectTypes[$testerID][$dt] ?? 0) + 1;
                    }
                }
            }
            ?>

            <?php if (count($testerStats) > 0): ?>
                <?php if ($isLoggedIn): ?>
                    <div class="logout-section">
                        <span>✅ Authenticated Access</span>
                        <a href="?logout=1<?php
                            $cp = $_GET; unset($cp['logout']);
                            if (!empty($cp)) echo '&'.http_build_query($cp);
                        ?>" class="logout-btn" onclick="return confirm('Are you sure you want to logout?')">Logout</a>
                    </div>

                    <h3>Tester Performance Summary</h3>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:15px;margin:20px 0;">
                        <?php foreach ($testerStats as $testerID => $stats): ?>
                            <?php
                            $total      = $stats['PASS'] + $stats['FAIL'];
                            $passRate   = $total > 0 ? round(($stats['PASS']/$total)*100, 2) : 0;
                            $borderColor = $passRate >= 95 ? '#28a745' : ($passRate >= 90 ? '#ffc107' : '#dc3545');
                            $testerName  = getTesterName($testerID);

                            // NEW: ดึง Nest breakdown ของ tester นี้ (ถ้า showNest)
                            $nestData = ($showNest && isset($testerNestStats[$testerID]))
                                        ? $testerNestStats[$testerID] : [];
                            ksort($nestData);
                            ?>
                        <div class="stat-box tester-box-clickable"
                             style="border-left-color:<?php echo $borderColor; ?>;cursor:pointer;transition:all 0.3s;"
                             onclick="openTesterDetails('<?php echo htmlspecialchars($testerID,ENT_QUOTES); ?>')"
                             onmouseover="this.style.transform='translateY(-2px)';this.style.boxShadow='0 4px 8px rgba(0,0,0,0.15)';"
                             onmouseout="this.style.transform='translateY(0)';this.style.boxShadow='none';">

                            <h4 style="color:<?php echo $borderColor; ?>;"><?php echo htmlspecialchars($testerName); ?></h4>
                            <div style="font-size:11px;color:#666;margin-bottom:5px;">
                                DESC: <?php echo htmlspecialchars(getTesterDescription($testerID)); ?>
                            </div>
                            <div style="display:flex;justify-content:space-between;margin:5px 0;">
                                <span>Total: <strong><?php echo $total; ?></strong></span>
                                <span>Yield: <strong style="color:<?php echo $passRate>=95?'#28a745':($passRate>=90?'#ffc107':'#dc3545'); ?>;"><?php echo $passRate; ?>%</strong></span>
                            </div>
                            <div style="display:flex;justify-content:space-between;font-size:14px;margin-bottom:8px;">
                                <span style="color:#28a745;">PASS: <?php echo $stats['PASS']; ?></span>
                                <span style="color:#dc3545;">FAIL: <?php echo $stats['FAIL']; ?></span>
                            </div>

                            <?php if ($showNest && !empty($nestData)): ?>
                            <!-- Nest breakdown — แสดงเฉพาะ US MODEM TEST -->
                            <div class="nest-breakdown">
                                <div class="nest-breakdown-title">Nest Breakdown</div>
                                <?php foreach ($nestData as $nestLabel => $nestCounts): ?>
                                    <?php
                                    $nestTotal    = $nestCounts['PASS'] + $nestCounts['FAIL'];
                                    $nestPassRate = $nestTotal > 0 ? round(($nestCounts['PASS']/$nestTotal)*100, 1) : 0;
                                    $nestYieldColor = $nestPassRate >= 95 ? '#28a745' : ($nestPassRate >= 90 ? '#e6a817' : '#dc3545');
                                    ?>
                                <div class="nest-breakdown-row">
                                    <span>
                                        <span class="nest-badge" style="<?php echo getNestBadgeStyle($nestLabel); ?>">
                                            <?php echo htmlspecialchars($nestLabel); ?>
                                        </span>
                                    </span>
                                    <span style="font-size:12px;">
                                        <span style="color:#28a745;"><?php echo $nestCounts['PASS']; ?>P</span>
                                        &nbsp;/&nbsp;
                                        <span style="color:#dc3545;"><?php echo $nestCounts['FAIL']; ?>F</span>
                                        &nbsp;|&nbsp;
                                        <strong style="color:<?php echo $nestYieldColor; ?>;"><?php echo $nestPassRate; ?>%</strong>
                                    </span>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <?php endif; ?>

                            <div style="padding-top:8px;border-top:1px solid #ddd;font-size:11px;color:#666;margin-top:8px;">
                                <?php
                                if ($passRate >= 95)     echo '✅ Excellent Performance';
                                elseif ($passRate >= 90) echo '⚠️ Good Performance';
                                else                     echo '❌ Needs Attention';
                                ?>
                            </div>
                            <div style="text-align:center;margin-top:8px;font-size:11px;color:#007cba;">Click to view details</div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <?php
                    $validTesters = array_filter($testerStats, fn($s) => ($s['PASS']+$s['FAIL']) > 0);
                    if (count($validTesters) > 0) {
                        $avgTesterYield = 0;
                        foreach ($validTesters as $s) { $t=$s['PASS']+$s['FAIL']; $avgTesterYield+=($s['PASS']/$t)*100; }
                        $avgTesterYield = round($avgTesterYield/count($validTesters), 2);
                    ?>
                    <div style="background:#e7f3ff;padding:15px;border-radius:5px;margin:10px 0;border-left:4px solid #007cba;">
                        <strong>Average Tester Yield:</strong>
                        <span style="font-size:20px;color:<?php echo $avgTesterYield>=95?'#28a745':($avgTesterYield>=90?'#ffc107':'#dc3545'); ?>;font-weight:bold;">
                            <?php echo $avgTesterYield; ?>%
                        </span>
                        <span style="margin-left:15px;color:#666;">(<?php echo count($validTesters); ?> testers active)</span>
                    </div>
                    <?php } ?>

                <?php else: ?>
                    <div class="locked-section">
                        <div class="locked-icon">������</div>
                        <h3>Restricted Access</h3>
                        <p style="color:#666;margin:15px 0;">This section requires authentication to view detailed tester performance.</p>
                        <button class="unlock-btn" onclick="showLoginModal()">������ Click to Unlock</button>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <!-- ============================================================
                 Search Results table — Nest column แสดงเฉพาะ US MODEM TEST
                 ============================================================ -->
            <h2>Search Results (<?php echo $totalCount; ?> records)</h2>
            <div style="overflow-x:auto;">
                <table>
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Serial</th>
                            <th>Part Number</th>
                            <th>Tester ID</th>
                            <?php if ($showNest): ?>
                            <th>Nest</th><!-- แสดงเฉพาะ US MODEM TEST -->
                            <?php endif; ?>
                            <th>Software Name</th>
                            <th>Software Version</th>
                            <th>Date Time</th>
                            <th>Status</th>
                            <th>Defect Type</th>
                            <th>TestCycleTime</th>
                            <th>Test Mode</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $rowNumber = 1;
                        foreach ($results as $row):
                            $nestLabel  = trim($row['nest_id'] ?? '');
                            $badgeStyle = getNestBadgeStyle($nestLabel);
                        ?>
                        <tr>
                            <td><?php echo $rowNumber++; ?></td>
                            <td>
                                <a href="#" class="serial-link"
                                   data-id="<?php echo htmlspecialchars($row['id']); ?>"
                                   data-serial="<?php echo htmlspecialchars($row['Serial']); ?>"
                                   onclick="event.preventDefault(); openXMLViewerSafe(this);">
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
                                    <span class="nest-badge" style="<?php echo $badgeStyle; ?>">
                                        <?php echo htmlspecialchars($nestLabel); ?>
                                    </span>
                                <?php else: ?>
                                    <span style="color:#bbb;font-size:12px;">—</span>
                                <?php endif; ?>
                            </td>
                            <?php endif; ?>
                            <td><?php echo htmlspecialchars($row['softwareName']); ?></td>
                            <td><?php echo htmlspecialchars($row['softwareRev']); ?></td>
                            <td><?php echo htmlspecialchars($row['dtime_stamp']); ?></td>
                            <td>
                                <span class="<?php echo strtolower($row['status_value']); ?>">
                                    <?php echo htmlspecialchars($row['status_value']); ?>
                                </span>
                            </td>
                            <td><?php echo htmlspecialchars($row['defect_type_text'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($row['test_time']); ?></td>
                            <td><?php echo htmlspecialchars($row['test_mode']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if (!empty($defectTypes)): ?>
            <h3>Defect Type Distribution</h3>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin:20px 0;">
                <?php foreach ($defectTypes as $type => $count): ?>
                <div class="stat-box" style="border-left-color:#dc3545;">
                    <strong><?php echo htmlspecialchars($type); ?></strong><br>
                    <span style="font-size:18px;color:#dc3545;"><?php echo $count; ?> records</span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

        <?php else: ?>
            <div class="no-results">
                <h3>No Results Found</h3>
                <p>ไม่พบข้อมูลที่ตรงกับเงื่อนไขการค้นหา กรุณาลองปรับเงื่อนไขใหม่</p>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
    document.getElementById('searchForm').addEventListener('submit', function(e) {
        const formData = new FormData(this);
        let hasSearchCriteria = false;
        for (let [key, value] of formData.entries()) {
            if (value && key !== 'start_time' && key !== 'end_time') { hasSearchCriteria = true; break; }
        }
        if (hasSearchCriteria) document.getElementById('loadingOverlay').classList.add('active');
    });
    window.addEventListener('load', function() { document.getElementById('loadingOverlay').classList.remove('active'); });

    function clearForm() {
        document.getElementById('serial_pattern').value = '';
        document.getElementById('pn_pattern').value = '';
        document.getElementById('defect_type').value = '';
        document.getElementById('start_date').value = '';
        document.getElementById('end_date').value = '';
        document.getElementById('start_time').value = '08:00';
        document.getElementById('end_time').value = '20:00';
        document.getElementById('tester_filter').value = '';
    }
    function setToday() {
        const today = new Date().toISOString().split('T')[0];
        document.getElementById('start_date').value = today;
        document.getElementById('end_date').value = today;
        document.getElementById('start_time').value = '08:00';
        document.getElementById('end_time').value = '20:00';
    }
    function setThisWeek() {
        const today = new Date();
        const first = new Date(today.setDate(today.getDate()-today.getDay()));
        const last  = new Date(today.setDate(today.getDate()-today.getDay()+6));
        document.getElementById('start_date').value = first.toISOString().split('T')[0];
        document.getElementById('end_date').value   = last.toISOString().split('T')[0];
        document.getElementById('start_time').value = '08:00';
        document.getElementById('end_time').value   = '20:00';
    }
    function setThisMonth() {
        const today = new Date();
        const first = new Date(today.getFullYear(), today.getMonth(), 1);
        const last  = new Date(today.getFullYear(), today.getMonth()+1, 0);
        document.getElementById('start_date').value = first.toISOString().split('T')[0];
        document.getElementById('end_date').value   = last.toISOString().split('T')[0];
        document.getElementById('start_time').value = '08:00';
        document.getElementById('end_time').value   = '20:00';
    }
    document.addEventListener('keypress', function(e) {
        if (e.key === 'Enter' && e.target.type !== 'button') e.target.form.submit();
    });

    function showLoginModal() {
        document.getElementById('loginModal').classList.add('active');
        setTimeout(function() { document.getElementById('password').focus(); }, 100);
    }
    function hideLoginModal() { document.getElementById('loginModal').classList.remove('active'); }
    document.getElementById('loginModal').addEventListener('click', function(e) { if (e.target===this) hideLoginModal(); });
    <?php if (isset($loginError)): ?>
    window.addEventListener('load', function() { showLoginModal(); });
    <?php endif; ?>
    document.addEventListener('keydown', function(e) {
        if (e.key==='Escape' && document.getElementById('loginModal').classList.contains('active')) hideLoginModal();
    });

    window.openDefectTypeDetails = function(testerID, defectType) {
        const url = new URL(window.location);
        url.searchParams.set('tester_filter', testerID);
        url.searchParams.set('defect_type', defectType);
        url.searchParams.set('status_filter', 'FAIL');
        const p = new URLSearchParams(window.location.search);
        ['start_date','end_date','start_time','end_time'].forEach(k => { if(p.get(k)) url.searchParams.set(k,p.get(k)); });
        window.open(url.toString(), '_blank');
    };

    function openTesterDetails(testerID) {
        const url = new URL(window.location);
        url.searchParams.set('tester_filter', testerID);
        const p = new URLSearchParams(window.location.search);
        ['serial_pattern','pn_pattern','defect_type','start_date','end_date','start_time','end_time','status_filter']
            .forEach(k => { if(p.get(k)) url.searchParams.set(k,p.get(k)); });
        window.open(url.toString(), '_blank');
    }

    document.getElementById('password').addEventListener('keypress', function(e) {
        if (e.key==='Enter') this.form.submit();
    });

    function openXMLViewerSafe(element) {
        const recordId = element.getAttribute('data-id');
        const serial   = element.getAttribute('data-serial');
        if (!recordId) { alert('Error: No record ID found'); return false; }
        const url = 'view_xml.php?id=' + encodeURIComponent(recordId) + '&serial=' + encodeURIComponent(serial);
        const win = window.open(url, '_blank');
        if (win) win.focus();
        else if (confirm('Cannot open new window. Open in current tab?')) window.location.href = url;
        return false;
    }
</script>
</body>
</html>