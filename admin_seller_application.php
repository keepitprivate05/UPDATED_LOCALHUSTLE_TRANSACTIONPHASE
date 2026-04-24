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

$authConn = sqlsrv_connect($serverName, $authConnectionOptions);
if ($authConn === false) {
    die(print_r(sqlsrv_errors(), true));
}

$profileConn = sqlsrv_connect($serverName, $profileConnectionOptions);
if ($profileConn === false) {
    die(print_r(sqlsrv_errors(), true));
}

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
    header("Location: index.php");
    exit();
}

$first_name = trim($admin['FIRST_NAME'] ?? '');
$last_name = trim($admin['LAST_NAME'] ?? '');
$username = trim($admin['USERNAME'] ?? 'Admin');

$display_name = trim($first_name . ' ' . $last_name);
if ($display_name === '') {
    $display_name = $username;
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
    $avatar_text = strtoupper(substr($username, 0, 2));
}
if ($avatar_text === '') {
    $avatar_text = 'AD';
}

$sort = $_GET['sort'] ?? 'newest';
$sort = in_array($sort, ['newest', 'oldest']) ? $sort : 'newest';
$orderBy = $sort === 'oldest' ? 'ASC' : 'DESC';

$countQuery = sqlsrv_query(
    $profileConn,
    "SELECT COUNT(*) AS TOTAL_PENDING
     FROM SELLER_APPLICATIONS
     WHERE APPLICATION_STATUS = 'pending'"
);

if ($countQuery === false) {
    die(print_r(sqlsrv_errors(), true));
}

$countRow = sqlsrv_fetch_array($countQuery, SQLSRV_FETCH_ASSOC);
$total_pending = (int) ($countRow['TOTAL_PENDING'] ?? 0);

$sql = "
    SELECT
        sa.APPLICATION_ID,
        sa.ACCOUNT_NO,
        sa.ATTEMPT_NO,
        sa.CONTACT_NUMBER,
        sa.PROVINCE,
        sa.CITY,
        sa.SUPPORTING_DOC_PATH,
        sa.SUBMITTED_AT,
        a.USERNAME
    FROM SELLER_APPLICATIONS sa
    INNER JOIN LocalHustle_Auth.dbo.ACCOUNTS a ON sa.ACCOUNT_NO = a.ACCOUNT_NO
    WHERE sa.APPLICATION_STATUS = 'pending'
    ORDER BY sa.SUBMITTED_AT $orderBy
";

$applicationsQuery = sqlsrv_query($profileConn, $sql);

if ($applicationsQuery === false) {
    die(print_r(sqlsrv_errors(), true));
}

$applications = [];
while ($row = sqlsrv_fetch_array($applicationsQuery, SQLSRV_FETCH_ASSOC)) {
    $applications[] = $row;
}

sqlsrv_close($authConn);
sqlsrv_close($profileConn);

function formatDateTimeValue($value): string
{
    if ($value instanceof DateTime) {
        return $value->format('F j, Y g:i A');
    }
    return '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Seller Applications — LocalHustle</title>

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
  --text-main: #172018;
  --text-soft: #667061;
  --text-faint: #8b9488;
  --gold: #d4a847;
  --gold-soft: #f8efda;
  --blue-soft: #eaf1ff;
  --blue-text: #2d5bba;
  --red-soft: #fbeaea;
  --red-text: #c24f4f;
  --shadow-soft: 0 18px 50px rgba(15, 31, 20, 0.08);
  --shadow-card: 0 12px 28px rgba(15, 31, 20, 0.06);
  --sidebar-line: rgba(23, 32, 24, 0.08);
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
  top: 10px;
  right: 10px;
  min-width: 18px;
  height: 18px;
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
  color: var(--red-text);
}

.admin-dropdown-link.logout-link:hover {
  background: rgba(194,79,79,0.10);
}

.admin-dropdown-link.logout-link:hover strong,
.admin-dropdown-link.logout-link:hover span,
.admin-dropdown-link.logout-link:hover i {
  color: var(--red-text);
}

/* Main */
.main {
  grid-column: 2;
  grid-row: 2;
  overflow-y: auto;
  padding: 24px 28px 28px;
}

.page-shell {
  max-width: 1320px;
  display: grid;
  gap: 18px;
}

