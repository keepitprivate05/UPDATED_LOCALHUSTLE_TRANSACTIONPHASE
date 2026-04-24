<?php
session_start();

$is_logged_in = isset($_SESSION['user_id']);
$user_id = $is_logged_in ? (int) $_SESSION['user_id'] : 0;

$user_name = 'there';
$user_initials = '';
$seller_status = 'none';
$profile_image_path = '';

$serverName = "Tys-PC\\SQLEXPRESS";

if ($is_logged_in) {
    $serverName = "Tys-PC\\SQLEXPRESS";
    $connectionOptions = [
        "Database" => "LocalHustle_Auth",
        "Uid"      => "",
        "PWD"      => ""
    ];

    $conn = sqlsrv_connect($serverName, $connectionOptions);
    if ($conn === false) {
        die(print_r(sqlsrv_errors(), true));
    }

    $has_profile_image_column = false;

    $column_check = sqlsrv_query(
        $conn,
        "SELECT 1
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_NAME = 'ACCOUNTS'
           AND COLUMN_NAME = 'PROFILE_IMAGE'"
    );

    if ($column_check !== false && sqlsrv_fetch_array($column_check, SQLSRV_FETCH_ASSOC)) {
        $has_profile_image_column = true;
    }

    if ($has_profile_image_column) {
        $user_query = sqlsrv_query(
            $conn,
            "SELECT USERNAME, SELLER_STATUS, PROFILE_IMAGE
             FROM ACCOUNTS
             WHERE ACCOUNT_NO = ?",
            [$user_id]
        );
    } else {
        $user_query = sqlsrv_query(
            $conn,
            "SELECT USERNAME, SELLER_STATUS
             FROM ACCOUNTS
             WHERE ACCOUNT_NO = ?",
            [$user_id]
        );
    }

    if ($user_query === false) {
        die(print_r(sqlsrv_errors(), true));
    }

    $user_row = sqlsrv_fetch_array($user_query, SQLSRV_FETCH_ASSOC);

    if ($user_row === null) {
        session_destroy();
        header("Location: login.html?error=invalid");
        exit();
    }

    $user_name = trim($user_row['USERNAME'] ?? 'there');
    $seller_status = strtolower(trim($user_row['SELLER_STATUS'] ?? 'none'));
    $profile_image_path = $has_profile_image_column ? trim($user_row['PROFILE_IMAGE'] ?? '') : '';

    sqlsrv_close($conn);
}

$user_initials = strtoupper(substr($user_name, 0, 2));

$post_listing_link = 'apply_seller.php';
if ($seller_status === 'approved') {
    $post_listing_link = 'create_listing.php';
}

$hero_primary_text = $is_logged_in ? 'Browse Listings' : 'Start Browsing';
$hero_primary_link = '#listings';

$hero_secondary_text = $is_logged_in ? 'Post a Listing' : 'List an Item';
$hero_secondary_link = $is_logged_in ? $post_listing_link : '#';

$hero_slides = [
    [
        'icon' => 'fa-mobile-screen',
        'title' => 'iPhone 13 — Like New',
        'price' => '₱28,000',
        'seller' => 'techseller_qc',
        'tag' => 'Hot Deal'
    ],
    [
        'icon' => 'fa-chair',
        'title' => 'Wooden Chair Set',
        'price' => '₱1,200',
        'seller' => 'mang_pedro',
        'tag' => 'Local Pick'
    ],
    [
        'icon' => 'fa-shoe-prints',
        'title' => 'Nike Air Max 90',
        'price' => '₱3,500',
        'seller' => 'sneakerhead_mnl',
        'tag' => 'Fresh Post'
    ]
];

function lhFormatMoney($value): string
{
    return '₱' . number_format((float) $value, 2);
}

function lhCategoryIcon(string $category): string
{
    return match ($category) {
        'Electronics' => 'fa-laptop',
        'Home' => 'fa-couch',
        'Clothing' => 'fa-shirt',
        'Vehicles' => 'fa-car',
        'Food' => 'fa-bowl-food',
        'Books' => 'fa-book',
        'Beauty' => 'fa-wand-magic-sparkles',
        'School Supplies' => 'fa-pencil',
        'Accessories' => 'fa-gem',
        'Property Rental' => 'fa-house',
        default => 'fa-tag',
    };
}

$sample_listings = [];
$saved_listing_ids = [];

$listingsConn = sqlsrv_connect($serverName, [
    "Database" => "LocalHustle_Listings",
    "Uid"      => "",
    "PWD"      => ""
]);

