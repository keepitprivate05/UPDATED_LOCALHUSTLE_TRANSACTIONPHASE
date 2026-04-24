<?php
session_start();

if (empty($_SESSION['user_id'])) {
    header("Location: login.html");
    exit();
}

$serverName = "Tys-PC\\SQLEXPRESS";

$authConnectionOptions = [
    "Database" => "LocalHustle_Auth",
    "Uid" => "",
    "PWD" => ""
];

$profileConnectionOptions = [
    "Database" => "LocalHustle_UserProfile",
    "Uid" => "",
    "PWD" => ""
];

$notifConnectionOptions = [
    "Database" => "LocalHustle_Notifications",
    "Uid" => "",
    "PWD" => ""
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

/* =========================
   AUTH / ADMIN INFO
========================= */
$adminQuery = sqlsrv_query(
    $authConn,
    "SELECT ACCOUNT_NO, FIRST_NAME, LAST_NAME, USERNAME, ROLE, PROFILE_IMAGE
     FROM ACCOUNTS
     WHERE ACCOUNT_NO = ?",
    [$_SESSION['user_id']]
);

if ($adminQuery === false) {
    die(print_r(sqlsrv_errors(), true));
}

$admin = sqlsrv_fetch_array($adminQuery, SQLSRV_FETCH_ASSOC);

if ($admin === null) {
    session_destroy();
    header("Location: login.html?error=invalid");
    exit();
}

$role_raw = strtolower(trim($admin['ROLE'] ?? ''));
if (!in_array($role_raw, ['admin', 'superadmin'])) {
    sqlsrv_close($authConn);
    sqlsrv_close($profileConn);
    sqlsrv_close($notifConn);
    header("Location: index.php");
    exit();
}

$first_name = trim($admin['FIRST_NAME'] ?? '');
$last_name = trim($admin['LAST_NAME'] ?? '');
$admin_username = trim($admin['USERNAME'] ?? 'Admin');

$display_name = trim($first_name . ' ' . $last_name);
if ($display_name === '') {
    $display_name = $admin_username;
}

$role_label = $role_raw === 'superadmin' ? 'Superadmin' : 'Admin';

$profile_image = trim($admin['PROFILE_IMAGE'] ?? '');
$has_profile_image = false;
$profile_image_src = '';

if ($profile_image !== '') {
    $full_path = __DIR__ . '/' . $profile_image;
    if (file_exists($full_path)) {
        $has_profile_image = true;
        $profile_image_src = htmlspecialchars($profile_image);
    }
}

$avatar_text = strtoupper(substr($first_name, 0, 1) . substr($last_name, 0, 1));
if ($avatar_text === '') {
    $avatar_text = strtoupper(substr($admin_username, 0, 2));
}
if ($avatar_text === '') {
    $avatar_text = 'AD';
}

/* =========================
   APPLICATION LOAD
========================= */
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id <= 0) {
    sqlsrv_close($authConn);
    sqlsrv_close($profileConn);
    sqlsrv_close($notifConn);
    header("Location: admin_seller_application.php?error=invalid_application");
    exit();
}

$sql = "SELECT sa.*, a.USERNAME
        FROM SELLER_APPLICATIONS sa
        INNER JOIN LocalHustle_Auth.dbo.ACCOUNTS a ON sa.ACCOUNT_NO = a.ACCOUNT_NO
        WHERE sa.APPLICATION_ID = ?";

$stmt = sqlsrv_query($profileConn, $sql, [$id]);

if ($stmt === false) {
    die(print_r(sqlsrv_errors(), true));
}

$app = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

if (!$app) {
    sqlsrv_close($authConn);
    sqlsrv_close($profileConn);
    sqlsrv_close($notifConn);
    header("Location: admin_seller_application.php?error=notfound");
    exit();
}

