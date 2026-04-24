<?php
session_start();

if (empty($_SESSION['user_id'])) {
    header("Location: login.html");
    exit();
}

$is_logged_in = true;
$user_id = (int) $_SESSION['user_id'];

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
    sqlsrv_close($authConn);
    die(print_r(sqlsrv_errors(), true));
}

$user_name = 'there';
$user_initials = 'LH';
$seller_status = 'none';
$profile_image_path = '';
$has_profile_image = false;
$post_listing_link = 'apply_seller.php';

if ($is_logged_in) {
    $userQuery = sqlsrv_query(
        $authConn,
        "SELECT USERNAME, SELLER_STATUS, PROFILE_IMAGE
         FROM ACCOUNTS
         WHERE ACCOUNT_NO = ?",
        [$user_id]
    );

    if ($userQuery === false) {
        sqlsrv_close($authConn);
        sqlsrv_close($listingsConn);
        die(print_r(sqlsrv_errors(), true));
    }

    $userRow = sqlsrv_fetch_array($userQuery, SQLSRV_FETCH_ASSOC);

    if ($userRow === null) {
        sqlsrv_close($authConn);
        sqlsrv_close($listingsConn);
        session_destroy();
        header("Location: login.html?error=invalid");
        exit();
    }

    $user_name = trim($userRow['USERNAME'] ?? 'there');
    $seller_status = strtolower(trim($userRow['SELLER_STATUS'] ?? 'none'));
    $profile_image_path = trim($userRow['PROFILE_IMAGE'] ?? '');

    if ($profile_image_path !== '' && file_exists(__DIR__ . '/' . $profile_image_path)) {
        $has_profile_image = true;
    }

    if ($seller_status === 'approved') {
        $post_listing_link = 'create_listing.php';
    }
}

$user_initials = strtoupper(substr($user_name, 0, 2));
if ($user_initials === '') {
    $user_initials = 'LH';
}

$listing_categories = [
    'Clothing', 'Electronics', 'Home', 'Beauty', 'Books',
    'School Supplies', 'Accessories', 'Food', 'Vehicles',
    'Property Rental', 'Other'
];

$item_conditions = ['Brand-New', 'Pre-loved'];
$allowed_sort_filters = ['saved_latest', 'listing_latest', 'price_low', 'price_high'];

$current_search = trim($_GET['search'] ?? '');
$current_category_filter = trim($_GET['category'] ?? 'all');
$current_condition_filter = trim($_GET['condition'] ?? 'all');
$current_sort_filter = strtolower(trim($_GET['sort'] ?? 'saved_latest'));
$current_page = isset($_GET['page']) ? (int) $_GET['page'] : 1;

if ($current_category_filter !== 'all' && !in_array($current_category_filter, $listing_categories, true)) {
    $current_category_filter = 'all';
}
if ($current_condition_filter !== 'all' && !in_array($current_condition_filter, $item_conditions, true)) {
    $current_condition_filter = 'all';
}
if (!in_array($current_sort_filter, $allowed_sort_filters, true)) {
    $current_sort_filter = 'saved_latest';
}
if ($current_page < 1) {
    $current_page = 1;
}

$search = $current_search;
$category_filter = $current_category_filter;
$condition_filter = $current_condition_filter;
$sort_filter = $current_sort_filter;
$page = $current_page;

$listings_per_page = 6;
$offset = ($page - 1) * $listings_per_page;

$whereParts = ["L.STATUS = 'active'"];
$countParams = [];

if ($search !== '') {
    $whereParts[] = "(L.TITLE LIKE ? OR L.DESCRIPTION LIKE ?)";
    $countParams[] = '%' . $search . '%';
    $countParams[] = '%' . $search . '%';
}
if ($category_filter !== 'all') {
    $whereParts[] = "L.CATEGORY = ?";
    $countParams[] = $category_filter;
}
if ($condition_filter !== 'all') {
    $whereParts[] = "L.ITEM_CONDITION = ?";
    $countParams[] = $condition_filter;
}

$whereSql = implode(' AND ', $whereParts);

$orderSql = match ($sort_filter) {
    'listing_latest' => 'L.CREATED_AT DESC',
    'price_low'      => 'L.PRICE ASC, S.CREATED_AT DESC',
    'price_high'     => 'L.PRICE DESC, S.CREATED_AT DESC',
    default          => 'S.CREATED_AT DESC'
};

$countParamsWithUser = array_merge([$user_id], $countParams);

$countQuery = sqlsrv_query(
    $listingsConn,
    "SELECT COUNT(*) AS TOTAL_COUNT
     FROM SAVED_LISTINGS S
     INNER JOIN LISTINGS L ON L.LISTING_ID = S.LISTING_ID
     WHERE S.ACCOUNT_NO = ?
       AND $whereSql",
    $countParamsWithUser
);

if ($countQuery === false) {
    sqlsrv_close($authConn);
    sqlsrv_close($listingsConn);
    die(print_r(sqlsrv_errors(), true));
}

$countRow = sqlsrv_fetch_array($countQuery, SQLSRV_FETCH_ASSOC);
$total_listings = (int) ($countRow['TOTAL_COUNT'] ?? 0);
$total_pages = max(1, (int) ceil($total_listings / $listings_per_page));

if ($page > $total_pages) {
    $page = $total_pages;
    $offset = ($page - 1) * $listings_per_page;
}

$listQuerySql = "
    SELECT
        L.LISTING_ID, L.ACCOUNT_NO, L.TITLE, L.CATEGORY, L.ITEM_CONDITION,
        L.DESCRIPTION, L.PRICE, L.STOCK_QTY, L.PROVINCE, L.CITY,
        L.PRIMARY_IMAGE_PATH, L.STATUS, L.CREATED_AT,
        A.USERNAME AS SELLER_USERNAME,
        A.PROFILE_IMAGE AS SELLER_PROFILE_IMAGE
    FROM SAVED_LISTINGS S
    INNER JOIN LISTINGS L ON L.LISTING_ID = S.LISTING_ID
    LEFT JOIN LocalHustle_Auth.dbo.ACCOUNTS A ON A.ACCOUNT_NO = L.ACCOUNT_NO
    WHERE S.ACCOUNT_NO = ?
    AND $whereSql
    ORDER BY $orderSql
    OFFSET ? ROWS FETCH NEXT ? ROWS ONLY
";

$listParams = $countParamsWithUser;
$listParams[] = $offset;
$listParams[] = $listings_per_page;

$listingsQuery = sqlsrv_query($listingsConn, $listQuerySql, $listParams);
if ($listingsQuery === false) {
    sqlsrv_close($authConn);
    sqlsrv_close($listingsConn);
    die(print_r(sqlsrv_errors(), true));
}

$listings = [];
$listing_ids = [];
$saved_listing_ids = [];

while ($row = sqlsrv_fetch_array($listingsQuery, SQLSRV_FETCH_ASSOC)) {
    $listing_id = (int) ($row['LISTING_ID'] ?? 0);
    $listing_ids[] = $listing_id;

    $primary_image_path = trim((string) ($row['PRIMARY_IMAGE_PATH'] ?? ''));
    $has_primary_image = $primary_image_path !== '' && file_exists(__DIR__ . '/' . $primary_image_path);

    $seller_username = trim((string) ($row['SELLER_USERNAME'] ?? 'LocalHustle Seller'));
    if ($seller_username === '') $seller_username = 'LocalHustle Seller';

    $seller_profile_image = trim((string) ($row['SELLER_PROFILE_IMAGE'] ?? ''));
    $seller_has_profile_image = $seller_profile_image !== '' && file_exists(__DIR__ . '/' . $seller_profile_image);

    $seller_avatar_text = strtoupper(substr($seller_username, 0, 2));
    if ($seller_avatar_text === '') $seller_avatar_text = 'LH';

    $listings[$listing_id] = [
        'LISTING_ID'              => $listing_id,
        'ACCOUNT_NO'              => (int) ($row['ACCOUNT_NO'] ?? 0),
        'TITLE'                   => trim((string) ($row['TITLE'] ?? 'Untitled Listing')),
        'CATEGORY'                => trim((string) ($row['CATEGORY'] ?? 'Other')),
        'ITEM_CONDITION'          => trim((string) ($row['ITEM_CONDITION'] ?? '')),
        'DESCRIPTION'             => trim((string) ($row['DESCRIPTION'] ?? '')),
        'PRICE'                   => (float) ($row['PRICE'] ?? 0),
        'STOCK_QTY'               => (int) ($row['STOCK_QTY'] ?? 0),
        'PROVINCE'                => trim((string) ($row['PROVINCE'] ?? '')),
        'CITY'                    => trim((string) ($row['CITY'] ?? '')),
        'PRIMARY_IMAGE_PATH'      => $primary_image_path,
        'HAS_PRIMARY_IMAGE'       => $has_primary_image,
        'STATUS'                  => trim((string) ($row['STATUS'] ?? '')),
        'CREATED_AT'              => $row['CREATED_AT'] ?? null,
        'SELLER_USERNAME'         => $seller_username,
        'SELLER_PROFILE_IMAGE'    => $seller_profile_image,
        'SELLER_HAS_PROFILE_IMAGE'=> $seller_has_profile_image,
        'SELLER_AVATAR_TEXT'      => $seller_avatar_text,
        'IMAGES'                  => []
    ];
}

