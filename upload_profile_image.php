<?php
session_start();

if (empty($_SESSION['user_id'])) {
    header("Location: login.html");
    exit();
}

if (!isset($_FILES['profile_image']) || $_FILES['profile_image']['error'] !== UPLOAD_ERR_OK) {
    header("Location: profile.php?photo=error");
    exit();
}

$user_id = (int) $_SESSION['user_id'];
$file = $_FILES['profile_image'];

$allowed_extensions = ['jpg', 'jpeg', 'png', 'webp'];
$max_size = 5 * 1024 * 1024;

$original_name = $file['name'];
$tmp_path = $file['tmp_name'];
$file_size = $file['size'];

$extension = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));

if (!in_array($extension, $allowed_extensions)) {
    header("Location: profile.php?photo=invalid");
    exit();
}

if ($file_size > $max_size) {
    header("Location: profile.php?photo=size");
    exit();
}

$image_info = getimagesize($tmp_path);
if ($image_info === false) {
    header("Location: profile.php?photo=invalid");
    exit();
}

$serverName = "Tys-PC\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "LocalHustle_Auth",
    "Uid" => "",
    "PWD" => ""
];

$conn = sqlsrv_connect($serverName, $connectionOptions);
if ($conn === false) {
    header("Location: profile.php?photo=error");
    exit();
}

$result = sqlsrv_query(
    $conn,
    "SELECT PROFILE_IMAGE FROM ACCOUNTS WHERE ACCOUNT_NO = ?",
    [$user_id]
);

if ($result === false) {
    sqlsrv_close($conn);
    header("Location: profile.php?photo=error");
    exit();
}

$user = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);

if ($user === null) {
    sqlsrv_close($conn);
    session_destroy();
    header("Location: login.html?error=invalid");
    exit();
}

$old_profile_image = trim($user['PROFILE_IMAGE'] ?? '');

$upload_dir_relative = 'Images/Profile/';
$upload_dir_absolute = __DIR__ . '/' . $upload_dir_relative;

if (!is_dir($upload_dir_absolute)) {
    if (!mkdir($upload_dir_absolute, 0777, true)) {
        sqlsrv_close($conn);
        header("Location: profile.php?photo=error");
        exit();
    }
}

$new_filename = 'profile_' . $user_id . '_' . time() . '.' . $extension;
$new_relative_path = $upload_dir_relative . $new_filename;
$new_absolute_path = $upload_dir_absolute . $new_filename;

if (!move_uploaded_file($tmp_path, $new_absolute_path)) {
    sqlsrv_close($conn);
    header("Location: profile.php?photo=error");
    exit();
}

$update = sqlsrv_query(
    $conn,
    "UPDATE ACCOUNTS
     SET PROFILE_IMAGE = ?, UPDATED_AT = SYSDATETIME()
     WHERE ACCOUNT_NO = ?",
    [$new_relative_path, $user_id]
);

if ($update === false) {
    if (file_exists($new_absolute_path)) {
        unlink($new_absolute_path);
    }
    sqlsrv_close($conn);
    header("Location: profile.php?photo=error");
    exit();
}

sqlsrv_close($conn);

if ($old_profile_image !== '') {
    $old_absolute_path = __DIR__ . '/' . $old_profile_image;

    if (
        file_exists($old_absolute_path) &&
        is_file($old_absolute_path) &&
        realpath(dirname($old_absolute_path)) === realpath($upload_dir_absolute)
    ) {
        unlink($old_absolute_path);
    }
}

header("Location: profile.php?photo=success");
exit();
?>