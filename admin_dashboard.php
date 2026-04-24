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
   ADMIN INFO
========================= */
$result = sqlsrv_query(
    $authConn,
    "SELECT FIRST_NAME, LAST_NAME, USERNAME, ROLE, PROFILE_IMAGE, MUST_CHANGE_PASSWORD
     FROM ACCOUNTS
     WHERE ACCOUNT_NO = ?",
    [$_SESSION['user_id']]
);

if ($result === false) {
    die(print_r(sqlsrv_errors(), true));
}

$admin = sqlsrv_fetch_array($result, SQLSRV_FETCH_ASSOC);

if ($admin === null) {
    session_destroy();
    header("Location: login.html?error=invalid");
    exit();
}

$first_name = trim($admin['FIRST_NAME'] ?? '');
$last_name = trim($admin['LAST_NAME'] ?? '');
$username = trim($admin['USERNAME'] ?? 'Admin');
$role = strtolower($admin['ROLE'] ?? 'admin');
$profile_image = trim($admin['PROFILE_IMAGE'] ?? '');
$must_change_password = (int) ($admin['MUST_CHANGE_PASSWORD'] ?? 0);

$display_name = trim($first_name . ' ' . $last_name);
if ($display_name === '') {
    $display_name = $username;
}

$hero_name = $username;

$avatar_text = strtoupper(substr($first_name, 0, 1) . substr($last_name, 0, 1));
if ($avatar_text === '') {
    $avatar_text = strtoupper(substr($username, 0, 2));
}
if ($avatar_text === '') {
    $avatar_text = 'AD';
}

$role_label = $role === 'superadmin' ? 'Superadmin' : 'Admin';

$has_profile_image = false;
$profile_image_src = '';

if ($profile_image !== '') {
    $full_path = __DIR__ . '/' . $profile_image;
    if (file_exists($full_path)) {
        $has_profile_image = true;
        $profile_image_src = htmlspecialchars($profile_image);
    }
}

/* =========================
   SELLER APPLICATION DATA
========================= */

// Pending seller applications count
$pendingSellerQuery = sqlsrv_query(
    $profileConn,
    "SELECT COUNT(*) AS TOTAL_PENDING
     FROM SELLER_APPLICATIONS
     WHERE APPLICATION_STATUS = 'pending'"
);

if ($pendingSellerQuery === false) {
    die(print_r(sqlsrv_errors(), true));
}

$pendingSellerRow = sqlsrv_fetch_array($pendingSellerQuery, SQLSRV_FETCH_ASSOC);
$pending_seller_count = (int) ($pendingSellerRow['TOTAL_PENDING'] ?? 0);

/* =========================
   NOTIFICATIONS SYSTEM
========================= */

// Bell: only actionable seller application notifications
$notifCountQuery = sqlsrv_query(
    $notifConn,
    "SELECT COUNT(*) AS TOTAL_UNREAD
     FROM NOTIFICATIONS n
     INNER JOIN LocalHustle_UserProfile.dbo.SELLER_APPLICATIONS sa
       ON n.REFERENCE_TYPE = 'seller_application'
      AND n.REFERENCE_ID = sa.APPLICATION_ID
     WHERE n.TARGET_ROLE = 'admin'
       AND n.IS_READ = 0
       AND n.TYPE IN ('application_submitted', 'application_reapplied')
       AND sa.APPLICATION_STATUS = 'pending'"
);

$notif_count = 0;

if ($notifCountQuery !== false) {
    $notifRow = sqlsrv_fetch_array($notifCountQuery, SQLSRV_FETCH_ASSOC);
    $notif_count = (int) ($notifRow['TOTAL_UNREAD'] ?? 0);
}

// Bell dropdown notifications: only still-pending actionable items
$bellNotifQuery = sqlsrv_query(
    $notifConn,
    "SELECT TOP 6
        n.NOTIF_ID,
        n.MESSAGE,
        n.CREATED_AT,
        n.TYPE,
        n.REFERENCE_ID,
        n.REFERENCE_TYPE,
        n.IS_READ
     FROM NOTIFICATIONS n
     INNER JOIN LocalHustle_UserProfile.dbo.SELLER_APPLICATIONS sa
       ON n.REFERENCE_TYPE = 'seller_application'
      AND n.REFERENCE_ID = sa.APPLICATION_ID
     WHERE n.TARGET_ROLE = 'admin'
       AND n.TYPE IN ('application_submitted', 'application_reapplied')
       AND sa.APPLICATION_STATUS = 'pending'
     ORDER BY n.CREATED_AT DESC"
);

