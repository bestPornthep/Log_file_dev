<?php
/** Author : Arthit P 2025; Test Engineering
 * PHP Code สำหรับดึงข้อมูล FARR Log จาก MSSQL Database
 * พร้อม Search Box และ Date Range Filter
 */

session_start();

// MSSQL Configuration
$serverName = "SQL205\PSQL205";
$connectionInfo = array(
    "Database" => "KETL_Tester",
    "UID" => "TesterFullAccess",
    "PWD" => "Tester2Full!",
    "CharacterSet" => "UTF-8",
    "ReturnDatesAsStrings" => true
);

// รับค่าจาก Form
$serialPattern = isset($_GET['serial_pattern']) ? $_GET['serial_pattern'] : '';
$modelPattern = isset($_GET['model_pattern']) ? $_GET['model_pattern'] : '';
$machineFilter = isset($_GET['machine_filter']) ? $_GET['machine_filter'] : '';
$familyFilter = isset($_GET['family_filter']) ? $_GET['family_filter'] : '';
$slotFilter = isset($_GET['slot_filter']) ? $_GET['slot_filter'] : '';
$startDate = isset($_GET['start_date']) ? $_GET['start_date'] : '';
$endDate = isset($_GET['end_date']) ? $_GET['end_date'] : '';
$startTime = isset($_GET['start_time']) ? $_GET['start_time'] : '08:00';
$endTime = isset($_GET['end_time']) ? $_GET['end_time'] : '20:00';
$showResults = !empty($serialPattern) || !empty($modelPattern) || !empty($machineFilter) || !empty($familyFilter) || !empty($slotFilter) || !empty($startDate) || !empty($endDate);

// ฟังก์ชันสำหรับ parse FARR log content
function parseFARRLog($logContent) {
    $data = array();
    
    // Extract PCA Serial Number
    if (preg_match('/Device parameter (?:stored|restored) \(PCA Serial Number = (0x[0-9A-Fa-f]+)\)/', $logContent, $matches)) {
        $data['serial_hex'] = $matches[1];
        $data['serial'] = hexToAscii($matches[1]);
    }
    
    // Extract PCA Part Number
    if (preg_match('/Device parameter (?:stored|restored) \(PCA Part Number = (0x[0-9A-Fa-f]+)\)/', $logContent, $matches)) {
        $data['model_hex'] = $matches[1];
        $data['model'] = hexToAscii($matches[1]);
    }
    
    // Extract Device Firmware
    if (preg_match('/Opening DFU file .*[\\\\\/]([^\\\\\/]+\.dfu)/i', $logContent, $matches)) {
        $data['device_firmware'] = $matches[1];
    } else {
        $data['device_firmware'] = 'N/A';
    }
    
    // Extract GUI Image file
    if (preg_match('/GUI opening image file .*[\\\\\/]([^\\\\\/]+\.bin)/i', $logContent, $matches)) {
        $data['gui_image'] = $matches[1];
    } else {
        $data['gui_image'] = 'N/A';
    }
    
    // Extract all test parameters
    preg_match_all('/Device parameter (?:stored|restored) \(([^=]+) = ([^)]+)\)/', $logContent, $allMatches, PREG_SET_ORDER);
    $data['parameters'] = array();
    foreach ($allMatches as $match) {
        $paramName = trim($match[1]);
        $paramValue = trim($match[2]);
        $data['parameters'][$paramName] = $paramValue;
    }
    
    // Check for errors or warnings
    $data['has_errors'] = (stripos($logContent, 'fail') !== false);
    $data['has_warnings'] = (stripos($logContent, 'warning') !== false);
    
    // Count lines
    $data['line_count'] = substr_count($logContent, "\n") + 1;
    
    return $data;
}

function hexToAscii($hexString) {
    // Remove 0x prefix
    $hexString = str_replace('0x', '', $hexString);
    
    // Convert hex to ASCII
    $ascii = '';
    for ($i = 0; $i < strlen($hexString); $i += 2) {
        $char = chr(hexdec(substr($hexString, $i, 2)));
        // Remove null terminators
        if ($char !== "\0") {
            $ascii .= $char;
        }
    }
    return $ascii;
}

