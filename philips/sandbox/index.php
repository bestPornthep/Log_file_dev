<?php
/** Author : Arthit P 2025; Test Engineering
 * PHP Code สำหรับดึงข้อมูล XML จาก MSSQL Database
 * พร้อม Search Box และ Date Range Filter และ Daily Chart
 */

// การตั้งค่าการเชื่อมต่อ MSSQL

session_start();
ini_set('max_execution_time', 300);
$enableAccess = 1;           // set to 0 if donot want other to see tester performance which may load server performance when enabled.

if ($enableAccess == 1 )
{
    $_SESSION['tester_access'] = true;
    $isLoggedIn = true;
}
// ตรวจสอบสถานะการ Login
$isLoggedIn = isset($_SESSION['tester_access']) && $_SESSION['tester_access'] === true;

// จัดการ Login
if (isset($_POST['login'])) {
    $password = $_POST['password'] ?? '';
    if ($password === 'tech access') {
        $_SESSION['tester_access'] = true;
        $isLoggedIn = true;
        
        // ถ้าเลือก Remember Me ให้เก็บใน Cookie (30 วัน)
        if (isset($_POST['remember'])) {
            setcookie('tester_access', 'tech_access_token', time() + (30 * 24 * 60 * 60), '/');
        }
        
        // Redirect เพื่อป้องกัน form resubmission
        header('Location: ' . $_SERVER['REQUEST_URI']);
        exit;
    } else {
        $loginError = "Invalid password! Please try again.";
    }
}

// จัดการ Logout
if (isset($_GET['logout'])) {
    session_destroy();
    setcookie('tester_access', '', time() - 3600, '/');
    header('Location: ' . strtok($_SERVER["REQUEST_URI"], '?'));
    exit;
}

// ตรวจสอบ Cookie ถ้ายังไม่ได้ Login
if (!$isLoggedIn && isset($_COOKIE['tester_access']) && $_COOKIE['tester_access'] === 'tech_access_token') {
    $_SESSION['tester_access'] = true;
    $isLoggedIn = true;
}


$serverName = "nts3117";
$connectionInfo = array(
    "Database" => "KETL_Philips_FCT",
    "UID" => "Philips_FCT",
    "PWD" => "KETL#Philps_FCT_01!",
    "CharacterSet" => "UTF-8",
    "ReturnDatesAsStrings" => true
);

// รับค่าจาก Form
$serialPattern = isset($_GET['serial_pattern']) ? $_GET['serial_pattern'] : '';
$pnPattern = isset($_GET['pn_pattern']) ? $_GET['pn_pattern'] : '';
$defect_type = isset($_GET['defect_type']) ? $_GET['defect_type'] : '';
$startDate = isset($_GET['start_date']) ? $_GET['start_date'] : '';
$endDate = isset($_GET['end_date']) ? $_GET['end_date'] : '';
$startTime = isset($_GET['start_time']) ? $_GET['start_time'] : '08:00';
$endTime = isset($_GET['end_time']) ? $_GET['end_time'] : '20:00';
$statusFilter = isset($_GET['status_filter']) ? $_GET['status_filter'] : '';
$testerFilter = isset($_GET['tester_filter']) ? $_GET['tester_filter'] : '';
$showResults = !empty($serialPattern) || !empty($pnPattern) || !empty($defect_type)  || !empty($startDate) || !empty($endDate) || !empty($statusFilter) || !empty($testerFilter);

// ฟังก์ชันสำหรับสร้าง SQL query แบบไดนามิก
function buildQuery($serialPattern, $pnPattern, $defect_type, $startDate, $endDate, $statusFilter, $testerFilter = '', $startTime = '08:00', $endTime = '20:00', $isLoggedIn = false) {
 
    // เปลี่ยนจาก TOP (1000) เป็นแบบมีเงื่อนไข
    $topLimit = $isLoggedIn ? '' : 'TOP (1000)';
    
    $sql = "SELECT $topLimit 
        record_input_id,
        Material,
        Serial,
        dtime_stamp,
        QualityReport,
        CAST(QualityReport AS XML).value('(//*[local-name()=\"TestSystemPartNumber\"])[1]', 'VARCHAR(50)') AS testerID,
        CAST(QualityReport AS XML).value('(//*[local-name()=\"TestSoftwareName\"])[1]', 'VARCHAR(150)') AS softwareName,
        CAST(QualityReport AS XML).value('(//*[local-name()=\"TestSoftwareRevision\"])[1]', 'VARCHAR(50)') AS softwareRev,
        CAST(QualityReport AS XML).value('(//*[local-name()=\"Status\"])[1]', 'VARCHAR(50)') AS status_value,
        CAST(QualityReport AS XML).value('(//*[local-name()=\"DefectTypeText\"])[1]', 'VARCHAR(255)') AS defect_type_text,
        CAST(QualityReport AS XML).value('(//*[local-name()=\"ElapsedTestTime\"])[1]', 'VARCHAR(50)') AS test_time     
    FROM Raw_Input_Complete_Record
    WHERE Serial not like '' AND QualityReport IS NOT NULL AND QualityReport like '%<ReportingStation>%' AND CAST(QualityReport AS XML).exist('//*[local-name()=\"Status\" and (text()=\"PASS\" or text()=\"FAIL\")]') = 1";
    
    // ส่วนที่เหลือของโค้ดเหมือนเดิม
    $conditions = array();
    
    if (!empty($serialPattern)) {
        $serialPattern_escaped = str_replace("'", "''", $serialPattern);
        $conditions[] = "Serial LIKE '" . $serialPattern_escaped . "'";
    }
   
    if (!empty($pnPattern)) {
        $pnPattern_escaped = str_replace("'", "''", $pnPattern);
        $conditions[] = "Material LIKE '" . $pnPattern_escaped . "'";
    }
    
    if (!empty($defect_type)) {
        $defect_type_escaped = str_replace("'", "''", $defect_type);
        $conditions[] = "CAST(QualityReport AS XML).value('(//*[local-name()=\"DefectTypeText\"])[1]', 'VARCHAR(255)') LIKE '%" . $defect_type_escaped . "%'";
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
        $conditions[] = "CAST(QualityReport AS XML).value('(//*[local-name()=\"Status\"])[1]', 'VARCHAR(50)') = '" . $statusFilter_escaped . "'";
    }
    
    if (!empty($testerFilter)) {
        $testerFilter_escaped = str_replace("'", "''", $testerFilter);
        $conditions[] = "CAST(QualityReport AS XML).value('(//*[local-name()=\"TestSystemPartNumber\"])[1]', 'VARCHAR(50)') LIKE '" . $testerFilter_escaped . "%'";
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
    
    fputcsv($output, ['No.', 'Material', 'TesterID', 'Software Name', 'Software Version', 'Serial', 'Date Time', 'Status', 'Defect Type', 'TestCycleTime']);
    
    $rowNumber = 1;
    foreach ($results as $row) {
        fputcsv($output, [
            $rowNumber++,
            $row['Material'],
            $row['testerID'],         
            $row['softwareName'],  
            $row['softwareRev'],  
            $row['Serial'],
            $row['dtime_stamp'],
            $row['status_value'],
            $row['defect_type_text'],
            $row['test_time'] ?? ''
        ]);
    }
    
    fclose($output);
    exit;
}

function getTesterName($testerValue) {
    $testerMap = array(
        'ALL' => 'All Testers',
        '3100709' => 'DS2 AIO',
        '3101078' => 'DS1 SOUND TEST',
        '3101071' => 'DS1 POST TEST', 
        '3101070' => 'DS1 HUMIDIFIER TEST',
        '3100386' => 'DS1 US MODEM TEST',
        '3100688' => 'DS1 CAT M1 MODEM',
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
        '3100589' => 'EVO OBM',
        '3100587' => 'EVO PRETEST/POSTTEST',
        '3100588' => 'EVO FINAL CONFIG',
        '3100585' => 'EVO HIPOT',
        '3100584' => 'EVO SOUND TEST' 
    );
    
    // ตรวจสอบว่า testerID ขึ้นต้นด้วย prefix ใดใน array
    foreach ($testerDescMap as $prefix => $description) {
        if (strpos($testerID, $prefix) === 0) {
            return $description;
        }
    }
    
    return 'Unknown Tester'; // ถ้าไม่เจอ
}


function getPartNumberColor($partNumber, $allPartNumbers, $baseHue = 200) {
    $index = array_search($partNumber, $allPartNumbers);
    $hueStep = 360 / max(count($allPartNumbers), 1);
    $hue = ($baseHue + ($index * $hueStep)) % 360;
    
    return [
        'background' => "hsla($hue, 70%, 50%, 0.8)",
        'border' => "hsla($hue, 70%, 40%, 1)"
    ];
}

$results = array();

if (isset($_GET['export']) && ($serialPattern || $pnPattern || $defect_type || $startDate || $endDate || $statusFilter || $testerFilter)) {
    $conn = sqlsrv_connect($serverName, $connectionInfo);
    if ($conn === false) {
        die("Connection failed: " . print_r(sqlsrv_errors(), true));
    }
    
    $sql = buildQuery($serialPattern, $pnPattern, $defect_type, $startDate, $endDate, $statusFilter, $testerFilter, $startTime, $endTime, $isLoggedIn);
    $stmt = sqlsrv_query($conn, $sql);
    
    if ($stmt !== false) {
        $exportResults = array();
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $exportResults[] = $row;
        }
        
        sqlsrv_free_stmt($stmt);
        sqlsrv_close($conn);
        
        if ($_GET['export'] == 'json') {
            outputJson($exportResults);
        } elseif ($_GET['export'] == 'csv') {
            outputCsv($exportResults, 'quality_report_' . date('Y-m-d_H-i-s') . '.csv');
        }
    }
}

