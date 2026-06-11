<?php
/** Author : Arthit P 2025; Test Engineering
 * PHP Code สำหรับแสดง XML จาก MSSQL Database
 */

// การตั้งค่าการเชื่อมต่อ MSSQL
$serverName = "nts3117";
$connectionInfo = array(
    "Database" => "KETL_Philips_FCT",
    "UID" => "Philips_FCT",
    "PWD" => "KETL#Philps_FCT_01!",
    "CharacterSet" => "UTF-8",
    "ReturnDatesAsStrings" => true
);

$recordId = isset($_GET['id']) ? $_GET['id'] : '';
$serial = isset($_GET['serial']) ? $_GET['serial'] : '';

if (empty($recordId)) {
    die("Error: Record ID is required");
}

$conn = sqlsrv_connect($serverName, $connectionInfo);

if ($conn === false) {
    die("Connection failed: " . print_r(sqlsrv_errors(), true));
}

// Query เพื่อดึง XML
$sql = "SELECT record_input_id, Serial, Material, dtime_stamp, QualityReport 
        FROM Raw_Input_Complete_Record 
        WHERE record_input_id = ?";

$params = array($recordId);
$stmt = sqlsrv_query($conn, $sql, $params);

if ($stmt === false) {
    die("Query failed: " . print_r(sqlsrv_errors(), true));
}

$row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

if (!$row) {
    die("No record found with ID: " . htmlspecialchars($recordId));
}

$xmlContent = $row['QualityReport'];

// Format XML สำหรับแสดงผล
function formatXML($xml) {
    $dom = new DOMDocument('1.0');
    $dom->preserveWhiteSpace = false;
    $dom->formatOutput = true;
    
    try {
        $dom->loadXML($xml);
        return $dom->saveXML();
    } catch (Exception $e) {
        return $xml; // ถ้า format ไม่ได้ก็ return ตัวเดิม
    }
}

$formattedXML = formatXML($xmlContent);

