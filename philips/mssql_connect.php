<?php
$debug =1;
date_default_timezone_set('Asia/Bangkok');
$serverName = "nts3117"; 
$options = array(  "UID" => "Philips_FCT",  "PWD" => "KETL#Philps_FCT_01!",  "Database" => "KETL_Philips_FCT",  "TrustServerCertificate"=>true);
$conn = sqlsrv_connect($serverName, $options);
if( $conn === false ) {
    die( print_r( sqlsrv_errors(), true));
}
?>