// ฟังก์ชันสำหรับสร้าง SQL query
function buildQuery($serialPattern, $modelPattern, $machineFilter, $familyFilter, $slotFilter, $startDate, $endDate, $startTime, $endTime) {
    $sql = "SELECT TOP (1000)
        id,
        Serial,
        Model,
        Station,
        Location,
        xml,
        dtime_stamp
    FROM DB_Spring_Testshill
    WHERE xml IS NOT NULL 
    AND xml LIKE '%Device parameter%'
    AND xml LIKE '%PCA Serial Number%'";
    
    $conditions = array();
    
    if (!empty($serialPattern)) {
        $serialPattern_escaped = str_replace("'", "''", $serialPattern);
        $conditions[] = "Serial LIKE '%" . $serialPattern_escaped . "%'";
    }
    
    if (!empty($modelPattern)) {
        $modelPattern_escaped = str_replace("'", "''", $modelPattern);
        $conditions[] = "Model LIKE '%" . $modelPattern_escaped . "%'";
    }
    
    if (!empty($machineFilter)) {
        $machineFilter_escaped = str_replace("'", "''", $machineFilter);
        $conditions[] = "Station LIKE '%" . $machineFilter_escaped . "%'";
    }
    
    if (!empty($familyFilter)) {
        $familyFilter_escaped = str_replace("'", "''", $familyFilter);
        $conditions[] = "CAST(xml AS NVARCHAR(MAX)) LIKE '%/" . $familyFilter_escaped . "/%'";
    }
    
    if (!empty($slotFilter)) {
        $slotFilter_escaped = str_replace("'", "''", $slotFilter);
        $conditions[] = "CAST(xml AS NVARCHAR(MAX)) LIKE '%/" . $slotFilter_escaped . "/%'";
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
    
    if (!empty($conditions)) {
        $sql .= " AND " . implode(" AND ", $conditions);
    }
    
    $sql .= " ORDER BY dtime_stamp DESC";
    return $sql;
}

function outputCsv($results, $filename = 'farr_log_report.csv') {
    if (empty($results)) return;
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $filename);
    
    $output = fopen('php://output', 'w');
    fputs($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
    
    fputcsv($output, ['No.', 'Serial', 'Model', 'Machine', 'Slot', 'Date Time', 'Device Firmware', 'GUI Image', 'Parameters Count', 'Has Errors', 'Has Warnings']);
    
    $rowNumber = 1;
    foreach ($results as $row) {
        $parsedData = parseFARRLog($row['xml']);
        fputcsv($output, [
            $rowNumber++,
            $row['Serial'] ?? '',
            $row['Model'] ?? '',
            $row['Station'] ?? '',
            $row['Location'] ?? '',
            $row['dtime_stamp'] ?? '',
            $parsedData['device_firmware'] ?? 'N/A',
            $parsedData['gui_image'] ?? 'N/A',
            count($parsedData['parameters'] ?? []),
            ($parsedData['has_errors'] ?? false) ? 'Yes' : 'No',
            ($parsedData['has_warnings'] ?? false) ? 'Yes' : 'No'
        ]);
    }
    
    fclose($output);
    exit;
}

$results = array();

// Handle CSV Export
if (isset($_GET['export']) && $_GET['export'] == 'csv' && $showResults) {
    $conn = sqlsrv_connect($serverName, $connectionInfo);
    if ($conn === false) {
        die("Connection failed: " . print_r(sqlsrv_errors(), true));
    }
    
    $sql = buildQuery($serialPattern, $modelPattern, $machineFilter, $familyFilter, $slotFilter, $startDate, $endDate, $startTime, $endTime);
    $stmt = sqlsrv_query($conn, $sql);
    
    if ($stmt !== false) {
        $exportResults = array();
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $exportResults[] = $row;
        }
        sqlsrv_free_stmt($stmt);
        sqlsrv_close($conn);
        outputCsv($exportResults, 'farr_log_' . date('Y-m-d_H-i-s') . '.csv');
    }
}

