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

$fname = isset($_POST['fname']) ? trim($_POST['fname']) : '';
$lname = isset($_POST['lname']) ? trim($_POST['lname']) : '';
$user  = isset($_POST['username']) ? trim($_POST['username']) : '';
$email = isset($_POST['email']) ? trim($_POST['email']) : '';
$pass  = isset($_POST['password']) ? $_POST['password'] : '';
$cpw   = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';

if ($fname === '' || $lname === '' || $user === '' || $email === '' || $pass === '' || $cpw === '') {
    sqlsrv_close($conn);
    header("Location: signup.html?error=invalid");
    exit();
}

if ($pass !== $cpw) {
    sqlsrv_close($conn);
    header("Location: signup.html?error=nomatch");
    exit();
}

if (strlen($pass) < 16 || strlen($pass) > 32) {
    sqlsrv_close($conn);
    header("Location: signup.html?error=passlen");
    exit();
}

// check if username or email is already taken — parameterized this time
$check = sqlsrv_query($conn,
    "SELECT USERNAME, EMAIL FROM ACCOUNTS WHERE USERNAME = ? OR EMAIL = ?",
    [$user, $email]
);

if ($check === false) {
    die(print_r(sqlsrv_errors(), true));
}

$row = sqlsrv_fetch_array($check, SQLSRV_FETCH_ASSOC);

if ($row !== null) {
    if (strtolower($row['USERNAME']) === strtolower($user)) {
        sqlsrv_close($conn);
        header("Location: signup.html?error=userexists");
        exit();
    }
    if (strtolower($row['EMAIL']) === strtolower($email)) {
        sqlsrv_close($conn);
        header("Location: signup.html?error=emailexists");
        exit();
    }
    sqlsrv_close($conn);
    header("Location: signup.html?error=exists");
    exit();
}

$hash = password_hash($pass, PASSWORD_DEFAULT);

// insert new user — parameterized, includes new columns from updated table
$insert = sqlsrv_query($conn,
    "INSERT INTO ACCOUNTS (FIRST_NAME, LAST_NAME, USERNAME, EMAIL, PASSWORD, ROLE, SELLER_STATUS, LOGIN_ATTEMPTS, IS_LOCKED, CREATED_AT, UPDATED_AT)
     VALUES (?, ?, ?, ?, ?, 'user', 'none', 0, 0, SYSDATETIME(), SYSDATETIME())",
    [$fname, $lname, $user, $email, $hash]
);

if ($insert === false) {
    die(print_r(sqlsrv_errors(), true));
}

sqlsrv_close($conn);
header("Location: login.html?status=created");
exit();
?>