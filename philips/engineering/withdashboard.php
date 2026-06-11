<?php
/** Author : Arthit P 2025; Test Engineering
 * PHP Code à¸ªà¸³à¸«à¸£à¸±à¸š Summary FARR Performance by Machine & Slot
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

// à¸£à¸±à¸šà¸„à¹ˆà¸²à¸ˆà¸²à¸ Form
$startDate = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-d');
$endDate = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$startTime = isset($_GET['start_time']) ? $_GET['start_time'] : '08:00';
$endTime = isset($_GET['end_time']) ? $_GET['end_time'] : '20:00';
$machineFilter = isset($_GET['machine_filter']) ? $_GET['machine_filter'] : 'ALL';

// Connect to database
$conn = sqlsrv_connect($serverName, $connectionInfo);
if ($conn === false) {
    die("Connection failed: " . print_r(sqlsrv_errors(), true));
}

// Build query
$sql = "SELECT 
    Station,
    Location,
    COUNT(*) as Total,
    SUM(CASE WHEN xml LIKE '%fail%' THEN 1 ELSE 0 END) as WithError,
    SUM(CASE WHEN xml NOT LIKE '%fail%' THEN 1 ELSE 0 END) as OK
FROM DB_Spring_Testshill
WHERE xml IS NOT NULL 
AND xml LIKE '%Device parameter%'
AND xml LIKE '%PCA Serial Number%'
AND dtime_stamp >= ? 
AND dtime_stamp <= ?";

if ($machineFilter != 'ALL') {
    $sql .= " AND Station = ?";
}

$sql .= " GROUP BY Station, Location
ORDER BY Station, Location";

// Prepare parameters
$params = array(
    $startDate . ' ' . $startTime . ':00',
    $endDate . ' ' . $endTime . ':59'
);

if ($machineFilter != 'ALL') {
    $params[] = $machineFilter;
}
$stmt = sqlsrv_query($conn, $sql, $params);

if ($stmt === false) {
    die("Query failed: " . print_r(sqlsrv_errors(), true));
}

// Organize data by machine and slot
$machineData = array(
    '025DS1FARR01' => array(),
    '025DS1FARR02' => array()
);

$totalStats = array(
    'Total' => 0,
    'OK' => 0,
    'WithError' => 0
);

while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
    $machine = $row['Station'];
    $slot = $row['Location'];
    
    if (isset($machineData[$machine])) {
        $machineData[$machine][$slot] = array(
            'Total' => $row['Total'],
            'OK' => $row['OK'],
            'WithError' => $row['WithError']
        );
        
        $totalStats['Total'] += $row['Total'];
        $totalStats['OK'] += $row['OK'];
        $totalStats['WithError'] += $row['WithError'];
    }
}

sqlsrv_free_stmt($stmt);
sqlsrv_close($conn);

// Calculate overall pass rate
$overallPassRate = $totalStats['Total'] > 0 
    ? round(($totalStats['OK'] / $totalStats['Total']) * 100, 2) 
    : 0;
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FARR Summary Dashboard</title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/3.9.1/chart.min.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body { 
            font-family: Arial, sans-serif; 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px;
            min-height: 100vh;
        }
        
        .container {
            max-width: 1600px;
            margin: 0 auto;
        }
        
        .header {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        
        .header h1 {
            color: #2c3e50;
            margin-bottom: 10px;
        }
        
        .filter-section {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        
        .form-row {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            align-items: end;
        }
        
        .form-group {
            display: flex;
            flex-direction: column;
        }
        
        .form-group label {
            margin-bottom: 5px;
            font-weight: bold;
            color: #333;
            font-size: 14px;
        }
        
        .form-group input, .form-group select {
            padding: 8px 12px;
            border: 2px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
            transition: border-color 0.3s;
        }
        
        .form-group input:focus, .form-group select:focus {
            outline: none;
            border-color: #667eea;
        }
        
        .btn {
            padding: 10px 20px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
            font-weight: bold;
            transition: background 0.3s;
        }
        
        .btn:hover {
            background: #5568d3;
        }
        
        .btn-secondary {
            background: #6c757d;
        }
        
        .btn-secondary:hover {
            background: #545b62;
        }
        
        .stats-overview {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            text-align: center;
        }
        
        .stat-card h3 {
            color: #666;
            font-size: 14px;
            margin-bottom: 10px;
            text-transform: uppercase;
        }
        
        .stat-card .number {
            font-size: 36px;
            font-weight: bold;
            margin-bottom: 5px;
        }
        
        .stat-card.total .number { color: #3498db; }
        .stat-card.ok .number { color: #27ae60; }
        .stat-card.error .number { color: #e74c3c; }
        .stat-card.rate .number { color: #f39c12; }
        
        .machines-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(700px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .machine-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        
        .machine-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 3px solid #667eea;
        }
        
        .machine-header h2 {
            color: #2c3e50;
            font-size: 24px;
        }
        
        .machine-stats {
            font-size: 14px;
            color: #666;
        }
        
        .slots-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
        }
        
        .slot-box {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            border-left: 4px solid #ddd;
            transition: all 0.3s;
        }
        
        .slot-box:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.15);
        }
        
        .slot-box.has-data {
            border-left-color: #3498db;
        }
        
        .slot-box.excellent {
            border-left-color: #27ae60;
            background: #e8f8f5;
        }
        
        .slot-box.good {
            border-left-color: #f39c12;
            background: #fef5e7;
        }
        
        .slot-box.poor {
            border-left-color: #e74c3c;
            background: #fadbd8;
        }
        
        .slot-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }
        
        .slot-number {
            font-weight: bold;
            font-size: 16px;
            color: #2c3e50;
        }
        
        .slot-total {
            background: #667eea;
            color: white;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: bold;
        }
        
        .slot-stats {
            display: flex;
            justify-content: space-between;
            margin-top: 8px;
            font-size: 13px;
        }
        
        .stat-ok {
            color: #27ae60;
            font-weight: bold;
        }
        
        .stat-error {
            color: #e74c3c;
            font-weight: bold;
        }
        
        .empty-slot {
            text-align: center;
            color: #999;
            font-style: italic;
            padding: 20px 0;
        }
        
        .chart-container {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        
        .chart-container h3 {
            margin-bottom: 20px;
            color: #2c3e50;
        }
        
        @media (max-width: 768px) {
            .slots-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .machines-container {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>í ½í´§ FARR Performance Summary Dashboard</h1>
            <p style="color: #666; margin-top: 5px;">Real-time monitoring of FARR01 & FARR02 slot performance</p>
        </div>
        
        <div class="filter-section">
            <form method="GET" action="" id="filterForm">
                <div class="form-row">
                    <div class="form-group">
                        <label for="machine_filter">Machine:</label>
                        <select id="machine_filter" name="machine_filter">
                            <option value="ALL" <?php echo $machineFilter == 'ALL' ? 'selected' : ''; ?>>All Machines</option>
                            <option value="025DS1FARR01" <?php echo $machineFilter == '025DS1FARR01' ? 'selected' : ''; ?>>025DS1FARR01</option>
                            <option value="025DS1FARR02" <?php echo $machineFilter == '025DS1FARR02' ? 'selected' : ''; ?>>025DS1FARR02</option>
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
                    
                    <button type="submit" class="btn">Update</button>
                    <button type="button" class="btn btn-secondary" onclick="setToday()">Today</button>
                    <a href="farr_log_viewer.php" class="btn btn-secondary" style="text-decoration: none; display: inline-block;">Detail View</a>
                </div>
            </form>
        </div>
        
        <div class="stats-overview">
            <div class="stat-card total">
                <h3>Total Tests</h3>
                <div class="number"><?php echo number_format($totalStats['Total']); ?></div>
            </div>
            
            <div class="stat-card ok">
                <h3>OK Tests</h3>
                <div class="number"><?php echo number_format($totalStats['OK']); ?></div>
            </div>
            
            <div class="stat-card error">
                <h3>With Errors</h3>
                <div class="number"><?php echo number_format($totalStats['WithError']); ?></div>
            </div>
            
            <div class="stat-card rate">
                <h3>Pass Rate</h3>
                <div class="number"><?php echo $overallPassRate; ?>%</div>
            </div>
        </div>
        
        <div class="machines-container">
            <?php foreach ($machineData as $machine => $slots): ?>
                <?php if ($machineFilter == 'ALL' || $machineFilter == $machine): ?>
                    <?php
                    // Calculate machine totals
                    $machineTotal = 0;
                    $machineOK = 0;
                    $machineError = 0;
                    
                    foreach ($slots as $slotData) {
                        $machineTotal += $slotData['Total'];
                        $machineOK += $slotData['OK'];
                        $machineError += $slotData['WithError'];
                    }
                    
                    $machinePassRate = $machineTotal > 0 
                        ? round(($machineOK / $machineTotal) * 100, 2) 
                        : 0;
                    ?>
                    
                    <div class="machine-card">
                        <div class="machine-header">
                            <h2><?php echo $machine; ?></h2>
                            <div class="machine-stats">
                                <strong>Total: <?php echo $machineTotal; ?></strong> | 
                                <span style="color: #27ae60;">OK: <?php echo $machineOK; ?></span> | 
                                <span style="color: #e74c3c;">Error: <?php echo $machineError; ?></span> | 
                                <span style="color: #f39c12;">Pass Rate: <?php echo $machinePassRate; ?>%</span>
                            </div>
                        </div>
                        
                        <div class="slots-grid">
                            <?php for ($slot = 1; $slot <= 12; $slot++): ?>
                                <?php
                                $slotData = isset($slots[$slot]) ? $slots[$slot] : null;
                                $slotClass = 'slot-box';
                                
                                if ($slotData) {
                                    $slotPassRate = $slotData['Total'] > 0 
                                        ? round(($slotData['OK'] / $slotData['Total']) * 100, 2) 
                                        : 0;
                                    
                                    if ($slotPassRate >= 95) {
                                        $slotClass .= ' excellent';
                                    } elseif ($slotPassRate >= 85) {
                                        $slotClass .= ' good';
                                    } else {
                                        $slotClass .= ' poor';
                                    }
                                    $slotClass .= ' has-data';
                                }
                                ?>
                                
                                <div class="<?php echo $slotClass; ?>">
                                    <div class="slot-header">
                                        <span class="slot-number">Slot <?php echo $slot; ?></span>
                                        <?php if ($slotData): ?>
                                            <span class="slot-total"><?php echo $slotData['Total']; ?></span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <?php if ($slotData): ?>
                                        <div class="slot-stats">
                                            <span class="stat-ok">âœ“ <?php echo $slotData['OK']; ?></span>
                                            <span class="stat-error">âœ— <?php echo $slotData['WithError']; ?></span>
                                        </div>
                                        <div style="margin-top: 5px; font-size: 12px; color: #666; text-align: center;">
                                            <?php echo $slotPassRate; ?>% Pass
                                        </div>
                                    <?php else: ?>
                                        <div class="empty-slot">No Data</div>
                                    <?php endif; ?>
                                </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        
        <?php if ($machineFilter == 'ALL'): ?>
        <div class="chart-container">
            <h3>í ½í³Š Machine Comparison Chart</h3>
            <canvas id="comparisonChart" height="80"></canvas>
        </div>
        <?php endif; ?>
    </div>

    <script>
        function setToday() {
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('start_date').value = today;
            document.getElementById('end_date').value = today;
            document.getElementById('start_time').value = '08:00';
            document.getElementById('end_time').value = '20:00';
            document.getElementById('filterForm').submit();
        }
        
        <?php if ($machineFilter == 'ALL'): ?>
        // Create comparison chart
        const ctx = document.getElementById('comparisonChart').getContext('2d');
        
        <?php
        $farr01Data = array('Total' => 0, 'OK' => 0, 'WithError' => 0);
        $farr02Data = array('Total' => 0, 'OK' => 0, 'WithError' => 0);
        
        foreach ($machineData['025DS1FARR01'] as $slotData) {
            $farr01Data['Total'] += $slotData['Total'];
            $farr01Data['OK'] += $slotData['OK'];
            $farr01Data['WithError'] += $slotData['WithError'];
        }
        
        foreach ($machineData['025DS1FARR02'] as $slotData) {
            $farr02Data['Total'] += $slotData['Total'];
            $farr02Data['OK'] += $slotData['OK'];
            $farr02Data['WithError'] += $slotData['WithError'];
        }
        ?>
        
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: ['025DS1FARR01', '025DS1FARR02'],
                datasets: [
                    {
                        label: 'OK Tests',
                        data: [<?php echo $farr01Data['OK']; ?>, <?php echo $farr02Data['OK']; ?>],
                        backgroundColor: 'rgba(39, 174, 96, 0.8)',
                        borderColor: 'rgba(39, 174, 96, 1)',
                        borderWidth: 2
                    },
                    {
                        label: 'With Errors',
                        data: [<?php echo $farr01Data['WithError']; ?>, <?php echo $farr02Data['WithError']; ?>],
                        backgroundColor: 'rgba(231, 76, 60, 0.8)',
                        borderColor: 'rgba(231, 76, 60, 1)',
                        borderWidth: 2
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        position: 'top',
                    },
                    title: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 10
                        }
                    }
                }
            }
        });
        <?php endif; ?>
    </script>
</body>
</html>