// Execute Search
if ($showResults) {
    $conn = sqlsrv_connect($serverName, $connectionInfo);
    
    if ($conn === false) {
        die("Connection failed: " . print_r(sqlsrv_errors(), true));
    }
    
    try {
        $sql = buildQuery($serialPattern, $modelPattern, $machineFilter, $familyFilter, $slotFilter, $startDate, $endDate, $startTime, $endTime);
        $stmt = sqlsrv_query($conn, $sql);
        
        if ($stmt === false) {
            die("Query failed: " . print_r(sqlsrv_errors(), true));
        }
        
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $row['parsed_data'] = parseFARRLog($row['xml']);
            $results[] = $row;
        }
        
        sqlsrv_free_stmt($stmt);
        
    } catch (Exception $e) {
        echo "Error: " . $e->getMessage();
    }
    
    sqlsrv_close($conn);
}

// Calculate Statistics
$totalRecords = count($results);
$machineStats = array();
$modelStats = array();
$errorCount = 0;
$warningCount = 0;

foreach ($results as $row) {
    $machine = $row['Station'] ?? 'Unknown';
    $model = $row['Model'] ?? 'Unknown';
    
    $machineStats[$machine] = ($machineStats[$machine] ?? 0) + 1;
    $modelStats[$model] = ($modelStats[$model] ?? 0) + 1;
    
    if ($row['parsed_data']['has_errors'] ?? false) $errorCount++;
    if ($row['parsed_data']['has_warnings'] ?? false) $warningCount++;
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FARR Log Viewer</title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/3.9.1/chart.min.js"></script>
    <style>
        body { 
            font-family: Arial, sans-serif; 
            margin: 20px; 
            background-color: #f5f5f5;
        }
        
        .loading-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.75);
            z-index: 9999;
            justify-content: center;
            align-items: center;
            backdrop-filter: blur(3px);
        }
        
        .loading-overlay.active { display: flex; }
        
        .loading-content {
            background: white;
            padding: 40px 50px;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.4);
            text-align: center;
            max-width: 450px;
            width: 90%;
            animation: slideIn 0.3s ease-out;
        }
        
        @keyframes slideIn {
            from { opacity: 0; transform: translateY(-30px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .loading-spinner {
            width: 70px;
            height: 70px;
            margin: 0 auto 25px;
            border: 6px solid #f3f3f3;
            border-top: 6px solid #007cba;
            border-right: 6px solid #00a8e8;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .loading-text {
            font-size: 20px;
            color: #333;
            margin-bottom: 15px;
            font-weight: bold;
        }
        
        .container {
            max-width: 1400px;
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
            color: gray;
            font-weight: bold;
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
        
        .form-group input, .form-group select {
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }
        
        .form-group input[type="text"] {
            width: 200px;
        }
        
        .form-group input[type="date"] {
            width: 150px;
        }
        
        .form-group input[type="time"] {
            width: 100px;
        }
        
        .form-group select {
            width: 180px;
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
        
        .log-link {
            color: #007cba;
            text-decoration: none;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .log-link:hover {
            color: #005a8b;
            text-decoration: underline;
        }
        
        .badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 3px;
            font-size: 11px;
            font-weight: bold;
            margin-left: 5px;
        }
        
        .badge-error {
            background: #dc3545;
            color: white;
        }
        
        .badge-warning {
            background: #ffc107;
            color: #333;
        }
        
        .badge-success {
            background: #28a745;
            color: white;
        }
        
        .search-info {
            background: #e9ecef;
            padding: 10px;
            border-radius: 5px;
            margin: 10px 0;
            font-size: 14px;
        }
        
        .no-results {
            text-align: center;
            color: #666;
            font-style: italic;
            padding: 40px;
        }
        
        .export-buttons {
            margin: 20px 0;
            text-align: right;
        }
        
        .firmware-badge {
            background: #6c757d;
            color: white;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: bold;
            display: inline-block;
        }
        
        .gui-badge {
            background: #17a2b8;
            color: white;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: bold;
            display: inline-block;
        }
    </style>
</head>
<body>
    <div id="loadingOverlay" class="loading-overlay">
        <div class="loading-content">
            <div class="loading-spinner"></div>
            <div class="loading-text">กำลังค้นหาข้อมูล FARR Log...</div>
        </div>
    </div>

    <div class="container">
        <div class="header-container">
            <h1>KETL TEST ENGINEERING : FARR LOG VIEWER</h1>
            <div class="logo-container">
                <img src="../../esd/images/kimball_logo.jpg" alt="Kimball Electronics(Thailand)">
                <div class="logo-text">KETL TEST ENGINEERING</div>
            </div>
        </div>
        
        <div class="form-container">
            <h3>Search Parameters - 1000 data MAX</h3>
            <form method="GET" action="" id="searchForm">
                <div class="form-row">
                    <div class="form-group">
                        <label for="serial_pattern">Serial Pattern:</label>
                        <input type="text" id="serial_pattern" name="serial_pattern" 
                               value="<?php echo htmlspecialchars($serialPattern); ?>" 
                               placeholder="e.g. XC8000001CE4F">
                    </div>
                    
                    <div class="form-group">
                        <label for="model_pattern">Model Pattern:</label>
                        <input type="text" id="model_pattern" name="model_pattern" 
                               value="<?php echo htmlspecialchars($modelPattern); ?>" 
                               placeholder="e.g. 200631C">
                    </div>
                    
                    <div class="form-group">
                        <label for="machine_filter">Machine:</label>
                        <select id="machine_filter" name="machine_filter">
                            <option value="">ALL</option>
                            <option value="025DS1FARR01" <?php echo $machineFilter == '025DS1FARR01' ? 'selected' : ''; ?>>025DS1FARR01</option>
                            <option value="025DS1FARR02" <?php echo $machineFilter == '025DS1FARR02' ? 'selected' : ''; ?>>025DS1FARR02</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="family_filter">Family:</label>
                        <select id="family_filter" name="family_filter">
                            <option value="">ALL</option>
                            <option value="dreamstation" <?php echo $familyFilter == 'dreamstation' ? 'selected' : ''; ?>>dreamstation</option>
                            <option value="dreamstation_autosv" <?php echo $familyFilter == 'dreamstation_autosv' ? 'selected' : ''; ?>>dreamstation_autosv</option>
                            <option value="dreamstation_st_avaps" <?php echo $familyFilter == 'dreamstation_st_avaps' ? 'selected' : ''; ?>>dreamstation_st_avaps</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="slot_filter">Slot:</label>
                        <input type="text" id="slot_filter" name="slot_filter" 
                               value="<?php echo htmlspecialchars($slotFilter); ?>" 
                               placeholder="e.g. 1, 2, 3">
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
                </div>
                
                <div class="form-row">
                    <button type="button" class="btn btn-secondary" onclick="clearForm()">Clear</button>
                    <button type="button" class="btn btn-secondary" onclick="setToday()">Today</button>
                    <button type="button" class="btn btn-secondary" onclick="setThisWeek()">This Week</button>
                    <button type="submit" class="btn">Search</button>
                    <a href="http://nts3103/philips/" class="btn btn-secondary" style="background: orange;">Home</a>
                </div>
            </form>
        </div>

        <?php if ($showResults): ?>
            <div class="search-info">
                <strong>Search Criteria:</strong>
                <?php if ($serialPattern): ?>
                    Serial: <code><?php echo htmlspecialchars($serialPattern); ?></code>
                <?php endif; ?>
                <?php if ($modelPattern): ?>
                    Model: <code><?php echo htmlspecialchars($modelPattern); ?></code>
                <?php endif; ?>
                <?php if ($machineFilter): ?>
                    Machine: <code><?php echo htmlspecialchars($machineFilter); ?></code>
                <?php endif; ?>
                <?php if ($familyFilter): ?>
                    Family: <code><?php echo htmlspecialchars($familyFilter); ?></code>
                <?php endif; ?>
                <?php if ($slotFilter): ?>
                    Slot: <code><?php echo htmlspecialchars($slotFilter); ?></code>
                <?php endif; ?>
                <?php if ($startDate): ?>
                    From: <code><?php echo htmlspecialchars($startDate . ' ' . $startTime); ?></code>
                <?php endif; ?>
                <?php if ($endDate): ?>
                    To: <code><?php echo htmlspecialchars($endDate . ' ' . $endTime); ?></code>
                <?php endif; ?>
            </div>
            
            <?php if (!empty($results)): ?>
                <div class="export-buttons">
                    <a href="?export=csv&serial_pattern=<?php echo urlencode($serialPattern); ?>&model_pattern=<?php echo urlencode($modelPattern); ?>&machine_filter=<?php echo urlencode($machineFilter); ?>&family_filter=<?php echo urlencode($familyFilter); ?>&slot_filter=<?php echo urlencode($slotFilter); ?>&start_date=<?php echo urlencode($startDate); ?>&end_date=<?php echo urlencode($endDate); ?>&start_time=<?php echo urlencode($startTime); ?>&end_time=<?php echo urlencode($endTime); ?>" 
                       class="btn btn-success">Export CSV</a>
                </div>

                <div class="stats-container">
                    <div class="stat-box">
                        <h4>Total Records</h4>
                        <div class="stat-number"><?php echo $totalRecords; ?></div>
                    </div>
                    
                    <div class="stat-box" style="border-left-color: #28a745;">
                        <h4>Machines</h4>
                        <div class="stat-number" style="color: #28a745;"><?php echo count($machineStats); ?></div>
                    </div>
                    
                    <div class="stat-box" style="border-left-color: #3498db;">
                        <h4>Models</h4>
                        <div class="stat-number" style="color: #3498db;"><?php echo count($modelStats); ?></div>
                    </div>
                    
                    <?php if ($errorCount > 0): ?>
                    <div class="stat-box" style="border-left-color: #dc3545;">
                        <h4>With Errors</h4>
                        <div class="stat-number" style="color: #dc3545;"><?php echo $errorCount; ?></div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if ($warningCount > 0): ?>
                    <div class="stat-box" style="border-left-color: #ffc107;">
                        <h4>With Warnings</h4>
                        <div class="stat-number" style="color: #ffc107;"><?php echo $warningCount; ?></div>
                    </div>
                    <?php endif; ?>
                </div>

                <?php if (count($machineStats) > 0): ?>
                <h3>Machine Distribution</h3>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin: 20px 0;">
                    <?php foreach ($machineStats as $machine => $count): ?>
                    <div class="stat-box" style="border-left-color: #28a745;">
                        <h4 style="color: #28a745;"><?php echo htmlspecialchars($machine); ?></h4>
                        <div style="font-size: 20px; font-weight: bold;"><?php echo $count; ?> records</div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <h2>Search Results (<?php echo $totalRecords; ?> records)</h2>
                
                <div style="overflow-x: auto;">
                    <table>
                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>Date Time</th>
                                <th>PCA Serial Number</th>
                                <th>PCA Model</th>
                                <th>Machine</th>
                                <th>Slot</th>
                                <th>Device Firmware</th>
                                <th>GUI Image</th>
                                <th>Parameters</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $rowNumber = 1;
                            foreach ($results as $row): 
                                $parsedData = $row['parsed_data'];
                            ?>
                            <tr>
                                <td><?php echo $rowNumber++; ?></td>
                                <td><?php echo htmlspecialchars($row['dtime_stamp']); ?></td>
                                <td><strong><?php echo htmlspecialchars($row['Serial']); ?></strong></td>
                                <td><strong style="color: #007cba;"><?php echo htmlspecialchars($row['Model']); ?></strong></td>
                                <td><?php echo htmlspecialchars($row['Station']); ?></td>
                                <td><?php echo htmlspecialchars($row['Location']); ?></td>
                                <td>
                                    <?php if ($parsedData['device_firmware'] != 'N/A'): ?>
                                        <span class="firmware-badge" title="<?php echo htmlspecialchars($parsedData['device_firmware']); ?>">
                                            <?php echo htmlspecialchars($parsedData['device_firmware']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="color: #999;">N/A</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($parsedData['gui_image'] != 'N/A'): ?>
                                        <span class="gui-badge" title="<?php echo htmlspecialchars($parsedData['gui_image']); ?>">
                                            <?php echo htmlspecialchars($parsedData['gui_image']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="color: #999;">N/A</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo count($parsedData['parameters']); ?> params</td>
                                <td>
                                    <?php if ($parsedData['has_errors']): ?>
                                        <span class="badge badge-error">WITH ERROR</span>
                                    <?php endif; ?>
                                    <?php if ($parsedData['has_warnings']): ?>
                                        <span class="badge badge-warning">WARNING</span>
                                    <?php endif; ?>
                                    <?php if (!$parsedData['has_errors'] && !$parsedData['has_warnings']): ?>
                                        <span class="badge badge-success">OK</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="#" class="log-link" 
                                       onclick="viewLogDetail(<?php echo htmlspecialchars(json_encode($row)); ?>); return false;">
                                        View Detail
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php else: ?>
                <div class="no-results">
                    <h3>No Results Found</h3>
                    <p>ไม่พบข้อมูล FARR Log ที่ตรงกับเงื่อนไขการค้นหา กรุณาลองปรับเงื่อนไขใหม่</p>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- Modal for Log Detail -->
    <div id="logModal" style="display: none; position: fixed; z-index: 10000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.7); overflow: auto;">
        <div style="background-color: white; margin: 50px auto; padding: 0; border-radius: 8px; width: 90%; max-width: 1200px; box-shadow: 0 4px 20px rgba(0,0,0,0.3);">
            <div style="background: #2c3e50; color: white; padding: 20px; border-radius: 8px 8px 0 0; display: flex; justify-content: space-between; align-items: center;">
                <h2 style="margin: 0;">FARR Log Detail</h2>
                <button onclick="closeLogModal()" style="background: #e74c3c; color: white; border: none; padding: 8px 15px; border-radius: 4px; cursor: pointer; font-size: 16px; font-weight: bold;">✕ Close</button>
            </div>
            
            <div style="padding: 20px;">
                <!-- Log Info Section -->
                <div style="background: #f8f9fa; padding: 15px; border-radius: 5px; margin-bottom: 20px;">
                    <h3 style="margin-top: 0; color: #333;">Record Information</h3>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 15px;">
                        <div>
                            <strong>Date Time:</strong>
                            <div id="modalDateTime" style="color: #007cba; font-weight: bold;"></div>
                        </div>
                        <div>
                            <strong>Serial Number:</strong>
                            <div id="modalSerial" style="color: #e74c3c; font-weight: bold;"></div>
                        </div>
                        <div>
                            <strong>Model:</strong>
                            <div id="modalModel" style="color: #007cba; font-weight: bold;"></div>
                        </div>
                        <div>
                            <strong>Machine:</strong>
                            <div id="modalMachine" style="color: #28a745; font-weight: bold;"></div>
                        </div>
                        <div>
                            <strong>Device Firmware:</strong>
                            <div id="modalFirmware" style="color: #6c757d; font-weight: bold;"></div>
                        </div>
                        <div>
                            <strong>GUI Image:</strong>
                            <div id="modalGuiImage" style="color: #17a2b8; font-weight: bold;"></div>
                        </div>
                    </div>
                </div>

                <!-- Parameters Section -->
                <div style="background: #fff; padding: 15px; border: 1px solid #ddd; border-radius: 5px; margin-bottom: 20px;">
                    <h3 style="margin-top: 0; color: #333;">Device Parameters</h3>
                    <div id="modalParameters" style="max-height: 300px; overflow-y: auto;">
                        <!-- Parameters will be inserted here -->
                    </div>
                </div>

                <!-- Raw Log Section -->
                <div style="background: #fff; padding: 15px; border: 1px solid #ddd; border-radius: 5px;">
                    <h3 style="margin-top: 0; color: #333;">Raw Log Content</h3>
                    <pre id="modalRawLog" style="background: #f8f9fa; padding: 15px; border-radius: 5px; overflow-x: auto; font-family: 'Courier New', monospace; font-size: 12px; line-height: 1.4; max-height: 400px; overflow-y: auto;"></pre>
                </div>
            </div>
        </div>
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
            document.getElementById('model_pattern').value = '';
            document.getElementById('machine_filter').value = '';
            document.getElementById('family_filter').value = '';
            document.getElementById('slot_filter').value = '';
            document.getElementById('start_date').value = '';
            document.getElementById('end_date').value = '';
            document.getElementById('start_time').value = '08:00';
            document.getElementById('end_time').value = '20:00';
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
            const firstDay = new Date(today.setDate(today.getDate() - today.getDay()));
            const lastDay = new Date(today.setDate(today.getDate() - today.getDay() + 6));
            
            document.getElementById('start_date').value = firstDay.toISOString().split('T')[0];
            document.getElementById('end_date').value = lastDay.toISOString().split('T')[0];
            document.getElementById('start_time').value = '08:00';
            document.getElementById('end_time').value = '20:00';
        }

        function viewLogDetail(rowData) {
            // Set basic info
            document.getElementById('modalDateTime').textContent = rowData.dtime_stamp || 'N/A';
            document.getElementById('modalSerial').textContent = rowData.Serial || 'N/A';
            document.getElementById('modalModel').textContent = rowData.Model || 'N/A';
            document.getElementById('modalMachine').textContent = rowData.Station || 'N/A';
            
            // Set firmware and GUI info
            const parsedData = rowData.parsed_data;
            document.getElementById('modalFirmware').textContent = parsedData.device_firmware || 'N/A';
            document.getElementById('modalGuiImage').textContent = parsedData.gui_image || 'N/A';
            
            // Set parameters
            let parametersHtml = '<table style="width: 100%; border-collapse: collapse;">';
            parametersHtml += '<thead><tr style="background: #f0f0f0;"><th style="padding: 8px; text-align: left; border: 1px solid #ddd;">Parameter Name</th><th style="padding: 8px; text-align: left; border: 1px solid #ddd;">Value</th></tr></thead>';
            parametersHtml += '<tbody>';
            
            if (parsedData && parsedData.parameters) {
                for (let param in parsedData.parameters) {
                    parametersHtml += '<tr>';
                    parametersHtml += '<td style="padding: 8px; border: 1px solid #ddd; font-weight: bold;">' + escapeHtml(param) + '</td>';
                    parametersHtml += '<td style="padding: 8px; border: 1px solid #ddd;">' + escapeHtml(parsedData.parameters[param]) + '</td>';
                    parametersHtml += '</tr>';
                }
            }
            
            parametersHtml += '</tbody></table>';
            document.getElementById('modalParameters').innerHTML = parametersHtml;
            
            // Set raw log
            document.getElementById('modalRawLog').textContent = rowData.xml || 'No log content available';
            
            // Show modal
            document.getElementById('logModal').style.display = 'block';
        }

        function closeLogModal() {
            document.getElementById('logModal').style.display = 'none';
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('logModal');
            if (event.target == modal) {
                closeLogModal();
            }
        }

        // Close modal with ESC key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeLogModal();
            }
        });

        // Enter key for search
        document.addEventListener('keypress', function(e) {
            if (e.key === 'Enter' && e.target.type !== 'button' && e.target.tagName !== 'BUTTON') {
                e.target.form.submit();
            }
        });
    </script>
</body>
</html>