if (!empty($listing_ids)) {
    $imagePlaceholders = implode(',', array_fill(0, count($listing_ids), '?'));

    $imagesQuery = sqlsrv_query(
        $listingsConn,
        "SELECT LISTING_ID, IMAGE_ID, IMAGE_PATH, SORT_ORDER
         FROM LISTING_IMAGES
         WHERE LISTING_ID IN ($imagePlaceholders)
         ORDER BY LISTING_ID ASC, SORT_ORDER ASC, IMAGE_ID ASC",
        $listing_ids
    );

    if ($imagesQuery === false) {
        sqlsrv_close($authConn);
        sqlsrv_close($listingsConn);
        die(print_r(sqlsrv_errors(), true));
    }

    while ($img = sqlsrv_fetch_array($imagesQuery, SQLSRV_FETCH_ASSOC)) {
        $lid = (int) ($img['LISTING_ID'] ?? 0);
        $ipath = trim((string) ($img['IMAGE_PATH'] ?? ''));
        if ($lid > 0 && isset($listings[$lid]) && $ipath !== '' && file_exists(__DIR__ . '/' . $ipath)) {
            $listings[$lid]['IMAGES'][] = $ipath;
        }
    }
}

if ($is_logged_in && !empty($listing_ids)) {
    $savedPlaceholders = implode(',', array_fill(0, count($listing_ids), '?'));
    $savedParams = array_merge([$user_id], $listing_ids);

    $savedQuery = sqlsrv_query(
        $listingsConn,
        "SELECT LISTING_ID
         FROM SAVED_LISTINGS
         WHERE ACCOUNT_NO = ?
           AND LISTING_ID IN ($savedPlaceholders)",
        $savedParams
    );

    if ($savedQuery !== false) {
        while ($savedRow = sqlsrv_fetch_array($savedQuery, SQLSRV_FETCH_ASSOC)) {
            $saved_listing_ids[] = (int) $savedRow['LISTING_ID'];
        }
    }
}

foreach ($listings as $lid => $listing) {
    $image_set = [];
    if ($listing['HAS_PRIMARY_IMAGE'] && $listing['PRIMARY_IMAGE_PATH'] !== '') {
        $image_set[] = $listing['PRIMARY_IMAGE_PATH'];
    }
    foreach ($listing['IMAGES'] as $extra) {
        if (!in_array($extra, $image_set, true)) $image_set[] = $extra;
    }
    $listings[$lid]['IMAGES']       = $image_set;
    $listings[$lid]['IMAGE_COUNT']  = count($image_set);
    $listings[$lid]['HAS_MULTIPLE'] = count($image_set) > 1;
}

$listings = array_values($listings);

$result_start = $total_listings > 0 ? $offset + 1 : 0;
$result_end   = min($offset + $listings_per_page, $total_listings);

function formatMoneyValue($value): string
{
    return '₱' . number_format((float) $value, 2);
}

function formatListingDate($value): string
{
    if ($value instanceof DateTime) return $value->format('F j, Y');
    return 'Date unavailable';
}

function buildFeedQueryString(array $state, ?int $targetPage = null): string
{
    $params = [];
    if (($state['search'] ?? '') !== '') $params['search'] = $state['search'];
    if (($state['category'] ?? 'all') !== 'all') $params['category'] = $state['category'];
    if (($state['condition'] ?? 'all') !== 'all') $params['condition'] = $state['condition'];
    if (($state['sort'] ?? 'saved_latest') !== 'saved_latest') $params['sort'] = $state['sort'];
    $p = $targetPage ?? ($state['page'] ?? 1);
    if ((int) $p > 1) $params['page'] = (int) $p;
    return http_build_query($params);
}

function buildFeedPageLink(array $state, int $targetPage): string
{
    $query = buildFeedQueryString($state, $targetPage);
    return 'saved.php' . ($query !== '' ? '?' . $query : '');
}

$currentState = [
    'search'    => $search,
    'category'  => $category_filter,
    'condition' => $condition_filter,
    'sort'      => $sort_filter,
    'page'      => $page
];

$prev_link = buildFeedPageLink($currentState, max(1, $page - 1));
$next_link = buildFeedPageLink($currentState, min($total_pages, $page + 1));

