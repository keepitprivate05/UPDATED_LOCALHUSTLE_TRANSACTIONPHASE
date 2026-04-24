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

$profileConnectionOptions = [
    "Database" => "LocalHustle_UserProfile",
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

$profileConn = sqlsrv_connect($serverName, $profileConnectionOptions);
if ($profileConn === false) {
    die(print_r(sqlsrv_errors(), true));
}

$user_id = (int) $_SESSION['user_id'];

$userQuery = sqlsrv_query(
    $authConn,
    "SELECT USERNAME, ROLE, SELLER_STATUS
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
    sqlsrv_close($profileConn);
    session_destroy();
    header("Location: login.html?error=invalid");
    exit();
}

$username = trim($user['USERNAME'] ?? '');
$role = strtolower(trim($user['ROLE'] ?? 'user'));
$seller_status = strtolower(trim($user['SELLER_STATUS'] ?? 'none'));

if ($role !== 'user') {
    sqlsrv_close($authConn);
    sqlsrv_close($listingsConn);
    sqlsrv_close($profileConn);
    header("Location: index.php");
    exit();
}

if ($seller_status !== 'approved') {
    sqlsrv_close($authConn);
    sqlsrv_close($listingsConn);
    sqlsrv_close($profileConn);
    header("Location: apply_seller.php");
    exit();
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

$item_conditions = [
    'Brand-New',
    'Pre-loved'
];


$errors = [];

$seller_location_query = sqlsrv_query(
    $profileConn,
    "SELECT TOP 1
        PROVINCE,
        CITY
     FROM SELLER_APPLICATIONS
     WHERE ACCOUNT_NO = ?
       AND APPLICATION_STATUS = 'approved'
     ORDER BY ATTEMPT_NO DESC, SUBMITTED_AT DESC",
    [$user_id]
);

if ($seller_location_query === false) {
    die(print_r(sqlsrv_errors(), true));
}

$seller_location = sqlsrv_fetch_array($seller_location_query, SQLSRV_FETCH_ASSOC);

$seller_province = trim($seller_location['PROVINCE'] ?? '');
$seller_city = trim($seller_location['CITY'] ?? '');

if ($seller_province === '' || $seller_city === '') {
    sqlsrv_close($authConn);
    sqlsrv_close($listingsConn);
    sqlsrv_close($profileConn);
    header("Location: seller_page.php?listing=location_missing");
    exit();
}

$form_title = '';
$form_category = '';
$form_condition = '';
$form_price = '';
$form_stock_qty = '1';
$form_description = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form_title = trim($_POST['title'] ?? '');
    $form_category = trim($_POST['category'] ?? '');
    $form_condition = trim($_POST['item_condition'] ?? '');
    $form_price = trim($_POST['price'] ?? '');
    $form_stock_qty = trim($_POST['stock_qty'] ?? '1');
    $form_description = trim($_POST['description'] ?? '');

    if ($form_title === '') {
        $errors[] = 'Please enter the item title.';
    } elseif (mb_strlen($form_title) > 120) {
        $errors[] = 'Item title must not exceed 120 characters.';
    }

    if (!in_array($form_category, $listing_categories, true)) {
        $errors[] = 'Please choose a valid category.';
    }

    if (!in_array($form_condition, $item_conditions, true)) {
        $errors[] = 'Please choose a valid item condition.';
    }

    if ($form_price === '' || !is_numeric($form_price) || (float)$form_price < 0) {
        $errors[] = 'Please enter a valid price.';
    }

    if ($form_stock_qty === '' || filter_var($form_stock_qty, FILTER_VALIDATE_INT) === false || (int)$form_stock_qty < 1) {
        $errors[] = 'Stock quantity must be a whole number of at least 1.';
    }

    if ($form_description === '') {
        $errors[] = 'Please enter the item description.';
    } elseif (mb_strlen($form_description) > 1000) {
        $errors[] = 'Description must not exceed 1000 characters.';
    }

    $allowed_extensions = ['jpg', 'jpeg', 'png', 'webp'];
    $max_file_size = 5 * 1024 * 1024;

    if (!isset($_FILES['primary_image']) || $_FILES['primary_image']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Please upload a primary image.';
    } else {
        $primary_ext = strtolower(pathinfo($_FILES['primary_image']['name'], PATHINFO_EXTENSION));

        if (!in_array($primary_ext, $allowed_extensions, true)) {
            $errors[] = 'Primary image must be JPG, JPEG, PNG, or WEBP.';
        }

        if ((int)$_FILES['primary_image']['size'] > $max_file_size) {
            $errors[] = 'Primary image must not exceed 5 MB.';
        }

        $primary_info = @getimagesize($_FILES['primary_image']['tmp_name']);
        if ($primary_info === false) {
            $errors[] = 'Primary image file is invalid.';
        }
    }

    $additional_files = [];
    if (isset($_FILES['listing_images']) && is_array($_FILES['listing_images']['name'])) {
        $total_additional = count($_FILES['listing_images']['name']);

        $valid_additional_count = 0;

        for ($i = 0; $i < $total_additional; $i++) {
            $name = $_FILES['listing_images']['name'][$i] ?? '';
            $tmp_name = $_FILES['listing_images']['tmp_name'][$i] ?? '';
            $error = $_FILES['listing_images']['error'][$i] ?? UPLOAD_ERR_NO_FILE;
            $size = $_FILES['listing_images']['size'][$i] ?? 0;

            if ($name === '' && $error === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $valid_additional_count++;

            if ($valid_additional_count > 4) {
                $errors[] = 'You may upload up to 4 additional images only.';
                break;
            }

            if ($error !== UPLOAD_ERR_OK) {
                $errors[] = 'One of the additional images could not be uploaded.';
                continue;
            }

            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

            if (!in_array($ext, $allowed_extensions, true)) {
                $errors[] = 'Additional images must be JPG, JPEG, PNG, or WEBP only.';
                continue;
            }

            if ((int)$size > $max_file_size) {
                $errors[] = 'Each additional image must not exceed 5 MB.';
                continue;
            }

            $img_info = @getimagesize($tmp_name);
            if ($img_info === false) {
                $errors[] = 'One of the additional image files is invalid.';
                continue;
            }

            $additional_files[] = [
                'name' => $name,
                'tmp_name' => $tmp_name,
                'extension' => $ext
            ];
        }
    }

    if (empty($errors)) {
        $upload_dir_relative = 'Images/Uploads/Listing_Images/';
        $upload_dir_absolute = __DIR__ . '/' . $upload_dir_relative;

        if (!is_dir($upload_dir_absolute)) {
            if (!mkdir($upload_dir_absolute, 0777, true)) {
                $errors[] = 'Unable to prepare the listing image upload folder.';
            }
        }

        $moved_files = [];

        if (empty($errors)) {
            $primary_ext = strtolower(pathinfo($_FILES['primary_image']['name'], PATHINFO_EXTENSION));
            $primary_filename = 'listing_primary_' . $user_id . '_' . time() . '_' . uniqid() . '.' . $primary_ext;
            $primary_relative_path = $upload_dir_relative . $primary_filename;
            $primary_absolute_path = $upload_dir_absolute . $primary_filename;

            if (!move_uploaded_file($_FILES['primary_image']['tmp_name'], $primary_absolute_path)) {
                $errors[] = 'Unable to upload the primary image right now.';
            } else {
                $moved_files[] = $primary_absolute_path;
            }
        }

        if (empty($errors)) {
            if (!sqlsrv_begin_transaction($listingsConn)) {
                $errors[] = 'Unable to start the listing transaction.';
            }
        }

        if (empty($errors)) {
            $insert_listing = sqlsrv_query(
                $listingsConn,
                "INSERT INTO LISTINGS
                (
                    ACCOUNT_NO,
                    TITLE,
                    CATEGORY,
                    ITEM_CONDITION,
                    DESCRIPTION,
                    PRICE,
                    STOCK_QTY,
                    PROVINCE,
                    CITY,
                    PRIMARY_IMAGE_PATH,
                    STATUS
                )
                OUTPUT INSERTED.LISTING_ID
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $user_id,
                    $form_title,
                    $form_category,
                    $form_condition,
                    $form_description,
                    (float)$form_price,
                    (int)$form_stock_qty,
                    $seller_province,
                    $seller_city,
                    $primary_relative_path,
                    'active'
                ]
            );

            if ($insert_listing === false) {
                sqlsrv_rollback($listingsConn);
                $errors[] = 'Unable to save the listing right now.';
            } else {
                $listing_row = sqlsrv_fetch_array($insert_listing, SQLSRV_FETCH_ASSOC);
                $listing_id = (int)($listing_row['LISTING_ID'] ?? 0);

                if ($listing_id <= 0) {
                    sqlsrv_rollback($listingsConn);
                    $errors[] = 'Unable to retrieve the new listing ID.';
                }
            }
        }

        if (empty($errors) && !empty($additional_files)) {
            $sort_order = 1;

            foreach ($additional_files as $index => $file) {
                $extra_filename = 'listing_extra_' . $user_id . '_' . time() . '_' . uniqid() . '_' . $index . '.' . $file['extension'];
                $extra_relative_path = $upload_dir_relative . $extra_filename;
                $extra_absolute_path = $upload_dir_absolute . $extra_filename;

                if (!move_uploaded_file($file['tmp_name'], $extra_absolute_path)) {
                    $errors[] = 'Unable to upload one of the additional images.';
                    break;
                }

                $moved_files[] = $extra_absolute_path;

                $insert_image = sqlsrv_query(
                    $listingsConn,
                    "INSERT INTO LISTING_IMAGES
                    (
                        LISTING_ID,
                        IMAGE_PATH,
                        SORT_ORDER
                    )
                    VALUES (?, ?, ?)",
                    [
                        $listing_id,
                        $extra_relative_path,
                        $sort_order
                    ]
                );

                if ($insert_image === false) {
                    $errors[] = 'Unable to save one of the additional images.';
                    break;
                }

                $sort_order++;
            }
        }

        if (empty($errors)) {
            if (!sqlsrv_commit($listingsConn)) {
                sqlsrv_rollback($listingsConn);
                $errors[] = 'Unable to finalize the new listing.';
            }
        } else {
            if (isset($listing_id) && $listing_id > 0) {
                sqlsrv_rollback($listingsConn);
            }
        }

        if (!empty($errors)) {
            foreach ($moved_files as $path) {
                if (file_exists($path) && is_file($path)) {
                    @unlink($path);
                }
            }
        }

        if (empty($errors)) {
            sqlsrv_close($authConn);
            sqlsrv_close($listingsConn);
            sqlsrv_close($profileConn);
            header("Location: seller_page.php?listing=created");
            exit();
        }
    }
}

sqlsrv_close($authConn);
sqlsrv_close($listingsConn);
sqlsrv_close($profileConn);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Listing — LocalHustle</title>

    <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=DM+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">

    <style>
        :root {
            --green-deep: #0d3320;
            --green-mid: #1a6b38;
            --green-accent: #22c55e;
            --cream-soft: #fbf8f3;
            --cream-line: #ebe3d5;
            --text-main: #172018;
            --text-soft: #667061;
            --text-faint: #8b9488;
            --red-text: #b94141;
            --amber-text: #9a6700;
            --shadow-soft: 0 18px 50px rgba(15, 31, 20, 0.08);
            --radius-lg: 30px;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'DM Sans', sans-serif;
            background:
                radial-gradient(circle at top left, rgba(34,197,94,0.08), transparent 30%),
                linear-gradient(180deg, #f6f3ee 0%, #eef5f1 100%);
            color: var(--text-main);
            min-height: 100vh;
        }

        a { text-decoration: none; }

        .app-shell {
            width: min(1280px, calc(100% - 40px));
            margin: 24px auto;
            background: rgba(255,255,255,0.72);
            border: 1px solid rgba(255,255,255,0.65);
            border-radius: 34px;
            box-shadow: 0 24px 80px rgba(13, 51, 32, 0.10);
            backdrop-filter: blur(10px);
            overflow: hidden;
        }

        .top-nav {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            padding: 18px 28px;
            border-bottom: 1px solid rgba(23,32,24,0.06);
            background: rgba(255,255,255,0.78);
        }

        .brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            color: var(--green-deep);
            flex-shrink: 0;
            transition: opacity 0.18s ease, transform 0.18s ease;
        }

        .brand-mark {
            width: 44px;
            height: 44px;
            object-fit: contain;
            display: block;
        }

        .brand-text {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 28px;
            letter-spacing: 2px;
            line-height: 1;
            color: var(--green-deep);
        }

        .brand-text span { color: var(--green-accent); }

        .nav-actions {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .nav-action-btn {
            border: none;
            background: transparent;
            outline: none;
            cursor: pointer;
            font-size: 22px;
            color: var(--text-main);
            padding: 10px;
            border-radius: 12px;
            transition: background 0.18s ease, transform 0.18s ease;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .nav-action-btn:hover {
            background: rgba(34,197,94,0.10);
            transform: translateY(-1px);
        }

        .page-body { padding: 28px; }
        .page-stack { display: grid; gap: 22px; }

        .page-card {
            background: rgba(255,255,255,0.88);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-soft);
            border: 1px solid rgba(23,32,24,0.06);
            overflow: hidden;
        }

        .page-head { padding: 28px 30px 10px; }

        .page-title {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 40px;
            letter-spacing: 1px;
            line-height: 1;
            color: var(--text-main);
        }

        .page-sub {
            margin-top: 10px;
            font-size: 14px;
            color: var(--text-soft);
            line-height: 1.7;
            max-width: 760px;
        }

        .status-message {
            margin: 0 30px 0;
            padding: 14px 16px;
            border-radius: 16px;
            font-size: 13px;
            font-weight: 700;
        }

        .status-message.error {
            background: rgba(205,76,76,0.12);
            color: var(--red-text);
            border: 1px solid rgba(205,76,76,0.25);
        }

        .form-wrap { padding: 20px 30px 30px; }
        .form-grid { display: grid; gap: 18px; }

        .section-card {
            border: 1px solid rgba(23,32,24,0.06);
            background: rgba(255,255,255,0.72);
            border-radius: 24px;
            padding: 24px;
        }

        .section-card + .section-card { margin-top: 18px; }

        .section-head {
            display: flex;
            align-items: flex-start;
            gap: 14px;
            margin-bottom: 18px;
        }

        .section-icon {
            width: 48px;
            height: 48px;
            border-radius: 16px;
            background: rgba(34,197,94,0.10);
            color: var(--green-mid);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            flex-shrink: 0;
        }

        .section-title {
            font-size: 18px;
            font-weight: 800;
            color: var(--text-main);
            line-height: 1.3;
        }

        .section-sub {
            margin-top: 4px;
            font-size: 13px;
            color: var(--text-soft);
            line-height: 1.7;
        }

        .form-row {
            display: grid;
            grid-template-columns: 220px 1fr;
            gap: 18px;
            align-items: start;
            padding: 18px 0;
            border-bottom: 1px solid rgba(235,227,213,0.85);
        }

        .form-row:last-child { border-bottom: none; }

        .form-label {
            font-size: 13px;
            font-weight: 800;
            letter-spacing: 0.4px;
            color: var(--text-faint);
            text-transform: uppercase;
            padding-top: 12px;
            display: flex;
            align-items: flex-start;
            gap: 4px;
            cursor: default;
        }

        .req-star {
            color: var(--red-text);
            font-size: 14px;
            line-height: 1;
            margin-top: 1px;
        }

        .optional-badge {
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.3px;
            text-transform: uppercase;
            color: var(--text-faint);
            background: rgba(139,148,136,0.12);
            border: 1px solid rgba(139,148,136,0.22);
            border-radius: 999px;
            padding: 2px 7px;
        }

        .form-label-stack {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 8px;
        }

        .form-field { display: grid; gap: 8px; }

        .input,
        .textarea,
        .select-input,
        .readonly-location {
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

        .textarea {
            min-height: 170px;
            resize: vertical;
            line-height: 1.7;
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
        }

        .input:focus,
        .textarea:focus,
        .select-input:focus {
            border-color: rgba(34,197,94,0.35);
            box-shadow: 0 0 0 4px rgba(34,197,94,0.08);
        }

        .readonly-location {
            background: rgba(245,240,232,0.55);
            color: var(--text-main);
            cursor: default;
            font-weight: 600;
        }

        .input-group-inline {
            display: grid;
            grid-template-columns: 1fr 180px;
            gap: 12px;
        }

        .location-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        .price-wrap {
            position: relative;
        }

        .price-prefix {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 14px;
            font-weight: 700;
            color: var(--green-mid);
            pointer-events: none;
        }

        .price-input {
            padding-left: 40px;
        }

        .drop-zone {
            position: relative;
            border: 1.5px dashed rgba(23,32,24,0.18);
            border-radius: 16px;
            background: rgba(255,255,255,0.60);
            padding: 22px 18px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            transition: border-color 0.18s ease, background 0.18s ease;
            text-align: center;
        }

        .drop-zone:hover,
        .drop-zone.drag-over {
            border-color: rgba(34,197,94,0.50);
            background: rgba(34,197,94,0.04);
        }

        .drop-zone input[type="file"] {
            position: absolute;
            inset: 0;
            opacity: 0;
            cursor: pointer;
            width: 100%;
            height: 100%;
        }

        .drop-icon {
            width: 38px;
            height: 38px;
            border-radius: 12px;
            background: rgba(34,197,94,0.10);
            color: var(--green-mid);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            pointer-events: none;
        }

        .drop-label {
            font-size: 13px;
            font-weight: 600;
            color: var(--text-main);
            pointer-events: none;
        }

        .drop-hint {
            font-size: 11px;
            color: var(--text-faint);
            pointer-events: none;
        }

        .drop-filename {
            display: none;
            align-items: center;
            gap: 8px;
            margin-top: 2px;
            font-size: 12px;
            font-weight: 600;
            color: var(--green-mid);
            background: rgba(34,197,94,0.08);
            border: 1px solid rgba(34,197,94,0.18);
            border-radius: 10px;
            padding: 6px 10px;
        }

        .drop-filename.visible { display: flex; }
        .drop-filename i { font-size: 12px; }

        .drop-clear {
            background: none;
            border: none;
            padding: 0;
            cursor: pointer;
            color: var(--text-soft);
            font-size: 11px;
            display: flex;
            align-items: center;
            margin-left: auto;
            transition: color 0.15s ease;
        }

        .drop-clear:hover { color: var(--red-text); }

        .multi-file-list {
            display: grid;
            gap: 8px;
            margin-top: 4px;
        }

        .multi-file-pill {
            display: none;
            align-items: center;
            gap: 8px;
            font-size: 12px;
            font-weight: 600;
            color: var(--green-mid);
            background: rgba(34,197,94,0.08);
            border: 1px solid rgba(34,197,94,0.18);
            border-radius: 10px;
            padding: 8px 10px;
        }

        .multi-file-pill.visible {
            display: flex;
        }

        .multi-file-pill i {
            font-size: 12px;
        }

        .field-help {
            font-size: 12px;
            color: var(--text-soft);
            line-height: 1.6;
        }

        .field-help.warning {
            color: var(--amber-text);
        }

        .review-note {
            background: rgba(245,240,232,0.62);
            border: 1px solid rgba(235,227,213,0.92);
            border-radius: 18px;
            padding: 16px;
            font-size: 14px;
            color: var(--text-main);
            line-height: 1.7;
        }

        .form-actions {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
            margin-top: 24px;
            flex-wrap: wrap;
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
            transition: background 0.18s ease, transform 0.18s ease, color 0.18s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .primary-btn {
            background: #123f0f;
            color: #fff;
        }

        .primary-btn:hover {
            background: #185617;
            transform: translateY(-1px);
        }

        .secondary-btn {
            background: rgba(245,240,232,0.75);
            color: var(--text-main);
        }

        .secondary-btn:hover {
            background: rgba(235,227,213,0.92);
            transform: translateY(-1px);
        }

        .danger-btn {
            background: var(--red-text);
            color: #fff;
        }

        .danger-btn:hover {
            background: #a73434;
            transform: translateY(-1px);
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

        .overlay.show { display: flex; }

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

        .modal-actions button { flex: 1; }

        @media (max-width: 860px) {
            .form-row {
                grid-template-columns: 1fr;
                gap: 8px;
            }

            .form-label { padding-top: 0; }

            .location-grid,
            .input-group-inline {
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

            .page-head,
            .form-wrap {
                padding-left: 20px;
                padding-right: 20px;
            }

            .status-message {
                margin-left: 20px;
                margin-right: 20px;
            }

            .form-actions,
            .modal-actions {
                flex-direction: column-reverse;
            }
        }
    </style>
</head>
<body>

<div class="app-shell">
    <nav class="top-nav">
        <div class="brand">
            <img src="Images/Branding/Logo-Dark_Green.png" alt="LocalHustle Logo" class="brand-mark">
            <div class="brand-text">Local<span>Hustle</span></div>
        </div>

        <div class="nav-actions">
            <button type="button" class="nav-action-btn" id="backBtn" title="Back to Dashboard">
                <i class="fa-solid fa-arrow-left"></i>
            </button>
        </div>
    </nav>

    <main class="page-body">
        <div class="page-stack">
            <section class="page-card">
                <div class="page-head">
                    <div class="page-title">Create Listing</div>
                    <div class="page-sub">
                        Publish an item for sale on LocalHustle. Add clear details, fair pricing, and real photos so buyers can trust your post.
                    </div>
                </div>

                <?php if (!empty($errors)): ?>
                    <div class="status-message error">
                        <?php foreach ($errors as $error): ?>
                            <div><?= htmlspecialchars($error) ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="form-wrap">
                    <form method="POST" id="createListingForm" enctype="multipart/form-data" novalidate>
                        <div class="form-grid">

                            <div class="section-card">
                                <div class="section-head">
                                    <div class="section-icon">
                                        <i class="fa-solid fa-box-open"></i>
                                    </div>
                                    <div>
                                        <div class="section-title">Item Basics</div>
                                        <div class="section-sub">
                                            Add the core details buyers should see first when they discover your listing.
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <label class="form-label" for="titleField">
                                        Item Title <span class="req-star">*</span>
                                    </label>
                                    <div class="form-field">
                                        <input
                                            type="text"
                                            name="title"
                                            id="titleField"
                                            class="input"
                                            maxlength="120"
                                            value="<?= htmlspecialchars($form_title) ?>"
                                            required
                                        >
                                        <div class="field-help">
                                            Keep it clear and specific, like “Vintage Denim Jacket” or “Toyota Vios 2015”.
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <label class="form-label" for="categoryField">
                                        Category <span class="req-star">*</span>
                                    </label>
                                    <div class="form-field">
                                        <select name="category" id="categoryField" class="select-input" required>
                                            <option value="">Select Category</option>
                                            <?php foreach ($listing_categories as $category_option): ?>
                                                <option value="<?= htmlspecialchars($category_option) ?>" <?= $form_category === $category_option ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($category_option) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="field-help">
                                            Choose the category that best matches the type of item or offer you are listing.
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <label class="form-label" for="conditionField">
                                        Item Condition <span class="req-star">*</span>
                                    </label>
                                    <div class="form-field">
                                        <select name="item_condition" id="conditionField" class="select-input" required>
                                            <option value="">Select Condition</option>
                                            <?php foreach ($item_conditions as $condition_option): ?>
                                                <option value="<?= htmlspecialchars($condition_option) ?>" <?= $form_condition === $condition_option ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($condition_option) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="field-help">
                                            Use Brand-New for unused items. Use Pre-loved for second-hand or previously owned items.
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <label class="form-label" for="priceField">
                                        Pricing & Stock <span class="req-star">*</span>
                                    </label>
                                    <div class="form-field">
                                        <div class="input-group-inline">
                                            <div class="price-wrap">
                                                <span class="price-prefix">₱</span>
                                                <input
                                                    type="number"
                                                    name="price"
                                                    id="priceField"
                                                    class="input price-input"
                                                    step="0.01"
                                                    min="0"
                                                    value="<?= htmlspecialchars($form_price) ?>"
                                                    required
                                                >
                                            </div>

                                            <input
                                                type="number"
                                                name="stock_qty"
                                                id="stockField"
                                                class="input"
                                                min="1"
                                                step="1"
                                                value="<?= htmlspecialchars($form_stock_qty) ?>"
                                                required
                                            >
                                        </div>

                                        <div class="field-help">
                                            Set a fair price and the quantity currently available. For one-of-one items, keep stock at 1.
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="section-card">
                                <div class="section-head">
                                    <div class="section-icon">
                                        <i class="fa-solid fa-location-dot"></i>
                                    </div>
                                    <div>
                                        <div class="section-title">Seller Location</div>
                                        <div class="section-sub">
                                            This listing will use your approved seller location for consistency across your shop.
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <label class="form-label">
                                        Location
                                    </label>
                                    <div class="form-field">
                                        <div class="readonly-location">
                                            <?= htmlspecialchars($seller_city . ', ' . $seller_province) ?>
                                        </div>

                                        <div class="field-help">
                                            Your listing location is automatically based on your approved seller application. Meetup arrangements can be discussed with buyers through chat later.
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="section-card">
                                <div class="section-head">
                                    <div class="section-icon">
                                        <i class="fa-solid fa-align-left"></i>
                                    </div>
                                    <div>
                                        <div class="section-title">Description</div>
                                        <div class="section-sub">
                                            Share the item’s important details, actual condition, inclusions, and anything buyers should know before messaging you.
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <label class="form-label" for="descriptionField">
                                        Item Description <span class="req-star">*</span>
                                    </label>
                                    <div class="form-field">
                                        <textarea
                                            name="description"
                                            id="descriptionField"
                                            class="textarea"
                                            maxlength="1000"
                                            required
                                        ><?= htmlspecialchars($form_description) ?></textarea>
                                        <div class="field-help">
                                            Mention useful details like brand, size, age, usage history, known flaws, included accessories, or rental terms.
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="section-card">
                                <div class="section-head">
                                    <div class="section-icon">
                                        <i class="fa-solid fa-images"></i>
                                    </div>
                                    <div>
                                        <div class="section-title">Listing Images</div>
                                        <div class="section-sub">
                                            Upload a strong primary image, then add up to 4 more supporting images to help buyers understand the item better.
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <label class="form-label" for="primaryImageField">
                                        Primary Image <span class="req-star">*</span>
                                    </label>
                                    <div class="form-field">
                                        <div class="drop-zone" id="primaryImageZone">
                                            <input type="file" name="primary_image" id="primaryImageField" accept=".jpg,.jpeg,.png,.webp" required>
                                            <div class="drop-icon"><i class="fa-solid fa-image"></i></div>
                                            <div class="drop-label">Click or drag your primary image here</div>
                                            <div class="drop-hint">JPG, JPEG, PNG, or WEBP — max 5 MB</div>
                                        </div>

                                        <div class="drop-filename" id="primaryImageFilename">
                                            <i class="fa-solid fa-file-check"></i>
                                            <span id="primaryImageFilenameTxt"></span>
                                            <button type="button" class="drop-clear" id="primaryImageClear" title="Remove file">
                                                <i class="fa-solid fa-xmark"></i>
                                            </button>
                                        </div>

                                        <div class="field-help warning">
                                            This image becomes the main cover photo buyers will see first.
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <label class="form-label form-label-stack" for="listingImagesField">
                                        <span>Additional Images</span>
                                        <span class="optional-badge">Optional</span>
                                    </label>
                                    <div class="form-field">
                                        <div class="drop-zone" id="listingImagesZone">
                                            <input type="file" name="listing_images[]" id="listingImagesField" accept=".jpg,.jpeg,.png,.webp" multiple>
                                            <div class="drop-icon"><i class="fa-solid fa-photo-film"></i></div>
                                            <div class="drop-label">Click or drag up to 4 more images here</div>
                                            <div class="drop-hint">JPG, JPEG, PNG, or WEBP — max 5 MB each</div>
                                        </div>

                                        <div class="multi-file-list" id="listingImagesList"></div>

                                        <div class="field-help">
                                            Additional images can show other angles, close-up condition details, packaging, interiors, or features.
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="section-card">
                                <div class="section-head">
                                    <div class="section-icon">
                                        <i class="fa-solid fa-check-to-slot"></i>
                                    </div>
                                    <div>
                                        <div class="section-title">Final Review</div>
                                        <div class="section-sub">
                                            Before publishing, make sure your listing details are complete, accurate, and honest.
                                        </div>
                                    </div>
                                </div>

                                <div class="review-note">
                                    Buyers will see your title, price, category, location, description, and uploaded images. Clear and truthful listings usually get better trust and faster responses.
                                </div>

                                <div class="form-actions">
                                    <button type="button" class="secondary-btn" id="cancelBtn">Cancel</button>
                                    <button type="submit" class="primary-btn">
                                        <i class="fa-solid fa-paper-plane"></i>
                                        Publish Listing
                                    </button>
                                </div>
                            </div>

                        </div>
                    </form>
                </div>
            </section>
        </div>
    </main>
</div>

<div class="overlay" id="discardOverlay">
    <div class="modal-box">
        <div class="modal-title">Discard Changes?</div>
        <div class="modal-sub">
            You have unsaved changes. If you leave now, your listing details and selected images will be lost.
        </div>

        <div class="modal-actions">
            <button type="button" class="secondary-btn" id="keepEditingBtn">Keep Editing</button>
            <button type="button" class="danger-btn" id="discardBtn">Discard Changes</button>
        </div>
    </div>
</div>

<script src="form_guard.js"></script>
<script>

    function setupSingleDropZone(zoneId, inputId, filenameId, filenameTxtId, clearBtnId) {
        const zone = document.getElementById(zoneId);
        const input = document.getElementById(inputId);
        const pill = document.getElementById(filenameId);
        const pillTxt = document.getElementById(filenameTxtId);
        const clearBtn = document.getElementById(clearBtnId);

        if (!zone || !input || !pill || !pillTxt || !clearBtn) {
            return;
        }

        function showFile(name) {
            pillTxt.textContent = name;
            pill.classList.add('visible');
        }

        function clearFile() {
            input.value = '';
            pill.classList.remove('visible');
            pillTxt.textContent = '';
        }

        input.addEventListener('change', function () {
            if (input.files.length > 0) {
                showFile(input.files[0].name);
            } else {
                clearFile();
            }
        });

        clearBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            clearFile();
        });

        zone.addEventListener('dragover', function (e) {
            e.preventDefault();
            zone.classList.add('drag-over');
        });

        zone.addEventListener('dragleave', function () {
            zone.classList.remove('drag-over');
        });

        zone.addEventListener('drop', function (e) {
            e.preventDefault();
            zone.classList.remove('drag-over');

            if (e.dataTransfer.files.length > 0) {
                const dt = new DataTransfer();
                dt.items.add(e.dataTransfer.files[0]);
                input.files = dt.files;
                showFile(e.dataTransfer.files[0].name);
            }
        });
    }

    function setupMultiDropZone(zoneId, inputId, listId) {
        const zone = document.getElementById(zoneId);
        const input = document.getElementById(inputId);
        const list = document.getElementById(listId);

        if (!zone || !input || !list) {
            return;
        }

        function renderFiles(files) {
            list.innerHTML = '';

            if (!files || files.length === 0) {
                return;
            }

            Array.from(files).slice(0, 4).forEach(function (file, index) {
                const pill = document.createElement('div');
                pill.className = 'multi-file-pill visible';
                pill.innerHTML = `
                    <i class="fa-solid fa-file-check"></i>
                    <span>${file.name}</span>
                `;
                list.appendChild(pill);
            });
        }

        input.addEventListener('change', function () {
            renderFiles(input.files);
        });

        zone.addEventListener('dragover', function (e) {
            e.preventDefault();
            zone.classList.add('drag-over');
        });

        zone.addEventListener('dragleave', function () {
            zone.classList.remove('drag-over');
        });

        zone.addEventListener('drop', function (e) {
            e.preventDefault();
            zone.classList.remove('drag-over');

            if (e.dataTransfer.files.length > 0) {
                const filesArray = Array.from(e.dataTransfer.files).slice(0, 4);
                const dt = new DataTransfer();

                filesArray.forEach(function (file) {
                    dt.items.add(file);
                });

                input.files = dt.files;
                renderFiles(input.files);
            }
        });
    }


    setupSingleDropZone(
        'primaryImageZone',
        'primaryImageField',
        'primaryImageFilename',
        'primaryImageFilenameTxt',
        'primaryImageClear'
    );

    setupMultiDropZone(
        'listingImagesZone',
        'listingImagesField',
        'listingImagesList'
    );

   

    const createListingForm = document.getElementById('createListingForm');

    if (createListingForm) {
        const initialTitle = document.getElementById('titleField') ? document.getElementById('titleField').value : '';
        const initialCategory = document.getElementById('categoryField') ? document.getElementById('categoryField').value : '';
        const initialCondition = document.getElementById('conditionField') ? document.getElementById('conditionField').value : '';
        const initialPrice = document.getElementById('priceField') ? document.getElementById('priceField').value : '';
        const initialStock = document.getElementById('stockField') ? document.getElementById('stockField').value : '';
        const initialDescription = document.getElementById('descriptionField') ? document.getElementById('descriptionField').value : '';

        function createListingIsDirty() {
            const titleField = document.getElementById('titleField');
            const categoryField = document.getElementById('categoryField');
            const conditionField = document.getElementById('conditionField');
            const priceField = document.getElementById('priceField');
            const stockField = document.getElementById('stockField');
            const descriptionField = document.getElementById('descriptionField');
            const primaryImageField = document.getElementById('primaryImageField');
            const listingImagesField = document.getElementById('listingImagesField');

            if (
                !titleField ||
                !categoryField ||
                !conditionField ||
                !priceField ||
                !stockField ||
                !descriptionField ||
                !primaryImageField ||
                !listingImagesField
            ) {
                return false;
            }

            const titleChanged = titleField.value !== initialTitle;
            const categoryChanged = categoryField.value !== initialCategory;
            const conditionChanged = conditionField.value !== initialCondition;
            const priceChanged = priceField.value !== initialPrice;
            const stockChanged = stockField.value !== initialStock;
            const descriptionChanged = descriptionField.value !== initialDescription;
            const primaryImageChanged = primaryImageField.files.length > 0;
            const additionalImagesChanged = listingImagesField.files.length > 0;

            return (
                titleChanged ||
                categoryChanged ||
                conditionChanged ||
                priceChanged ||
                stockChanged ||
                descriptionChanged ||
                primaryImageChanged ||
                additionalImagesChanged
            );
        }

        setupFormGuard({
            formId: 'createListingForm',
            cancelBtnId: 'cancelBtn',
            backBtnId: 'backBtn',
            discardOverlayId: 'discardOverlay',
            keepEditingBtnId: 'keepEditingBtn',
            discardBtnId: 'discardBtn',
            redirectUrl: 'seller_page.php',
            isDirty: createListingIsDirty
        });
    }
</script>

</body>
</html>