/* =========================
   POST ACTIONS
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim($_POST['action'] ?? '');
    $notes = trim($_POST['admin_notes'] ?? '');
    $account_no = (int) ($app['ACCOUNT_NO'] ?? 0);
    $target_username = trim($app['USERNAME'] ?? '');
    $attempt_no = (int) ($app['ATTEMPT_NO'] ?? 0);

    if (!in_array($action, ['approve', 'reject'])) {
        sqlsrv_close($authConn);
        sqlsrv_close($profileConn);
        sqlsrv_close($notifConn);
        header("Location: review_application.php?id=" . urlencode((string) $id) . "&error=invalid_action");
        exit();
    }

    if ($action === 'approve') {
        $q1 = sqlsrv_query(
            $profileConn,
            "UPDATE SELLER_APPLICATIONS
            SET APPLICATION_STATUS = 'approved',
                ADMIN_NOTES = ?,
                REVIEWED_AT = SYSDATETIME(),
                REVIEWED_BY = ?
            WHERE APPLICATION_ID = ?",
            [$notes, $admin['ACCOUNT_NO'], $id]
        );

        if ($q1 === false) {
            die(print_r(sqlsrv_errors(), true));
        }

        $q2 = sqlsrv_query(
            $authConn,
            "UPDATE ACCOUNTS
            SET SELLER_STATUS = 'approved',
                UPDATED_AT = SYSDATETIME()
            WHERE ACCOUNT_NO = ?",
            [$account_no]
        );

        if ($q2 === false) {
            die(print_r(sqlsrv_errors(), true));
        }

        // admin activity event
        $adminMessage = "You approved @" . $target_username . "'s seller application";

        $adminNotif = sqlsrv_query(
            $notifConn,
            "INSERT INTO NOTIFICATIONS
            (TYPE, MESSAGE, TARGET_ROLE, REFERENCE_ID, REFERENCE_TYPE)
            VALUES (?, ?, ?, ?, ?)",
            [
                'application_approved',
                $adminMessage,
                'admin',
                $id,
                'seller_application'
            ]
        );

        // user notification
        $userMessage = "Your seller application has been approved. You can now start selling on LocalHustle.";

        $userNotif = sqlsrv_query(
            $notifConn,
            "INSERT INTO NOTIFICATIONS
            (TYPE, MESSAGE, TARGET_ROLE, TARGET_USER_ID, REFERENCE_ID, REFERENCE_TYPE)
            VALUES (?, ?, ?, ?, ?, ?)",
            [
                'seller_approved',
                $userMessage,
                'user',
                $account_no,
                $id,
                'seller_application'
            ]
        );

        if ($adminNotif === false) {
            die(print_r(sqlsrv_errors(), true));
        }

        if ($userNotif === false) {
            die(print_r(sqlsrv_errors(), true));
        }

        sqlsrv_close($authConn);
        sqlsrv_close($profileConn);
        sqlsrv_close($notifConn);
        header("Location: admin_seller_application.php?review=approved");
        exit();
    }

    if ($action === 'reject') {
        $q1 = sqlsrv_query(
            $profileConn,
            "UPDATE SELLER_APPLICATIONS
            SET APPLICATION_STATUS = 'rejected',
                ADMIN_NOTES = ?,
                REVIEWED_AT = SYSDATETIME(),
                REVIEWED_BY = ?,
                REAPPLY_AVAILABLE_AT = DATEADD(DAY, 7, SYSDATETIME())
            WHERE APPLICATION_ID = ?",
            [$notes, $admin['ACCOUNT_NO'], $id]
        );

        if ($q1 === false) {
            die(print_r(sqlsrv_errors(), true));
        }

        $q2 = sqlsrv_query(
            $authConn,
            "UPDATE ACCOUNTS
            SET SELLER_STATUS = 'rejected',
                UPDATED_AT = SYSDATETIME()
            WHERE ACCOUNT_NO = ?",
            [$account_no]
        );

        if ($q2 === false) {
            die(print_r(sqlsrv_errors(), true));
        }

        // admin activity event
        $adminMessage = "You rejected @" . $target_username . "'s seller application";

        $adminNotif = sqlsrv_query(
            $notifConn,
            "INSERT INTO NOTIFICATIONS
            (TYPE, MESSAGE, TARGET_ROLE, REFERENCE_ID, REFERENCE_TYPE)
            VALUES (?, ?, ?, ?, ?)",
            [
                'application_rejected',
                $adminMessage,
                'admin',
                $id,
                'seller_application'
            ]
        );

        // user notification
        $userMessage = "Your seller application was not approved. Review your seller status for feedback and re-apply when available.";

        $userNotif = sqlsrv_query(
            $notifConn,
            "INSERT INTO NOTIFICATIONS
            (TYPE, MESSAGE, TARGET_ROLE, TARGET_USER_ID, REFERENCE_ID, REFERENCE_TYPE)
            VALUES (?, ?, ?, ?, ?, ?)",
            [
                'seller_rejected',
                $userMessage,
                'user',
                $account_no,
                $id,
                'seller_application'
            ]
        );

        if ($adminNotif === false) {
            die(print_r(sqlsrv_errors(), true));
        }

        if ($userNotif === false) {
            die(print_r(sqlsrv_errors(), true));
        }

        sqlsrv_close($authConn);
        sqlsrv_close($profileConn);
        sqlsrv_close($notifConn);
        header("Location: admin_seller_application.php?review=rejected");
        exit();
    }
}

/* =========================
   EXTRA DATA
========================= */
$totalAttemptsStmt = sqlsrv_query(
    $profileConn,
    "SELECT COUNT(*) AS total_attempts
     FROM SELLER_APPLICATIONS
     WHERE ACCOUNT_NO = ?",
    [$app['ACCOUNT_NO']]
);

if ($totalAttemptsStmt === false) {
    die(print_r(sqlsrv_errors(), true));
}

$totalAttemptsRow = sqlsrv_fetch_array($totalAttemptsStmt, SQLSRV_FETCH_ASSOC);
$total_attempts = (int) ($totalAttemptsRow['total_attempts'] ?? 0);

/* =========================
   HELPERS / PREP
========================= */
function fmtDate($value): string
{
    if ($value instanceof DateTime) {
        return $value->format('F j, Y g:i A');
    }
    return '—';
}

$username = trim($app['USERNAME'] ?? '');
$contact = trim($app['CONTACT_NUMBER'] ?? '');
$province = trim($app['PROVINCE'] ?? '');
$city = trim($app['CITY'] ?? '');
$bio = trim($app['SELLER_BIO'] ?? '');
$valid_id_path = trim($app['VALID_ID_PATH'] ?? '');
$supporting_doc_path = trim($app['SUPPORTING_DOC_PATH'] ?? '');
$attempt_no = (int) ($app['ATTEMPT_NO'] ?? 0);
$submitted_at = fmtDate($app['SUBMITTED_AT'] ?? null);
$application_no = (int) ($app['APPLICATION_ID'] ?? 0);
$account_no = (int) ($app['ACCOUNT_NO'] ?? 0);
$existing_notes = trim($app['ADMIN_NOTES'] ?? '');
$application_status = strtolower(trim($app['APPLICATION_STATUS'] ?? 'pending'));

$location_text = trim($province . ', ' . $city, ', ');
if ($location_text === '') {
    $location_text = 'Not provided';
}

