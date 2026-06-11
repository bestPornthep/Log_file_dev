<?php
// Handle CSV Export - ต้องอยู่บนสุดก่อน HTML ทั้งหมด
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['export_csv'])) {
    $csvData = json_decode($_POST['csv_data'], true);
    
    if ($csvData && !empty($csvData)) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="cpk_all_parameters_wide_' . date('Y-m-d_His') . '.csv"');
        
        $output = fopen('php://output', 'w');
        
        // Add BOM for Excel UTF-8 compatibility
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        // Write all rows (including headers)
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
        .parameter-section {
            margin-top: 40px;
            padding: 25px;
            background: #f8f9fa;
            border-radius: 8px;
            border: 2px solid #667eea;
        }
        .parameter-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 20px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 18px;
            font-weight: 600;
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
          text-align: center;
        }
    </style>
    <script>
        function clearForm() {
            document.querySelector('form').reset();
        }
    </script>
</head>
<body>
    <div class="container">
        <h1>Cpk Analysis Dashboard for Philips testers : KETL Test Engineering</h1>
        <div class="subtitle">Process Capability Analysis Tool - All Parameters</div>
        
        <form method="POST" class="filter-section">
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
                <button type="submit" name="analyze">Analyze All Parameters</button>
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
                    
                    // Build query
                    $query = "SELECT Serial, Station, QualityReport, Material, dtime_stamp 
                    FROM Raw_Input_Complete_Record
                             WHERE dtime_stamp >= CAST(? AS DATETIME) 
                             AND dtime_stamp <= CAST(? AS DATETIME)";
                    
                    if (!empty($modelFilter)) {
                        $query .= " AND Material LIKE ?";
                    }
                    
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
                        // Store all parameters data
                        $parametersData = array();
                        $totalRecordsQueried = 0;
                        $recordsAfterModelFilter = 0;
                        $recordsAfterStationFilter = 0;
                        $foundModel = '';
                        $stationCounts = array();

                        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                            $totalRecordsQueried++;
                            
                            libxml_use_internal_errors(true);
                            $xml = simplexml_load_string($row['QualityReport']);
                            
                            if ($xml === false) {
                                continue;
                            }

                            $modelInXml = (string)$xml->UnitUnderTest->Model;
                            if (!empty($modelFilter)) {
                                if (stripos($modelInXml, $modelFilter) === false) {
                                    continue;
                                }
                            }
                            $recordsAfterModelFilter++;
                            
                            if (empty($foundModel)) {
                                $foundModel = $modelInXml;
                            }

                            $stationInXml = (string)$xml->Equipment->TestSystemPartNumber;

                            if (!empty($stationFilter)) {
                                if (stripos($stationInXml, $stationFilter) === false) {
                                    continue;
                                }
                            }
                            $recordsAfterStationFilter++;
                            
                            // Process all test results
                            if (isset($xml->TestResultsArray->TR)) {
                                foreach ($xml->TestResultsArray->TR as $tr) {
                                    if (isset($tr->V) && isset($tr->LL) && isset($tr->UL) && isset($tr->S)) {
                                        $value = (float)$tr->V;
                                        $ll = (float)$tr->LL;
                                        $ul = (float)$tr->UL;
                                        $stepNumber = (string)$tr->S;
                                        $testName = (string)$tr->N;

                                        if (is_finite($ll) && is_finite($ul) && $ll < $ul) {
                                            // Create unique key for each parameter
                                            $paramKey = $stepNumber . '|' . $testName;
                                            
                                           if (!isset($parametersData[$paramKey])) {
                                              $parametersData[$paramKey] = array(
                                              'values' => array(),
                                              'timestamps' => array(),
                                              'serialNumbers' => array(),
                                              'stationIds' => array(),
                                              'models' => array(),
                                              'name' => $testName,
                                              'step' => $stepNumber,
                                              'll' => $ll,
                                              'ul' => $ul,
                                              'unit' => isset($tr->U) ? (string)$tr->U : '',
                                              'type' => isset($tr->T) ? (string)$tr->T : '',
                                              'stations' => array()
                                              );
                                            }

                                            $parametersData[$paramKey]['values'][] = $value;
                                            $parametersData[$paramKey]['timestamps'][] = $row['dtime_stamp'];
                                            $parametersData[$paramKey]['serialNumbers'][] = $row['Serial'];
                                            $parametersData[$paramKey]['stationIds'][] = $row['Station'];
                                            $parametersData[$paramKey]['models'][] = $row['Material'];
                                            
                                            if (!isset($parametersData[$paramKey]['stations'][$stationInXml])) {
                                                $parametersData[$paramKey]['stations'][$stationInXml] = 0;
                                            }
                                            $parametersData[$paramKey]['stations'][$stationInXml]++;
                                            
                                            if (!isset($stationCounts[$stationInXml])) {
                                                $stationCounts[$stationInXml] = 0;
                                            }
                                            $stationCounts[$stationInXml]++;
                                        }
                                    }
                                }
                            }
                        }

                        // Display overall statistics
                        echo '<div class="info">';
                        echo '<strong>Data Processing Summary:</strong><br>';
                        echo '• Total records queried: ' . $totalRecordsQueried . '<br>';
                        echo '• After model filter: ' . $recordsAfterModelFilter;
                        if (!empty($modelFilter)) echo ' (searching for: "' . htmlspecialchars($modelFilter) . '")';
                        echo '<br>';
                        echo '• After station filter: ' . $recordsAfterStationFilter;
                        if (!empty($stationFilter)) echo ' (searching for: "' . htmlspecialchars($stationFilter) . '")';
                        echo '<br>';
                        echo '• <strong>Total parameters found: ' . count($parametersData) . '</strong>';
                        echo '</div>';
                        
                        // Display overall station information
                        echo '<div class="results-section">';
                        echo '<h2>Overall Analysis Information</h2>';
                        echo '<div class="info">';
                        echo '<strong>Model:</strong> ' . htmlspecialchars($foundModel) . '<br>';
                        echo '<strong>Station IDs Found:</strong> ' . count($stationCounts) . ' station(s)<br>';
                        echo '<div class="station-list">';
                        
                        arsort($stationCounts);
                        
                        foreach ($stationCounts as $stationId => $count) {
                            echo '<div class="station-item">';
                            echo '<span class="station-id">' . htmlspecialchars($stationId) . '</span>';
                            echo '<span class="station-count">' . $count . ' samples</span>';
                            echo '</div>';
                        }
                        echo '</div>';
                        echo '</div>';
                        // หลังจาก Display overall station information
                        // หลังจาก Display overall station information
                      echo '</div>'; // ปิด results-section

