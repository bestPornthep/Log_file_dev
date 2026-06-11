<?php
/** Author : Arthit P 2025; Test Engineering */
$serverName = "nts3117";
$connectionInfo = array("Database" => "KETL_Philips_FCT", "UID" => "Philips_FCT", "PWD" => "KETL#Philps_FCT_01!", "CharacterSet" => "UTF-8", "ReturnDatesAsStrings" => true);

$serialPattern = isset($_GET['serial_pattern']) ? $_GET['serial_pattern'] : '';
$pnPattern = isset($_GET['pn_pattern']) ? $_GET['pn_pattern'] : '';
$startDate = isset($_GET['start_date']) ? $_GET['start_date'] : '';
$endDate = isset($_GET['end_date']) ? $_GET['end_date'] : '';
$startTime = isset($_GET['start_time']) ? $_GET['start_time'] : '08:00';
$endTime = isset($_GET['end_time']) ? $_GET['end_time'] : '20:00';
$statusFilter = isset($_GET['status_filter']) ? $_GET['status_filter'] : '';
$testerFilter = isset($_GET['tester_filter']) ? $_GET['tester_filter'] : '';
$showResults = !empty($serialPattern) || !empty($pnPattern) || !empty($startDate) || !empty($endDate) || !empty($statusFilter) || !empty($testerFilter);

function buildQuery($s, $p, $sd, $ed, $st, $tf = '', $stm = '08:00', $etm = '20:00') {
    $sql = "SELECT TOP (2000) record_input_id, Material, Serial, dtime_stamp, QualityReport,
                CAST(QualityReport AS XML).value('(//*[local-name()=\"TestSystemPartNumber\"])[1]', 'VARCHAR(50)') AS testerID,
                CAST(QualityReport AS XML).value('(//*[local-name()=\"TestSoftwareName\"])[1]', 'VARCHAR(150)') AS softwareName,
                CAST(QualityReport AS XML).value('(//*[local-name()=\"TestSoftwareRevision\"])[1]', 'VARCHAR(50)') AS softwareRev,
                CAST(QualityReport AS XML).value('(//*[local-name()=\"Status\"])[1]', 'VARCHAR(50)') AS status_value,
                CAST(QualityReport AS XML).value('(//*[local-name()=\"DefectTypeText\"])[1]', 'VARCHAR(255)') AS defect_type_text
            FROM Raw_Input_Complete_Record WHERE Serial not like '' AND QualityReport IS NOT NULL";
    $c = array();
    if (!empty($s)) $c[] = "Serial LIKE '$s'";
    if (!empty($p)) $c[] = "Material LIKE '$p'";
    if (!empty($sd)) $c[] = "dtime_stamp >= '$sd $stm:00'";
    if (!empty($ed)) $c[] = "dtime_stamp <= '$ed $etm:59'";
    if (!empty($st)) $c[] = "CAST(QualityReport AS XML).value('(//*[local-name()=\"Status\"])[1]', 'VARCHAR(50)') = '$st'";
    if (!empty($tf)) $c[] = "CAST(QualityReport AS XML).value('(//*[local-name()=\"TestSystemPartNumber\"])[1]', 'VARCHAR(50)') LIKE '$tf%'";
    if (!empty($c)) $sql .= " AND " . implode(" AND ", $c);
    return $sql . " ORDER BY dtime_stamp ASC";
}

function getTesterName($v) {
    $m = array('3100709'=>'AIO','3101078'=>'SOUND TEST','3101071'=>'POST TEST','3101070'=>'HUMIDIFIER TEST','3100688'=>'CAT M1 MODEM');
    return $m[$v] ?? $v;
}

function getPartNumberColor($pn, $all, $base = 200) {
    $i = array_search($pn, $all);
    $h = ($base + ($i * 360 / max(count($all), 1))) % 360;
    return ['background' => "hsla($h, 70%, 50%, 0.8)", 'border' => "hsla($h, 70%, 40%, 1)"];
}

