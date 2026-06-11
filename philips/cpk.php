<?php
// Handle CSV Export - ต้องอยู่บนสุดก่อน HTML ทั้งหมด
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['export_csv'])) {
    $csvData = json_decode($_POST['csv_data'], true);
    
    if ($csvData && !empty($csvData)) {
        // Set headers for CSV download
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="cpk_analysis_' . date('Y-m-d_His') . '.csv"');
        
        // Open output stream
        $output = fopen('php://output', 'w');
        
        // Add BOM for Excel UTF-8 compatibility
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        // Write header row
        fputcsv($output, array('Sample #', 'DateTime', 'Serial Number', 'Station', 'Model', 'Test Name', 'Step Number', 'Value', 'Unit', 'LSL', 'USL', 'Test Type'));
        
        // Write data rows
        foreach ($csvData as $row) {
            fputcsv($output, $row);
        }
        
        fclose($output);
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cpk Analysis Dashboard</title>
    <script src="https://cdn.plot.ly/plotly-latest.min.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px;
            min-height: 100vh;
        }
        .container {
            max-width: 1400px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 8px 32px rgba(0,0,0,0.2);
        }
        h1 {
            color: #333;
            margin-bottom: 10px;
            text-align: center;
            font-size: 32px;
        }
        .subtitle {
            text-align: center;
            color: #666;
            margin-bottom: 30px;
            font-size: 14px;
        }
        .filter-section {
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            padding: 25px;
            border-radius: 8px;
            margin-bottom: 30px;
            border: 1px solid #e0e0e0;
        }
        .filter-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
            margin-bottom: 15px;
        }
        .filter-group {
            display: flex;
            flex-direction: column;
        }
        label {
            font-weight: 600;
            margin-bottom: 8px;
            color: #444;
            font-size: 13px;
        }
        input[type="text"],
        input[type="datetime-local"],
        select {
            padding: 10px 14px;
            border: 2px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
            transition: all 0.3s;
        }
        input[type="text"]:focus,
        input[type="datetime-local"]:focus,
        select:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        button {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 12px 40px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 16px;
            font-weight: 600;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        button:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(102, 126, 234, 0.4);
        }
        .results-section {
            margin-top: 30px;
        }
        .results-section h2 {
            color: #333;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 3px solid #667eea;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-bottom: 30px;
        }
        .stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px;
            border-radius: 8px;
            text-align: center;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            transition: transform 0.2s;
        }
        .stat-card:hover {
            transform: translateY(-4px);
        }
        .stat-label {
            font-size: 12px;
            color: rgba(255,255,255,0.9);
            margin-bottom: 8px;
            font-weight: 600;
        }
        .stat-value {
            font-size: 24px;
            font-weight: bold;
            color: white;
        }
        .cpk-highlight {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
        }
        .normality-card {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        }
        .chart-container {
            margin-top: 25px;
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            border: 1px solid #e0e0e0;
        }
        .error {
            background: #ffebee;
            color: #c62828;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            border-left: 4px solid #c62828;
        }
        .warning {
            background: #fff3e0;
            color: #e65100;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            border-left: 4px solid #e65100;
        }
        .info {
            background: #e3f2fd;
            color: #1565c0;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            border-left: 4px solid #1565c0;
        }
        .success {
            background: #e8f5e9;
            color: #2e7d32;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            border-left: 4px solid #2e7d32;
        }
        .hint-text {
            font-size: 11px;
            color: #666;
            margin-top: 4px;
            font-style: italic;
        }
        .station-list {
            background: #f5f5f5;
            padding: 15px;
            border-radius: 6px;
            margin-top: 10px;
            max-height: 200px;
            overflow-y: auto;
        }
        .station-item {
            padding: 8px;
            margin: 5px 0;
            background: white;
            border-radius: 4px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-left: 3px solid #667eea;
        }
        .station-id {
            font-weight: 600;
            color: #333;
        }
        .station-count {
            background: #667eea;
            color: white;
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }
        .btn-home {
            display: inline-block;
            padding: 12px 40px;
            background: #6c757d;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            font-size: 16px;
            font-weight: 600;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .btn-home:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(108, 117, 125, 0.4);
            background: #5a6268;
        }
        .btn-clear {
            background: #dc3545;
        }
        .btn-clear:hover {
            background: #c82333;
            box-shadow: 0 6px 20px rgba(220, 53, 69, 0.4);
        }
        .button-group {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 10px;
        }
        .error-input {
            border-color: #dc3545 !important;
            background-color: #fff5f5;
        }
        .error-message {
            color: #dc3545;
            font-size: 11px;
            margin-top: 4px;
            display: none;
        } 
        .btn-export {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
        }
        .btn-export:hover {
            box-shadow: 0 6px 20px rgba(17, 153, 142, 0.4);
        }
        .export-section {
            margin-top: 20px;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 8px;
            border: 2px dashed #11998e;
        }
    </style>
    <script>
        // Validation and clear functions
        function validateInputs() {
            const testName = document.getElementsByName('test_name')[0];
            const stepNumber = document.getElementsByName('step_number')[0];
            const errorMsg = document.getElementById('validation-error');
            
            // Check if both fields have values
            if (testName.value.trim() && stepNumber.value.trim()) {
                testName.classList.add('error-input');
                stepNumber.classList.add('error-input');
                errorMsg.style.display = 'block';
                return false;
            }
            
            // Check if step number contains only digits
            if (stepNumber.value.trim() && !/^\d+$/.test(stepNumber.value.trim())) {
                stepNumber.classList.add('error-input');
                document.getElementById('step-number-error').style.display = 'block';
                return false;
            }
            
            return true;
        }
        
        function clearValidationErrors() {
            const testName = document.getElementsByName('test_name')[0];
            const stepNumber = document.getElementsByName('step_number')[0];
            
            testName.classList.remove('error-input');
            stepNumber.classList.remove('error-input');
            document.getElementById('validation-error').style.display = 'none';
            document.getElementById('step-number-error').style.display = 'none';
        }
        
        function handleInput() {
            clearValidationErrors();
        }
        
        function clearForm() {
            document.querySelector('form').reset();
            clearValidationErrors();
        }
        
        function handleSubmit(event) {
            clearValidationErrors();
            if (!validateInputs()) {
                event.preventDefault();
                return false;
            }
            return true;
        }
    </script>
