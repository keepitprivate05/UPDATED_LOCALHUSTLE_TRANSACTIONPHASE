<?php
header('Content-Type: application/json');

$serverName = "Tys-PC\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "LocalHustle_Auth",
    "Uid" => "",
    "PWD" => ""
];

$conn = sqlsrv_connect($serverName, $connectionOptions);
if ($conn === false) {
    echo json_encode(['error' => true]);
    exit();
}

$field = isset($_GET['field']) ? $_GET['field'] : '';
$value = isset($_GET['value']) ? trim($_GET['value']) : '';
$exclude_id = isset($_GET['exclude_id']) ? (int) $_GET['exclude_id'] : 0;

if ($value === '' || !in_array($field, ['username', 'email'])) {
    echo json_encode(['error' => true]);
    exit();
}

$col = $field === 'username' ? 'USERNAME' : 'EMAIL';

if ($exclude_id > 0) {
    $sql = "SELECT 1 FROM ACCOUNTS WHERE $col = ? AND ACCOUNT_NO <> ?";
    $params = [$value, $exclude_id];
} else {
    $sql = "SELECT 1 FROM ACCOUNTS WHERE $col = ?";
    $params = [$value];
}

$result = sqlsrv_query($conn, $sql, $params);

if ($result === false) {
    sqlsrv_close($conn);
    echo json_encode(['error' => true]);
    exit();
}

$taken = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC) !== null;

sqlsrv_close($conn);
echo json_encode(['taken' => $taken]);
?>