$results = array();
if ($showResults) {
    $conn = sqlsrv_connect($serverName, $connectionInfo);
    if ($conn) {
        $sql = buildQuery($serialPattern, $pnPattern, $startDate, $endDate, $statusFilter, $testerFilter, $startTime, $endTime);
        $stmt = sqlsrv_query($conn, $sql);
        if ($stmt) {
            while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) $results[] = $row;
            sqlsrv_free_stmt($stmt);
        }
        sqlsrv_close($conn);
    }
}

// Process data
$passCount = $failCount = 0;
$defectTypes = $dailyStats = $partNumberStats = $allPartNumbers = array();
foreach ($results as $row) {
    if ($row['status_value'] == 'PASS') $passCount++;
    elseif ($row['status_value'] == 'FAIL') {
        $failCount++;
        if (!empty($row['defect_type_text'])) 
            $defectTypes[$row['defect_type_text']] = ($defectTypes[$row['defect_type_text']] ?? 0) + 1;
    }
    $pn = $row['Material'] ?? 'Unknown';
    if (!in_array($pn, $allPartNumbers)) $allPartNumbers[] = $pn;
    if (!isset($partNumberStats[$pn])) $partNumberStats[$pn] = ['PASS' => 0, 'FAIL' => 0];
    if ($row['status_value'] == 'PASS') $partNumberStats[$pn]['PASS']++;
    elseif ($row['status_value'] == 'FAIL') $partNumberStats[$pn]['FAIL']++;
    if (!empty($row['dtime_stamp'])) {
        $d = date('Y-m-d', strtotime($row['dtime_stamp']));
        if (!isset($dailyStats[$d])) $dailyStats[$d] = array();
        if (!isset($dailyStats[$d][$pn])) $dailyStats[$d][$pn] = ['PASS' => 0, 'FAIL' => 0];
        if ($row['status_value'] == 'PASS') $dailyStats[$d][$pn]['PASS']++;
        elseif ($row['status_value'] == 'FAIL') $dailyStats[$d][$pn]['FAIL']++;
    }
}
ksort($dailyStats);
$totalCount = count($results);
$passRate = $totalCount > 0 ? round(($passCount / $totalCount) * 100, 2) : 0;
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Quality Report Search</title>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/3.9.1/chart.min.js"></script>
<style>
body{font-family:Arial,sans-serif;margin:20px;background:#f5f5f5}
.container{max-width:1200px;margin:0 auto;background:white;padding:20px;border-radius:8px;box-shadow:0 2px 10px rgba(0,0,0,0.1)}
.progress-overlay{display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.7);z-index:9999;justify-content:center;align-items:center}
.progress-container{background:white;padding:30px;border-radius:10px;box-shadow:0 4px 20px rgba(0,0,0,0.3);min-width:400px;text-align:center}
.progress-title{font-size:18px;font-weight:bold;color:#333;margin-bottom:20px}
.progress-bar-wrapper{width:100%;height:30px;background:#f0f0f0;border-radius:15px;overflow:hidden}
.progress-bar{height:100%;background:linear-gradient(90deg,#007cba,#00a8e8);border-radius:15px;transition:width .3s;position:relative;overflow:hidden}
.progress-bar::after{content:'';position:absolute;top:0;left:0;right:0;bottom:0;background:linear-gradient(90deg,transparent,rgba(255,255,255,0.3),transparent);animation:shimmer 1.5s infinite}
@keyframes shimmer{0%{transform:translateX(-100%)}100%{transform:translateX(100%)}}
.progress-text{margin-top:15px;font-size:14px;color:#666}
.progress-percentage{font-size:24px;font-weight:bold;color:#007cba;margin:10px 0}
.spinner{display:inline-block;width:20px;height:20px;border:3px solid #f0f0f0;border-top:3px solid #007cba;border-radius:50%;animation:spin 1s linear infinite;margin-right:10px}
@keyframes spin{0%{transform:rotate(0)}100%{transform:rotate(360deg)}}
.header-container{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:20px;flex-wrap:wrap}
.logo-container{text-align:center;margin-left:20px}
.logo-container img{height:60px;margin-bottom:5px;max-width:200px}
.logo-text{font-size:12px;color:#666;font-weight:bold}
.form-container{background:#f9f9f9;padding:20px;margin:20px 0;border-radius:5px;border:1px solid #ddd}
.form-row{display:flex;flex-wrap:wrap;gap:20px;align-items:end;margin-bottom:15px}
.form-group{display:flex;flex-direction:column}
.form-group label{margin-bottom:5px;font-weight:bold;color:#333}
.form-group input{padding:8px;border:1px solid #ddd;border-radius:4px;font-size:14px}
.form-group input[type="text"]{width:250px}
.form-group input[type="date"]{width:150px}
.form-group input[type="time"]{width:100px}
.btn{padding:10px 20px;background:#007cba;color:white;border:none;border-radius:4px;cursor:pointer;font-size:14px;text-decoration:none;display:inline-block}
.btn:hover{background:#005a8b}
.btn-secondary{background:#6c757d}
.btn-secondary:hover{background:#545b62}
table{width:100%;border-collapse:collapse;margin:20px 0;font-size:14px}
th,td{border:1px solid #ddd;padding:8px;text-align:left}
th{background:#f0f0f0;font-weight:bold;position:sticky;top:0}
.pass{color:#28a745;font-weight:bold}
.fail{color:#dc3545;font-weight:bold}
.stats-container{display:flex;gap:20px;margin:20px 0;flex-wrap:wrap}
.stat-box{background:#f8f9fa;padding:15px;border-radius:5px;border-left:4px solid #007cba;flex:1;min-width:150px}
.stat-box h4{margin:0 0 10px 0;color:#333}
.stat-number{font-size:24px;font-weight:bold;color:#007cba}
.search-info{background:#e9ecef;padding:10px;border-radius:5px;margin:10px 0;font-size:14px}
.chart-container{background:#f8f9fa;padding:20px;border-radius:8px;margin:20px 0;border:1px solid #ddd}
.chart-wrapper{position:relative;height:400px;margin-top:15px}
.chart-title{font-size:18px;font-weight:bold;color:#333;margin-bottom:10px;text-align:center}
.chart-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(600px,1fr));gap:20px;margin:20px 0}
.no-results{text-align:center;color:#666;font-style:italic;padding:40px}
.part-number-legend{background:#f8f9fa;padding:15px;border-radius:5px;margin:10px 0;border:1px solid #ddd}
.legend-item{display:inline-block;margin:5px 10px;padding:5px 10px;border-radius:3px;font-size:12px;font-weight:bold}
.pn-summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:15px;margin:20px 0}
.defect-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin:20px 0}
</style>
</head>
<body>
<div class="progress-overlay" id="progressOverlay">
<div class="progress-container">
<div class="progress-title"><span class="spinner"></span>กำลังค้นหาข้อมูล...</div>
<div class="progress-bar-wrapper"><div class="progress-bar" id="progressBar" style="width:0%"></div></div>
<div class="progress-percentage" id="progressPercentage">0%</div>
<div class="progress-text" id="progressText">กำลังเชื่อมต่อฐานข้อมูล...</div>
</div>
</div>
<div class="container">
<div class="header-container">
<h1>PHILIPS HLA TEST INFORMATION REPORT</h1>
<div class="logo-container">
<img src="../esd/images/kimball_logo.jpg" alt="Kimball Electronics">
<div class="logo-text">KETL TEST ENGINEERING</div>
</div>
</div>
<div class="form-container">
<h3>Search Parameters</h3>
<form method="GET" id="searchForm">
<div class="form-row">
<div class="form-group">
<label for="serial_pattern">Serial Pattern:</label>
<input type="text" id="serial_pattern" name="serial_pattern" value="<?=htmlspecialchars($serialPattern)?>" placeholder="เช่น D1802011806C44">
</div>
<div class="form-group">
<label for="pn_pattern">Part Number:</label>
<input type="text" id="pn_pattern" name="pn_pattern" value="<?=htmlspecialchars($pnPattern)?>" placeholder="เช่น CAX521T12C">
</div>
<div class="form-group">
<label for="start_date">Start Date:</label>
<input type="date" id="start_date" name="start_date" value="<?=htmlspecialchars($startDate)?>">
</div>
<div class="form-group">
<label for="start_time">Start Time:</label>
<input type="time" id="start_time" name="start_time" value="<?=htmlspecialchars($startTime)?>">
</div>
<div class="form-group">
<label for="end_date">End Date:</label>
<input type="date" id="end_date" name="end_date" value="<?=htmlspecialchars($endDate)?>">
</div>
<div class="form-group">
<label for="end_time">End Time:</label>
<input type="time" id="end_time" name="end_time" value="<?=htmlspecialchars($endTime)?>">
</div>
<div class="form-group">
<label for="tester_filter">Test Station:</label>
<select id="tester_filter" name="tester_filter" style="padding:8px;border:1px solid #ddd;border-radius:4px;font-size:14px;width:180px">
<option value="">ALL</option>
<option value="3100709"<?=$testerFilter=='3100709'?' selected':''?>>AIO</option>
<option value="3101078"<?=$testerFilter=='3101078'?' selected':''?>>SOUND TEST</option>
<option value="3101071"<?=$testerFilter=='3101071'?' selected':''?>>POST TEST</option>
<option value="3101070"<?=$testerFilter=='3101070'?' selected':''?>>HUMIDIFIER TEST</option>
<option value="3100688"<?=$testerFilter=='3100688'?' selected':''?>>CAT M1 MODEM</option>
</select>
</div>
<div class="form-group">
<button type="submit" class="btn">Search</button>
</div>
</div>
<div class="form-row">
<button type="button" class="btn btn-secondary" onclick="clearForm()">Clear</button>
<button type="button" class="btn btn-secondary" onclick="setToday()">Today</button>
<button type="button" class="btn btn-secondary" onclick="setThisWeek()">This Week</button>
<button type="button" class="btn btn-secondary" onclick="setThisMonth()">This Month</button>
</div>
</form>
</div>
<?php if($showResults):?>
<div class="search-info"><strong>Search Criteria:</strong>
<?php if($serialPattern):?>Serial: <code><?=htmlspecialchars($serialPattern)?></code><?php endif?>
<?php if($pnPattern):?>Part Number: <code><?=htmlspecialchars($pnPattern)?></code><?php endif?>
<?php if($startDate):?>From: <code><?=htmlspecialchars($startDate.' '.$startTime)?></code><?php endif?>
<?php if($endDate):?>To: <code><?=htmlspecialchars($endDate.' '.$endTime)?></code><?php endif?>
<?php if($testerFilter):?>Test Station: <code><?=htmlspecialchars(getTesterName($testerFilter))?></code><?php endif?>
</div>
<?php if(!empty($results)):?>
<div class="stats-container">
<div class="stat-box"><h4>Total Records</h4><div class="stat-number"><?=$totalCount?></div></div>
<div class="stat-box"><h4>PASS</h4><div class="stat-number" style="color:#28a745"><?=$passCount?></div><small><?=$passRate?>%</small></div>
<div class="stat-box"><h4>FAIL</h4><div class="stat-number" style="color:#dc3545"><?=$failCount?></div><small><?=round(100-$passRate,2)?>%</small></div>
<div class="stat-box"><h4>Part Numbers</h4><div class="stat-number"><?=count($allPartNumbers)?></div><small>unique types</small></div>
<?php if(!empty($defectTypes)):?>
<div class="stat-box"><h4>Defect Types</h4><div class="stat-number"><?=count($defectTypes)?></div><small>unique types</small></div>
<?php endif?>
</div>
<?php if(count($allPartNumbers)>1):?>
<div class="part-number-legend"><strong>Part Number Color Legend:</strong><br>
<?php foreach($allPartNumbers as $pn):$colors=getPartNumberColor($pn,$allPartNumbers)?>
<span class="legend-item" style="background:<?=$colors['background']?>;color:white"><?=htmlspecialchars($pn)?></span>
<?php endforeach?>
</div>
<?php endif?>
<div class="chart-grid">
<div class="chart-container">
<div class="chart-title">Overall PASS/FAIL Distribution</div>
<div class="chart-wrapper" style="height:300px"><canvas id="pieChart"></canvas></div>
</div>
<?php if(count($allPartNumbers)>1):?>
<div class="chart-container">
<div class="chart-title">Part Number Distribution</div>
<div class="chart-wrapper" style="height:300px"><canvas id="partNumberChart"></canvas></div>
</div>
<?php endif?>
</div>
<?php if(count($dailyStats)>0):?>
<div class="chart-container">
<div class="chart-title">Daily Analysis</div>
<div class="chart-wrapper"><canvas id="dailyChart"></canvas></div>
</div>
<?php endif?>
<h2>Search Results (<?=$totalCount?> records)</h2>
<div style="overflow-x:auto">
<table>
<thead><tr><th>No.</th><th>Serial</th><th>Part Number</th><th>Tester ID</th><th>Software</th><th>Version</th><th>Date Time</th><th>Status</th><th>Defect</th></tr></thead>
<tbody>
<?php $n=1;foreach($results as $row):?>
<tr>
<td><?=$n++?></td>
<td><strong><?=htmlspecialchars($row['Serial'])?></strong></td>
<td><?=htmlspecialchars($row['Material'])?></td>
<td><?=htmlspecialchars($row['testerID'])?></td>
<td><?=htmlspecialchars($row['softwareName'])?></td>
<td><?=htmlspecialchars($row['softwareRev'])?></td>
<td><?=htmlspecialchars($row['dtime_stamp'])?></td>
<td><span class="<?=strtolower($row['status_value'])?>"><?=htmlspecialchars($row['status_value'])?></span></td>
<td><?=htmlspecialchars($row['defect_type_text']??'N/A')?></td>
</tr>
<?php endforeach?>
</tbody>
</table>
</div>
<?php if(count($partNumberStats)>1):?>
<h3>Part Number Performance Summary</h3>
<div class="pn-summary">
<?php foreach($partNumberStats as $pn=>$stats):
$total=$stats['PASS']+$stats['FAIL'];
$pr=$total>0?round(($stats['PASS']/$total)*100,2):0;
$colors=getPartNumberColor($pn,$allPartNumbers);
?>
<div class="stat-box" style="border-left-color:<?=$colors['border']?>">
<h4 style="color:<?=$colors['border']?>"><?=htmlspecialchars($pn)?></h4>
<div style="display:flex;justify-content:space-between;margin:5px 0">
<span>Total: <strong><?=$total?></strong></span>
<span>Yield: <strong style="color:<?=$pr>=95?'#28a745':($pr>=90?'#ffc107':'#dc3545')?>"><?=$pr?>%</strong></span>
</div>
<div style="display:flex;justify-content:space-between;font-size:14px">
<span style="color:#28a745">PASS: <?=$stats['PASS']?></span>
<span style="color:#dc3545">FAIL: <?=$stats['FAIL']?></span>
</div>
</div>
<?php endforeach?>
</div>
<?php endif?>
<?php if(!empty($defectTypes)):?>
<h3>Defect Type Distribution</h3>
<div class="defect-grid">
<?php foreach($defectTypes as $type=>$count):?>
<div class="stat-box" style="border-left-color:#dc3545">
<strong><?=htmlspecialchars($type)?></strong><br>
<span style="font-size:18px;color:#dc3545"><?=$count?> records</span>
</div>
<?php endforeach?>
</div>
<?php endif?>
<script>
const pc=<?=$passCount?>,fc=<?=$failCount?>,tc=<?=$totalCount?>,pr=<?=$passRate?>;
const pnd=<?=json_encode($partNumberStats)?>,apn=<?=json_encode($allPartNumbers)?>,dd=<?=json_encode($dailyStats)?>;
new Chart(document.getElementById('pieChart'),{type:'pie',data:{labels:[`PASS (${pr}%)`,`FAIL (${(100-pr).toFixed(2)}%)`],datasets:[{data:[pc,fc],backgroundColor:['rgba(40,167,69,0.8)','rgba(220,53,69,0.8)'],borderWidth:2}]},options:{responsive:true,maintainAspectRatio:false,plugins:{title:{display:true,text:`Overall Yield: ${pr}%`,font:{size:16,weight:'bold'},color:pr>=95?'#28a745':(pr>=90?'#ffc107':'#dc3545')},legend:{position:'right'}}}});
<?php if(count($allPartNumbers)>1):?>
const pnl=[],pnv=[],pnc=[];
apn.forEach((p,i)=>{const h=(200+(i*360/apn.length))%360;const pa=pnd[p].PASS||0,fa=pnd[p].FAIL||0,t=pa+fa,y=t>0?(pa/t*100).toFixed(1):0;pnl.push(`${p} (${y}%)`);pnv.push(t);pnc.push(`hsla(${h},70%,50%,0.8)`)});
new Chart(document.getElementById('partNumberChart'),{type:'doughnut',data:{labels:pnl,datasets:[{data:pnv,backgroundColor:pnc,borderWidth:2}]},options:{responsive:true,maintainAspectRatio:false,plugins:{title:{display:true,text:'Part Number Distribution',font:{size:16,weight:'bold'}},legend:{position:'right'}}}});
<?php endif?>
<?php if(count($dailyStats)>0):?>
const dl=Object.keys(dd),ds=[];
apn.forEach((p,i)=>{const h=(200+(i*360/apn.length))%360;const pd=dl.map(d=>(dd[d][p]||{PASS:0}).PASS||0);const fd=dl.map(d=>(dd[d][p]||{FAIL:0}).FAIL||0);if(pd.some(v=>v>0)||fd.some(v=>v>0)){ds.push({label:p+' (PASS)',data:pd,backgroundColor:`hsla(${h},70%,50%,0.7)`,stack:p});ds.push({label:p+' (FAIL)',data:fd,backgroundColor:`hsla(${h},70%,50%,0.4)`,stack:p})}});
if(ds.length>0)new Chart(document.getElementById('dailyChart'),{type:'bar',data:{labels:dl.map(d=>new Date(d).toLocaleDateString('en-US',{month:'short',day:'numeric'})),datasets:ds},options:{responsive:true,maintainAspectRatio:false,scales:{x:{stacked:true},y:{stacked:true,beginAtZero:true}},plugins:{legend:{position:'top',labels:{font:{size:10}}}}}});
<?php endif?>
</script>
<?php else:?>
<div class="no-results"><h3>No Results Found</h3><p>ไม่พบข้อมูลที่ตรงกับเงื่อนไขการค้นหา</p></div>
<?php endif;endif?>
</div>
<script>
function showProgress(){document.getElementById('progressOverlay').style.display='flex';const s=[{p:20,m:'กำลังเชื่อมต่อ...'},{p:40,m:'สร้าง Query...'},{p:60,m:'ค้นหาข้อมูล...'},{p:80,m:'ประมวลผล...'},{p:95,m:'เสร็จสิ้น...'}];let i=0;const iv=setInterval(()=>{if(i<s.length){document.getElementById('progressBar').style.width=s[i].p+'%';document.getElementById('progressPercentage').textContent=s[i].p+'%';document.getElementById('progressText').textContent=s[i].m;i++}else clearInterval(iv)},300)}
function clearForm(){document.getElementById('serial_pattern').value='';document.getElementById('pn_pattern').value='';document.getElementById('start_date').value='';document.getElementById('end_date').value='';document.getElementById('start_time').value='08:00';document.getElementById('end_time').value='20:00';document.getElementById('tester_filter').value=''}
function setToday(){const t=new Date().toISOString().split('T')[0];document.getElementById('start_date').value=t;document.getElementById('end_date').value=t}
function setThisWeek(){const t=new Date();const f=new Date(t.setDate(t.getDate()-t.getDay()));const l=new Date(t.setDate(t.getDate()-t.getDay()+6));document.getElementById('start_date').value=f.toISOString().split('T')[0];document.getElementById('end_date').value=l.toISOString().split('T')[0]}
function setThisMonth(){const t=new Date();const f=new Date(t.getFullYear(),t.getMonth(),1);const l=new Date(t.getFullYear(),t.getMonth()+1,0);document.getElementById('start_date').value=f.toISOString().split('T')[0];document.getElementById('end_date').value=l.toISOString().split('T')[0]}
document.getElementById('searchForm').addEventListener('submit',function(){if(document.getElementById('serial_pattern').value||document.getElementById('pn_pattern').value||document.getElementById('start_date').value||document.getElementById('end_date').value||document.getElementById('tester_filter').value)showProgress()});
</script>
</body>
</html>