</head>
<body>
    <div class="container">
        <h1>Cpk Analysis Dashboard for Philips testers  : KETL Test Engineering</h1>
        <div class="subtitle">Process Capability Analysis Tool - Single Parameter Analysis</div>
        
        <form method="POST" class="filter-section" onsubmit="return handleSubmit(event)">
            <div class="filter-row">
                <div class="filter-group">
                    <label>Start Date & Time:</label>
                    <input type="datetime-local" name="start_date" required 
                           value="<?php echo $_POST['start_date'] ?? ''; ?>">
                </div>
                <div class="filter-group">
                    <label>End Date & Time:</label>
                    <input type="datetime-local" name="end_date" required 
                           value="<?php echo $_POST['end_date'] ?? ''; ?>">
                </div>
            </div>
            
            <div class="filter-row">
                <div class="filter-group">
                    <label>Test Name (N tag): (เลือกใส่ชื่อ Test Name ที่ช่องนี้หรือ Step Number ช่องใดช่องหนึ่ง)</label>
                    <input type="text" name="test_name" placeholder="e.g., Pressure STD Test" 
                           value="<?php echo $_POST['test_name'] ?? ''; ?>"
                           oninput="handleInput()">
                    <span class="hint-text">Searches for partial matches</span>
                </div>
                <div class="filter-group">
                    <label>Step Number (S tag): (ใส่ได้เฉพาะตัวเลขเท่านั้น)</label>
                    <input type="text" name="step_number" placeholder="e.g., 280" 
                           value="<?php echo $_POST['step_number'] ?? ''; ?>"
                           pattern="\d*"
                           oninput="handleInput()">
                    <span class="error-message" id="step-number-error">กรุณาใส่เฉพาะตัวเลขเท่านั้น</span>
                </div>
            </div>
            
            <div class="error-message" id="validation-error" style="margin-bottom: 10px; display: none; font-size: 13px; padding: 10px; background: #ffebee; border-radius: 4px; border-left: 4px solid #dc3545;">
                ⚠️ กรุณาเลือกกรอกข้อมูลเพียงช่องใดช่องหนึ่งระหว่าง Test Name หรือ Step Number เท่านั้น
            </div>
            
            <div class="filter-row">
                <div class="filter-group">
                    <label>Station ID:</label>
                    <input type="text" name="station_id" placeholder="e.g., 3100709" 
                           value="<?php echo $_POST['station_id'] ?? ''; ?>">
                    <span class="hint-text">Searches for partial matches (LIKE %keyword%)</span>
                </div>
                <div class="filter-group">
                    <label>Model:</label>
                    <input type="text" name="model" placeholder="e.g., CAX521" 
                           value="<?php echo $_POST['model'] ?? ''; ?>">
                    <span class="hint-text">Searches for partial matches (LIKE %keyword%)</span>
                </div>
            </div>
            
            <div class="button-group">
                <button type="submit" name="analyze">Analyze Cpk</button>
                <button type="button" class="btn-clear" onclick="clearForm()">Clear</button>
                <a href="http://nts3103/philips/" class="btn-home">Home</a>
            </div>
        </form>

        <?php
        // PHP implementation of erf function
        function php_erf($x) {
            $sign = ($x >= 0) ? 1 : -1;
            $x = abs($x);
            
            $a1 =  0.254829592;
            $a2 = -0.284496736;
            $a3 =  1.421413741;
            $a4 = -1.453152027;
            $a5 =  1.061405429;
            $p  =  0.3275911;
            
            $t = 1.0 / (1.0 + $p * $x);
            $y = 1.0 - ((((($a5 * $t + $a4) * $t) + $a3) * $t + $a2) * $t + $a1) * $t * exp(-$x * $x);
            
            return $sign * $y;
        }
        
        // Standard normal CDF
        function normalCDF($x) {
            return 0.5 * (1 + php_erf($x / sqrt(2)));
        }