sqlsrv_close($authConn);
sqlsrv_close($profileConn);
sqlsrv_close($notifConn);

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Review Application — LocalHustle</title>

<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=DM+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">

<style>
:root {
  --green-deep: #0d3320;
  --green-dark: #14532d;
  --green-mid: #1a6b38;
  --green-accent: #22c55e;
  --green-soft: #edf4ef;
  --cream: #f6f3ee;
  --cream-soft: #fbf8f3;
  --sidebar-line: rgba(23, 32, 24, 0.08);
  --text-main: #172018;
  --text-soft: #667061;
  --text-faint: #8b9488;
  --gold: #d4a847;
  --gold-soft: #f8efda;
  --red: #c24f4f;
  --red-soft: #fbeaea;
  --shadow-soft: 0 18px 50px rgba(15, 31, 20, 0.08);
  --shadow-card: 0 12px 28px rgba(15, 31, 20, 0.06);
  --sidebar-w: 248px;
  --topbar-h: 80px;
}

* {
  margin: 0;
  padding: 0;
  box-sizing: border-box;
}

html,
body {
  height: 100%;
}

body {
  font-family: 'DM Sans', sans-serif;
  color: var(--text-main);
  background:
    radial-gradient(circle at top left, rgba(34, 197, 94, 0.08), transparent 28%),
    linear-gradient(180deg, #f6f3ee 0%, #eef5f1 100%);
  overflow: hidden;
}

a {
  text-decoration: none;
  color: inherit;
}

button,
textarea {
  font: inherit;
}

.layout {
  display: grid;
  grid-template-columns: var(--sidebar-w) 1fr;
  grid-template-rows: var(--topbar-h) 1fr;
  height: 100vh;
}

/* Sidebar */
.sidebar {
  grid-column: 1;
  grid-row: 1 / -1;
  background: linear-gradient(180deg, rgba(243,240,234,0.96) 0%, rgba(240,236,229,0.94) 100%);
  border-right: 1px solid var(--sidebar-line);
  display: flex;
  flex-direction: column;
  padding: 20px 14px 24px;
  overflow-y: auto;
}

.sidebar-top {
  padding: 4px 8px 18px;
  border-bottom: 1px solid var(--sidebar-line);
  margin-bottom: 6px;
}

.sidebar-brand {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  color: var(--green-deep);
}

.sidebar-brand-logo {
  width: 40px;
  height: 40px;
  object-fit: contain;
  display: block;
}

.sidebar-brand-text {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 26px;
  letter-spacing: 2px;
  line-height: 1;
  color: var(--green-deep);
}

.sidebar-brand-text span {
  color: var(--green-accent);
}

.sidebar-nav {
  display: flex;
  flex-direction: column;
  gap: 22px;
  margin-top: 14px;
  flex: 1;
}

.sidebar-group-wrap {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.sidebar-section-title {
  padding: 0 10px 6px;
  font-size: 10px;
  font-weight: 800;
  color: var(--text-faint);
  letter-spacing: 1.8px;
  text-transform: uppercase;
}

.sidebar-group {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.sidebar-link {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 9px 12px;
  border-radius: 14px;
  color: var(--text-soft);
  transition: background 0.18s ease, color 0.18s ease, transform 0.18s ease;
}

.sidebar-link:hover {
  background: rgba(20,83,45,0.06);
  color: var(--green-deep);
  transform: translateX(2px);
}

.sidebar-link.active {
  background: rgba(34,197,94,0.10);
  color: var(--green-deep);
  box-shadow: inset 0 0 0 1px rgba(34,197,94,0.10);
}

.sidebar-link-icon {
  width: 17px;
  text-align: center;
  font-size: 13px;
  flex-shrink: 0;
  opacity: 0.85;
}

.sidebar-link.active .sidebar-link-icon {
  opacity: 1;
}

.sidebar-link-text {
  font-size: 13px;
  font-weight: 600;
  line-height: 1;
}

/* Topbar */
.topbar {
  grid-column: 2;
  grid-row: 1;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 18px;
  padding: 0 28px;
  background: rgba(255,255,255,0.64);
  backdrop-filter: blur(12px);
  border-bottom: 1px solid rgba(23,32,24,0.06);
  position: sticky;
  top: 0;
  z-index: 30;
  height: var(--topbar-h);
}

.topbar-left {
  min-width: 0;
}

.topbar-title {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 32px;
  letter-spacing: 1.5px;
  line-height: 1;
}

.topbar-breadcrumb {
  margin-top: 5px;
  font-size: 13px;
  color: var(--text-soft);
}

.topbar-breadcrumb span {
  color: var(--green-mid);
  font-weight: 700;
}

.topbar-right {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-shrink: 0;
}

.admin-menu-wrap {
  position: relative;
}

.admin-menu-btn {
  display: flex;
  align-items: center;
  gap: 11px;
  border: 1px solid rgba(23,32,24,0.08);
  background: rgba(255,255,255,0.86);
  border-radius: 999px;
  padding: 7px 16px 7px 7px;
  cursor: pointer;
  transition: background 0.18s ease, transform 0.18s ease, border-color 0.18s ease;
}

.admin-menu-btn:hover {
  background: #fff;
  border-color: rgba(34,197,94,0.18);
  transform: translateY(-1px);
}

.admin-avatar,
.admin-avatar-image {
  width: 42px;
  height: 42px;
  border-radius: 50%;
  flex-shrink: 0;
}

.admin-avatar {
  background: linear-gradient(135deg, var(--green-mid), var(--green-accent));
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 12px;
  font-weight: 800;
}

.admin-avatar-image {
  object-fit: cover;
  display: block;
  border: 1px solid rgba(23,32,24,0.08);
}

.admin-menu-info {
  display: flex;
  flex-direction: column;
  gap: 1px;
}

.admin-menu-name {
  font-size: 13px;
  font-weight: 700;
  color: var(--text-main);
  line-height: 1;
}

.admin-menu-role {
  font-size: 11px;
  color: var(--text-faint);
  line-height: 1;
}

.admin-menu-caret {
  font-size: 11px;
  color: var(--text-faint);
  margin-left: 2px;
}

.admin-dropdown {
  position: absolute;
  top: calc(100% + 10px);
  right: 0;
  width: 280px;
  border-radius: 22px;
  background: rgba(255,255,255,0.98);
  border: 1px solid rgba(23,32,24,0.08);
  box-shadow: var(--shadow-soft);
  padding: 12px;
  display: none;
  z-index: 80;
}

.admin-dropdown.show {
  display: block;
}

.admin-dropdown-head {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 12px;
  border-radius: 18px;
  background: rgba(34,197,94,0.08);
  margin-bottom: 10px;
}

.admin-dropdown-title {
  font-size: 14px;
  font-weight: 800;
  color: var(--text-main);
}

.admin-dropdown-sub {
  margin-top: 2px;
  font-size: 12px;
  color: var(--text-soft);
}

.admin-dropdown-link {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 12px 10px;
  border-radius: 16px;
  color: var(--text-main);
  transition: background 0.18s ease, transform 0.18s ease;
}

.admin-dropdown-link:hover {
  background: var(--cream-soft);
  transform: translateX(2px);
}

.admin-dropdown-link i {
  width: 16px;
  margin-top: 2px;
  color: var(--green-mid);
  text-align: center;
}

.admin-dropdown-link strong {
  display: block;
  font-size: 13px;
}

.admin-dropdown-link span {
  display: block;
  font-size: 12px;
  color: var(--text-soft);
  margin-top: 2px;
  line-height: 1.5;
}

.admin-dropdown-link.logout-link i {
  color: var(--red);
}

.admin-dropdown-link.logout-link:hover {
  background: rgba(194,79,79,0.10);
}

.admin-dropdown-link.logout-link:hover strong,
.admin-dropdown-link.logout-link:hover span,
.admin-dropdown-link.logout-link:hover i {
  color: var(--red);
}

/* Main */
.main {
  grid-column: 2;
  grid-row: 2;
  overflow-y: auto;
  padding: 24px 28px 28px;
}

.review-shell {
  max-width: 1320px;
  display: grid;
  gap: 18px;
}

.review-hero {
  background:
    radial-gradient(circle at top right, rgba(34,197,94,0.08), transparent 35%),
    radial-gradient(circle at bottom left, rgba(23,32,24,0.04), transparent 30%),
    linear-gradient(135deg, #eef3ef 0%, #e2ebe4 100%);
  border: 1px solid rgba(23,32,24,0.06);
  border-radius: 28px;
  padding: 22px 24px;
  box-shadow:
    inset 0 1px 0 rgba(255,255,255,0.6),
    var(--shadow-card);
}

.review-hero-top {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 18px;
  align-items: start;
}

.review-hero-main {
  min-width: 0;
}

.review-hero-actions {
  display: flex;
  justify-content: flex-end;
  align-items: flex-start;
}

.hero-back-link {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 13px;
  font-weight: 700;
  color: var(--green-deep);
  padding: 10px 14px;
  border-radius: 999px;
  border: 1px solid rgba(23,32,24,0.08);
  background: rgba(255,255,255,0.7);
  transition: background 0.2s ease, transform 0.2s ease, border-color 0.2s ease;
  white-space: nowrap;
}

.hero-back-link:hover {
  background: #fff;
  border-color: rgba(34,197,94,0.18);
  transform: translateY(-1px);
}

.review-eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 9px;
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 1.8px;
  text-transform: uppercase;
  color: var(--green-mid);
  margin-bottom: 10px;
}

.review-title {
  font-family: 'Bebas Neue', sans-serif;
  font-size: clamp(30px, 4vw, 42px);
  letter-spacing: 1px;
  line-height: 0.96;
  color: var(--text-main);
}

.review-username {
  margin-top: 6px;
  font-size: 18px;
  font-weight: 800;
  color: var(--green-deep);
}

.review-sub {
  margin-top: 10px;
  font-size: 14px;
  line-height: 1.7;
  color: var(--text-soft);
  max-width: 720px;
}

.review-status {
  margin-top: 14px;
}

.status-pill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 8px 12px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 0.5px;
  text-transform: uppercase;
}

.status-pill.pending {
  background: rgba(212,168,71,0.14);
  color: #8a6a00;
  border: 1px solid rgba(212,168,71,0.18);
}

.review-grid {
  display: grid;
  grid-template-columns: 1.38fr 0.82fr;
  gap: 18px;
  align-items: start;
}

.panel {
  background: rgba(255,255,255,0.9);
  border: 1px solid rgba(23,32,24,0.05);
  border-radius: 26px;
  padding: 22px;
  box-shadow: var(--shadow-card);
}

.main-info-panel {
  display: grid;
  gap: 20px;
}

.panel-title {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 28px;
  letter-spacing: 1px;
  line-height: 1;
  color: var(--text-main);
}

.panel-sub {
  margin-top: 5px;
  font-size: 12.5px;
  color: var(--text-soft);
  line-height: 1.5;
}

.info-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
  margin-top: 16px;
}

.info-box {
  background: rgba(246,243,238,0.72);
  border: 1px solid rgba(235,227,213,0.95);
  border-radius: 18px;
  padding: 14px 16px;
}

.info-label {
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 1px;
  color: var(--text-faint);
  text-transform: uppercase;
}

.info-value {
  margin-top: 8px;
  font-size: 14px;
  font-weight: 700;
  line-height: 1.5;
  color: var(--text-main);
  word-break: break-word;
}

.inner-section {
  padding-top: 2px;
}

.inner-section + .inner-section {
  border-top: 1px solid rgba(23,32,24,0.06);
  padding-top: 20px;
}

.inner-title {
  font-size: 12px;
  font-weight: 800;
  letter-spacing: 1px;
  color: var(--text-faint);
  text-transform: uppercase;
  margin-bottom: 10px;
}

.bio-box {
  font-size: 14px;
  line-height: 1.8;
  color: var(--text-main);
  min-height: 100px;
  white-space: pre-wrap;
  word-break: break-word;
}

.doc-row {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.doc-btn,
.doc-link {
  border: 1px solid rgba(23,32,24,0.07);
  background: rgba(255,255,255,0.96);
  color: var(--green-deep);
  border-radius: 999px;
  padding: 11px 14px;
  font-size: 13px;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  cursor: pointer;
  transition: transform 0.18s ease, border-color 0.18s ease, background 0.18s ease;
}

.doc-btn:hover,
.doc-link:hover {
  transform: translateY(-1px);
  border-color: rgba(34,197,94,0.18);
  background: #fff;
}

.doc-empty {
  font-size: 13px;
  color: var(--text-soft);
  line-height: 1.7;
}

.decision-panel {
  position: sticky;
  top: 24px;
  display: grid;
  gap: 14px;
}

.field-label {
  font-size: 12px;
  font-weight: 800;
  letter-spacing: 1px;
  color: var(--text-faint);
  text-transform: uppercase;
  margin-bottom: 10px;
}

.textarea {
  width: 100%;
  min-height: 220px;
  border: 1px solid rgba(23,32,24,0.10);
  background: rgba(255,255,255,0.94);
  border-radius: 18px;
  padding: 16px;
  outline: none;
  resize: vertical;
  font-size: 14px;
  color: var(--text-main);
  line-height: 1.7;
  transition: border-color 0.18s ease, box-shadow 0.18s ease;
  font-family: 'DM Sans', sans-serif;
}

.textarea:focus {
  border-color: rgba(34,197,94,0.30);
  box-shadow: 0 0 0 4px rgba(34,197,94,0.08);
}

.decision-help {
  font-size: 12px;
  color: var(--text-soft);
  line-height: 1.6;
  margin-top: 10px;
}

.actions {
  display: grid;
  gap: 10px;
  margin-top: 14px;
}

.btn {
  border: none;
  border-radius: 999px;
  padding: 15px 20px;
  font-size: 14px;
  font-weight: 800;
  cursor: pointer;
  transition: transform 0.18s ease, opacity 0.18s ease, box-shadow 0.18s ease, background 0.18s ease;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}

.btn:hover {
  transform: translateY(-1px);
}

.btn-approve {
  background: #0f5b0f;
  color: #fff;
  box-shadow: 0 10px 22px rgba(15,91,15,0.18);
}

.btn-approve:hover {
  background: #146914;
}

.btn-reject {
  background: var(--red);
  color: #fff;
  box-shadow: 0 10px 22px rgba(207,79,79,0.18);
}

.btn-reject:hover {
  background: #b84040;
}

/* Modal */
.modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(13, 51, 32, 0.42);
  backdrop-filter: blur(4px);
  display: none;
  align-items: center;
  justify-content: center;
  z-index: 300;
  padding: 20px;
}

.modal-overlay.show {
  display: flex;
}

.modal-box {
  width: min(1000px, 100%);
  max-height: 90vh;
  background: #fff;
  border-radius: 28px;
  box-shadow: 0 24px 70px rgba(0,0,0,0.20);
  overflow: hidden;
  display: grid;
  grid-template-rows: auto 1fr;
}

.modal-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 14px;
  padding: 18px 22px;
  border-bottom: 1px solid rgba(23,32,24,0.06);
  background: rgba(255,255,255,0.95);
}