.page-hero {
  background:
    radial-gradient(circle at top right, rgba(34,197,94,0.08), transparent 35%),
    radial-gradient(circle at bottom left, rgba(23,32,24,0.04), transparent 30%),
    linear-gradient(135deg, #eef3ef 0%, #e2ebe4 100%);
  border: 1px solid rgba(23,32,24,0.06);
  border-radius: 28px;
  padding: 24px 26px;
  box-shadow:
    inset 0 1px 0 rgba(255,255,255,0.6),
    var(--shadow-card);
}

.page-eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 9px;
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 1.8px;
  text-transform: uppercase;
  color: var(--green-mid);
  margin-bottom: 14px;
}

.page-title {
  font-family: 'Bebas Neue', sans-serif;
  font-size: clamp(34px, 4vw, 48px);
  letter-spacing: 1px;
  line-height: 0.95;
  color: var(--text-main);
}

.page-sub {
  margin-top: 12px;
  font-size: 14px;
  line-height: 1.7;
  color: var(--text-soft);
  max-width: 640px;
}

.hero-meta {
  margin-top: 16px;
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.hero-pill {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 10px 14px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 700;
}

.hero-pill.pending {
  background: rgba(212,168,71,0.14);
  color: #8a6a00;
  border: 1px solid rgba(212,168,71,0.18);
}

.list-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
}

.list-title-wrap {
  min-width: 0;
}

.list-title {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 28px;
  letter-spacing: 1px;
  line-height: 1;
  color: var(--text-main);
}

.list-sub {
  margin-top: 5px;
  font-size: 12.5px;
  color: var(--text-soft);
  line-height: 1.5;
}

.sort-form {
  flex-shrink: 0;
}

