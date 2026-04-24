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

$totalListings = 0;
$activeListings = 0;
$latestListings = [];

$totalQuery = sqlsrv_query(
    $listingsConn,
    "SELECT COUNT(*) AS TOTAL_LISTINGS
     FROM LISTINGS
     WHERE ACCOUNT_NO = ?",
    [$user_id]
);

if ($totalQuery === false) {
    die(print_r(sqlsrv_errors(), true));
}

$totalRow = sqlsrv_fetch_array($totalQuery, SQLSRV_FETCH_ASSOC);
$totalListings = (int) ($totalRow['TOTAL_LISTINGS'] ?? 0);

$activeQuery = sqlsrv_query(
    $listingsConn,
    "SELECT COUNT(*) AS TOTAL_ACTIVE
     FROM LISTINGS
     WHERE ACCOUNT_NO = ?
       AND STATUS = 'active'",
    [$user_id]
);

if ($activeQuery === false) {
    die(print_r(sqlsrv_errors(), true));
}

$activeRow = sqlsrv_fetch_array($activeQuery, SQLSRV_FETCH_ASSOC);
$activeListings = (int) ($activeRow['TOTAL_ACTIVE'] ?? 0);

$listingsQuery = sqlsrv_query(
    $listingsConn,
    "SELECT TOP 4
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
        CREATED_AT
     FROM LISTINGS
     WHERE ACCOUNT_NO = ?
        AND STATUS = 'active'
     ORDER BY CREATED_AT DESC",
    [$user_id]
);

if ($listingsQuery === false) {
    die(print_r(sqlsrv_errors(), true));
}

while ($row = sqlsrv_fetch_array($listingsQuery, SQLSRV_FETCH_ASSOC)) {
    $latestListings[] = $row;
}

sqlsrv_close($authConn);
sqlsrv_close($listingsConn);

function formatListingDate($value)
{
    if ($value instanceof DateTime) {
        return $value->format('F j, Y');
    }

    return 'Date unavailable';
}

function formatMoneyValue($value)
{
    return '₱' . number_format((float) $value, 2);
}

function getStatusClass($status)
{
    $status = strtolower(trim((string) $status));

    return match ($status) {
        'active' => 'active',
        'inactive' => 'inactive',
        'archived' => 'archived',
        'flagged' => 'flagged',
        'removed' => 'removed',
        default => 'inactive',
    };
}

function getStatusLabel($status)
{
    $status = strtolower(trim((string) $status));

    return match ($status) {
        'active' => 'Active',
        'inactive' => 'Inactive',
        'archived' => 'Archived',
        'flagged' => 'Flagged',
        'removed' => 'Removed',
        default => 'Unknown',
    };
}

