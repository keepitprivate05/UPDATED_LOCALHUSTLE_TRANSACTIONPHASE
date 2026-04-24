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

$profileConnectionOptions = [
    "Database" => "LocalHustle_UserProfile",
    "Uid"      => "",
    "PWD"      => ""
];

$notifConnectionOptions = [
    "Database" => "LocalHustle_Notifications",
    "Uid"      => "",
    "PWD"      => ""
];

$authConn = sqlsrv_connect($serverName, $authConnectionOptions);
if ($authConn === false) {
    die(print_r(sqlsrv_errors(), true));
}

$profileConn = sqlsrv_connect($serverName, $profileConnectionOptions);
if ($profileConn === false) {
    die(print_r(sqlsrv_errors(), true));
}

$notifConn = sqlsrv_connect($serverName, $notifConnectionOptions);
if ($notifConn === false) {
    die(print_r(sqlsrv_errors(), true));
}

$user_id = (int) $_SESSION['user_id'];

$result = sqlsrv_query(
    $authConn,
    "SELECT USERNAME, SELLER_STATUS
     FROM ACCOUNTS
     WHERE ACCOUNT_NO = ?",
    [$user_id]
);

if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}

$user = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);

if ($user === null) {
    session_destroy();
    header("Location: login.html?error=invalid");
    exit();
}

$username = trim($user['USERNAME'] ?? '');
$seller_status = strtolower(trim($user['SELLER_STATUS'] ?? 'none'));

if ($seller_status === 'approved') {
    sqlsrv_close($authConn);
    sqlsrv_close($profileConn);
    sqlsrv_close($notifConn);
    header("Location: seller_page.php");
    exit();
}



$sql_now_result = sqlsrv_query($profileConn, "SELECT SYSDATETIME() AS CURRENT_DB_TIME");
if ($sql_now_result === false) {
    die(print_r(sqlsrv_errors(), true));
}

$sql_now_row = sqlsrv_fetch_array($sql_now_result, SQLSRV_FETCH_ASSOC);
$current_db_time = $sql_now_row['CURRENT_DB_TIME'] ?? null;

$latest_result = sqlsrv_query(
    $profileConn,
    "SELECT TOP 1
        APPLICATION_ID,
        ACCOUNT_NO,
        ATTEMPT_NO,
        CONTACT_NUMBER,
        PROVINCE,
        CITY,
        SELLER_BIO,
        VALID_ID_PATH,
        SUPPORTING_DOC_PATH,
        APPLICATION_STATUS,
        ADMIN_NOTES,
        SUBMITTED_AT,
        REVIEWED_AT,
        REVIEWED_BY,
        REAPPLY_AVAILABLE_AT,
        UPDATED_AT
     FROM SELLER_APPLICATIONS
     WHERE ACCOUNT_NO = ?
     ORDER BY ATTEMPT_NO DESC",
    [$user_id]
);

if ($latest_result === false) {
    die(print_r(sqlsrv_errors(), true));
}

$latest_application = sqlsrv_fetch_array($latest_result, SQLSRV_FETCH_ASSOC);

$attempt_no = '';
$contact_number = '';
$province = '';
$city = '';
$seller_bio = '';
$valid_id_path = '';
$supporting_doc_path = '';
$admin_notes = '';
$submitted_at = null;
$reviewed_at = null;
$reapply_available_at = null;

if ($latest_application) {
    $attempt_no = $latest_application['ATTEMPT_NO'] ?? '';
    $contact_number = trim($latest_application['CONTACT_NUMBER'] ?? '');
    $province = trim($latest_application['PROVINCE'] ?? '');
    $city = trim($latest_application['CITY'] ?? '');
    $seller_bio = trim($latest_application['SELLER_BIO'] ?? '');
    $valid_id_path = trim($latest_application['VALID_ID_PATH'] ?? '');
    $supporting_doc_path = trim($latest_application['SUPPORTING_DOC_PATH'] ?? '');
    $admin_notes = trim($latest_application['ADMIN_NOTES'] ?? '');
    $submitted_at = $latest_application['SUBMITTED_AT'] ?? null;
    $reviewed_at = $latest_application['REVIEWED_AT'] ?? null;
    $reapply_available_at = $latest_application['REAPPLY_AVAILABLE_AT'] ?? null;
}

$allow_reapply = false;

if ($seller_status === 'rejected') {
    if ($reapply_available_at instanceof DateTime && $current_db_time instanceof DateTime) {
        $allow_reapply = $current_db_time >= $reapply_available_at;
    } else {
        $allow_reapply = true;
    }
}

$errors = [];

$form_contact_number = '';
$form_province = '';
$form_city = '';
$form_seller_bio = '';

