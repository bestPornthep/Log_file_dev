<?php
session_start();

// Check if data exists in session
if (!isset($_SESSION['csv_data']) || !isset($_SESSION['csv_summary'])) {
    die('No data available for export. Please run the analysis first.');
}

$data = $_SESSION['csv_data'];
$summary = $_SESSION['csv_summary'];

// Generate filename with timestamp
$filename = 'Cpk_Analysis_' . 
            preg_replace('/[^A-Za-z0-9_]/', '_', $summary['model']) . '_' .
            preg_replace('/[^A-Za-z0-9_]/', '_', $summary['test_name']) . '_' .
            date('Ymd_His') . '.csv';

// Set headers for CSV download
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

// Create output stream
$output = fopen('php://output', 'w');

// Add BOM for UTF-8 (helps Excel recognize UTF-8)
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// Write summary information
fputcsv($output, array('Cpk Analysis Export'));
fputcsv($output, array('Generated', date('Y-m-d H:i:s')));
fputcsv($output, array(''));
fputcsv($output, array('Analysis Parameters'));
fputcsv($output, array('Model', $summary['model']));
fputcsv($output, array('Test Name', $summary['test_name']));
fputcsv($output, array('Step Number', $summary['step_number']));
fputcsv($output, array('Test Type', $summary['type']));
fputcsv($output, array('Unit', $summary['unit']));
fputcsv($output, array('LSL', $summary['lsl']));
fputcsv($output, array('USL', $summary['usl']));
fputcsv($output, array('Start Date', $summary['start_date']));
fputcsv($output, array('End Date', $summary['end_date']));
fputcsv($output, array('Total Samples', count($data)));
fputcsv($output, array(''));

// Write column headers
fputcsv($output, array(
    'Timestamp',
    'Station ID',
    'Model',
    'Step Number',
    'Step Name',
    'Measured Value',
    'LSL',
    'USL',
    'Unit',
    'Test Type',
    'Within Spec',
    'Deviation from Target'
));

// Calculate target for deviation
$target = ($summary['lsl'] + $summary['usl']) / 2;

// Write data rows
foreach ($data as $row) {
    $withinSpec = ($row['value'] >= $row['lsl'] && $row['value'] <= $row['usl']) ? 'YES' : 'NO';
    $deviation = $row['value'] - $target;
    
    fputcsv($output, array(
        $row['timestamp'],
        $row['station_id'],
        $row['model'],
        $row['step_number'],
        $row['step_name'],
        $row['value'],
        $row['lsl'],
        $row['usl'],
        $row['unit'],
        $row['type'],
        $withinSpec,
        number_format($deviation, 6)
    ));
}

fclose($output);
exit();
?>