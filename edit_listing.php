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
$listing_id = isset($_GET['listing_id']) ? (int) $_GET['listing_id'] : (int) ($_POST['listing_id'] ?? 0);

$return_search   = $_GET['search']   ?? ($_POST['return_search']   ?? '');
$return_category = $_GET['category'] ?? ($_POST['return_category'] ?? 'all');
$return_status   = $_GET['status']   ?? ($_POST['return_status']   ?? 'all');
$return_archive  = $_GET['archive']  ?? ($_POST['return_archive']  ?? 'all');
$return_sort     = $_GET['sort']     ?? ($_POST['return_sort']     ?? 'latest');
$return_page     = $_GET['page']     ?? ($_POST['return_page']     ?? 1);

if ($listing_id <= 0) {
    sqlsrv_close($authConn);
    sqlsrv_close($listingsConn);
    sqlsrv_close($profileConn);
    header("Location: manage_listings.php?" . http_build_query([
        'search' => $return_search,
        'category' => $return_category ?? 'all',
        'status' => $return_status,
        'archive' => $return_archive,
        'sort' => $return_sort,
        'page' => $return_page
    ]));
    exit();
}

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

/* =========================
   SELLER LOCATION
========================= */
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

/* =========================
   FETCH LISTING
========================= */
$listingQuery = sqlsrv_query(
    $listingsConn,
    "SELECT
        LISTING_ID,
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
     FROM LISTINGS
     WHERE LISTING_ID = ?
       AND ACCOUNT_NO = ?",
    [$listing_id, $user_id]
);

if ($listingQuery === false) {
    die(print_r(sqlsrv_errors(), true));
}

$listing = sqlsrv_fetch_array($listingQuery, SQLSRV_FETCH_ASSOC);

if ($listing === null) {
    sqlsrv_close($authConn);
    sqlsrv_close($listingsConn);
    sqlsrv_close($profileConn);
    header("Location: manage_listings.php?" . http_build_query([
        'search' => $return_search,
        'category' => $return_category ?? 'all',
        'status' => $return_status,
        'archive' => $return_archive,
        'sort' => $return_sort,
        'page' => $return_page
    ]));
    exit();
}

$current_primary_image = trim($listing['PRIMARY_IMAGE_PATH'] ?? '');

$existing_additional_images = [];
$existingImagesQuery = sqlsrv_query(
    $listingsConn,
    "SELECT IMAGE_ID, IMAGE_PATH, SORT_ORDER
     FROM LISTING_IMAGES
     WHERE LISTING_ID = ?
     ORDER BY SORT_ORDER ASC, IMAGE_ID ASC",
    [$listing_id]
);

if ($existingImagesQuery === false) {
    die(print_r(sqlsrv_errors(), true));
}

while ($row = sqlsrv_fetch_array($existingImagesQuery, SQLSRV_FETCH_ASSOC)) {
    $existing_additional_images[] = $row;
}

/* =========================
   FORM DEFAULTS
========================= */
$form_title = trim($listing['TITLE'] ?? '');
$form_category = trim($listing['CATEGORY'] ?? '');
$form_condition = trim($listing['ITEM_CONDITION'] ?? '');
$form_price = isset($listing['PRICE']) ? (string) ((float) $listing['PRICE']) : '';
$form_stock_qty = isset($listing['STOCK_QTY']) ? (string) ((int) $listing['STOCK_QTY']) : '1';
$form_description = trim($listing['DESCRIPTION'] ?? '');