.modal-title {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 30px;
  letter-spacing: 1px;
  color: var(--text-main);
}

.modal-close {
  width: 42px;
  height: 42px;
  border: none;
  border-radius: 50%;
  background: rgba(246,243,238,0.90);
  color: var(--text-main);
  cursor: pointer;
  font-size: 16px;
  transition: background 0.18s ease, transform 0.18s ease;
}

.modal-close:hover {
  background: rgba(235,227,213,0.95);
  transform: scale(1.04);
}

.modal-body {
  padding: 18px;
  overflow: auto;
  background: #f8f8f8;
  display: flex;
  align-items: center;
  justify-content: center;
}

.modal-image {
  max-width: 100%;
  max-height: calc(90vh - 110px);
  border-radius: 18px;
  display: block;
  background: #fff;
}

/* Confirm dialog */
.confirm-overlay {
  position: fixed;
  inset: 0;
  background: rgba(13, 51, 32, 0.42);
  backdrop-filter: blur(4px);
  display: none;
  align-items: center;
  justify-content: center;
  z-index: 350;
  padding: 20px;
}

.confirm-overlay.show {
  display: flex;
}

.confirm-box {
  width: min(420px, 100%);
  background: #fff;
  border-radius: 26px;
  box-shadow: 0 24px 70px rgba(0,0,0,0.20);
  padding: 26px;
}

