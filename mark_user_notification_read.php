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

$user_id = (int) $_SESSION['user_id'];
$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

if ($id > 0) {
    sqlsrv_query(
        $conn,
        "UPDATE NOTIFICATIONS
         SET IS_READ = 1
         WHERE NOTIF_ID = ?
           AND TARGET_ROLE = 'user'
           AND TARGET_USER_ID = ?",
        [$id, $user_id]
    );
}

sqlsrv_close($conn);
?>