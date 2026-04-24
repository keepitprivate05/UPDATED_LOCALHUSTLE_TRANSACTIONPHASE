<?php
session_start();

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode([
        'success' => false,
        'message' => 'login_required'
    ]);
    exit();
}

$user_id = (int) $_SESSION['user_id'];
$listing_id = isset($_POST['listing_id']) ? (int) $_POST['listing_id'] : 0;

if ($listing_id <= 0) {
    echo json_encode([
        'success' => false,
        'message' => 'invalid_listing'
    ]);
    exit();
}

$serverName = "Tys-PC\\SQLEXPRESS";

$listingsConnectionOptions = [
    "Database" => "LocalHustle_Listings",
    "Uid"      => "",
    "PWD"      => ""
];

$conn = sqlsrv_connect($serverName, $listingsConnectionOptions);

if ($conn === false) {
    echo json_encode([
        'success' => false,
        'message' => 'database_connection_failed'
    ]);
    exit();
}

$checkListingQuery = sqlsrv_query(
    $conn,
    "SELECT LISTING_ID
     FROM LISTINGS
     WHERE LISTING_ID = ?
       AND STATUS = 'active'",
    [$listing_id]
);

if ($checkListingQuery === false || sqlsrv_fetch_array($checkListingQuery, SQLSRV_FETCH_ASSOC) === null) {
    sqlsrv_close($conn);

    echo json_encode([
        'success' => false,
        'message' => 'listing_not_available'
    ]);
    exit();
}

$checkSavedQuery = sqlsrv_query(
    $conn,
    "SELECT SAVED_ID
     FROM SAVED_LISTINGS
     WHERE ACCOUNT_NO = ?
       AND LISTING_ID = ?",
    [$user_id, $listing_id]
);

if ($checkSavedQuery === false) {
    sqlsrv_close($conn);

    echo json_encode([
        'success' => false,
        'message' => 'save_check_failed'
    ]);
    exit();
}

$savedRow = sqlsrv_fetch_array($checkSavedQuery, SQLSRV_FETCH_ASSOC);

if ($savedRow) {
    $deleteQuery = sqlsrv_query(
        $conn,
        "DELETE FROM SAVED_LISTINGS
         WHERE ACCOUNT_NO = ?
           AND LISTING_ID = ?",
        [$user_id, $listing_id]
    );

    sqlsrv_close($conn);

    echo json_encode([
        'success' => $deleteQuery !== false,
        'saved' => false,
        'message' => $deleteQuery !== false ? 'item_unsaved' : 'unsave_failed'
    ]);
    exit();
}

$insertQuery = sqlsrv_query(
    $conn,
    "INSERT INTO SAVED_LISTINGS (ACCOUNT_NO, LISTING_ID)
     VALUES (?, ?)",
    [$user_id, $listing_id]
);

sqlsrv_close($conn);

echo json_encode([
    'success' => $insertQuery !== false,
    'saved' => true,
    'message' => $insertQuery !== false ? 'item_saved' : 'save_failed'
]);
exit();