.sort-select {
  min-width: 170px;
  border: 1px solid rgba(23,32,24,0.08);
  background: rgba(255,255,255,0.92);
  color: var(--text-main);
  border-radius: 14px;
  padding: 10px 38px 10px 14px;
  font-size: 13px;
  font-weight: 600;
  outline: none;
  appearance: none;
  cursor: pointer;
  background-image:
    linear-gradient(45deg, transparent 50%, #667061 50%),
    linear-gradient(135deg, #667061 50%, transparent 50%);
  background-position:
    calc(100% - 18px) calc(50% - 2px),
    calc(100% - 12px) calc(50% - 2px);
  background-size: 6px 6px, 6px 6px;
  background-repeat: no-repeat;
}

.queue-grid {
  display: grid;
  gap: 14px;
}

.application-card {
  background: rgba(255,255,255,0.90);
  border: 1px solid rgba(23,32,24,0.05);
  border-radius: 24px;
  padding: 18px 22px;
  box-shadow: var(--shadow-card);
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 18px;
  align-items: center;
  transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
}

.application-card:hover {
  transform: translateY(-2px);
  box-shadow: 0 18px 36px rgba(15,31,20,0.08);
  border-color: rgba(34,197,94,0.12);
}

.application-main {
  min-width: 0;
}

.application-top {
  margin-bottom: 2px;
}

.application-user {
  font-size: 18px;
  font-weight: 800;
  color: var(--text-main);
}

.application-meta-grid {
  margin-top: 10px;
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 6px 24px;
}

.application-meta {
  font-size: 13px;
  color: var(--text-soft);
  line-height: 1.5;
}

.application-meta strong {
  color: var(--text-main);
  font-weight: 700;
}

.application-actions {
  display: flex;
  align-items: center;
  justify-content: flex-end;
}

.review-link {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  border-radius: 999px;
  background: #123f0f;
  color: #fff;
  padding: 12px 20px;
  font-size: 13px;
  font-weight: 800;
  letter-spacing: 0.3px;
  transition: background 0.18s ease, transform 0.18s ease;
  white-space: nowrap;
}

.review-link:hover {
  background: #185617;
  transform: translateY(-1px);
}

.empty-state {
  background: rgba(255,255,255,0.88);
  border: 1px solid rgba(23,32,24,0.05);
  border-radius: 28px;
  box-shadow: var(--shadow-card);
  padding: 70px 24px;
  text-align: center;
}

.empty-icon {
  width: 62px;
  height: 62px;
  border-radius: 20px;
  margin: 0 auto 16px;
  background: rgba(34,197,94,0.10);
  color: var(--green-mid);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 24px;
}

.empty-title {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 34px;
  letter-spacing: 1px;
  color: var(--text-main);
}

.empty-sub {
  margin-top: 8px;
  font-size: 14px;
  line-height: 1.7;
  color: var(--text-soft);
}

@media (max-width: 980px) {
  .application-card {
    grid-template-columns: 1fr;
    align-items: start;
  }

  .application-actions {
    justify-content: flex-start;
  }

  .application-meta-grid {
    grid-template-columns: 1fr;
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

  .list-head {
    flex-direction: column;
    align-items: flex-start;
  }
}

@media (max-width: 640px) {
  .topbar-title {
    font-size: 28px;
  }

  .page-title {
    font-size: 40px;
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
      <div class="topbar-title">Seller Applications</div>
      <div class="topbar-breadcrumb">Admin Dashboard / <span>Seller Review Queue</span></div>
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

            <a href="admin_dashboard.php" class="admin-dropdown-link">
                <i class="fa-solid fa-display"></i>
                <div>
                <strong>Dashboard</strong>
                <span>Return to the admin overview</span>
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
    <div class="page-shell">

      <section class="page-hero">
        <div class="page-eyebrow">
          <i class="fa-solid fa-user-gear"></i>
          <span>Admin Review Queue</span>
        </div>

        <div class="page-title">Seller Applications</div>

        <div class="page-sub">
          Review incoming seller applications, check account details, and move qualified users through the approval flow.
        </div>

        <div class="hero-meta">
          <div class="hero-pill pending">
            <i class="fa-solid fa-hourglass-half"></i>
            <?= $total_pending ?> Pending Review<?= $total_pending === 1 ? '' : 's' ?>
          </div>
        </div>
      </section>

      <section class="list-head">
        <div class="list-title-wrap">
          <div class="list-title">Pending Application Queue</div>
          <div class="list-sub">Sort the current review queue based on submission order.</div>
        </div>

        <form method="GET" class="sort-form">
          <select name="sort" class="sort-select" onchange="this.form.submit()">
            <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest First</option>
            <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest First</option>
          </select>
        </form>
      </section>

      <?php if (!empty($applications)): ?>
        <section class="queue-grid">
          <?php foreach ($applications as $row): ?>
            <?php
              $submitted_at = formatDateTimeValue($row['SUBMITTED_AT'] ?? null);
              $attempt_no = (int) ($row['ATTEMPT_NO'] ?? 0);
              $contact_number = trim($row['CONTACT_NUMBER'] ?? '');
              $province = trim($row['PROVINCE'] ?? '');
              $city = trim($row['CITY'] ?? '');
              $has_supporting_doc = trim($row['SUPPORTING_DOC_PATH'] ?? '') !== '';
              $location_value = trim($province . ', ' . $city, ', ');
            ?>
            <article class="application-card">
              <div class="application-main">
                <div class="application-top">
                  <div class="application-user">@<?= htmlspecialchars($row['USERNAME']) ?></div>
                </div>

                <div class="application-meta-grid">
                  <div class="application-meta">
                    <strong>Location:</strong>
                    <?= htmlspecialchars($location_value !== '' ? $location_value : 'Not provided') ?>
                  </div>

                  <div class="application-meta">
                    <strong>Submitted:</strong>
                    <?= htmlspecialchars($submitted_at !== '' ? $submitted_at : 'Not available') ?>
                  </div>

                  <div class="application-meta">
                    <strong>Attempt Number:</strong>
                    <?= $attempt_no > 0 ? $attempt_no : 'Not available' ?>
                  </div>

                  <div class="application-meta">
                    <strong>Contact:</strong>
                    <?= htmlspecialchars($contact_number !== '' ? $contact_number : 'Not provided') ?>
                  </div>

                  <div class="application-meta">
                    <strong>Supporting Document:</strong>
                    <?= $has_supporting_doc ? 'Included' : 'None' ?>
                  </div>
                </div>
              </div>

              <div class="application-actions">
                <a class="review-link" href="review_application.php?id=<?= urlencode((string) $row['APPLICATION_ID']) ?>">
                  <i class="fa-solid fa-eye"></i>
                  Review
                </a>
              </div>
            </article>
          <?php endforeach; ?>
        </section>
      <?php else: ?>
        <section class="empty-state">
          <div class="empty-icon">
            <i class="fa-solid fa-id-badge"></i>
          </div>
          <div class="empty-title">No Pending Applications</div>
          <div class="empty-sub">
            There are currently no seller applications waiting in the admin review queue.
          </div>
        </section>
      <?php endif; ?>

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
</script>

</body>
</html>