.confirm-title {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 30px;
  letter-spacing: 1px;
  color: var(--text-main);
}

.confirm-sub {
  margin-top: 8px;
  font-size: 14px;
  line-height: 1.7;
  color: var(--text-soft);
}

.confirm-actions {
  margin-top: 20px;
  display: flex;
  gap: 10px;
}

.confirm-actions .btn {
  flex: 1;
}

.btn-secondary {
  background: rgba(245,240,232,0.75);
  color: var(--text-main);
}

.btn-secondary:hover {
  background: rgba(235,227,213,0.92);
}

@media (max-width: 760px) {
  .review-hero-top {
    grid-template-columns: 1fr;
  }

  .review-hero-actions {
    justify-content: flex-start;
  }
}

@media (max-width: 1100px) {
  .review-grid {
    grid-template-columns: 1fr;
  }

  .decision-panel {
    position: static;
  }
}

@media (max-width: 860px) {
  .layout {
    grid-template-columns: 1fr;
    grid-template-rows: auto auto 1fr;
    overflow: auto;
  }

  body {
    overflow: auto;
  }

  .sidebar {
    grid-column: 1;
    grid-row: 1;
    height: auto;
  }

  .topbar {
    grid-column: 1;
    grid-row: 2;
    position: static;
    padding: 0 18px;
  }

  .main {
    grid-column: 1;
    grid-row: 3;
    padding: 18px;
  }

  .info-grid {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 640px) {
  .topbar-title {
    font-size: 28px;
  }

  .review-title {
    font-size: 36px;
  }

  .confirm-actions {
    flex-direction: column;
  }
}
</style>
</head>
<body>

<div class="layout">

  <aside class="sidebar">
    <div class="sidebar-top">
      <a href="admin_dashboard.php" class="sidebar-brand">
        <img src="Images/Branding/Logo-Dark_Green.png" alt="LocalHustle Logo" class="sidebar-brand-logo">
        <div class="sidebar-brand-text">Local<span>Hustle</span></div>
      </a>
    </div>

    <nav class="sidebar-nav">
      <div class="sidebar-group-wrap">
        <div class="sidebar-section-title">Overview</div>
        <div class="sidebar-group">
          <a href="admin_dashboard.php" class="sidebar-link">
            <span class="sidebar-link-icon"><i class="fa-solid fa-display"></i></span>
            <span class="sidebar-link-text">Dashboard</span>
          </a>
        </div>
      </div>

      <div class="sidebar-group-wrap">
        <div class="sidebar-section-title">Management</div>
        <div class="sidebar-group">
          <a href="#" class="sidebar-link">
            <span class="sidebar-link-icon"><i class="fa-solid fa-tag"></i></span>
            <span class="sidebar-link-text">Listings</span>
          </a>
          <a href="#" class="sidebar-link">
            <span class="sidebar-link-icon"><i class="fa-solid fa-users"></i></span>
            <span class="sidebar-link-text">Users</span>
          </a>
          <a href="#" class="sidebar-link">
            <span class="sidebar-link-icon"><i class="fa-solid fa-receipt"></i></span>
            <span class="sidebar-link-text">Transactions</span>
          </a>
        </div>
      </div>

      <div class="sidebar-group-wrap">
        <div class="sidebar-section-title">Review</div>
        <div class="sidebar-group">
          <a href="admin_seller_application.php" class="sidebar-link active">
            <span class="sidebar-link-icon"><i class="fa-solid fa-id-badge"></i></span>
            <span class="sidebar-link-text">Seller Applications</span>
          </a>
          <a href="#" class="sidebar-link">
            <span class="sidebar-link-icon"><i class="fa-solid fa-flag"></i></span>
            <span class="sidebar-link-text">Flagged Items</span>
          </a>
          <a href="#" class="sidebar-link">
            <span class="sidebar-link-icon"><i class="fa-solid fa-file-lines"></i></span>
            <span class="sidebar-link-text">Reports</span>
          </a>
        </div>
      </div>
    </nav>
  </aside>

  <header class="topbar">
    <div class="topbar-left">
      <div class="topbar-title">Review Application</div>
      <div class="topbar-breadcrumb">Admin Dashboard / Seller Applications / <span>@<?= htmlspecialchars($username) ?></span></div>
    </div>

    <div class="topbar-right">
      <div class="admin-menu-wrap">
        <button class="admin-menu-btn" type="button" id="adminMenuBtn">
          <?php if ($has_profile_image): ?>
            <img src="<?= $profile_image_src ?>" alt="Admin Profile" class="admin-avatar-image">
          <?php else: ?>
            <div class="admin-avatar"><?= htmlspecialchars($avatar_text) ?></div>
          <?php endif; ?>
          <div class="admin-menu-info">
            <div class="admin-menu-name"><?= htmlspecialchars($display_name) ?></div>
            <div class="admin-menu-role"><?= htmlspecialchars($role_label) ?></div>
          </div>
          <div class="admin-menu-caret"><i class="fa-solid fa-chevron-down"></i></div>
        </button>

        <div class="admin-dropdown" id="adminDropdown">
          <div class="admin-dropdown-head">
            <?php if ($has_profile_image): ?>
              <img src="<?= $profile_image_src ?>" alt="Admin Profile" class="admin-avatar-image">
            <?php else: ?>
              <div class="admin-avatar"><?= htmlspecialchars($avatar_text) ?></div>
            <?php endif; ?>
            <div>
              <div class="admin-dropdown-title"><?= htmlspecialchars($display_name) ?></div>
              <div class="admin-dropdown-sub"><?= htmlspecialchars($role_label) ?> account access</div>
            </div>
          </div>

          <a href="profile.php" class="admin-dropdown-link">
            <i class="fa-regular fa-circle-user"></i>
            <div>
              <strong>Profile</strong>
              <span>View and manage your admin account</span>
            </div>
          </a>

          <a href="admin_seller_application.php" class="admin-dropdown-link">
            <i class="fa-solid fa-id-badge"></i>
            <div>
              <strong>Seller Applications</strong>
              <span>Return to the seller review queue</span>
            </div>
          </a>

          <a href="logout.php" class="admin-dropdown-link logout-link">
            <i class="fa-solid fa-right-from-bracket"></i>
            <div>
              <strong>Logout</strong>
              <span>Sign out of the admin control panel</span>
            </div>
          </a>
        </div>
      </div>
    </div>
  </header>

  <main class="main">
    <div class="review-shell">

      <section class="review-hero">
        <div class="review-hero-top">
            <div class="review-hero-main">
            <div class="review-eyebrow">
                <i class="fa-solid fa-user-gear"></i>
                <span>Admin Review</span>
            </div>

            <div class="review-title">Review Application</div>
            <div class="review-username">@<?= htmlspecialchars($username) ?></div>

            <div class="review-sub">
                Review the seller information, inspect uploaded files, and decide whether this application should move forward in the seller approval flow.
            </div>

            <div class="review-status">
                <span class="status-pill pending">
                <i class="fa-solid fa-hourglass-half"></i>
                <?= htmlspecialchars(ucfirst($application_status)) ?>
                </span>
            </div>
            </div>

            <div class="review-hero-actions">
            <a href="admin_seller_application.php" class="hero-back-link">
                <i class="fa-solid fa-list-check"></i>
                Back to Seller Applications
            </a>
            </div>
        </div>
      </section>

      <section class="review-grid">

        <div class="panel main-info-panel">
          <div>
            <div class="panel-title">Seller Information</div>
            <div class="panel-sub">Core account and application details for this submission.</div>

            <div class="info-grid">
              <div class="info-box">
                <div class="info-label">Username</div>
                <div class="info-value">@<?= htmlspecialchars($username) ?></div>
              </div>

              <div class="info-box">
                <div class="info-label">Contact</div>
                <div class="info-value"><?= htmlspecialchars($contact !== '' ? $contact : 'Not provided') ?></div>
              </div>

              <div class="info-box">
                <div class="info-label">Location</div>
                <div class="info-value"><?= htmlspecialchars($location_text) ?></div>
              </div>

              <div class="info-box">
                <div class="info-label">Account Number</div>
                <div class="info-value"><?= htmlspecialchars((string) $account_no) ?></div>
              </div>

              <div class="info-box">
                <div class="info-label">Application Number</div>
                <div class="info-value"><?= htmlspecialchars((string) $application_no) ?></div>
              </div>

              <div class="info-box">
                <div class="info-label">Attempt Number</div>
                <div class="info-value"><?= $attempt_no > 0 ? htmlspecialchars((string) $attempt_no) : '—' ?></div>
              </div>

              <div class="info-box">
                <div class="info-label">Submitted At</div>
                <div class="info-value"><?= htmlspecialchars($submitted_at) ?></div>
              </div>

              <div class="info-box">
                <div class="info-label">Total Attempts Made</div>
                <div class="info-value"><?= htmlspecialchars((string) $total_attempts) ?></div>
              </div>
            </div>
          </div>

          <div class="inner-section">
            <div class="inner-title">Seller Bio</div>
            <div class="bio-box"><?= htmlspecialchars($bio !== '' ? $bio : 'No seller bio provided.') ?></div>
          </div>

          <div class="inner-section">
            <div class="inner-title">Uploaded Documents</div>

            <?php if ($valid_id_path !== '' || $supporting_doc_path !== ''): ?>
              <div class="doc-row">
                <?php if ($valid_id_path !== ''): ?>
                  <button type="button" class="doc-btn" id="openValidIdBtn">
                    <i class="fa-solid fa-eye"></i>
                    View Valid ID
                  </button>
                <?php endif; ?>

                <?php if ($supporting_doc_path !== ''): ?>
                  <a href="<?= htmlspecialchars($supporting_doc_path) ?>" target="_blank" class="doc-link">
                    <i class="fa-solid fa-eye"></i>
                    View Supporting Document
                  </a>
                <?php endif; ?>
              </div>
            <?php else: ?>
              <div class="doc-empty">No uploaded documents for this application.</div>
            <?php endif; ?>
          </div>
        </div>

        <div class="decision-panel">
          <div class="panel">
            <div class="panel-title">Decision Panel</div>
            <div class="panel-sub">Leave an internal note, then approve or reject this application.</div>

            <form method="POST" id="reviewForm" style="margin-top:16px;">
              <input type="hidden" name="action" id="reviewActionField" value="">

              <div class="field-label">Admin Notes</div>
              <textarea name="admin_notes" id="adminNotesField" class="textarea" placeholder="Add a short note for approval, rejection, or follow-up."><?= htmlspecialchars($existing_notes) ?></textarea>

              <div class="decision-help">
                Your note will be stored with the application review result for admin reference.
              </div>

              <div class="actions">
                <button type="button" class="btn btn-approve" id="openApproveConfirm">
                  <i class="fa-solid fa-circle-check"></i>
                  Approve Application
                </button>

                <button type="button" class="btn btn-reject" id="openRejectConfirm">
                  <i class="fa-solid fa-file-xmark"></i>
                  Reject Application
                </button>
              </div>
            </form>
          </div>
        </div>

      </section>

    </div>
  </main>
</div>

<!-- Valid ID Preview Modal -->
<div class="modal-overlay" id="validIdModal">
  <div class="modal-box">
    <div class="modal-head">
      <div class="modal-title">Valid ID Preview</div>
      <button type="button" class="modal-close" id="closeValidIdModal">
        <i class="fa-solid fa-xmark"></i>
      </button>
    </div>

    <div class="modal-body">
      <?php if ($valid_id_path !== ''): ?>
        <img src="<?= htmlspecialchars($valid_id_path) ?>" alt="Valid ID Preview" class="modal-image">
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Approve Confirm -->
<div class="confirm-overlay" id="approveConfirmModal">
  <div class="confirm-box">
    <div class="confirm-title">Approve Application?</div>
    <div class="confirm-sub">
      This will mark the seller application as approved and update the user’s seller status to approved.
    </div>

    <div class="confirm-actions">
      <button type="button" class="btn btn-secondary" id="closeApproveConfirm">Cancel</button>
      <button type="button" class="btn btn-approve" id="confirmApproveBtn">Approve</button>
    </div>
  </div>
</div>

<!-- Reject Confirm -->
<div class="confirm-overlay" id="rejectConfirmModal">
  <div class="confirm-box">
    <div class="confirm-title">Reject Application?</div>
    <div class="confirm-sub">
      This will reject the application, update the user’s seller status to rejected, and set a reapply cooldown.
    </div>

    <div class="confirm-actions">
      <button type="button" class="btn btn-secondary" id="closeRejectConfirm">Cancel</button>
      <button type="button" class="btn btn-reject" id="confirmRejectBtn">Reject</button>
    </div>
  </div>
</div>

<script>
const adminMenuBtn = document.getElementById('adminMenuBtn');
const adminDropdown = document.getElementById('adminDropdown');

document.addEventListener('click', function () {
  if (adminDropdown) {
    adminDropdown.classList.remove('show');
  }
});

if (adminMenuBtn && adminDropdown) {
  adminMenuBtn.addEventListener('click', function (e) {
    e.stopPropagation();
    adminDropdown.classList.toggle('show');
  });

  adminDropdown.addEventListener('click', function (e) {
    e.stopPropagation();
  });
}

/* Valid ID modal */
const openValidIdBtn = document.getElementById('openValidIdBtn');
const validIdModal = document.getElementById('validIdModal');
const closeValidIdModal = document.getElementById('closeValidIdModal');

if (openValidIdBtn && validIdModal) {
  openValidIdBtn.addEventListener('click', function () {
    validIdModal.classList.add('show');
  });
}

if (closeValidIdModal && validIdModal) {
  closeValidIdModal.addEventListener('click', function () {
    validIdModal.classList.remove('show');
  });
}

if (validIdModal) {
  validIdModal.addEventListener('click', function (e) {
    if (e.target === validIdModal) {
      validIdModal.classList.remove('show');
    }
  });
}

/* Confirm modals */
const reviewForm = document.getElementById('reviewForm');
const reviewActionField = document.getElementById('reviewActionField');

const approveConfirmModal = document.getElementById('approveConfirmModal');
const rejectConfirmModal = document.getElementById('rejectConfirmModal');

const openApproveConfirm = document.getElementById('openApproveConfirm');
const openRejectConfirm = document.getElementById('openRejectConfirm');

const closeApproveConfirm = document.getElementById('closeApproveConfirm');
const closeRejectConfirm = document.getElementById('closeRejectConfirm');

const confirmApproveBtn = document.getElementById('confirmApproveBtn');
const confirmRejectBtn = document.getElementById('confirmRejectBtn');

if (openApproveConfirm && approveConfirmModal) {
  openApproveConfirm.addEventListener('click', function () {
    approveConfirmModal.classList.add('show');
  });
}

if (openRejectConfirm && rejectConfirmModal) {
  openRejectConfirm.addEventListener('click', function () {
    rejectConfirmModal.classList.add('show');
  });
}

if (closeApproveConfirm && approveConfirmModal) {
  closeApproveConfirm.addEventListener('click', function () {
    approveConfirmModal.classList.remove('show');
  });
}

if (closeRejectConfirm && rejectConfirmModal) {
  closeRejectConfirm.addEventListener('click', function () {
    rejectConfirmModal.classList.remove('show');
  });
}

if (confirmApproveBtn && reviewForm && reviewActionField) {
  confirmApproveBtn.addEventListener('click', function () {
    reviewActionField.value = 'approve';
    reviewForm.submit();
  });
}

if (confirmRejectBtn && reviewForm && reviewActionField) {
  confirmRejectBtn.addEventListener('click', function () {
    reviewActionField.value = 'reject';
    reviewForm.submit();
  });
}

if (approveConfirmModal) {
  approveConfirmModal.addEventListener('click', function (e) {
    if (e.target === approveConfirmModal) {
      approveConfirmModal.classList.remove('show');
    }
  });
}

if (rejectConfirmModal) {
  rejectConfirmModal.addEventListener('click', function (e) {
    if (e.target === rejectConfirmModal) {
      rejectConfirmModal.classList.remove('show');
    }
  });
}

document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape') {
    if (validIdModal) validIdModal.classList.remove('show');
    if (approveConfirmModal) approveConfirmModal.classList.remove('show');
    if (rejectConfirmModal) rejectConfirmModal.classList.remove('show');
  }
});
</script>

</body>
</html>