$bell_notifications = [];

if ($bellNotifQuery !== false) {
    while ($row = sqlsrv_fetch_array($bellNotifQuery, SQLSRV_FETCH_ASSOC)) {
        $row['LINK'] = 'review_application.php?id=' . (int) $row['REFERENCE_ID'];
        $bell_notifications[] = $row;
    }
}

// Recent platform activity: broader admin history
$activityQuery = sqlsrv_query(
    $notifConn,
    "SELECT TOP 8
        NOTIF_ID,
        MESSAGE,
        CREATED_AT,
        TYPE,
        REFERENCE_ID,
        REFERENCE_TYPE,
        IS_READ
     FROM NOTIFICATIONS
     WHERE TARGET_ROLE = 'admin'
       AND TYPE IN (
            'application_submitted',
            'application_reapplied',
            'application_approved',
            'application_rejected'
       )
     ORDER BY CREATED_AT DESC"
);

$activity_notifications = [];

if ($activityQuery !== false) {
    while ($row = sqlsrv_fetch_array($activityQuery, SQLSRV_FETCH_ASSOC)) {
        $activity_notifications[] = $row;
    }
}

sqlsrv_close($authConn);
sqlsrv_close($profileConn);
sqlsrv_close($notifConn);

/* =========================
   HELPERS
========================= */
function timeAgo($value): string
{
    if (!$value instanceof DateTime) {
        return '';
    }

    $now = new DateTime();
    $diffSeconds = $now->getTimestamp() - $value->getTimestamp();

    if ($diffSeconds < 60) {
        return 'Just now';
    }

    if ($diffSeconds < 3600) {
        $minutes = floor($diffSeconds / 60);
        return $minutes . ' minute' . ($minutes === 1 ? '' : 's') . ' ago';
    }

    if ($diffSeconds < 86400) {
        $hours = floor($diffSeconds / 3600);
        return $hours . ' hour' . ($hours === 1 ? '' : 's') . ' ago';
    }

    $days = floor($diffSeconds / 86400);
    return $days . ' day' . ($days === 1 ? '' : 's') . ' ago';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Dashboard — LocalHustle</title>

<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=DM+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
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
  --blue: #3366cc;
  --blue-soft: #eaf1ff;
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
input,
select {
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

.topbar-icon-btn {
  width: 50px;
  height: 50px;
  border: 1px solid rgba(23,32,24,0.08);
  background: rgba(255,255,255,0.82);
  border-radius: 18px;
  color: var(--text-main);
  font-size: 16px;
  display: flex;
  align-items: center;
  justify-content: center;
  position: relative;
  cursor: pointer;
  transition: background 0.18s ease, transform 0.18s ease, border-color 0.18s ease;
}

.topbar-icon-btn:hover {
  background: #fff;
  border-color: rgba(34,197,94,0.18);
  transform: translateY(-1px);
}

.topbar-icon-badge {
  position: absolute;
  top: 6px;
  right: 6px;
  min-width: 20px;
  height: 20px;
  padding: 0 5px;
  border-radius: 999px;
  background: var(--green-accent);
  color: var(--green-deep);
  font-size: 10px;
  font-weight: 800;
  display: flex;
  align-items: center;
  justify-content: center;
  border: 2px solid rgba(255,255,255,0.9);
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

/*for notifs */

.notif-wrap {
  position: relative;
}

.notif-dropdown {
  position: absolute;
  top: calc(100% + 10px);
  right: 0;
  width: 360px;
  max-height: 420px;
  overflow: hidden;
  border-radius: 22px;
  background: rgba(255,255,255,0.98);
  border: 1px solid rgba(23,32,24,0.08);
  box-shadow: var(--shadow-soft);
  display: none;
  z-index: 85;
}

.notif-dropdown.show {
  display: block;
}

.notif-dropdown-head {
  padding: 16px;
  border-bottom: 1px solid rgba(23,32,24,0.06);
}

.notif-dropdown-title {
  font-weight: 800;
}

.notif-dropdown-sub {
  font-size: 12px;
  color: var(--text-soft);
}

.notif-dropdown-list {
  max-height: 340px;
  overflow-y: auto;
  padding: 10px 12px;
}

.notif-item {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 10px 12px;
  border: 1px solid transparent;
  border-radius: 12px;
  text-decoration: none;
  transition: background 0.18s ease;
}

.notif-item + .notif-item {
  margin-top: 6px;
}

.notif-item:hover {
  background: rgba(34,197,94,0.08);
  border-color: rgba(34,197,94,0.08);
}

.notif-item-dot {
  width: 7px;
  height: 7px;
  background: var(--green-accent);
  border-radius: 50%;
  margin-top: 5px;
  flex-shrink: 0;
}

.notif-item-content strong {
  display: block;
  font-size: 13px;
  line-height: 1.4;
  color: var(--text-main);
}

.notif-item-content span {
  display: block;
  margin-top: 3px;
  font-size: 11px;
  color: var(--text-faint);
}

.notif-empty {
  text-align: center;
  padding: 20px;
}

.notif-item.unread {
  background: rgba(34,197,94,0.06);
}

.notif-item.unread strong {
  font-weight: 800;
}

.notif-item.unread .notif-item-dot {
  background: var(--green-deep);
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

.admin-shell {
  max-width: 1320px;
  display: grid;
  gap: 20px;
}

/* Alert */
.alert-strip {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  background: linear-gradient(135deg, rgba(212,168,71,0.14), rgba(255,255,255,0.95));
  border: 1px solid rgba(212,168,71,0.22);
  border-radius: 22px;
  padding: 14px 18px;
  box-shadow: var(--shadow-card);
}

.alert-main {
  display: flex;
  align-items: flex-start;
  gap: 12px;
}

.alert-icon {
  width: 40px;
  height: 40px;
  border-radius: 14px;
  background: var(--gold-soft);
  color: #a16207;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.alert-text strong {
  display: block;
  font-size: 14px;
  color: var(--text-main);
}

.alert-text span {
  display: block;
  margin-top: 3px;
  font-size: 12.5px;
  color: var(--text-soft);
  line-height: 1.6;
}

.alert-action {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  border-radius: 999px;
  background: #123f0f;
  color: #fff;
  padding: 10px 16px;
  font-size: 12px;
  font-weight: 700;
  transition: background 0.18s ease, transform 0.18s ease;
  white-space: nowrap;
}

.alert-action:hover {
  background: #185617;
  transform: translateY(-1px);
}

/* Metric cards */
.metric-grid {
  display: grid;
  grid-template-columns: repeat(4,1fr);
  gap: 14px;
}

.metric-card {
  background: rgba(255,255,255,0.9);
  border: 1px solid rgba(23,32,24,0.05);
  border-radius: 24px;
  padding: 20px;
  box-shadow: var(--shadow-card);
  transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
}

.metric-card:hover {
  transform: translateY(-3px);
  border-color: rgba(34,197,94,0.12);
  box-shadow: 0 18px 36px rgba(15,31,20,0.08);
}

.metric-top {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
}

.metric-label {
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 1.8px;
  text-transform: uppercase;
  color: var(--text-faint);
}

.metric-icon {
  width: 40px;
  height: 40px;
  border-radius: 14px;
  background: rgba(34,197,94,0.08);
  color: var(--green-deep);
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.metric-value {
  margin-top: 16px;
  font-family: 'Bebas Neue', sans-serif;
  font-size: 50px;
  line-height: 1;
  letter-spacing: 1px;
  color: var(--green-deep);
}

.metric-sub {
  margin-top: 8px;
  font-size: 12.5px;
  color: var(--text-soft);
  line-height: 1.6;
}

.metric-sub.good {
  color: var(--green-mid);
  font-weight: 700;
}

.metric-sub.warn {
  color: #a16207;
  font-weight: 700;
}

/* Content grid */
.content-grid {
  display: grid;
  grid-template-columns: 2fr 0.95fr;
  gap: 16px;
  align-items: start;
}

.left-col {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

/* Hero */
.admin-hero {
  background:
    radial-gradient(circle at top right, rgba(34,197,94,0.08), transparent 35%),
    radial-gradient(circle at bottom left, rgba(23,32,24,0.04), transparent 30%),
    linear-gradient(135deg, #eef3ef 0%, #e2ebe4 100%);
  border: 1px solid rgba(23,32,24,0.06);
  border-radius: 28px;
  padding: 32px 32px;
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 24px;
  align-items: center;
  box-shadow:
    inset 0 1px 0 rgba(255,255,255,0.6),
    var(--shadow-card);
  overflow: hidden;
  margin-bottom: 8px;
}

.hero-left {
  min-width: 0;
}

.hero-eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 9px;
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 1.8px;
  text-transform: uppercase;
  color: var(--green-mid);
  margin-bottom: 18px;
}

.hero-eyebrow i {
  font-size: 14px;
}

.hero-greeting {
  font-family: 'Bebas Neue', sans-serif;
  font-size: clamp(34px, 4vw, 48px);
  letter-spacing: 1px;
  line-height: 0.95;
  color: var(--text-main);
}

.hero-greeting span {
  color: var(--green-deep);
}

.hero-caption {
  margin-top: 12px;
  font-size: 14px;
  color: var(--text-soft);
  line-height: 1.7;
  max-width: 560px;
}

.hero-datetime {
  min-width: 240px;
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  justify-content: center;
  gap: 8px;
}

.dt-time-line {
  display: flex;
  align-items: baseline;
  gap: 6px;
  line-height: 1;
}

.dt-time-value {
  font-family: 'Bebas Neue', sans-serif;
  font-size: clamp(48px, 5vw, 60px);
  line-height: 0.9;
  letter-spacing: 1px;
  color: var(--green-deep);
}

.dt-time-period {
  font-size: 18px;
  font-weight: 800;
  letter-spacing: 1.3px;
  text-transform: uppercase;
  color: var(--green-mid);
}

.dt-date-line {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 26px;
  line-height: 1;
  letter-spacing: 0.8px;
  color: rgba(23,32,24,0.65);
  text-align: right;
}

/* Panels */
.panel {
  background: rgba(255,255,255,0.9);
  border: 1px solid rgba(23,32,24,0.05);
  border-radius: 26px;
  padding: 20px;
  box-shadow: var(--shadow-card);
}

.panel-title {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 26px;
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

/* Activity panel */
.activity-panel {
  display: flex;
  flex-direction: column;
}

.activity-head {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 16px;
  align-items: start;
  margin-bottom: 16px;
}

.activity-controls {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 8px;
}

.panel-select {
  min-width: 152px;
  border: 1px solid rgba(23,32,24,0.08);
  background: rgba(255,255,255,0.92);
  color: var(--text-main);
  border-radius: 14px;
  padding: 9px 34px 9px 13px;
  font-size: 13px;
  outline: none;
  appearance: none;
  cursor: pointer;
  background-image:
    linear-gradient(45deg, transparent 50%, #667061 50%),
    linear-gradient(135deg, #667061 50%, transparent 50%);
  background-position:
    calc(100% - 17px) calc(50% - 2px),
    calc(100% - 11px) calc(50% - 2px);
  background-size: 6px 6px, 6px 6px;
  background-repeat: no-repeat;
}

.range-group {
  display: flex;
  gap: 6px;
}

.range-btn {
  border: 1px solid rgba(23,32,24,0.08);
  background: rgba(255,255,255,0.88);
  color: var(--text-soft);
  border-radius: 12px;
  padding: 8px 13px;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
  transition: background 0.18s ease, color 0.18s ease, border-color 0.18s ease, transform 0.18s ease;
}

.range-btn:hover {
  background: #fff;
  color: var(--green-deep);
  border-color: rgba(34,197,94,0.16);
  transform: translateY(-1px);
}

.range-btn.active {
  background: var(--green-deep);
  color: #fff;
  border-color: var(--green-deep);
}

.chart-placeholder {
  border-radius: 20px;
  background: linear-gradient(180deg, rgba(237,244,239,0.76), rgba(255,255,255,0.95));
  border: 1px dashed rgba(23,32,24,0.08);
  padding: 16px 18px 14px;
  position: relative;
  overflow: hidden;
}

.chart-grid {
  position: absolute;
  inset: 16px 18px;
  display: grid;
  grid-template-rows: repeat(5,1fr);
  pointer-events: none;
}

.chart-grid span {
  border-top: 1px solid rgba(23,32,24,0.06);
}

.chart-line {
  position: relative;
  height: 200px;
  z-index: 1;
}

.chart-line svg {
  width: 100%;
  height: 100%;
  display: block;
}

.chart-meta {
  position: relative;
  z-index: 1;
  margin-top: 10px;
  display: flex;
  justify-content: space-between;
  gap: 12px;
  color: var(--text-faint);
  font-size: 11.5px;
  font-weight: 700;
}

/* Right stack */
.right-stack {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.recent-panel {
  display: flex;
  flex-direction: column;
  height: 315px;
}

.feed-scroll {
  margin-top: 14px;
  overflow-y: auto;
  padding-right: 8px;
  flex: 1;
  min-height: 0;
}

.feed-scroll::-webkit-scrollbar {
  width: 5px;
}

.feed-scroll::-webkit-scrollbar-track {
  background: rgba(23,32,24,0.04);
  border-radius: 999px;
}

.feed-scroll::-webkit-scrollbar-thumb {
  background: rgba(26,107,56,0.22);
  border-radius: 999px;
}

.feed-scroll::-webkit-scrollbar-thumb:hover {
  background: rgba(26,107,56,0.38);
}

.feed-scroll {
  scrollbar-width: thin;
  scrollbar-color: rgba(26,107,56,0.22) rgba(23,32,24,0.04);
}

.feed-list {
  display: flex;
  flex-direction: column;
}

.feed-item {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 10px 0;
  border-bottom: 1px solid rgba(23,32,24,0.06);
}

.feed-item:last-child {
  border-bottom: none;
  padding-bottom: 0;
}

.feed-dot {
  width: 9px;
  height: 9px;
  border-radius: 50%;
  margin-top: 5px;
  flex-shrink: 0;
}

.feed-dot.green {
  background: var(--green-accent);
}

.feed-dot.gold {
  background: var(--gold);
}

.feed-dot.red {
  background: var(--red);
}

.feed-content strong {
  display: block;
  font-size: 13.5px;
  color: var(--text-main);
}

.feed-content span {
  display: block;
  margin-top: 2px;
  font-size: 12px;
  color: var(--text-soft);
  line-height: 1.55;
}

.feed-time {
  margin-top: 4px;
  font-size: 10.5px;
  font-weight: 700;
  color: var(--text-faint);
}

/* Actions */
.action-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-top: 14px;
}

.action-item {
  display: grid;
  grid-template-columns: auto 1fr auto;
  gap: 12px;
  align-items: center;
  border-radius: 16px;
  background: rgba(245,240,232,0.45);
  border: 1px solid rgba(23,32,24,0.05);
  padding: 12px;
  transition: background 0.18s ease, border-color 0.18s ease, transform 0.18s ease;
}

.action-item:hover {
  background: rgba(34,197,94,0.07);
  border-color: rgba(34,197,94,0.14);
  transform: translateY(-1px);
}

.action-icon {
  width: 38px;
  height: 38px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  font-size: 14px;
}

.action-icon.warning {
  background: var(--gold-soft);
  color: #a16207;
}

.action-icon.alert {
  background: var(--red-soft);
  color: var(--red);
}

.action-icon.info {
  background: var(--blue-soft);
  color: var(--blue);
}

.action-main strong {
  display: block;
  font-size: 13.5px;
  color: var(--text-main);
}

.action-main span {
  display: block;
  margin-top: 3px;
  font-size: 12px;
  color: var(--text-soft);
  line-height: 1.5;
}

.action-link {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  border-radius: 999px;
  background: #123f0f;
  color: #fff;
  padding: 8px 13px;
  font-size: 12px;
  font-weight: 700;
  white-space: nowrap;
  transition: background 0.18s ease, transform 0.18s ease;
}

.action-link:hover {
  background: #185617;
  transform: translateY(-1px);
}

@media (max-width: 1200px) {
  .metric-grid {
    grid-template-columns: repeat(2,1fr);
  }

  .content-grid {
    grid-template-columns: 1fr;
  }

  .admin-hero {
    grid-template-columns: 1fr;
    align-items: start;
  }

  .hero-datetime {
    align-items: flex-start;
    min-width: 0;
  }

  .dt-date-line {
    text-align: left;
  }

  .recent-panel {
    height: auto;
    max-height: 340px;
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

  .activity-head {
    grid-template-columns: 1fr;
  }

  .activity-controls {
    align-items: flex-start;
  }

  .alert-strip {
    flex-direction: column;
    align-items: flex-start;
  }
}

@media (max-width: 640px) {
  .metric-grid {
    grid-template-columns: 1fr;
  }

  .topbar-title {
    font-size: 28px;
  }

  .hero-greeting {
    font-size: 44px;
  }

  .dt-time-value {
    font-size: 58px;
  }

  .dt-date-line {
    font-size: 22px;
  }

  .action-item {
    grid-template-columns: auto 1fr;
    grid-template-rows: auto auto;
  }

  .action-link {
    grid-column: 1 / -1;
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
          <a href="admin_dashboard.php" class="sidebar-link active">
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
          <a href="admin_seller_application.php" class="sidebar-link">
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
      <div class="topbar-title">Admin Dashboard</div>
      <div class="topbar-breadcrumb">LocalHustle / <span>Operations Overview</span></div>
    </div>

    <div class="topbar-right">
      <div class="notif-wrap">
        <button class="topbar-icon-btn" type="button" id="notifBtn">
          <i class="fa-regular fa-bell"></i>
          <?php if ($notif_count > 0): ?>
            <span class="topbar-icon-badge"><?= $notif_count ?></span>
          <?php endif; ?>
        </button>

        <div class="notif-dropdown" id="notifDropdown">
          <div class="notif-dropdown-head">
            <div class="notif-dropdown-title">Notifications</div>
          </div>

          <div class="notif-dropdown-list">
            <?php if (!empty($bell_notifications)): ?>
              <?php foreach ($bell_notifications as $item): ?>
                <a href="<?= htmlspecialchars($item['LINK']) ?>"
                  class="notif-item <?= $item['IS_READ'] ? '' : 'unread' ?>"
                  data-id="<?= (int) $item['NOTIF_ID'] ?>">
                  
                  <div class="notif-item-dot"></div>

                  <div class="notif-item-content">
                    <strong><?= htmlspecialchars($item['MESSAGE']) ?></strong>
                    <span><?= htmlspecialchars(timeAgo($item['CREATED_AT'])) ?></span>
                  </div>
                </a>
              <?php endforeach; ?>
            <?php else: ?>
              <div class="notif-empty">
                <div class="notif-dropdown-title">No notifications yet</div>
                <div class="notif-dropdown-sub">New admin activity will appear here.</div>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>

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

          <a href="#" class="admin-dropdown-link">
            <i class="fa-solid fa-clipboard-list"></i>
            <div>
              <strong>Audit Logs</strong>
              <span>Track admin-side actions and system history</span>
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
    <div class="admin-shell">

      <?php if ($must_change_password === 1): ?>
        <section class="alert-strip">
          <div class="alert-main">
            <div class="alert-icon"><i class="fa-solid fa-key"></i></div>
            <div class="alert-text">
              <strong>Temporary password detected</strong>
              <span>Your admin account is still using a temporary password. Update it now to secure your access.</span>
            </div>
          </div>
          <a href="change_password.php" class="alert-action">
            <i class="fa-solid fa-lock"></i> Change Password
          </a>
        </section>
      <?php endif; ?>

      <section class="metric-grid">
        <div class="metric-card">
          <div class="metric-top">
            <div class="metric-label">Total Revenue</div>
            <div class="metric-icon"><i class="fa-solid fa-peso-sign"></i></div>
          </div>
          <div class="metric-value">₱10</div>
          <div class="metric-sub good">Platform fee totals and earnings trend</div>
        </div>

        <div class="metric-card">
          <div class="metric-top">
            <div class="metric-label">Transactions</div>
            <div class="metric-icon"><i class="fa-solid fa-receipt"></i></div>
          </div>
          <div class="metric-value">12</div>
          <div class="metric-sub good">Completed marketplace transactions</div>
        </div>

        <div class="metric-card">
          <div class="metric-top">
            <div class="metric-label">Active Listings</div>
            <div class="metric-icon"><i class="fa-solid fa-tag"></i></div>
          </div>
          <div class="metric-value">24</div>
          <div class="metric-sub">Listings currently visible in the marketplace</div>
        </div>

        <div class="metric-card">
          <div class="metric-top">
            <div class="metric-label">Pending Reviews</div>
            <div class="metric-icon"><i class="fa-solid fa-hourglass-half"></i></div>
          </div>
          <div class="metric-value"><?= $pending_seller_count ?></div>
          <div class="metric-sub warn">Seller applications currently waiting for review</div>
        </div>
      </section>

      <section class="content-grid">

        <div class="left-col">

          <section class="admin-hero">
            <div class="hero-left">
              <div class="hero-eyebrow">
                <i class="fa-solid fa-user-gear"></i>
                <span>Admin Control Panel</span>
              </div>

              <div class="hero-greeting">
                Good to see you,<br><span><?= htmlspecialchars($hero_name) ?></span>
              </div>

              <p class="hero-caption">
                Monitor platform activity, review pending items, and keep LocalHustle running smoothly.
              </p>
            </div>

            <div class="hero-datetime">
              <div class="dt-time-line">
                <span class="dt-time-value" id="heroTime">--:--</span>
                <span class="dt-time-period" id="heroPeriod">--</span>
              </div>
              <div class="dt-date-line" id="heroDateLine">---- - --- --, ----</div>
            </div>
          </section>

          <div class="panel activity-panel">
            <div class="activity-head">
              <div>
                <div class="panel-title">Platform Activity</div>
                <div class="panel-sub">Switch the metric and time range to inspect overall platform movement</div>
              </div>
              <div class="activity-controls">
                <select class="panel-select">
                  <option>Revenue</option>
                  <option>Transactions</option>
                  <option>Listings</option>
                  <option>Users</option>
                </select>
                <div class="range-group">
                  <button class="range-btn active" type="button">1M</button>
                  <button class="range-btn" type="button">3M</button>
                  <button class="range-btn" type="button">6M</button>
                  <button class="range-btn" type="button">YTD</button>
                </div>
              </div>
            </div>

            <div class="chart-placeholder">
              <div class="chart-grid">
                <span></span><span></span><span></span><span></span><span></span>
              </div>
              <div class="chart-line">
                <svg viewBox="0 0 800 200" preserveAspectRatio="none">
                  <defs>
                    <linearGradient id="activityFill" x1="0" y1="0" x2="0" y2="1">
                      <stop offset="0%" stop-color="rgba(34,197,94,0.28)"></stop>
                      <stop offset="100%" stop-color="rgba(34,197,94,0.02)"></stop>
                    </linearGradient>
                  </defs>
                  <path d="M0,160 C60,150 90,140 120,118 C150,96 190,88 225,104 C255,118 285,128 320,102 C360,72 395,55 435,82 C468,105 500,120 540,100 C575,82 600,58 640,72 C680,86 720,120 760,108 C785,100 795,92 800,88 L800,200 L0,200 Z"
                    fill="url(#activityFill)"></path>
                  <path d="M0,160 C60,150 90,140 120,118 C150,96 190,88 225,104 C255,118 285,128 320,102 C360,72 395,55 435,82 C468,105 500,120 540,100 C575,82 600,58 640,72 C680,86 720,120 760,108 C785,100 795,92 800,88"
                    fill="none" stroke="#1a6b38" stroke-width="3.5" stroke-linecap="round"></path>
                </svg>
              </div>
              <div class="chart-meta">
                <span>Week 1</span>
                <span>Week 2</span>
                <span>Week 3</span>
                <span>Week 4</span>
              </div>
            </div>
          </div>
        </div>

        <div class="right-stack">

          <div class="panel recent-panel">
            <div class="panel-title">Recent Platform Activity</div>
            <div class="panel-sub">Latest signals from the marketplace</div>

            <div class="feed-scroll">
              <div class="feed-list">
                <?php if (!empty($activity_notifications)): ?>
                  <?php foreach ($activity_notifications as $item): ?>
                    <div class="feed-item">
                      <div class="feed-dot green"></div>
                      <div class="feed-content">
                        <strong>System Activity</strong>
                        <span><?= htmlspecialchars($item['MESSAGE']) ?></span>
                        <div class="feed-time"><?= htmlspecialchars(timeAgo($item['CREATED_AT'])) ?></div>
                      </div>
                    </div>
                  <?php endforeach; ?>
                <?php else: ?>
                  <div class="feed-item">
                    <div class="feed-dot green"></div>
                    <div class="feed-content">
                      <strong>No recent activity</strong>
                      <span>No system activity recorded yet.</span>
                      <div class="feed-time">—</div>
                    </div>
                  </div>
                <?php endif; ?>
              </div>
            </div>
          </div>

          <div class="panel">
            <div class="panel-title">Admin Actions</div>
            <div class="panel-sub">Current review work that needs admin attention</div>

            <div class="action-list">
              <div class="action-item">
                <div class="action-icon warning"><i class="fa-solid fa-id-badge"></i></div>
                <div class="action-main">
                  <strong>Seller Applications</strong>
                  <span><?= $pending_seller_count ?> application<?= $pending_seller_count === 1 ? '' : 's' ?> waiting for review.</span>
                </div>
                <a href="admin_seller_application.php" class="action-link">Review</a>
              </div>

              <div class="action-item">
                <div class="action-icon alert"><i class="fa-solid fa-flag"></i></div>
                <div class="action-main">
                  <strong>Flagged Items</strong>
                  <span>1 listing flagged for moderation.</span>
                </div>
                <a href="#" class="action-link">Review</a>
              </div>

              <div class="action-item">
                <div class="action-icon info"><i class="fa-solid fa-file-lines"></i></div>
                <div class="action-main">
                  <strong>Reports</strong>
                  <span>2 unresolved reports awaiting review.</span>
                </div>
                <a href="#" class="action-link">Review</a>
              </div>
            </div>
          </div>

        </div>
      </section>

    </div>
  </main>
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

document.querySelectorAll('.range-btn').forEach(function (btn) {
  btn.addEventListener('click', function () {
    document.querySelectorAll('.range-btn').forEach(function (b) {
      b.classList.remove('active');
    });
    this.classList.add('active');
  });
});

(function () {
  var FULL_DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
  var FULL_MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

  function pad(n) {
    return String(n).padStart(2, '0');
  }

  function update() {
    var now = new Date();
    var h = now.getHours();
    var m = now.getMinutes();
    var ampm = h >= 12 ? 'P.M' : 'A.M';
    h = h % 12 || 12;

    var timeEl = document.getElementById('heroTime');
    var periodEl = document.getElementById('heroPeriod');
    var dateLineEl = document.getElementById('heroDateLine');

    if (timeEl) {
      timeEl.textContent = h + ':' + pad(m);
    }

    if (periodEl) {
      periodEl.textContent = ampm;
    }

    if (dateLineEl) {
      dateLineEl.textContent = FULL_DAYS[now.getDay()].toUpperCase() + ' - ' + FULL_MONTHS[now.getMonth()].toUpperCase() + ' ' + now.getDate() + ', ' + now.getFullYear();
    }
  }

  update();
  setInterval(update, 60000);
})();

const notifBtn = document.getElementById('notifBtn');
const notifDropdown = document.getElementById('notifDropdown');

document.addEventListener('click', function () {
  if (notifDropdown) notifDropdown.classList.remove('show');
});

if (notifBtn && notifDropdown) {
  notifBtn.addEventListener('click', function (e) {
    e.stopPropagation();
    notifDropdown.classList.toggle('show');

    if (adminDropdown) {
      adminDropdown.classList.remove('show');
    }
  });

  notifDropdown.addEventListener('click', function (e) {
    e.stopPropagation();
  });
}

document.querySelectorAll('.notif-item').forEach(function (item) {
  item.addEventListener('click', function (e) {
    e.preventDefault();

    const id = this.dataset.id;
    const targetUrl = this.getAttribute('href');

    fetch('mark_notification_read.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'id=' + encodeURIComponent(id)
    }).finally(function () {
      window.location.href = targetUrl;
    });
  });
});

</script>

</body>
</html>