$remove_image_ids = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form_title = trim($_POST['title'] ?? '');
    $form_category = trim($_POST['category'] ?? '');
    $form_condition = trim($_POST['item_condition'] ?? '');
    $form_price = trim($_POST['price'] ?? '');
    $form_stock_qty = trim($_POST['stock_qty'] ?? '1');
    $form_description = trim($_POST['description'] ?? '');
    $remove_image_ids = isset($_POST['remove_existing_images']) && is_array($_POST['remove_existing_images'])
        ? array_map('intval', $_POST['remove_existing_images'])
        : [];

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

    if ($form_price === '' || !is_numeric($form_price) || (float) $form_price < 0) {
        $errors[] = 'Please enter a valid price.';
    }

    if ($form_stock_qty === '' || filter_var($form_stock_qty, FILTER_VALIDATE_INT) === false || (int) $form_stock_qty < 1) {
        $errors[] = 'Stock quantity must be a whole number of at least 1.';
    }

    if ($form_description === '') {
        $errors[] = 'Please enter the item description.';
    } elseif (mb_strlen($form_description) > 1000) {
        $errors[] = 'Description must not exceed 1000 characters.';
    }

    $allowed_extensions = ['jpg', 'jpeg', 'png', 'webp'];
    $max_file_size = 5 * 1024 * 1024;

    $primary_replace_requested = isset($_FILES['primary_image']) && ($_FILES['primary_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

    if ($primary_replace_requested) {
        if ($_FILES['primary_image']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'The replacement primary image could not be uploaded.';
        } else {
            $primary_ext = strtolower(pathinfo($_FILES['primary_image']['name'], PATHINFO_EXTENSION));

            if (!in_array($primary_ext, $allowed_extensions, true)) {
                $errors[] = 'Primary image must be JPG, JPEG, PNG, or WEBP.';
            }

            if ((int) $_FILES['primary_image']['size'] > $max_file_size) {
                $errors[] = 'Primary image must not exceed 5 MB.';
            }

            $primary_info = @getimagesize($_FILES['primary_image']['tmp_name']);
            if ($primary_info === false) {
                $errors[] = 'Primary image file is invalid.';
            }
        }
    }

    $new_additional_files = [];
    if (isset($_FILES['listing_images']) && is_array($_FILES['listing_images']['name'])) {
        $total_additional = count($_FILES['listing_images']['name']);

        for ($i = 0; $i < $total_additional; $i++) {
            $name = $_FILES['listing_images']['name'][$i] ?? '';
            $tmp_name = $_FILES['listing_images']['tmp_name'][$i] ?? '';
            $error = $_FILES['listing_images']['error'][$i] ?? UPLOAD_ERR_NO_FILE;
            $size = $_FILES['listing_images']['size'][$i] ?? 0;

            if ($name === '' && $error === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            if ($error !== UPLOAD_ERR_OK) {
                $errors[] = 'One of the new additional images could not be uploaded.';
                continue;
            }

            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

            if (!in_array($ext, $allowed_extensions, true)) {
                $errors[] = 'Additional images must be JPG, JPEG, PNG, or WEBP only.';
                continue;
            }

            if ((int) $size > $max_file_size) {
                $errors[] = 'Each additional image must not exceed 5 MB.';
                continue;
            }

            $img_info = @getimagesize($tmp_name);
            if ($img_info === false) {
                $errors[] = 'One of the additional image files is invalid.';
                continue;
            }

            $new_additional_files[] = [
                'name' => $name,
                'tmp_name' => $tmp_name,
                'extension' => $ext
            ];
        }
    }

    $existing_ids = array_map(
        fn($img) => (int) ($img['IMAGE_ID'] ?? 0),
        $existing_additional_images
    );

    foreach ($remove_image_ids as $remove_id) {
        if (!in_array($remove_id, $existing_ids, true)) {
            $errors[] = 'One of the selected existing images is invalid.';
            break;
        }
    }

    $remaining_existing_count = count($existing_additional_images) - count($remove_image_ids);
    $future_additional_total = $remaining_existing_count + count($new_additional_files);

    if ($future_additional_total > 4) {
        $errors[] = 'You may only keep up to 4 additional images in total.';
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
        $new_primary_relative_path = $current_primary_image;
        $old_primary_absolute_path = $current_primary_image !== '' ? (__DIR__ . '/' . $current_primary_image) : '';
        $new_additional_insert_rows = [];
        $removed_existing_paths = [];

        if (empty($errors) && $primary_replace_requested) {
            $primary_ext = strtolower(pathinfo($_FILES['primary_image']['name'], PATHINFO_EXTENSION));
            $primary_filename = 'listing_primary_' . $user_id . '_' . time() . '_' . uniqid() . '.' . $primary_ext;
            $primary_relative_path = $upload_dir_relative . $primary_filename;
            $primary_absolute_path = $upload_dir_absolute . $primary_filename;

            if (!move_uploaded_file($_FILES['primary_image']['tmp_name'], $primary_absolute_path)) {
                $errors[] = 'Unable to upload the replacement primary image right now.';
            } else {
                $moved_files[] = $primary_absolute_path;
                $new_primary_relative_path = $primary_relative_path;
            }
        }

        if (empty($errors) && !empty($new_additional_files)) {
            foreach ($new_additional_files as $index => $file) {
                $extra_filename = 'listing_extra_' . $user_id . '_' . time() . '_' . uniqid() . '_' . $index . '.' . $file['extension'];
                $extra_relative_path = $upload_dir_relative . $extra_filename;
                $extra_absolute_path = $upload_dir_absolute . $extra_filename;

                if (!move_uploaded_file($file['tmp_name'], $extra_absolute_path)) {
                    $errors[] = 'Unable to upload one of the new additional images.';
                    break;
                }

                $moved_files[] = $extra_absolute_path;
                $new_additional_insert_rows[] = $extra_relative_path;
            }
        }

        if (empty($errors)) {
            if (!sqlsrv_begin_transaction($listingsConn)) {
                $errors[] = 'Unable to start the update transaction.';
            }
        }

        if (empty($errors)) {
            $update_listing = sqlsrv_query(
                $listingsConn,
                "UPDATE LISTINGS
                 SET TITLE = ?,
                     CATEGORY = ?,
                     ITEM_CONDITION = ?,
                     DESCRIPTION = ?,
                     PRICE = ?,
                     STOCK_QTY = ?,
                     PROVINCE = ?,
                     CITY = ?,
                     PRIMARY_IMAGE_PATH = ?
                 WHERE LISTING_ID = ?
                   AND ACCOUNT_NO = ?",
                [
                    $form_title,
                    $form_category,
                    $form_condition,
                    $form_description,
                    (float) $form_price,
                    (int) $form_stock_qty,
                    $seller_province,
                    $seller_city,
                    $new_primary_relative_path,
                    $listing_id,
                    $user_id
                ]
            );

            if ($update_listing === false) {
                $errors[] = 'Unable to update the listing right now.';
            }
        }

        if (empty($errors) && !empty($remove_image_ids)) {
            foreach ($existing_additional_images as $existing_img) {
                $img_id = (int) ($existing_img['IMAGE_ID'] ?? 0);
                if (in_array($img_id, $remove_image_ids, true)) {
                    $removed_existing_paths[] = trim((string) ($existing_img['IMAGE_PATH'] ?? ''));
                }
            }

            $placeholders = implode(',', array_fill(0, count($remove_image_ids), '?'));
            $params = array_merge([$listing_id], $remove_image_ids);

            $delete_existing = sqlsrv_query(
                $listingsConn,
                "DELETE FROM LISTING_IMAGES
                 WHERE LISTING_ID = ?
                   AND IMAGE_ID IN ($placeholders)",
                $params
            );

            if ($delete_existing === false) {
                $errors[] = 'Unable to remove one of the existing additional images.';
            }
        }

        if (empty($errors) && !empty($new_additional_insert_rows)) {
            $sortOrderQuery = sqlsrv_query(
                $listingsConn,
                "SELECT ISNULL(MAX(SORT_ORDER), 0) AS MAX_SORT
                 FROM LISTING_IMAGES
                 WHERE LISTING_ID = ?",
                [$listing_id]
            );

            if ($sortOrderQuery === false) {
                $errors[] = 'Unable to prepare sort order for new images.';
            } else {
                $sortRow = sqlsrv_fetch_array($sortOrderQuery, SQLSRV_FETCH_ASSOC);
                $sort_order = (int) ($sortRow['MAX_SORT'] ?? 0) + 1;

                foreach ($new_additional_insert_rows as $path) {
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
                            $path,
                            $sort_order
                        ]
                    );

                    if ($insert_image === false) {
                        $errors[] = 'Unable to save one of the new additional images.';
                        break;
                    }

                    $sort_order++;
                }
            }
        }

        if (empty($errors)) {
            if (!sqlsrv_commit($listingsConn)) {
                sqlsrv_rollback($listingsConn);
                $errors[] = 'Unable to finalize your listing changes.';
            }
        } else {
            sqlsrv_rollback($listingsConn);
        }

        if (!empty($errors)) {
            foreach ($moved_files as $path) {
                if (file_exists($path) && is_file($path)) {
                    @unlink($path);
                }
            }
        }

        if (empty($errors)) {
            if ($primary_replace_requested && $old_primary_absolute_path !== '' && file_exists($old_primary_absolute_path) && is_file($old_primary_absolute_path)) {
                @unlink($old_primary_absolute_path);
            }

            foreach ($removed_existing_paths as $removed_path) {
                $removed_absolute = __DIR__ . '/' . $removed_path;
                if ($removed_path !== '' && file_exists($removed_absolute) && is_file($removed_absolute)) {
                    @unlink($removed_absolute);
                }
            }

            sqlsrv_close($authConn);
            sqlsrv_close($listingsConn);
            sqlsrv_close($profileConn);
            header("Location: manage_listings.php?" . http_build_query([
                'search' => $return_search,
                'category' => $return_category ?? 'all',
                'status' => $return_status,
                'archive' => $return_archive,
                'sort' => $return_sort,
                'page' => $return_page,
                'msg' => 'updated'
            ]));

            exit();
        }
    }
}