if ($showResults) {
    $conn = sqlsrv_connect($serverName, $connectionInfo);
    
    if ($conn === false) {
        die("Connection failed: " . print_r(sqlsrv_errors(), true));
    }
    
    try {
        $sql = buildQuery($serialPattern, $pnPattern, $defect_type, $startDate, $endDate, $statusFilter, $testerFilter, $startTime, $endTime, $isLoggedIn);
        $stmt = sqlsrv_query($conn, $sql);
        
        if ($stmt === false) {
            die("Query failed: " . print_r(sqlsrv_errors(), true));
        }
        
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
    /* Right Sidebar Styles - เพิ่มส่วนนี้ */
.right-sidebar {
    position: fixed;
    right: 0;
    top: 0;
    width: 120px;
    height: 100vh;
    background: linear-gradient(180deg, #2c3e50 0%, #34495e 100%);
    box-shadow: -2px 0 10px rgba(0,0,0,0.2);
    z-index: 1000;
    display: flex;
    flex-direction: column;
    padding: 20px 0;
    gap: 10px;
}

.sidebar-btn {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 15px 10px;
    margin: 0 10px;
    background: rgba(255, 255, 255, 0.1);
    color: white;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    text-decoration: none;
    text-align: center;
    font-size: 11px;
    font-weight: bold;
    transition: all 0.3s ease;
    min-height: 80px;
}

.sidebar-btn:hover {
    background: rgba(255, 255, 255, 0.2);
    transform: translateX(-5px);
    box-shadow: -2px 2px 8px rgba(0,0,0,0.3);
}

.sidebar-btn.home {
    background: linear-gradient(135deg, #ff9800 0%, #f57c00 100%);
}

.sidebar-btn.cpk-all {
    background: linear-gradient(135deg, #28a745 0%, #1e7e34 100%);
}

.sidebar-btn.cpk-single {
    background: linear-gradient(135deg, #28a745 0%, #1e7e34 100%);
}

.sidebar-btn.debug {
    background: linear-gradient(135deg, #6c757d 0%, #495057 100%);
}

.sidebar-icon {
    font-size: 24px;
    margin-bottom: 5px;
}

body {
    margin-right: 140px; /* เพิ่ม margin ขวาให้เนื้อหาไม่ทับ sidebar */
}

@media (max-width: 768px) {
    body {
        margin-right: 70px;
    }
    
    .right-sidebar {
        width: 60px;
        padding: 10px 0;
    }
    
    .sidebar-btn {
        padding: 10px 5px;
        margin: 0 5px;
        font-size: 9px;
        min-height: 60px;
    }
    
    .sidebar-icon {
        font-size: 18px;
    }
}
    
    
    
        body { 
            font-family: Arial, sans-serif; 
            margin: 20px; 
            background-color: #f5f5f5;
        }
        
                /* Loading Styles */
        .loading-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.75); z-index: 9999; justify-content: center; align-items: center; backdrop-filter: blur(3px); }
        .loading-overlay.active { display: flex; }
        .loading-content { background: white; padding: 40px 50px; border-radius: 20px; box-shadow: 0 20px 60px rgba(0,0,0,0.4); text-align: center; max-width: 450px; width: 90%; animation: slideIn 0.3s ease-out; }
        @keyframes slideIn { from { opacity: 0; transform: translateY(-30px); } to { opacity: 1; transform: translateY(0); } }
        .loading-spinner { width: 70px; height: 70px; margin: 0 auto 25px; border: 6px solid #f3f3f3; border-top: 6px solid #007cba; border-right: 6px solid #00a8e8; border-radius: 50%; animation: spin 0.8s linear infinite; }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
        .loading-text { font-size: 20px; color: #333; margin-bottom: 15px; font-weight: bold; }
        .loading-subtext { font-size: 14px; color: #666; margin-bottom: 30px; line-height: 1.5; }
        .progress-bar-container { width: 100%; height: 10px; background: #e8e8e8; border-radius: 10px; overflow: hidden; margin-bottom: 20px; box-shadow: inset 0 2px 4px rgba(0,0,0,0.1); }
        .progress-bar { height: 100%; background: linear-gradient(90deg, #007cba 0%, #00a8e8 50%, #007cba 100%); background-size: 200% 100%; border-radius: 10px; animation: progressMove 1.5s ease-in-out infinite; width: 100%; }
        @keyframes progressMove { 0% { background-position: 0% 0%; } 100% { background-position: 200% 0%; } }
        .loading-dots { display: inline-block; font-size: 20px; color: #007cba; font-weight: bold; }
        .loading-dots span { animation: blink 1.4s infinite both; }
        .loading-dots span:nth-child(2) { animation-delay: 0.2s; }
        .loading-dots span:nth-child(3) { animation-delay: 0.4s; }
        @keyframes blink { 0%, 80%, 100% { opacity: 0.3; } 40% { opacity: 1; } }
        .loading-footer { font-size: 12px; color: #999; margin-top: 15px; font-style: italic; }
        
.serial-link {
    color: #007cba;
    text-decoration: none;
    font-weight: bold;
    cursor: pointer;
    transition: all 0.3s;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

.serial-link:hover {
    color: #005a8b;
    text-decoration: underline;
}

.serial-link svg {
    opacity: 0;
    transition: opacity 0.3s;
    width: 14px;
    height: 14px;
    fill: currentColor;
}

.serial-link:hover svg {
    opacity: 1;
}  
        
        
        
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .header-container {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        .logo-container {
            text-align: center;
            margin-left: 20px;
        }
        .logo-container img {
            height: 35px;
            margin-bottom: 5px;
            max-width: 200px;
        }
        .logo-text {
            font-size: 12px;
            color:gray;
            font-weight: bold;
        }
        @media (max-width: 768px) {
            .header-container {
                flex-direction: column;
                align-items: center;
                text-align: center;
            }
            .logo-container {
                margin-left: 0;
                margin-top: 15px;
            }
        }
        .form-container { 
            background: #f9f9f9; 
            padding: 20px; 
            margin: 20px 0; 
            border-radius: 5px;
            border: 1px solid #ddd;
        }
        .form-row {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            align-items: end;
            margin-bottom: 15px;
        }
        .form-group {
            display: flex;
            flex-direction: column;
        }
        .form-group label {
            margin-bottom: 5px;
            font-weight: bold;
            color: #333;
        }
        .form-group input {
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }
        .form-group input[type="text"] {
            width: 250px;
        }
        .form-group input[type="date"] {
            width: 150px;
        }
        .form-group input[type="time"] {
            width: 100px;
        }
        .btn {
            padding: 10px 20px;
            background: #007cba;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            text-decoration: none;
            display: inline-block;
        }
        .btn:hover {
            background: #005a8b;
        }
        .btn-secondary {
            background: #6c757d;
        }
        .btn-secondary:hover {
            background: #545b62;
        }
        .btn-success {
            background: #28a745;
        }
        .btn-success:hover {
            background: #1e7e34;
        }
        table { 
            width: 100%; 
            border-collapse: collapse; 
            margin: 20px 0; 
            font-size: 14px;
        }
        th, td { 
            border: 1px solid #ddd; 
            padding: 8px; 
            text-align: left; 
        }
        th { 
            background-color: #f0f0f0; 
            font-weight: bold;
            position: sticky;
            top: 0;
        }
        .pass { color: #28a745; font-weight: bold; }
        .fail { color: #dc3545; font-weight: bold; }
        .export-buttons { 
            margin: 20px 0; 
            text-align: right;
        }
        .stats-container {
            display: flex;
            gap: 20px;
            margin: 20px 0;
            flex-wrap: wrap;
        }
        .stat-box {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
            border-left: 4px solid #007cba;
            flex: 1;
            min-width: 150px;
        }
        .stat-box h4 {
            margin: 0 0 10px 0;
            color: #333;
        }
        .stat-number {
            font-size: 24px;
            font-weight: bold;
            color: #007cba;
        }
        .no-results {
            text-align: center;
            color: #666;
            font-style: italic;
            padding: 40px;
        }
        .search-info {
            background: #e9ecef;
            padding: 10px;
            border-radius: 5px;
            margin: 10px 0;
            font-size: 14px;
        }
        .chart-container {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin: 20px 0;
            border: 1px solid #ddd;
        }
        .chart-wrapper {
            position: relative;
            height: 400px;
            margin-top: 15px;
        }
        .chart-title {
            font-size: 18px;
            font-weight: bold;
            color: #333;
            margin-bottom: 10px;
            text-align: center;
        }
        .chart-info {
            font-size: 14px;
            color: #666;
            text-align: center;
            margin-bottom: 15px;
        }
        .chart-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(600px, 1fr));
            gap: 20px;
            margin: 20px 0;
        }
        .part-number-legend {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
            margin: 10px 0;
            border: 1px solid #ddd;
        }
        .legend-item {
            display: inline-block;
            margin: 5px 10px;
            padding: 5px 10px;
            border-radius: 3px;
            font-size: 12px;
            font-weight: bold;
        }
        
        
        /* เพิ่ม CSS เหล่านี้ในส่วน <style> */
.login-modal {
    display: none;
    position: fixed;
    z-index: 10000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0, 0, 0, 0.7);
    backdrop-filter: blur(5px);
}

.login-modal.active {
    display: flex;
    justify-content: center;
    align-items: center;
}

.login-content {
    background: white;
    padding: 40px;
    border-radius: 12px;
    box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
    max-width: 400px;
    width: 90%;
    animation: slideDown 0.3s ease-out;
}

@keyframes slideDown {
    from {
        opacity: 0;
        transform: translateY(-50px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.login-header {
    text-align: center;
    margin-bottom: 30px;
}

.login-header h2 {
    color: #333;
    margin-bottom: 10px;
}

.login-header p {
    color: #666;
    font-size: 14px;
}

.login-form {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.form-input-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.form-input-group label {
    font-weight: bold;
    color: #333;
    font-size: 14px;
}

.form-input-group input[type="password"] {
    padding: 12px;
    border: 2px solid #ddd;
    border-radius: 6px;
    font-size: 16px;
    transition: border-color 0.3s;
}

.form-input-group input[type="password"]:focus {
    outline: none;
    border-color: #007cba;
}

.remember-me {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
}

.remember-me input[type="checkbox"] {
    width: 18px;
    height: 18px;
    cursor: pointer;
}

.login-btn {
    padding: 12px;
    background: #007cba;
    color: white;
    border: none;
    border-radius: 6px;
    font-size: 16px;
    font-weight: bold;
    cursor: pointer;
    transition: background 0.3s;
}

.login-btn:hover {
    background: #005a8b;
}

.login-error {
    background: #fee;
    color: #c33;
    padding: 12px;
    border-radius: 6px;
    border-left: 4px solid #c33;
    font-size: 14px;
    margin-bottom: 15px;
}

.locked-section {
    background: #f8f9fa;
    padding: 30px;
    border-radius: 8px;
    border: 2px dashed #ddd;
    text-align: center;
    margin: 20px 0;
}

.locked-section h3 {
    color: #666;
    margin-bottom: 15px;
}

.locked-icon {
    font-size: 48px;
    margin-bottom: 15px;
}

.unlock-btn {
    display: inline-block;
    padding: 12px 24px;
    background: #007cba;
    color: white;
    border: none;
    border-radius: 6px;
    font-size: 16px;
    font-weight: bold;
    cursor: pointer;
    text-decoration: none;
    transition: background 0.3s;
}

.unlock-btn:hover {
    background: #005a8b;
}

.logout-section {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 15px;
    margin: 10px 0;
    padding: 10px;
    background: #e7f3ff;
    border-radius: 6px;
}

.logout-section span {
    color: #333;
    font-weight: bold;
}

.logout-btn {
    padding: 8px 16px;
    background: #dc3545;
    color: white;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    text-decoration: none;
    font-size: 14px;
    transition: background 0.3s;
}

.logout-btn:hover {
    background: #c82333;
}
        
        
        
</style>
</head>
<body>

<div id="loginModal" class="login-modal">
    <div class="login-content">
        <div class="login-header">
            <div style="font-size: 48px; margin-bottom: 15px;">������</div>
            <h2>Tester Performance Access</h2>
            <p>Enter password to view data</p>
        </div>
        
        <?php if (isset($loginError)): ?>
        <div class="login-error">
            ❌ <?php echo htmlspecialchars($loginError); ?>
        </div>
        <?php endif; ?>
        
        <form method="POST" class="login-form">
            <div class="form-input-group">
                <label for="password">Password:</label>
                <input type="password" id="password" name="password" 
                       placeholder="Enter access password" required autofocus>
            </div>
            
            <div class="remember-me">
                <input type="checkbox" id="remember" name="remember">
                <label for="remember">Remember me for 30 days</label>
            </div>
            
            <button type="submit" name="login" class="login-btn">
                ������ Unlock Access
            </button>
            
            <div style="text-align: center; font-size: 12px; color: #999; margin-top: 10px;">
                Password hint: modem tester
            </div>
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
<div class="right-sidebar">
    <a href="http://nts3103/philips/" class="sidebar-btn home">
        <div class="sidebar-icon"></div>
        <div>Home</div>
    </a>
    
    <a href="http://nts3103/philips/cpk_all.php" class="sidebar-btn cpk-all">
        <div class="sidebar-icon"></div>
        <div>Analyze Cpk<br>All Param</div>
    </a>
    
    <a href="http://nts3103/philips/cpk.php" class="sidebar-btn cpk-single">
        <div class="sidebar-icon"></div>
        <div>Analyze Cpk<br>Single</div>
    </a>
    
    <a href="http://nts3103/philips/engineering" class="sidebar-btn debug">
        <div class="sidebar-icon"></div>
        <div>Debug<br>Eng Mode</div>
    </a>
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
            <h3>Search Parameters<?php echo $isLoggedIn ? ' - No Limit (Authenticated)' : ' - 1000 data MAX'; ?></h3>
            <form method="GET" action="" id="searchForm">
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
                               placeholder="เช่น CAX521T12C หรือ CAX% หรือ %CAX%">
                    </div>  
                    
                    <div class="form-group">
                        <label for="defect_type">Failure Pattern:</label>
                        <input type="text" id="defect_type" name="defect_type" 
                               value="<?php echo htmlspecialchars($defect_type); ?>" 
                               placeholder="เช่น ZONE J">
                    </div> 
                    <div class="form-group">
                        <label for="tester_filter">Test Station:</label>
<select id="tester_filter" name="tester_filter" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; width: 180px;">
    <option value="">ALL</option>
    <option value="3100709" <?php echo $testerFilter == '3100709' ? 'selected' : ''; ?>>DS2:AIO</option>
    <option value="3101078" <?php echo $testerFilter == '3101078' ? 'selected' : ''; ?>>DS1:SOUND TEST</option>
    <option value="3101071" <?php echo $testerFilter == '3101071' ? 'selected' : ''; ?>>DS1:POST TEST</option>
    <option value="3101070" <?php echo $testerFilter == '3101070' ? 'selected' : ''; ?>>DS1:HUMIDIFIER TEST</option>
    <option value="3100386" <?php echo $testerFilter == '3100386' ? 'selected' : ''; ?>>DS1:US MODEM TEST</option>
    <option value="3100688" <?php echo $testerFilter == '3100688' ? 'selected' : ''; ?>>DS1:CAT M1 MODEM</option>
    <option value="3100589" <?php echo $testerFilter == '3100589' ? 'selected' : ''; ?>>EVO:OBM</option>
    <option value="3100587" <?php echo $testerFilter == '3100587' ? 'selected' : ''; ?>>EVO:PRE/POST TEST</option>
    <option value="3100588" <?php echo $testerFilter == '3100589' ? 'selected' : ''; ?>>EVO:FINAL CONFIG</option>
    <option value="3100585" <?php echo $testerFilter == '3100585' ? 'selected' : ''; ?>>EVO:HIPOT</option>
    <option value="3100584" <?php echo $testerFilter == '3100584' ? 'selected' : ''; ?>>EVO:SOUND TEST</option>
</select>
                    </div>  
                    <div class="form-group">
                        <label for="status_filter">Test Result:</label>
<select id="status_filter" name="status_filter" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; width: 180px;">
    <option value="">ALL</option>
    <option value="PASS">PASS</option>
    <option value="FAIL">FAIL</option>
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
                    <button type="submit" class="btn">Search</button>    
                     </div>
                                         <div class="form-group">
                    <a href="http://nts3103/philips/" class="btn btn-secondary" style="background: orange; text-decoration: none; display: inline-block;">Home</a>    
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
                    <a href="http://nts3103/philips/cpk.php" class="btn" style="background: #28a745; text-decoration: none; display: inline-block;">Analyze Cpk - Single parameter</a>
                    <a href="http://nts3103/philips/engineering" class="btn" style="background: #a7a7a7; text-decoration: none; display: inline-block;">Test Shill - Debug - Eng Mode Loginfo</a>
                    </div>
            </form>
        </div>

        <?php if ($showResults): ?>
            <div class="search-info">
                <strong>Search Criteria:</strong>
                <?php if ($serialPattern): ?>
                    Serial: <code><?php echo htmlspecialchars($serialPattern); ?></code>
                <?php endif; ?>   
                <?php if ($pnPattern): ?>
                    Part Number: <code><?php echo htmlspecialchars($pnPattern); ?></code>
                <?php endif; ?>        
                <?php if ($startDate): ?>
                    From: <code><?php echo htmlspecialchars($startDate . ' ' . $startTime); ?></code>
                <?php endif; ?>
                <?php if ($endDate): ?>
                    To: <code><?php echo htmlspecialchars($endDate . ' ' . $endTime); ?></code>
                <?php endif; ?>
                <?php if ($testerFilter): ?>
                    Test Station: <code style="color: #007cba;"><?php echo htmlspecialchars(getTesterName($testerFilter)); ?></code>
                <?php endif; ?>
                <?php if ($statusFilter): ?>
                    Status: <code style="color: <?php echo $statusFilter == 'PASS' ? '#28a745' : '#dc3545'; ?>;"><?php echo htmlspecialchars($statusFilter); ?></code>
                <?php endif; ?>
            </div>
            
            <?php if (!empty($results)): ?>
                <div class="export-buttons">

                    <a href="?export=csv&serial_pattern=<?php echo urlencode($serialPattern); ?>&pn_pattern=<?php echo urlencode($pnPattern); ?>&start_date=<?php echo urlencode($startDate); ?>&end_date=<?php echo urlencode($endDate); ?>&start_time=<?php echo urlencode($startTime); ?>&end_time=<?php echo urlencode($endTime); ?>&status_filter=<?php echo urlencode($statusFilter); ?>&tester_filter=<?php echo urlencode($testerFilter); ?>" 
                       class="btn btn-success">Export CSV</a>
                </div>

<?php
// คำนวณสถิติ Overall Yield และ FPY

$dateRange = array();
$dailyStats = array();
$allPartNumbers = array();

// *** เพิ่มส่วนนี้สำหรับ Overall Yield (ผลการทดสอบล่าสุด) ***
$serialLastTest = array(); // เก็บการทดสอบล่าสุดของแต่ละ Serial + Part Number
$firstTestRecords = array(); // เก็บการทดสอบครั้งแรกสำหรับ FPY

foreach ($results as $row) {
    $serial = $row['Serial'] ?? 'Unknown';
    $partNumber = $row['Material'] ?? 'Unknown';
    $status = $row['status_value'];
    $datetime = $row['dtime_stamp'];
    
    // สร้าง key ที่ไม่ซ้ำสำหรับแต่ละ Serial + Part Number combination
    $uniqueKey = $partNumber . '|' . $serial;
    
    // === ส่วนสำหรับ FPY (การทดสอบครั้งแรก) ===
    if (!isset($firstTestRecords[$uniqueKey])) {
        $firstTestRecords[$uniqueKey] = array(
            'datetime' => $datetime,
            'status' => $status,
            'partNumber' => $partNumber,
            'serial' => $serial,
            'defect_type' => $row['defect_type_text'] ?? ''
        );
    } else {
        // ถ้ามีแล้ว ให้เปรียบเทียบเวลา เอาตัวที่เก่ากว่า (ทดสอบก่อน)
        if (strtotime($datetime) < strtotime($firstTestRecords[$uniqueKey]['datetime'])) {
            $firstTestRecords[$uniqueKey] = array(
                'datetime' => $datetime,
                'status' => $status,
                'partNumber' => $partNumber,
                'serial' => $serial,
                'defect_type' => $row['defect_type_text'] ?? ''
            );
        }
    }
    
    // === ส่วนสำหรับ Overall Yield (การทดสอบล่าสุด) ===
    if (!isset($serialLastTest[$uniqueKey])) {
        $serialLastTest[$uniqueKey] = array(
            'datetime' => $datetime,
            'status' => $status,
            'partNumber' => $partNumber,
            'serial' => $serial,
            'defect_type' => $row['defect_type_text'] ?? ''
        );
    } else {
        // ถ้ามีแล้ว ให้เปรียบเทียบเวลา เอาตัวที่ใหม่กว่า (ทดสอบล่าสุด)
        if (strtotime($datetime) > strtotime($serialLastTest[$uniqueKey]['datetime'])) {
            $serialLastTest[$uniqueKey] = array(
                'datetime' => $datetime,
                'status' => $status,
                'partNumber' => $partNumber,
                'serial' => $serial,
                'defect_type' => $row['defect_type_text'] ?? ''
            );
        }
    }
    
    // เก็บ Part Number ทั้งหมด
    if (!in_array($partNumber, $allPartNumbers)) {
        $allPartNumbers[] = $partNumber;
    }
    
    // Daily stats (ใช้ทุกการทดสอบ)
    if (!empty($datetime)) {
        $dateOnly = date('Y-m-d', strtotime($datetime));
        
        if (!isset($dailyStats[$dateOnly])) {
            $dailyStats[$dateOnly] = array();
        }
        
        if (!isset($dailyStats[$dateOnly][$partNumber])) {
            $dailyStats[$dateOnly][$partNumber] = ['PASS' => 0, 'FAIL' => 0];
        }
        
        if ($status == 'PASS') {
            $dailyStats[$dateOnly][$partNumber]['PASS']++;
        } elseif ($status == 'FAIL') {
            $dailyStats[$dateOnly][$partNumber]['FAIL']++;
        }
        
        $dateRange[] = $datetime;
    }
}

// *** คำนวณ Overall Yield จากการทดสอบล่าสุด ***
$overallPassCount = 0;
$overallFailCount = 0;
$overallDefectTypes = array();

foreach ($serialLastTest as $key => $testRecord) {
    $status = $testRecord['status'];
    
    // นับ Overall Yield
    if ($status == 'PASS') {
        $overallPassCount++;
    } elseif ($status == 'FAIL') {
        $overallFailCount++;
        if (!empty($testRecord['defect_type'])) {
            $overallDefectTypes[$testRecord['defect_type']] = ($overallDefectTypes[$testRecord['defect_type']] ?? 0) + 1;
        }
    }
}

// Overall Yield ตาม Part Number
$overallPartNumberStats = array();
foreach ($serialLastTest as $key => $testRecord) {
    $partNumber = $testRecord['partNumber'];
    $status = $testRecord['status'];
    
    if (!isset($overallPartNumberStats[$partNumber])) {
        $overallPartNumberStats[$partNumber] = ['PASS' => 0, 'FAIL' => 0, 'TOTAL' => 0];
    }
    
    if ($status == 'PASS') {
        $overallPartNumberStats[$partNumber]['PASS']++;
    } elseif ($status == 'FAIL') {
        $overallPartNumberStats[$partNumber]['FAIL']++;
    }
    $overallPartNumberStats[$partNumber]['TOTAL']++;
}

// *** คำนวณ FPY จากการทดสอบครั้งแรก ***
$fpyStats = array(); // สถิติ FPY ตาม Part Number
$fpyPassCount = 0;
$fpyFailCount = 0;
$fpyDefectTypes = array();

foreach ($firstTestRecords as $key => $testRecord) {
    $partNumber = $testRecord['partNumber'];
    $status = $testRecord['status'];
    
    // นับ FPY
    if ($status == 'PASS') {
        $fpyPassCount++;
    } elseif ($status == 'FAIL') {
        $fpyFailCount++;
        if (!empty($testRecord['defect_type'])) {
            $fpyDefectTypes[$testRecord['defect_type']] = ($fpyDefectTypes[$testRecord['defect_type']] ?? 0) + 1;
        }
    }
    
    // FPY ตาม Part Number
    if (!isset($fpyStats[$partNumber])) {
        $fpyStats[$partNumber] = ['PASS' => 0, 'FAIL' => 0, 'TOTAL' => 0];
    }
    
    if ($status == 'PASS') {
        $fpyStats[$partNumber]['PASS']++;
    } elseif ($status == 'FAIL') {
        $fpyStats[$partNumber]['FAIL']++;
    }
    $fpyStats[$partNumber]['TOTAL']++;
}

ksort($dailyStats);

$totalCount = count($results); // จำนวนการทดสอบทั้งหมด (รวม retest)
$uniqueSerialCount = count($serialLastTest); // จำนวน Serial Number ที่ไม่ซ้ำ
$fpyTotalCount = count($firstTestRecords); // จำนวนสำหรับ FPY

// Overall Yield = (จำนวน Serial ที่ผ่านในการทดสอบล่าสุด) / (จำนวน Serial ทั้งหมด)
$overallYieldRate = $uniqueSerialCount > 0 ? round(($overallPassCount / $uniqueSerialCount) * 100, 2) : 0;

// First Pass Yield
$fpyRate = $fpyTotalCount > 0 ? round(($fpyPassCount / $fpyTotalCount) * 100, 2) : 0;

// สำหรับแสดงจำนวน retest
$retestCount = $totalCount - $uniqueSerialCount;
?>

<!-- แทนที่ส่วน Stats Container -->
<div class="stats-container">
    <div class="stat-box">
        <h4>Total Test Records</h4>
        <div class="stat-number"><?php echo $totalCount; ?></div>
        <small>All tests (including <?php echo $retestCount; ?> retests)</small>
    </div>
    
    <div class="stat-box" style="border-left-color: #17a2b8;">
        <h4>Unique Serials</h4>
        <div class="stat-number" style="color: #17a2b8;"><?php echo $uniqueSerialCount; ?></div>
        <small>Individual units tested</small>
    </div>
    
    <div class="stat-box">
        <h4>Overall Yield (Latest Test)</h4>
        <div class="stat-number" style="color: <?php echo $overallYieldRate >= 95 ? '#28a745' : ($overallYieldRate >= 90 ? '#ffc107' : '#dc3545'); ?>;">
            <?php echo $overallYieldRate; ?>%
        </div>
        <small>PASS: <?php echo $overallPassCount; ?> / FAIL: <?php echo $overallFailCount; ?></small>
    </div>
    
    <div class="stat-box" style="border-left-color: #28a745;">
        <h4>First Pass Yield (FPY)</h4>
        <div class="stat-number" style="color: <?php echo $fpyRate >= 95 ? '#28a745' : ($fpyRate >= 90 ? '#ffc107' : '#dc3545'); ?>;">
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
    <div class="stat-box" style="border-left-color: #28a745;">
        <h4>Data Limit</h4>
        <div class="stat-number" style="color: #28a745;">∞</div>
        <small>Unlimited (Authenticated)</small>
    </div>
    <?php else: ?>
    <div class="stat-box" style="border-left-color: #ffc107;">
        <h4>Data Limit</h4>
        <div class="stat-number" style="color: #ffc107;">1000</div>
        <small>Max records (Guest)</small>
    </div>
    <?php endif; ?>
</div>

<!-- เพิ่มส่วนแสดง Yield Comparison -->
<div style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px; border-radius: 8px; margin: 20px 0;">
    <h3 style="color: white; margin-top: 0;">Yield Comparison Analysis</h3>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;">
        <div style="background: rgba(255,255,255,0.2); padding: 15px; border-radius: 8px;">
            <div style="font-size: 14px; opacity: 0.9;">First Pass Yield (FPY)</div>
            <div style="font-size: 32px; font-weight: bold;"><?php echo $fpyRate; ?>%</div>
            <div style="font-size: 12px; opacity: 0.8;">First test results only</div>
        </div>
        <div style="background: rgba(255,255,255,0.2); padding: 15px; border-radius: 8px;">
            <div style="font-size: 14px; opacity: 0.9;">Overall Yield</div>
            <div style="font-size: 32px; font-weight: bold;"><?php echo $overallYieldRate; ?>%</div>
            <div style="font-size: 12px; opacity: 0.8;">Latest test results</div>
        </div>
        <div style="background: rgba(255,255,255,0.2); padding: 15px; border-radius: 8px;">
            <div style="font-size: 14px; opacity: 0.9;">Yield Improvement</div>
            <div style="font-size: 32px; font-weight: bold;">
                <?php echo round($overallYieldRate - $fpyRate, 2); ?>%
            </div>
            <div style="font-size: 12px; opacity: 0.8;">Gain from retests</div>
        </div>
        <div style="background: rgba(255,255,255,0.2); padding: 15px; border-radius: 8px;">
            <div style="font-size: 14px; opacity: 0.9;">Retest Rate</div>
            <div style="font-size: 32px; font-weight: bold;">
                <?php echo $uniqueSerialCount > 0 ? round(($retestCount / $uniqueSerialCount) * 100, 2) : 0; ?>%
            </div>
            <div style="font-size: 12px; opacity: 0.8;"><?php echo $retestCount; ?> retests</div>
        </div>
    </div>
</div>

<!-- Part Number Performance Summary -->
<?php if (count($overallPartNumberStats) > 1): ?>
<h3>Part Number Performance Summary</h3>
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 15px; margin: 20px 0;">
    <?php foreach ($overallPartNumberStats as $partNumber => $overallStats): ?>
        <?php 
        $overallTotal = $overallStats['TOTAL'];
        $overallPN_PassRate = $overallTotal > 0 ? round(($overallStats['PASS'] / $overallTotal) * 100, 2) : 0;
        
        // FPY สำหรับ Part Number นี้
        $fpyPN = isset($fpyStats[$partNumber]) ? $fpyStats[$partNumber] : ['PASS' => 0, 'FAIL' => 0, 'TOTAL' => 0];
        $fpyTotal = $fpyPN['TOTAL'];
        $fpyPN_PassRate = $fpyTotal > 0 ? round(($fpyPN['PASS'] / $fpyTotal) * 100, 2) : 0;
        
        $colors = getPartNumberColor($partNumber, $allPartNumbers);
        ?>
    <div class="stat-box" style="border-left-color: <?php echo $colors['border']; ?>;">
        <h4 style="color: <?php echo $colors['border']; ?>;"><?php echo htmlspecialchars($partNumber); ?></h4>
        
        <div style="background: #f8f9fa; padding: 10px; border-radius: 5px; margin: 10px 0;">
            <div style="font-weight: bold; color: #007cba; margin-bottom: 5px;">
                Overall Yield: <?php echo $overallPN_PassRate; ?>%
            </div>
            <div style="display: flex; justify-content: space-between; font-size: 13px;">
                <span>Unique: <?php echo $overallTotal; ?></span>
                <span style="color: #28a745;">PASS: <?php echo $overallStats['PASS']; ?></span>
                <span style="color: #dc3545;">FAIL: <?php echo $overallStats['FAIL']; ?></span>
            </div>
        </div>
        
        <div style="background: #e9ecef; padding: 10px; border-radius: 5px;">
            <div style="font-weight: bold; color: #28a745; margin-bottom: 5px;">
                FPY: <?php echo $fpyPN_PassRate; ?>%
            </div>
            <div style="display: flex; justify-content: space-between; font-size: 13px;">
                <span>First: <?php echo $fpyTotal; ?></span>
                <span style="color: #28a745;">PASS: <?php echo $fpyPN['PASS']; ?></span>
                <span style="color: #dc3545;">FAIL: <?php echo $fpyPN['FAIL']; ?></span>
            </div>
        </div>
        
        <div style="display: flex; justify-content: space-between; font-size: 12px; margin-top: 10px; padding-top: 10px; border-top: 1px solid #ddd;">
            <span>Improvement: <strong style="color: <?php echo ($overallPN_PassRate - $fpyPN_PassRate) >= 0 ? '#28a745' : '#dc3545'; ?>;">
                <?php echo round($overallPN_PassRate - $fpyPN_PassRate, 2); ?>%
            </strong></span>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- เพิ่มส่วนแสดง Overall Yield Defect Types -->
<?php if (!empty($overallDefectTypes)): ?>
<h3>Current Defect Type Distribution (Failed Units - Latest Test)</h3>
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 10px; margin: 20px 0;">
    <?php 
    arsort($overallDefectTypes);
    foreach ($overallDefectTypes as $type => $count): 
        $percentage = $overallFailCount > 0 ? round(($count / $overallFailCount) * 100, 2) : 0;
    ?>
    <div class="stat-box" style="border-left-color: #dc3545;">
        <strong><?php echo htmlspecialchars($type); ?></strong><br>
        <span style="font-size: 18px; color: #dc3545;"><?php echo $count; ?> units</span><br>
        <small style="color: #666;"><?php echo $percentage; ?>% of failed units</small>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- เพิ่มส่วนแสดง FPY Defect Types -->
<?php if (!empty($fpyDefectTypes)): ?>
<h3>FPY Defect Type Distribution (First Test Failures Only)</h3>
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 10px; margin: 20px 0;">
    <?php 
    arsort($fpyDefectTypes);
    foreach ($fpyDefectTypes as $type => $count): 
        $percentage = $fpyFailCount > 0 ? round(($count / $fpyFailCount) * 100, 2) : 0;
    ?>
    <div class="stat-box" style="border-left-color: #dc3545;">
        <strong><?php echo htmlspecialchars($type); ?></strong><br>
        <span style="font-size: 18px; color: #dc3545;"><?php echo $count; ?> failures</span><br>
        <small style="color: #666;"><?php echo $percentage; ?>% of FPY failures</small>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

                <?php if (count($allPartNumbers) > 1): ?>
                <div class="part-number-legend">
                    <strong>Part Number Color Legend:</strong><br>
                    <?php foreach ($allPartNumbers as $index => $pn): ?>
                        <?php $colors = getPartNumberColor($pn, $allPartNumbers); ?>
                        <span class="legend-item" style="background: <?php echo $colors['background']; ?>; color: white;">
                            <?php echo htmlspecialchars($pn); ?>
                        </span>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

<?php if (count($allPartNumbers) > 1): ?>
<div class="chart-container">
    <div class="chart-title">Part Number Distribution</div>
    <div class="chart-info">คลิกที่กราฟเพื่อดูข้อมูลแต่ละ Part Number</div>
    <div class="chart-wrapper" style="height: 400px;">
        <canvas id="partNumberChart"></canvas>
    </div>
</div>

<script>
const totalOverallPassCount = <?php echo $overallPassCount; ?>;
const totalOverallFailCount = <?php echo $overallFailCount; ?>;
const totalUniqueSerials = <?php echo $uniqueSerialCount; ?>;
const calculatedOverallYield = totalUniqueSerials > 0 ? Number(((totalOverallPassCount / totalUniqueSerials) * 100).toFixed(2)) : 0;
const partNumberData = <?php echo json_encode($overallPartNumberStats); ?>;
const allPartNumbers = <?php echo json_encode($allPartNumbers); ?>;

function getPartNumberColors(partNumbers) {
    const colors = [];
    const baseHue = 200;
    const hueStep = 360 / Math.max(partNumbers.length, 1);
    
    partNumbers.forEach((pn, index) => {
        const hue = (baseHue + (index * hueStep)) % 360;
        colors.push({
            background: `hsla(${hue}, 70%, 50%, 0.8)`,
            border: `hsla(${hue}, 70%, 40%, 1)`
        });
    });
    
    return colors;
}

const partNumberCtx = document.getElementById('partNumberChart').getContext('2d');
const partNumberColors = getPartNumberColors(allPartNumbers);

const partNumberLabels = [];
const partNumberValues = [];
const partNumberBackgroundColors = [];
const partNumberBorderColors = [];
const partNumberYields = [];

allPartNumbers.forEach((pn, index) => {
    const passCount = partNumberData[pn].PASS || 0;
    const failCount = partNumberData[pn].FAIL || 0;
    const total = passCount + failCount;
    const yield = total > 0 ? Number((passCount / total * 100).toFixed(1)) : 0;
    
    partNumberLabels.push(`${pn} (${yield}%)`);
    partNumberValues.push(total);
    partNumberYields.push({
        partNumber: pn,
        yield: yield,
        pass: passCount,
        fail: failCount,
        total: total
    });
    partNumberBackgroundColors.push(partNumberColors[index].background);
    partNumberBorderColors.push(partNumberColors[index].border);
});

const partNumberChart = new Chart(partNumberCtx, {
    type: 'doughnut',
    data: {
        labels: partNumberLabels,
        datasets: [{
            data: partNumberValues,
            backgroundColor: partNumberBackgroundColors,
            borderColor: partNumberBorderColors,
            borderWidth: 2
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            title: {
                display: true,
                text: function() {
                    const avgYield = partNumberYields.reduce((sum, item) => sum + item.yield, 0) / partNumberYields.length;
                    return `Average Part Number Yield: ${avgYield.toFixed(1)}%`;
                }(),
                font: {
                    size: 16,
                    weight: 'bold'
                },
                color: '#333'
            },
            legend: {
                position: 'right',
                labels: {
                    font: {
                        size: 12
                    },
                    generateLabels: function(chart) {
                        const data = chart.data;
                        if (!data.labels || !data.datasets || data.datasets.length === 0) {
                            return [];
                        }
                        
                        return data.labels.map((label, index) => {
                            const meta = chart.getDatasetMeta(0);
                            const style = meta.controller.getStyle(index);
                            const yieldData = partNumberYields[index];
                            
                            let displayText = `${yieldData.partNumber}: ${yieldData.total} (${yieldData.yield}%)`;
                            
                            if (yieldData.yield >= 95) {
                                displayText += ' ✅';
                            } else if (yieldData.yield >= 90) {
                                displayText += ' ⚠️';
                            } else {
                                displayText += ' ❌';
                            }
                            
                            return {
                                text: displayText,
                                fillStyle: style.backgroundColor,
                                strokeStyle: style.borderColor,
                                lineWidth: style.borderWidth,
                                hidden: false,
                                index: index
                            };
                        });
                    }
                }
            },
            tooltip: {
                callbacks: {
                    title: function(tooltipItems) {
                        const index = tooltipItems[0].dataIndex;
                        const yieldData = partNumberYields[index];
                        return `Part Number: ${yieldData.partNumber} - Yield: ${yieldData.yield}%`;
                    },
                    label: function(context) {
                        const index = context.dataIndex;
                        const yieldData = partNumberYields[index];
                        
                        return [
                            `Total Records: ${yieldData.total}`,
                            `✅ PASS: ${yieldData.pass} (${yieldData.yield}%)`,
                            `❌ FAIL: ${yieldData.fail} (${(100 - yieldData.yield).toFixed(1)}%)`
                        ];
                    },
                    afterLabel: function(context) {
                        const index = context.dataIndex;
                        const yieldData = partNumberYields[index];
                        
                        return [
                            '',
                            'Quality Assessment:',
                            yieldData.yield >= 95 ? '✅ Excellent (≥95%)' :
                            yieldData.yield >= 90 ? '⚠️ Good (≥90%)' :
                            yieldData.yield >= 80 ? '������ Fair (≥80%)' :
                            '❌ Needs Improvement (<80%)',
                            '',
                            `Comparison to Overall: ${yieldData.yield > calculatedOverallYield ? '+' : ''}${(yieldData.yield - calculatedOverallYield).toFixed(1)}%`
                        ];
                    },
                    footer: function(tooltipItems) {
                        return 'คลิกเพื่อดูข้อมูล Part Number นี้';
                    }
                },
                backgroundColor: 'rgba(0,0,0,0.8)',
                titleColor: '#fff',
                bodyColor: '#fff',
                footerColor: '#fff'
            }
        },
        onClick: function(event, elements) {
            if (elements && elements.length > 0) {
                const index = elements[0].index;
                const selectedPartNumber = allPartNumbers[index];
                
                const url = new URL(window.location);
                url.searchParams.set('pn_pattern', selectedPartNumber);
                
                const currentParams = new URLSearchParams(window.location.search);
                if (currentParams.get('serial_pattern')) {
                    url.searchParams.set('serial_pattern', currentParams.get('serial_pattern'));
                }
                if (currentParams.get('start_date')) {
                    url.searchParams.set('start_date', currentParams.get('start_date'));
                }
                if (currentParams.get('end_date')) {
                    url.searchParams.set('end_date', currentParams.get('end_date'));
                }
                if (currentParams.get('start_time')) {
                    url.searchParams.set('start_time', currentParams.get('start_time'));
                }
                if (currentParams.get('end_time')) {
                    url.searchParams.set('end_time', currentParams.get('end_time'));
                }
                
                window.open(url.toString(), '_blank');
            }
        },
        onHover: function(event, elements) {
            event.native.target.style.cursor = elements.length > 0 ? 'pointer' : 'default';
        }
    }
});
</script>
<?php endif; ?>

                <?php if (count($dailyStats) > 0): ?>
                <div class="chart-container">
                    <div class="chart-title">Daily Analysis by Part Number</div>
                    <div class="chart-info">คลิกที่กราฟเพื่อดูข้อมูลในวันนั้น (แต่ละสีแทน Part Number ต่างกัน)</div>
                    <div class="chart-wrapper">
                        <canvas id="dailyChart"></canvas>
                    </div>
                </div>

                <script>
                (function() {
                    const dailyData = <?php echo json_encode($dailyStats); ?>;
                    const dailyPartNumbers = <?php echo json_encode($allPartNumbers); ?>;
                    const dailyLabels = Object.keys(dailyData);
                    
                    if (dailyLabels.length === 0 || dailyPartNumbers.length === 0) {
                        const dailyChartContainer = document.querySelector('#dailyChart').closest('.chart-container');
                        if (dailyChartContainer) {
                            dailyChartContainer.style.display = 'none';
                        }
                        return;
                    }
                    
                    function getDailyPartNumberColors(partNumbers) {
                        const colors = [];
                        const baseHue = 200;
                        const hueStep = 360 / Math.max(partNumbers.length, 1);
                        
                        partNumbers.forEach((pn, index) => {
                            const hue = (baseHue + (index * hueStep)) % 360;
                            colors.push({
                                background: `hsla(${hue}, 70%, 50%, 0.8)`,
                                border: `hsla(${hue}, 70%, 40%, 1)`
                            });
                        });
                        
                        return colors;
                    }
                    
                    const dailyYieldInfo = dailyLabels.map(date => {
                        let totalPass = 0;
                        let totalFail = 0;
                        const partNumberYields = {};
                        
                        dailyPartNumbers.forEach(partNumber => {
                            const dayData = dailyData[date] || {};
                            const partData = dayData[partNumber] || { PASS: 0, FAIL: 0 };
                            const pass = partData.PASS || 0;
                            const fail = partData.FAIL || 0;
                            const total = pass + fail;
                            const yield = total > 0 ? Number((pass / total * 100).toFixed(1)) : 0;
                            
                            partNumberYields[partNumber] = { pass, fail, total, yield };
                            totalPass += pass;
                            totalFail += fail;
                        });
                        
                        const dailyTotal = totalPass + totalFail;
                        const dailyYield = dailyTotal > 0 ? Number((totalPass / dailyTotal * 100).toFixed(1)) : 0;
                        
                        return {
                            date: date,
                            totalPass,
                            totalFail,
                            totalRecords: dailyTotal,
                            yield: dailyYield,
                            partNumbers: partNumberYields
                        };
                    });
                    
                    const datasets = [];
                    const partColors = getDailyPartNumberColors(dailyPartNumbers);
                    
                    dailyPartNumbers.forEach((partNumber, index) => {
                        const passData = dailyLabels.map(date => {
                            const dayData = dailyData[date] || {};
                            const partData = dayData[partNumber] || { PASS: 0, FAIL: 0 };
                            return partData.PASS || 0;
                        });
                        
                        const failData = dailyLabels.map(date => {
                            const dayData = dailyData[date] || {};
                            const partData = dayData[partNumber] || { PASS: 0, FAIL: 0 };
                            return partData.FAIL || 0;
                        });
                        
                        const hasData = passData.some(val => val > 0) || failData.some(val => val > 0);
                        
                        if (hasData) {
                            datasets.push({
                                label: partNumber + ' (PASS)',
                                data: passData,
                                backgroundColor: partColors[index].background.replace('0.8', '0.7'),
                                borderColor: partColors[index].border,
                                borderWidth: 1,
                                stack: partNumber,
                                type: 'bar'
                            });
                            
                            datasets.push({
                                label: partNumber + ' (FAIL)',
                                data: failData,
                                backgroundColor: partColors[index].background.replace('0.8', '0.4'),
                                borderColor: partColors[index].border,
                                borderWidth: 1,
                                stack: partNumber,
                                type: 'bar'
                            });
                        }
                    });
                    
                    if (datasets.length === 0) {
                        const dailyChartContainer = document.querySelector('#dailyChart').closest('.chart-container');
                        if (dailyChartContainer) {
                            dailyChartContainer.innerHTML = '<div class="chart-title">Daily Analysis by Part Number</div><div class="no-results">No data available for daily chart</div>';
                        }
                        return;
                    }
                    
                    const dailyCtx = document.getElementById('dailyChart').getContext('2d');
                    
                    const dailyChart = new Chart(dailyCtx, {
                        type: 'bar',
                        data: {
                            labels: dailyLabels.map((date, index) => {
                                try {
                                    const d = new Date(date + 'T00:00:00');
                                    const yieldInfo = dailyYieldInfo[index];
                                    const dateStr = d.toLocaleDateString('en-US', { 
                                        month: 'short', 
                                        day: 'numeric'
                                    });
                                    return `${dateStr} (${yieldInfo.yield}%)`;
                                } catch (e) {
                                    return date;
                                }
                            }),
                            datasets: datasets
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            interaction: {
                                intersect: false,
                                mode: 'index'
                            },
                            plugins: {
                                title: {
                                    display: true,
                                    text: function() {
                                        const validYields = dailyYieldInfo.filter(day => day.totalRecords > 0);
                                        if (validYields.length > 0) {
                                            const avgDailyYield = validYields.reduce((sum, day) => sum + day.yield, 0) / validYields.length;
                                            return `Daily Analysis - Average Daily Yield: ${avgDailyYield.toFixed(1)}%`;
                                        }
                                        return 'Daily Analysis by Part Number';
                                    }(),
                                    font: {
                                        size: 16,
                                        weight: 'bold'
                                    },
                                    color: '#333'
                                },
                                legend: {
                                    display: true,
                                    position: 'top',
                                    labels: {
                                        font: {
                                            size: 10
                                        }
                                    }
                                },
                                tooltip: {
                                    callbacks: {
                                        title: function(tooltipItems) {
                                            if (tooltipItems.length > 0) {
                                                const index = tooltipItems[0].dataIndex;
                                                const yieldInfo = dailyYieldInfo[index];
                                                return `Date: ${yieldInfo.date} - Daily Yield: ${yieldInfo.yield}%`;
                                            }
                                            return '';
                                        },
                                        label: function(context) {
                                            const value = context.parsed.y;
                                            if (value > 0) {
                                                return `${context.dataset.label}: ${value} records`;
                                            }
                                            return null;
                                        },
                                        afterLabel: function(context) {
                                            const datasetLabel = context.dataset.label;
                                            if (!datasetLabel) return '';
                                            
                                            const partNumber = datasetLabel.split(' (')[0];
                                            const index = context.dataIndex;
                                            const partYieldInfo = dailyYieldInfo[index].partNumbers[partNumber];
                                            
                                            if (partYieldInfo && partYieldInfo.total > 0) {
                                                return [
                                                    `${partNumber} Total: ${partYieldInfo.total}`,
                                                    `${partNumber} Yield: ${partYieldInfo.yield}%`
                                                ];
                                            }
                                            return '';
                                        }
                                    },
                                    backgroundColor: 'rgba(0,0,0,0.8)',
                                    titleColor: '#fff',
                                    bodyColor: '#fff',
                                    filter: function(tooltipItem) {
                                        return tooltipItem.parsed.y > 0;
                                    }
                                }
                            },
                            scales: {
                                x: {
                                    stacked: true,
                                    ticks: {
                                        maxRotation: 45,
                                        font: {
                                            size: 10
                                        }
                                    }
                                },
                                y: {
                                    stacked: true,
                                    beginAtZero: true,
                                    title: {
                                        display: true,
                                        text: 'Number of Records'
                                    }
                                }
                            },
                            onClick: function(event, elements) {
                                if (elements && elements.length > 0) {
                                    const index = elements[0].index;
                                    const selectedDate = dailyLabels[index];
                                    
                                    const url = new URL(window.location);
                                    url.searchParams.set('start_date', selectedDate);
                                    url.searchParams.set('end_date', selectedDate);
                                    
                                    window.open(url.toString(), '_blank');
                                }
                            }
                        }
                    });
                })();
                </script>
                <?php endif; ?>  

                <?php
// ส่วนสำหรับ Tester Performance
$testerStats = array();
$testerDefectTypes = array();
$allTesters = array();

foreach ($results as $row) {
    $testerID = $row['testerID'] ?? 'Unknown';
    
    if (!in_array($testerID, $allTesters)) {
        $allTesters[] = $testerID;
    }
    
    if (!isset($testerStats[$testerID])) {
        $testerStats[$testerID] = ['PASS' => 0, 'FAIL' => 0];
        $testerDefectTypes[$testerID] = array();
    }
    
    if ($row['status_value'] == 'PASS') {
        $testerStats[$testerID]['PASS']++;
    } elseif ($row['status_value'] == 'FAIL') {
        $testerStats[$testerID]['FAIL']++;
        
        if (!empty($row['defect_type_text'])) {
            $defectType = $row['defect_type_text'];
            if (!isset($testerDefectTypes[$testerID][$defectType])) {
                $testerDefectTypes[$testerID][$defectType] = 0;
            }
            $testerDefectTypes[$testerID][$defectType]++;
        }
    }
}
?>

<?php if (count($testerStats) > 0): ?>
    <?php if ($isLoggedIn): ?>
        <div class="logout-section">
            <span>✅ Authenticated Access</span>
            <a href="?logout=1<?php 
                $currentParams = $_GET;
                unset($currentParams['logout']);
                if (!empty($currentParams)) {
                    echo '&' . http_build_query($currentParams);
                }
            ?>" class="logout-btn" onclick="return confirm('Are you sure you want to logout?')">
                Logout
            </a>
        </div>
        
        <h3>Tester Performance Summary</h3>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 15px; margin: 20px 0;">
            <?php foreach ($testerStats as $testerID => $stats): ?>
                <?php 
                $total = $stats['PASS'] + $stats['FAIL'];
                $passRate = $total > 0 ? round(($stats['PASS'] / $total) * 100, 2) : 0;
                
                $borderColor = '#007cba';
                if ($passRate >= 95) {
                    $borderColor = '#28a745';
                } elseif ($passRate >= 90) {
                    $borderColor = '#ffc107';
                } elseif ($passRate < 90) {
                    $borderColor = '#dc3545';
                }
                
                $testerName = getTesterName($testerID);
                $hasDefects = isset($testerDefectTypes[$testerID]) && count($testerDefectTypes[$testerID]) > 0;
                ?>
            <div class="stat-box tester-box-clickable" 
                 style="border-left-color: <?php echo $borderColor; ?>; cursor: pointer; transition: all 0.3s;"
                 onclick="openTesterDetails('<?php echo htmlspecialchars($testerID, ENT_QUOTES); ?>')"
                 onmouseover="this.style.transform='translateY(-2px)'; this.style.boxShadow='0 4px 8px rgba(0,0,0,0.15)';"
                 onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='none';">
                
                <h4 style="color: <?php echo $borderColor; ?>;"><?php echo htmlspecialchars($testerName); ?></h4>
                <div style="font-size: 11px; color: #666; margin-bottom: 5px;">
                      DESC: <?php echo htmlspecialchars(getTesterDescription($testerID)); ?>
                </div>
                
                <div style="display: flex; justify-content: space-between; margin: 5px 0;">
                    <span>Total: <strong><?php echo $total; ?></strong></span>
                    <span>Yield: <strong style="color: <?php echo $passRate >= 95 ? '#28a745' : ($passRate >= 90 ? '#ffc107' : '#dc3545'); ?>;"><?php echo $passRate; ?>%</strong></span>
                </div>
                
                <div style="display: flex; justify-content: space-between; font-size: 14px; margin-bottom: 8px;">
                    <span style="color: #28a745;">PASS: <?php echo $stats['PASS']; ?></span>
                    <span style="color: #dc3545;">FAIL: <?php echo $stats['FAIL']; ?></span>
                </div>
                
                <div style="padding-top: 8px; border-top: 1px solid #ddd; font-size: 11px; color: #666;">
                    <?php 
                    if ($passRate >= 95) {
                        echo '✅ Excellent Performance';
                    } elseif ($passRate >= 90) {
                        echo '⚠️ Good Performance';
                    } else {
                        echo '❌ Needs Attention';
                    }
                    ?>
                </div>
                
                <div style="text-align: center; margin-top: 8px; font-size: 11px; color: #007cba;">
                    Click to view details
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <script>
        function openTesterDetails(testerID) {
            const url = new URL(window.location);
            url.searchParams.set('tester_filter', testerID);
            
            const currentParams = new URLSearchParams(window.location.search);
            if (currentParams.get('serial_pattern')) {
                url.searchParams.set('serial_pattern', currentParams.get('serial_pattern'));
            }
            if (currentParams.get('pn_pattern')) {
                url.searchParams.set('pn_pattern', currentParams.get('pn_pattern'));
            }
            if (currentParams.get('defect_type')) {
                url.searchParams.set('defect_type', currentParams.get('defect_type'));
            }
            if (currentParams.get('start_date')) {
                url.searchParams.set('start_date', currentParams.get('start_date'));
            }
            if (currentParams.get('end_date')) {
                url.searchParams.set('end_date', currentParams.get('end_date'));
            }
            if (currentParams.get('start_time')) {
                url.searchParams.set('start_time', currentParams.get('start_time'));
            }
            if (currentParams.get('end_time')) {
                url.searchParams.set('end_time', currentParams.get('end_time'));
            }
            if (currentParams.get('status_filter')) {
                url.searchParams.set('status_filter', currentParams.get('status_filter'));
            }
            
            window.open(url.toString(), '_blank');
        }
        
        function openDefectTypeDetails(testerID, defectType) {
            const url = new URL(window.location);
            url.searchParams.set('tester_filter', testerID);
            url.searchParams.set('defect_type', defectType);
            url.searchParams.set('status_filter', 'FAIL');
            
            const currentParams = new URLSearchParams(window.location.search);
            if (currentParams.get('start_date')) {
                url.searchParams.set('start_date', currentParams.get('start_date'));
            }
            if (currentParams.get('end_date')) {
                url.searchParams.set('end_date', currentParams.get('end_date'));
            }
            if (currentParams.get('start_time')) {
                url.searchParams.set('start_time', currentParams.get('start_time'));
            }
            if (currentParams.get('end_time')) {
                url.searchParams.set('end_time', currentParams.get('end_time'));
            }
            
            window.open(url.toString(), '_blank');
        }
        </script>

        <?php 
        $validTesters = array_filter($testerStats, function($stats) {
            return ($stats['PASS'] + $stats['FAIL']) > 0;
        });

        if (count($validTesters) > 0) {
            $avgTesterYield = 0;
            foreach ($validTesters as $stats) {
                $total = $stats['PASS'] + $stats['FAIL'];
                $avgTesterYield += ($stats['PASS'] / $total) * 100;
            }
            $avgTesterYield = round($avgTesterYield / count($validTesters), 2);
        ?>
        <div style="background: #e7f3ff; padding: 15px; border-radius: 5px; margin: 10px 0; border-left: 4px solid #007cba;">
            <strong>Average Tester Yield:</strong> 
            <span style="font-size: 20px; color: <?php echo $avgTesterYield >= 95 ? '#28a745' : ($avgTesterYield >= 90 ? '#ffc107' : '#dc3545'); ?>; font-weight: bold;">
                <?php echo $avgTesterYield; ?>%
            </span>
            <span style="margin-left: 15px; color: #666;">
                (<?php echo count($validTesters); ?> testers active)
            </span>
        </div>
        <?php } ?>

        <!-- Defect Type Analysis by Test Station with Bar Charts -->
        <?php // if (!empty($testerDefectTypes) && array_filter($testerDefectTypes)): ?>
        <?php if (!!empty($testerDefectTypes) && array_filter($testerDefectTypes)): ?>
        <h3 style="margin-top: 30px;">Defect Type Analysis by Test Station</h3>
        <div style="background: #fff5f5; padding: 20px; border-radius: 8px; margin: 20px 0; border: 1px solid #ffcccc;">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(600px, 1fr)); gap: 20px;">
            <?php 
            $chartIndex = 0;
            foreach ($testerDefectTypes as $testerID => $defects): 
            ?>
                <?php if (!empty($defects)): ?>
                    <?php 
                    $testerName = getTesterName($testerID);
                    $testerTotal = $testerStats[$testerID]['PASS'] + $testerStats[$testerID]['FAIL'];
                    $testerFailTotal = $testerStats[$testerID]['FAIL'];
                    arsort($defects);
                    $chartIndex++;
                    ?>
                    
                    <div style="background: white; padding: 20px; margin-bottom: 20px; border-radius: 8px; border-left: 4px solid #dc3545;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                            <h4 style="margin: 0; color: #dc3545;">
                                <?php echo htmlspecialchars($testerName); ?>
                            </h4>
                            <span style="font-size: 12px; color: #666;">
                                Total Failures: <strong style="color: #dc3545;"><?php echo $testerFailTotal; ?></strong> 
                                / <?php echo $testerTotal; ?> tests
                            </span>
                        </div>
                        
                        <div style="font-size: 11px; color: #999; margin-bottom: 15px;">
                            Tester ID: <?php echo htmlspecialchars($testerID); ?> | 
                            Defect Types: <?php echo count($defects); ?> unique types | 
                            Click on bars to view details
                        </div>
                        
                      <div class="chart-wrapper" style="height: 400px; position: relative;">
                      <canvas id="defectChart<?php echo $chartIndex; ?>"></canvas>
                      </div>
                    </div>
                    
                    <script>
                    (function() {
                        const ctx = document.getElementById('defectChart<?php echo $chartIndex; ?>').getContext('2d');
                        const defectData = <?php echo json_encode($defects); ?>;
                        const testerID = '<?php echo htmlspecialchars($testerID, ENT_QUOTES); ?>';
                        const testerName = '<?php echo htmlspecialchars($testerName, ENT_QUOTES); ?>';
                        const totalFails = <?php echo $testerFailTotal; ?>;
                        
                        const labels = Object.keys(defectData);
                        const values = Object.values(defectData);
                        const percentages = values.map(v => ((v / totalFails) * 100).toFixed(1));
                        
                        const colors = labels.map((label, index) => {
                            const hue = (index * 30) % 360;
                            return `hsla(${hue}, 70%, 50%, 0.8)`;
                        });
                        
                        const borderColors = labels.map((label, index) => {
                            const hue = (index * 30) % 360;
                            return `hsla(${hue}, 70%, 40%, 1)`;
                        });
                        
                        new Chart(ctx, {
                            type: 'pie',
                            data: {
                                labels: labels,
                                datasets: [{
                                    label: 'Occurrences',
                                    data: values,
                                    backgroundColor: colors,
                                    borderColor: borderColors,
                                    borderWidth: 2
                                }]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                plugins: {
                                    title: {
                                        display: true,
                                        text: testerName + ' - Defect Type Distribution',
                                        font: {
                                            size: 16,
                                            weight: 'bold'
                                        },
                                        color: '#dc3545'
                                    },
                                    legend: {
                                        display: true,
                                        position: 'right',
                                        labels: {
                                            font: {
                                                size: 12
                                            },
                                            generateLabels: function(chart) {
                                                const data = chart.data;
                                                if (data.labels.length && data.datasets.length) {
                                                    return data.labels.map((label, i) => {
                                                        const value = data.datasets[0].data[i];
                                                        const percentage = percentages[i];
                                                        return {
                                                            text: `${label}: ${value} (${percentage}%)`,
                                                            fillStyle: data.datasets[0].backgroundColor[i],
                                                            strokeStyle: data.datasets[0].borderColor[i],
                                                            lineWidth: 2,
                                                            hidden: false,
                                                            index: i
                                                        };
                                                    });
                                                }
                                                return [];
                                            }
                                        }
                                    },
                                    tooltip: {
                                        callbacks: {
                                            title: function(tooltipItems) {
                                                const index = tooltipItems[0].dataIndex;
                                                return 'Defect Type: ' + labels[index];
                                            },
                                            label: function(context) {
                                                const value = context.parsed;
                                                const percentage = percentages[context.dataIndex];
                                                return [
                                                    'Occurrences: ' + value + ' times',
                                                    'Percentage: ' + percentage + '% of all failures',
                                                    'Tester: ' + testerName
                                                ];
                                            },
                                            footer: function(tooltipItems) {
                                                return 'Click to view detailed records';
                                            }
                                        },
                                        backgroundColor: 'rgba(0,0,0,0.8)',
                                        titleColor: '#fff',
                                        bodyColor: '#fff',
                                        footerColor: '#ffc107'
                                    }
                                },
                                onClick: function(event, elements) {
                                    if (elements && elements.length > 0) {
                                        const index = elements[0].index;
                                        const defectType = labels[index];
                                        openDefectTypeDetails(testerID, defectType);
                                    }
                                },
                                onHover: function(event, elements) {
                                    event.native.target.style.cursor = elements.length > 0 ? 'pointer' : 'default';
                                }
                            }
                        });
                    })();
                    </script>
                <?php endif; ?>
            <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

    <?php else: ?>
        <div class="locked-section">
            <div class="locked-icon"></div>
            <h3>Restricted Access</h3>
            <p style="color: #666; margin: 15px 0;">This section requires authentication to view detailed tester performance.</p>
            <button class="unlock-btn" onclick="showLoginModal()">
                Click to Unlock
            </button>
        </div>
    <?php endif; ?>
<?php endif; ?>



                <h2>Search Results (<?php echo $totalCount; ?> records)</h2>
                
                <div style="overflow-x: auto;">
                    <table>
                        <thead>
                            <tr>
                                <th>No.</th>  
                                <th>Serial</th>
                                <th>Part Number</th>
                                <th>Tester ID</th>
                                <th>Software Name</th>
                                <th>Software Version</th>
                                <th>Date Time</th>
                                <th>Status</th>
                                <th>Defect Type</th>
                                <th>TestCycleTime</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $rowNumber = 1;
                            foreach ($results as $row): 
                            ?>
                          <tr>
                          <td><?php echo $rowNumber++; ?></td>
                          <td>
                          <a href="javascript:void(0);" 
                          class="serial-link"
                          onclick="openXMLViewer(<?php echo htmlspecialchars($row['record_input_id']); ?>, '<?php echo htmlspecialchars($row['Serial'], ENT_QUOTES); ?>')">
                         <?php echo htmlspecialchars($row['Serial']); ?>
                        <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                       <path d="M15.5 14h-.79l-.28-.27A6.471 6.471 0 0 0 16 9.5 6.5 6.5 0 1 0 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z"/>
                      </svg>
                      </a>
                      </td>
                          <td><strong style="color: #007cba;"><?php echo htmlspecialchars($row['Material']); ?></strong></td>
                                <td><?php echo htmlspecialchars($row['testerID']); ?></td>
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
    </div>

    <script>
            document.getElementById('searchForm').addEventListener('submit', function(e) {
            const formData = new FormData(this);
            let hasSearchCriteria = false;
            for (let [key, value] of formData.entries()) {
                if (value && key !== 'start_time' && key !== 'end_time') {
                    hasSearchCriteria = true;
                    break;
                }
            }
            if (hasSearchCriteria) {
                document.getElementById('loadingOverlay').classList.add('active');
            }
        });
        
        window.addEventListener('load', function() {
            document.getElementById('loadingOverlay').classList.remove('active');
        });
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
        
        function setYesterday() {
          const today = new Date();
          const yesterday = new Date(today);
          yesterday.setDate(yesterday.getDate() - 1);
    
          document.getElementById('start_date').value = yesterday.toISOString().split('T')[0];
          document.getElementById('end_date').value = today.toISOString().split('T')[0];
          document.getElementById('start_time').value = '08:00';
          document.getElementById('end_time').value = '08:00';
        }
        
        function setThisWeek() {
            const today = new Date();
            const firstDay = new Date(today.setDate(today.getDate() - today.getDay()));
            const lastDay = new Date(today.setDate(today.getDate() - today.getDay() + 6));
            
            document.getElementById('start_date').value = firstDay.toISOString().split('T')[0];
            document.getElementById('end_date').value = lastDay.toISOString().split('T')[0];
            document.getElementById('start_time').value = '08:00';
            document.getElementById('end_time').value = '20:00';
        }
        
        function setThisMonth() {
            const today = new Date();
            const firstDay = new Date(today.getFullYear(), today.getMonth(), 1);
            const lastDay = new Date(today.getFullYear(), today.getMonth() + 1, 0);
            
            document.getElementById('start_date').value = firstDay.toISOString().split('T')[0];
            document.getElementById('end_date').value = lastDay.toISOString().split('T')[0];
            document.getElementById('start_time').value = '08:00';
            document.getElementById('end_time').value = '20:00';
        }
        
        document.addEventListener('keypress', function(e) {
            if (e.key === 'Enter' && e.target.type !== 'button') {
                e.target.form.submit();
            }
        });
      function showLoginModal() {
    document.getElementById('loginModal').classList.add('active');
    setTimeout(function() {
        document.getElementById('password').focus();
    }, 100);
}

function hideLoginModal() {
    document.getElementById('loginModal').classList.remove('active');
}

// ปิด modal เมื่อคลิกข้างนอก
document.getElementById('loginModal').addEventListener('click', function(e) {
    if (e.target === this) {
        hideLoginModal();
    }
});

// แสดง modal อัตโนมัติถ้ามี login error
<?php if (isset($loginError)): ?>
window.addEventListener('load', function() {
    showLoginModal();
});
<?php endif; ?>

// ESC key เพื่อปิด modal
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape' && document.getElementById('loginModal').classList.contains('active')) {
        hideLoginModal();
    }
});

window.openDefectTypeDetails = function(testerID, defectType) {
        const url = new URL(window.location);
        url.searchParams.set('tester_filter', testerID);
        url.searchParams.set('defect_type', defectType);
        url.searchParams.set('status_filter', 'FAIL');
        
        const currentParams = new URLSearchParams(window.location.search);
        if (currentParams.get('start_date')) {
            url.searchParams.set('start_date', currentParams.get('start_date'));
        }
        if (currentParams.get('end_date')) {
            url.searchParams.set('end_date', currentParams.get('end_date'));
        }
        if (currentParams.get('start_time')) {
            url.searchParams.set('start_time', currentParams.get('start_time'));
        }
        if (currentParams.get('end_time')) {
            url.searchParams.set('end_time', currentParams.get('end_time'));
        }
        
        window.open(url.toString(), '_blank');
    };

// Enter key ในฟอร์ม login
document.getElementById('password').addEventListener('keypress', function(e) {
    if (e.key === 'Enter') {
        this.form.submit();
    }
});  


function openXMLViewer(recordId, serial) {
    // สร้าง URL สำหรับเปิดหน้า XML Viewer
    const url = 'view_xml.php?id=' + encodeURIComponent(recordId) + '&serial=' + encodeURIComponent(serial);
    
    // เปิดในหน้าต่างใหม่ขนาดใหญ่
    const width = Math.min(1400, screen.width - 100);
    const height = Math.min(900, screen.height - 100);
    const left = (screen.width - width) / 2;
    const top = (screen.height - height) / 2;
    
    window.open(
        url, 
        'XMLViewer_' + recordId,
        'width=' + width + ',height=' + height + ',left=' + left + ',top=' + top + ',resizable=yes,scrollbars=yes'
    );
}

        
        
    </script>
</body>
</html>