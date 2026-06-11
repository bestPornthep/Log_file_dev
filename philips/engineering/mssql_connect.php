<?php
$debug =1;
date_default_timezone_set('Asia/Bangkok');
$serverName = "SQL205\PSQL205"; 
$options = array(  "UID" => "TesterFullAccess",  "PWD" => "Tester2Full!",  "Database" => "KETL_Tester",  "TrustServerCertificate"=>true);
$conn = sqlsrv_connect($serverName, $options);
if( $conn === false ) {
    die( print_r( sqlsrv_errors(), true));
}else
{echo "connected";}
?>