sqlsrv_close($authConn);
sqlsrv_close($listingsConn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Marketplace Feed — LocalHustle</title>

    <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=DM+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">

    <style>
        :root {
            --green-deep: #0d3320;
            --green-dark: #14532d;
            --green-mid: #1a6b38;
            --green-accent: #22c55e;
            --green-light: #86efac;
            --cream: #f6f3ee;
            --cream-soft: #fbf8f3;
            --cream-line: #ebe3d5;
            --text-main: #172018;
            --text-soft: #667061;
            --text-faint: #8b9488;
            --gold: #d4a847;
            --red-text: #b94141;
            --shadow-card: 0 12px 28px rgba(0,0,0,0.06);
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }
        html { scroll-behavior: smooth; }

        body {
            font-family: 'DM Sans', sans-serif;
            background:
                radial-gradient(circle at top left, rgba(34,197,94,0.08), transparent 30%),
                linear-gradient(180deg, #f6f3ee 0%, #eef5f1 100%);
            color: var(--text-main);
            min-height: 100vh;
        }

        a { text-decoration: none; }
        button, input, select, textarea { font: inherit; }

        /*TOP BAR BRO */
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

        .save-toast {
            position: fixed;
            right: 24px;
            bottom: 24px;
            background: #123f0f;
            color: #fff;
            padding: 13px 18px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 700;
            box-shadow: 0 14px 34px rgba(0,0,0,0.18);
            opacity: 0;
            transform: translateY(12px);
            pointer-events: none;
            transition: opacity 0.22s ease, transform 0.22s ease;
            z-index: 10000;
        }

        .save-toast.show {
            opacity: 1;
            transform: translateY(0);
        }

        .app-shell {
            width: min(1380px, calc(100% - 40px));
            margin: 24px auto;
            background: rgba(255,255,255,0.72);
            border: 1px solid rgba(255,255,255,0.65);
            border-radius: 34px;
            box-shadow: 0 24px 80px rgba(13,51,32,0.10);
            backdrop-filter: blur(10px);
            overflow: hidden;
        }



        .page-body { padding: 28px; }

        .feed-stack { display: grid; gap: 22px; animation: pageEnter 0.34s ease; }

        @keyframes pageEnter {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .hero-card {
            background: linear-gradient(
                135deg,
                #fde8e8 0%,   /* very light red */
                #fef3f2 40%,  /* soft pinkish cream */
                #f7f3e9 100%  /* original cream */
            );
            border-radius: 30px; padding: 32px 34px;
            position: relative; overflow: hidden;
            display: flex; align-items: flex-start; justify-content: space-between; gap: 24px;
        }
        .hero-card::before { content: ''; position: absolute; top: -80px; right: -80px; width: 220px; height: 220px; border-radius: 50%; background: rgba(255,255,255,0.22); }
        .hero-card::after {
            content: '';
            position: absolute;
            bottom: -70px;
            left: -50px;
            width: 190px;
            height: 190px;
            border-radius: 50%;
            background: rgba(224,75,75,0.055);
        }
        .hero-left { position: relative; z-index: 1; max-width: 760px; }

        .hero-badge {
            display: inline-flex; align-items: center; gap: 8px;
            padding: 9px 15px; border-radius: 999px;
            background: rgba(224,75,75,0.10);
            color: #b94141;
            font-size: 11px; font-weight: 800; letter-spacing: 1px; text-transform: uppercase; margin-bottom: 16px;
        }

        .hero-title { font-family: 'Bebas Neue', sans-serif; font-size: clamp(42px, 5vw, 62px); letter-spacing: 1.3px; line-height: 0.95; color: var(--text-main); }
        .hero-text { margin-top: 14px; font-size: 15px; line-height: 1.75; color: var(--text-soft); max-width: 650px; }

        .hero-stat {
            display: inline-flex; align-items: center; gap: 8px;
            padding: 11px 16px; border-radius: 999px;
            font-size: 12px; font-weight: 700; position: relative; z-index: 1; white-space: nowrap;
            background: rgba(224,75,75,0.12);
            color: #b94141;
        }

        .controls-card {
            background: rgba(255,255,255,0.88); border-radius: 26px;
            padding: 24px; box-shadow: var(--shadow-card); border: 1px solid rgba(23,32,24,0.06);
        }

        .controls-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; margin-bottom: 18px; }
        .section-title { font-family: 'Bebas Neue', sans-serif; font-size: 24px; letter-spacing: 1px; color: var(--text-main); line-height: 1; }
        .section-sub { font-size: 13px; color: var(--text-soft); margin-top: 6px; line-height: 1.6; }

        .filter-form { display: grid; gap: 14px; }
        .filter-row-primary {
            display: grid;
            grid-template-columns: minmax(260px, 1.6fr) 200px 200px 190px auto;
            gap: 12px; align-items: center;
        }

        .input, .select-input {
            width: 100%; border: 1px solid rgba(23,32,24,0.10);
            background: rgba(255,255,255,0.82); border-radius: 16px;
            padding: 14px 16px; font-size: 14px; color: var(--text-main);
            outline: none; transition: border-color 0.18s ease, box-shadow 0.18s ease;
        }
        .select-input {
            appearance: none; -webkit-appearance: none; -moz-appearance: none;
            background-image: linear-gradient(45deg, transparent 50%, #667061 50%), linear-gradient(135deg, #667061 50%, transparent 50%);
            background-position: calc(100% - 22px) calc(50% - 2px), calc(100% - 16px) calc(50% - 2px);
            background-size: 6px 6px, 6px 6px; background-repeat: no-repeat;
            padding-right: 42px; cursor: pointer;
        }
        .input:focus, .select-input:focus { border-color: rgba(34,197,94,0.35); box-shadow: 0 0 0 4px rgba(34,197,94,0.08); }

        .primary-btn, .secondary-btn, .ghost-btn {
            text-decoration: none; border-radius: 999px; padding: 13px 20px;
            font-size: 13px; font-weight: 700; border: none; cursor: pointer;
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            transition: background 0.18s ease, color 0.18s ease, transform 0.18s ease, border-color 0.18s ease;
        }
        .primary-btn { background: #123f0f; color: #fff; border: 1px solid #123f0f; }
        .primary-btn:hover { background: #185617; border-color: #185617; transform: translateY(-1px); }
        .secondary-btn { background: rgba(255,255,255,0.62); color: var(--text-main); border: 1px solid rgba(23,32,24,0.08); }
        .secondary-btn:hover { background: rgba(255,255,255,0.90); transform: translateY(-1px); }
        .ghost-btn { background: rgba(34,197,94,0.08); color: var(--green-mid); border: 1px solid rgba(34,197,94,0.16); }
        .ghost-btn:hover { background: rgba(34,197,94,0.14); transform: translateY(-1px); }

        .result-summary { display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap; margin-top: 6px; }
        .result-count { font-size: 13px; color: var(--text-soft); line-height: 1.6; }
        .active-filters { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; }
        .filter-pill {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 7px 12px; border-radius: 999px;
            background: rgba(34,197,94,0.10); color: var(--green-deep);
            font-size: 11px; font-weight: 800; letter-spacing: 0.3px; text-transform: uppercase;
        }

        .feed-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px; }

        .listing-card {
            border: 1px solid rgba(23,32,24,0.06); background: rgba(255,255,255,0.72);
            border-radius: 22px; overflow: hidden;
            transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
            box-shadow: 0 12px 28px rgba(0,0,0,0.05);
        }
        .listing-card:hover { transform: translateY(-3px); box-shadow: 0 18px 40px rgba(15,31,20,0.08); border-color: rgba(34,197,94,0.12); }


        .listing-card.removing {
            opacity: 0;
            transform: scale(0.94) translateY(16px);
            filter: blur(3px);
            pointer-events: none;

            transition:
                opacity 0.42s cubic-bezier(.22,.61,.36,1),
                transform 0.42s cubic-bezier(.22,.61,.36,1),
                filter 0.32s ease;
        }

        .listing-thumb {
            position: relative; width: 100%; aspect-ratio: 16 / 11;
            background: linear-gradient(135deg, #eef5f1, #f6f3ee);
            overflow: hidden; cursor: pointer;
        }
        .listing-thumb-fallback { width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; color: var(--text-faint); font-size: 28px; }

        .listing-carousel-track { position: relative; width: 100%; height: 100%; }
        .listing-carousel-image {
            position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; display: block;
            opacity: 0; z-index: 1; transition: opacity 0.28s ease; pointer-events: none;
        }
        .listing-carousel-image.active { opacity: 1; z-index: 2; pointer-events: auto; }

        .carousel-count-badge {
            position: absolute; top: 14px; right: 14px; z-index: 6;
            padding: 8px 12px; border-radius: 999px;
            background: rgba(255,255,255,0.92); color: var(--text-main);
            font-size: 12px; font-weight: 800; letter-spacing: 0.2px;
            box-shadow: 0 8px 18px rgba(0,0,0,0.08);
        }

        .listing-save-btn {
            position: absolute; top: 14px; left: 14px; z-index: 6;
            width: 42px; height: 42px; border-radius: 999px; border: none;
            background: rgba(255,255,255,0.94); color: rgba(23,32,24,0.48);
            display: flex; align-items: center; justify-content: center;
            font-size: 18px; cursor: pointer;
            transition: transform 0.18s ease, color 0.18s ease, background 0.18s ease;
            box-shadow: 0 8px 18px rgba(0,0,0,0.08);
        }
        
        .listing-save-btn:hover {
            transform: scale(1.06);
            color: #e04b4b;
            background: rgba(255,255,255,1);
        }

        .listing-save-btn.saved {
            color: #e04b4b;
            background: rgba(255,255,255,1);
        }

        .carousel-nav-btn {
            position: absolute; top: 50%; transform: translateY(-50%);
            width: 46px; height: 46px; border-radius: 999px; border: none;
            background: rgba(18,63,15,0.92); color: #fff;
            display: flex; align-items: center; justify-content: center;
            transition: background 0.18s ease, opacity 0.18s ease;
            box-shadow: 0 10px 24px rgba(18,63,15,0.16); z-index: 6;
            opacity: 0; pointer-events: none; cursor: pointer;
        }
        .listing-thumb.has-multiple:hover .carousel-nav-btn { opacity: 1; pointer-events: auto; }
        .carousel-nav-btn:hover { background: #185617; }
        .carousel-nav-btn.prev { left: 14px; }
        .carousel-nav-btn.next { right: 14px; }

        .listing-body { padding: 18px; display: grid; gap: 12px; }
        .listing-title { font-size: 16px; font-weight: 800; color: var(--text-main); line-height: 1.45; cursor: pointer; }
        .listing-title:hover { color: var(--green-mid); }

        .listing-price-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        .listing-price { font-family: 'Bebas Neue', sans-serif; font-size: 34px; letter-spacing: 0.6px; line-height: 1; color: var(--green-deep); }

        .listing-condition-pill {
            display: inline-flex; align-items: center; justify-content: center; white-space: nowrap;
            border-radius: 999px; padding: 8px 12px; font-size: 11px; font-weight: 800;
            letter-spacing: 0.3px; text-transform: uppercase;
        }
        .listing-condition-pill.brand-new { background: rgba(34,197,94,0.12); color: #15803d; }
        .listing-condition-pill.pre-loved { background: rgba(180,120,40,0.14); color: #9a6700; }

        .listing-meta { display: grid; gap: 8px; padding-top: 10px; border-top: 1px solid rgba(235,227,213,0.85); }
        .listing-meta-row { display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--text-soft); line-height: 1.6; }
        .listing-meta-row i { width: 14px; text-align: center; color: var(--green-mid); flex-shrink: 0; }

        .listing-seller { display: flex; align-items: center; gap: 10px; padding-top: 6px; }
        .seller-avatar {
            width: 32px; height: 32px; border-radius: 50%; flex-shrink: 0;
            background: linear-gradient(135deg, var(--green-mid), var(--green-accent));
            color: #fff; font-size: 11px; font-weight: 800;
            display: flex; align-items: center; justify-content: center;
        }
        .seller-avatar-image { object-fit: cover; display: block; border: 1px solid rgba(23,32,24,0.08); }
        .seller-text { font-size: 12px; color: var(--text-soft); line-height: 1.45; }
        .seller-text strong { color: var(--text-main); font-size: 13px; display: block; }

        .listing-footer { display: flex; align-items: center; gap: 10px; margin-top: 6px; }
        .listing-action-btn {
            width: 100%; border: none; border-radius: 14px; background: #123f0f; color: #fff;
            font-size: 13px; font-weight: 700; padding: 12px 14px;
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            cursor: pointer; transition: background 0.18s ease, transform 0.18s ease;
        }
        .listing-action-btn:hover { background: #185617; transform: translateY(-1px); }

        .pagination-card {
            background: rgba(255,255,255,0.88); border-radius: 24px; padding: 18px 20px;
            box-shadow: var(--shadow-card); border: 1px solid rgba(23,32,24,0.06);
        }
        .pagination-wrap { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        .pagination-info { font-size: 13px; color: var(--text-soft); }
        .pagination-actions { display: flex; align-items: center; gap: 10px; }
        .pagination-link {
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            min-width: 120px; border-radius: 999px; padding: 11px 16px;
            font-size: 13px; font-weight: 700; background: rgba(255,255,255,0.75);
            color: var(--text-main); border: 1px solid rgba(23,32,24,0.08);
            transition: background 0.18s ease, transform 0.18s ease, border-color 0.18s ease;
        }
        .pagination-link:hover { background: rgba(255,255,255,0.95); transform: translateY(-1px); border-color: rgba(34,197,94,0.20); }
        .pagination-link.disabled { pointer-events: none; opacity: 0.45; }

        .empty-state {
            min-height: 280px; 
            border-radius: 24px; 
            border: 1px dashed rgba(23,32,24,0.10);
            background: linear-gradient(180deg, rgba(245,240,232,0.45), rgba(255,255,255,0.52));
            display: flex; 
            flex-direction: column; 
            align-items: center; 
            justify-content: center;
            text-align: center; 
            padding: 28px; 
            color: var(--text-soft); 
            font-size: 14px; 
            line-height: 1.8;
            animation: emptyRise 0.42s cubic-bezier(.22,.61,.36,1);
        }

        .empty-state .empty-heart {
            font-size: 30px;
            color: var(--green-mid);
            margin-bottom: 12px;
            animation: emptyHeartPulse 1.8s ease-in-out infinite;
        }

        .empty-state .primary-btn {
            margin-top: 14px;

            padding: 10px 20px;
            font-size: 14px;
            border-radius: 999px;

            display: inline-flex;
            align-items: center;
            gap: 8px;

            background: rgba(13, 83, 43, 0.08);
            color: var(--green-deep);
            border: 1px solid rgba(13, 83, 43, 0.15);

            box-shadow: none;
            transform: none;
            animation: none !important;
        }

        .empty-state .primary-btn:hover {
            background: rgba(13, 83, 43, 0.14);
        }
                
        .empty-state strong { 
            color: var(--text-main); 
            display: block; 
            font-size: 16px; 
            margin-bottom: 6px; 
        }

        @keyframes emptyRise {
            from {
                opacity: 0;
                transform: translateY(14px) scale(0.98);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        @keyframes emptyHeartPulse {
            0%, 100% {
                transform: scale(1);
                opacity: 0.9;
            }
            50% {
                transform: scale(1.12);
                opacity: 1;
            }
        }

        /* =====================
           PREVIEW MODAL — FIXED
        ===================== */
        .preview-overlay {
            position: fixed;
            inset: 0;
            background: rgba(13,51,32,0.52);
            backdrop-filter: blur(6px);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 120;
            padding: 20px;
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transition:
                opacity 0.32s ease,
                visibility 0.32s ease,
                backdrop-filter 0.32s ease;
        }

        .preview-overlay.show {
            opacity: 1;
            visibility: visible;
            pointer-events: auto;
        }

        .preview-overlay.closing {
            opacity: 0;
            pointer-events: none;
        }

        .preview-modal {
            width: min(1060px, 100%);
            height: min(88vh, 820px);
            background: #fff;
            border-radius: 28px;
            overflow: hidden;
            box-shadow: 0 32px 80px rgba(0,0,0,0.22);
            display: grid;
            grid-template-columns: 1fr 1fr;
            position: relative;
            transform: scale(0.985) translateY(8px);
            opacity: 0;
            transition:
                transform 0.34s cubic-bezier(.22,.61,.36,1),
                opacity 0.34s ease;
        }

        .preview-overlay.show .preview-modal {
            transform: scale(1) translateY(0);
            opacity: 1;
        }

        .preview-overlay.closing .preview-modal {
            transform: scale(0.985) translateY(8px);
            opacity: 0;
        }

        /* Close button — top-right of the whole modal, always visible */
        .preview-close-btn {
            position: absolute;
            top: 16px;
            right: 16px;
            width: 38px;
            height: 38px;
            border-radius: 50%;
            border: 1px solid rgba(23,32,24,0.12);
            background: rgba(255,255,255,0.95);
            color: var(--text-soft);
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            z-index: 30;
            font-size: 15px;
            transition: background 0.18s ease, color 0.18s ease, border-color 0.18s ease;
        }
        .preview-close-btn:hover {
            background: rgba(205,76,76,0.14);
            color: #b94141;
            border-color: rgba(205,76,76,0.25);
        }

        /* Left — image panel */
        .preview-media {
            position: relative;
            background: #eef5f1;
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }

        .preview-image-area {
            position: relative;
            flex: 1;
            overflow: hidden;
        }

        .preview-image {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            opacity: 0;
            transition: opacity 0.28s ease;
            display: block;
        }
        .preview-image.active { opacity: 1; }
        .preview-media.fit-mode .preview-image { object-fit: contain; background: #f6f3ee; }

        .preview-media-fallback {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-faint);
            font-size: 38px;
        }

        .preview-nav-btn {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            width: 46px; height: 46px; border-radius: 999px; border: none;
            background: rgba(18,63,15,0.88); color: #fff;
            display: flex; align-items: center; justify-content: center;
            z-index: 10; cursor: pointer;
            transition: background 0.18s ease;
            box-shadow: 0 8px 20px rgba(18,63,15,0.18);
        }
        .preview-nav-btn:hover { background: #185617; }
        .preview-nav-btn.prev { left: 16px; }
        .preview-nav-btn.next { right: 16px; }

        .preview-count-badge {
            position: absolute;
            top: 14px; left: 14px; z-index: 10;
            padding: 7px 12px; border-radius: 999px;
            background: rgba(255,255,255,0.92); color: var(--text-main);
            font-size: 11px; font-weight: 800;
            box-shadow: 0 6px 16px rgba(0,0,0,0.08);
        }

        /* Fit toggle — bottom-right of image area, never clipped */
        .preview-fit-btn {
            position: absolute;
            bottom: 14px; right: 14px; z-index: 10;
            width: 36px; height: 36px; border-radius: 50%; border: none;
            background: rgba(0,0,0,0.50); color: #fff;
            display: flex; align-items: center; justify-content: center;
            cursor: pointer; font-size: 13px;
            transition: background 0.18s ease;
        }
        .preview-fit-btn:hover { background: rgba(0,0,0,0.72); }

        /* Right — scrollable content panel */
        .preview-body {
            display: flex;
            flex-direction: column;
            overflow-y: auto;
            background: #fff;
        }
        .preview-body::-webkit-scrollbar { width: 5px; }
        .preview-body::-webkit-scrollbar-thumb { background: rgba(20,83,45,0.28); border-radius: 999px; }
        .preview-body::-webkit-scrollbar-track { background: transparent; }

        /* Header section inside right panel */
        .preview-body-header {
            padding: 24px 26px 18px;
            border-bottom: 1px solid rgba(235,227,213,0.85);
            padding-right: 62px; /* space for the close button */
        }

        .preview-title { font-size: 22px; font-weight: 800; line-height: 1.25; color: var(--text-main); margin-bottom: 8px; }
        .preview-price { font-family: 'Bebas Neue', sans-serif; font-size: 44px; line-height: 1; letter-spacing: 0.5px; color: #b84d3a; }

        .preview-info-grid {
            padding: 18px 26px;
            border-bottom: 1px solid rgba(235,227,213,0.85);
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px 20px;
        }
        .preview-info-block { display: flex; flex-direction: column; gap: 3px; }
        .preview-info-label { font-size: 10px; font-weight: 800; letter-spacing: 0.8px; text-transform: uppercase; color: var(--text-faint); }
        .preview-info-value { font-size: 14px; color: var(--text-main); line-height: 1.5; }

        .preview-desc-section {
            padding: 18px 26px;
            border-bottom: 1px solid rgba(235,227,213,0.85);
        }
        .preview-desc-label { font-size: 10px; font-weight: 800; letter-spacing: 0.8px; text-transform: uppercase; color: var(--text-faint); margin-bottom: 10px; }
        .preview-desc-box {
            background: rgba(245,240,232,0.60);
            border: 1px solid rgba(235,227,213,0.92);
            border-radius: 16px;
            padding: 14px 16px;
            font-size: 14px; color: var(--text-soft); line-height: 1.8;
            max-height: 180px; overflow-y: auto; white-space: pre-line;
        }
        .preview-desc-box::-webkit-scrollbar { width: 4px; }
        .preview-desc-box::-webkit-scrollbar-thumb { background: rgba(20,83,45,0.25); border-radius: 999px; }

        .preview-seller-section {
            padding: 16px 26px;
            border-bottom: 1px solid rgba(235,227,213,0.85);
            display: flex; align-items: center; gap: 12px;
        }
        .preview-seller-avatar {
            width: 42px; height: 42px; border-radius: 50%; flex-shrink: 0;
            background: linear-gradient(135deg, var(--green-mid), var(--green-accent));
            color: #fff; font-size: 12px; font-weight: 800;
            display: flex; align-items: center; justify-content: center;
        }
        .preview-seller-avatar-image { object-fit: cover; display: block; border: 1px solid rgba(23,32,24,0.08); }
        .preview-seller-text { font-size: 13px; color: var(--text-soft); line-height: 1.5; }
        .preview-seller-text strong { color: var(--text-main); display: block; font-size: 14px; }

        /* Action buttons — always at bottom of scroll, with padding so they're never clipped */
        .preview-actions {
            padding: 18px 26px 26px;
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: auto;
        }
        .preview-action-btn {
            flex: 1 1 0;
            min-width: 120px;
            border-radius: 14px; border: none;
            padding: 14px 16px; font-size: 13px; font-weight: 700;
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            cursor: pointer;
            transition: background 0.18s ease, transform 0.18s ease, border-color 0.18s ease;
        }
        .preview-action-btn.primary { background: #123f0f; color: #fff; }
        .preview-action-btn.primary:hover { background: #185617; transform: translateY(-1px); }
        .preview-action-btn.secondary { background: rgba(255,255,255,0.75); color: var(--text-main); border: 1px solid rgba(23,32,24,0.10); }
        .preview-action-btn.secondary:hover { background: rgba(255,255,255,0.94); transform: translateY(-1px); }

        .preview-action-btn.secondary.saved {
            color: #e04b4b;
            border-color: rgba(224,75,75,0.25);
            background: rgba(224,75,75,0.08);
        }

        .preview-action-btn.secondary.saved:hover {
            color: #c73535;
            border-color: rgba(224,75,75,0.34);
            background: rgba(224,75,75,0.14);
        }

        /* Mobile: stack the preview modal vertically */
        @media (max-width: 780px) {
            .preview-modal {
                grid-template-columns: 1fr;
                height: min(92vh, 900px);
                overflow-y: auto;
            }
            .preview-media {
                min-height: 260px;
                max-height: 320px;
            }
            .preview-body { overflow-y: visible; }
            .preview-actions { flex-direction: column; }
        }

        /* Gate + logout overlays */
        .gate-overlay, .logout-overlay {
            position: fixed; inset: 0;
            background: rgba(13,51,32,0.42); backdrop-filter: blur(4px);
            display: none; align-items: center; justify-content: center;
            z-index: 140; padding: 20px;
        }
        .gate-overlay.show, .logout-overlay.show { display: flex; }

        .modal-box { width: min(420px, 100%); background: #fff; border-radius: 24px; box-shadow: 0 22px 60px rgba(0,0,0,0.18); padding: 26px; }
        .modal-title { font-family: 'Bebas Neue', sans-serif; font-size: 30px; letter-spacing: 1px; color: var(--text-main); }
        .modal-sub { margin-top: 8px; font-size: 14px; color: var(--text-soft); line-height: 1.7; }
        .modal-actions { margin-top: 22px; display: flex; justify-content: space-between; gap: 10px; }
        .modal-actions button, .modal-actions a { flex: 1; }
        .logout-icon { width: 58px; height: 58px; border-radius: 50%; margin: 0 auto 16px; background: rgba(205,76,76,0.12); color: var(--red-text); display: flex; align-items: center; justify-content: center; font-size: 22px; }

        /* Responsive */
        @media (max-width: 1240px) {
            .top-nav { flex-wrap: wrap; }
            .nav-side-left, .nav-side-right { width: 100%; }
            .nav-side-right { justify-content: flex-end; }
            .filter-row-primary { grid-template-columns: 1fr 1fr 1fr; }
        }
        @media (max-width: 980px) { .feed-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 760px) {
            .app-shell { width: calc(100% - 20px); margin: 10px auto; border-radius: 24px; }
            .top-nav, .page-body { padding: 18px; }
            .icon-btn { width: 48px; height: 48px; }
            .avatar-btn { padding: 7px 12px 7px 7px; gap: 10px; }
            .avatar-name { display: none; }
            .dropdown-panel { width: 270px; }
            .hero-card { padding: 22px; border-radius: 24px; flex-direction: column; align-items: flex-start; gap: 18px; }
            .hero-title { font-size: 44px; }
            .controls-card, .pagination-card { padding: 18px; }
            .filter-row-primary { grid-template-columns: 1fr; }
            .feed-grid { grid-template-columns: 1fr; }
            .result-summary, .pagination-wrap, .modal-actions { flex-direction: column; align-items: stretch; }
        }
    </style>
</head>
<body>

<div class="logout-overlay" id="logoutOverlay">
    <div class="modal-box">
        <div class="logout-icon"><i class="fa-solid fa-right-from-bracket"></i></div>
        <div class="modal-title">Log Out?</div>
        <div class="modal-sub">You'll be signed out of LocalHustle.</div>
        <div class="modal-actions">
            <a href="logout.php" class="primary-btn">Yes, Log Out</a>
            <button type="button" class="secondary-btn" id="closeLogoutBtn">Cancel</button>
        </div>
    </div>
</div>

<div class="gate-overlay" id="gateOverlay">
    <div class="modal-box">
        <div class="modal-title">Sign In Required</div>
        <div class="modal-sub" id="gateModalBody">
            You need an account to do that. Join LocalHustle for free — it only takes a minute.
        </div>
        <div class="modal-actions">
            <a href="signup.html" class="primary-btn">
                <i class="fa-solid fa-user-plus"></i> Create Account
            </a>
            <a href="login.html" class="secondary-btn">
                <i class="fa-solid fa-right-to-bracket"></i> Sign In
            </a>
        </div>
    </div>
</div>

<!-- PREVIEW MODAL -->
<div class="preview-overlay" id="previewOverlay">
    <div class="preview-modal" id="previewModal">

        <!-- Close button — top-right of the whole modal -->
        <button type="button" class="preview-close-btn" id="previewCloseBtn">
            <i class="fa-solid fa-xmark"></i>
        </button>

        <!-- Left: image panel -->
        <div class="preview-media" id="previewMedia">
            <div class="preview-image-area" id="previewImageArea">
                <div class="preview-media-fallback" id="previewFallback">
                    <i class="fa-solid fa-image"></i>
                </div>
            </div>

            <div class="preview-count-badge" id="previewCountBadge" style="display:none;"></div>

            <button type="button" class="preview-nav-btn prev" id="previewPrevBtn" style="display:none;">
                <i class="fa-solid fa-chevron-left"></i>
            </button>
            <button type="button" class="preview-nav-btn next" id="previewNextBtn" style="display:none;">
                <i class="fa-solid fa-chevron-right"></i>
            </button>

            <button type="button" class="preview-fit-btn" id="previewFitBtn" style="display:none;" title="Fit full image">
                <i class="fa-solid fa-expand" id="previewFitIcon"></i>
            </button>
        </div>

        <!-- Right: scrollable content -->
        <div class="preview-body" id="previewBody">

            <div class="preview-body-header">
                <div class="preview-title" id="previewTitle"></div>
                <div class="preview-price" id="previewPrice"></div>
            </div>

            <div class="preview-info-grid">
                <div class="preview-info-block">
                    <div class="preview-info-label">Category</div>
                    <div class="preview-info-value" id="previewCategory">—</div>
                </div>
                <div class="preview-info-block">
                    <div class="preview-info-label">Condition</div>
                    <div class="preview-info-value" id="previewCondition">—</div>
                </div>
                <div class="preview-info-block">
                    <div class="preview-info-label">Stock</div>
                    <div class="preview-info-value" id="previewStock">—</div>
                </div>
                <div class="preview-info-block">
                    <div class="preview-info-label">Location</div>
                    <div class="preview-info-value" id="previewLocation">—</div>
                </div>
                <div class="preview-info-block" style="grid-column: span 2;">
                    <div class="preview-info-label">Posted</div>
                    <div class="preview-info-value" id="previewDate">—</div>
                </div>
            </div>

            <div class="preview-desc-section">
                <div class="preview-desc-label">Description</div>
                <div class="preview-desc-box" id="previewDescription"></div>
            </div>

            <div class="preview-seller-section">
                <div id="previewSellerAvatarWrap">
                    <div class="preview-seller-avatar">LH</div>
                </div>
                <div class="preview-seller-text">
                    <strong id="previewSellerName">Seller</strong>
                    <span>Active marketplace seller</span>
                </div>
            </div>

            <div class="preview-actions">
                <button type="button" class="preview-action-btn primary" id="previewMessageBtn">
                    <i class="fa-solid fa-comment-dots"></i> Message Seller
                </button>
                <button type="button" class="preview-action-btn secondary" id="previewSaveBtn">
                    <i class="fa-solid fa-heart"></i> Save Item
                </button>
            </div>

        </div>
    </div>
</div>

<div class="save-toast" id="saveToast">Item Saved!</div>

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
                <a href="saved.php" class="active">Saved</a>
                <a href="seller_page.php">Sell</a>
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
                            <img src="<?= htmlspecialchars($profile_image_path) ?>" alt="Profile" class="avatar-circle avatar-image">
                        <?php else: ?>
                            <div class="avatar-circle"><?= htmlspecialchars($user_initials) ?></div>
                        <?php endif; ?>

                        <div class="avatar-name"><?= htmlspecialchars($user_name) ?></div>
                        <div class="avatar-caret"><i class="fa-solid fa-chevron-down"></i></div>
                    </button>

                    <div class="dropdown-panel" id="avatarPanel">
                        <div class="dropdown-title">My Account</div>

                        <div class="dropdown-profile-head">
                            <?php if ($has_profile_image): ?>
                                <img src="<?= htmlspecialchars($profile_image_path) ?>" alt="Profile" class="dropdown-profile-avatar dropdown-profile-image">
                            <?php else: ?>
                                <div class="dropdown-profile-avatar"><?= htmlspecialchars($user_initials) ?></div>
                            <?php endif; ?>

                            <div>
                                <div class="dropdown-profile-name"><?= htmlspecialchars($user_name) ?></div>
                                <div class="dropdown-profile-sub">Saved marketplace items</div>
                            </div>
                        </div>

                        <a href="profile.php" class="dropdown-item">
                            <i class="fa-regular fa-user"></i>
                            <div>
                                <strong>Profile</strong>
                                <span>View your account details and personal info</span>
                            </div>
                        </a>

                        <a href="index.php" class="dropdown-item">
                            <i class="fa-solid fa-store"></i>
                            <div>
                                <strong>Go to Marketplace</strong>
                                <span>Return to the main LocalHustle marketplace page</span>
                            </div>
                        </a>

                        <a href="#" class="dropdown-item logout-item" id="openLogoutBtn">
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
        <div class="feed-stack">

            <section class="hero-card">
                <div class="hero-left">
                    <div class="hero-badge">
                        <i class="fa-solid fa-heart"></i> Your Saved Items
                    </div>

                    <h1 class="hero-title">
                        Items You’ve Saved For Later
                    </h1>

                    <p class="hero-text">
                        Revisit listings you liked, compare options, and connect with sellers when you're ready to take the next step.
                    </p>
                </div>

                <div class="hero-stat">
                    <i class="fa-solid fa-heart"></i>
                    <?= number_format($total_listings) ?> saved items
                </div>
            </section>

            <section class="controls-card">
                <div class="controls-head">
                    <div>
                        <div class="section-title">Search & Filters</div>
                        <div class="section-sub">Search by title, refine by category and condition, and sort the feed the way you want.</div>
                    </div>
                    <?php if ($search !== '' || $category_filter !== 'all' || $condition_filter !== 'all' || $sort_filter !== 'saved_latest'): ?>
                        <a href="saved.php" class="ghost-btn">
                            <i class="fa-solid fa-rotate-left"></i> Reset Filters
                        </a>
                    <?php endif; ?>
                </div>

                <form method="GET" action="saved.php" class="filter-form">
                    <div class="filter-row-primary">
                        <input type="text" name="search" class="input" placeholder="Search listings..." value="<?= htmlspecialchars($search) ?>">

                        <select name="category" class="select-input">
                            <option value="all" <?= $category_filter === 'all' ? 'selected' : '' ?>>All Categories</option>
                            <?php foreach ($listing_categories as $cat): ?>
                                <option value="<?= htmlspecialchars($cat) ?>" <?= $category_filter === $cat ? 'selected' : '' ?>><?= htmlspecialchars($cat) ?></option>
                            <?php endforeach; ?>
                        </select>

                        <select name="condition" class="select-input">
                            <option value="all" <?= $condition_filter === 'all' ? 'selected' : '' ?>>All Conditions</option>
                            <?php foreach ($item_conditions as $cond): ?>
                                <option value="<?= htmlspecialchars($cond) ?>" <?= $condition_filter === $cond ? 'selected' : '' ?>><?= htmlspecialchars($cond) ?></option>
                            <?php endforeach; ?>
                        </select>

                        <select name="sort" class="select-input">
                            <option value="saved_latest" <?= $sort_filter === 'saved_latest' ? 'selected' : '' ?>>Recently Saved</option>
                            <option value="listing_latest" <?= $sort_filter === 'listing_latest' ? 'selected' : '' ?>>Latest Listing</option>
                            <option value="price_low" <?= $sort_filter === 'price_low' ? 'selected' : '' ?>>Price: Low to High</option>
                            <option value="price_high" <?= $sort_filter === 'price_high' ? 'selected' : '' ?>>Price: High to Low</option>
                        </select>

                        <button type="submit" class="primary-btn">
                            <i class="fa-solid fa-filter"></i> Apply
                        </button>
                    </div>
                </form>

                <div class="result-summary">
                    <div class="result-count">
                        Showing <?= number_format($result_start) ?>–<?= number_format($result_end) ?> of <?= number_format($total_listings) ?> listings.
                    </div>
                    <div class="active-filters">
                        <?php if ($search !== ''): ?>
                            <div class="filter-pill"><i class="fa-solid fa-magnifying-glass"></i> <?= htmlspecialchars($search) ?></div>
                        <?php endif; ?>
                        <?php if ($category_filter !== 'all'): ?>
                            <div class="filter-pill"><i class="fa-solid fa-layer-group"></i> <?= htmlspecialchars($category_filter) ?></div>
                        <?php endif; ?>
                        <?php if ($condition_filter !== 'all'): ?>
                            <div class="filter-pill"><i class="fa-solid fa-tag"></i> <?= htmlspecialchars($condition_filter) ?></div>
                        <?php endif; ?>
                        <?php if ($sort_filter !== 'saved_latest'): ?>
                            <div class="filter-pill">
                                <i class="fa-solid fa-arrow-down-wide-short"></i>
                                <?= htmlspecialchars(match ($sort_filter) {
                                    'listing_latest' => 'Latest Listing',
                                    'price_low'      => 'Price Low to High',
                                    'price_high'     => 'Price High to Low',
                                    default          => 'Recently Saved'
                                }) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <?php if (!empty($listings)): ?>
                <section class="feed-grid">
                    <?php foreach ($listings as $listing): ?>
                        <?php
                        $listing_id          = (int) $listing['LISTING_ID'];
                        $listing_title       = $listing['TITLE'];
                        $listing_price       = $listing['PRICE'];
                        $listing_category    = $listing['CATEGORY'];
                        $listing_condition   = $listing['ITEM_CONDITION'];
                        $listing_description = $listing['DESCRIPTION'];
                        $listing_stock       = $listing['STOCK_QTY'];
                        $listing_city        = $listing['CITY'];
                        $listing_province    = $listing['PROVINCE'];
                        $listing_created     = $listing['CREATED_AT'];
                        $listing_images      = $listing['IMAGES'];
                        $image_count         = $listing['IMAGE_COUNT'];
                        $has_multiple        = $listing['HAS_MULTIPLE'];
                        $location_text       = trim($listing_city . ', ' . $listing_province, ', ');
                        $seller_username     = $listing['SELLER_USERNAME'];
                        $seller_avatar_text  = $listing['SELLER_AVATAR_TEXT'];
                        $seller_has_pic      = $listing['SELLER_HAS_PROFILE_IMAGE'];
                        $seller_pic          = $listing['SELLER_PROFILE_IMAGE'];
                        ?>
                        <article
                            class="listing-card"
                            data-listing-card
                            data-listing-id="<?= (int) $listing_id ?>"
                            data-title="<?= htmlspecialchars($listing_title) ?>"
                            data-price="<?= htmlspecialchars(formatMoneyValue($listing_price)) ?>"
                            data-description="<?= htmlspecialchars($listing_description) ?>"
                            data-category="<?= htmlspecialchars($listing_category) ?>"
                            data-condition="<?= htmlspecialchars($listing_condition) ?>"
                            data-stock="<?= htmlspecialchars((string) $listing_stock) ?>"
                            data-location="<?= htmlspecialchars($location_text) ?>"
                            data-date="<?= htmlspecialchars(formatListingDate($listing_created)) ?>"
                            data-seller-name="<?= htmlspecialchars($seller_username) ?>"
                            data-seller-avatar="<?= htmlspecialchars($seller_avatar_text) ?>"
                            data-seller-profile-image="<?= htmlspecialchars($seller_pic) ?>"
                            data-seller-has-profile-image="<?= $seller_has_pic ? '1' : '0' ?>"
                            data-image-count="<?= (int) $image_count ?>"
                            data-images='<?= htmlspecialchars(json_encode($listing_images), ENT_QUOTES, 'UTF-8') ?>'
                        >
                            <div class="listing-thumb <?= $has_multiple ? 'has-multiple' : '' ?>" data-preview-trigger>
                                <?php if (!empty($listing_images)): ?>
                                    <div class="listing-carousel-track">
                                        <?php foreach ($listing_images as $img_index => $img_path): ?>
                                            <img
                                                src="<?= htmlspecialchars($img_path) ?>"
                                                alt="<?= htmlspecialchars($listing_title) ?>"
                                                class="listing-carousel-image <?= $img_index === 0 ? 'active' : '' ?>"
                                                data-carousel-image
                                            >
                                        <?php endforeach; ?>
                                    </div>
                                    <?php if ($has_multiple): ?>
                                        <div class="carousel-count-badge" data-carousel-count>1/<?= (int) $image_count ?></div>
                                        <button type="button" class="carousel-nav-btn prev" data-carousel-prev><i class="fa-solid fa-chevron-left"></i></button>
                                        <button type="button" class="carousel-nav-btn next" data-carousel-next><i class="fa-solid fa-chevron-right"></i></button>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <div class="listing-thumb-fallback"><i class="fa-solid fa-image"></i></div>
                                <?php endif; ?>

                                <button
                                    type="button"
                                    class="listing-save-btn <?= in_array((int)$listing_id, $saved_listing_ids, true) ? 'saved' : '' ?>"
                                    data-save-btn
                                    data-gate="save"
                                    title="Save item"
                                >
                                    <i class="fa-solid fa-heart"></i>
                                </button>
                            </div>

                            <div class="listing-body">
                                <div class="listing-title" data-preview-trigger><?= htmlspecialchars($listing_title) ?></div>

                                <div class="listing-price-row">
                                    <div class="listing-price"><?= htmlspecialchars(formatMoneyValue($listing_price)) ?></div>
                                    <div class="listing-condition-pill <?= strtolower($listing_condition) === 'brand-new' ? 'brand-new' : 'pre-loved' ?>">
                                        <?= htmlspecialchars($listing_condition) ?>
                                    </div>
                                </div>

                                <div class="listing-meta">
                                    <div class="listing-meta-row"><i class="fa-solid fa-layer-group"></i><span><?= htmlspecialchars($listing_category) ?></span></div>
                                    <div class="listing-meta-row"><i class="fa-solid fa-box"></i><span><?= htmlspecialchars((string) $listing_stock) ?> in stock</span></div>
                                    <div class="listing-meta-row"><i class="fa-solid fa-location-dot"></i><span><?= htmlspecialchars($location_text) ?></span></div>
                                    <div class="listing-meta-row"><i class="fa-regular fa-calendar"></i><span>Posted <?= htmlspecialchars(formatListingDate($listing_created)) ?></span></div>
                                </div>

                                <div class="listing-seller">
                                    <?php if ($seller_has_pic): ?>
                                        <img src="<?= htmlspecialchars($seller_pic) ?>" alt="Seller" class="seller-avatar seller-avatar-image">
                                    <?php else: ?>
                                        <div class="seller-avatar"><?= htmlspecialchars($seller_avatar_text) ?></div>
                                    <?php endif; ?>
                                    <div class="seller-text">
                                        <strong><?= htmlspecialchars($seller_username) ?></strong>
                                        Marketplace seller
                                    </div>
                                </div>

                                <div class="listing-footer">
                                    <?php if ($is_logged_in): ?>
                                        <button type="button" class="listing-action-btn" data-message-btn>
                                            <i class="fa-solid fa-comment-dots"></i> Message Seller
                                        </button>
                                    <?php else: ?>
                                        <button type="button" class="listing-action-btn" data-gate="chat">
                                            <i class="fa-solid fa-comment-dots"></i> Message Seller
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </section>

                <section class="pagination-card">
                    <div class="pagination-wrap">
                        <div class="pagination-info">Page <?= number_format($page) ?> of <?= number_format($total_pages) ?></div>
                        <div class="pagination-actions">
                            <a href="<?= htmlspecialchars($prev_link) ?>" class="pagination-link <?= $page <= 1 ? 'disabled' : '' ?>">
                                <i class="fa-solid fa-arrow-left"></i> Previous
                            </a>
                            <a href="<?= htmlspecialchars($next_link) ?>" class="pagination-link <?= $page >= $total_pages ? 'disabled' : '' ?>">
                                Next <i class="fa-solid fa-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                </section>
            <?php else: ?>
                <section class="controls-card">
                    <div class="empty-state">
                        <i class="fa-solid fa-heart-crack empty-heart"></i>
                        <strong>No saved items yet</strong>
                        <span>Browse the marketplace and tap the heart on listings you want to revisit later.</span>

                        <a href="market_feed.php" class="primary-btn">
                            <i class="fa-solid fa-store"></i> Browse Marketplace
                        </a>
                    </div>
                </section>
            <?php endif; ?>

        </div>
    </main>
</div>

<script>
    const isLoggedIn = <?= $is_logged_in ? 'true' : 'false' ?>;

    const avatarBtn   = document.getElementById('avatarBtn');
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

    const openLogoutBtn  = document.getElementById('openLogoutBtn');
    const logoutOverlay  = document.getElementById('logoutOverlay');
    const closeLogoutBtn = document.getElementById('closeLogoutBtn');

    if (openLogoutBtn && logoutOverlay) {
        openLogoutBtn.addEventListener('click', function (e) {
            e.preventDefault();
            if (avatarPanel) avatarPanel.classList.remove('show');
            if (avatarBtn) avatarBtn.classList.remove('open');
            logoutOverlay.classList.add('show');
        });
    }
    if (closeLogoutBtn) closeLogoutBtn.addEventListener('click', function () { logoutOverlay.classList.remove('show'); });
    if (logoutOverlay) logoutOverlay.addEventListener('click', function (e) { if (e.target === logoutOverlay) logoutOverlay.classList.remove('show'); });

    const gateOverlay  = document.getElementById('gateOverlay');
    const gateModalBody = document.getElementById('gateModalBody');

    const gateMessages = {
        chat: 'You need an account to message sellers. Join LocalHustle for free — it only takes a minute.',
        save: 'Sign in to save listings and come back to them later.'
    };

    function openGate(type) {
        if (!gateOverlay || !gateModalBody) return;
        gateModalBody.textContent = gateMessages[type] || gateMessages.chat;
        gateOverlay.classList.add('show');
    }
    function closeGate() { if (gateOverlay) gateOverlay.classList.remove('show'); }

    if (gateOverlay) gateOverlay.addEventListener('click', function (e) { if (e.target === gateOverlay) closeGate(); });

    document.querySelectorAll('[data-gate]').forEach(function (el) {
        el.addEventListener('click', function (e) {
            if (!isLoggedIn) {
                e.preventDefault();
                e.stopPropagation();
                openGate(el.getAttribute('data-gate'));
            }
        });
    });

    function syncPreviewSaveButton(isSaved) {
        if (!previewSaveBtn) return;

        previewSaveBtn.classList.toggle('saved', isSaved);
        previewSaveBtn.innerHTML = isSaved
            ? '<i class="fa-solid fa-heart"></i> Saved'
            : '<i class="fa-solid fa-heart"></i> Save Item';
    }

    const saveToast = document.getElementById('saveToast');

    function showSaveToast(message) {
        if (!saveToast) return;

        saveToast.textContent = message;
        saveToast.classList.add('show');

        setTimeout(function () {
            saveToast.classList.remove('show');
        }, 1600);
    }

    function toggleSave(card, button) {
        const listingId = card.dataset.listingId;

        if (!listingId) return;

        fetch('save_listing.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: 'listing_id=' + encodeURIComponent(listingId)
        })
        .then(response => response.json())
        .then(data => {
            if (!data.success) {
                if (data.message === 'login_required') {
                    openGate('save');
                    return;
                }

                showSaveToast('Could not save item.');
                return;
            }

            button.classList.toggle('saved', data.saved);

            if (!data.saved) {
                showSaveToast('Removed from Saved');

                card.classList.add('removing');

                setTimeout(function () {
                    if (previewOverlay && previewOverlay.classList.contains('show')) {
                        closePreview();
                    }
                }, 180);

                setTimeout(function () {
                    card.remove();

                    const remainingCards = document.querySelectorAll('[data-listing-card]').length;

                    if (remainingCards === 0) {
                        window.location.href = 'saved.php';
                    }
                }, 420);

                return;
            }

            showSaveToast('Item Saved!');

        })
        .catch(() => {
            showSaveToast('Could not save item.');
        });
    }

    function setupListingCarousel(card) {
        const thumb     = card.querySelector('.listing-thumb');
        const images    = Array.from(card.querySelectorAll('[data-carousel-image]'));
        const prevBtn   = card.querySelector('[data-carousel-prev]');
        const nextBtn   = card.querySelector('[data-carousel-next]');
        const countBadge = card.querySelector('[data-carousel-count]');

        if (images.length <= 1) return;

        let currentIndex = 0;
        let hoverTimer = null;

        function showImage(index) {
            currentIndex = (index + images.length) % images.length;
            images.forEach(function (img, i) { img.classList.toggle('active', i === currentIndex); });
            if (countBadge) countBadge.textContent = (currentIndex + 1) + '/' + images.length;
        }

        function startAuto() {
            stopAuto();
            hoverTimer = setInterval(function () { showImage(currentIndex + 1); }, 2200);
        }
        function stopAuto() { if (hoverTimer) { clearInterval(hoverTimer); hoverTimer = null; } }

        if (prevBtn) prevBtn.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); stopAuto(); showImage(currentIndex - 1); });
        if (nextBtn) nextBtn.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); stopAuto(); showImage(currentIndex + 1); });
        if (thumb) { thumb.addEventListener('mouseenter', startAuto); thumb.addEventListener('mouseleave', stopAuto); }

        showImage(0);
    }

    document.querySelectorAll('[data-listing-card]').forEach(setupListingCarousel);

    /* =====================
       PREVIEW MODAL
    ===================== */
    const previewOverlay   = document.getElementById('previewOverlay');
    const previewCloseBtn  = document.getElementById('previewCloseBtn');
    const previewMedia     = document.getElementById('previewMedia');
    const previewImageArea = document.getElementById('previewImageArea');
    const previewFallback  = document.getElementById('previewFallback');
    const previewCountBadge = document.getElementById('previewCountBadge');
    const previewPrevBtn   = document.getElementById('previewPrevBtn');
    const previewNextBtn   = document.getElementById('previewNextBtn');
    const previewFitBtn    = document.getElementById('previewFitBtn');
    const previewFitIcon   = document.getElementById('previewFitIcon');

    const previewTitle     = document.getElementById('previewTitle');
    const previewPrice     = document.getElementById('previewPrice');
    const previewCategory  = document.getElementById('previewCategory');
    const previewCondition = document.getElementById('previewCondition');
    const previewStock     = document.getElementById('previewStock');
    const previewLocation  = document.getElementById('previewLocation');
    const previewDate      = document.getElementById('previewDate');
    const previewDescription = document.getElementById('previewDescription');
    const previewSellerName = document.getElementById('previewSellerName');
    const previewSellerAvatarWrap = document.getElementById('previewSellerAvatarWrap');
    const previewMessageBtn = document.getElementById('previewMessageBtn');
    const previewSaveBtn   = document.getElementById('previewSaveBtn');

    let activeImages = [];
    let activeIndex  = 0;
    let fitMode      = false;

    function clearModalImages() {
        Array.from(previewImageArea.querySelectorAll('.preview-image')).forEach(function (img) { img.remove(); });
    }

    function showModalImages() {
        clearModalImages();

        if (!activeImages.length) {
            previewFallback.style.display = 'flex';
            previewCountBadge.style.display = 'none';
            previewPrevBtn.style.display = 'none';
            previewNextBtn.style.display = 'none';
            previewFitBtn.style.display = 'none';
            return;
        }

        previewFallback.style.display = 'none';
        previewFitBtn.style.display = 'flex';

        activeImages.forEach(function (src, i) {
            const img = document.createElement('img');
            img.src = src;
            img.alt = 'Listing image';
            img.className = 'preview-image' + (i === activeIndex ? ' active' : '');
            previewImageArea.appendChild(img);
        });

        if (activeImages.length > 1) {
            previewCountBadge.style.display = 'inline-flex';
            previewPrevBtn.style.display = 'flex';
            previewNextBtn.style.display = 'flex';
        } else {
            previewCountBadge.style.display = 'none';
            previewPrevBtn.style.display = 'none';
            previewNextBtn.style.display = 'none';
        }

        previewCountBadge.textContent = (activeIndex + 1) + '/' + activeImages.length;
    }

    function buildSellerAvatar(name, avatarText, hasProfileImage, profileImagePath) {
        if (!previewSellerAvatarWrap) return;
        previewSellerAvatarWrap.innerHTML = '';

        if (hasProfileImage && profileImagePath) {
            const img = document.createElement('img');
            img.src = profileImagePath;
            img.alt = name;
            img.className = 'preview-seller-avatar preview-seller-avatar-image';
            previewSellerAvatarWrap.appendChild(img);
        } else {
            const circle = document.createElement('div');
            circle.className = 'preview-seller-avatar';
            circle.textContent = avatarText || 'LH';
            previewSellerAvatarWrap.appendChild(circle);
        }
    }

    function openPreviewFromCard(card) {
        if (!previewOverlay) return;

        previewTitle.textContent       = card.dataset.title || 'Untitled Listing';
        previewPrice.textContent       = card.dataset.price || '₱0.00';
        previewDescription.textContent = card.dataset.description || 'No description provided.';
        previewCategory.textContent    = card.dataset.category || '—';
        previewCondition.textContent   = card.dataset.condition || '—';
        previewStock.textContent       = card.dataset.stock || '—';
        previewLocation.textContent    = card.dataset.location || '—';
        previewDate.textContent        = card.dataset.date || '—';
        previewSellerName.textContent  = card.dataset.sellerName || 'LocalHustle Seller';

        buildSellerAvatar(
            card.dataset.sellerName || '',
            card.dataset.sellerAvatar || 'LH',
            card.dataset.sellerHasProfileImage === '1',
            card.dataset.sellerProfileImage || ''
        );

        try { activeImages = JSON.parse(card.dataset.images || '[]'); }
        catch (e) { activeImages = []; }

        activeIndex = 0;
        fitMode = false;
        previewMedia.classList.remove('fit-mode');
        if (previewFitIcon) previewFitIcon.className = 'fa-solid fa-expand';

        previewSaveBtn.dataset.listingId = card.dataset.listingId || '';
        syncPreviewSaveButton(
            card.querySelector('[data-save-btn]')?.classList.contains('saved')
        );

        showModalImages();

        const previewBody = document.getElementById('previewBody');
        if (previewBody) previewBody.scrollTop = 0;

        previewOverlay.classList.add('show');
        document.body.style.overflow = 'hidden';
    }

    function closePreview() {
        if (!previewOverlay) return;

        previewOverlay.classList.add('closing');
        previewOverlay.classList.remove('show');
        document.body.style.overflow = '';

        setTimeout(function () {
            previewOverlay.classList.remove('closing');

            clearModalImages();
            activeImages = [];
            activeIndex  = 0;
            fitMode      = false;
            previewMedia.classList.remove('fit-mode');
            if (previewFitIcon) previewFitIcon.className = 'fa-solid fa-expand';
        }, 340);
    }

    document.querySelectorAll('[data-listing-card]').forEach(function (card) {
        card.querySelectorAll('[data-preview-trigger]').forEach(function (trigger) {
            trigger.addEventListener('click', function (e) {
                e.preventDefault();
                openPreviewFromCard(card);
            });
        });

        const msgBtn = card.querySelector('[data-message-btn]');
        if (msgBtn) {
            msgBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (!isLoggedIn) { openGate('chat'); return; }
                alert('Message seller flow goes here later.');
            });
        }

        const saveBtn = card.querySelector('[data-save-btn]');
        if (saveBtn) {
            saveBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (!isLoggedIn) { openGate('save'); return; }
                toggleSave(card, saveBtn);
            });
        }
    });

    if (previewCloseBtn) previewCloseBtn.addEventListener('click', closePreview);
    if (previewOverlay) previewOverlay.addEventListener('click', function (e) { if (e.target === previewOverlay) closePreview(); });

    if (previewPrevBtn) {
        previewPrevBtn.addEventListener('click', function () {
            if (!activeImages.length) return;
            activeIndex = (activeIndex - 1 + activeImages.length) % activeImages.length;
            showModalImages();
        });
    }
    if (previewNextBtn) {
        previewNextBtn.addEventListener('click', function () {
            if (!activeImages.length) return;
            activeIndex = (activeIndex + 1) % activeImages.length;
            showModalImages();
        });
    }

    if (previewFitBtn) {
        previewFitBtn.addEventListener('click', function () {
            fitMode = !fitMode;
            previewMedia.classList.toggle('fit-mode', fitMode);
            previewFitIcon.className = fitMode ? 'fa-solid fa-compress' : 'fa-solid fa-expand';
        });
    }

    if (previewMessageBtn) {
        previewMessageBtn.addEventListener('click', function () {
            if (!isLoggedIn) { closePreview(); openGate('chat'); return; }
            alert('Message seller flow goes here later.');
        });
    }

    if (previewSaveBtn) {
        previewSaveBtn.addEventListener('click', function () {
            const listingId = previewSaveBtn.dataset.listingId;
            if (!listingId) return;

            if (!isLoggedIn) {
                openGate('save');
                return;
            }

            const card = document.querySelector('[data-listing-card][data-listing-id="' + listingId + '"]');
            if (!card) return;

            const cardSaveBtn = card.querySelector('[data-save-btn]');
            if (!cardSaveBtn) return;

            toggleSave(card, cardSaveBtn);

            setTimeout(function () {
                syncPreviewSaveButton(cardSaveBtn.classList.contains('saved'));
            }, 250);
        });
    }            
   

    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        if (previewOverlay && previewOverlay.classList.contains('show')) { closePreview(); return; }
        if (gateOverlay && gateOverlay.classList.contains('show')) { closeGate(); return; }
        if (logoutOverlay && logoutOverlay.classList.contains('show')) { logoutOverlay.classList.remove('show'); }
    });
</script>
</body>
</html>