if ($seller_status === 'rejected' && $allow_reapply) {
    $form_contact_number = $contact_number;
    $form_province = $province;
    $form_city = $city;
    $form_seller_bio = $seller_bio;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($seller_status === 'none' || ($seller_status === 'rejected' && $allow_reapply)) {
        $form_contact_number = trim($_POST['contact_number'] ?? '');
        $form_province = trim($_POST['province'] ?? '');
        $form_city = trim($_POST['city'] ?? '');
        $form_seller_bio = trim($_POST['seller_bio'] ?? '');

        if (
            $form_contact_number === '' ||
            $form_province === '' ||
            $form_city === '' ||
            $form_seller_bio === ''
        ) {
            $errors[] = 'Please fill in all required fields.';
        }

        if (!isset($_FILES['valid_id']) || $_FILES['valid_id']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Please upload a valid ID.';
        }

        $new_valid_id_path = '';
        $new_supporting_doc_path = null;

        if (empty($errors)) {
            $valid_dir = "Images/Uploads/Valid_IDs/";
            $support_dir = "Images/Uploads/Supporting_Docs/";

            $valid_extension = strtolower(pathinfo($_FILES['valid_id']['name'], PATHINFO_EXTENSION));
            $valid_filename = 'valid_id_' . $user_id . '_' . time() . '_' . uniqid() . '.' . $valid_extension;
            $valid_target = $valid_dir . $valid_filename;

            if (!move_uploaded_file($_FILES['valid_id']['tmp_name'], $valid_target)) {
                $errors[] = 'Unable to upload the valid ID right now.';
            } else {
                $new_valid_id_path = $valid_target;
            }

            if (
                empty($errors) &&
                isset($_FILES['supporting_doc']) &&
                $_FILES['supporting_doc']['error'] === UPLOAD_ERR_OK
            ) {
                $support_extension = strtolower(pathinfo($_FILES['supporting_doc']['name'], PATHINFO_EXTENSION));
                $support_filename = 'support_doc_' . $user_id . '_' . time() . '_' . uniqid() . '.' . $support_extension;
                $support_target = $support_dir . $support_filename;

                if (!move_uploaded_file($_FILES['supporting_doc']['tmp_name'], $support_target)) {
                    $errors[] = 'Unable to upload the supporting document right now.';
                } else {
                    $new_supporting_doc_path = $support_target;
                }
            }
        }

        if (empty($errors)) {
            $attempt_query = sqlsrv_query(
            $profileConn,
            "SELECT MAX(ATTEMPT_NO) AS LAST_ATTEMPT
            FROM SELLER_APPLICATIONS
            WHERE ACCOUNT_NO = ?",
            [$user_id]
        );

            if ($attempt_query === false) {
                die(print_r(sqlsrv_errors(), true));
            }

            $attempt_row = sqlsrv_fetch_array($attempt_query, SQLSRV_FETCH_ASSOC);
            $last_attempt = (int) ($attempt_row['LAST_ATTEMPT'] ?? 0);
            $new_attempt_no = $last_attempt + 1;

            $insert = sqlsrv_query(
                $profileConn,
                "INSERT INTO SELLER_APPLICATIONS
                (
                    ACCOUNT_NO,
                    ATTEMPT_NO,
                    CONTACT_NUMBER,
                    PROVINCE,
                    CITY,
                    SELLER_BIO,
                    VALID_ID_PATH,
                    SUPPORTING_DOC_PATH,
                    APPLICATION_STATUS
                )
                OUTPUT INSERTED.APPLICATION_ID
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')",
                [
                    $user_id,
                    $new_attempt_no,
                    $form_contact_number,
                    $form_province,
                    $form_city,
                    $form_seller_bio,
                    $new_valid_id_path,
                    $new_supporting_doc_path
                ]
            );

            if ($insert === false) {
                die(print_r(sqlsrv_errors(), true));
            }

            $insertedRow = sqlsrv_fetch_array($insert, SQLSRV_FETCH_ASSOC);
            $application_id = (int) ($insertedRow['APPLICATION_ID'] ?? 0);

            $message = '@' . $username . ' submitted a seller application';

            $notif_insert = sqlsrv_query(
                $notifConn,
                "INSERT INTO NOTIFICATIONS
                (TYPE, MESSAGE, TARGET_ROLE, REFERENCE_ID, REFERENCE_TYPE)
                VALUES (?, ?, ?, ?, ?)",
                [
                    'application_submitted',
                    $message,
                    'admin',
                    $application_id > 0 ? $application_id : null,
                    'seller_application'
                ]
            );

            $update = sqlsrv_query(
                $authConn,
                "UPDATE ACCOUNTS
                SET SELLER_STATUS = 'pending',
                    UPDATED_AT = SYSDATETIME()
                WHERE ACCOUNT_NO = ?",
                [$user_id]
            );

            if ($update === false) {
                die(print_r(sqlsrv_errors(), true));
            }

            sqlsrv_close($authConn);
            sqlsrv_close($profileConn);
            sqlsrv_close($notifConn);
            header("Location: user_dashboard.php?apply=success");
            exit();
        }
    }
}

function formatDateTimeValue($value)
{
    if ($value instanceof DateTime) {
        return $value->format('F j, Y g:i A');
    }

    return '';
}

$page_title = 'Apply as Seller';
$page_sub = 'Submit your seller application to unlock listing access and marketplace selling tools.';