if ($listingsConn !== false) {
    $freshQuery = sqlsrv_query(
        $listingsConn,
        "SELECT TOP 4
            L.LISTING_ID,
            L.ACCOUNT_NO,
            L.TITLE,
            L.CATEGORY,
            L.ITEM_CONDITION,
            L.PRICE,
            L.DESCRIPTION,
            L.STOCK_QTY,
            L.CITY,
            L.PROVINCE,
            L.PRIMARY_IMAGE_PATH,
            L.CREATED_AT,
            A.USERNAME AS SELLER_USERNAME,
            A.PROFILE_IMAGE AS SELLER_PROFILE_IMAGE
         FROM LISTINGS L
         LEFT JOIN LocalHustle_Auth.dbo.ACCOUNTS A
            ON A.ACCOUNT_NO = L.ACCOUNT_NO
         WHERE L.STATUS = 'active'
         ORDER BY L.CREATED_AT DESC"
    );

    if ($freshQuery !== false) {
        while ($row = sqlsrv_fetch_array($freshQuery, SQLSRV_FETCH_ASSOC)) {
            $category = trim($row['CATEGORY'] ?? 'Other');
            $city = trim($row['CITY'] ?? '');
            $province = trim($row['PROVINCE'] ?? '');
            $location = trim($city . ', ' . $province, ', ');

            $primaryImage = trim($row['PRIMARY_IMAGE_PATH'] ?? '');
            $hasImage = $primaryImage !== '' && file_exists(__DIR__ . '/' . $primaryImage);

            $sellerProfileImage = trim($row['SELLER_PROFILE_IMAGE'] ?? '');
            $sellerHasProfileImage = $sellerProfileImage !== '' && file_exists(__DIR__ . '/' . $sellerProfileImage);
            $sellerName = trim($row['SELLER_USERNAME'] ?? 'LocalHustle Seller');
            $sellerAvatar = strtoupper(substr($sellerName, 0, 2));

            $sample_listings[] = [
                'listing_id' => (int) ($row['LISTING_ID'] ?? 0),
                'icon' => lhCategoryIcon($category),
                'title' => trim($row['TITLE'] ?? 'Untitled Listing'),
                'price' => lhFormatMoney($row['PRICE'] ?? 0),
                'location' => $location !== '' ? $location : 'Location unavailable',
                'seller' => $sellerName,
                'seller_avatar' => $sellerAvatar !== '' ? $sellerAvatar : 'LH',
                'seller_profile_image' => $sellerProfileImage,
                'seller_has_profile_image' => $sellerHasProfileImage,
                'category' => $category,
                'description' => trim($row['DESCRIPTION'] ?? ''),
                'stock' => (int) ($row['STOCK_QTY'] ?? 0),
                'date' => $row['CREATED_AT'] instanceof DateTime ? $row['CREATED_AT']->format('F j, Y') : 'Date unavailable',
                'images' => $hasImage ? [$primaryImage] : [],
                'condition' => trim($row['ITEM_CONDITION'] ?? 'Not specified'),
                'image' => $hasImage ? $primaryImage : '',
                'badge' => 'New'
            ];
        }
    }

    $fresh_listing_ids = array_column($sample_listings, 'listing_id');

    if (!empty($fresh_listing_ids)) {
        $placeholders = implode(',', array_fill(0, count($fresh_listing_ids), '?'));

        $imagesQuery = sqlsrv_query(
            $listingsConn,
            "SELECT LISTING_ID, IMAGE_PATH
            FROM LISTING_IMAGES
            WHERE LISTING_ID IN ($placeholders)
            ORDER BY LISTING_ID ASC, SORT_ORDER ASC, IMAGE_ID ASC",
            $fresh_listing_ids
        );

        if ($imagesQuery !== false) {
            while ($imgRow = sqlsrv_fetch_array($imagesQuery, SQLSRV_FETCH_ASSOC)) {
                $imgListingId = (int) ($imgRow['LISTING_ID'] ?? 0);
                $imgPath = trim($imgRow['IMAGE_PATH'] ?? '');

                if ($imgListingId <= 0 || $imgPath === '' || !file_exists(__DIR__ . '/' . $imgPath)) {
                    continue;
                }

                foreach ($sample_listings as &$listingItem) {
                    if ((int) $listingItem['listing_id'] === $imgListingId) {
                        if (!in_array($imgPath, $listingItem['images'], true)) {
                            $listingItem['images'][] = $imgPath;
                        }
                        break;
                    }
                }
                unset($listingItem);
            }
        }
    }

    if ($is_logged_in && !empty($fresh_listing_ids)) {
        $savedPlaceholders = implode(',', array_fill(0, count($fresh_listing_ids), '?'));
        $savedParams = array_merge([$user_id], $fresh_listing_ids);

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

    sqlsrv_close($listingsConn);
}

$testimonial_items = [
    [
        'name' => 'Raffy M.',
        'location' => 'Quezon City',
        'rating' => 5,
        'text' => 'Nabenta ko yung lumang laptop ko in 2 days. Ang smooth ng experience at ramdam na local talaga yung marketplace.'
    ],
    [
        'name' => 'Bea C.',
        'location' => 'Makati',
        'rating' => 5,
        'text' => 'Nakahanap ako ng acoustic guitar in great condition at sobrang dali kausap nung seller. Sulit and straightforward.'
    ],
    [
        'name' => 'Joy A.',
        'location' => 'Pasig',
        'rating' => 4,
        'text' => 'My small plant shop started getting real traction here. Clean setup, easy to browse, at mas personal yung transactions.'
    ]
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LocalHustle — Your Neighborhood Marketplace</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://unpkg.com/aos@2.3.4/dist/aos.css" rel="stylesheet">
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

            --hero-bg: linear-gradient(135deg, #dceadc 0%, #f3efe1 100%);
            --categories-bg: #edf5ef;
            --listings-bg: #dbe8dd;
            --how-bg: #e4f1e4;
            --testi-bg: #f2efe6;
            --cta-bg: linear-gradient(135deg, #d3ead6 0%, #eef1db 100%);
            --footer-bg: #112017;

            --text-main: #172018;
            --text-soft: #667061;
            --text-faint: #8b9488;
            --gold: #d4a847;

            --shadow-soft: 0 18px 50px rgba(15, 31, 20, 0.08);
            --shadow-card: 0 12px 28px rgba(0, 0, 0, 0.06);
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
            background: var(--cream);
            color: var(--text-main);
            overflow-x: hidden;
        }

        a {
            text-decoration: none;
        }

        .navbar {
            background: rgba(251, 248, 243, 0.96) !important;
            backdrop-filter: blur(14px);
            border-bottom: 1px solid rgba(23, 32, 24, 0.07);
            padding: 14px 0;
            transition: background 0.25s ease, box-shadow 0.25s ease;
        }

        .navbar.scrolled {
            background: rgba(251, 248, 243, 0.99) !important;
            box-shadow: 0 10px 28px rgba(0, 0, 0, 0.06);
        }

        .navbar-brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-family: 'Bebas Neue', sans-serif;
            font-size: 28px;
            letter-spacing: 2px;
            color: var(--green-deep) !important;
        }

        .nav-logo {
            width: 42px;
            height: 42px;
            object-fit: contain;
            display: block;
        }

        .navbar-brand span span {
            color: var(--green-accent);
        }

        .nav-link {
            color: var(--green-deep) !important;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0.4px;
            padding: 10px 16px !important;
            border-radius: 999px;
            transition: background 0.18s ease, color 0.18s ease, transform 0.18s ease;
        }

        .nav-link:hover {
            background: rgba(20, 83, 45, 0.08);
            color: var(--green-deep) !important;
            transform: translateY(-1px);
        }

        .btn-nav-signin {
            color: var(--green-deep) !important;
            border: 1px solid rgba(13, 51, 32, 0.16);
            background: rgba(255, 255, 255, 0.88);
            border-radius: 999px;
            padding: 10px 18px !important;
            font-weight: 700 !important;
            box-shadow: 0 6px 16px rgba(0,0,0,0.03);
        }

        .btn-nav-signin:hover {
            background: rgba(20, 83, 45, 0.08);
            border-color: rgba(13, 51, 32, 0.24);
        }

        .btn-nav-signup {
            background: #123f0f !important;
            color: #fff !important;
            border-radius: 999px;
            padding: 10px 20px !important;
            font-weight: 700 !important;
            box-shadow: 0 10px 22px rgba(18, 63, 15, 0.16);
        }

        .btn-nav-signup:hover {
            background: #185617 !important;
        }

        .btn-nav-dashboard {
          background: rgba(255, 255, 255, 0.95);
          color: var(--green-deep) !important;
          border: 1px solid rgba(13, 51, 32, 0.10);
          border-radius: 999px;
          padding: 8px 16px 8px 8px !important;
          font-size: 13px !important;
          font-weight: 700 !important;
          display: inline-flex;
          align-items: center;
          gap: 10px;
          box-shadow: 0 8px 20px rgba(0,0,0,0.06);
          transition: all 0.2s ease;
        }

        .btn-nav-dashboard:hover {
            background: rgba(255, 255, 255, 1);
            border-color: rgba(34, 197, 94, 0.22);
            transform: translateY(-1px);
        }

        .nav-avatar,
        .nav-avatar-image {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            flex-shrink: 0;
        }

        .nav-avatar {
            background: linear-gradient(135deg, var(--green-mid), var(--green-accent));
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.4px;
            border: 2px solid rgba(255,255,255,0.6);
        }

        .nav-avatar-image {
            object-fit: cover;
            display: block;
            border: 1px solid rgba(23, 32, 24, 0.08);
        }

        .hero {
            min-height: 100vh;
            display: flex;
            align-items: center;
            padding: 116px 0 70px;
            background: var(--hero-bg);
            position: relative;
            overflow: hidden;
        }

        .hero::before {
            content: '';
            position: absolute;
            inset: 0;
            background:
                radial-gradient(circle at 18% 22%, rgba(34, 197, 94, 0.08), transparent 18%),
                radial-gradient(circle at 78% 35%, rgba(20, 83, 45, 0.08), transparent 22%);
            pointer-events: none;
        }

        .hero-welcome,
        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255, 255, 255, 0.76);
            border: 1px solid rgba(23, 32, 24, 0.08);
            color: var(--green-deep);
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.3px;
            text-transform: uppercase;
            padding: 10px 15px;
            border-radius: 999px;
            margin-bottom: 22px;
        }

        .hero h1 {
            font-family: 'Bebas Neue', sans-serif;
            font-size: clamp(64px, 8vw, 104px);
            letter-spacing: 1.5px;
            line-height: 0.92;
            color: var(--text-main);
            margin-bottom: 18px;
        }

        .hero h1 .highlight {
            color: var(--green-mid);
        }

        .hero-sub {
            max-width: 560px;
            font-size: 15px;
            line-height: 1.85;
            color: var(--text-soft);
            margin-bottom: 34px;
        }

        .hero-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        .btn-primary-custom,
        .btn-outline-custom {
            border-radius: 999px;
            padding: 14px 22px;
            font-size: 13px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: transform 0.18s ease, background 0.18s ease, color 0.18s ease, border-color 0.18s ease;
        }

        .btn-primary-custom {
            background: #123f0f;
            color: #fff;
            border: 1px solid #123f0f;
            box-shadow: 0 12px 26px rgba(18, 63, 15, 0.18);
        }

        .btn-primary-custom:hover {
            background: #185617;
            color: #fff;
            transform: translateY(-1px);
        }

        .btn-outline-custom {
            background: rgba(255, 255, 255, 0.88);
            color: var(--green-deep);
            border: 1px solid rgba(13, 51, 32, 0.12);
        }

        .btn-outline-custom:hover {
            background: rgba(255, 255, 255, 0.98);
            color: var(--green-deep);
            border-color: rgba(34, 197, 94, 0.20);
            transform: translateY(-1px);
        }

        .hero-stats {
            display: flex;
            flex-wrap: wrap;
            gap: 30px;
            margin-top: 42px;
        }

        .stat-item {
            padding-left: 16px;
            border-left: 2px solid rgba(23, 32, 24, 0.10);
        }

        .stat-num {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 38px;
            line-height: 1;
            color: var(--green-deep);
            letter-spacing: 1px;
        }

        .stat-label {
            margin-top: 4px;
            font-size: 11px;
            letter-spacing: 1.3px;
            text-transform: uppercase;
            color: var(--text-faint);
        }

        .hero-visual {
            position: relative;
            height: 490px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .hero-carousel {
            width: 440px;
            height: 360px;
            position: relative;
        }

        .hero-carousel-card {
            position: absolute;
            top: 50%;
            left: 50%;
            width: 260px;
            background: rgba(255, 255, 255, 0.96);
            border: 1px solid rgba(23, 32, 24, 0.06);
            border-radius: 24px;
            box-shadow: 0 18px 38px rgba(0, 0, 0, 0.10);
            overflow: hidden;
            transition:
                transform 760ms cubic-bezier(0.22, 0.7, 0.2, 1),
                opacity 760ms ease,
                filter 760ms ease,
                box-shadow 760ms ease;
            transform-origin: center center;
        }

        .hero-carousel-card.center {
            z-index: 3;
            opacity: 1;
            filter: blur(0);
            transform: translate(-50%, -50%) scale(1);
            box-shadow: 0 26px 54px rgba(0, 0, 0, 0.14);
        }

        .hero-carousel-card.left {
            z-index: 2;
            opacity: 0.42;
            filter: blur(1.6px);
            transform: translate(-108%, -50%) scale(0.82);
        }

        .hero-carousel-card.right {
            z-index: 2;
            opacity: 0.42;
            filter: blur(1.6px);
            transform: translate(8%, -50%) scale(0.82);
        }

        .hero-carousel-card.hidden-left {
            z-index: 1;
            opacity: 0;
            filter: blur(2px);
            transform: translate(-140%, -50%) scale(0.82);
        }

        .hero-carousel-card.hidden-right {
            z-index: 1;
            opacity: 0;
            filter: blur(2px);
            transform: translate(40%, -50%) scale(0.82);
        }

        .hero-slide-visual {
            height: 180px;
            background: linear-gradient(135deg, #14532d, #1a6b38);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #86efac;
            font-size: 52px;
            position: relative;
        }

        .hero-slide-visual::after {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg, rgba(255,255,255,0.06), transparent 60%);
        }

        .hero-slide-body {
            padding: 16px;
        }

        .hero-slide-title {
            font-size: 18px;
            font-weight: 700;
            color: var(--text-main);
            line-height: 1.45;
        }

        .hero-slide-price {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 30px;
            color: var(--green-deep);
            line-height: 1;
            letter-spacing: 1px;
            margin-top: 10px;
        }

        .hero-slide-seller {
            font-size: 12px;
            color: var(--text-faint);
            margin-top: 8px;
        }

        .hero-slide-tag {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 12px;
            padding: 6px 10px;
            border-radius: 999px;
            background: rgba(34, 197, 94, 0.10);
            border: 1px solid rgba(34, 197, 94, 0.16);
            color: var(--green-deep);
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.8px;
            text-transform: uppercase;
        }

        .hero-carousel-controls {
             position: absolute;
             inset: 0;
             pointer-events: none;
             z-index: 20;
        }

        .hero-slide-btn {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            width: 54px;
            height: 54px;
            border-radius: 50%;
            border: none;
            background: rgba(18, 63, 15, 0.92);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background 0.22s ease, transform 0.22s ease, opacity 0.22s ease;
            box-shadow: 0 12px 26px rgba(18, 63, 15, 0.16);
            pointer-events: auto;
            z-index: 20;
        }

        .hero-slide-btn:hover {
            background: #185617;
        }

        .hero-slide-btn.prev {
            left: -26px;
        }

        .hero-slide-btn.next {
            right: -26px;
        }

        .hero-carousel-dots {
            position: absolute;
            bottom: -28px;
            left: 50%;
            transform: translateX(-50%);
            display: flex;
            gap: 10px;
        }

        .hero-slide-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: rgba(13, 51, 32, 0.16);
            transition: background 0.18s ease, transform 0.18s ease;
            cursor: pointer;
        }

        .hero-slide-dot.active {
            background: var(--green-deep);
            transform: scale(1.12);
        }

        .search-section {
            padding: 0 0 70px;
            background: var(--hero-bg);
        }

        .search-panel {
            background: rgba(255, 255, 255, 0.90);
            border: 1px solid rgba(23, 32, 24, 0.06);
            border-radius: 26px;
            box-shadow: var(--shadow-soft);
            padding: 16px;
        }

        .search-row {
            display: grid;
            grid-template-columns: 220px 1fr 170px;
            gap: 12px;
        }

        .search-select,
        .search-input {
            width: 100%;
            border: 1px solid rgba(23, 32, 24, 0.08);
            background: rgba(255, 255, 255, 0.86);
            border-radius: 18px;
            padding: 14px 16px;
            font-size: 14px;
            color: var(--text-main);
            outline: none;
        }

        .search-select {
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
        }

        .search-input:focus,
        .search-select:focus {
            border-color: rgba(34, 197, 94, 0.30);
            box-shadow: 0 0 0 4px rgba(34, 197, 94, 0.08);
        }

        .search-btn-inner {
            width: 100%;
            border: none;
            border-radius: 18px;
            background: #123f0f;
            color: #fff;
            font-size: 13px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: background 0.18s ease, transform 0.18s ease;
        }

        .search-btn-inner:hover {
            background: #185617;
            transform: translateY(-1px);
        }

        .section-label {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.8px;
            text-transform: uppercase;
            color: var(--text-faint);
            margin-bottom: 6px;
        }

        .section-title {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 48px;
            letter-spacing: 1.5px;
            line-height: 1;
            color: var(--text-main);
        }

        .categories-section,
        .listings-section,
        .how-section,
        .testi-section {
            padding: 82px 0;
        }

        .categories-section {
            background: var(--categories-bg);
        }

        .listings-section {
            background: var(--listings-bg);
        }

        .how-section {
            background: var(--how-bg);
        }

        .testi-section {
            background: var(--testi-bg);
        }

        .cat-card {
            background: rgba(255, 255, 255, 0.88);
            border: 1px solid rgba(23, 32, 24, 0.06);
            border-radius: 22px;
            padding: 24px 18px;
            text-align: center;
            display: block;
            transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
            box-shadow: 0 10px 26px rgba(0, 0, 0, 0.04);
        }

        .cat-card:hover {
            transform: translateY(-4px);
            border-color: rgba(34, 197, 94, 0.16);
            box-shadow: 0 18px 34px rgba(0, 0, 0, 0.07);
        }

        .cat-icon {
            width: 58px;
            height: 58px;
            margin: 0 auto 14px;
            border-radius: 18px;
            background: rgba(34, 197, 94, 0.10);
            color: var(--green-deep);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }

        .cat-name {
            font-size: 14px;
            font-weight: 700;
            color: var(--text-main);
        }

        .cat-count {
            margin-top: 6px;
            font-size: 12px;
            color: var(--text-soft);
        }

        .view-all {
            color: var(--green-mid);
            font-size: 13px;
            font-weight: 700;
            border-bottom: 1px solid rgba(26, 107, 56, 0.25);
            padding-bottom: 2px;
        }

        .view-all:hover {
            color: var(--green-deep);
            border-color: rgba(13, 51, 32, 0.30);
        }

        .listing-card {
            background: rgba(255, 255, 255, 0.94);
            border: 1px solid rgba(23, 32, 24, 0.06);
            border-radius: 22px;
            overflow: hidden;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.05);
            transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
            height: 100%;
            display: flex;
            flex-direction: column;
        }

        .listing-card:hover {
            transform: translateY(-5px);
            border-color: rgba(34, 197, 94, 0.16);
            box-shadow: 0 20px 42px rgba(0, 0, 0, 0.08);
        }

        .listing-image {
            position: relative;
            width: 100%;
            aspect-ratio: 16 / 11;
            background: linear-gradient(135deg, #1f6f43, #2e8b57);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            cursor: pointer;
        }

        .listing-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            position: relative;
            z-index: 1;
        }

        .listing-image > i {
            color: #86efac;
            font-size: 52px;
            position: relative;
            z-index: 1;
        }

        .listing-image::after {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg, rgba(255,255,255,0.06), transparent 65%);
            z-index: 2;
            pointer-events: none;
        }

        .listing-image:has(.listing-carousel-track)::after {
            display: none;
        }

        .listing-carousel-track .listing-carousel-image {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            opacity: 0;
            z-index: 1;
        }

        .listing-carousel-track .listing-carousel-image.active {
            opacity: 1;
            z-index: 3;
        }

        .listing-badge {
            position: absolute;
            top: 14px;
            left: 14px;
            background: rgba(255, 255, 255, 0.92);
            color: var(--green-deep);
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            padding: 4px 10px;
            border-radius: 999px;
        }

        .listing-carousel-track {
            position: relative;
            width: 100%;
            height: 100%;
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

        .carousel-count-badge {
            position: absolute;
            top: 14px;
            right: 14px;
            z-index: 6;
            padding: 8px 12px;
            border-radius: 999px;
            background: rgba(255,255,255,0.92);
            color: var(--text-main);
            font-size: 12px;
            font-weight: 800;
            box-shadow: 0 8px 18px rgba(0,0,0,0.08);
        }

        .carousel-nav-btn {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            width: 46px;
            height: 46px;
            border-radius: 999px;
            border: none;
            background: rgba(18,63,15,0.92);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background 0.18s ease, opacity 0.18s ease;
            box-shadow: 0 10px 24px rgba(18,63,15,0.16);
            z-index: 6;
            opacity: 0;
            pointer-events: none;
            cursor: pointer;
        }

        .listing-image.has-multiple:hover .carousel-nav-btn {
            opacity: 1;
            pointer-events: auto;
        }

        .carousel-nav-btn:hover {
            background: #185617;
        }

        .carousel-nav-btn.prev {
            left: 14px;
        }

        .carousel-nav-btn.next {
            right: 14px;
        }

        .listing-save {
            position: absolute;
            top: 14px;
            left: 14px;
            z-index: 5;
            width: 38px;
            height: 38px;
            border: none;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.94);
            color: rgba(23, 32, 24, 0.48);
            display: flex;
            align-items: center;
            justify-content: center;
            transition: transform 0.18s ease, color 0.18s ease, background 0.18s ease;
            font-size: 18px;
            cursor: pointer;
        }

        .listing-save:hover {
            transform: scale(1.08);
            color: #e04b4b;
            background: rgba(255,255,255,1);
        }

        .listing-save.saved {
            color: #e04b4b;
            background: rgba(255,255,255,1);
        }

        .listing-body {
            padding: 18px;
            display: grid;
            gap: 12px;
            flex: 1;
        }

        .listing-title {
            font-size: 15px;
            font-weight: 700;
            color: var(--text-main);
            line-height: 1.5;
            margin-bottom: 10px;
        }

        .listing-price {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 26px;
            line-height: 1;
            letter-spacing: 1px;
            color: var(--green-deep);
        }

        .listing-location {
            font-size: 12px;
            color: var(--text-soft);
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .listing-seller,
        .listing-rating {
            font-size: 12px;
            color: var(--text-soft);
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .listing-meta {
            display: grid;
            gap: 8px;
            margin-top: 12px;
            padding-top: 12px;
            border-top: 1px solid var(--cream-line);
        }

        .listing-action {
            width: 100%;
            margin-top: auto;
            border: none;
            border-radius: 14px;
            background: #123f0f;
            color: #fff;
            font-size: 13px;
            font-weight: 700;
            padding: 11px 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: background 0.18s ease, transform 0.18s ease;
        }

        /* Preview trigger cursor on listing cards */
        .listing-card { 
            cursor: default; 
        }
        .listing-img { 
            cursor: pointer; 
        }
        .listing-title { 
            cursor: pointer; 
        }
        .listing-title:hover { 
            color: var(--green-mid); 
        }

        .listing-action:hover {
            background: #185617;
            transform: translateY(-1px);
        }

        .step-card {
            background: rgba(255, 255, 255, 0.90);
            border: 1px solid rgba(23, 32, 24, 0.06);
            border-radius: 24px;
            padding: 30px 24px;
            text-align: center;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.05);
            transition: transform 0.18s ease, box-shadow 0.18s ease;
            height: 100%;
        }

        .step-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 18px 36px rgba(0, 0, 0, 0.08);
        }

        .step-num {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 62px;
            line-height: 1;
            color: rgba(13, 51, 32, 0.22);
        }

        .step-icon {
            width: 58px;
            height: 58px;
            margin: 10px auto 14px;
            border-radius: 18px;
            background: rgba(34, 197, 94, 0.10);
            color: var(--green-deep);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }

        .step-title {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 28px;
            letter-spacing: 1px;
            color: var(--text-main);
            margin-bottom: 10px;
        }

        .step-desc {
            font-size: 14px;
            color: var(--text-soft);
            line-height: 1.8;
        }

        .testi-card {
            background: rgba(255, 255, 255, 0.94);
            border: 1px solid rgba(23, 32, 24, 0.06);
            border-radius: 22px;
            padding: 24px;
            box-shadow: 0 10px 26px rgba(0, 0, 0, 0.05);
            transition: transform 0.18s ease, box-shadow 0.18s ease;
            height: 100%;
        }

        .testi-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 18px 36px rgba(0, 0, 0, 0.08);
        }

        .testi-stars {
            color: var(--gold);
            font-size: 15px;
            letter-spacing: 2px;
            margin-bottom: 12px;
        }

        .testi-text {
            font-size: 14px;
            color: var(--text-soft);
            line-height: 1.8;
            margin-bottom: 16px;
        }

        .testi-name {
            font-size: 14px;
            font-weight: 700;
            color: var(--text-main);
        }

        .testi-loc {
            margin-top: 4px;
            font-size: 12px;
            color: var(--text-faint);
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .cta-banner {
            padding: 82px 0;
            background: linear-gradient(135deg, #d3ead6 0%, #eef1db 100%);
            text-align: center;
        }

        .cta-banner h2 {
            font-family: 'Bebas Neue', sans-serif;
            font-size: clamp(50px, 7vw, 84px);
            letter-spacing: 2px;
            color: var(--green-deep);
            line-height: 0.95;
            margin-bottom: 14px;
        }

        .cta-banner p {
            font-size: 16px;
            color: var(--text-soft);
            margin-bottom: 28px;
        }

        .btn-dark-custom {
            background: #123f0f;
            color: #fff;
            border: none;
            border-radius: 999px;
            padding: 15px 24px;
            font-size: 13px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: background 0.18s ease, transform 0.18s ease;
        }

        .btn-dark-custom:hover {
            background: #185617;
            color: #fff;
            transform: translateY(-1px);
        }

        footer {
            background: var(--footer-bg);
            color: rgba(255, 255, 255, 0.68);
            padding: 60px 0 24px;
        }

        .footer-brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-family: 'Bebas Neue', sans-serif;
            font-size: 28px;
            letter-spacing: 2px;
            color: #fff;
            margin-bottom: 14px;
        }

        .footer-brand span span {
            color: var(--green-accent);
        }

        .footer-desc {
            max-width: 320px;
            font-size: 13px;
            line-height: 1.8;
            color: rgba(255, 255, 255, 0.56);
        }

        .footer-col h5 {
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1.6px;
            color: #fff;
            margin-bottom: 16px;
        }

        .footer-col ul {
            list-style: none;
            padding: 0;
        }

        .footer-col ul li {
            margin-bottom: 10px;
        }

        .footer-col ul li a {
            color: rgba(255, 255, 255, 0.56);
            font-size: 13px;
            text-decoration: none;
            transition: color 0.18s ease;
        }

        .footer-col ul li a:hover {
            color: var(--green-accent);
        }

        .footer-social {
            display: flex;
            gap: 10px;
            margin-top: 22px;
        }

        .footer-social a {
            width: 38px;
            height: 38px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.08);
            display: flex;
            align-items: center;
            justify-content: center;
            color: rgba(255, 255, 255, 0.64);
            transition: background 0.18s ease, transform 0.18s ease, color 0.18s ease;
        }

        .footer-social a:hover {
            background: rgba(34, 197, 94, 0.14);
            color: var(--green-accent);
            transform: translateY(-1px);
        }

        .footer-bottom {
            margin-top: 34px;
            padding-top: 20px;
            border-top: 1px solid rgba(255, 255, 255, 0.08);
            font-size: 12.5px;
            color: rgba(255, 255, 255, 0.48);
        }

        .gateModal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(10, 40, 24, 0.55);
            backdrop-filter: blur(5px);
            z-index: 400;
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.22s ease;
        }

        .gateModal-overlay.active {
            opacity: 1;
            pointer-events: all;
        }

        .gateModal {
            background: var(--cream-soft);
            border: 1px solid rgba(23, 32, 24, 0.08);
            border-radius: 24px;
            padding: 36px 30px 28px;
            width: min(400px, calc(100% - 24px));
            box-shadow: 0 28px 70px rgba(0, 0, 0, 0.20);
            transform: translateY(18px) scale(0.96);
            opacity: 0;
            transition: transform 0.28s cubic-bezier(.22,.68,0,1.2), opacity 0.22s ease;
            position: relative;
        }

        .gateModal-overlay.active .gateModal {
            transform: translateY(0) scale(1);
            opacity: 1;
        }

        .gateModal-icon {
            width: 58px;
            height: 58px;
            margin: 0 auto 18px;
            border-radius: 50%;
            background: rgba(34, 197, 94, 0.10);
            color: var(--green-deep);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
        }

        .gateModal-title {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 30px;
            letter-spacing: 1px;
            color: var(--text-main);
            text-align: center;
            margin-bottom: 8px;
        }

        .gateModal-body {
            font-size: 14px;
            color: var(--text-soft);
            text-align: center;
            line-height: 1.7;
            margin-bottom: 22px;
        }

        .gateModal-actions {
            display: flex;
            gap: 10px;
        }

        .gateModal-signup,
        .gateModal-signin {
            flex: 1;
            border-radius: 14px;
            padding: 13px;
            font-size: 13px;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            text-decoration: none;
        }

        .gateModal-signup {
            background: #123f0f;
            color: #fff;
        }

        .gateModal-signup:hover {
            background: #185617;
            color: #fff;
        }

        .gateModal-signin {
            background: transparent;
            color: var(--text-main);
            border: 1px solid rgba(23, 32, 24, 0.10);
        }

        .gateModal-signin:hover {
            background: rgba(34, 197, 94, 0.08);
            color: var(--green-deep);
        }

        .gateModal-close {
            position: absolute;
            top: 16px;
            right: 16px;
            background: none;
            border: none;
            color: var(--text-faint);
            font-size: 18px;
            cursor: pointer;
            transition: color 0.18s ease, transform 0.18s ease;
        }

        .gateModal-close:hover {
            color: var(--text-main);
            transform: rotate(90deg);
        }

        @media (max-width: 991px) {
            .hero {
                min-height: auto;
                padding: 112px 0 52px;
            }

            .hero-visual {
                display: none;
            }

            .search-row {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 760px) {
            .hero h1 {
                font-size: 68px;
            }

            .section-title {
                font-size: 40px;
            }

            .hero-stats {
                gap: 18px;
            }

            .stat-item {
                width: calc(50% - 9px);
            }

            .gateModal-actions {
                flex-direction: column;
            }
        }

        /*Preview OverLay*/

        .preview-overlay {
            position: fixed;
            inset: 0;
            background: rgba(13,51,32,0.52);
            backdrop-filter: blur(6px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            padding: 20px;
        }
        .preview-overlay.show { display: flex; }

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

        /* hover effect */
        .listing-save:hover {
            transform: scale(1.08);
            color: #e04b4b;
            background: rgba(255,255,255,1);
        }

        /* saved state */
        .listing-save.saved {
            color: #e04b4b;
            background: rgba(255,255,255,1);
        }
        
    </style>
</head>
<body>

<div class="gateModal-overlay" id="gateModalOverlay">
    <div class="gateModal">
        <button class="gateModal-close" id="gateModalClose"><i class="fa-solid fa-xmark"></i></button>
        <div class="gateModal-icon"><i class="fa-solid fa-lock-open"></i></div>
        <div class="gateModal-title">Sign In Required</div>
        <div class="gateModal-body" id="gateModalBody">
            You need an account to do that. Join LocalHustle for free — it only takes a minute.
        </div>
        <div class="gateModal-actions">
            <a href="signup.html" class="gateModal-signup"><i class="fa-solid fa-user-plus"></i> Create Account</a>
            <a href="login.html" class="gateModal-signin"><i class="fa-solid fa-right-to-bracket"></i> Sign In</a>
        </div>
    </div>
</div>

<div class="save-toast" id="saveToast">Item Saved!</div>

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


<nav class="navbar navbar-expand-lg fixed-top">
    <div class="container">
        <a class="navbar-brand" href="index.php">
            <img src="Images/Branding/Logo-Dark_Green.png" alt="LocalHustle Logo" class="nav-logo">
            <span>Local<span>Hustle</span></span>
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse justify-content-end" id="navMenu">
            <ul class="navbar-nav align-items-center gap-1">
                <li class="nav-item"><a class="nav-link" href="#categories">Categories</a></li>
                <li class="nav-item"><a class="nav-link" href="#listings">Listings</a></li>
                <li class="nav-item"><a class="nav-link" href="#how-it-works">How It Works</a></li>

                <?php if ($is_logged_in): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="<?= htmlspecialchars($post_listing_link) ?>">Post a Listing</a>
                    </li>
                    <li class="nav-item ms-lg-1">
                        <a class="nav-link btn-nav-dashboard" href="user_dashboard.php">
                            <?php
                            $profile_image_path = trim($profile_image_path);
                            ?>

                            <?php if (!empty($profile_image_path) && file_exists(__DIR__ . '/' . $profile_image_path)): ?>
                                <img src="<?= htmlspecialchars($profile_image_path) ?>" alt="Profile" class="nav-avatar-image">
                            <?php else: ?>
                                <span class="nav-avatar"><?= htmlspecialchars($user_initials) ?></span>
                            <?php endif; ?>
                            <span>Dashboard</span>
                        </a>
                    </li>
                <?php else: ?>
                    <li class="nav-item ms-lg-1">
                        <a class="nav-link btn-nav-signin" href="login.html">Log In</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link btn-nav-signup" href="signup.html">
                            <i class="fa-solid fa-user-plus me-1"></i>Sign Up Free
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<section class="hero">
    <div class="container position-relative" style="z-index:2;">
        <div class="row align-items-center gy-5">
            <div class="col-lg-6">
                <?php if ($is_logged_in): ?>
                    <div class="hero-welcome" data-aos="fade-down" data-aos-duration="500">
                        <i class="fa-solid fa-sparkles"></i>
                        Welcome<strong><?= htmlspecialchars($user_name) ?></strong>!
                    </div>

                    <h1 data-aos="fade-up" data-aos-delay="70" data-aos-duration="600">
                        YOUR HOOD.<br><span class="highlight">STILL MOVING.</span>
                    </h1>

                    <p class="hero-sub" data-aos="fade-up" data-aos-delay="140">
                        Browse fresh listings nearby, check what’s new in your community, and jump back into LocalHustle with a cleaner, faster marketplace flow.
                    </p>

                    <div class="hero-actions" data-aos="fade-up" data-aos-delay="220">
                        <a href="<?= htmlspecialchars($hero_primary_link) ?>" class="btn-primary-custom">
                            <i class="fa-solid fa-store"></i> <?= htmlspecialchars($hero_primary_text) ?>
                        </a>
                        <a href="<?= htmlspecialchars($hero_secondary_link) ?>" class="btn-outline-custom">
                            <i class="fa-solid fa-plus"></i> <?= htmlspecialchars($hero_secondary_text) ?>
                        </a>
                    </div>
                <?php else: ?>
                    <div class="hero-badge" data-aos="fade-down" data-aos-duration="500">
                        <i class="fa-solid fa-circle-dot"></i> Buy &amp; Sell Locally
                    </div>

                    <h1 data-aos="fade-up" data-aos-delay="70" data-aos-duration="600">
                        YOUR HOOD.<br><span class="highlight">YOUR MARKET.</span>
                    </h1>

                    <p class="hero-sub" data-aos="fade-up" data-aos-delay="140">
                        LocalHustle connects your community — buy, sell, and trade with real people right in your neighborhood. Simpler, more local, and easier to trust.
                    </p>

                    <div class="hero-actions" data-aos="fade-up" data-aos-delay="220">
                        <a href="<?= htmlspecialchars($hero_primary_link) ?>" class="btn-primary-custom">
                            <?= htmlspecialchars($hero_primary_text) ?> <i class="fa-solid fa-arrow-right"></i>
                        </a>
                        <button type="button" class="btn-outline-custom" data-gate="list">
                            <i class="fa-solid fa-tag"></i> <?= htmlspecialchars($hero_secondary_text) ?>
                        </button>
                    </div>
                <?php endif; ?>

                <div class="hero-stats" data-aos="fade-up" data-aos-delay="300">
                    <div class="stat-item">
                        <div class="stat-num" data-count="12000">0</div>
                        <div class="stat-label">Active Listings</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-num" data-count="4800">0</div>
                        <div class="stat-label">Local Sellers</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-num" data-count="98">0</div>
                        <div class="stat-label">Happy Buyers</div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6 d-none d-lg-block" data-aos="fade-left" data-aos-delay="260">
                <div class="hero-visual">
                    <div class="hero-carousel" id="heroCarousel">
                        <?php foreach ($hero_slides as $index => $slide): ?>
                            <div class="hero-carousel-card" data-slide-index="<?= $index ?>">
                                <div class="hero-slide-visual">
                                    <i class="fa-solid <?= htmlspecialchars($slide['icon']) ?>"></i>
                                </div>
                                <div class="hero-slide-body">
                                    <div class="hero-slide-title"><?= htmlspecialchars($slide['title']) ?></div>
                                    <div class="hero-slide-price"><?= htmlspecialchars($slide['price']) ?></div>
                                    <div class="hero-slide-seller">by <?= htmlspecialchars($slide['seller']) ?></div>
                                    <div class="hero-slide-tag">
                                        <i class="fa-solid fa-fire"></i>
                                        <span><?= htmlspecialchars($slide['tag']) ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <div class="hero-carousel-controls">
                            <button type="button" class="hero-slide-btn prev" id="heroPrevBtn">
                                <i class="fa-solid fa-chevron-left"></i>
                            </button>
                            <button type="button" class="hero-slide-btn next" id="heroNextBtn">
                                <i class="fa-solid fa-chevron-right"></i>
                            </button>
                        </div>

                        <div class="hero-carousel-dots" id="heroCarouselDots"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="search-section">
    <div class="container" data-aos="fade-up">
        <div class="search-panel">
            <form class="search-row" method="GET" action="market_feed.php">
                <select class="search-select" name="category">
                    <option value="all">All Categories</option>
                    <option value="Electronics">Electronics</option>
                    <option value="Home">Home</option>
                    <option value="Clothing">Clothing</option>
                    <option value="Vehicles">Vehicles</option>
                    <option value="Food">Food</option>
                    <option value="Books">Books</option>
                    <option value="Accessories">Accessories</option>
                    <option value="Beauty">Beauty</option>
                    <option value="School Supplies">School Supplies</option>
                    <option value="Property Rental">Property Rental</option>
                    <option value="Other">Other</option>
                </select>

                <input 
                    type="text" 
                    class="search-input" 
                    name="search"
                    placeholder="Search listings near you..."
                >

                <button class="search-btn-inner" type="submit">
                    <i class="fa-solid fa-magnifying-glass"></i> Search
                </button>
            </form>
        </div>
    </div>
</section>

<section class="categories-section" id="categories">
    <div class="container">
        <div class="mb-5" data-aos="fade-up">
            <div class="section-label">Explore</div>
            <div class="section-title">Browse by Top Category</div>
        </div>

        <div class="row g-3">
            <div class="col-6 col-sm-4 col-md-3 col-lg" data-aos="zoom-in" data-aos-delay="0">
                <a href="market_feed.php?category=Electronics" class="cat-card">
                    <div class="cat-icon"><i class="fa-solid fa-mobile-screen"></i></div>
                    <div class="cat-name">Electronics</div>
                    <div class="cat-count">Browse active listings</div>
                </a>
            </div>
            <div class="col-6 col-sm-4 col-md-3 col-lg" data-aos="zoom-in" data-aos-delay="40">
                <a href="market_feed.php?category=Home" class="cat-card">
                    <div class="cat-icon"><i class="fa-solid fa-couch"></i></div>
                    <div class="cat-name">Home</div>
                    <div class="cat-count">Browse active listings</div>
                </a>
            </div>
            <div class="col-6 col-sm-4 col-md-3 col-lg" data-aos="zoom-in" data-aos-delay="80">
                <a href="market_feed.php?category=Clothing" class="cat-card">
                    <div class="cat-icon"><i class="fa-solid fa-shirt"></i></div>
                    <div class="cat-name">Clothing</div>
                    <div class="cat-count">Browse active listings</div>
                </a>
            </div>
            <div class="col-6 col-sm-4 col-md-3 col-lg" data-aos="zoom-in" data-aos-delay="120">
                <a href="market_feed.php?category=Vehicles" class="cat-card">
                    <div class="cat-icon"><i class="fa-solid fa-car"></i></div>
                    <div class="cat-name">Vehicles</div>
                    <div class="cat-count">Browse active listings</div>
                </a>
            </div>
            <div class="col-6 col-sm-4 col-md-3 col-lg" data-aos="zoom-in" data-aos-delay="160">
                <a href="market_feed.php?category=Food" class="cat-card">
                    <div class="cat-icon"><i class="fa-solid fa-bowl-food"></i></div>
                    <div class="cat-name">Food</div>
                    <div class="cat-count">Browse active listings</div>
                </a>
            </div>
            <div class="col-6 col-sm-4 col-md-3 col-lg" data-aos="zoom-in" data-aos-delay="200">
                <a href="market_feed.php?category=Books" class="cat-card">
                    <div class="cat-icon"><i class="fa-solid fa-book"></i></div>
                    <div class="cat-name">Books</div>
                    <div class="cat-count">Browse active listings</div>
                </a>
            </div>
        </div>
    </div>
</section>

<section class="listings-section" id="listings">
    <div class="container">
        <div class="d-flex justify-content-between align-items-end mb-5" data-aos="fade-up">
            <div>
                <div class="section-label">Just Posted</div>
                <div class="section-title">Fresh Listings</div>
            </div>
            <a href="market_feed.php" class="view-all">View all <i class="fa-solid fa-arrow-right ms-1"></i></a>
        </div>

        <div class="row g-4">
            <?php foreach ($sample_listings as $index => $listing): ?>
                <div class="col-md-6 col-lg-3" data-aos="fade-up" data-aos-delay="<?= $index * 60 ?>">
                    <div class="listing-card"
                    data-listing-card
                    data-listing-id="<?= (int)$listing['listing_id'] ?>"
                    data-title="<?= htmlspecialchars($listing['title']) ?>"
                    data-price="<?= htmlspecialchars($listing['price']) ?>"
                    data-description="<?= htmlspecialchars($listing['description']) ?>"
                    data-category="<?= htmlspecialchars($listing['category']) ?>"
                    data-condition="<?= htmlspecialchars($listing['condition']) ?>"
                    data-stock="<?= htmlspecialchars($listing['stock']) ?>"
                    data-location="<?= htmlspecialchars($listing['location']) ?>"
                    data-date="<?= htmlspecialchars($listing['date']) ?>"
                    data-seller-name="<?= htmlspecialchars($listing['seller']) ?>"
                    data-seller-avatar="<?= htmlspecialchars($listing['seller_avatar'] ?? 'LH') ?>"
                    data-seller-profile-image="<?= htmlspecialchars($listing['seller_profile_image'] ?? '') ?>"
                    data-seller-has-profile-image="<?= !empty($listing['seller_has_profile_image']) ? '1' : '0' ?>"
                    data-images='<?= json_encode($listing["images"]) ?>'>
                        <?php
                        $listing_images = $listing['images'] ?? [];
                        $image_count = count($listing_images);
                        $has_multiple = $image_count > 1;
                        ?>

                        <div class="listing-image <?= $has_multiple ? 'has-multiple' : '' ?>" data-preview-trigger>
                            <?php if (!empty($listing_images)): ?>
                                <div class="listing-carousel-track">
                                    <?php foreach ($listing_images as $img_index => $img_path): ?>
                                        <img
                                            src="<?= htmlspecialchars($img_path) ?>"
                                            alt="<?= htmlspecialchars($listing['title']) ?>"
                                            class="listing-carousel-image <?= $img_index === 0 ? 'active' : '' ?>"
                                            data-carousel-image
                                        >
                                    <?php endforeach; ?>
                                </div>

                                <?php if ($has_multiple): ?>
                                    <div class="carousel-count-badge" data-carousel-count>1/<?= (int)$image_count ?></div>
                                    <button type="button" class="carousel-nav-btn prev" data-carousel-prev>
                                        <i class="fa-solid fa-chevron-left"></i>
                                    </button>
                                    <button type="button" class="carousel-nav-btn next" data-carousel-next>
                                        <i class="fa-solid fa-chevron-right"></i>
                                    </button>
                                <?php endif; ?>
                            <?php else: ?>
                                <i class="fa-solid <?= htmlspecialchars($listing['icon']) ?>"></i>
                            <?php endif; ?>

                            <button
                                class="listing-save <?= in_array((int)$listing['listing_id'], $saved_listing_ids, true) ? 'saved' : '' ?>"
                                type="button"
                                data-save-btn
                                data-gate="save"
                            >
                                <i class="fa-solid fa-heart"></i>
                            </button>
                        </div>

                        <div class="listing-body">
                            <div class="listing-title" data-preview-trigger><?= htmlspecialchars($listing['title']) ?></div>

                            <div class="d-flex justify-content-between align-items-center">
                                <div class="listing-price"><?= htmlspecialchars($listing['price']) ?></div>
                                <div class="listing-location">
                                    <i class="fa-solid fa-location-dot"></i> <?= htmlspecialchars($listing['location']) ?>
                                </div>
                            </div>

                            <div class="listing-meta">
                                <div class="listing-seller">
                                    <i class="fa-solid fa-user-tie"></i> <?= htmlspecialchars($listing['seller']) ?>
                                </div>
                                <div class="listing-rating">
                                    <i class="fa-solid fa-tag" style="color: var(--gold);"></i>
                                    <?= htmlspecialchars($listing['condition']) ?>
                                </div>
                            </div>

                            <?php if ($is_logged_in): ?>
                                <button class="listing-action" type="button">
                                    <i class="fa-solid fa-comment-dots"></i> Message Seller
                                </button>
                            <?php else: ?>
                                <button class="listing-action" type="button" data-gate="chat">
                                    <i class="fa-solid fa-comment-dots"></i> Message Seller
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="how-section" id="how-it-works">
    <div class="container">
        <div class="text-center mb-5" data-aos="fade-up">
            <div class="section-label">Simple Process</div>
            <div class="section-title">How It Works</div>
        </div>

        <div class="row g-4 justify-content-center">
            <div class="col-md-4" data-aos="fade-up" data-aos-delay="0">
                <div class="step-card">
                    <div class="step-num">01</div>
                    <div class="step-icon"><i class="fa-solid fa-camera"></i></div>
                    <div class="step-title">Post Your Listing</div>
                    <p class="step-desc">
                        Upload photos, set your price, and publish your item with a cleaner local-first selling flow.
                    </p>
                </div>
            </div>

            <div class="col-md-4" data-aos="fade-up" data-aos-delay="80">
                <div class="step-card">
                    <div class="step-num">02</div>
                    <div class="step-icon"><i class="fa-solid fa-comments"></i></div>
                    <div class="step-title">Connect &amp; Chat</div>
                    <p class="step-desc">
                        Buyers and sellers talk directly, ask questions, and move toward a deal without the usual friction.
                    </p>
                </div>
            </div>

            <div class="col-md-4" data-aos="fade-up" data-aos-delay="160">
                <div class="step-card">
                    <div class="step-num">03</div>
                    <div class="step-icon"><i class="fa-solid fa-handshake"></i></div>
                    <div class="step-title">Meet &amp; Close</div>
                    <p class="step-desc">
                        Finalize the transaction locally and keep things simple, practical, and rooted in your community.
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="testi-section">
    <div class="container">
        <div class="text-center mb-5" data-aos="fade-up">
            <div class="section-label">Community Feedback</div>
            <div class="section-title">What People Are Saying</div>
        </div>

        <div class="row g-4">
            <?php foreach ($testimonial_items as $index => $testimonial): ?>
                <div class="col-md-4" data-aos="fade-up" data-aos-delay="<?= $index * 70 ?>">
                    <div class="testi-card">
                        <div class="testi-stars">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <?php if ($i <= $testimonial['rating']): ?>
                                    <i class="fa-solid fa-star"></i>
                                <?php else: ?>
                                    <i class="fa-regular fa-star"></i>
                                <?php endif; ?>
                            <?php endfor; ?>
                        </div>

                        <div class="testi-text">“<?= htmlspecialchars($testimonial['text']) ?>”</div>
                        <div class="testi-name"><?= htmlspecialchars($testimonial['name']) ?></div>
                        <div class="testi-loc">
                            <i class="fa-solid fa-location-dot"></i> <?= htmlspecialchars($testimonial['location']) ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<div class="cta-banner">
    <div class="container">
        <?php if ($is_logged_in): ?>
            <h2 data-aos="zoom-in">KEEP HUSTLING,<br><?= htmlspecialchars($user_name) ?>.</h2>
            <p data-aos="fade-up" data-aos-delay="70">Your dashboard is waiting. Check your account, messages, and next listing step.</p>
            <a href="user_dashboard.php" class="btn-dark-custom" data-aos="fade-up" data-aos-delay="140">
                <i class="fa-solid fa-display"></i> Go to Dashboard
            </a>
        <?php else: ?>
            <h2 data-aos="zoom-in">READY TO HUSTLE?</h2>
            <p data-aos="fade-up" data-aos-delay="70">Join thousands of locals buying and selling every day.</p>
            <a href="signup.html" class="btn-dark-custom" data-aos="fade-up" data-aos-delay="140">
                <i class="fa-solid fa-rocket"></i> Create Your Free Account
            </a>
        <?php endif; ?>
    </div>
</div>

<footer>
    <div class="container">
        <div class="row gy-5">
            <div class="col-lg-5">
                <div class="footer-brand">
                    <img src="Images/Branding/Logo-Light_Cream.png" alt="LocalHustle Logo" class="nav-logo">
                    <span>Local<span>Hustle</span></span>
                </div>

                <p class="footer-desc">
                    A cleaner local marketplace for communities that want simpler buying, selling, and real neighborhood connections.
                </p>

                <div class="footer-social">
                    <a href="#"><i class="fa-brands fa-facebook-f"></i></a>
                    <a href="#"><i class="fa-brands fa-instagram"></i></a>
                    <a href="#"><i class="fa-brands fa-tiktok"></i></a>
                </div>
            </div>

            <div class="col-6 col-lg-3 footer-col">
                <h5>Explore</h5>
                <ul>
                    <li><a href="#categories">Categories</a></li>
                    <li><a href="#listings">Listings</a></li>
                    <li><a href="#how-it-works">How It Works</a></li>
                </ul>
            </div>

            <div class="col-6 col-lg-3 footer-col">
                <h5>Sellers</h5>
                <ul>
                    <?php if ($is_logged_in): ?>
                        <li><a href="<?= htmlspecialchars($post_listing_link) ?>">Post a Listing</a></li>
                        <li><a href="user_dashboard.php">Dashboard</a></li>
                        <li><a href="apply_seller.php">Seller Application</a></li>
                    <?php else: ?>
                        <li><a href="#" data-gate="list">Post a Listing</a></li>
                        <li><a href="#" data-gate="dashboard">Dashboard</a></li>
                        <li><a href="#" data-gate="seller">Seller Application</a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>

        <div class="footer-bottom d-flex flex-wrap justify-content-between gap-2">
            <p>© 2026 LocalHustle. All rights reserved.</p>
            <p>Made for local communities.</p>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/aos@2.3.4/dist/aos.js"></script>

<script>
    AOS.init({
        once: true,
        duration: 550,
        easing: 'ease-out-cubic'
    });

    window.addEventListener('scroll', function () {
        document.querySelector('.navbar').classList.toggle('scrolled', window.scrollY > 40);
    });

    function animateCount(el) {
        const target = Number(el.dataset.count);
        const hasPercent = target === 98;
        const step = target / (1800 / 16);
        let current = 0;

        const timer = setInterval(function () {
            current = Math.min(current + step, target);

            if (target >= 1000 && !hasPercent) {
                el.textContent = (current / 1000).toFixed(1) + 'K+';
            } else if (hasPercent) {
                el.textContent = Math.floor(current) + '%';
            } else {
                el.textContent = Math.floor(current);
            }

            if (current >= target) {
                clearInterval(timer);
            }
        }, 16);
    }

    const statsObserver = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (entry.isIntersecting) {
                document.querySelectorAll('[data-count]').forEach(animateCount);
                statsObserver.disconnect();
            }
        });
    }, { threshold: 0.5 });

    const heroStats = document.querySelector('.hero-stats');
    if (heroStats) {
        statsObserver.observe(heroStats);
    }

    const isLoggedIn = <?= $is_logged_in ? 'true' : 'false' ?>;
    const gateOverlay = document.getElementById('gateModalOverlay');
    const gateModalBody = document.getElementById('gateModalBody');
    const gateModalClose = document.getElementById('gateModalClose');

   const gateMessages = {
        list: 'Create a free account to post listings or apply as a seller.',
        chat: 'You need an account to message sellers. Join LocalHustle for free — it only takes a minute.',
        save: 'Sign in to save listings and come back to them later.',
        dashboard: 'Sign in to access your LocalHustle dashboard.',
        seller: 'Create an account or sign in first before applying as a seller.'
    };

    function openGate(type) {
        gateModalBody.textContent = gateMessages[type] || gateMessages.chat;
        gateOverlay.classList.add('active');
    }

    function closeGate() {
        gateOverlay.classList.remove('active');
    }

    if (gateModalClose) {
        gateModalClose.addEventListener('click', closeGate);
    }

    gateOverlay.addEventListener('click', function (e) {
        if (e.target === gateOverlay) {
            closeGate();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeGate();
        }
    });

    document.querySelectorAll('[data-gate]').forEach(function (el) {
        el.addEventListener('click', function (e) {
            if (!isLoggedIn) {
                e.preventDefault();
                openGate(el.getAttribute('data-gate'));
            }
        });
    });

    const heroCards = Array.from(document.querySelectorAll('.hero-carousel-card'));
    const heroDotsContainer = document.getElementById('heroCarouselDots');
    const heroPrevBtn = document.getElementById('heroPrevBtn');
    const heroNextBtn = document.getElementById('heroNextBtn');

    let currentHeroIndex = 0;
    let heroAutoTimer = null;

    function getRelativePosition(index, activeIndex, total) {
        const diff = (index - activeIndex + total) % total;

        if (diff === 0) return 'center';
        if (diff === 1) return 'right';
        if (diff === total - 1) return 'left';
        if (diff < total / 2) return 'hidden-right';
        return 'hidden-left';
    }

    function renderHeroDots() {
        if (!heroDotsContainer) return;

        heroDotsContainer.innerHTML = '';

        heroCards.forEach(function (_, index) {
            const dot = document.createElement('div');
            dot.className = 'hero-slide-dot' + (index === currentHeroIndex ? ' active' : '');
            dot.addEventListener('click', function () {
                currentHeroIndex = index;
                updateHeroCarousel();
                restartHeroAuto();
            });
            heroDotsContainer.appendChild(dot);
        });
    }

    function updateHeroCarousel() {
        const total = heroCards.length;

        heroCards.forEach(function (card, index) {
            card.className = 'hero-carousel-card ' + getRelativePosition(index, currentHeroIndex, total);
        });

        renderHeroDots();
    }

    function nextHeroSlide() {
        currentHeroIndex = (currentHeroIndex + 1) % heroCards.length;
        updateHeroCarousel();
    }

    function prevHeroSlide() {
        currentHeroIndex = (currentHeroIndex - 1 + heroCards.length) % heroCards.length;
        updateHeroCarousel();
    }

    function startHeroAuto() {
        if (heroCards.length > 1) {
            heroAutoTimer = setInterval(nextHeroSlide, 4200);
        }
    }

    function restartHeroAuto() {
        clearInterval(heroAutoTimer);
        startHeroAuto();
    }

    if (heroCards.length > 0) {
        updateHeroCarousel();
        startHeroAuto();

        if (heroPrevBtn) {
            heroPrevBtn.addEventListener('click', function () {
                prevHeroSlide();
                restartHeroAuto();
            });
        }

        if (heroNextBtn) {
            heroNextBtn.addEventListener('click', function () {
                nextHeroSlide();
                restartHeroAuto();
            });
        }
    }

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

        if (button.dataset.saving === '1') return;
        button.dataset.saving = '1';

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
            showSaveToast(data.saved ? 'Item Saved!' : 'Item Unsaved');
        })
        .catch(() => {
            showSaveToast('Could not save item.');
        })
        .finally(() => {
            button.dataset.saving = '0';
        });
    }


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
        previewOverlay.classList.remove('show');
        document.body.style.overflow = '';
        clearModalImages();
        activeImages = [];
        activeIndex  = 0;
        fitMode      = false;
        previewMedia.classList.remove('fit-mode');
        if (previewFitIcon) previewFitIcon.className = 'fa-solid fa-expand';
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

    function setupIndexCardCarousel(card) {
    const images = Array.from(card.querySelectorAll('[data-carousel-image]'));
    const prevBtn = card.querySelector('[data-carousel-prev]');
    const nextBtn = card.querySelector('[data-carousel-next]');
    const countBadge = card.querySelector('[data-carousel-count]');

    if (images.length <= 1) return;

    let currentIndex = 0;

    function render() {
        images.forEach(function (img, index) {
            img.classList.toggle('active', index === currentIndex);
        });

        if (countBadge) {
            countBadge.textContent = (currentIndex + 1) + '/' + images.length;
        }
    }

    if (prevBtn) {
        prevBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            currentIndex = (currentIndex - 1 + images.length) % images.length;
            render();
        });
    }

    if (nextBtn) {
        nextBtn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            currentIndex = (currentIndex + 1) % images.length;
            render();
        });
    }

    render();
}

document.querySelectorAll('[data-listing-card]').forEach(function (card) {
    setupIndexCardCarousel(card);
});

</script>

</body>
</html>