$listing_created = isset($_GET['listing']) && $_GET['listing'] === 'created';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seller Hub — LocalHustle</title>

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

            --gold: #d4a847;
            --blue-text: #2d5bba;
            --red-text: #b94141;
            --amber-text: #9a6700;
            --gray-text: #6b7280;

            --card-bg: rgba(255,255,255,0.9);
            --shadow-soft: 0 18px 50px rgba(15, 31, 20, 0.08);

            --radius-lg: 28px;
            --radius-md: 20px;
            --radius-sm: 14px;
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

        .page-body {
            padding: 28px;
        }

        .dashboard-grid {
            display: grid;
            gap: 22px;
            animation: pageEnter 0.34s ease;
        }

        .status-message {
            margin-bottom: 18px;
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
                margin-bottom: 18px;
                padding-top: 14px;
                padding-bottom: 14px;
            }
        }

        .hero-card {
            background: linear-gradient(135deg, #e6f4ec 0%, #f7f3e9 100%);
            border-radius: 30px;
            padding: 34px 36px;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 28px;
            position: relative;
            overflow: hidden;
        }

        .hero-card::before {
            content: '';
            position: absolute;
            top: -80px;
            right: -80px;
            width: 220px;
            height: 220px;
            border-radius: 50%;
            background: rgba(255,255,255,0.22);
        }

        .hero-card::after {
            content: '';
            position: absolute;
            bottom: -60px;
            left: -40px;
            width: 180px;
            height: 180px;
            border-radius: 50%;
            background: rgba(34,197,94,0.08);
        }

        .hero-left {
            max-width: 760px;
            position: relative;
            z-index: 1;
        }

        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 9px 15px;
            border-radius: 999px;
            background: rgba(255,255,255,0.60);
            color: var(--green-deep);
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin-bottom: 18px;
        }

        .hero-title {
            font-family: 'Bebas Neue', sans-serif;
            font-size: clamp(44px, 6vw, 66px);
            letter-spacing: 1.5px;
            line-height: 0.92;
            color: var(--text-main);
        }

        .hero-text {
            margin-top: 14px;
            font-size: 15px;
            line-height: 1.75;
            color: var(--text-soft);
            max-width: 650px;
        }

        .hero-user {
            margin-top: 12px;
            font-size: 13px;
            font-weight: 700;
            color: var(--green-mid);
        }

        .hero-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 24px;
            position: relative;
            z-index: 1;
        }

        .primary-btn,
        .secondary-btn {
            text-decoration: none;
            border-radius: 999px;
            padding: 13px 20px;
            font-size: 13px;
            font-weight: 700;
            transition: background 0.18s ease, color 0.18s ease, transform 0.18s ease, border-color 0.18s ease;
            border: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .primary-btn {
            background: #123f0f;
            color: #ffffff;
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

        .status-chip {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 11px 16px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            position: relative;
            z-index: 1;
            white-space: nowrap;
            background: rgba(34,197,94,0.14);
            color: #15803d;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
        }

        .summary-card {
            background: rgba(255,255,255,0.88);
            border-radius: 26px;
            padding: 24px;
            box-shadow: 0 12px 30px rgba(0,0,0,0.06);
            border: 1px solid rgba(23,32,24,0.06);
            transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
            position: relative;
            overflow: hidden;
        }

        .summary-card::after {
            content: '';
            position: absolute;
            inset: 0;
            border-radius: inherit;
            background: radial-gradient(circle at top right, rgba(34,197,94,0.08), transparent 50%);
            opacity: 0;
            transition: opacity 0.2s ease;
        }

        .summary-card:hover::after {
            opacity: 1;
        }

        .summary-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 18px 40px rgba(0,0,0,0.10);
            border-color: rgba(34,197,94,0.18);
        }

        .summary-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .summary-label {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            color: var(--text-faint);
        }

        .summary-icon {
            width: 46px;
            height: 46px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(34,197,94,0.10);
            color: var(--green-deep);
            transition: transform 0.18s ease, background 0.18s ease;
        }

        .summary-card:hover .summary-icon {
            transform: scale(1.08);
            background: rgba(34,197,94,0.16);
        }

        .summary-value {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 52px;
            letter-spacing: 1px;
            color: var(--green-deep);
            margin-top: 16px;
            line-height: 1;
        }

        .summary-meta {
            font-size: 13px;
            color: var(--text-soft);
            margin-top: 10px;
            line-height: 1.5;
        }

        .content-grid {
            display: grid;
            grid-template-columns: 1.7fr 1fr;
            gap: 22px;
        }

        .stack {
            display: grid;
            gap: 22px;
        }

        .section-card {
            background: rgba(255,255,255,0.88);
            border-radius: 26px;
            padding: 24px;
            box-shadow: 0 12px 30px rgba(0,0,0,0.06);
            border: 1px solid rgba(23,32,24,0.06);
            position: relative;
            overflow: hidden;
        }

        .section-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 18px;
        }

        .section-title {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 24px;
            letter-spacing: 1px;
            color: var(--text-main);
            line-height: 1;
        }

        .section-sub {
            font-size: 13px;
            color: var(--text-soft);
            margin-top: 5px;
            line-height: 1.5;
        }

        .section-link {
            text-decoration: none;
            color: var(--green-mid);
            font-size: 13px;
            font-weight: 700;
            padding-top: 4px;
        }

        .listing-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .listing-card {
            border: 1px solid rgba(23,32,24,0.06);
            background: rgba(255,255,255,0.72);
            border-radius: 22px;
            overflow: hidden;
            transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
            cursor: pointer;
        }

        .listing-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 18px 40px rgba(15,31,20,0.08);
            border-color: rgba(34,197,94,0.12);
        }

        .listing-thumb {
            position: relative;
            width: 100%;
            aspect-ratio: 16 / 11;
            background: linear-gradient(135deg, #eef5f1, #f6f3ee);
            overflow: hidden;
        }

        .listing-thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .listing-thumb-fallback {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-faint);
            font-size: 26px;
        }

        .listing-content {
            padding: 18px;
            display: grid;
            gap: 12px;
        }

        .listing-top-row {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
        }

        .listing-title {
            font-size: 16px;
            font-weight: 800;
            color: var(--text-main);
            line-height: 1.45;
        }

        .status-pill {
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
            background: rgba(107,114,128,0.12);
            color: #4b5563;
        }

        .status-pill.archived {
            background: rgba(139,148,136,0.14);
            color: #667061;
        }

        .status-pill.flagged {
            background: rgba(205,76,76,0.12);
            color: var(--red-text);
        }

        .status-pill.removed {
            background: rgba(205,76,76,0.10);
            color: #9f3131;
        }

        .listing-price {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 32px;
            letter-spacing: 0.6px;
            line-height: 1;
            color: var(--green-deep);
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

        .listing-bottom {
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

        .listing-action {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            font-weight: 700;
            color: var(--green-mid);
        }

        .placeholder-box {
            min-height: 170px;
            border-radius: 22px;
            border: 1px dashed rgba(23,32,24,0.10);
            background: linear-gradient(180deg, rgba(245,240,232,0.45), rgba(255,255,255,0.52));
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 22px;
            color: var(--text-soft);
            font-size: 14px;
            line-height: 1.7;
        }

        .placeholder-box i {
            font-size: 24px;
            color: var(--green-mid);
            margin-bottom: 10px;
        }

        .small-placeholder {
            min-height: 128px;
        }

        .logout-overlay {
            position: fixed;
            inset: 0;
            background: rgba(13,51,32,0.42);
            backdrop-filter: blur(4px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 100;
        }

        .logout-overlay.show {
            display: flex;
        }

        .logout-modal {
            width: min(380px, calc(100% - 24px));
            background: #fff;
            border-radius: 26px;
            padding: 28px;
            box-shadow: 0 22px 60px rgba(0,0,0,0.18);
            text-align: center;
        }

        .logout-icon {
            width: 58px;
            height: 58px;
            border-radius: 50%;
            margin: 0 auto 16px;
            background: rgba(205,76,76,0.12);
            color: var(--red-text);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
        }

        .logout-title {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 28px;
            letter-spacing: 1px;
            color: var(--text-main);
        }

        .logout-text {
            font-size: 14px;
            color: var(--text-soft);
            line-height: 1.7;
            margin-top: 8px;
        }

        .logout-actions {
            display: flex;
            gap: 10px;
            margin-top: 22px;
        }

        .logout-actions a,
        .logout-actions button {
            flex: 1;
            border: none;
            border-radius: 14px;
            padding: 12px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
        }

        .logout-actions a {
            background: var(--red-text);
            color: #fff;
            text-decoration: none;
        }

        .logout-actions button {
            background: var(--cream-soft);
            color: var(--text-main);
        }

        .marketplace-overlay {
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

        .marketplace-overlay.show {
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

        #sellerPreviewOverlay {
            position: fixed;
            inset: 0;
            background: rgba(13,51,32,0.52);
            backdrop-filter: blur(6px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 140;
            padding: 20px;
        }

        #sellerPreviewOverlay.show {
            display: flex;
        }

        .seller-preview-box {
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

        .seller-preview-left {
            position: relative;
            background: #eef5f1;
            overflow: hidden;
            min-height: 480px;
        }

        .seller-preview-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            position: absolute;
            inset: 0;
        }

        .seller-preview-img-fallback {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-faint);
            font-size: 32px;
            position: absolute;
            inset: 0;
        }

        .seller-preview-fit-btn {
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

        .seller-preview-fit-btn:hover {
            background: rgba(0,0,0,0.62);
        }

        .seller-preview-fit-btn i {
            font-size: 13px;
        }

        .seller-preview-right {
            display: flex;
            flex-direction: column;
            overflow-y: auto;
            max-height: min(88vh, 820px);
            background: #fff;
        }

        .seller-preview-right::-webkit-scrollbar { width: 5px; }
        .seller-preview-right::-webkit-scrollbar-thumb {
            background: rgba(20,83,45,0.30);
            border-radius: 999px;
        }
        .seller-preview-right::-webkit-scrollbar-track { background: transparent; }

        .seller-preview-header {
            padding: 26px 26px 20px;
            border-bottom: 1px solid rgba(235,227,213,0.85);
        }

        .seller-preview-header-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
        }

        .seller-preview-title {
            font-size: 22px;
            font-weight: 800;
            line-height: 1.25;
            color: var(--text-main);
            margin: 0 0 8px;
        }

        .seller-preview-price {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 40px;
            letter-spacing: 0.4px;
            line-height: 1;
            color: #b44b3c;
        }

        .seller-preview-close-btn {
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
            transition: background 0.18s ease, color 0.18s ease, border-color 0.18s ease;
            margin-top: 2px;
        }

        .seller-preview-close-btn:hover {
            background: rgba(205,76,76,0.14);
            color: #b94141;
            border-color: rgba(205,76,76,0.22);
        }

        .seller-preview-meta-grid {
            padding: 18px 26px;
            border-bottom: 1px solid rgba(235,227,213,0.85);
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px 20px;
        }

        .seller-preview-meta-item {
            display: flex;
            flex-direction: column;
            gap: 3px;
        }

        .seller-preview-meta-label {
            font-size: 10px;
            font-weight: 800;
            color: var(--text-faint);
            text-transform: uppercase;
            letter-spacing: 0.8px;
        }

        .seller-preview-meta-value {
            font-size: 13px;
            color: var(--text-main);
            line-height: 1.5;
        }

        .seller-preview-desc-section {
            padding: 18px 26px 26px;
            flex: 1;
        }

        .seller-preview-desc-label {
            font-size: 10px;
            font-weight: 800;
            color: var(--text-faint);
            text-transform: uppercase;
            letter-spacing: 0.8px;
            margin-bottom: 10px;
        }

        .seller-preview-desc-text {
            font-size: 14px;
            color: var(--text-soft);
            line-height: 1.85;
            white-space: pre-line;
            word-break: break-word;
        }

        @media (max-width: 780px) {
            .seller-preview-box {
                grid-template-columns: 1fr;
                max-height: 90vh;
                overflow-y: auto;
            }

            .seller-preview-left {
                min-height: 260px;
                aspect-ratio: 4 / 3;
                position: relative;
            }

            .seller-preview-right {
                max-height: none;
                overflow-y: visible;
            }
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

            .summary-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .content-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 860px) {
            .listing-grid {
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

            .hero-card {
                padding: 22px;
                border-radius: 24px;
                flex-direction: column;
                align-items: flex-start;
                gap: 18px;
            }

            .hero-title {
                font-size: 44px;
            }

            .summary-grid {
                grid-template-columns: 1fr;
            }

            .logout-actions,
            .modal-actions {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>

<div class="logout-overlay" id="logoutOverlay">
    <div class="logout-modal">
        <div class="logout-icon"><i class="fa-solid fa-right-from-bracket"></i></div>
        <div class="logout-title">Log Out?</div>
        <div class="logout-text">You'll be signed out of LocalHustle.</div>
        <div class="logout-actions">
            <a href="logout.php">Yes, Log Out</a>
            <button type="button" id="closeLogoutBtn">Cancel</button>
        </div>
    </div>
</div>

<div class="marketplace-overlay" id="marketplaceOverlay">
    <div class="modal-box">
        <div class="modal-title">Go to Marketplace?</div>
        <div class="modal-sub">
            You are about to leave the seller hub and return to the main marketplace.
        </div>
        <div class="modal-actions">
            <button type="button" class="secondary-btn" id="stayHereBtn">Stay Here</button>
            <button type="button" class="primary-btn" id="goMarketplaceBtn">Go to Marketplace</button>
        </div>
    </div>
</div>

<div id="sellerPreviewOverlay">
    <div class="seller-preview-box">

        <div class="seller-preview-left" id="sellerPreviewLeft">
            <div class="seller-preview-img-fallback" id="sellerPreviewFallback">
                <i class="fa-solid fa-image"></i>
            </div>
            <img src="" alt="" class="seller-preview-img" id="sellerPreviewImg" style="display:none;">
            <button type="button" class="seller-preview-fit-btn" id="sellerPreviewFitBtn" title="Fit full image">
                <i class="fa-solid fa-expand" id="sellerPreviewFitIcon"></i>
            </button>
        </div>

        <div class="seller-preview-right">
            <div class="seller-preview-header">
                <div class="seller-preview-header-top">
                    <div>
                        <div class="seller-preview-title" id="sellerPreviewTitle"></div>
                        <div class="seller-preview-price" id="sellerPreviewPrice"></div>
                    </div>
                    <button type="button" class="seller-preview-close-btn" id="sellerPreviewClose">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>

            <div class="seller-preview-meta-grid">
                <div class="seller-preview-meta-item">
                    <span class="seller-preview-meta-label">Category</span>
                    <span class="seller-preview-meta-value" id="sellerPreviewCategory"></span>
                </div>
                <div class="seller-preview-meta-item">
                    <span class="seller-preview-meta-label">Condition</span>
                    <span class="seller-preview-meta-value" id="sellerPreviewCondition"></span>
                </div>
                <div class="seller-preview-meta-item">
                    <span class="seller-preview-meta-label">Stock</span>
                    <span class="seller-preview-meta-value" id="sellerPreviewStock"></span>
                </div>
                <div class="seller-preview-meta-item">
                    <span class="seller-preview-meta-label">Location</span>
                    <span class="seller-preview-meta-value" id="sellerPreviewLocation"></span>
                </div>
                <div class="seller-preview-meta-item" style="grid-column: span 2;">
                    <span class="seller-preview-meta-label">Posted</span>
                    <span class="seller-preview-meta-value" id="sellerPreviewDate"></span>
                </div>
            </div>

            <div class="seller-preview-desc-section">
                <div class="seller-preview-desc-label">Description</div>
                <div class="seller-preview-desc-text" id="sellerPreviewDesc"></div>
            </div>
        </div>

    </div>
</div>

<div class="app-shell">

    <header class="top-nav">
        <div class="nav-side nav-side-left">
            <a href="#" class="brand" id="brandMarketplaceBtn">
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
        <div class="dashboard-grid">

            <?php if ($listing_created): ?>
                <div class="status-message success" id="statusMessage">
                    Listing created successfully. Your new post is now part of your seller hub.
                </div>
            <?php endif; ?>

            <section class="hero-card">
                <div class="hero-left">
                    <div class="hero-badge">
                        <i class="fa-solid fa-store"></i>
                        Seller Hub
                    </div>

                    <h1 class="hero-title">Manage your seller activity</h1>

                    <p class="hero-text">
                        Create listings, track performance, and stay updated with buyer interest — all in one place.
                    </p>

                    <div class="hero-user">
                        @<?= htmlspecialchars($username) ?>
                    </div>

                    <div class="hero-actions">
                        <a href="create_listing.php" class="primary-btn">
                            <i class="fa-solid fa-plus"></i>
                            Create Listing
                        </a>

                        <a href="manage_listings.php" class="secondary-btn">
                            <i class="fa-solid fa-pen-to-square"></i>
                            Manage Listings
                        </a>
                    </div>
                </div>

                <div class="status-chip">
                    <i class="fa-solid fa-circle-check"></i>
                    Verified Seller
                </div>
            </section>

            <section class="summary-grid">
                <div class="summary-card">
                    <div class="summary-top">
                        <div class="summary-label">Active Listings</div>
                        <div class="summary-icon">
                            <i class="fa-solid fa-bag-shopping"></i>
                        </div>
                    </div>

                    <div class="summary-value"><?= number_format($activeListings) ?></div>
                    <div class="summary-meta">
                        Listings currently visible and available to buyers.
                    </div>
                </div>

                <div class="summary-card">
                    <div class="summary-top">
                        <div class="summary-label">Total Listings</div>
                        <div class="summary-icon">
                            <i class="fa-solid fa-layer-group"></i>
                        </div>
                    </div>

                    <div class="summary-value"><?= number_format($totalListings) ?></div>
                    <div class="summary-meta">
                        Total items or offers you have published so far.
                    </div>
                </div>

                <div class="summary-card">
                    <div class="summary-top">
                        <div class="summary-label">Messages</div>
                        <div class="summary-icon">
                            <i class="fa-solid fa-comments"></i>
                        </div>
                    </div>

                    <div class="summary-value">0</div>
                    <div class="summary-meta">
                        Buyer conversations will appear here once messaging is added.
                    </div>
                </div>

                <div class="summary-card">
                    <div class="summary-top">
                        <div class="summary-label">Earnings</div>
                        <div class="summary-icon">
                            <i class="fa-solid fa-wallet"></i>
                        </div>
                    </div>

                    <div class="summary-value">₱0</div>
                    <div class="summary-meta">
                        Earnings stay at zero until completed transactions are tracked.
                    </div>
                </div>
            </section>

            <section class="content-grid">
                <div class="stack">
                    <section class="section-card">
                        <div class="section-head">
                            <div>
                                <div class="section-title">Latest Listings</div>
                                <div class="section-sub">
                                    Your most recent seller posts appear here so you can quickly review your active inventory.
                                </div>
                            </div>
                        </div>

                        <?php if (!empty($latestListings)): ?>
                            <div class="listing-grid">
                                <?php foreach ($latestListings as $listing): ?>
                                    <?php
                                    $listing_title = trim($listing['TITLE'] ?? '');
                                    $listing_category = trim($listing['CATEGORY'] ?? '');
                                    $listing_condition = trim($listing['ITEM_CONDITION'] ?? '');
                                    $listing_price = $listing['PRICE'] ?? 0;
                                    $listing_stock = (int) ($listing['STOCK_QTY'] ?? 0);
                                    $listing_province = trim($listing['PROVINCE'] ?? '');
                                    $listing_city = trim($listing['CITY'] ?? '');
                                    $listing_image = trim($listing['PRIMARY_IMAGE_PATH'] ?? '');
                                    $listing_status = trim($listing['STATUS'] ?? '');
                                    $listing_created_at = $listing['CREATED_AT'] ?? null;

                                    $listing_status_class = getStatusClass($listing_status);
                                    $listing_status_label = getStatusLabel($listing_status);

                                    $has_listing_image = false;
                                    if ($listing_image !== '') {
                                        $listing_image_full = __DIR__ . '/' . $listing_image;
                                        if (file_exists($listing_image_full)) {
                                            $has_listing_image = true;
                                        }
                                    }
                                    ?>
                                    <div class="listing-card seller-preview-trigger"
                                        data-title="<?= htmlspecialchars($listing_title) ?>"
                                        data-price="<?= htmlspecialchars(formatMoneyValue($listing_price)) ?>"
                                        data-description="<?= htmlspecialchars($listing['DESCRIPTION'] ?? '') ?>"
                                        data-category="<?= htmlspecialchars($listing_category) ?>"
                                        data-condition="<?= htmlspecialchars($listing_condition) ?>"
                                        data-stock="<?= htmlspecialchars((string) $listing_stock) ?>"
                                        data-location="<?= htmlspecialchars($listing_city . ', ' . $listing_province) ?>"
                                        data-date="<?= htmlspecialchars(formatListingDate($listing_created_at)) ?>"
                                        data-image="<?= $has_listing_image ? htmlspecialchars($listing_image) : '' ?>"
                                    >
                                        <div class="listing-thumb">
                                            <?php if ($has_listing_image): ?>
                                                <img src="<?= htmlspecialchars($listing_image) ?>" alt="<?= htmlspecialchars($listing_title) ?>">
                                            <?php else: ?>
                                                <div class="listing-thumb-fallback">
                                                    <i class="fa-solid fa-image"></i>
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <div class="listing-content">
                                            <div class="listing-top-row">
                                                <div class="listing-title"><?= htmlspecialchars($listing_title) ?></div>
                                                <div class="status-pill <?= htmlspecialchars($listing_status_class) ?>">
                                                    <?= htmlspecialchars($listing_status_label) ?>
                                                </div>
                                            </div>

                                            <div class="listing-price"><?= htmlspecialchars(formatMoneyValue($listing_price)) ?></div>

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
                                                    <span><?= htmlspecialchars($listing_stock) ?> in stock</span>
                                                </div>

                                                <div class="listing-meta-row">
                                                    <i class="fa-solid fa-location-dot"></i>
                                                    <span><?= htmlspecialchars($listing_city . ', ' . $listing_province) ?></span>
                                                </div>
                                            </div>

                                            <div class="listing-bottom">
                                                <div class="listing-date">
                                                    Posted <?= htmlspecialchars(formatListingDate($listing_created_at)) ?>
                                                </div>

                                                <div class="listing-action">
                                                    <i class="fa-solid fa-eye"></i>
                                                    View
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="placeholder-box">
                                <i class="fa-solid fa-box-open"></i>
                                <strong>You have no listings yet</strong>
                                <span>Create your first listing to start building your seller presence on LocalHustle.</span>
                            </div>
                        <?php endif; ?>
                    </section>
                </div>

                <div class="stack">
                    <section class="section-card">
                        <div class="section-head">
                            <div>
                                <div class="section-title">Buyer Messages</div>
                                <div class="section-sub">
                                    Conversations from interested buyers will appear here once messaging becomes available.
                                </div>
                            </div>
                        </div>

                        <div class="placeholder-box small-placeholder">
                            <i class="fa-solid fa-comments"></i>
                            <strong>No buyer messages yet</strong>
                            <span>Recent conversations and unread counts can be shown here later.</span>
                        </div>
                    </section>

                    <section class="section-card">
                        <div class="section-head">
                            <div>
                                <div class="section-title">Earnings Overview</div>
                                <div class="section-sub">
                                    Sales totals and completed transaction earnings will appear here once transactions are built.
                                </div>
                            </div>
                        </div>

                        <div class="placeholder-box small-placeholder">
                            <i class="fa-solid fa-wallet"></i>
                            <strong>No completed sales yet</strong>
                            <span>Earnings remain at zero until completed sales are tracked in your flow.</span>
                        </div>
                    </section>
                </div>
            </section>

        </div>
    </main>
</div>

<script>

    const statusMessage = document.getElementById('statusMessage');

    if (statusMessage) {
        setTimeout(function () {
            statusMessage.classList.add('hide');
        }, 2800);

        setTimeout(function () {
            statusMessage.remove();
        }, 3400);
    }


    const avatarBtn = document.getElementById('avatarBtn');
    const avatarPanel = document.getElementById('avatarPanel');
    const openLogoutBtn = document.getElementById('openLogoutBtn');
    const logoutOverlay = document.getElementById('logoutOverlay');
    const closeLogoutBtn = document.getElementById('closeLogoutBtn');

    const brandMarketplaceBtn = document.getElementById('brandMarketplaceBtn');
    const marketplaceOverlay = document.getElementById('marketplaceOverlay');
    const stayHereBtn = document.getElementById('stayHereBtn');
    const goMarketplaceBtn = document.getElementById('goMarketplaceBtn');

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

    if (openLogoutBtn && logoutOverlay) {
        openLogoutBtn.addEventListener('click', function (e) {
            e.preventDefault();
            avatarPanel.classList.remove('show');
            avatarBtn.classList.remove('open');
            logoutOverlay.classList.add('show');
        });
    }

    if (closeLogoutBtn && logoutOverlay) {
        closeLogoutBtn.addEventListener('click', function () {
            logoutOverlay.classList.remove('show');
        });
    }

    if (logoutOverlay) {
        logoutOverlay.addEventListener('click', function (e) {
            if (e.target === logoutOverlay) {
                logoutOverlay.classList.remove('show');
            }
        });
    }

    if (brandMarketplaceBtn && marketplaceOverlay) {
        brandMarketplaceBtn.addEventListener('click', function (e) {
            e.preventDefault();
            marketplaceOverlay.classList.add('show');
        });
    }

    if (stayHereBtn && marketplaceOverlay) {
        stayHereBtn.addEventListener('click', function () {
            marketplaceOverlay.classList.remove('show');
        });
    }

    if (goMarketplaceBtn) {
        goMarketplaceBtn.addEventListener('click', function () {
            window.location.href = 'index.php';
        });
    }

    if (marketplaceOverlay) {
        marketplaceOverlay.addEventListener('click', function (e) {
            if (e.target === marketplaceOverlay) {
                marketplaceOverlay.classList.remove('show');
            }
        });
    }

    const sellerPreviewOverlay = document.getElementById('sellerPreviewOverlay');
    const sellerPreviewClose = document.getElementById('sellerPreviewClose');
    const sellerPreviewImg = document.getElementById('sellerPreviewImg');
    const sellerPreviewFallback = document.getElementById('sellerPreviewFallback');
    const sellerPreviewFitBtn = document.getElementById('sellerPreviewFitBtn');
    const sellerPreviewFitIcon = document.getElementById('sellerPreviewFitIcon');

    let sellerFitMode = 'cover';

    document.querySelectorAll('.seller-preview-trigger').forEach(function (card) {
        card.addEventListener('click', function () {
            const img = card.dataset.image;

            document.getElementById('sellerPreviewTitle').textContent = card.dataset.title || '';
            document.getElementById('sellerPreviewPrice').textContent = card.dataset.price || '';
            document.getElementById('sellerPreviewCategory').textContent = card.dataset.category || '';
            document.getElementById('sellerPreviewCondition').textContent = card.dataset.condition || '';
            document.getElementById('sellerPreviewStock').textContent = card.dataset.stock || '';
            document.getElementById('sellerPreviewLocation').textContent = card.dataset.location || '';
            document.getElementById('sellerPreviewDate').textContent = card.dataset.date || '';
            document.getElementById('sellerPreviewDesc').textContent = card.dataset.description || '';

            sellerFitMode = 'cover';
            sellerPreviewFitIcon.className = 'fa-solid fa-expand';
            sellerPreviewImg.style.objectFit = 'cover';

            if (img) {
                sellerPreviewImg.src = img;
                sellerPreviewImg.alt = card.dataset.title || '';
                sellerPreviewImg.style.display = 'block';
                sellerPreviewFallback.style.display = 'none';
                sellerPreviewFitBtn.style.display = 'flex';
            } else {
                sellerPreviewImg.style.display = 'none';
                sellerPreviewFallback.style.display = 'flex';
                sellerPreviewFitBtn.style.display = 'none';
            }

            sellerPreviewOverlay.classList.add('show');
            document.body.style.overflow = 'hidden';
        });
    });

    if (sellerPreviewFitBtn) {
        sellerPreviewFitBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (sellerFitMode === 'cover') {
                sellerFitMode = 'contain';
                sellerPreviewImg.style.objectFit = 'contain';
                sellerPreviewFitIcon.className = 'fa-solid fa-compress';
                sellerPreviewFitBtn.title = 'Fill frame';
            } else {
                sellerFitMode = 'cover';
                sellerPreviewImg.style.objectFit = 'cover';
                sellerPreviewFitIcon.className = 'fa-solid fa-expand';
                sellerPreviewFitBtn.title = 'Fit full image';
            }
        });
    }

    function closeSellerPreview() {
        sellerPreviewOverlay.classList.remove('show');
        document.body.style.overflow = '';
        sellerFitMode = 'cover';
        if (sellerPreviewFitIcon) sellerPreviewFitIcon.className = 'fa-solid fa-expand';
    }

    if (sellerPreviewClose) {
        sellerPreviewClose.addEventListener('click', closeSellerPreview);
    }

    if (sellerPreviewOverlay) {
        sellerPreviewOverlay.addEventListener('click', function (e) {
            if (e.target === sellerPreviewOverlay) closeSellerPreview();
        });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && sellerPreviewOverlay && sellerPreviewOverlay.classList.contains('show')) {
            closeSellerPreview();
        }
    });
</script>

</body>
</html>