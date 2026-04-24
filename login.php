<?php
session_start();

$serverName = "Tys-PC\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "LocalHustle_Auth",
    "Uid" => "",
    "PWD" => ""
];

$conn = sqlsrv_connect($serverName, $connectionOptions);
if ($conn === false) {
    die(print_r(sqlsrv_errors(), true));
}

$user = isset($_POST['username']) ? trim($_POST['username']) : '';
$pass = isset($_POST['password']) ? $_POST['password'] : '';

if ($user === '' || $pass === '') {
    sqlsrv_close($conn);
    header("Location: login.html?error=invalid");
    exit();
}

// fetch account including attempt count and lock status
$sql = "SELECT ACCOUNT_NO, USERNAME, PASSWORD, ROLE, SELLER_STATUS, LOGIN_ATTEMPTS, IS_LOCKED
        FROM ACCOUNTS WHERE USERNAME = ?";

$result = sqlsrv_query($conn, $sql, [$user]);

if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}

$row = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);

// username not found
if ($row === null) {
    sqlsrv_close($conn);
    header("Location: login.html?error=nouser");
    exit();
}

// account is locked
if ((bool)$row['IS_LOCKED']) {
    sqlsrv_close($conn);
    header("Location: login.html?error=locked");
    exit();
}

// wrong password
if (!password_verify($pass, $row['PASSWORD'])) {
    $attempts = (int)$row['LOGIN_ATTEMPTS'] + 1;

    if ($attempts >= 3) {
        // lock the account in the DB
        $lock = "UPDATE ACCOUNTS SET LOGIN_ATTEMPTS = ?, IS_LOCKED = 1, UPDATED_AT = SYSDATETIME() WHERE USERNAME = ?";
        sqlsrv_query($conn, $lock, [$attempts, $user]);
        sqlsrv_close($conn);
        header("Location: login.html?error=locked");
    } else {
        $update = "UPDATE ACCOUNTS SET LOGIN_ATTEMPTS = ?, UPDATED_AT = SYSDATETIME() WHERE USERNAME = ?";
        sqlsrv_query($conn, $update, [$attempts, $user]);
        sqlsrv_close($conn);
        header("Location: login.html?error=wrongpass");
    }
    exit();
}

// login success — reset attempts and set session
$reset = "UPDATE ACCOUNTS SET LOGIN_ATTEMPTS = 0, IS_LOCKED = 0, UPDATED_AT = SYSDATETIME() WHERE USERNAME = ?";
sqlsrv_query($conn, $reset, [$user]);

$_SESSION['user_id']       = $row['ACCOUNT_NO'];
$_SESSION['user_name']     = $row['USERNAME'];
$_SESSION['role']          = $row['ROLE'];
$_SESSION['seller_status'] = $row['SELLER_STATUS'];

$role = strtolower($row['ROLE']);

sqlsrv_close($conn);

if ($role === 'superadmin') {
    header("Location: superadmin_dashboard.php");
} elseif ($role === 'admin') {
    header("Location: admin_dashboard.php");
} else {
    header("Location: index.php");
}
exit();
?>