sqlsrv_free_stmt($stmt);
sqlsrv_close($conn);
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>XML Quality Report - <?php echo htmlspecialchars($row['Serial']); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.9.0/styles/atom-one-dark.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.9.0/highlight.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.9.0/languages/xml.min.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
            background: white;
            border-radius: 12px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            overflow: hidden;
        }
        
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            border-bottom: 4px solid #5568d3;
        }
        
        .header h1 {
            font-size: 28px;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .header-icon {
            font-size: 32px;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            margin-top: 20px;
        }
        
        .info-box {
            background: rgba(255, 255, 255, 0.2);
            padding: 15px;
            border-radius: 8px;
            backdrop-filter: blur(10px);
        }
        
        .info-label {
            font-size: 12px;
            text-transform: uppercase;
            opacity: 0.9;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .info-value {
            font-size: 18px;
            font-weight: bold;
        }
        
        .toolbar {
            background: #f8f9fa;
            padding: 20px 30px;
            border-bottom: 1px solid #dee2e6;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
        }
        
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }
        
        .btn-primary {
            background: #667eea;
            color: white;
        }
        
        .btn-primary:hover {
            background: #5568d3;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
        }
        
        .btn-success {
            background: #28a745;
            color: white;
        }
        
        .btn-success:hover {
            background: #218838;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(40, 167, 69, 0.4);
        }
        
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #5a6268;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(108, 117, 125, 0.4);
        }
        
        .xml-container {
            padding: 0;
            background: #282c34;
            max-height: calc(100vh - 400px);
            overflow: auto;
        }
        
        pre {
            margin: 0;
            padding: 30px;
            background: #282c34;
            color: #abb2bf;
            font-size: 14px;
            line-height: 1.6;
            font-family: 'Consolas', 'Monaco', 'Courier New', monospace;
        }
        
        pre code {
            display: block;
            background: none;
            padding: 0;
        }
        
        .search-box {
            position: relative;
            flex: 1;
            max-width: 400px;
        }
        
        .search-box input {
            width: 100%;
            padding: 10px 40px 10px 15px;
            border: 2px solid #dee2e6;
            border-radius: 6px;
            font-size: 14px;
            transition: all 0.3s;
        }
        
        .search-box input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        .search-icon {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
        }
        
        .stats {
            display: flex;
            gap: 20px;
            font-size: 13px;
            color: #6c757d;
            align-items: center;
        }
        
        .stat-item {
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        /* Scrollbar styling */
        .xml-container::-webkit-scrollbar {
            width: 12px;
            height: 12px;
        }
        
        .xml-container::-webkit-scrollbar-track {
            background: #1e2127;
        }
        
        .xml-container::-webkit-scrollbar-thumb {
            background: #667eea;
            border-radius: 6px;
        }
        
        .xml-container::-webkit-scrollbar-thumb:hover {
            background: #5568d3;
        }
        
        /* Mark highlight */
        mark {
            background: #ffc107;
            color: #000;
            padding: 2px 4px;
            border-radius: 3px;
        }
        
        .no-results {
            background: #fff3cd;
            color: #856404;
            padding: 15px;
            margin: 20px 30px;
            border-radius: 6px;
            border-left: 4px solid #ffc107;
        }
        
        @media print {
            body {
                background: white;
                padding: 0;
            }
            
            .toolbar, .btn {
                display: none !important;
            }
            
            .container {
                box-shadow: none;
            }
            
            .xml-container {
                max-height: none;
                overflow: visible;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>
                <span class="header-icon"></span>
                XML Quality Report Viewer
            </h1>
            <div class="info-grid">
                <div class="info-box">
                    <div class="info-label">Record ID</div>
                    <div class="info-value"><?php echo htmlspecialchars($row['record_input_id']); ?></div>
                </div>
                <div class="info-box">
                    <div class="info-label">Serial Number</div>
                    <div class="info-value"><?php echo htmlspecialchars($row['Serial']); ?></div>
                </div>
                <div class="info-box">
                    <div class="info-label">Part Number</div>
                    <div class="info-value"><?php echo htmlspecialchars($row['Material']); ?></div>
                </div>
                <div class="info-box">
                    <div class="info-label">Date Time</div>
                    <div class="info-value"><?php echo htmlspecialchars($row['dtime_stamp']); ?></div>
                </div>
            </div>
        </div>
        
        <div class="toolbar">
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <button class="btn btn-primary" onclick="copyToClipboard()">
                    Copy XML
                </button>
                <button class="btn btn-success" onclick="downloadXML()">
                    Download XML
                </button>
                <button class="btn btn-secondary" onclick="window.print()">
                    Print
                </button>
                <button class="btn btn-secondary" onclick="window.close()">
                    ❌ Close
                </button>
            </div>
            
            <div class="search-box">
                <input type="text" id="searchInput" placeholder="Search in XML..." onkeyup="searchXML()">
                <span class="search-icon"></span>
            </div>
            
            <div class="stats">
                <div class="stat-item">
                    <span></span>
                    <span>Size: <strong id="xmlSize"></strong></span>
                </div>
                <div class="stat-item">
                    <span></span>
                    <span>Lines: <strong id="xmlLines"></strong></span>
                </div>
            </div>
        </div>
        
        <div class="xml-container" id="xmlContainer">
            <pre><code class="language-xml" id="xmlCode"><?php echo htmlspecialchars($formattedXML); ?></code></pre>
        </div>
    </div>

    <script>
        // Initialize syntax highlighting
        hljs.highlightAll();
        
        // Calculate stats
        const xmlContent = document.getElementById('xmlCode').textContent;
        const xmlSize = new Blob([xmlContent]).size;
        const xmlLines = xmlContent.split('\n').length;
        
        document.getElementById('xmlSize').textContent = formatBytes(xmlSize);
        document.getElementById('xmlLines').textContent = xmlLines.toLocaleString();
        
        function formatBytes(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return Math.round(bytes / Math.pow(k, i) * 100) / 100 + ' ' + sizes[i];
        }
        
// แก้ไขส่วน JavaScript ในไฟล์ PHP ตรงฟังก์ชัน copyToClipboard

// เพิ่มตัวแปรเก็บ XML ดิบไว้ที่ตัวแปร global
const originalXMLContent = `<?php echo str_replace(array('\\', '`'), array('\\\\', '\\`'), $xmlContent); ?>`;

function copyToClipboard() {
    // Method 1: ใช้ Clipboard API (Modern browsers)
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(originalXMLContent).then(function() {
            showNotification('✅ XML copied to clipboard!', 'success');
        }).catch(function(err) {
            // Fallback to Method 2
            copyToClipboardFallback();
        });
    } else {
        // Method 2: Fallback for older browsers
        copyToClipboardFallback();
    }
}

function copyToClipboardFallback() {
    const textArea = document.createElement('textarea');
    textArea.value = originalXMLContent;
    textArea.style.position = 'fixed';
    textArea.style.left = '-999999px';
    textArea.style.top = '-999999px';
    document.body.appendChild(textArea);
    textArea.focus();
    textArea.select();
    
    try {
        const successful = document.execCommand('copy');
        if (successful) {
            showNotification('✅ XML copied to clipboard!', 'success');
        } else {
            showNotification('❌ Failed to copy XML', 'error');
        }
    } catch (err) {
        showNotification('❌ Copy not supported: ' + err, 'error');
    }
    
    document.body.removeChild(textArea);
}

function showNotification(message, type) {
    // สร้าง notification element
    const notification = document.createElement('div');
    notification.textContent = message;
    notification.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        padding: 15px 25px;
        border-radius: 8px;
        font-weight: 600;
        font-size: 14px;
        z-index: 9999;
        animation: slideIn 0.3s ease-out;
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        ${type === 'success' ? 'background: #28a745; color: white;' : 'background: #dc3545; color: white;'}
    `;
    
    document.body.appendChild(notification);
    
    setTimeout(function() {
        notification.style.animation = 'slideOut 0.3s ease-out';
        setTimeout(function() {
            document.body.removeChild(notification);
        }, 300);
    }, 3000);
}

// เพิ่ม CSS สำหรับ animation
const style = document.createElement('style');
style.textContent = `
    @keyframes slideIn {
        from {
            transform: translateX(400px);
            opacity: 0;
        }
        to {
            transform: translateX(0);
            opacity: 1;
        }
    }
    @keyframes slideOut {
        from {
            transform: translateX(0);
            opacity: 1;
        }
        to {
            transform: translateX(400px);
            opacity: 0;
        }
    }
`;
document.head.appendChild(style);
        
        function downloadXML() {
            const xmlText = document.getElementById('xmlCode').textContent;
            const serial = '<?php echo htmlspecialchars($row['Serial']); ?>';
            const filename = 'QualityReport_' + serial + '_' + new Date().toISOString().slice(0,10) + '.xml';
            
            const blob = new Blob([xmlText], { type: 'application/xml' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
        }
        
        let searchTimeout;
        function searchXML() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(function() {
                const searchTerm = document.getElementById('searchInput').value.toLowerCase();
                const xmlCode = document.getElementById('xmlCode');
                const originalText = '<?php echo str_replace(array("\r", "\n", "'"), array("", "\\n", "\\'"), htmlspecialchars($formattedXML)); ?>';
                
                if (searchTerm === '') {
                    xmlCode.innerHTML = originalText;
                    hljs.highlightElement(xmlCode);
                    return;
                }
                
                // Simple highlight - escape HTML first
                const escapedOriginal = originalText;
                const regex = new RegExp('(' + searchTerm.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'gi');
                const highlighted = escapedOriginal.replace(regex, '<mark>$1</mark>');
                
                xmlCode.innerHTML = highlighted;
                hljs.highlightElement(xmlCode);
                
                // Scroll to first match
                const firstMark = document.querySelector('mark');
                if (firstMark) {
                    firstMark.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            }, 300);
        }
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl+F or Cmd+F for search
            if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
                e.preventDefault();
                document.getElementById('searchInput').focus();
            }
            
            // Ctrl+C or Cmd+C when not in input to copy all
            if ((e.ctrlKey || e.metaKey) && e.key === 'c' && e.target.tagName !== 'INPUT') {
                // Let default behavior work, just show notification
                setTimeout(function() {
                    console.log('XML content selected for copying');
                }, 100);
            }
        });
    </script>
</body>
</html>