if ($seller_status === 'approved') {
    $page_title = 'Seller Access Approved';
    $page_sub = 'Your seller account is now active. You can start creating listings and begin selling on LocalHustle.';
} elseif ($seller_status === 'pending') {
    $page_title = 'Seller Application Under Review';
    $page_sub = 'Your seller application has been submitted and is currently waiting for review.';
} elseif ($seller_status === 'rejected') {
    if ($allow_reapply) {
        $page_title = 'Update Seller Application';
        $page_sub = 'Your previous seller application was not approved. Review the feedback below and submit an updated application.';
    } else {
        $page_title = 'Application Not Approved';
        $page_sub = 'Your previous seller application was not approved. You may submit a new application after the cooldown period ends.';
    }
} elseif ($seller_status === 'suspended') {
    $page_title = 'Seller Access Restricted';
    $page_sub = 'Your seller access is currently restricted. Please review the account note below for more details.';
}

$review_display = '';
if ($reviewed_at instanceof DateTime) {
    $review_display = formatDateTimeValue($reviewed_at);
} elseif ($submitted_at instanceof DateTime) {
    $review_display = formatDateTimeValue($submitted_at);
}

$submitted_display = formatDateTimeValue($submitted_at);
$reapply_display = formatDateTimeValue($reapply_available_at);

$has_form = $seller_status === 'none' || ($seller_status === 'rejected' && $allow_reapply);

$region4a_locations = [
    'Batangas' => [
        'Agoncillo', 'Alitagtag', 'Balayan', 'Balete', 'Batangas City', 'Bauan', 'Calaca',
        'Calatagan', 'Cuenca', 'Ibaan', 'Laurel', 'Lemery', 'Lian', 'Lipa City', 'Lobo',
        'Mabini', 'Malvar', 'Mataasnakahoy', 'Nasugbu', 'Padre Garcia', 'Rosario',
        'San Jose', 'San Juan', 'San Luis', 'San Nicolas', 'San Pascual', 'Santa Teresita',
        'Santo Tomas', 'Taal', 'Talisay', 'Tanauan City', 'Taysan', 'Tingloy', 'Tuy'
    ],
    'Cavite' => [
        'Alfonso', 'Amadeo', 'Bacoor City', 'Carmona', 'Cavite City', 'Dasmarinas City',
        'General Emilio Aguinaldo', 'General Mariano Alvarez', 'General Trias City', 'Imus City',
        'Indang', 'Kawit', 'Magallanes', 'Maragondon', 'Mendez', 'Naic', 'Noveleta',
        'Rosario', 'Silang', 'Tagaytay City', 'Tanza', 'Ternate', 'Trece Martires City'
    ],
    'Laguna' => [
        'Alaminos', 'Bay', 'Binan City', 'Cabuyao City', 'Calamba City', 'Calauan',
        'Cavinti', 'Famy', 'Kalayaan', 'Liliw', 'Los Banos', 'Luisiana', 'Lumban',
        'Mabitac', 'Magdalena', 'Majayjay', 'Nagcarlan', 'Paete', 'Pagsanjan',
        'Pakil', 'Pangil', 'Pila', 'Rizal', 'San Pablo City', 'San Pedro City',
        'Santa Cruz', 'Santa Maria', 'Santa Rosa City', 'Siniloan', 'Victoria'
    ],
    'Quezon' => [
        'Agdangan', 'Alabat', 'Atimonan', 'Buenavista', 'Burdeos', 'Calauag', 'Candelaria',
        'Catanauan', 'Dolores', 'General Luna', 'General Nakar', 'Guinayangan', 'Gumaca',
        'Infanta', 'Jomalig', 'Lopez', 'Lucban', 'Lucena City', 'Macalelon', 'Mauban',
        'Mulanay', 'Padre Burgos', 'Pagbilao', 'Panukulan', 'Patnanungan', 'Perez',
        'Pitogo', 'Plaridel', 'Polillo', 'Quezon', 'Real', 'Sampaloc', 'San Andres',
        'San Antonio', 'San Francisco', 'San Narciso', 'Sariaya', 'Tagkawayan', 'Tayabas City',
        'Tiaong', 'Unisan'
    ],
    'Rizal' => [
        'Angono', 'Antipolo City', 'Baras', 'Binangonan', 'Cainta', 'Cardona', 'Jala-Jala',
        'Morong', 'Pililla', 'Rodriguez', 'San Mateo', 'Tanay', 'Taytay', 'Teresa'
    ]
];