sqlsrv_close($authConn);
sqlsrv_close($listingsConn);
sqlsrv_close($profileConn);

function imageExistsRelative(string $relativePath): bool
{
    if ($relativePath === '') {
        return false;
    }

    return file_exists(__DIR__ . '/' . $relativePath);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Listing — LocalHustle</title>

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

        .field-help {
            font-size: 12px;
            color: var(--text-soft);
            line-height: 1.6;
        }

        .field-help.warning {
            color: var(--amber-text);
        }

        .readonly-image-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(170px, 1fr));
            gap: 14px;
        }

        .current-image-card {
            border: 1px solid rgba(23,32,24,0.08);
            border-radius: 18px;
            background: rgba(255,255,255,0.82);
            overflow: hidden;
        }

        .current-image-thumb {
            width: 100%;
            aspect-ratio: 4 / 3;
            background: linear-gradient(135deg, #eef5f1, #f6f3ee);
            overflow: hidden;
        }

        .current-image-thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .current-image-meta {
            padding: 12px;
            display: grid;
            gap: 10px;
        }

        .current-image-label {
            font-size: 12px;
            font-weight: 800;
            color: var(--text-main);
        }

        .image-remove-check {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 12px;
            color: var(--text-soft);
            cursor: pointer;
        }

        .image-remove-check input {
            accent-color: var(--green-mid);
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
            <button type="button" class="nav-action-btn" id="backBtn" title="Back to Manage Listings">
                <i class="fa-solid fa-arrow-left"></i>
            </button>
        </div>
    </nav>

    <main class="page-body">
        <div class="page-stack">
            <section class="page-card">
                <div class="page-head">
                    <div class="page-title">Edit Listing</div>
                    <div class="page-sub">
                        Update your listing details, refresh images, and keep your post accurate and attractive for buyers.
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
                    <form method="POST" id="editListingForm" enctype="multipart/form-data" novalidate>
                        <input type="hidden" name="listing_id" value="<?= $listing_id ?>">
                        <input type="hidden" name="return_search" value="<?= htmlspecialchars($return_search) ?>">
                        <input type="hidden" name="return_category" value="<?= htmlspecialchars($return_category ?? 'all') ?>">
                        <input type="hidden" name="return_status" value="<?= htmlspecialchars($return_status) ?>">
                        <input type="hidden" name="return_archive" value="<?= htmlspecialchars($return_archive) ?>">
                        <input type="hidden" name="return_sort" value="<?= htmlspecialchars($return_sort) ?>">
                        <input type="hidden" name="return_page" value="<?= (int)$return_page ?>">

                        <div class="form-grid">

                            <div class="section-card">
                                <div class="section-head">
                                    <div class="section-icon">
                                        <i class="fa-solid fa-box-open"></i>
                                    </div>
                                    <div>
                                        <div class="section-title">Item Basics</div>
                                        <div class="section-sub">
                                            Update the core details buyers see first when they open your listing.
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
                                            Update the current price and quantity available. For one-of-one items, keep stock at 1.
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
                                            This listing continues to use your approved seller location for consistency across your seller account.
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <label class="form-label">Location</label>
                                    <div class="form-field">
                                        <div class="readonly-location">
                                            <?= htmlspecialchars($seller_city . ', ' . $seller_province) ?>
                                        </div>

                                        <div class="field-help">
                                            Your listing location is automatically based on your approved seller application and cannot be edited here.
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
                                            Update the item’s important details, actual condition, inclusions, and anything buyers should know before messaging you.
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
                                        <i class="fa-solid fa-image"></i>
                                    </div>
                                    <div>
                                        <div class="section-title">Primary Image</div>
                                        <div class="section-sub">
                                            Keep your current main image or upload a new one to replace it.
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <label class="form-label">
                                        Current Primary <span class="req-star">*</span>
                                    </label>
                                    <div class="form-field">
                                        <?php if ($current_primary_image !== '' && imageExistsRelative($current_primary_image)): ?>
                                            <div class="current-image-card" style="max-width: 320px;">
                                                <div class="current-image-thumb">
                                                    <img src="<?= htmlspecialchars($current_primary_image) ?>" alt="Current primary image">
                                                </div>
                                                <div class="current-image-meta">
                                                    <div class="current-image-label">Current primary image</div>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <div class="field-help warning">
                                                Your current primary image file could not be found. Uploading a replacement is recommended.
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <label class="form-label" for="primaryImageField">
                                        Replace Primary
                                    </label>
                                    <div class="form-field">
                                        <div class="drop-zone" id="primaryImageZone">
                                            <input type="file" name="primary_image" id="primaryImageField" accept=".jpg,.jpeg,.png,.webp">
                                            <div class="drop-icon"><i class="fa-solid fa-image"></i></div>
                                            <div class="drop-label">Click or drag a new primary image here</div>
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
                                            If you leave this blank, your current primary image will be kept.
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
                                        <div class="section-title">Additional Images</div>
                                        <div class="section-sub">
                                            Keep, remove, or add supporting images. You can have up to 4 additional images in total.
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <label class="form-label form-label-stack">
                                        <span>Current Images</span>
                                        <span class="optional-badge">Optional</span>
                                    </label>
                                    <div class="form-field">
                                        <?php if (!empty($existing_additional_images)): ?>
                                            <div class="readonly-image-grid">
                                                <?php foreach ($existing_additional_images as $existing_img): ?>
                                                    <?php
                                                    $existing_img_id = (int) ($existing_img['IMAGE_ID'] ?? 0);
                                                    $existing_img_path = trim((string) ($existing_img['IMAGE_PATH'] ?? ''));
                                                    $existing_checked = in_array($existing_img_id, $remove_image_ids, true);
                                                    ?>
                                                    <div class="current-image-card">
                                                        <div class="current-image-thumb">
                                                            <?php if ($existing_img_path !== '' && imageExistsRelative($existing_img_path)): ?>
                                                                <img src="<?= htmlspecialchars($existing_img_path) ?>" alt="Existing listing image">
                                                            <?php else: ?>
                                                                <div class="listing-thumb-fallback">
                                                                    <i class="fa-solid fa-image"></i>
                                                                </div>
                                                            <?php endif; ?>
                                                        </div>

                                                        <div class="current-image-meta">
                                                            <div class="current-image-label">Existing additional image</div>

                                                            <label class="image-remove-check">
                                                                <input
                                                                    type="checkbox"
                                                                    name="remove_existing_images[]"
                                                                    value="<?= $existing_img_id ?>"
                                                                    <?= $existing_checked ? 'checked' : '' ?>
                                                                >
                                                                Remove this image
                                                            </label>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php else: ?>
                                            <div class="field-help">
                                                This listing does not have any additional images yet.
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <label class="form-label form-label-stack" for="listingImagesField">
                                        <span>Add New Images</span>
                                        <span class="optional-badge">Optional</span>
                                    </label>
                                    <div class="form-field">
                                        <div class="drop-zone" id="listingImagesZone">
                                            <input type="file" name="listing_images[]" id="listingImagesField" accept=".jpg,.jpeg,.png,.webp" multiple>
                                            <div class="drop-icon"><i class="fa-solid fa-photo-film"></i></div>
                                            <div class="drop-label">Click or drag more images here</div>
                                            <div class="drop-hint">JPG, JPEG, PNG, or WEBP — max 5 MB each</div>
                                        </div>

                                        <div class="multi-file-list" id="listingImagesList"></div>

                                        <div class="field-help">
                                            Total additional images after this edit must stay at 4 or fewer.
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
                                            Before saving, make sure your listing details remain accurate, honest, and complete.
                                        </div>
                                    </div>
                                </div>

                                <div class="review-note">
                                    Your updated listing will continue using your current seller location and will immediately reflect the new details after saving.
                                </div>

                                <div class="form-actions">
                                    <button type="button" class="secondary-btn" id="cancelBtn">Cancel</button>
                                    <button type="submit" class="primary-btn">
                                        <i class="fa-solid fa-floppy-disk"></i>
                                        Save Changes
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
            You have unsaved changes. If you leave now, your updated listing details and selected images will be lost.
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

            Array.from(files).slice(0, 4).forEach(function (file) {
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

    const editListingForm = document.getElementById('editListingForm');

    if (editListingForm) {
        const initialTitle = document.getElementById('titleField') ? document.getElementById('titleField').value : '';
        const initialCategory = document.getElementById('categoryField') ? document.getElementById('categoryField').value : '';
        const initialCondition = document.getElementById('conditionField') ? document.getElementById('conditionField').value : '';
        const initialPrice = document.getElementById('priceField') ? document.getElementById('priceField').value : '';
        const initialStock = document.getElementById('stockField') ? document.getElementById('stockField').value : '';
        const initialDescription = document.getElementById('descriptionField') ? document.getElementById('descriptionField').value : '';

        const initialRemoveChecks = Array.from(document.querySelectorAll('input[name="remove_existing_images[]"]')).map(function (input) {
            return input.checked;
        });

        function editListingIsDirty() {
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

            const removeChecks = Array.from(document.querySelectorAll('input[name="remove_existing_images[]"]'));
            const removeChanged = removeChecks.some(function (input, index) {
                return input.checked !== initialRemoveChecks[index];
            });

            return (
                titleField.value !== initialTitle ||
                categoryField.value !== initialCategory ||
                conditionField.value !== initialCondition ||
                priceField.value !== initialPrice ||
                stockField.value !== initialStock ||
                descriptionField.value !== initialDescription ||
                primaryImageField.files.length > 0 ||
                listingImagesField.files.length > 0 ||
                removeChanged
            );
        }

        setupFormGuard({
            formId: 'editListingForm',
            cancelBtnId: 'cancelBtn',
            backBtnId: 'backBtn',
            discardOverlayId: 'discardOverlay',
            keepEditingBtnId: 'keepEditingBtn',
            discardBtnId: 'discardBtn',
            redirectUrl: 'manage_listings.php?<?= http_build_query([
                'search' => $return_search,
                'category' => $return_category ?? 'all',
                'status' => $return_status,
                'archive' => $return_archive,
                'sort' => $return_sort,
                'page' => $return_page
            ]) ?>',
            isDirty: editListingIsDirty
        });
    }
</script>

</body>
</html>