<?php
session_start();

if (empty($_SESSION['user_id'])) {
    exit();
}

$serverName = "Tys-PC\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "LocalHustle_Notifications", 
    "Uid" => "",
    "PWD" => ""
];

$conn = sqlsrv_connect($serverName, $connectionOptions);
if ($conn === false) {
    exit();
}

$id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

if ($id > 0) {
    sqlsrv_query(
        $conn,
        "UPDATE NOTIFICATIONS SET IS_READ = 1 WHERE NOTIF_ID = ?",
        [$id]
    );
}

sqlsrv_close($conn);