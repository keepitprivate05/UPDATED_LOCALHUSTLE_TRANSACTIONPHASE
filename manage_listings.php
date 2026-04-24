<?php
session_start();

if (empty($_SESSION['user_id'])) {
    header("Location: login.html");
    exit();
}

$serverName = "Tys-PC\\SQLEXPRESS";

$authConnectionOptions = [
    "Database" => "LocalHustle_Auth",
    "Uid"      => "",
    "PWD"      => ""
];

$listingsConnectionOptions = [
    "Database" => "LocalHustle_Listings",
    "Uid"      => "",
    "PWD"      => ""
];

$authConn = sqlsrv_connect($serverName, $authConnectionOptions);
if ($authConn === false) {
    die(print_r(sqlsrv_errors(), true));
}

$listingsConn = sqlsrv_connect($serverName, $listingsConnectionOptions);
if ($listingsConn === false) {
    die(print_r(sqlsrv_errors(), true));
}

$user_id = (int) $_SESSION['user_id'];

$userQuery = sqlsrv_query(
    $authConn,
    "SELECT USERNAME, ROLE, SELLER_STATUS, PROFILE_IMAGE
     FROM ACCOUNTS
     WHERE ACCOUNT_NO = ?",
    [$user_id]
);

if ($userQuery === false) {
    die(print_r(sqlsrv_errors(), true));
}

$user = sqlsrv_fetch_array($userQuery, SQLSRV_FETCH_ASSOC);

if ($user === null) {
    sqlsrv_close($authConn);
    sqlsrv_close($listingsConn);
    session_destroy();
    header("Location: login.html?error=invalid");
    exit();
}

$username = trim($user['USERNAME'] ?? '');
$role = strtolower(trim($user['ROLE'] ?? 'user'));
$seller_status = strtolower(trim($user['SELLER_STATUS'] ?? 'none'));
$profile_image = trim($user['PROFILE_IMAGE'] ?? '');

if ($role !== 'user') {
    sqlsrv_close($authConn);
    sqlsrv_close($listingsConn);
    header("Location: index.php");
    exit();
}

if ($seller_status !== 'approved') {
    sqlsrv_close($authConn);
    sqlsrv_close($listingsConn);
    header("Location: apply_seller.php");
    exit();
}

$has_profile_image = false;
$profile_image_src = '';

if ($profile_image !== '') {
    $profile_image_full_path = __DIR__ . '/' . $profile_image;
    if (file_exists($profile_image_full_path)) {
        $has_profile_image = true;
        $profile_image_src = $profile_image;
    }
}

$avatar_text = strtoupper(substr($username, 0, 2));
if ($avatar_text === '') {
    $avatar_text = 'LH';
}

function getStatusClass(string $status): string
{
    $status = strtolower(trim($status));

    return match ($status) {
        'active' => 'active',
        'inactive' => 'inactive',
        'archived' => 'archived',
        'removed' => 'removed',
        default => 'inactive',
    };
}

function getStatusLabel(string $status): string
{
    $status = strtolower(trim($status));

    return match ($status) {
        'active' => 'Active',
        'inactive' => 'Inactive',
        'archived' => 'Archived',
        'removed' => 'Removed',
        default => 'Unknown',
    };
}

function getArchiveReasonLabel(?string $reason): string
{
    $reason = strtolower(trim((string) $reason));

    return match ($reason) {
        'manual' => 'Manual',
        'sold' => 'Sold',
        default => '',
    };
}

function formatMoneyValue($value): string
{
    return '₱' . number_format((float) $value, 2);
}

function formatListingDate($value): string
{
    if ($value instanceof DateTime) {
        return $value->format('F j, Y');
    }

    return 'Date unavailable';
}

function getActionMessageText(string $key): string
{
    return match ($key) {
        'activated' => 'Listing activated successfully.',
        'deactivated' => 'Listing moved to inactive successfully.',
        'archived' => 'Listing archived successfully.',
        'removed' => 'Listing removed successfully.',
        'restored' => 'Listing restored successfully.',
        'action_error' => 'Something went wrong while updating the listing.',
        'invalid_action' => 'Invalid listing action.',
        'updated' => 'Listing updated successfully.',
        default => '',
    };
}

function buildStateQueryString(array $state, string $message = ''): string
{
    $params = [];

    if (($state['search'] ?? '') !== '') {
        $params['search'] = $state['search'];
    }

    if (($state['category_filter'] ?? 'all') !== 'all') {
        $params['category'] = $state['category_filter'];
    }

    if (($state['status_filter'] ?? 'all') !== 'all') {
        $params['status'] = $state['status_filter'];
    }

    if (($state['archive_filter'] ?? 'all') !== 'all') {
        $params['archive'] = $state['archive_filter'];
    }

    if (($state['sort_filter'] ?? 'latest') !== 'latest') {
        $params['sort'] = $state['sort_filter'];
    }

    if (($state['page'] ?? 1) > 1) {
        $params['page'] = (int) $state['page'];
    }

    if ($message !== '') {
        $params['msg'] = $message;
    }

    $query = http_build_query($params);
    return $query !== '' ? ('?' . $query) : '';
}

$listing_categories = [
    'Clothing',
    'Electronics',
    'Home',
    'Beauty',
    'Books',
    'School Supplies',
    'Accessories',
    'Food',
    'Vehicles',
    'Property Rental',
    'Other'
];

$allowed_status_filters = ['all', 'active', 'inactive', 'archived', 'removed'];
$allowed_archive_filters = ['all', 'manual', 'sold'];
$allowed_sort_filters = ['latest', 'oldest'];

$current_search = trim($_GET['search'] ?? '');
$current_category_filter = trim($_GET['category'] ?? 'all');
$current_status_filter = strtolower(trim($_GET['status'] ?? 'all'));
$current_archive_filter = strtolower(trim($_GET['archive'] ?? 'all'));
$current_sort_filter = strtolower(trim($_GET['sort'] ?? 'latest'));
$current_page = isset($_GET['page']) ? (int) $_GET['page'] : 1;

if ($current_category_filter !== 'all' && !in_array($current_category_filter, $listing_categories, true)) {
    $current_category_filter = 'all';
}

if (!in_array($current_status_filter, $allowed_status_filters, true)) {
    $current_status_filter = 'all';
}

if (!in_array($current_archive_filter, $allowed_archive_filters, true)) {
    $current_archive_filter = 'all';
}

if (!in_array($current_sort_filter, $allowed_sort_filters, true)) {
    $current_sort_filter = 'latest';
}

if ($current_page < 1) {
    $current_page = 1;
}

$currentState = [
    'search' => $current_search,
    'category_filter' => $current_category_filter,
    'status_filter' => $current_status_filter,
    'archive_filter' => $current_archive_filter,
    'sort_filter' => $current_sort_filter,
    'page' => $current_page,
];

/* =========================
   POST ACTIONS
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $listing_id = (int) ($_POST['listing_id'] ?? 0);
    $action = strtolower(trim($_POST['action'] ?? ''));

    $post_search = trim($_POST['return_search'] ?? '');
    $post_category_filter = trim($_POST['return_category'] ?? 'all');
    $post_status_filter = strtolower(trim($_POST['return_status'] ?? 'all'));
    $post_archive_filter = strtolower(trim($_POST['return_archive'] ?? 'all'));
    $post_sort_filter = strtolower(trim($_POST['return_sort'] ?? 'latest'));
    $post_page = isset($_POST['return_page']) ? (int) $_POST['return_page'] : 1;

    if (!in_array($post_status_filter, $allowed_status_filters, true)) {
        $post_status_filter = 'all';
    }

    if ($post_category_filter !== 'all' && !in_array($post_category_filter, $listing_categories, true)) {
        $post_category_filter = 'all';
    }

    if (!in_array($post_archive_filter, $allowed_archive_filters, true)) {
        $post_archive_filter = 'all';
    }

    if (!in_array($post_sort_filter, $allowed_sort_filters, true)) {
        $post_sort_filter = 'latest';
    }

    if ($post_page < 1) {
        $post_page = 1;
    }

    $returnState = [
        'search' => $post_search,
        'category_filter' => $post_category_filter,
        'status_filter' => $post_status_filter,
        'archive_filter' => $post_archive_filter,
        'sort_filter' => $post_sort_filter,
        'page' => $post_page,
    ];

    if ($listing_id <= 0 || $action === '') {
        sqlsrv_close($authConn);
        sqlsrv_close($listingsConn);
        header("Location: manage_listings.php" . buildStateQueryString($returnState, 'invalid_action'));
        exit();
    }

    $listingCheckQuery = sqlsrv_query(
        $listingsConn,
        "SELECT LISTING_ID, STATUS, ARCHIVE_REASON
         FROM LISTINGS
         WHERE LISTING_ID = ?
           AND ACCOUNT_NO = ?",
        [$listing_id, $user_id]
    );

    if ($listingCheckQuery === false) {
        sqlsrv_close($authConn);
        sqlsrv_close($listingsConn);
        header("Location: manage_listings.php" . buildStateQueryString($returnState, 'action_error'));
        exit();
    }

    $listingRow = sqlsrv_fetch_array($listingCheckQuery, SQLSRV_FETCH_ASSOC);

    if ($listingRow === null) {
        sqlsrv_close($authConn);
        sqlsrv_close($listingsConn);
        header("Location: manage_listings.php" . buildStateQueryString($returnState, 'invalid_action'));
        exit();
    }

    $current_status = strtolower(trim((string) ($listingRow['STATUS'] ?? '')));
    $current_archive_reason = strtolower(trim((string) ($listingRow['ARCHIVE_REASON'] ?? '')));

    $updateSql = '';
    $updateParams = [];
    $redirectMessage = '';

    if ($action === 'activate') {
        if ($current_status === 'inactive' || ($current_status === 'archived' && $current_archive_reason === 'manual')) {
            $updateSql = "UPDATE LISTINGS
                          SET STATUS = 'active',
                              ARCHIVE_REASON = NULL
                          WHERE LISTING_ID = ?
                            AND ACCOUNT_NO = ?";
            $updateParams = [$listing_id, $user_id];
            $redirectMessage = 'activated';
        }
    } elseif ($action === 'deactivate') {
        if ($current_status === 'active') {
            $updateSql = "UPDATE LISTINGS
                          SET STATUS = 'inactive',
                              ARCHIVE_REASON = NULL
                          WHERE LISTING_ID = ?
                            AND ACCOUNT_NO = ?";
            $updateParams = [$listing_id, $user_id];
            $redirectMessage = 'deactivated';
        }
    } elseif ($action === 'archive') {
        if ($current_status === 'active' || $current_status === 'inactive') {
            $updateSql = "UPDATE LISTINGS
                          SET STATUS = 'archived',
                              ARCHIVE_REASON = 'manual'
                          WHERE LISTING_ID = ?
                            AND ACCOUNT_NO = ?";
            $updateParams = [$listing_id, $user_id];
            $redirectMessage = 'archived';
        }
    } elseif ($action === 'remove') {
        if ($current_status !== 'removed') {
            $updateSql = "UPDATE LISTINGS
                          SET STATUS = 'removed',
                              ARCHIVE_REASON = NULL
                          WHERE LISTING_ID = ?
                            AND ACCOUNT_NO = ?";
            $updateParams = [$listing_id, $user_id];
            $redirectMessage = 'removed';
        }
    } elseif ($action === 'restore') {
        if ($current_status === 'removed') {
            $updateSql = "UPDATE LISTINGS
                          SET STATUS = 'inactive',
                              ARCHIVE_REASON = NULL
                          WHERE LISTING_ID = ?
                            AND ACCOUNT_NO = ?";
            $updateParams = [$listing_id, $user_id];
            $redirectMessage = 'restored';
        }
    }

    if ($updateSql === '') {
        sqlsrv_close($authConn);
        sqlsrv_close($listingsConn);
        header("Location: manage_listings.php" . buildStateQueryString($returnState, 'invalid_action'));
        exit();
    }

    $updateResult = sqlsrv_query($listingsConn, $updateSql, $updateParams);

    if ($updateResult === false) {
        sqlsrv_close($authConn);
        sqlsrv_close($listingsConn);
        header("Location: manage_listings.php" . buildStateQueryString($returnState, 'action_error'));
        exit();
    }

    sqlsrv_close($authConn);
    sqlsrv_close($listingsConn);
    header("Location: manage_listings.php" . buildStateQueryString($returnState, $redirectMessage));
    exit();
}

/* =========================
   FETCH FILTERED RESULTS
========================= */
$search = $current_search;
$category_filter = $current_category_filter;
$status_filter = $current_status_filter;
$archive_filter = $current_archive_filter;
$sort_filter = $current_sort_filter;
$page = $current_page;