// Prepare CSV data in Wide Format (parameters as columns)
// Prepare CSV data in Wide Format (parameters as columns)
if (!empty($parametersData)) {
    // Sort parameters by step number
    $sortedParams = $parametersData;
    uksort($sortedParams, function($a, $b) {
        $stepA = intval(explode('|', $a)[0]);
        $stepB = intval(explode('|', $b)[0]);
        return $stepA - $stepB;
    });
    
    // Build a master list of all unique samples (by Serial + DateTime)
    $allSamples = array();
    
    foreach ($sortedParams as $paramKey => $paramData) {
        if (count($paramData['values']) > 1) {
            for ($i = 0; $i < count($paramData['values']); $i++) {
                // Create unique key from Serial + DateTime
                $serial = isset($paramData['serialNumbers'][$i]) ? $paramData['serialNumbers'][$i] : '';
                $dateTime = isset($paramData['timestamps'][$i]) ? $paramData['timestamps'][$i] : '';
                $station = isset($paramData['stationIds'][$i]) ? $paramData['stationIds'][$i] : '';
                $model = isset($paramData['models'][$i]) ? $paramData['models'][$i] : '';
                
                // Use Serial + DateTime as unique identifier
                $sampleKey = $serial . '|' . $dateTime;
                
                if (!isset($allSamples[$sampleKey])) {
                    $allSamples[$sampleKey] = array(
                        'serial' => $serial,
                        'dateTime' => $dateTime,
                        'station' => $station,
                        'model' => $model,
                        'values' => array() // Will store parameter values
                    );
                }
                
                // Store this parameter's value for this sample
                $allSamples[$sampleKey]['values'][$paramKey] = $paramData['values'][$i];
            }
        }
    }
    
    // Sort samples by DateTime
    uasort($allSamples, function($a, $b) {
        return strcmp($a['dateTime'], $b['dateTime']);
    });
    
    // Build CSV data structure
    $csvData = array();
    
    // Create header rows
    $headerRow1 = array('Sample #', 'DateTime', 'Serial Number', 'Station', 'Model');
    $headerRow2 = array('', '', '', '', '');
    $headerRow3 = array('', '', '', '', '');
    $headerRow4 = array('', '', '', '', '');
    
    $paramCount = 0;
    $paramKeys = array(); // Keep track of parameter order
    
    foreach ($sortedParams as $paramKey => $paramData) {
        if (count($paramData['values']) > 1) {
            $paramCount++;
            $paramKeys[] = $paramKey;
            $headerRow1[] = 'Step ' . $paramData['step'] . ': ' . $paramData['name'];
            $headerRow2[] = 'LSL: ' . number_format($paramData['ll'], 4);
            $headerRow3[] = 'USL: ' . number_format($paramData['ul'], 4);
            $headerRow4[] = 'Unit: ' . ($paramData['unit'] ?: 'N/A');
        }
    }
    
    $csvData[] = $headerRow1;
    $csvData[] = $headerRow2;
    $csvData[] = $headerRow3;
    $csvData[] = $headerRow4;
    
    // Build data rows
    $sampleNumber = 1;
    foreach ($allSamples as $sampleKey => $sampleData) {
        $row = array();
        
        $row[] = $sampleNumber++;
        $row[] = $sampleData['dateTime'];
        $row[] = $sampleData['serial'];
        $row[] = $sampleData['station'];
        $row[] = $sampleData['model'];
        
        // Add values for each parameter
        foreach ($paramKeys as $paramKey) {
            if (isset($sampleData['values'][$paramKey])) {
                $value = $sampleData['values'][$paramKey];
                if (is_numeric($value)) {
                    $row[] = number_format($value, 6, '.', '');
                } else {
                    $row[] = $value;
                }
            } else {
                $row[] = ''; // Empty cell if this sample doesn't have this parameter
            }
        }
        
        $csvData[] = $row;
    }
    
    // Debug info
    echo '<div class="warning">';
    echo '<strong>CSV Export Debug Information:</strong><br>';
    echo '• Total unique samples (by Serial+DateTime): ' . count($allSamples) . '<br>';
    echo '• Total parameters with valid data: ' . $paramCount . '<br>';
    echo '• CSV rows (including headers): ' . count($csvData) . '<br>';
    echo '• CSV columns: ' . (count($csvData) > 0 ? count($csvData[0]) : 0) . '<br>';
    echo '<br><strong>Sample count per parameter:</strong><br>';
    echo '<div style="max-height: 150px; overflow-y: auto; font-size: 11px; background: white; padding: 10px; border-radius: 4px;">';
    
    foreach ($sortedParams as $paramKey => $paramData) {
        if (count($paramData['values']) > 1) {
            $sampleCountInExport = 0;
            foreach ($allSamples as $sample) {
                if (isset($sample['values'][$paramKey])) {
                    $sampleCountInExport++;
                }
            }
            echo 'Step ' . $paramData['step'] . ' (' . substr($paramData['name'], 0, 40) . '...): ' . 
                 '<strong>' . $sampleCountInExport . '</strong> samples<br>';
        }
    }
    echo '</div>';
    echo '</div>';
    
    $csvDataJson = json_encode($csvData);
    
    echo '<div class="export-section">';
    echo '<h3 style="margin-bottom: 15px; color: #333;">Export All Data (Wide Format)</h3>';
    echo '<p style="margin-bottom: 15px; color: #666; font-size: 14px;">Data arranged with parameters as columns. Samples matched by Serial Number + DateTime.</p>';
    echo '<form method="POST" style="display: inline;">';
    echo '<input type="hidden" name="csv_data" value=\'' . htmlspecialchars($csvDataJson, ENT_QUOTES) . '\'>';
    echo '<button type="submit" name="export_csv" class="btn-export">Export to CSV (Wide Format)</button>';
    echo '<p style="margin-top: 10px; color: #666; font-size: 13px;">Total rows: ' . (count($csvData) - 4) . ' | Parameters: ' . $paramCount . ' | Columns: ' . (count($csvData) > 0 ? count($csvData[0]) : 0) . '</p>';
    echo '</form>';
    echo '</div>';
}

                        // Sort parameters by step number
                        uksort($parametersData, function($a, $b) {
                            $stepA = intval(explode('|', $a)[0]);
                            $stepB = intval(explode('|', $b)[0]);
                            return $stepA - $stepB;
                        });

                        // Process each parameter
                        $chartIndex = 0;
                        foreach ($parametersData as $paramKey => $paramData) {
                            $values = $paramData['values'];
                            
                            if (count($values) <= 1) {
                                continue;
                            }
                            
                            $chartIndex++;
                            $n = count($values);
                            $mean = array_sum($values) / $n;
                            
                            // Calculate statistics
                            $varianceOverall = 0;
                            foreach ($values as $val) {
                                $varianceOverall += pow($val - $mean, 2);
                            }
                            
                            $stdDevOverall = ($n > 1) ? sqrt($varianceOverall / ($n - 1)) : 0;
                            
                            // Calculate moving ranges
                            $movingRanges = array();
                            for ($i = 1; $i < $n; $i++) {
                                $movingRanges[] = abs($values[$i] - $values[$i-1]);
                            }
                            
                            if (count($movingRanges) > 0) {
                                $meanMR = array_sum($movingRanges) / count($movingRanges);
                                $d2 = 1.128;
                                $stdDevWithin = ($meanMR > 0) ? $meanMR / $d2 : 0;
                            } else {
                                $stdDevWithin = $stdDevOverall;
                            }
                            
                            if ($stdDevWithin == 0 && $stdDevOverall > 0) {
                                $stdDevWithin = $stdDevOverall;
                            } elseif ($stdDevWithin == 0 && $stdDevOverall == 0) {
                                $stdDevWithin = 0.0001;
                                $stdDevOverall = 0.0001;
                            }
                            
                            $lsl = $paramData['ll'];
                            $usl = $paramData['ul'];
                            $target = ($lsl + $usl) / 2;
                            
                            // Calculate capability indices
                            if ($stdDevOverall > 0) {
                                $pp = ($usl - $lsl) / (6 * $stdDevOverall);
                                $ppu = ($usl - $mean) / (3 * $stdDevOverall);
                                $ppl = ($mean - $lsl) / (3 * $stdDevOverall);
                                $ppk = min($ppu, $ppl);
                            } else {
                                $pp = $ppu = $ppl = $ppk = 0;
                            }
                            
                            if ($stdDevWithin > 0) {
                                $cp = ($usl - $lsl) / (6 * $stdDevWithin);
                                $cpu = ($usl - $mean) / (3 * $stdDevWithin);
                                $cpl = ($mean - $lsl) / (3 * $stdDevWithin);
                                $cpk = min($cpu, $cpl);
                                
                                $tau_squared = ($n > 1) ? ($varianceOverall / ($n - 1) + pow($mean - $target, 2)) : pow($mean - $target, 2);
                                $cpm = ($tau_squared > 0) ? (($usl - $lsl) / (6 * sqrt($tau_squared))) : 0;
                            } else {
                                $cp = $cpu = $cpl = $cpk = $cpm = 0;
                            }
                            
                            // Anderson-Darling test
                            $sortedValues = $values;
                            sort($sortedValues);
                            
                            $adStatistic = 0;
                            for ($i = 0; $i < $n; $i++) {
                                $z = ($sortedValues[$i] - $mean) / $stdDevOverall;
                                $phi = normalCDF($z);
                                $phi = max(0.0000001, min(0.9999999, $phi));
                                
                                $z_mirror = ($sortedValues[$n - $i - 1] - $mean) / $stdDevOverall;
                                $phi_mirror = normalCDF($z_mirror);
                                $phi_mirror = max(0.0000001, min(0.9999999, $phi_mirror));
                                
                                $term = (2 * ($i + 1) - 1) * (log($phi) + log(1 - $phi_mirror));
                                $adStatistic += $term;
                            }
                            $adStatistic = -$n - ($adStatistic / $n);
                            $adAdjusted = $adStatistic * (1 + 0.75/$n + 2.25/($n*$n));
                            
                            if ($adAdjusted >= 0.6) {
                                $pValue = exp(1.2937 - 5.709*$adAdjusted + 0.0186*$adAdjusted*$adAdjusted);
                            } else if ($adAdjusted >= 0.34) {
                                $pValue = exp(0.9177 - 4.279*$adAdjusted - 1.38*$adAdjusted*$adAdjusted);
                            } else if ($adAdjusted >= 0.2) {
                                $pValue = 1 - exp(-8.318 + 42.796*$adAdjusted - 59.938*$adAdjusted*$adAdjusted);
                            } else {
                                $pValue = 1 - exp(-13.436 + 101.14*$adAdjusted - 223.73*$adAdjusted*$adAdjusted);
                            }
                            
                            $pValue = max(0.001, min(1, $pValue));
                            
                            // Display parameter section
                            echo '<div class="parameter-section">';
                            echo '<div class="parameter-header">';
                            echo 'Step ' . htmlspecialchars($paramData['step']) . ': ' . htmlspecialchars($paramData['name']);
                            echo ' (n=' . $n . ')';
                            echo '</div>';
                            
                            // Normality test result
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
                            $valuesJson = json_encode($values);
                            
                            echo '<div class="chart-container"><div id="histogram_' . $chartIndex . '"></div></div>';
                            echo '<div class="chart-container"><div id="controlChart_' . $chartIndex . '"></div></div>';
                            echo '<div class="chart-container"><div id="normalPlot_' . $chartIndex . '"></div></div>';
                            
                            // JavaScript for charts
                            echo '<script>
                            (function() {
                            var values = ' . $valuesJson . ';
                            var mean = ' . $mean . ';
                            var stdDevWithin = ' . $stdDevWithin . ';
                            var stdDevOverall = ' . $stdDevOverall . ';
                            var lsl = ' . $lsl . ';
                            var usl = ' . $usl . ';
                            var target = ' . $target . ';
                            var pValue = ' . $pValue . ';
                            var pp = ' . $pp . ';
                            var ppl = ' . $ppl . ';
                            var ppu = ' . $ppu . ';
                            var ppk = ' . $ppk . ';
                            var cp = ' . $cp . ';
                            var cpl = ' . $cpl . ';
                            var cpu = ' . $cpu . ';
                            var cpk = ' . $cpk . ';
                            var cpm = ' . $cpm . ';
                            
                            // Histogram
                            var histTrace = {
                                x: values,
                                type: "histogram",
                                name: "Frequency",
                                nbinsx: 25,
                                marker: {
                                    color: "rgba(102, 126, 234, 0.7)",
                                    line: {color: "rgba(102, 126, 234, 1)", width: 1}
                                }
                            };
                            
                            var xMin = Math.min(...values);
                            var xMax = Math.max(...values);
                            var xRange = [];
                            var normalCurve = [];
                            
                            for (var i = 0; i < 200; i++) {
                                var x = xMin + (xMax - xMin) * i / 199;
                                xRange.push(x);
                                var z = (x - mean) / stdDevOverall;
                                var y = (1 / (stdDevOverall * Math.sqrt(2 * Math.PI))) * Math.exp(-0.5 * z * z);
                                normalCurve.push(y * values.length * (xMax - xMin) / 25);
                            }
                            
                            var normalTrace = {
                                x: xRange,
                                y: normalCurve,
                                type: "scatter",
                                name: "Normal Curve",
                                line: {color: "#e74c3c", width: 3}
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
                                title: "Process Capability Histogram - ' . htmlspecialchars($paramData['name'], ENT_QUOTES) . '",
                                xaxis: {title: "Value (' . $paramData['unit'] . ')"},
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
                                              "Pp = " + pp.toFixed(3) + "<br>" +
                                              "PPL = " + ppl.toFixed(3) + "<br>" +
                                              "PPU = " + ppu.toFixed(3) + "<br>" +
                                              "Ppk = " + ppk.toFixed(3) + "<br>" +
                                              "Cpm = " + cpm.toFixed(3),
                                        showarrow: false,
                                        font: {size: 11, color: "#333"},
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
                                              "Cp = " + cp.toFixed(3) + "<br>" +
                                              "CPL = " + cpl.toFixed(3) + "<br>" +
                                              "CPU = " + cpu.toFixed(3) + "<br>" +
                                              "Cpk = " + cpk.toFixed(3),
                                        showarrow: false,
                                        font: {size: 11, color: "#333"},
                                        align: "left",
                                        bgcolor: "rgba(255, 255, 255, 0.9)",
                                        bordercolor: "#38ef7d",
                                        borderwidth: 2,
                                        borderpad: 8,
                                        xanchor: "right",
                                        yanchor: "top"
                                    },
                                    {
                                        x: 0.5,
                                        y: 0.98,
                                        xref: "paper",
                                        yref: "paper",
                                        text: "<b>Specifications:</b><br>" +
                                              "LSL = " + lsl.toFixed(4) + "<br>" +
                                              "USL = " + usl.toFixed(4) + "<br>" +
                                              "Target = " + target.toFixed(4),
                                        showarrow: false,
                                        font: {size: 11, color: "#333"},
                                        align: "center",
                                        bgcolor: "rgba(255, 255, 255, 0.9)",
                                        bordercolor: "#dc3545",
                                        borderwidth: 2,
                                        borderpad: 8,
                                        xanchor: "center",
                                        yanchor: "top"
                                    }
                                ]
                            };
                            
                            Plotly.newPlot("histogram_' . $chartIndex . '", [histTrace, normalTrace, lslLine, uslLine, meanLine], histLayout);
                            
                            // Control Chart
                            var indices = values.map((v, i) => i + 1);
                            var controlTrace = {
                                x: indices,
                                y: values,
                                type: "scatter",
                                mode: "lines+markers",
                                name: "Individual Values",
                                marker: {color: "#3498db", size: 8, line: {color: "white", width: 1}},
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
                                yaxis: {title: "Value (' . $paramData['unit'] . ')"},
                                showlegend: true,
                                hovermode: "closest"
                            };
                            
                            Plotly.newPlot("controlChart_' . $chartIndex . '", 
                                [controlTrace, meanLineControl, uclLine, lclLine, lslControlLine, uslControlLine], 
                                controlLayout);
                            
                            // Normal Probability Plot
                            var sortedValues = values.slice().sort((a, b) => a - b);
                            var n = values.length;
                            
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
                            
                            var theoreticalQuantiles = [];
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
                                marker: {color: "#9b59b6", size: 8, line: {color: "white", width: 1}}
                            };
                            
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
                            
                            Plotly.newPlot("normalPlot_' . $chartIndex . '", [normalPlotTrace, refLine], normalPlotLayout);
                            })();
                            </script>';
                            
                            echo '</div>';
                        }
                        
                        if (count($parametersData) == 0) {
                            echo '<div class="error">No parameters with valid data found. Please adjust your filters.</div>';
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