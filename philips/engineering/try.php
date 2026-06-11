<?php
$server = "SQL205\PSQL205"; // หรือ "192.168.1.100\SQLEXPRESS"
$database = "KETL_Tester";
$username = "TesterFullAccess";
$password = "KETL#Tester2Full!";

$connectionString = "Driver={ODBC Driver 17 for SQL Server};Server=$server;Database=$database;";
$conn = odbc_connect($connectionString, $username, $password);

if (!$conn) {
    echo "Connection failed: " . print_r(odbc_errormsg(), true);
} else {
    echo "Connected successfully!";
}

?>