$per_page = 6;
$offset = ($page - 1) * $per_page;

$whereParts = ["ACCOUNT_NO = ?"];
$countParams = [$user_id];

if ($search !== '') {
    $whereParts[] = "TITLE LIKE ?";
    $countParams[] = '%' . $search . '%';
}

if ($category_filter !== 'all') {
    $whereParts[] = "CATEGORY = ?";
    $countParams[] = $category_filter;
}

if ($status_filter === 'all') {
    $whereParts[] = "STATUS <> 'removed'";
} else {
    $whereParts[] = "STATUS = ?";
    $countParams[] = $status_filter;
}

if ($status_filter === 'archived' && $archive_filter !== 'all') {
    $whereParts[] = "ARCHIVE_REASON = ?";
    $countParams[] = $archive_filter;
}

$whereSql = implode(' AND ', $whereParts);

$orderSql = $sort_filter === 'oldest'
    ? "ORDER BY CREATED_AT ASC"
    : "ORDER BY CREATED_AT DESC";

$countQuery = sqlsrv_query(
    $listingsConn,
    "SELECT COUNT(*) AS TOTAL_COUNT
     FROM LISTINGS
     WHERE $whereSql",
    $countParams
);

$total_count = 0;

if ($countQuery !== false) {
    $countRow = sqlsrv_fetch_array($countQuery, SQLSRV_FETCH_ASSOC);
    $total_count = (int) ($countRow['TOTAL_COUNT'] ?? 0);
}

$total_pages = max(1, (int) ceil($total_count / $per_page));

if ($page > $total_pages) {
    $page = $total_pages;
    $offset = ($page - 1) * $per_page;
}

$listings = [];

$listQuerySql = "
    SELECT
        LISTING_ID,
        TITLE,
        CATEGORY,
        ITEM_CONDITION,
        DESCRIPTION,
        PRICE,
        STOCK_QTY,
        PROVINCE,
        CITY,
        PRIMARY_IMAGE_PATH,
        STATUS,
        ARCHIVE_REASON,
        CREATED_AT
    FROM LISTINGS
    WHERE $whereSql
    $orderSql
    OFFSET ? ROWS FETCH NEXT ? ROWS ONLY
";

$listParams = $countParams;
$listParams[] = $offset;
$listParams[] = $per_page;

$listQuery = sqlsrv_query($listingsConn, $listQuerySql, $listParams);

if ($listQuery === false) {
    die(print_r(sqlsrv_errors(), true));
}

$listingIds = [];

while ($row = sqlsrv_fetch_array($listQuery, SQLSRV_FETCH_ASSOC)) {
    $row['EXTRA_IMAGES'] = [];
    $listings[] = $row;
    $listingIds[] = (int) ($row['LISTING_ID'] ?? 0);
}

if (!empty($listingIds)) {
    $imagePlaceholders = implode(',', array_fill(0, count($listingIds), '?'));

    $imageQuery = sqlsrv_query(
        $listingsConn,
        "SELECT LISTING_ID, IMAGE_PATH, SORT_ORDER
         FROM LISTING_IMAGES
         WHERE LISTING_ID IN ($imagePlaceholders)
         ORDER BY LISTING_ID ASC, SORT_ORDER ASC",
        $listingIds
    );

    if ($imageQuery !== false) {
        $imagesByListing = [];

        while ($imgRow = sqlsrv_fetch_array($imageQuery, SQLSRV_FETCH_ASSOC)) {
            $imgListingId = (int) ($imgRow['LISTING_ID'] ?? 0);
            $imgPath = trim((string) ($imgRow['IMAGE_PATH'] ?? ''));

            if ($imgListingId > 0 && $imgPath !== '') {
                $fullPath = __DIR__ . '/' . $imgPath;
                if (file_exists($fullPath)) {
                    $imagesByListing[$imgListingId][] = $imgPath;
                }
            }
        }

        foreach ($listings as &$listingRef) {
            $refId = (int) ($listingRef['LISTING_ID'] ?? 0);
            $listingRef['EXTRA_IMAGES'] = $imagesByListing[$refId] ?? [];
        }
        unset($listingRef);
    }
}

$message_key = trim($_GET['msg'] ?? '');
$message_text = getActionMessageText($message_key);
$show_status_message = $message_text !== '';
$message_type = $message_key === 'action_error' || $message_key === 'invalid_action' ? 'error' : 'success';

function buildPageLink(int $targetPage, string $search, string $category_filter, string $status_filter, string $archive_filter, string $sort_filter): string
{
    $params = [
        'page' => $targetPage,
    ];

    if ($search !== '') {
        $params['search'] = $search;
    }

    if ($category_filter !== 'all') {
        $params['category'] = $category_filter;
    }

    if ($status_filter !== 'all') {
        $params['status'] = $status_filter;
    }

    if ($archive_filter !== 'all') {
        $params['archive'] = $archive_filter;
    }

    if ($sort_filter !== 'latest') {
        $params['sort'] = $sort_filter;
    }

    return 'manage_listings.php?' . http_build_query($params);
}