sqlsrv_close($authConn);
sqlsrv_close($profileConn);
sqlsrv_close($notifConn);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?> — LocalHustle</title>

    <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=DM+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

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
            --blue-text: #2d5bba;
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

        .brand-button {
            border: none;
            background: transparent;
            padding: 0;
            cursor: pointer;
            text-align: left;
        }

        .brand:hover {
            opacity: 0.9;
            transform: translateY(-1px);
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

        .content-wrap { padding: 20px 30px 30px; }

        .state-panel {
            border: 1px solid rgba(23,32,24,0.06);
            background: rgba(255,255,255,0.72);
            border-radius: 24px;
            padding: 24px;
        }

        .state-panel + .state-panel { margin-top: 18px; }

        .state-head {
            display: flex;
            align-items: flex-start;
            gap: 14px;
            margin-bottom: 18px;
        }

        .state-icon {
            width: 48px;
            height: 48px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            flex-shrink: 0;
        }

        .state-icon.pending { background: rgba(45,91,186,0.10); color: var(--blue-text); }
        .state-icon.rejected { background: rgba(205,76,76,0.12); color: var(--red-text); }
        .state-icon.suspended { background: rgba(245,158,11,0.14); color: var(--amber-text); }
        .state-icon.apply { background: rgba(34,197,94,0.10); color: var(--green-mid); }

        .state-title {
            font-size: 18px;
            font-weight: 800;
            color: var(--text-main);
            line-height: 1.3;
        }

        .state-sub {
            margin-top: 4px;
            font-size: 13px;
            color: var(--text-soft);
            line-height: 1.7;
        }

        .meta-grid { display: grid; gap: 12px; }

        .meta-row {
            display: grid;
            grid-template-columns: 180px 1fr;
            gap: 16px;
            align-items: start;
            padding: 12px 0;
            border-top: 1px solid rgba(235,227,213,0.85);
        }

        .meta-row:first-child {
            border-top: none;
            padding-top: 0;
        }

        .meta-label {
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.4px;
            color: var(--text-faint);
            text-transform: uppercase;
        }

        .meta-value {
            font-size: 14px;
            color: var(--text-main);
            line-height: 1.7;
        }

        .admin-note-box {
            background: rgba(245,240,232,0.60);
            border: 1px solid rgba(235,227,213,0.92);
            border-radius: 18px;
            padding: 16px;
            line-height: 1.7;
        }

        .admin-note-box.suspended-note {
            background: rgba(245,158,11,0.10);
            border-color: rgba(245,158,11,0.20);
        }

        .cooldown-box {
            background: rgba(245,158,11,0.10);
            border: 1px solid rgba(245,158,11,0.20);
            border-radius: 18px;
            padding: 16px 18px;
        }

        .cooldown-title {
            font-size: 13px;
            font-weight: 800;
            color: var(--amber-text);
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }

        .cooldown-text {
            margin-top: 8px;
            font-size: 14px;
            color: var(--text-main);
            line-height: 1.7;
        }

        .cooldown-date {
            margin-top: 6px;
            font-size: 14px;
            font-weight: 700;
            color: var(--amber-text);
        }

        .form-wrap { padding: 20px 30px 30px; }
        .form-grid { display: grid; gap: 18px; }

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

        .form-label-stack {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 8px;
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

        .form-field { display: grid; gap: 8px; }

        .input,
        .textarea,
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

        .textarea {
            min-height: 128px;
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

        .location-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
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

        .field-help {
            font-size: 12px;
            color: var(--text-soft);
            line-height: 1.6;
        }

        .field-help.warning { color: var(--amber-text); }
        .field-help.emphasis { color: var(--green-mid); }

        .form-actions,
        .panel-actions {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
            margin-top: 24px;
            flex-wrap: wrap;
        }

        .primary-btn,
        .secondary-btn,
        .danger-btn,
        .disabled-btn {
            border: none;
            border-radius: 999px;
            padding: 13px 20px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.18s ease, transform 0.18s ease, color 0.18s ease, opacity 0.18s ease;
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

        .disabled-btn {
            background: rgba(245,240,232,0.70);
            color: var(--text-faint);
            cursor: not-allowed;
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
            .form-row,
            .meta-row {
                grid-template-columns: 1fr;
                gap: 8px;
            }

            .form-label { padding-top: 0; }

            .location-grid {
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
            .content-wrap,
            .form-wrap {
                padding-left: 20px;
                padding-right: 20px;
            }

            .status-message {
                margin-left: 20px;
                margin-right: 20px;
            }

            .form-actions,
            .panel-actions,
            .modal-actions {
                flex-direction: column-reverse;
            }
        }
    </style>
</head>
<body>

<div class="app-shell">
    <nav class="top-nav">
        <?php if ($has_form): ?>
            <div class="brand">
        <?php else: ?>
            <button type="button" class="brand brand-button" id="marketplaceBrandBtn">
        <?php endif; ?>
            <img src="Images/Branding/Logo-Dark_Green.png" alt="LocalHustle Logo" class="brand-mark">
            <div class="brand-text">Local<span>Hustle</span></div>
        <?php if ($has_form): ?>
            </div>
        <?php else: ?>
            </button>
        <?php endif; ?>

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
                    <div class="page-title"><?= htmlspecialchars($page_title) ?></div>
                    <div class="page-sub"><?= htmlspecialchars($page_sub) ?></div>
                </div>

                <?php if (!empty($errors)): ?>
                    <div class="status-message error">
                        <?php foreach ($errors as $error): ?>
                            <div><?= htmlspecialchars($error) ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($seller_status === 'approved'): ?>
                    <div class="content-wrap">
                        <div class="state-panel">
                            <div class="state-head">
                                <div class="state-icon apply">
                                    <i class="fa-solid fa-circle-check"></i>
                                </div>
                                <div>
                                    <div class="state-title">You’re Approved to Sell</div>
                                    <div class="state-sub">
                                        Your seller application has been approved. Your seller access is now active and you can start listing items on LocalHustle.
                                    </div>
                                </div>
                            </div>

                            <div class="meta-grid">
                                <div class="meta-row">
                                    <div class="meta-label">Application Status</div>
                                    <div class="meta-value">Approved</div>
                                </div>

                                <div class="meta-row">
                                    <div class="meta-label">Reviewed On</div>
                                    <div class="meta-value">
                                        <?= htmlspecialchars($review_display !== '' ? $review_display : 'Approval date not available.') ?>
                                    </div>
                                </div>

                                <div class="meta-row">
                                    <div class="meta-label">Attempt Number</div>
                                    <div class="meta-value">
                                        <?= htmlspecialchars($attempt_no !== '' ? $attempt_no : 'Attempt number not available.') ?>
                                    </div>
                                </div>

                                <div class="meta-row">
                                    <div class="meta-label">Admin Note</div>
                                    <div class="meta-value">
                                        <div class="admin-note-box">
                                            <?= htmlspecialchars($admin_notes !== '' ? $admin_notes : 'No admin note was provided.') ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="panel-actions">
                                <button type="button" class="primary-btn" onclick="window.location.href='seller_page.php'">
                                    <i class="fa-solid fa-store"></i>
                                    Open Seller Hub
                                </button>

                                <button type="button" class="secondary-btn" onclick="window.location.href='user_dashboard.php'">
                                    <i class="fa-solid fa-arrow-left"></i>
                                    Back to Dashboard
                                </button>
                            </div>
                        </div>
                    </div>

                <?php elseif ($seller_status === 'pending'): ?>
                    <div class="content-wrap">
                        <div class="state-panel">
                            <div class="state-head">
                                <div class="state-icon pending">
                                    <i class="fa-solid fa-hourglass-half"></i>
                                </div>
                                <div>
                                    <div class="state-title">Application Under Review</div>
                                    <div class="state-sub">
                                        Your seller application is currently being reviewed. You can return to the dashboard while waiting for an update.
                                    </div>
                                </div>
                            </div>

                            <div class="meta-grid">
                                <div class="meta-row">
                                    <div class="meta-label">Submitted On</div>
                                    <div class="meta-value">
                                        <?= htmlspecialchars($submitted_display !== '' ? $submitted_display : 'Submission date not available.') ?>
                                    </div>
                                </div>
                            </div>

                            <div class="panel-actions">
                                <button type="button" class="secondary-btn" onclick="window.location.href='user_dashboard.php'">
                                    <i class="fa-solid fa-arrow-left"></i>
                                    Back to Dashboard
                                </button>
                            </div>
                        </div>
                    </div>

                <?php elseif ($seller_status === 'rejected'): ?>
                    <div class="content-wrap">
                        <div class="state-panel">
                            <div class="state-head">
                                <div class="state-icon rejected">
                                    <i class="fa-solid fa-xmark"></i>
                                </div>
                                <div>
                                    <div class="state-title">Application Not Approved</div>
                                    <div class="state-sub">
                                        Your previous seller application was not approved. Please review the details below before submitting a new application.
                                    </div>
                                </div>
                            </div>

                            <div class="meta-grid">
                                <div class="meta-row">
                                    <div class="meta-label">Attempt Number</div>
                                    <div class="meta-value">
                                        <?= htmlspecialchars($attempt_no !== '' ? $attempt_no : 'Attempt number not available.') ?>
                                    </div>
                                </div>

                                <div class="meta-row">
                                    <div class="meta-label">Reviewed On</div>
                                    <div class="meta-value">
                                        <?= htmlspecialchars($review_display !== '' ? $review_display : 'Review date not available.') ?>
                                    </div>
                                </div>

                                <div class="meta-row">
                                    <div class="meta-label">Admin Note</div>
                                    <div class="meta-value">
                                        <div class="admin-note-box">
                                            <?= htmlspecialchars($admin_notes !== '' ? $admin_notes : 'No admin note was provided.') ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <?php if (!$allow_reapply): ?>
                            <div class="state-panel">
                                <div class="cooldown-box">
                                    <div class="cooldown-title">Re-Apply Not Available Yet</div>
                                    <div class="cooldown-text">
                                        Please wait until the cooldown period ends before submitting another seller application.
                                    </div>
                                    <div class="cooldown-date">
                                        <?= htmlspecialchars($reapply_display !== '' ? 'You may submit a new seller application after ' . $reapply_display . '.' : 'Your next re-apply time is not available yet.') ?>
                                    </div>
                                </div>

                                <div class="panel-actions">
                                    <button type="button" class="disabled-btn" disabled>
                                        <i class="fa-solid fa-repeat"></i>
                                        Re-Apply
                                    </button>

                                    <button type="button" class="secondary-btn" onclick="window.location.href='user_dashboard.php'">
                                        <i class="fa-solid fa-arrow-left"></i>
                                        Back to Dashboard
                                    </button>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="state-panel">
                                <div class="state-head">
                                    <div class="state-icon apply">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </div>
                                    <div>
                                        <div class="state-title">Submit a New Application</div>
                                        <div class="state-sub">
                                            Review the previous feedback above, update your details as needed, and submit a new seller application when you are ready.
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="form-wrap">
                                <form method="POST" id="applySellerForm" enctype="multipart/form-data" novalidate>
                                    <div class="form-grid">
                                        <div class="form-row">
                                            <label class="form-label" for="contactNumberField">
                                                Contact Number <span class="req-star">*</span>
                                            </label>
                                            <div class="form-field">
                                                <input type="tel" name="contact_number" id="contactNumberField" class="input" value="<?= htmlspecialchars($form_contact_number) ?>" required>
                                                <div class="field-help">
                                                    Use a reachable contact number so the team can review your seller details properly.
                                                </div>
                                            </div>
                                        </div>

                                        <div class="form-row">
                                            <label class="form-label" for="provinceField">Location <span class="req-star">*</span></label>
                                            <div class="form-field">
                                                <div class="location-grid">
                                                    <select name="province" id="provinceField" class="select-input" required>
                                                        <option value="">Select Province</option>
                                                        <?php foreach (array_keys($region4a_locations) as $province_name): ?>
                                                            <option value="<?= htmlspecialchars($province_name) ?>" <?= $form_province === $province_name ? 'selected' : '' ?>>
                                                                <?= htmlspecialchars($province_name) ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>

                                                    <select name="city" id="cityField" class="select-input" required disabled>
                                                        <option value="">Select City</option>
                                                    </select>
                                                </div>

                                                <div class="field-help">
                                                    Select your province first, then choose the city where you operate or arrange transactions.
                                                </div>
                                            </div>
                                        </div>

                                        <div class="form-row">
                                            <label class="form-label" for="sellerBioField">
                                                Seller Bio <span class="req-star">*</span>
                                            </label>
                                            <div class="form-field">
                                                <textarea name="seller_bio" id="sellerBioField" class="textarea" required><?= htmlspecialchars($form_seller_bio) ?></textarea>
                                                <div class="field-help">
                                                    Briefly describe what you sell, how you handle buyers, and any details that strengthen your seller application.
                                                </div>
                                            </div>
                                        </div>

                                        <div class="form-row">
                                            <label class="form-label" for="validIdField">
                                                Valid ID <span class="req-star">*</span>
                                            </label>
                                            <div class="form-field">
                                                <div class="drop-zone" id="validIdZone">
                                                    <input type="file" name="valid_id" id="validIdField" required>
                                                    <div class="drop-icon"><i class="fa-solid fa-id-card"></i></div>
                                                    <div class="drop-label">Click or drag your ID here</div>
                                                    <div class="drop-hint">JPG, PNG, or PDF — government-issued ID only</div>
                                                </div>

                                                <div class="drop-filename" id="validIdFilename">
                                                    <i class="fa-solid fa-file-check"></i>
                                                    <span id="validIdFilenameTxt"></span>
                                                    <button type="button" class="drop-clear" id="validIdClear" title="Remove file">
                                                        <i class="fa-solid fa-xmark"></i>
                                                    </button>
                                                </div>

                                                <div class="field-help warning">
                                                    A fresh valid ID upload is required for every new seller application.
                                                </div>
                                            </div>
                                        </div>

                                        <div class="form-row">
                                            <label class="form-label form-label-stack" for="supportingDocField">
                                                <span>Supporting Document</span>
                                                <span class="optional-badge">Optional</span>
                                            </label>
                                            <div class="form-field">
                                                <div class="drop-zone" id="supportingDocZone">
                                                    <input type="file" name="supporting_doc" id="supportingDocField">
                                                    <div class="drop-icon"><i class="fa-solid fa-file-arrow-up"></i></div>
                                                    <div class="drop-label">Click or drag a document here</div>
                                                    <div class="drop-hint">Any file format accepted</div>
                                                </div>

                                                <div class="drop-filename" id="supportingDocFilename">
                                                    <i class="fa-solid fa-file-check"></i>
                                                    <span id="supportingDocFilenameTxt"></span>
                                                    <button type="button" class="drop-clear" id="supportingDocClear" title="Remove file">
                                                        <i class="fa-solid fa-xmark"></i>
                                                    </button>
                                                </div>

                                                <div class="field-help">Optional supporting document to strengthen your application.</div>

                                                <?php if ($supporting_doc_path !== ''): ?>
                                                    <div class="field-help emphasis">
                                                        A supporting document was uploaded previously. You may upload a new one if you want to replace it.
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-actions">
                                        <button type="button" class="secondary-btn" id="cancelBtn">Cancel</button>
                                        <button type="submit" class="primary-btn">
                                            <i class="fa-solid fa-paper-plane"></i>
                                            Submit Application
                                        </button>
                                    </div>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>

                <?php elseif ($seller_status === 'suspended'): ?>
                    <div class="content-wrap">
                        <div class="state-panel">
                            <div class="state-head">
                                <div class="state-icon suspended">
                                    <i class="fa-solid fa-ban"></i>
                                </div>
                                <div>
                                    <div class="state-title">Seller Access Restricted</div>
                                    <div class="state-sub">
                                        Your seller access is currently restricted. Please review the notice below before taking further action.
                                    </div>
                                </div>
                            </div>

                            <div class="meta-grid">
                                <div class="meta-row">
                                    <div class="meta-label">Restriction Note</div>
                                    <div class="meta-value">
                                        <div class="admin-note-box suspended-note">
                                            <?= htmlspecialchars($admin_notes !== '' ? $admin_notes : 'No restriction note was provided.') ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="panel-actions">
                                <button type="button" class="primary-btn" onclick="window.location.href='#'">
                                    <i class="fa-solid fa-envelope-open-text"></i>
                                    Request Review
                                </button>

                                <button type="button" class="secondary-btn" onclick="window.location.href='user_dashboard.php'">
                                    <i class="fa-solid fa-arrow-left"></i>
                                    Back to Dashboard
                                </button>
                            </div>
                        </div>
                    </div>

                <?php else: ?>
                    <div class="form-wrap">
                        <form method="POST" id="applySellerForm" enctype="multipart/form-data" novalidate>
                            <div class="form-grid">
                                <div class="form-row">
                                    <label class="form-label" for="contactNumberField">
                                        Contact Number <span class="req-star">*</span>
                                    </label>
                                    <div class="form-field">
                                        <input type="tel" name="contact_number" id="contactNumberField" class="input" value="<?= htmlspecialchars($form_contact_number) ?>" required>
                                        <div class="field-help">
                                            Use a reachable contact number so the team can review your seller details properly.
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <label class="form-label" for="provinceField">Location <span class="req-star">*</span></label>
                                    <div class="form-field">
                                        <div class="location-grid">
                                            <select name="province" id="provinceField" class="select-input" required>
                                                <option value="">Select Province</option>
                                                <?php foreach (array_keys($region4a_locations) as $province_name): ?>
                                                    <option value="<?= htmlspecialchars($province_name) ?>" <?= $form_province === $province_name ? 'selected' : '' ?>>
                                                        <?= htmlspecialchars($province_name) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>

                                            <select name="city" id="cityField" class="select-input" required disabled>
                                                <option value="">Select City</option>
                                            </select>
                                        </div>

                                        <div class="field-help">
                                            Select your province first, then choose the city where you operate or arrange transactions.
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <label class="form-label" for="sellerBioField">
                                        Seller Bio <span class="req-star">*</span>
                                    </label>
                                    <div class="form-field">
                                        <textarea name="seller_bio" id="sellerBioField" class="textarea" required><?= htmlspecialchars($form_seller_bio) ?></textarea>
                                        <div class="field-help">
                                            Briefly describe what you sell, how you handle buyers, and any details that strengthen your seller application.
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <label class="form-label" for="validIdField">
                                        Valid ID <span class="req-star">*</span>
                                    </label>
                                    <div class="form-field">
                                        <div class="drop-zone" id="validIdZone">
                                            <input type="file" name="valid_id" id="validIdField" required>
                                            <div class="drop-icon"><i class="fa-solid fa-id-card"></i></div>
                                            <div class="drop-label">Click or drag your ID here</div>
                                            <div class="drop-hint">JPG, PNG, or PDF — government-issued ID only</div>
                                        </div>

                                        <div class="drop-filename" id="validIdFilename">
                                            <i class="fa-solid fa-file-check"></i>
                                            <span id="validIdFilenameTxt"></span>
                                            <button type="button" class="drop-clear" id="validIdClear" title="Remove file">
                                                <i class="fa-solid fa-xmark"></i>
                                            </button>
                                        </div>

                                        <div class="field-help warning">
                                            Upload a clear and valid government-issued ID so your seller application can be verified properly.
                                        </div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <label class="form-label form-label-stack" for="supportingDocField">
                                        <span>Supporting Document</span>
                                        <span class="optional-badge">Optional</span>
                                    </label>
                                    <div class="form-field">
                                        <div class="drop-zone" id="supportingDocZone">
                                            <input type="file" name="supporting_doc" id="supportingDocField">
                                            <div class="drop-icon"><i class="fa-solid fa-file-arrow-up"></i></div>
                                            <div class="drop-label">Click or drag a document here</div>
                                            <div class="drop-hint">Any file format accepted</div>
                                        </div>

                                        <div class="drop-filename" id="supportingDocFilename">
                                            <i class="fa-solid fa-file-check"></i>
                                            <span id="supportingDocFilenameTxt"></span>
                                            <button type="button" class="drop-clear" id="supportingDocClear" title="Remove file">
                                                <i class="fa-solid fa-xmark"></i>
                                            </button>
                                        </div>

                                        <div class="field-help">Optional supporting document to strengthen your application.</div>
                                    </div>
                                </div>
                            </div>

                            <div class="form-actions">
                                <button type="button" class="secondary-btn" id="cancelBtn">Cancel</button>
                                <button type="submit" class="primary-btn">
                                    <i class="fa-solid fa-paper-plane"></i>
                                    Submit Application
                                </button>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>
</div>

<?php if ($has_form): ?>
    <div class="overlay" id="discardOverlay">
        <div class="modal-box">
            <div class="modal-title">Discard Changes?</div>
            <div class="modal-sub">
                You have unsaved changes. If you leave now, your seller application details will be lost.
            </div>

            <div class="modal-actions">
                <button type="button" class="secondary-btn" id="keepEditingBtn">Keep Editing</button>
                <button type="button" class="danger-btn" id="discardBtn">Discard Changes</button>
            </div>
        </div>
    </div>

    <script src="form_guard.js"></script>
    <script>
        const region4aLocations = <?= json_encode($region4a_locations, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        const savedProvince = <?= json_encode($form_province) ?>;
        const savedCity = <?= json_encode($form_city) ?>;

        function setupDropZone(zoneId, inputId, filenameId, filenameTxtId, clearBtnId) {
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
                    input.files = e.dataTransfer.files;
                    showFile(e.dataTransfer.files[0].name);
                }
            });
        }

        function setupLocationDropdowns() {
            const provinceField = document.getElementById('provinceField');
            const cityField = document.getElementById('cityField');

            if (!provinceField || !cityField) {
                return;
            }

            function fillCities(provinceName, selectedCity = '') {
                cityField.innerHTML = '<option value="">Select City</option>';

                if (!provinceName || !region4aLocations[provinceName]) {
                    cityField.disabled = true;
                    return;
                }

                const cities = region4aLocations[provinceName];

                cities.forEach(function (cityName) {
                    const option = document.createElement('option');
                    option.value = cityName;
                    option.textContent = cityName;

                    if (cityName === selectedCity) {
                        option.selected = true;
                    }

                    cityField.appendChild(option);
                });

                cityField.disabled = false;
            }

            if (provinceField.value !== '') {
                fillCities(provinceField.value, savedCity);
            } else {
                cityField.disabled = true;
            }

            provinceField.addEventListener('change', function () {
                fillCities(provinceField.value, '');
            });
        }

        setupDropZone('validIdZone', 'validIdField', 'validIdFilename', 'validIdFilenameTxt', 'validIdClear');
        setupDropZone('supportingDocZone', 'supportingDocField', 'supportingDocFilename', 'supportingDocFilenameTxt', 'supportingDocClear');
        setupLocationDropdowns();

        const applySellerForm = document.getElementById('applySellerForm');

        if (applySellerForm) {
            const initialContactNumber = document.getElementById('contactNumberField') ? document.getElementById('contactNumberField').value : '';
            const initialProvince = document.getElementById('provinceField') ? document.getElementById('provinceField').value : '';
            const initialCity = document.getElementById('cityField') ? document.getElementById('cityField').value : '';
            const initialSellerBio = document.getElementById('sellerBioField') ? document.getElementById('sellerBioField').value : '';

            function applySellerIsDirty() {
                const contactNumberField = document.getElementById('contactNumberField');
                const provinceField = document.getElementById('provinceField');
                const cityField = document.getElementById('cityField');
                const sellerBioField = document.getElementById('sellerBioField');
                const validIdField = document.getElementById('validIdField');
                const supportingDocField = document.getElementById('supportingDocField');

                if (!contactNumberField || !provinceField || !cityField || !sellerBioField || !validIdField || !supportingDocField) {
                    return false;
                }

                const contactChanged = contactNumberField.value !== initialContactNumber;
                const provinceChanged = provinceField.value !== initialProvince;
                const cityChanged = cityField.value !== initialCity;
                const bioChanged = sellerBioField.value !== initialSellerBio;
                const validIdChanged = validIdField.files.length > 0;
                const supportingDocChanged = supportingDocField.files.length > 0;

                return contactChanged || provinceChanged || cityChanged || bioChanged || validIdChanged || supportingDocChanged;
            }

            setupFormGuard({
                formId: 'applySellerForm',
                cancelBtnId: 'cancelBtn',
                backBtnId: 'backBtn',
                discardOverlayId: 'discardOverlay',
                keepEditingBtnId: 'keepEditingBtn',
                discardBtnId: 'discardBtn',
                redirectUrl: 'user_dashboard.php',
                isDirty: applySellerIsDirty
            });
        }
    </script>
<?php else: ?>
    <div class="overlay" id="marketplaceOverlay">
        <div class="modal-box">
            <div class="modal-title">Go to Marketplace?</div>
            <div class="modal-sub">
                You are about to leave this seller status page and return to the marketplace.
            </div>

            <div class="modal-actions">
                <button type="button" class="secondary-btn" id="stayHereBtn">Stay Here</button>
                <button type="button" class="primary-btn" id="goMarketplaceBtn">Go to Marketplace</button>
            </div>
        </div>
    </div>

    <script>
        const backBtn = document.getElementById('backBtn');
        const marketplaceBrandBtn = document.getElementById('marketplaceBrandBtn');
        const marketplaceOverlay = document.getElementById('marketplaceOverlay');
        const stayHereBtn = document.getElementById('stayHereBtn');
        const goMarketplaceBtn = document.getElementById('goMarketplaceBtn');

        if (backBtn) {
            backBtn.addEventListener('click', function () {
                window.location.href = 'user_dashboard.php';
            });
        }

        if (marketplaceBrandBtn && marketplaceOverlay) {
            marketplaceBrandBtn.addEventListener('click', function () {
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

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && marketplaceOverlay) {
                marketplaceOverlay.classList.remove('show');
            }
        });
    </script>
<?php endif; ?>

</body>
</html>