// Handle CSV Export
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['export_csv'])) {
    $csvData = json_decode($_POST['csv_data'], true);
    
    if ($csvData && !empty($csvData)) {
        // Set headers for CSV download
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="cpk_analysis_' . date('Y-m-d_His') . '.csv"');
        
        // Open output stream
        $output = fopen('php://output', 'w');
        
        // Add BOM for Excel UTF-8 compatibility
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        // Write header row
        fputcsv($output, array('Sample #', 'DateTime', 'Station ID', 'Model', 'Test Name', 'Step Number', 'Value', 'Unit', 'LSL', 'USL', 'Test Type'));
        
        // Write data rows
        foreach ($csvData as $row) {
            fputcsv($output, $row);
        }
        
        fclose($output);
        exit();
    }
}

        
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['analyze'])) {
            $serverName = "nts3117";
            $connectionInfo = array(
                "Database" => "KETL_Philips_FCT",
                "UID" => "Philips_FCT",
                "PWD" => "KETL#Philps_FCT_01!",
                "CharacterSet" => "UTF-8",
                "ReturnDatesAsStrings" => true
            );

            $conn = sqlsrv_connect($serverName, $connectionInfo);

            if ($conn === false) {
                echo '<div class="error"><strong>Connection Error:</strong><br>';
                foreach(sqlsrv_errors() as $error) {
                    echo 'SQLSTATE: ' . $error['SQLSTATE'] . '<br>';
                    echo 'Code: ' . $error['code'] . '<br>';
                    echo 'Message: ' . $error['message'] . '<br>';
                }
                echo '</div>';
            } else {
                echo '<div class="success">Database connected successfully</div>';
                
                // Convert datetime-local format to proper SQL Server datetime format
                $startDateTime = DateTime::createFromFormat('Y-m-d\TH:i', $_POST['start_date']);
                $endDateTime = DateTime::createFromFormat('Y-m-d\TH:i', $_POST['end_date']);
                
                if (!$startDateTime || !$endDateTime) {
                    echo '<div class="error">Invalid date format. Please check your input.</div>';
                } else {
                    $startDate = $startDateTime->format('Y-m-d H:i:s');
                    $endDate = $endDateTime->format('Y-m-d H:i:s');
                    
                    echo '<div class="info">Query Range - Start: ' . $startDate . ' | End: ' . $endDate . '</div>';
                    
                    // Store filter values
                    $modelFilter = trim($_POST['model'] ?? '');
                    $stationFilter = trim($_POST['station_id'] ?? '');
                    $testNameFilter = trim($_POST['test_name'] ?? '');
                    $stepNumberFilter = trim($_POST['step_number'] ?? '');
                    
                    // Build query with LIKE for Model filter
                    $query = "SELECT Serial, Station, QualityReport, Material, dtime_stamp 
                             FROM Raw_Input_Complete_Record 
                             WHERE dtime_stamp >= CAST(? AS DATETIME) 
                             AND dtime_stamp <= CAST(? AS DATETIME)";
                    
                    // Add Model filter with LIKE if specified
                    if (!empty($modelFilter)) {
                        $query .= " AND Material LIKE ?";
                    }
                    
                    // Prepare parameters
                    $params = array(
                        array($startDate, SQLSRV_PARAM_IN, SQLSRV_PHPTYPE_STRING('UTF-8'), SQLSRV_SQLTYPE_DATETIME),
                        array($endDate, SQLSRV_PARAM_IN, SQLSRV_PHPTYPE_STRING('UTF-8'), SQLSRV_SQLTYPE_DATETIME)
                    );
                    
                    if (!empty($modelFilter)) {
                        $params[] = array('%' . $modelFilter . '%', SQLSRV_PARAM_IN, SQLSRV_PHPTYPE_STRING('UTF-8'));
                    }

                    $stmt = sqlsrv_query($conn, $query, $params);

                    if ($stmt === false) {
                        echo '<div class="error"><strong>Query Error:</strong><br>';
                        foreach(sqlsrv_errors() as $error) {
                            echo 'Message: ' . $error['message'] . '<br>';
                        }
                        echo '</div>';
                    } else {
$values = array();
$testInfo = null;
$timestamps = array();
$serialNumbers = array(); // เพิ่มบรรทัดนี้
$stationIds = array(); // เพิ่มบรรทัดนี้  
$models = array(); // เพิ่มบรรทัดนี้
$testNames = array(); // เพิ่มบรรทัดนี้
$stepNumbers = array(); // เพิ่มบรรทัดนี้
$totalRecordsQueried = 0;
$recordsAfterModelFilter = 0;
$recordsAfterStationFilter = 0;
$recordsWithMatchingTest = 0;
$validSamples = 0;
$warnings = array();
$foundModel = '';
$stationCounts = array(); // Track station IDs and their counts

                        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                            $totalRecordsQueried++;
                            
                            // Get timestamp from the record
                            $recordTimestamp = $row['dtime_stamp'];
                            $recordSerial = $row['Serial']; // เพิ่มบรรทัดนี้
                            $recordStation = $row['Station']; // เพิ่มบรรทัดนี้
                            $recordMaterial = $row['Material']; // เพิ่มบรรทัดนี้
                            
                            // Load XML
                            libxml_use_internal_errors(true);
                            $xml = simplexml_load_string($row['QualityReport']);
                            
                            if ($xml === false) {
                                continue;
                            }

                            // Check Model filter with LIKE behavior (already filtered in SQL with LIKE)
                            $modelInXml = (string)$xml->UnitUnderTest->Model;
                            if (!empty($modelFilter)) {
                                // SQL already filtered with LIKE, but double-check
                                if (stripos($modelInXml, $modelFilter) === false) {
                                    continue;
                                }
                            }
                            $recordsAfterModelFilter++;
                            
                            // Store model name for display
                            if (empty($foundModel)) {
                                $foundModel = $modelInXml;
                            }

                            // Get Station ID from XML
                            $stationInXml = (string)$xml->Equipment->TestSystemPartNumber;

                            // Check Station ID filter with LIKE behavior
                            if (!empty($stationFilter)) {
                                // Use stripos for case-insensitive partial match
                                if (stripos($stationInXml, $stationFilter) === false) {
                                    continue;
                                }
                            }
                            $recordsAfterStationFilter++;
                            
                            // Process test results
                            if (isset($xml->TestResultsArray->TR)) {
                                foreach ($xml->TestResultsArray->TR as $tr) {
                                    // Check Test Name filter (already using stripos - partial match)
                                    $matchName = empty($testNameFilter) || 
                                                stripos((string)$tr->N, $testNameFilter) !== false;
                                    
                                    // Check Step Number filter (exact match)
                                    $matchStep = empty($stepNumberFilter) || 
                                                (string)$tr->S === $stepNumberFilter;

                                    if ($matchName && $matchStep) {
                                        $recordsWithMatchingTest++;
                                        
                                        // Validate required fields
                                        if (isset($tr->V) && isset($tr->LL) && isset($tr->UL)) {
                                            $value = (float)$tr->V;
                                            $ll = (float)$tr->LL;
                                            $ul = (float)$tr->UL;

                                            // Skip invalid limits
                                            if (is_finite($ll) && is_finite($ul) && $ll < $ul) {
                                                $values[] = $value;
                                                $timestamps[] = $recordTimestamp; // Store corresponding timestamp
                                                $serialNumbers[] = $recordSerial; // เพิ่มบรรทัดนี้
                                                $stationIds[] = $recordStation; // เพิ่มบรรทัดนี้
                                                $models[] = $recordMaterial; // เพิ่มบรรทัดนี้
                                                $testNames[] = (string)$tr->N; // เพิ่มบรรทัดนี้
                                                $stepNumbers[] = (string)$tr->S; // เพิ่มบรรทัดนี้
                                                $validSamples++;
                                                
                                                // Track station ID count
                                                if (!isset($stationCounts[$stationInXml])) {
                                                    $stationCounts[$stationInXml] = 0;
                                                }
                                                $stationCounts[$stationInXml]++;
                                                
                                                if (!$testInfo) {
                                                    // Store first test info
                                                    $testInfo = array(
                                                        'name' => (string)$tr->N,
                                                        'step' => (string)$tr->S,
                                                        'll' => $ll,
                                                        'ul' => $ul,
                                                        'unit' => isset($tr->U) ? (string)$tr->U : '',
                                                        'type' => isset($tr->T) ? (string)$tr->T : ''
                                                    );
                                                } else {
                                                    // Verify LSL/USL consistency
                                                    if (abs($ll - $testInfo['ll']) > 0.0001 || abs($ul - $testInfo['ul']) > 0.0001) {
                                                        $warningMsg = 'Inconsistent limits found! Expected LSL=' . 
                                                                     $testInfo['ll'] . ' USL=' . $testInfo['ul'] . 
                                                                     ' but found LSL=' . $ll . ' USL=' . $ul;
                                                        if (!in_array($warningMsg, $warnings)) {
                                                            $warnings[] = $warningMsg;
                                                        }
                                                    }
                                                }
                                            }
                                        }
                                    }
                                }
                            }
                        }

                        // Display processing statistics
                        echo '<div class="info">';
                        echo '<strong>Data Processing Summary:</strong><br>';
                        echo '• Total records queried: ' . $totalRecordsQueried . '<br>';
                        echo '• After model filter: ' . $recordsAfterModelFilter;
                        if (!empty($modelFilter)) echo ' (searching for: "' . htmlspecialchars($modelFilter) . '")';
                        echo '<br>';
                        echo '• After station filter: ' . $recordsAfterStationFilter;
                        if (!empty($stationFilter)) echo ' (searching for: "' . htmlspecialchars($stationFilter) . '")';
                        echo '<br>';
                        echo '• Records with matching test: ' . $recordsWithMatchingTest . '<br>';
                        echo '• <strong>Valid samples for analysis: ' . $validSamples . '</strong>';
                        echo '</div>';
                        
                        // Display warnings if any
                        if (!empty($warnings)) {
                            echo '<div class="warning"><strong>Warnings:</strong><br>';
                            foreach ($warnings as $warning) {
                                echo '⚠ ' . htmlspecialchars($warning) . '<br>';
                            }
                            echo '</div>';
                        }

                        if (count($values) > 1 && $testInfo) {
                            // Calculate statistics
                            $n = count($values);
                            $mean = array_sum($values) / $n;
                            
                            // Overall standard deviation (for Pp, Ppk) - uses n-1
                            $varianceOverall = 0;
                            foreach ($values as $val) {
                                $varianceOverall += pow($val - $mean, 2);
                            }
                            
                            // Prevent division by zero for standard deviation
                            if ($n > 1) {
                                $stdDevOverall = sqrt($varianceOverall / ($n - 1));
                            } else {
                                $stdDevOverall = 0;
                            }
                            
                            // Within standard deviation (for Cp, Cpk) - estimated from moving range
                            // Calculate moving ranges
                            $movingRanges = array();
                            for ($i = 1; $i < $n; $i++) {
                                $movingRanges[] = abs($values[$i] - $values[$i-1]);
                            }
                            
                            // Check if we have moving ranges to prevent division by zero
                            if (count($movingRanges) > 0) {
                                $meanMR = array_sum($movingRanges) / count($movingRanges);
                                $d2 = 1.128; // constant for n=2 (consecutive observations)
                                $stdDevWithin = ($meanMR > 0) ? $meanMR / $d2 : 0;
                            } else {
                                // If no moving ranges, use overall std dev as fallback
                                $stdDevWithin = $stdDevOverall;
                            }
                            
                            // Additional safety check - if stdDevWithin is still 0, use a small value
                            if ($stdDevWithin == 0 && $stdDevOverall > 0) {
                                $stdDevWithin = $stdDevOverall;
                            } elseif ($stdDevWithin == 0 && $stdDevOverall == 0) {
                                // All values are identical
                                $stdDevWithin = 0.0001; // Use small non-zero value to prevent division by zero
                                $stdDevOverall = 0.0001;
                            }
                            
                            $lsl = $testInfo['ll'];
                            $usl = $testInfo['ul'];
                            $target = ($lsl + $usl) / 2;
                            
                            // Overall Capability (Pp, Ppk) - uses overall standard deviation
                            if ($stdDevOverall > 0) {
                                $pp = ($usl - $lsl) / (6 * $stdDevOverall);
                                $ppu = ($usl - $mean) / (3 * $stdDevOverall);
                                $ppl = ($mean - $lsl) / (3 * $stdDevOverall);
                                $ppk = min($ppu, $ppl);
                            } else {
                                $pp = $ppu = $ppl = $ppk = 0;
                            }
                            
                            // Potential (Within) Capability (Cp, Cpk) - uses within standard deviation
                            if ($stdDevWithin > 0) {
                                $cp = ($usl - $lsl) / (6 * $stdDevWithin);
                                $cpu = ($usl - $mean) / (3 * $stdDevWithin);
                                $cpl = ($mean - $lsl) / (3 * $stdDevWithin);
                                $cpk = min($cpu, $cpl);
                                
                                // Cpm (Taguchi capability index)
                                $tau_squared = 0;
                                if ($n > 1) {
                                    $tau_squared = $varianceOverall / ($n - 1) + pow($mean - $target, 2);
                                } else {
                                    $tau_squared = pow($mean - $target, 2);
                                }
                                
                                if ($tau_squared > 0) {
                                    $cpm = ($usl - $lsl) / (6 * sqrt($tau_squared));
                                } else {
                                    $cpm = 0;
                                }
                            } else {
                                $cp = $cpu = $cpl = $cpk = $cpm = 0;
                            }
                            
                            // Calculate Anderson-Darling statistic for normality test
                            $sortedValues = $values;
                            sort($sortedValues);
                            
                            $adStatistic = 0;
                            for ($i = 0; $i < $n; $i++) {
                                $z = ($sortedValues[$i] - $mean) / $stdDevOverall;
                                
                                // Standard normal CDF
                                $phi = normalCDF($z);
                                $phi = max(0.0000001, min(0.9999999, $phi)); // Prevent log(0)
                                
                                $z_mirror = ($sortedValues[$n - $i - 1] - $mean) / $stdDevOverall;
                                $phi_mirror = normalCDF($z_mirror);
                                $phi_mirror = max(0.0000001, min(0.9999999, $phi_mirror));
                                
                                $term = (2 * ($i + 1) - 1) * (log($phi) + log(1 - $phi_mirror));
                                $adStatistic += $term;
                            }
                            $adStatistic = -$n - ($adStatistic / $n);
                            
                            // Adjust for sample size
                            $adAdjusted = $adStatistic * (1 + 0.75/$n + 2.25/($n*$n));
                            
                            // Approximate p-value for Anderson-Darling test
                            if ($adAdjusted >= 0.6) {
                                $pValue = exp(1.2937 - 5.709*$adAdjusted + 0.0186*$adAdjusted*$adAdjusted);
                            } else if ($adAdjusted >= 0.34) {
                                $pValue = exp(0.9177 - 4.279*$adAdjusted - 1.38*$adAdjusted*$adAdjusted);
                            } else if ($adAdjusted >= 0.2) {
                                $pValue = 1 - exp(-8.318 + 42.796*$adAdjusted - 59.938*$adAdjusted*$adAdjusted);
                            } else {
                                $pValue = 1 - exp(-13.436 + 101.14*$adAdjusted - 223.73*$adAdjusted*$adAdjusted);
                            }
                            
                            $pValue = max(0.001, min(1, $pValue)); // Clamp between 0.001 and 1
                            
                            // Calculate min/max
                            $minVal = min($values);
                            $maxVal = max($values);
                            
                            // Display results
                            echo '<div class="results-section">';
                            echo '<h2>Analysis Results</h2>';
                            echo '<div class="info">';
                            echo '<strong>Model:</strong> ' . htmlspecialchars($foundModel) . '<br>';
                            
                            // Display Station ID list
                            echo '<strong>Station IDs Found:</strong> ' . count($stationCounts) . ' station(s)<br>';
                            echo '<div class="station-list">';
                            
                            // Sort stations by count (descending)
                            arsort($stationCounts);
                            
                            foreach ($stationCounts as $stationId => $count) {
                                echo '<div class="station-item">';
                                echo '<span class="station-id">' . htmlspecialchars($stationId) . '</span>';
                                echo '<span class="station-count">' . $count . ' samples</span>';
                                echo '</div>';
                            }
                            echo '</div>';
                            
                            echo '<strong>Test Name:</strong> ' . htmlspecialchars($testInfo['name']) . '<br>';
                            echo '<strong>Step:</strong> ' . $testInfo['step'] . ' | ';
                            echo '<strong>Type:</strong> ' . $testInfo['type'] . ' | ';
                            echo '<strong>Unit:</strong> ' . ($testInfo['unit'] ?: 'N/A') . '<br>';
                            echo '<strong>Sample Count:</strong> ' . $n;
                            echo '</div>';
                            
                            echo '<div class="stats-grid">';
                            echo '<div class="stat-card"><div class="stat-label">Mean (μ)</div><div class="stat-value">' . number_format($mean, 4) . '</div></div>';
                            echo '<div class="stat-card"><div class="stat-label">StDev (Overall)</div><div class="stat-value">' . number_format($stdDevOverall, 4) . '</div></div>';
                            echo '<div class="stat-card"><div class="stat-label">StDev (Within)</div><div class="stat-value">' . number_format($stdDevWithin, 4) . '</div></div>';
                            
                            echo '<div class="stat-card" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);"><div class="stat-label">Pp (Overall)</div><div class="stat-value">' . number_format($pp, 3) . '</div></div>';
                            echo '<div class="stat-card" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);"><div class="stat-label">Ppk (Overall)</div><div class="stat-value">' . number_format($ppk, 3) . '</div></div>';
                            echo '<div class="stat-card"><div class="stat-label">PPU</div><div class="stat-value">' . number_format($ppu, 3) . '</div></div>';
                            echo '<div class="stat-card"><div class="stat-label">PPL</div><div class="stat-value">' . number_format($ppl, 3) . '</div></div>';
                            
                            echo '<div class="stat-card cpk-highlight"><div class="stat-label">Cp (Within)</div><div class="stat-value">' . number_format($cp, 3) . '</div></div>';
                            echo '<div class="stat-card cpk-highlight"><div class="stat-label">Cpk (Within)</div><div class="stat-value">' . number_format($cpk, 3) . '</div></div>';
                            echo '<div class="stat-card"><div class="stat-label">CPU</div><div class="stat-value">' . number_format($cpu, 3) . '</div></div>';
                            echo '<div class="stat-card"><div class="stat-label">CPL</div><div class="stat-value">' . number_format($cpl, 3) . '</div></div>';
                            
                            echo '<div class="stat-card normality-card"><div class="stat-label">Cpm</div><div class="stat-value">' . number_format($cpm, 3) . '</div></div>';
                            
                            echo '<div class="stat-card"><div class="stat-label">LSL</div><div class="stat-value">' . number_format($lsl, 4) . '</div></div>';
                            echo '<div class="stat-card"><div class="stat-label">USL</div><div class="stat-value">' . number_format($usl, 4) . '</div></div>';
                            echo '<div class="stat-card"><div class="stat-label">Target</div><div class="stat-value">' . number_format($target, 4) . '</div></div>';
                            echo '<div class="stat-card"><div class="stat-label">Min</div><div class="stat-value">' . number_format($minVal, 4) . '</div></div>';
                            echo '<div class="stat-card"><div class="stat-label">Max</div><div class="stat-value">' . number_format($maxVal, 4) . '</div></div>';
                            echo '<div class="stat-card"><div class="stat-label">Range</div><div class="stat-value">' . number_format($maxVal - $minVal, 4) . '</div></div>';
                            
                            echo '<div class="stat-card normality-card"><div class="stat-label">AD Statistic</div><div class="stat-value">' . number_format($adAdjusted, 3) . '</div></div>';
                            echo '<div class="stat-card normality-card"><div class="stat-label">P-Value</div><div class="stat-value">' . number_format($pValue, 4) . '</div></div>';
                            echo '</div>';

                            // Normality interpretation
                            $normalityStatus = $pValue > 0.05 ? 'PASS' : 'FAIL';
                            $normalityColor = $pValue > 0.05 ? 'success' : 'warning';
                            echo '<div class="' . $normalityColor . '">';
                            echo '<strong>Normality Test (Anderson-Darling):</strong> ' . $normalityStatus . ' (α = 0.05)<br>';
                            if ($pValue > 0.05) {
                                echo 'Data appears to be normally distributed (P-value = ' . number_format($pValue, 4) . '). Cpk values are valid.';
                            } else {
                                echo 'Data may not be normally distributed (P-value = ' . number_format($pValue, 4) . '). Consider investigating outliers or process issues.';
                            }
                            echo '</div>';
                            
                            // Prepare data for charts
                            // Prepare data for charts
                            $valuesJson = json_encode($values);

                            // Prepare CSV export data
// Prepare CSV export data
$csvExportData = array();
for ($i = 0; $i < count($values); $i++) {
    $csvExportData[] = array(
        $i + 1, // Sample #
        isset($timestamps[$i]) ? $timestamps[$i] : '',
        isset($serialNumbers[$i]) ? $serialNumbers[$i] : '', // Serial Number
        isset($stationIds[$i]) ? $stationIds[$i] : '', // Station
        isset($models[$i]) ? $models[$i] : '', // Model
        isset($testNames[$i]) ? $testNames[$i] : '', // Test Name
        isset($stepNumbers[$i]) ? $stepNumbers[$i] : '', // Step Number
        $values[$i], // Value
        isset($testInfo['unit']) ? $testInfo['unit'] : '',
        isset($testInfo['ll']) ? $testInfo['ll'] : '',
        isset($testInfo['ul']) ? $testInfo['ul'] : '',
        isset($testInfo['type']) ? $testInfo['type'] : ''
    );
}
                              $csvDataJson = json_encode($csvExportData);

                          // Export CSV button
                            echo '<div class="export-section">';
                            echo '<form method="POST" style="display: inline;">';
                            echo '<input type="hidden" name="csv_data" value=\'' . htmlspecialchars($csvDataJson, ENT_QUOTES) . '\'>';
                            echo '<button type="submit" name="export_csv" class="btn-export">Export to CSV</button>';
                            echo '<span style="margin-left: 15px; color: #666; font-size: 13px;">Download analysis data with ' . count($values) . ' samples</span>';
                            echo '</form>';
                            echo '</div>';

                            echo '<div class="chart-container"><div id="histogram"></div></div>';
                            echo '<div class="chart-container"><div id="timeSeriesChart"></div></div>';
                            echo '<div class="chart-container"><div id="controlChart"></div></div>';
                            echo '<div class="chart-container"><div id="normalPlot"></div></div>';
                            
                            echo '<script>
                            var values = ' . $valuesJson . ';
                            var timestamps = ' . json_encode($timestamps) . ';
                            var mean = ' . $mean . ';
                            var stdDevWithin = ' . $stdDevWithin . ';
                            var stdDevOverall = ' . $stdDevOverall . ';
                            var lsl = ' . $lsl . ';
                            var usl = ' . $usl . ';
                            var target = ' . $target . ';
                            var pValue = ' . $pValue . ';
                            
                            // Histogram with normal curve overlay
                            var histTrace = {
                                x: values,
                                type: "histogram",
                                name: "Frequency",
                                nbinsx: 25,
                                marker: {
                                    color: "rgba(102, 126, 234, 0.7)",
                                    line: {
                                        color: "rgba(102, 126, 234, 1)",
                                        width: 1
                                    }
                                }
                            };
                            
                            // Generate normal curve
                            var xMin = Math.min(...values);
                            var xMax = Math.max(...values);
                            var xRange = [];
                            var normalCurve = [];
                            
                            for (var i = 0; i < 200; i++) {
                                var x = xMin + (xMax - xMin) * i / 199;
                                xRange.push(x);
                                var z = (x - mean) / stdDevOverall;
                                var y = (1 / (stdDevOverall * Math.sqrt(2 * Math.PI))) * Math.exp(-0.5 * z * z);
                                // Scale to match histogram
                                normalCurve.push(y * values.length * (xMax - xMin) / 25);
                            }
                            
                            var normalTrace = {
                                x: xRange,
                                y: normalCurve,
                                type: "scatter",
                                name: "Normal Curve",
                                line: {color: "#e74c3c", width: 3},
                                yaxis: "y"
                            };
                            
                            var lslLine = {
                                x: [lsl, lsl],
                                y: [0, Math.max(...normalCurve) * 1.1],
                                type: "scatter",
                                mode: "lines",
                                name: "LSL",
                                line: {color: "red", width: 3, dash: "dash"}
                            };
                            
                            var uslLine = {
                                x: [usl, usl],
                                y: [0, Math.max(...normalCurve) * 1.1],
                                type: "scatter",
                                mode: "lines",
                                name: "USL",
                                line: {color: "red", width: 3, dash: "dash"}
                            };
                            
                            var meanLine = {
                                x: [mean, mean],
                                y: [0, Math.max(...normalCurve) * 1.1],
                                type: "scatter",
                                mode: "lines",
                                name: "Mean",
                                line: {color: "green", width: 3}
                            };
                            
                            var histLayout = {
                                title: "Process Capability Histogram - ' . htmlspecialchars($testInfo['name'], ENT_QUOTES) . '",
                                xaxis: {title: "Value (' . $testInfo['unit'] . ')"},
                                yaxis: {title: "Frequency"},
                                showlegend: true,
                                hovermode: "closest",
                                annotations: [
                                    {
                                        x: 0.02,
                                        y: 0.98,
                                        xref: "paper",
                                        yref: "paper",
                                        text: "<b>Overall Capability:</b><br>" +
                                              "Pp = ' . number_format($pp, 3) . '<br>" +
                                              "PPL = ' . number_format($ppl, 3) . '<br>" +
                                              "PPU = ' . number_format($ppu, 3) . '<br>" +
                                              "Ppk = ' . number_format($ppk, 3) . '<br>" +
                                              "Cpm = ' . number_format($cpm, 3) . '",
                                        showarrow: false,
                                        font: {
                                            size: 11,
                                            color: "#333"
                                        },
                                        align: "left",
                                        bgcolor: "rgba(255, 255, 255, 0.9)",
                                        bordercolor: "#f093fb",
                                        borderwidth: 2,
                                        borderpad: 8,
                                        xanchor: "left",
                                        yanchor: "top"
                                    },
                                    {
                                        x: 0.98,
                                        y: 0.98,
                                        xref: "paper",
                                        yref: "paper",
                                        text: "<b>Potential (Within) Capability:</b><br>" +
                                              "Cp = ' . number_format($cp, 3) . '<br>" +
                                              "CPL = ' . number_format($cpl, 3) . '<br>" +
                                              "CPU = ' . number_format($cpu, 3) . '<br>" +
                                              "Cpk = ' . number_format($cpk, 3) . '",
                                        showarrow: false,
                                        font: {
                                            size: 11,
                                            color: "#333"
                                        },
                                        align: "left",
                                        bgcolor: "rgba(255, 255, 255, 0.9)",
                                        bordercolor: "#38ef7d",
                                        borderwidth: 2,
                                        borderpad: 8,
                                        xanchor: "right",
                                        yanchor: "top"
                                    }
                                ]
                            };
                            
                            Plotly.newPlot("histogram", [histTrace, normalTrace, lslLine, uslLine, meanLine], histLayout);
                            
                            // Time Series Control Chart (with actual timestamps)
                            // Identify out-of-spec and out-of-control points
                            var outOfSpec = [];
                            var outOfControl = [];
                            var inControl = [];
                            
                            var ucl = mean + 3*stdDevWithin;
                            var lcl = mean - 3*stdDevWithin;
                            
                            for (var i = 0; i < values.length; i++) {
                                var point = {x: timestamps[i], y: values[i], index: i+1};
                                
                                if (values[i] < lsl || values[i] > usl) {
                                    outOfSpec.push(point);
                                } else if (values[i] < lcl || values[i] > ucl) {
                                    outOfControl.push(point);
                                } else {
                                    inControl.push(point);
                                }
                            }
                            
                            var timeSeriesTraces = [];
                            
                            // In-control points (green)
                            if (inControl.length > 0) {
                                timeSeriesTraces.push({
                                    x: inControl.map(p => p.x),
                                    y: inControl.map(p => p.y),
                                    type: "scatter",
                                    mode: "markers",
                                    name: "In Control",
                                    marker: {
                                        color: "#27ae60",
                                        size: 8,
                                        line: {color: "white", width: 1}
                                    },
                                    hovertemplate: "Time: %{x}<br>Value: %{y:.4f}<br><extra></extra>"
                                });
                            }
                            
                            // Out-of-control but within spec (orange)
                            if (outOfControl.length > 0) {
                                timeSeriesTraces.push({
                                    x: outOfControl.map(p => p.x),
                                    y: outOfControl.map(p => p.y),
                                    type: "scatter",
                                    mode: "markers",
                                    name: "Out of Control",
                                    marker: {
                                        color: "#f39c12",
                                        size: 10,
                                        symbol: "diamond",
                                        line: {color: "white", width: 1}
                                    },
                                    hovertemplate: "Time: %{x}<br>Value: %{y:.4f}<br><b>Out of Control!</b><extra></extra>"
                                });
                            }
                            
                            // Out-of-spec (red)
                            if (outOfSpec.length > 0) {
                                timeSeriesTraces.push({
                                    x: outOfSpec.map(p => p.x),
                                    y: outOfSpec.map(p => p.y),
                                    type: "scatter",
                                    mode: "markers",
                                    name: "Out of Spec",
                                    marker: {
                                        color: "#e74c3c",
                                        size: 12,
                                        symbol: "x",
                                        line: {color: "white", width: 2}
                                    },
                                    hovertemplate: "Time: %{x}<br>Value: %{y:.4f}<br><b>OUT OF SPEC!</b><extra></extra>"
                                });
                            }
                            
                            // Add connecting line
                            timeSeriesTraces.push({
                                x: timestamps,
                                y: values,
                                type: "scatter",
                                mode: "lines",
                                name: "Trend",
                                line: {color: "rgba(52, 152, 219, 0.3)", width: 1},
                                hoverinfo: "skip",
                                showlegend: false
                            });
                            
                            // Add reference lines
                            timeSeriesTraces.push({
                                x: [timestamps[0], timestamps[timestamps.length-1]],
                                y: [mean, mean],
                                type: "scatter",
                                mode: "lines",
                                name: "Mean (CL)",
                                line: {color: "green", width: 2}
                            });
                            
                            timeSeriesTraces.push({
                                x: [timestamps[0], timestamps[timestamps.length-1]],
                                y: [ucl, ucl],
                                type: "scatter",
                                mode: "lines",
                                name: "UCL (+3σ)",
                                line: {color: "orange", width: 2, dash: "dash"}
                            });
                            
                            timeSeriesTraces.push({
                                x: [timestamps[0], timestamps[timestamps.length-1]],
                                y: [lcl, lcl],
                                type: "scatter",
                                mode: "lines",
                                name: "LCL (-3σ)",
                                line: {color: "orange", width: 2, dash: "dash"}
                            });
                            
                            timeSeriesTraces.push({
                                x: [timestamps[0], timestamps[timestamps.length-1]],
                                y: [lsl, lsl],
                                type: "scatter",
                                mode: "lines",
                                name: "LSL",
                                line: {color: "red", width: 3, dash: "dot"}
                            });
                            
                            timeSeriesTraces.push({
                                x: [timestamps[0], timestamps[timestamps.length-1]],
                                y: [usl, usl],
                                type: "scatter",
                                mode: "lines",
                                name: "USL",
                                line: {color: "red", width: 3, dash: "dot"}
                            });
                            
                            var timeSeriesLayout = {
                                title: "Time Series Control Chart<br><sub>Values over time with Spec and Control Limits</sub>",
                                xaxis: {
                                    title: "Timestamp",
                                    type: "date"
                                },
                                yaxis: {title: "Value (' . $testInfo['unit'] . ')"},
                                showlegend: true,
                                hovermode: "closest",
                                annotations: [
                                    {
                                        x: 0.02,
                                        y: 0.98,
                                        xref: "paper",
                                        yref: "paper",
                                        text: "<b>Summary:</b><br>" +
                                              "Total: " + values.length + "<br>" +
                                              "In Control: " + inControl.length + "<br>" +
                                              "Out of Control: " + outOfControl.length + "<br>" +
                                              "Out of Spec: " + outOfSpec.length,
                                        showarrow: false,
                                        font: {
                                            size: 11,
                                            color: "#333"
                                        },
                                        align: "left",
                                        bgcolor: "rgba(255, 255, 255, 0.9)",
                                        bordercolor: "#3498db",
                                        borderwidth: 2,
                                        borderpad: 8,
                                        xanchor: "left",
                                        yanchor: "top"
                                    }
                                ]
                            };
                            
                            Plotly.newPlot("timeSeriesChart", timeSeriesTraces, timeSeriesLayout);
                            
                            // Control Chart (I-Chart)
                            var indices = values.map((v, i) => i + 1);
                            var controlTrace = {
                                x: indices,
                                y: values,
                                type: "scatter",
                                mode: "lines+markers",
                                name: "Individual Values",
                                marker: {
                                    color: "#3498db",
                                    size: 8,
                                    line: {color: "white", width: 1}
                                },
                                line: {color: "#3498db", width: 2}
                            };
                            
                            var meanLineControl = {
                                x: [1, values.length],
                                y: [mean, mean],
                                type: "scatter",
                                mode: "lines",
                                name: "Mean (CL)",
                                line: {color: "green", width: 2}
                            };
                            
                            var uclLine = {
                                x: [1, values.length],
                                y: [mean + 3*stdDevWithin, mean + 3*stdDevWithin],
                                type: "scatter",
                                mode: "lines",
                                name: "UCL (+3σ)",
                                line: {color: "orange", width: 2, dash: "dash"}
                            };
                            
                            var lclLine = {
                                x: [1, values.length],
                                y: [mean - 3*stdDevWithin, mean - 3*stdDevWithin],
                                type: "scatter",
                                mode: "lines",
                                name: "LCL (-3σ)",
                                line: {color: "orange", width: 2, dash: "dash"}
                            };
                            
                            var lslControlLine = {
                                x: [1, values.length],
                                y: [lsl, lsl],
                                type: "scatter",
                                mode: "lines",
                                name: "LSL",
                                line: {color: "red", width: 2, dash: "dot"}
                            };
                            
                            var uslControlLine = {
                                x: [1, values.length],
                                y: [usl, usl],
                                type: "scatter",
                                mode: "lines",
                                name: "USL",
                                line: {color: "red", width: 2, dash: "dot"}
                            };
                            
                            var controlLayout = {
                                title: "Individuals Control Chart",
                                xaxis: {title: "Sample Number"},
                                yaxis: {title: "Value (' . $testInfo['unit'] . ')"},
                                showlegend: true,
                                hovermode: "closest"
                            };
                            
                            Plotly.newPlot("controlChart", 
                                [controlTrace, meanLineControl, uclLine, lclLine, lslControlLine, uslControlLine], 
                                controlLayout);
                            
                            // Normal Probability Plot (Q-Q Plot)
                            var sortedValues = values.slice().sort((a, b) => a - b);
                            var n = values.length;
                            
                            // Calculate theoretical quantiles using inverse normal
                            var theoreticalQuantiles = [];
                            
                            // Helper function: erf approximation
                            function erf(x) {
                                var sign = (x >= 0) ? 1 : -1;
                                x = Math.abs(x);
                                
                                var a1 =  0.254829592;
                                var a2 = -0.284496736;
                                var a3 =  1.421413741;
                                var a4 = -1.453152027;
                                var a5 =  1.061405429;
                                var p  =  0.3275911;
                                
                                var t = 1.0 / (1.0 + p * x);
                                var y = 1.0 - (((((a5 * t + a4) * t) + a3) * t + a2) * t + a1) * t * Math.exp(-x * x);
                                
                                return sign * y;
                            }
                            
                            // Helper function: Inverse normal CDF (approximation)
                            function invNorm(p) {
                                if (p <= 0 || p >= 1) return NaN;
                                
                                var q = p - 0.5;
                                
                                if (Math.abs(q) <= 0.425) {
                                    var r = 0.180625 - q * q;
                                    return q * (((((((2.5090809287301226727e3 * r + 3.3430575583588128105e4) * r +
                                        4.3162927064355964868e4) * r + 2.3533639318993323255e4) * r +
                                        5.0606655646803056e3) * r + 4.3368483467144803e2) * r +
                                        8.8478528993448003e0) * r + 1.0) /
                                        (((((((5.2264952788528545e3 * r + 2.8729085735721942e4) * r +
                                        3.9307895800092710e4) * r + 2.1213794301586595e4) * r +
                                        5.3941960214247511e3) * r + 6.8718700749205790e2) * r +
                                        4.2313330701600911e1) * r + 1.0);
                                } else {
                                    var r = (q < 0.0) ? p : 1.0 - p;
                                    r = Math.sqrt(-Math.log(r));
                                    
                                    var z;
                                    if (r <= 5.0) {
                                        r = r - 1.6;
                                        z = (((((((7.74545014278341407640e-4 * r + 2.27238449892691845833e-2) * r +
                                            2.41780725177450611770e-1) * r + 1.27045825245236838258e0) * r +
                                            3.64784832476320460504e0) * r + 5.76949722146069140550e0) * r +
                                            4.63033784615654529590e0) * r + 1.42343711074968357734e0) /
                                            (((((((1.05075007164441684324e-9 * r + 5.47593808499534494600e-4) * r +
                                            1.51986665636164571966e-2) * r + 1.48103976427480074590e-1) * r +
                                            6.89767334985100004550e-1) * r + 1.67638483018380384940e0) * r +
                                            2.05319162663775882187e0) * r + 1.0);
                                    } else {
                                        r = r - 5.0;
                                        z = (((((((2.01033439929228813265e-7 * r + 2.71155556874348757815e-5) * r +
                                            1.24266094738807843860e-3) * r + 2.65321895265761230930e-2) * r +
                                            2.96560571828504891230e-1) * r + 1.78482653991729133580e0) * r +
                                            5.46378491116411436990e0) * r + 6.65790464350110377720e0) /
                                            (((((((2.04426310338993978564e-15 * r + 1.42151175831644588870e-7) * r +
                                            1.84631831751005468180e-5) * r + 7.86869131145613259100e-4) * r +
                                            1.48753612908506148525e-2) * r + 1.36929880922735805310e-1) * r +
                                            5.99832206555887937690e-1) * r + 1.0);
                                    }
                                    
                                    if (q < 0.0) z = -z;
                                    return z;
                                }
                            }
                            
                            // Calculate theoretical quantiles
                            for (var i = 0; i < n; i++) {
                                var p = (i + 0.5) / n;
                                var z = invNorm(p);
                                theoreticalQuantiles.push(mean + z * stdDevOverall);
                            }
                            
                            var normalPlotTrace = {
                                x: theoreticalQuantiles,
                                y: sortedValues,
                                type: "scatter",
                                mode: "markers",
                                name: "Data Points",
                                marker: {
                                    color: "#9b59b6",
                                    size: 8,
                                    line: {color: "white", width: 1}
                                }
                            };
                            
                            // Add reference line (45-degree line)
                            var minQ = Math.min(...theoreticalQuantiles);
                            var maxQ = Math.max(...theoreticalQuantiles);
                            
                            var refLine = {
                                x: [minQ, maxQ],
                                y: [minQ, maxQ],
                                type: "scatter",
                                mode: "lines",
                                name: "Normal Reference",
                                line: {color: "red", width: 2, dash: "dash"}
                            };
                            
                            var normalPlotLayout = {
                                title: "Normal Probability Plot (Q-Q Plot)<br><sub>Anderson-Darling P-Value: " + pValue.toFixed(4) + "</sub>",
                                xaxis: {title: "Theoretical Quantiles"},
                                yaxis: {title: "Sample Quantiles"},
                                showlegend: true,
                                hovermode: "closest",
                                annotations: [{
                                    x: 0.5,
                                    y: -0.15,
                                    xref: "paper",
                                    yref: "paper",
                                    text: "If data is normal, points should fall close to the red line",
                                    showarrow: false,
                                    font: {size: 11, color: "#666"}
                                }]
                            };
                            
                            Plotly.newPlot("normalPlot", [normalPlotTrace, refLine], normalPlotLayout);
                            </script>';
                            
                            echo '</div>';
                        } else if (count($values) <= 1) {
                            echo '<div class="error">Insufficient data: Found only ' . count($values) . ' data point(s). Need at least 2 samples for Cpk analysis.</div>';
                        } else {
                            echo '<div class="error">No matching data found with the specified criteria. Please adjust your filters.</div>';
                        }
                    }
                }

                sqlsrv_close($conn);
            }
        }
        ?>
    </div>
</body>
</html>