sqlsrv_close($authConn);
sqlsrv_close($listingsConn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Listings — LocalHustle</title>

    <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=DM+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">

    <style>
        :root {
            --green-deep: #0d3320;
            --green-dark: #14532d;
            --green-mid: #1a6b38;
            --green-accent: #22c55e;
            --green-light: #86efac;

            --cream: #f5f0e8;
            --cream-soft: #fbf8f3;
            --cream-line: #ebe3d5;

            --text-main: #172018;
            --text-soft: #667061;
            --text-faint: #8b9488;

            --red-text: #b94141;
            --amber-text: #9a6700;
            --blue-text: #2d5bba;
            --purple-text: #5b4cc4;

            --shadow-soft: 0 18px 50px rgba(15, 31, 20, 0.08);
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background:
                radial-gradient(circle at top left, rgba(34,197,94,0.08), transparent 30%),
                linear-gradient(180deg, #f6f3ee 0%, #eef5f1 100%);
            color: var(--text-main);
            min-height: 100vh;
        }

        a {
            text-decoration: none;
        }

        button,
        input,
        select {
            font: inherit;
        }

        .app-shell {
            width: min(1380px, calc(100% - 40px));
            margin: 24px auto;
            background: rgba(255,255,255,0.72);
            border: 1px solid rgba(255,255,255,0.65);
            border-radius: 34px;
            box-shadow: 0 24px 80px rgba(13, 51, 32, 0.10);
            backdrop-filter: blur(10px);
            overflow: hidden;
        }

        .top-nav {
            display: grid;
            grid-template-columns: minmax(320px, 1fr) auto minmax(320px, 1fr);
            align-items: center;
            gap: 18px;
            padding: 18px 28px;
            border-bottom: 1px solid rgba(23,32,24,0.06);
            background: rgba(255,255,255,0.78);
            backdrop-filter: blur(10px);
            position: sticky;
            top: 0;
            z-index: 40;
        }

        .nav-side {
            display: flex;
            align-items: center;
            min-width: 0;
        }

        .nav-side-left {
            justify-content: flex-start;
        }

        .nav-side-right {
            justify-content: flex-end;
        }

        .nav-center {
            display: flex;
            justify-content: center;
            align-items: center;
            min-width: 0;
        }

        .brand {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-family: 'Bebas Neue', sans-serif;
            font-size: 28px;
            letter-spacing: 2px;
            color: var(--green-deep);
            text-decoration: none;
            flex-shrink: 0;
            transition: opacity 0.18s ease, transform 0.18s ease;
        }

        .brand:hover {
            opacity: 0.9;
            transform: translateY(-1px);
        }

        .brand-mark {
            width: 55px;
            height: 55px;
            object-fit: contain;
            display: block;
            flex-shrink: 0;
            transform: translateY(1px);
        }

        .brand-text {
            line-height: 1;
            display: flex;
            align-items: center;
            color: var(--green-deep);
        }

        .brand-text span {
            color: var(--green-accent);
        }

        .main-nav {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .main-nav a {
            text-decoration: none;
            color: var(--text-main);
            font-size: 14px;
            font-weight: 700;
            padding: 14px 22px;
            border-radius: 999px;
            position: relative;
            transition: background 0.18s ease, color 0.18s ease, transform 0.18s ease;
        }

        .main-nav a:hover {
            background: rgba(20,83,45,0.08);
            color: var(--green-deep);
            transform: translateY(-1px);
        }

        .main-nav a.active {
            background: #123f0f;
            color: #ffffff;
        }

        .main-nav a.active::after {
            content: '';
            position: absolute;
            left: 50%;
            bottom: 11px;
            width: 24px;
            height: 3px;
            border-radius: 999px;
            background: #ffffff;
            transform: translateX(-50%);
        }

        .utility-bar {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 12px;
            min-width: 328px;
        }

        .utility-spacer {
            width: 68px;
            height: 56px;
            flex-shrink: 0;
            visibility: hidden;
            pointer-events: none;
        }

        .icon-btn {
            width: 56px;
            height: 56px;
            border-radius: 999px;
            border: 1px solid rgba(23,32,24,0.10);
            background: rgba(255,255,255,0.55);
            color: var(--text-main);
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            position: relative;
            cursor: pointer;
            transition: background 0.18s ease, border-color 0.18s ease, transform 0.18s ease, color 0.18s ease;
        }

        .icon-btn:hover {
            background: rgba(34,197,94,0.10);
            border-color: rgba(34,197,94,0.22);
            color: var(--green-deep);
            transform: translateY(-1px);
        }

        .icon-btn i {
            font-size: 20px;
            line-height: 1;
        }

        .avatar-wrap {
            position: relative;
        }

        .avatar-btn {
            border: 1px solid rgba(23,32,24,0.10);
            background: rgba(255,255,255,0.55);
            border-radius: 999px;
            padding: 8px 16px 8px 8px;
            display: flex;
            align-items: center;
            gap: 14px;
            cursor: pointer;
            transition: background 0.18s ease, border-color 0.18s ease, transform 0.18s ease;
        }

        .avatar-btn:hover {
            background: rgba(34,197,94,0.08);
            border-color: rgba(34,197,94,0.18);
            transform: translateY(-1px);
        }

        .avatar-circle {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--green-mid), var(--green-accent));
            color: #fff;
            font-size: 13px;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .avatar-image {
            object-fit: cover;
            display: block;
            border: 1px solid rgba(23,32,24,0.08);
        }

        .dropdown-profile-image {
            object-fit: cover;
            display: block;
            border: 1px solid rgba(23,32,24,0.08);
        }

        .avatar-name {
            font-size: 14px;
            font-weight: 700;
            color: var(--text-main);
            max-width: 150px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .avatar-caret {
            color: var(--text-faint);
            font-size: 12px;
            transition: transform 0.18s ease;
        }

        .avatar-btn.open .avatar-caret {
            transform: rotate(180deg);
        }

        .dropdown-panel {
            position: absolute;
            top: calc(100% + 12px);
            right: 0;
            width: 320px;
            background: rgba(255,255,255,0.98);
            border: 1px solid rgba(23,32,24,0.08);
            border-radius: 22px;
            box-shadow: 0 18px 45px rgba(0,0,0,0.10);
            padding: 14px;
            display: none;
            z-index: 50;
            animation: dropdownFade 0.16s ease;
        }

        .dropdown-panel.show {
            display: block;
        }

        @keyframes dropdownFade {
            from {
                opacity: 0;
                transform: translateY(8px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .dropdown-title {
            font-size: 11px;
            font-weight: 800;
            color: var(--text-faint);
            letter-spacing: 1.2px;
            text-transform: uppercase;
            margin-bottom: 10px;
            padding: 2px 6px 0;
        }

        .dropdown-profile-head {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px;
            border-radius: 18px;
            background: rgba(34,197,94,0.07);
            border: 1px solid rgba(34,197,94,0.08);
            margin-bottom: 12px;
        }

        .dropdown-profile-avatar {
            width: 46px;
            height: 46px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--green-mid), var(--green-accent));
            color: #fff;
            font-size: 13px;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .dropdown-profile-name {
            font-size: 14px;
            font-weight: 800;
            color: var(--text-main);
        }

        .dropdown-profile-sub {
            font-size: 12px;
            color: var(--text-soft);
            margin-top: 3px;
            line-height: 1.4;
        }

        .dropdown-item {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 12px 10px;
            border-radius: 16px;
            text-decoration: none;
            color: var(--text-main);
            transition: background 0.18s ease, transform 0.18s ease;
        }

        .dropdown-item:hover {
            background: var(--cream-soft);
            transform: translateX(2px);
        }

        .dropdown-item.logout-item:hover {
            background: rgba(205,76,76,0.12);
            transform: translateX(2px);
        }

        .dropdown-item.logout-item:hover i,
        .dropdown-item.logout-item:hover strong,
        .dropdown-item.logout-item:hover span {
            color: #b94141;
        }

        .dropdown-item.logout-item i {
            color: var(--red-text);
        }

        .dropdown-item i {
            margin-top: 3px;
            color: var(--green-mid);
            width: 16px;
            text-align: center;
            font-size: 14px;
        }

        .dropdown-item strong {
            display: block;
            font-size: 13px;
        }

        .dropdown-item span {
            display: block;
            font-size: 12px;
            color: var(--text-soft);
            margin-top: 2px;
            line-height: 1.5;
        }

        .page-body {
            padding: 28px;
        }

        .page-stack {
            display: grid;
            gap: 18px;
            animation: pageEnter 0.34s ease;
        }

        .status-message {
            margin-bottom: 6px;
            padding: 14px 16px;
            border-radius: 16px;
            font-size: 13px;
            font-weight: 700;
            backdrop-filter: blur(6px);
            opacity: 0;
            transform: translateY(-18px) scale(0.98);
            max-height: 0;
            overflow: hidden;
            animation: statusSlideIn 0.5s cubic-bezier(0.22, 1, 0.36, 1) forwards;
            transition:
                opacity 0.45s ease,
                transform 0.45s ease,
                max-height 0.5s cubic-bezier(0.4, 0, 0.2, 1),
                margin-bottom 0.5s ease,
                padding-top 0.5s ease,
                padding-bottom 0.5s ease;
        }

        .status-message.hide {
            opacity: 0;
            transform: translateY(-18px) scale(0.96);
            max-height: 0;
            margin-bottom: 0;
            padding-top: 0;
            padding-bottom: 0;
        }

        .status-message.success {
            background: rgba(34,197,94,0.12);
            color: #166534;
            border: 1px solid rgba(34,197,94,0.25);
        }

        .status-message.error {
            background: rgba(205,76,76,0.12);
            color: #b94141;
            border: 1px solid rgba(205,76,76,0.25);
        }

        @keyframes statusSlideIn {
            from {
                opacity: 0;
                transform: translateY(-18px) scale(0.96);
                max-height: 0;
                margin-bottom: 0;
                padding-top: 0;
                padding-bottom: 0;
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
                max-height: 120px;
                margin-bottom: 6px;
                padding-top: 14px;
                padding-bottom: 14px;
            }
        }

        .page-head {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 2px;
        }

        .page-title {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 38px;
            letter-spacing: 1px;
            line-height: 1;
            color: var(--text-main);
        }

        .page-sub {
            margin-top: 8px;
            font-size: 14px;
            color: var(--text-soft);
            line-height: 1.7;
            max-width: 760px;
        }

        .back-hub-btn {
            border: none;
            border-radius: 999px;
            padding: 13px 18px;
            font-size: 13px;
            font-weight: 700;
            background: rgba(34,197,94,0.08);
            color: var(--green-deep);
            border: 1px solid rgba(34,197,94,0.14);
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: background 0.18s ease, transform 0.18s ease, border-color 0.18s ease;
        }

        .back-hub-btn:hover {
            background: rgba(34,197,94,0.14);
            border-color: rgba(34,197,94,0.22);
            transform: translateY(-1px);
        }

        .controls-card {
            background: rgba(255,255,255,0.88);
            border-radius: 26px;
            padding: 22px 24px;
            box-shadow: 0 12px 30px rgba(0,0,0,0.06);
            border: 1px solid rgba(23,32,24,0.06);
        }

        .controls-title {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 24px;
            letter-spacing: 1px;
            color: var(--text-main);
            line-height: 1;
        }

        .controls-sub {
            margin-top: 6px;
            font-size: 13px;
            color: var(--text-soft);
            line-height: 1.6;
        }

        .filter-form {
            margin-top: 18px;
            display: grid;
            gap: 14px;
        }

        .filter-row-primary {
            display: grid;
            grid-template-columns: minmax(220px, 1.4fr) 180px 190px 170px auto;
            gap: 12px;
            align-items: center;
        }

        .filter-row-secondary {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .filter-secondary-group {
            width: min(280px, 100%);
        }

        .input,
        .select-input {
            width: 100%;
            border: 1px solid rgba(23,32,24,0.10);
            background: rgba(255,255,255,0.82);
            border-radius: 16px;
            padding: 14px 16px;
            font-size: 14px;
            color: var(--text-main);
            outline: none;
            transition: border-color 0.18s ease, box-shadow 0.18s ease, background 0.18s ease;
        }

        .select-input {
            appearance: none;
            -webkit-appearance: none;
            -moz-appearance: none;
            background-image:
                linear-gradient(45deg, transparent 50%, #667061 50%),
                linear-gradient(135deg, #667061 50%, transparent 50%);
            background-position:
                calc(100% - 22px) calc(50% - 2px),
                calc(100% - 16px) calc(50% - 2px);
            background-size: 6px 6px, 6px 6px;
            background-repeat: no-repeat;
            padding-right: 42px;
            cursor: pointer;
        }

        .select-input:disabled {
            background-color: rgba(245,240,232,0.55);
            color: var(--text-faint);
            cursor: not-allowed;
            opacity: 0.85;
        }

        .input:focus,
        .select-input:focus {
            border-color: rgba(34,197,94,0.35);
            box-shadow: 0 0 0 4px rgba(34,197,94,0.08);
        }

        .primary-btn,
        .secondary-btn,
        .danger-btn {
            border: none;
            border-radius: 999px;
            padding: 13px 20px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.18s ease, transform 0.18s ease, color 0.18s ease, border-color 0.18s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .primary-btn {
            background: #123f0f;
            color: #fff;
            border: 1px solid #123f0f;
        }

        .primary-btn:hover {
            background: #185617;
            border-color: #185617;
            transform: translateY(-1px);
        }

        .secondary-btn {
            background: rgba(255,255,255,0.62);
            color: var(--text-main);
            border: 1px solid rgba(23,32,24,0.08);
        }

        .secondary-btn:hover {
            background: rgba(255,255,255,0.90);
            transform: translateY(-1px);
        }

        .danger-btn {
            background: var(--red-text);
            color: #fff;
            border: 1px solid var(--red-text);
        }

        .danger-btn:hover {
            background: #a73434;
            border-color: #a73434;
            transform: translateY(-1px);
        }

        .results-meta {
            margin-top: 16px;
            font-size: 13px;
            color: var(--text-soft);
            line-height: 1.6;
        }

        .listings-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
        }

        .listing-card {
            border: 1px solid rgba(23,32,24,0.06);
            background: rgba(255,255,255,0.88);
            border-radius: 24px;
            overflow: hidden;
            transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
            box-shadow: 0 12px 30px rgba(0,0,0,0.06);
        }

        .listing-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 18px 40px rgba(15,31,20,0.08);
            border-color: rgba(34,197,94,0.14);
        }

        .listing-thumb {
            position: relative;
            width: 100%;
            aspect-ratio: 16 / 10;
            background: linear-gradient(135deg, #eef5f1, #f6f3ee);
            overflow: hidden;
        }

       #previewOverlay {
            background: rgba(13,51,32,0.52);
            backdrop-filter: blur(6px);
            z-index: 140;
        }

        .preview-modal-box {
            width: min(900px, 100%);
            background: var(--cream-soft);
            border: 1px solid rgba(23,32,24,0.08);
            border-radius: 28px;
            box-shadow: 0 28px 70px rgba(0,0,0,0.18);
            overflow: hidden;
            display: grid;
            grid-template-columns: 1fr 1fr;
            position: relative;
            max-height: min(88vh, 820px);
        }

        .preview-left-panel {
            position: relative;
            background: #eef5f1;
            overflow: hidden;
            min-height: 480px;
        }

        .preview-modal-thumb {
            width: 100%;
            height: 100%;
            position: relative;
            overflow: hidden;
        }

        .preview-right-panel {
            display: flex;
            flex-direction: column;
            overflow-y: auto;
            max-height: min(88vh, 820px);
            background: #fff;
        }

        .preview-right-panel::-webkit-scrollbar {
            width: 5px;
        }

        .preview-right-panel::-webkit-scrollbar-thumb {
            background: rgba(20,83,45,0.30);
            border-radius: 999px;
        }

        .preview-right-panel::-webkit-scrollbar-track {
            background: transparent;
        }

        .preview-header-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
        }

        .preview-close-btn {
            width: 36px;
            height: 36px;
            flex-shrink: 0;
            border-radius: 50%;
            border: 1px solid rgba(23,32,24,0.10);
            background: rgba(245,240,232,0.80);
            color: var(--text-soft);
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background 0.18s ease, color 0.18s ease;
            margin-top: 2px;
        }

        .preview-close-btn:hover {
            background: rgba(205,76,76,0.14);
            color: #b94141;
            border-color: rgba(205,76,76,0.22);
        }

        .preview-fit-btn {
            position: absolute;
            bottom: 14px;
            right: 14px;
            width: 34px;
            height: 34px;
            border-radius: 50%;
            border: 1px solid rgba(255,255,255,0.30);
            background: rgba(0,0,0,0.45);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            z-index: 5;
            transition: background 0.18s ease;
            backdrop-filter: blur(4px);
        }

        .preview-fit-btn:hover {
            background: rgba(0,0,0,0.62);
        }

        .preview-fit-btn i {
            font-size: 13px;
        }

        .preview-header {
            padding: 26px 26px 20px;
            border-bottom: 1px solid rgba(235,227,213,0.85);
        }

        .preview-head h2 {
            font-size: 22px;
            font-weight: 800;
            line-height: 1.25;
            color: var(--text-main);
            margin: 0 0 8px;
            padding-right: 0;
        }

        .preview-price {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 40px;
            letter-spacing: 0.4px;
            line-height: 1;
            color: #b44b3c;
        }

        .preview-meta-grid {
            padding: 18px 26px;
            border-bottom: 1px solid rgba(235,227,213,0.85);
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px 20px;
        }

        .preview-meta-item {
            display: flex;
            flex-direction: column;
            gap: 3px;
        }

        .preview-meta-label {
            font-size: 10px;
            font-weight: 800;
            color: var(--text-faint);
            text-transform: uppercase;
            letter-spacing: 0.8px;
        }

        .preview-meta-value {
            font-size: 13px;
            color: var(--text-main);
            line-height: 1.5;
        }

        .preview-desc-section {
            padding: 18px 26px 26px;
            flex: 1;
        }

        .preview-desc-label {
            font-size: 10px;
            font-weight: 800;
            color: var(--text-faint);
            text-transform: uppercase;
            letter-spacing: 0.8px;
            margin-bottom: 10px;
        }

        .preview-desc-text {
            font-size: 14px;
            color: var(--text-soft);
            line-height: 1.85;
            white-space: pre-line;
            word-break: break-word;
        }

        .preview-img-counter {
            position: absolute;
            bottom: 14px;
            left: 50%;
            transform: translateX(-50%);
            background: rgba(0,0,0,0.52);
            color: #fff;
            font-size: 11px;
            font-weight: 700;
            padding: 5px 14px;
            border-radius: 999px;
            letter-spacing: 0.3px;
            white-space: nowrap;
            z-index: 4;
        }

        @media (max-width: 780px) {
            .preview-modal-box {
                grid-template-columns: 1fr;
                max-height: 90vh;
                overflow-y: auto;
            }

            .preview-left-panel {
                min-height: 260px;
                aspect-ratio: 4 / 3;
            }

            .preview-right-panel {
                max-height: none;
                overflow-y: visible;
            }
        }

        .listing-carousel-track {
            width: 100%;
            height: 100%;
            position: relative;
        }

        .listing-carousel-image {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            opacity: 0;
            z-index: 1;
            transition: opacity 0.28s ease;
            pointer-events: none;
        }

        .listing-carousel-image.active {
            opacity: 1;
            z-index: 2;
            pointer-events: auto;
        }
        .carousel-nav-btn {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            width: 38px;
            height: 38px;
            border: none;
            border-radius: 999px;
            background: rgba(18,63,15,0.90);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.18s ease, transform 0.18s ease, background 0.18s ease;
            z-index: 3;
        }

        .carousel-nav-btn:hover {
            background: rgba(24,86,23,0.95);
        }

        .listing-thumb.has-multiple:hover .carousel-nav-btn {
            opacity: 1;
            pointer-events: auto;
        }

        .carousel-nav-btn.prev {
            left: 12px;
        }

        .carousel-nav-btn.next {
            right: 12px;
        }

        .carousel-count-badge {
            position: absolute;
            top: 12px;
            right: 12px;
            z-index: 3;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 52px;
            padding: 7px 10px;
            border-radius: 999px;
            background: rgba(255,255,255,0.88);
            color: var(--text-main);
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.2px;
            border: 1px solid rgba(23,32,24,0.08);
            backdrop-filter: blur(6px);
        }

        .listing-thumb:not(.has-multiple) .carousel-count-badge {
            display: none;
        }

        .listing-thumb-fallback {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-faint);
            font-size: 24px;
        }

        .listing-body {
            padding: 18px;
            display: grid;
            gap: 12px;
        }

        .listing-title {
            font-size: 18px;
            font-weight: 800;
            color: var(--text-main);
            line-height: 1.45;
        }

        .listing-price {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 34px;
            letter-spacing: 0.5px;
            line-height: 1;
            color: var(--green-deep);
        }

        .status-row {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .status-pill,
        .reason-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            white-space: nowrap;
            border-radius: 999px;
            padding: 8px 12px;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.3px;
            text-transform: uppercase;
        }

        .status-pill.active {
            background: rgba(34,197,94,0.12);
            color: #15803d;
        }

        .status-pill.inactive {
            background: rgba(245,158,11,0.14);
            color: #9a6700;
        }

        .status-pill.archived {
            background: rgba(59,130,246,0.12);
            color: var(--blue-text);
        }

        .status-pill.removed {
            background: rgba(205,76,76,0.12);
            color: var(--red-text);
        }

        .reason-pill {
            background: rgba(91,76,196,0.10);
            color: var(--purple-text);
        }

        .listing-meta {
            display: grid;
            gap: 8px;
        }

        .listing-meta-row {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: var(--text-soft);
            line-height: 1.6;
        }

        .listing-meta-row i {
            width: 14px;
            text-align: center;
            color: var(--green-mid);
            flex-shrink: 0;
        }

        .listing-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-top: 6px;
            border-top: 1px solid rgba(235,227,213,0.85);
            margin-top: 4px;
        }

        .listing-date {
            font-size: 12px;
            color: var(--text-faint);
            line-height: 1.6;
        }

        .listing-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 4px;
        }

        .action-form-inline {
            display: inline-flex;
        }

        .action-link,
        .action-btn {
            border: none;
            border-radius: 999px;
            padding: 10px 14px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.18s ease, transform 0.18s ease, color 0.18s ease, border-color 0.18s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }

        .action-link {
            text-decoration: none;
        }

        .action-edit {
            background: rgba(45,91,186,0.10);
            color: var(--blue-text);
            border: 1px solid rgba(45,91,186,0.14);
        }

        .action-edit:hover {
            background: rgba(45,91,186,0.16);
            transform: translateY(-1px);
        }

        .action-toggle {
            background: rgba(34,197,94,0.10);
            color: var(--green-mid);
            border: 1px solid rgba(34,197,94,0.14);
        }

        .action-toggle:hover {
            background: rgba(34,197,94,0.16);
            transform: translateY(-1px);
        }

        .action-archive {
            background: rgba(245,158,11,0.12);
            color: var(--amber-text);
            border: 1px solid rgba(245,158,11,0.16);
        }

        .action-archive:hover {
            background: rgba(245,158,11,0.18);
            transform: translateY(-1px);
        }

        .action-delete {
            background: rgba(205,76,76,0.12);
            color: var(--red-text);
            border: 1px solid rgba(205,76,76,0.18);
        }

        .action-delete:hover {
            background: rgba(205,76,76,0.18);
            transform: translateY(-1px);
        }

        .empty-state {
            border: 1px dashed rgba(23,32,24,0.12);
            background: rgba(255,255,255,0.62);
            border-radius: 24px;
            padding: 36px 24px;
            display: grid;
            justify-items: center;
            text-align: center;
            gap: 14px;
        }

        .empty-icon {
            width: 62px;
            height: 62px;
            border-radius: 18px;
            background: rgba(34,197,94,0.10);
            color: var(--green-mid);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }

        .empty-title {
            font-size: 18px;
            font-weight: 800;
            color: var(--text-main);
        }

        .empty-text {
            max-width: 460px;
            font-size: 13px;
            color: var(--text-soft);
            line-height: 1.8;
        }

        .pagination-wrap {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 2px;
        }

        .pagination-meta {
            font-size: 13px;
            color: var(--text-soft);
        }

        .pagination-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .pagination-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-width: 120px;
            border-radius: 999px;
            padding: 12px 16px;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            border: 1px solid rgba(23,32,24,0.08);
            background: rgba(255,255,255,0.72);
            color: var(--text-main);
            transition: background 0.18s ease, transform 0.18s ease;
        }

        .pagination-link:hover {
            background: rgba(245,240,232,0.92);
            transform: translateY(-1px);
        }

        .pagination-link.disabled {
            pointer-events: none;
            opacity: 0.45;
        }

        .overlay {
            position: fixed;
            inset: 0;
            background: rgba(13,51,32,0.42);
            backdrop-filter: blur(4px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 100;
            padding: 20px;
        }

        .overlay.show {
            display: flex;
        }

        .modal-box {
            width: min(420px, 100%);
            background: #fff;
            border-radius: 24px;
            box-shadow: 0 22px 60px rgba(0,0,0,0.18);
            padding: 26px;
        }

        .modal-title {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 30px;
            letter-spacing: 1px;
            color: var(--text-main);
        }

        .modal-sub {
            margin-top: 8px;
            font-size: 14px;
            color: var(--text-soft);
            line-height: 1.7;
        }

        .modal-actions {
            margin-top: 22px;
            display: flex;
            justify-content: space-between;
            gap: 10px;
        }

        .modal-actions button {
            flex: 1;
        }

        @keyframes pageEnter {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @media (max-width: 1200px) {
            .top-nav {
                grid-template-columns: 1fr;
            }

            .nav-side-left,
            .nav-side-right,
            .nav-center {
                width: 100%;
            }

            .nav-center {
                order: 3;
                justify-content: center;
            }

            .nav-side-right {
                justify-content: flex-end;
            }

            .main-nav {
                width: 100%;
                justify-content: center;
            }

            .utility-bar {
                min-width: 0;
            }

            .utility-spacer {
                display: none;
            }

            .filter-row-primary {
                grid-template-columns: 1fr 1fr;
            }

            .filter-row-secondary {
                flex-direction: column;
                align-items: stretch;
            }

            .filter-secondary-group {
                width: 100%;
            }

            .listings-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 860px) {
            .filter-row-primary {
                grid-template-columns: 1fr;
            }

            .listings-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 760px) {
            .app-shell {
                width: calc(100% - 20px);
                margin: 10px auto;
                border-radius: 24px;
            }

            .top-nav,
            .page-body {
                padding: 18px;
            }

            .nav-center {
                justify-content: flex-start;
            }

            .main-nav {
                justify-content: flex-start;
                overflow-x: auto;
                flex-wrap: nowrap;
                padding-bottom: 4px;
            }

            .main-nav a {
                flex-shrink: 0;
            }

            .icon-btn {
                width: 48px;
                height: 48px;
            }

            .avatar-btn {
                padding: 7px 12px 7px 7px;
                gap: 10px;
            }

            .avatar-name {
                display: none;
            }

            .dropdown-panel {
                width: 270px;
            }

            .page-title {
                font-size: 34px;
            }

            .modal-actions {
                flex-direction: column-reverse;
            }
        }
    </style>
</head>
<body>

<div class="overlay" id="removeOverlay">
    <div class="modal-box">
        <div class="modal-title">Delete Listing?</div>
        <div class="modal-sub">
            This will move the listing to Removed. It will no longer appear in your normal listing views unless you filter for removed items.
        </div>

        <div class="modal-actions">
            <button type="button" class="secondary-btn" id="cancelRemoveBtn">Cancel</button>
            <button type="button" class="danger-btn" id="confirmRemoveBtn">Delete Listing</button>
        </div>
    </div>
</div>

<div class="app-shell">
    <header class="top-nav">
        <div class="nav-side nav-side-left">
            <a href="index.php" class="brand">
                <img src="Images/Branding/Logo-Dark_Green.png" alt="LocalHustle Logo" class="brand-mark">
                <span class="brand-text">Local<span>Hustle</span></span>
            </a>
        </div>

        <div class="nav-center">
            <nav class="main-nav">
                <a href="user_dashboard.php">Dashboard</a>
                <a href="#">Orders</a>
                <a href="#">Messages</a>
                <a href="#">Feed</a>
                <a href="#">Saved</a>
                <a href="seller_page.php" class="active">Sell</a>
            </nav>
        </div>

        <div class="nav-side nav-side-right">
            <div class="utility-bar">
                <span class="utility-spacer" aria-hidden="true"></span>

                <a href="index.php" class="icon-btn" title="Marketplace">
                    <i class="fa-solid fa-store"></i>
                </a>

                <div class="avatar-wrap">
                    <button class="avatar-btn" type="button" id="avatarBtn">
                        <?php if ($has_profile_image): ?>
                            <img src="<?= htmlspecialchars($profile_image_src) ?>" alt="Profile" class="avatar-circle avatar-image">
                        <?php else: ?>
                            <div class="avatar-circle"><?= htmlspecialchars($avatar_text) ?></div>
                        <?php endif; ?>

                        <div class="avatar-name"><?= htmlspecialchars($username) ?></div>
                        <div class="avatar-caret"><i class="fa-solid fa-chevron-down"></i></div>
                    </button>

                    <div class="dropdown-panel" id="avatarPanel">
                        <div class="dropdown-title">My Account</div>

                        <div class="dropdown-profile-head">
                            <?php if ($has_profile_image): ?>
                                <img src="<?= htmlspecialchars($profile_image_src) ?>" alt="Profile" class="dropdown-profile-avatar dropdown-profile-image">
                            <?php else: ?>
                                <div class="dropdown-profile-avatar"><?= htmlspecialchars($avatar_text) ?></div>
                            <?php endif; ?>

                            <div>
                                <div class="dropdown-profile-name"><?= htmlspecialchars($username) ?></div>
                                <div class="dropdown-profile-sub">Seller Hub Access</div>
                            </div>
                        </div>

                        <a href="profile.php" class="dropdown-item">
                            <i class="fa-regular fa-user"></i>
                            <div>
                                <strong>Profile</strong>
                                <span>View your account details and personal info</span>
                            </div>
                        </a>

                        <a href="#" class="dropdown-item">
                            <i class="fa-solid fa-gear"></i>
                            <div>
                                <strong>Settings</strong>
                                <span>More account options can be added here later</span>
                            </div>
                        </a>

                        <a href="logout.php" class="dropdown-item logout-item">
                            <i class="fa-solid fa-right-from-bracket"></i>
                            <div>
                                <strong>Log Out</strong>
                                <span>Sign out of your LocalHustle account</span>
                            </div>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <main class="page-body">
        <div class="page-stack">

            <?php if ($show_status_message): ?>
                <div class="status-message <?= htmlspecialchars($message_type) ?>" id="statusMessage">
                    <?= htmlspecialchars($message_text) ?>
                </div>
            <?php endif; ?>

            <section class="controls-card" id="resultsSection">

                <div class="page-head" style="margin-bottom: 10px;">
                    <div>
                        <div class="page-title">Manage Listings</div>
                        <div class="page-sub">
                            View, edit, and control your active and past listings from one focused workspace.
                        </div>
                    </div>

                    <a href="seller_page.php" class="back-hub-btn">
                        <i class="fa-solid fa-arrow-left"></i>
                        Back to Seller Hub
                    </a>
                </div>

                <form method="GET" class="filter-form" id="filterForm">
                    <div class="filter-row-primary">
                        <input
                            type="text"
                            name="search"
                            class="input"
                            placeholder="Search listings..."
                            value="<?= htmlspecialchars($search) ?>"
                        >

                        <select name="status" id="statusFilter" class="select-input">
                            <option value="all" <?= $status_filter === 'all' ? 'selected' : '' ?>>All Status</option>
                            <option value="active" <?= $status_filter === 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="inactive" <?= $status_filter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                            <option value="archived" <?= $status_filter === 'archived' ? 'selected' : '' ?>>Archived</option>
                            <option value="removed" <?= $status_filter === 'removed' ? 'selected' : '' ?>>Removed</option>
                        </select>

                        <select
                            name="archive"
                            id="archiveFilter"
                            class="select-input"
                            <?= $status_filter !== 'archived' ? 'disabled' : '' ?>
                        >
                            <option value="all" <?= $archive_filter === 'all' ? 'selected' : '' ?>>All Archive Types</option>
                            <option value="manual" <?= $archive_filter === 'manual' ? 'selected' : '' ?>>Manual</option>
                            <option value="sold" <?= $archive_filter === 'sold' ? 'selected' : '' ?>>Sold</option>
                        </select>

                        <select name="sort" class="select-input">
                            <option value="latest" <?= $sort_filter === 'latest' ? 'selected' : '' ?>>Latest First</option>
                            <option value="oldest" <?= $sort_filter === 'oldest' ? 'selected' : '' ?>>Oldest First</option>
                        </select>

                        <button type="submit" class="primary-btn">
                            <i class="fa-solid fa-filter"></i>
                            Apply
                        </button>
                    </div>

                    <div class="filter-row-secondary">
                        <div class="filter-secondary-group">
                            <select name="category" class="select-input">
                                <option value="all" <?= $category_filter === 'all' ? 'selected' : '' ?>>All Categories</option>
                                <?php foreach ($listing_categories as $category_option): ?>
                                    <option value="<?= htmlspecialchars($category_option) ?>" <?= $category_filter === $category_option ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($category_option) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </form>

                <div class="results-meta">
                    Showing
                    <?php if ($total_count > 0): ?>
                        <?= number_format($offset + 1) ?>–<?= number_format(min($offset + $per_page, $total_count)) ?>
                    <?php else: ?>
                        0
                    <?php endif; ?>
                    of <?= number_format($total_count) ?> listing<?= $total_count === 1 ? '' : 's' ?>.
                </div>

            </section>

            <?php if (!empty($listings)): ?>
                <section class="listings-grid">
                    <?php foreach ($listings as $listing): ?>
                        <?php
                        $listing_id = (int) ($listing['LISTING_ID'] ?? 0);
                        $listing_title = trim($listing['TITLE'] ?? '');
                        $listing_category = trim($listing['CATEGORY'] ?? '');
                        $listing_condition = trim($listing['ITEM_CONDITION'] ?? '');
                        $listing_price = $listing['PRICE'] ?? 0;
                        $listing_stock = (int) ($listing['STOCK_QTY'] ?? 0);
                        $listing_province = trim($listing['PROVINCE'] ?? '');
                        $listing_city = trim($listing['CITY'] ?? '');
                        $listing_image = trim($listing['PRIMARY_IMAGE_PATH'] ?? '');
                        $listing_status = strtolower(trim((string) ($listing['STATUS'] ?? '')));
                        $listing_archive_reason = trim((string) ($listing['ARCHIVE_REASON'] ?? ''));
                        $listing_created_at = $listing['CREATED_AT'] ?? null;

                        $listing_status_class = getStatusClass($listing_status);
                        $listing_status_label = getStatusLabel($listing_status);
                        $archive_reason_label = getArchiveReasonLabel($listing_archive_reason);

                        $has_listing_image = false;
                        if ($listing_image !== '') {
                            $listing_image_full = __DIR__ . '/' . $listing_image;
                            if (file_exists($listing_image_full)) {
                                $has_listing_image = true;
                            }
                        }

                        $can_activate = $listing_status === 'inactive' || ($listing_status === 'archived' && strtolower($listing_archive_reason) === 'manual');
                        $can_deactivate = $listing_status === 'active';
                        $can_archive = $listing_status === 'active' || $listing_status === 'inactive';
                        $can_remove = $listing_status !== 'removed';
                        $can_restore = $listing_status === 'removed';
                        ?>
                        <article 
                            class="listing-card preview-trigger"
                            data-title="<?= htmlspecialchars($listing_title) ?>"
                            data-price="<?= htmlspecialchars(formatMoneyValue($listing_price)) ?>"
                            data-description="<?= htmlspecialchars($listing['DESCRIPTION'] ?? '') ?>"
                            data-category="<?= htmlspecialchars($listing_category) ?>"
                            data-condition="<?= htmlspecialchars($listing_condition) ?>"
                            data-stock="<?= htmlspecialchars((string) $listing_stock) ?>"
                            data-location="<?= htmlspecialchars($listing_city . ', ' . $listing_province) ?>"
                            data-date="<?= htmlspecialchars(formatListingDate($listing_created_at)) ?>"
                        >
                            <?php
                            $carouselImages = [];

                            if ($has_listing_image) {
                                $carouselImages[] = $listing_image;
                            }

                            foreach (($listing['EXTRA_IMAGES'] ?? []) as $extraImagePath) {
                                if ($extraImagePath !== $listing_image) {
                                    $carouselImages[] = $extraImagePath;
                                }
                            }

                            $carouselCount = count($carouselImages);
                            $hasMultipleImages = $carouselCount > 1;
                            ?>

                            <div class="listing-thumb preview-open <?= $hasMultipleImages ? 'has-multiple' : '' ?>" data-carousel>
                                <?php if (!empty($carouselImages)): ?>
                                    <div class="listing-carousel-track">
                                        <?php foreach ($carouselImages as $imgIndex => $imgPath): ?>
                                            <img
                                                src="<?= htmlspecialchars($imgPath) ?>"
                                                alt="<?= htmlspecialchars($listing_title) ?>"
                                                class="listing-carousel-image <?= $imgIndex === 0 ? 'active' : '' ?>"
                                                data-carousel-image
                                            >
                                        <?php endforeach; ?>
                                    </div>

                                    <?php if ($hasMultipleImages): ?>
                                        <div class="carousel-count-badge">
                                            <span data-carousel-current>1</span>/<?= $carouselCount ?>
                                        </div>

                                        <button type="button" class="carousel-nav-btn prev" data-carousel-prev>
                                            <i class="fa-solid fa-chevron-left"></i>
                                        </button>

                                        <button type="button" class="carousel-nav-btn next" data-carousel-next>
                                            <i class="fa-solid fa-chevron-right"></i>
                                        </button>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <div class="listing-thumb-fallback">
                                        <i class="fa-solid fa-image"></i>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="listing-body">
                                <div class="listing-title preview-open"><?= htmlspecialchars($listing_title) ?></div>

                                <div class="listing-price"><?= htmlspecialchars(formatMoneyValue($listing_price)) ?></div>

                                <div class="status-row">
                                    <div class="status-pill <?= htmlspecialchars($listing_status_class) ?>">
                                        <?= htmlspecialchars($listing_status_label) ?>
                                    </div>

                                    <?php if ($listing_status === 'archived' && $archive_reason_label !== ''): ?>
                                        <div class="reason-pill">
                                            <?= htmlspecialchars($archive_reason_label) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="listing-meta">
                                    <div class="listing-meta-row">
                                        <i class="fa-solid fa-layer-group"></i>
                                        <span><?= htmlspecialchars($listing_category) ?></span>
                                    </div>

                                    <div class="listing-meta-row">
                                        <i class="fa-solid fa-tag"></i>
                                        <span><?= htmlspecialchars($listing_condition) ?></span>
                                    </div>

                                    <div class="listing-meta-row">
                                        <i class="fa-solid fa-box"></i>
                                        <span><?= htmlspecialchars((string) $listing_stock) ?> in stock</span>
                                    </div>

                                    <div class="listing-meta-row">
                                        <i class="fa-solid fa-location-dot"></i>
                                        <span><?= htmlspecialchars($listing_city . ', ' . $listing_province) ?></span>
                                    </div>
                                </div>

                                <div class="listing-footer">
                                    <div class="listing-date">
                                        Posted <?= htmlspecialchars(formatListingDate($listing_created_at)) ?>
                                    </div>
                                </div>

                                <div class="listing-actions">
                                    <a href="edit_listing.php?<?= http_build_query([
                                        'listing_id' => $listing_id,
                                        'search' => $search,
                                        'category' => $category_filter,
                                        'status' => $status_filter,
                                        'archive' => $archive_filter,
                                        'sort' => $sort_filter,
                                        'page' => $page
                                    ]) ?>"
                                    class="action-link action-edit">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                        Edit
                                    </a>

                                    <?php if ($can_activate): ?>
                                        <form method="POST" class="action-form-inline">
                                            <input type="hidden" name="listing_id" value="<?= $listing_id ?>">
                                            <input type="hidden" name="action" value="activate">
                                            <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                            <input type="hidden" name="return_category" value="<?= htmlspecialchars($category_filter) ?>">
                                            <input type="hidden" name="return_status" value="<?= htmlspecialchars($status_filter) ?>">
                                            <input type="hidden" name="return_archive" value="<?= htmlspecialchars($archive_filter) ?>">
                                            <input type="hidden" name="return_sort" value="<?= htmlspecialchars($sort_filter) ?>">
                                            <input type="hidden" name="return_page" value="<?= (int) $page ?>">
                                            <button type="submit" class="action-btn action-toggle">
                                                <i class="fa-solid fa-play"></i>
                                                Activate
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($can_deactivate): ?>
                                        <form method="POST" class="action-form-inline">
                                            <input type="hidden" name="listing_id" value="<?= $listing_id ?>">
                                            <input type="hidden" name="action" value="deactivate">
                                            <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                            <input type="hidden" name="return_category" value="<?= htmlspecialchars($category_filter) ?>">
                                            <input type="hidden" name="return_status" value="<?= htmlspecialchars($status_filter) ?>">
                                            <input type="hidden" name="return_archive" value="<?= htmlspecialchars($archive_filter) ?>">
                                            <input type="hidden" name="return_sort" value="<?= htmlspecialchars($sort_filter) ?>">
                                            <input type="hidden" name="return_page" value="<?= (int) $page ?>">
                                            <button type="submit" class="action-btn action-toggle">
                                                <i class="fa-solid fa-pause"></i>
                                                Deactivate
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($can_archive): ?>
                                        <form method="POST" class="action-form-inline">
                                            <input type="hidden" name="listing_id" value="<?= $listing_id ?>">
                                            <input type="hidden" name="action" value="archive">
                                            <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                            <input type="hidden" name="return_category" value="<?= htmlspecialchars($category_filter) ?>">
                                            <input type="hidden" name="return_status" value="<?= htmlspecialchars($status_filter) ?>">
                                            <input type="hidden" name="return_archive" value="<?= htmlspecialchars($archive_filter) ?>">
                                            <input type="hidden" name="return_sort" value="<?= htmlspecialchars($sort_filter) ?>">
                                            <input type="hidden" name="return_page" value="<?= (int) $page ?>">
                                            <button type="submit" class="action-btn action-archive">
                                                <i class="fa-solid fa-box-archive"></i>
                                                Archive
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($can_remove): ?>
                                        <form method="POST" class="action-form-inline remove-form">
                                            <input type="hidden" name="listing_id" value="<?= $listing_id ?>">
                                            <input type="hidden" name="action" value="remove">
                                            <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                            <input type="hidden" name="return_category" value="<?= htmlspecialchars($category_filter) ?>">
                                            <input type="hidden" name="return_status" value="<?= htmlspecialchars($status_filter) ?>">
                                            <input type="hidden" name="return_archive" value="<?= htmlspecialchars($archive_filter) ?>">
                                            <input type="hidden" name="return_sort" value="<?= htmlspecialchars($sort_filter) ?>">
                                            <input type="hidden" name="return_page" value="<?= (int) $page ?>">
                                            <button type="button" class="action-btn action-delete open-remove-btn">
                                                <i class="fa-solid fa-trash"></i>
                                                Delete
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($can_restore): ?>
                                        <form method="POST" class="action-form-inline">
                                            <input type="hidden" name="listing_id" value="<?= $listing_id ?>">
                                            <input type="hidden" name="action" value="restore">
                                            <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                            <input type="hidden" name="return_category" value="<?= htmlspecialchars($category_filter) ?>">
                                            <input type="hidden" name="return_status" value="<?= htmlspecialchars($status_filter) ?>">
                                            <input type="hidden" name="return_archive" value="<?= htmlspecialchars($archive_filter) ?>">
                                            <input type="hidden" name="return_sort" value="<?= htmlspecialchars($sort_filter) ?>">
                                            <input type="hidden" name="return_page" value="<?= (int) $page ?>">
                                            <button type="submit" class="action-btn action-toggle">
                                                <i class="fa-solid fa-rotate-left"></i>
                                                Restore
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </section>

                <section class="controls-card">
                    <div class="pagination-wrap">
                        <div class="pagination-meta">
                            Page <?= number_format($page) ?> of <?= number_format($total_pages) ?>
                        </div>

                        <div class="pagination-actions">
                            <?php $prev_link = buildPageLink(max(1, $page - 1), $search, $category_filter, $status_filter, $archive_filter, $sort_filter); ?>
                                <a href="<?= htmlspecialchars($prev_link) ?>" class="pagination-link <?= $page <= 1 ? 'disabled' : '' ?>">
                                    <i class="fa-solid fa-arrow-left"></i>
                                    Previous
                                </a>

                                <?php $next_link = buildPageLink(min($total_pages, $page + 1), $search, $category_filter, $status_filter, $archive_filter, $sort_filter); ?>
                                <a href="<?= htmlspecialchars($next_link) ?>" class="pagination-link <?= $page >= $total_pages ? 'disabled' : '' ?>">
                                    Next
                                    <i class="fa-solid fa-arrow-right"></i>
                                </a>
                        </div>
                    </div>
                </section>
            <?php else: ?>
                <section class="controls-card">
                    <div class="empty-state">
                        <div class="empty-icon">
                            <i class="fa-solid fa-box-open"></i>
                        </div>

                        <div class="empty-title">No listings matched your filters</div>

                        <div class="empty-text">
                            Try adjusting your search term, status filter, archive type, or sort option to find the listings you want to manage.
                        </div>
                    </div>
                </section>
            <?php endif; ?>

        </div>
    </main>
</div>

<div class="overlay" id="previewOverlay">
    <div class="preview-modal-box">

        <div class="preview-left-panel">
            <div id="previewImages" class="preview-modal-thumb"></div>
            <button type="button" class="preview-fit-btn" id="previewFitBtn" title="Toggle image fit">
                <i class="fa-solid fa-expand" id="previewFitIcon"></i>
            </button>
        </div>

        <div class="preview-right-panel">
            <div class="preview-header">
                <div class="preview-header-top">
                    <div class="preview-head">
                        <h2 id="previewTitle"></h2>
                        <div class="preview-price" id="previewPrice"></div>
                    </div>
                    <button type="button" class="preview-close-btn" id="closePreview" aria-label="Close preview">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>

            <div class="preview-meta-grid">
                <div class="preview-meta-item">
                    <span class="preview-meta-label">Category</span>
                    <span class="preview-meta-value" id="previewCategory"></span>
                </div>
                <div class="preview-meta-item">
                    <span class="preview-meta-label">Condition</span>
                    <span class="preview-meta-value" id="previewCondition"></span>
                </div>
                <div class="preview-meta-item">
                    <span class="preview-meta-label">Stock</span>
                    <span class="preview-meta-value" id="previewStock"></span>
                </div>
                <div class="preview-meta-item">
                    <span class="preview-meta-label">Location</span>
                    <span class="preview-meta-value" id="previewLocation"></span>
                </div>
                <div class="preview-meta-item" style="grid-column: span 2;">
                    <span class="preview-meta-label">Posted</span>
                    <span class="preview-meta-value" id="previewDate"></span>
                </div>
            </div>

            <div class="preview-desc-section">
                <div class="preview-desc-label">Description</div>
                <div class="preview-desc-text" id="previewDescription"></div>
            </div>
        </div>

    </div>
</div>

<script>
    const avatarBtn = document.getElementById('avatarBtn');
    const avatarPanel = document.getElementById('avatarPanel');

    if (avatarBtn && avatarPanel) {
        avatarBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            avatarBtn.classList.toggle('open');
            avatarPanel.classList.toggle('show');
        });

        document.addEventListener('click', function (e) {
            if (!avatarPanel.contains(e.target) && !avatarBtn.contains(e.target)) {
                avatarPanel.classList.remove('show');
                avatarBtn.classList.remove('open');
            }
        });
    }

    const statusMessage = document.getElementById('statusMessage');

    if (statusMessage) {
        setTimeout(function () {
            statusMessage.classList.add('hide');
        }, 2800);

        setTimeout(function () {
            statusMessage.remove();
        }, 3400);
    }

    const removeOverlay = document.getElementById('removeOverlay');
    const cancelRemoveBtn = document.getElementById('cancelRemoveBtn');
    const confirmRemoveBtn = document.getElementById('confirmRemoveBtn');
    const openRemoveBtns = document.querySelectorAll('.open-remove-btn');

    let currentRemoveForm = null;

    openRemoveBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            currentRemoveForm = btn.closest('.remove-form');
            if (removeOverlay) {
                removeOverlay.classList.add('show');
            }
        });
    });

    if (cancelRemoveBtn && removeOverlay) {
        cancelRemoveBtn.addEventListener('click', function () {
            removeOverlay.classList.remove('show');
            currentRemoveForm = null;
        });
    }

    if (confirmRemoveBtn) {
        confirmRemoveBtn.addEventListener('click', function () {
            if (currentRemoveForm) {
                currentRemoveForm.submit();
            }
        });
    }

    if (removeOverlay) {
        removeOverlay.addEventListener('click', function (e) {
            if (e.target === removeOverlay) {
                removeOverlay.classList.remove('show');
                currentRemoveForm = null;
            }
        });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && removeOverlay && removeOverlay.classList.contains('show')) {
            removeOverlay.classList.remove('show');
            currentRemoveForm = null;
        }
    });

    const statusFilter = document.getElementById('statusFilter');
    const archiveFilter = document.getElementById('archiveFilter');
    const filterForm = document.getElementById('filterForm');
    const resultsSection = document.getElementById('resultsSection');

    if (statusFilter && archiveFilter) {
        function syncArchiveFilterState() {
            if (statusFilter.value === 'archived') {
                archiveFilter.disabled = false;
            } else {
                archiveFilter.disabled = true;
                archiveFilter.value = 'all';
            }
        }

        syncArchiveFilterState();

        statusFilter.addEventListener('change', syncArchiveFilterState);
    }

    if (filterForm) {
        filterForm.addEventListener('submit', function () {
            sessionStorage.setItem('manageListingsScrollToResults', '1');
        });
    }

    document.querySelectorAll('.action-form-inline, .remove-form').forEach(function (form) {
        form.addEventListener('submit', function () {
            sessionStorage.setItem('manageListingsScrollToResults', '1');
        });
    });

    if (sessionStorage.getItem('manageListingsScrollToResults') === '1' && resultsSection) {
        sessionStorage.removeItem('manageListingsScrollToResults');

        requestAnimationFrame(function () {
            resultsSection.scrollIntoView({
                behavior: 'smooth',
                block: 'start'
            });
        });
    }

    document.querySelectorAll('[data-carousel]').forEach(function (carousel) {
        const images = Array.from(carousel.querySelectorAll('[data-carousel-image]'));
        const prevBtn = carousel.querySelector('[data-carousel-prev]');
        const nextBtn = carousel.querySelector('[data-carousel-next]');
        const currentLabel = carousel.querySelector('[data-carousel-current]');

        if (images.length <= 1) {
            return;
        }

        let index = 0;
        let hoverInterval = null;

        function updateCarousel(newIndex) {
            index = newIndex;

            if (index < 0) {
                index = images.length - 1;
            }

            if (index >= images.length) {
                index = 0;
            }

            images.forEach(function (img, imgIndex) {
                img.classList.remove('active');
                img.style.opacity = '0';
                img.style.zIndex = '1';

                if (imgIndex === index) {
                    img.classList.add('active');
                    img.style.opacity = '1';
                    img.style.zIndex = '2';
                }
            });

            if (currentLabel) {
                currentLabel.textContent = String(index + 1);
            }
        }

        function goNext() {
            updateCarousel(index + 1);
        }

        function goPrev() {
            updateCarousel(index - 1);
        }

        function stopHoverAuto() {
            if (hoverInterval) {
                clearInterval(hoverInterval);
                hoverInterval = null;
            }
        }

        function startHoverAuto() {
            stopHoverAuto();
            hoverInterval = setInterval(function () {
                goNext();
            }, 2200);
        }

        if (prevBtn) {
            prevBtn.onclick = function (e) {
                e.preventDefault();
                e.stopPropagation();
                stopHoverAuto();
                goPrev();
            };
        }

        if (nextBtn) {
            nextBtn.onclick = function (e) {
                e.preventDefault();
                e.stopPropagation();
                stopHoverAuto();
                goNext();
            };
        }

        carousel.addEventListener('mouseenter', function () {
            startHoverAuto();
        });

        carousel.addEventListener('mouseleave', function () {
            stopHoverAuto();
        });

        updateCarousel(0);
    });

   

    if (statusFilter && archiveFilter) {
        function syncArchiveFilterState() {
            if (statusFilter.value === 'archived') {
                archiveFilter.disabled = false;
            } else {
                archiveFilter.disabled = true;
                archiveFilter.value = 'all';
            }
        }

        syncArchiveFilterState();

        statusFilter.addEventListener('change', syncArchiveFilterState);
    }

    if (filterForm) {
        filterForm.addEventListener('submit', function () {
            sessionStorage.setItem('manageListingsScrollToResults', '1');
        });
    }

    document.querySelectorAll('.action-form-inline form, .action-form-inline, .remove-form').forEach(function (form) {
        form.addEventListener?.('submit', function () {
            sessionStorage.setItem('manageListingsScrollToResults', '1');
        });
    });

    if (sessionStorage.getItem('manageListingsScrollToResults') === '1' && resultsSection) {
        sessionStorage.removeItem('manageListingsScrollToResults');

        requestAnimationFrame(function () {
            resultsSection.scrollIntoView({
                behavior: 'smooth',
                block: 'start'
            });
        });
    }

    const previewOverlay = document.getElementById('previewOverlay');
    const closePreview = document.getElementById('closePreview');
    const previewImages = document.getElementById('previewImages');
    const previewTitle = document.getElementById('previewTitle');
    const previewPrice = document.getElementById('previewPrice');
    const previewDescription = document.getElementById('previewDescription');
    const previewCategory = document.getElementById('previewCategory');
    const previewCondition = document.getElementById('previewCondition');
    const previewStock = document.getElementById('previewStock');
    const previewLocation = document.getElementById('previewLocation');
    const previewDate = document.getElementById('previewDate');

    let previewCarouselInterval = null;

    function stopPreviewCarouselAuto() {
        if (previewCarouselInterval) {
            clearInterval(previewCarouselInterval);
            previewCarouselInterval = null;
        }
    }

    function initPreviewCarousel() {
        const carousel = previewImages.querySelector('[data-preview-carousel]');
        if (!carousel) {
            return;
        }

        const images = Array.from(carousel.querySelectorAll('[data-preview-image]'));
        const prevBtn = carousel.querySelector('[data-preview-prev]');
        const nextBtn = carousel.querySelector('[data-preview-next]');
        const currentLabel = carousel.querySelector('[data-preview-current]');

        if (images.length <= 1) {
            return;
        }

        let index = 0;

        function updateCarousel(newIndex) {
            index = newIndex;

            if (index < 0) {
                index = images.length - 1;
            }

            if (index >= images.length) {
                index = 0;
            }

            images.forEach(function (img, imgIndex) {
                img.classList.remove('active');
                img.style.opacity = '0';
                img.style.zIndex = '1';

                if (imgIndex === index) {
                    img.classList.add('active');
                    img.style.opacity = '1';
                    img.style.zIndex = '2';
                }
            });

            if (currentLabel) {
                currentLabel.textContent = String(index + 1);
            }
        }

        function goNext() {
            updateCarousel(index + 1);
        }

        function goPrev() {
            updateCarousel(index - 1);
        }

        if (prevBtn) {
            prevBtn.onclick = function (e) {
                e.preventDefault();
                e.stopPropagation();
                stopPreviewCarouselAuto();
                goPrev();
            };
        }

        if (nextBtn) {
            nextBtn.onclick = function (e) {
                e.preventDefault();
                e.stopPropagation();
                stopPreviewCarouselAuto();
                goNext();
            };
        }

        carousel.addEventListener('mouseenter', function () {
            stopPreviewCarouselAuto();
            previewCarouselInterval = setInterval(function () {
                goNext();
            }, 2400);
        });

        carousel.addEventListener('mouseleave', function () {
            stopPreviewCarouselAuto();
        });

        updateCarousel(0);
    }

    function closePreviewModal() {
        stopPreviewCarouselAuto();
        previewOverlay.classList.remove('show');
        document.body.style.overflow = '';
        previewImages.innerHTML = '';
        previewFitMode = 'cover';
        if (previewFitIcon) previewFitIcon.className = 'fa-solid fa-expand';
    }

    document.querySelectorAll('.preview-open').forEach(function (el) {
        el.addEventListener('click', function (e) {
            if (e.target.closest('.carousel-nav-btn')) {
                return;
            }

            const card = el.closest('.listing-card');
            const cardThumb = card.querySelector('.listing-thumb');
            const cardImages = Array.from(cardThumb.querySelectorAll('[data-carousel-image]'));

            previewTitle.textContent = card.dataset.title || '';
            previewPrice.textContent = card.dataset.price || '';
            previewDescription.textContent = card.dataset.description || '';
            previewCategory.textContent = card.dataset.category || '';
            previewCondition.textContent = card.dataset.condition || '';
            previewStock.textContent = card.dataset.stock || '';
            previewLocation.textContent = card.dataset.location || '';
            previewDate.textContent = card.dataset.date || '';

            if (cardImages.length > 0) {
                const imageHtml = cardImages.map(function (img, imgIndex) {
                    return `
                        <img
                            src="${img.getAttribute('src')}"
                            alt="${img.getAttribute('alt') || ''}"
                            class="listing-carousel-image ${imgIndex === 0 ? 'active' : ''}"
                            data-preview-image
                        >
                    `;
                }).join('');

                const hasMultiple = cardImages.length > 1;

                previewImages.innerHTML = `
                    <div class="listing-thumb ${hasMultiple ? 'has-multiple' : ''}" style="width:100%;height:100%;position:relative;" data-preview-carousel>
                        <div class="listing-carousel-track">
                            ${imageHtml}
                        </div>

                        ${hasMultiple ? `
                            <div class="carousel-count-badge">
                                <span data-preview-current>1</span>/${cardImages.length}
                            </div>

                            <button type="button" class="carousel-nav-btn prev" data-preview-prev>
                                <i class="fa-solid fa-chevron-left"></i>
                            </button>

                            <button type="button" class="carousel-nav-btn next" data-preview-next>
                                <i class="fa-solid fa-chevron-right"></i>
                            </button>
                        ` : ''}
                    </div>
                `;

                initPreviewCarousel();
            } else {
                previewImages.innerHTML = `
                    <div class="listing-thumb" style="width:100%;height:100%;position:relative;">
                        <div class="listing-thumb-fallback">
                            <i class="fa-solid fa-image"></i>
                        </div>
                    </div>
                `;
            }

            previewOverlay.classList.add('show');
            document.body.style.overflow = 'hidden';
        });
    });

    if (closePreview) {
        closePreview.addEventListener('click', function () {
            closePreviewModal();
        });
    }

    if (previewOverlay) {
        previewOverlay.addEventListener('click', function (e) {
            if (e.target === previewOverlay) {
                closePreviewModal();
            }
        });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && previewOverlay && previewOverlay.classList.contains('show')) {
            closePreviewModal();
        }
    });

    const previewFitBtn = document.getElementById('previewFitBtn');
    const previewFitIcon = document.getElementById('previewFitIcon');
    let previewFitMode = 'cover';

    if (previewFitBtn) {
        previewFitBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            const images = document.querySelectorAll('#previewImages [data-preview-image]');
            if (previewFitMode === 'cover') {
                previewFitMode = 'contain';
                images.forEach(function (img) {
                    img.style.objectFit = 'contain';
                });
                previewFitIcon.className = 'fa-solid fa-compress';
                previewFitBtn.title = 'Fill frame';
            } else {
                previewFitMode = 'cover';
                images.forEach(function (img) {
                    img.style.objectFit = 'cover';
                });
                previewFitIcon.className = 'fa-solid fa-expand';
                previewFitBtn.title = 'Fit full image';
            }
        });
    }
</script>

</body>
</html>