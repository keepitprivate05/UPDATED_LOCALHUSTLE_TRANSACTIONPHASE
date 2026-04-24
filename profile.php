<?php
session_start();

if (empty($_SESSION['user_id'])) {
    header("Location: login.html");
    exit();
}

$serverName = "Tys-PC\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "LocalHustle_Auth",
    "Uid" => "",
    "PWD" => ""
];

$conn = sqlsrv_connect($serverName, $connectionOptions);
if ($conn === false) {
    die(print_r(sqlsrv_errors(), true));
}

$result = sqlsrv_query(
    $conn,
    "SELECT FIRST_NAME, LAST_NAME, USERNAME, EMAIL, ROLE, SELLER_STATUS, CREATED_AT, PROFILE_IMAGE
     FROM ACCOUNTS
     WHERE ACCOUNT_NO = ?",
    [$_SESSION['user_id']]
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

$first_name    = htmlspecialchars($user['FIRST_NAME'] ?? '');
$last_name     = htmlspecialchars($user['LAST_NAME'] ?? '');
$username      = htmlspecialchars($user['USERNAME'] ?? '');
$email         = htmlspecialchars($user['EMAIL'] ?? '');
$role          = strtolower($user['ROLE'] ?? 'user');
$seller_status = strtolower($user['SELLER_STATUS'] ?? 'none');
$profile_image = trim($user['PROFILE_IMAGE'] ?? '');

$is_admin_role = in_array($role, ['admin', 'superadmin']);

$full_name = trim($first_name . ' ' . $last_name);
$avatar_text = strtoupper(substr($first_name, 0, 1) . substr($last_name, 0, 1));
if ($avatar_text === '') {
    $avatar_text = strtoupper(substr($username, 0, 2));
}

$role_label = ucfirst($role);

$seller_status_label = ucfirst($seller_status);
if ($seller_status === 'none') {
    $seller_status_label = 'Buyer Only';
}

$member_since = 'Recently joined';
if (!empty($user['CREATED_AT']) && $user['CREATED_AT'] instanceof DateTime) {
    $member_since = $user['CREATED_AT']->format('F Y');
}

$seller_action_text = 'Apply to Become Seller';
$seller_action_link = 'apply_seller.php';
$seller_status_text = 'You are currently using a buyer account. Apply to unlock seller tools and listing access.';

if ($seller_status === 'approved') {
    $seller_action_text = 'Create Listing';
    $seller_action_link = 'create_listing.php';
    $seller_status_text = 'Your seller access is active. You can now create and manage marketplace listings.';
} elseif ($seller_status === 'pending') {
    $seller_action_text = 'View Application';
    $seller_action_link = 'apply_seller.php';
    $seller_status_text = 'Your seller application is currently under review. Please wait for the approval update.';
} elseif ($seller_status === 'rejected') {
    $seller_action_text = 'Re-Apply';
    $seller_action_link = 'apply_seller.php';
    $seller_status_text = 'Your previous seller application was not approved. You may review and submit a new one.';
} elseif ($seller_status === 'suspended') {
    $seller_action_text = 'View Status';
    $seller_action_link = 'apply_seller.php';
    $seller_status_text = 'Your seller access is currently restricted. Please check your account status for more details.';
}

if ($seller_status === 'approved') {
    $seller_action_icon = 'fa-plus';
} elseif ($seller_status === 'pending') {
    $seller_action_icon = 'fa-eye';
} elseif ($seller_status === 'rejected') {
    $seller_action_icon = 'fa-repeat';
} elseif ($seller_status === 'suspended') {
    $seller_action_icon = 'fa-ban';
} else {
    $seller_action_icon = 'fa-pen-to-square';
}

$dashboard_link = 'user_dashboard.php';
if ($role === 'admin') {
    $dashboard_link = 'admin_dashboard.php';
} elseif ($role === 'superadmin') {
    $dashboard_link = 'superadmin_dashboard.php';
}

$has_profile_image = false;
$profile_image_src = '';

if ($profile_image !== '') {
    $full_path = __DIR__ . '/' . $profile_image;
    if (file_exists($full_path)) {
        $has_profile_image = true;
        $profile_image_src = htmlspecialchars($profile_image);
    }
}

sqlsrv_close($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Profile — LocalHustle</title>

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
  --red-soft: #fdeaea;
  --red-text: #b94141;
  --blue-soft: #eef4ff;
  --blue-text: #2d5bba;
  --shadow-soft: 0 18px 50px rgba(15, 31, 20, 0.08);
  --radius-lg: 30px;
  --radius-md: 22px;
  --radius-sm: 16px;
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
  width: min(1280px, calc(100% - 40px));
  margin: 24px auto;
  background: rgba(255,255,255,0.72);
  border: 1px solid rgba(255,255,255,0.65);
  border-radius: 34px;
  box-shadow: 0 24px 80px rgba(13, 51, 32, 0.10);
  backdrop-filter: blur(10px);
  overflow: hidden;
}

.page-body {
  padding: 28px;
}

.profile-layout {
  display: grid;
  gap: 24px;
}

.top-nav {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 18px;
  padding: 18px 28px;
  border-bottom: 1px solid rgba(23,32,24,0.06);
  background: rgba(255,255,255,0.78);
  backdrop-filter: blur(10px);
  position: sticky;
  top: 0;
  z-index: 30;
}

.brand {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  color: var(--green-deep);
  flex-shrink: 0;
  transition: opacity 0.18s ease, transform 0.18s ease;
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

.brand-text span {
  color: var(--green-accent);
}

.nav-actions {
  display: flex;
  align-items: center;
  gap: 10px;
}

.nav-action-btn {
  border: none;
  background: transparent;
  outline: none;
  cursor: pointer;
  width: 40px;
  height: 40px;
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

.nav-action-btn i {
  font-size: 22px;
  line-height: 1;
}

.profile-menu-wrap {
  position: relative;
}

.profile-dropdown-menu {
  position: absolute;
  top: calc(100% + 12px);
  right: 0;
  width: 300px;
  background: rgba(255,255,255,0.98);
  border: 1px solid rgba(23,32,24,0.08);
  border-radius: 22px;
  box-shadow: 0 18px 45px rgba(0,0,0,0.10);
  padding: 10px;
  display: none;
  z-index: 50;
  animation: dropdownFade 0.16s ease;
}

.profile-dropdown-menu.show {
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

.profile-dropdown-item {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 13px 12px;
  border-radius: 16px;
  color: var(--text-main);
  transition: background 0.18s ease, transform 0.18s ease;
}

.profile-dropdown-item:hover {
  background: var(--cream-soft);
  transform: translateX(2px);
}

.profile-dropdown-item.logout:hover {
  background: rgba(205,76,76,0.10);
}

.profile-dropdown-item i {
  width: 18px;
  text-align: center;
  font-size: 15px;
  color: var(--green-mid);
  margin-top: 2px;
}

.profile-dropdown-item.logout i {
  color: var(--red-text);
}

.profile-dropdown-item strong {
  display: block;
  font-size: 13px;
}

.profile-dropdown-item span {
  display: block;
  margin-top: 3px;
  font-size: 12px;
  color: var(--text-soft);
  line-height: 1.5;
}

.profile-hero {
  position: relative;
  background: rgba(255,255,255,0.86);
  border-radius: var(--radius-lg);
  overflow: hidden;
  box-shadow: var(--shadow-soft);
  border: 1px solid rgba(23,32,24,0.06);
}

.profile-cover {
  height: 210px;
  background: linear-gradient(120deg, #cfe5ff 0%, #f3ede0 52%, #e7f6ea 100%);
  position: relative;
}

.profile-cover::after {
  content: '';
  position: absolute;
  inset: 0;
  background:
    radial-gradient(circle at 20% 20%, rgba(255,255,255,0.35), transparent 30%),
    radial-gradient(circle at 80% 30%, rgba(255,255,255,0.28), transparent 28%);
}

.profile-hero-inner {
  position: relative;
  padding: 0 30px 28px;
}

.profile-avatar-wrap {
  position: relative;
  width: 140px;
  margin-top: -72px;
  z-index: 2;
}

.profile-avatar {
  width: 140px;
  height: 140px;
  border-radius: 50%;
  border: 6px solid rgba(255,255,255,0.92);
  box-shadow: 0 14px 35px rgba(0,0,0,0.10);
  background: linear-gradient(135deg, var(--green-mid), var(--green-accent));
  color: #fff;
  font-size: 42px;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
}

.profile-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.camera-trigger {
  position: absolute;
  right: 6px;
  bottom: 8px;
  width: 40px;
  height: 40px;
  border-radius: 50%;
  border: 2px solid #fff;
  background: var(--green-deep);
  color: #fff;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow: 0 8px 22px rgba(0,0,0,0.16);
  transition: transform 0.18s ease, background 0.18s ease;
}

.camera-trigger:hover {
  background: var(--green-mid);
  transform: translateY(-1px);
}

.photo-menu {
  position: absolute;
  top: calc(100% + 14px);
  left: 0;
  width: 270px;
  background: rgba(255,255,255,0.98);
  border: 1px solid rgba(23,32,24,0.08);
  border-radius: 20px;
  box-shadow: 0 18px 45px rgba(0,0,0,0.12);
  padding: 10px;
  display: none;
  z-index: 20;
}

.photo-menu.show {
  display: block;
}

.photo-menu button {
  width: 100%;
  border: none;
  background: transparent;
  color: var(--text-main);
  border-radius: 14px;
  padding: 14px 14px;
  text-align: left;
  font-size: 14px;
  font-weight: 700;
  cursor: pointer;
  display: flex;
  align-items: center;
  gap: 12px;
  transition: background 0.18s ease, transform 0.18s ease;
}

.photo-menu button:hover {
  background: var(--cream-soft);
  transform: translateX(2px);
}

.photo-menu button i {
  width: 18px;
  text-align: center;
  color: var(--green-mid);
}

.profile-main {
  margin-top: 18px;
}

.profile-head-row {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 20px;
}

.profile-title {
  font-family: 'Bebas Neue', sans-serif;
  font-size: clamp(42px, 5vw, 58px);
  line-height: 0.95;
  letter-spacing: 1px;
  color: var(--text-main);
}

.profile-username {
  margin-top: 8px;
  font-size: 16px;
  font-weight: 700;
  color: var(--green-mid);
}

.profile-meta {
  margin-top: 12px;
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  color: var(--text-soft);
  font-size: 14px;
  line-height: 1.7;
}

.profile-meta .dot {
  color: var(--text-faint);
}

.profile-status-row {
  margin-top: 18px;
}

.profile-edit-btn {
  flex-shrink: 0;
  background: #123f0f;
  color: #fff;
  border: 1px solid #123f0f;
  border-radius: 999px;
  padding: 13px 18px;
  font-size: 13px;
  font-weight: 700;
  transition: background 0.18s ease, transform 0.18s ease;
}

.profile-edit-btn:hover {
  background: #185617;
  transform: translateY(-1px);
}

.status-pill {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 10px 14px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 700;
}

.status-pill.approved {
  background: rgba(34,197,94,0.12);
  color: #15803d;
}

.status-pill.pending {
  background: rgba(212,168,71,0.16);
  color: #a16207;
}

.status-pill.rejected,
.status-pill.suspended {
  background: rgba(205,76,76,0.12);
  color: #b94141;
}

.status-pill.none {
  background: rgba(59,130,246,0.12);
  color: #2563eb;
}

.profile-sheet {
  background: rgba(255,255,255,0.88);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-soft);
  border: 1px solid rgba(23,32,24,0.06);
  overflow: hidden;
}

.profile-section {
  padding: 28px 30px;
}

.profile-section + .profile-section {
  border-top: 1px solid var(--cream-line);
}

.section-heading h2 {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 28px;
  letter-spacing: 1px;
  color: var(--text-main);
}

.section-heading p {
  margin-top: 6px;
  font-size: 14px;
  color: var(--text-soft);
  line-height: 1.7;
}

.info-list {
  margin-top: 24px;
}

.info-row {
  display: grid;
  grid-template-columns: 220px 1fr;
  gap: 20px;
  padding: 18px 0;
  border-bottom: 1px solid rgba(235,227,213,0.85);
}

.info-row:last-child {
  border-bottom: none;
  padding-bottom: 0;
}

.info-label {
  font-size: 13px;
  font-weight: 800;
  letter-spacing: 0.4px;
  color: var(--text-faint);
  text-transform: uppercase;
}

.info-value {
  font-size: 15px;
  font-weight: 600;
  color: var(--text-main);
  line-height: 1.7;
}

.seller-status-panel {
  margin-top: 24px;
  border-radius: 22px;
  padding: 24px;
  border: 1px solid rgba(23,32,24,0.06);
  transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.seller-status-panel.approved {
  background: linear-gradient(135deg, rgba(34,197,94,0.10), rgba(255,255,255,0.96));
}

.seller-status-panel.pending {
  background: linear-gradient(135deg, rgba(212,168,71,0.12), rgba(255,255,255,0.96));
}

.seller-status-panel.rejected,
.seller-status-panel.suspended {
  background: linear-gradient(135deg, rgba(205,76,76,0.10), rgba(255,255,255,0.96));
}

.seller-status-panel.none {
  background: linear-gradient(135deg, #f6f3ee 0%, #eef5f1 100%);
  border: 1px solid rgba(34,197,94,0.15);
}

.seller-status-panel:hover {
  transform: translateY(-2px);
  box-shadow: 0 20px 50px rgba(13, 51, 32, 0.08);
}

.seller-status-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
}

.seller-status-text {
  margin-top: 16px;
  font-size: 15px;
  line-height: 1.8;
  color: var(--text-soft);
  max-width: 760px;
}

.seller-status-actions {
  margin-top: 18px;
}

.seller-action-btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  background: #123f0f;
  color: #fff;
  border-radius: 999px;
  padding: 12px 18px;
  font-size: 13px;
  font-weight: 700;
  transition: background 0.18s ease, transform 0.18s ease;
}

.seller-action-btn:hover {
  background: #185617;
  transform: translateY(-1px);
}

.action-list {
  margin-top: 24px;
  display: grid;
  gap: 12px;
}

.action-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 18px 20px;
  border-radius: 18px;
  background: rgba(245,240,232,0.42);
  border: 1px solid rgba(23,32,24,0.05);
  color: var(--text-main);
  transition: background 0.18s ease, transform 0.18s ease, border-color 0.18s ease;
}

.action-item:hover {
  background: rgba(34,197,94,0.08);
  border-color: rgba(34,197,94,0.14);
  transform: translateY(-1px);
}

.action-item.logout:hover {
  background: rgba(205,76,76,0.08);
  border-color: rgba(205,76,76,0.14);
}

.action-item strong {
  display: block;
  font-size: 14px;
}

.action-item span {
  display: block;
  margin-top: 4px;
  font-size: 12.5px;
  color: var(--text-soft);
  line-height: 1.6;
}

.action-item i {
  font-size: 16px;
  color: var(--green-mid);
}

.action-item.logout i {
  color: var(--red-text);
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
  width: min(460px, 100%);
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
  margin-top: 6px;
  font-size: 14px;
  color: var(--text-soft);
  line-height: 1.7;
}

.preview-wrap {
  margin-top: 20px;
  display: flex;
  justify-content: center;
}

.preview-avatar {
  width: 180px;
  height: 180px;
  border-radius: 50%;
  overflow: hidden;
  background: linear-gradient(135deg, var(--green-mid), var(--green-accent));
  border: 6px solid rgba(255,255,255,0.95);
  box-shadow: 0 16px 40px rgba(0,0,0,0.12);
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
  font-size: 50px;
  font-weight: 700;
}

.preview-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.modal-actions {
  margin-top: 24px;
  display: flex;
  gap: 10px;
}

.modal-btn,
.modal-submit {
  flex: 1;
  border: none;
  border-radius: 14px;
  padding: 13px 16px;
  font-size: 13px;
  font-weight: 700;
  cursor: pointer;
}

.modal-btn {
  background: var(--cream-soft);
  color: var(--text-main);
}

.modal-submit {
  background: #123f0f;
  color: #fff;
}

.modal-submit:disabled {
  background: #9ca3af;
  cursor: not-allowed;
}

.lightbox-box {
  width: min(560px, 100%);
  background: #fff;
  border-radius: 24px;
  box-shadow: 0 22px 60px rgba(0,0,0,0.18);
  padding: 18px;
  text-align: center;
}

.lightbox-image {
  width: 100%;
  max-height: 72vh;
  object-fit: contain;
  border-radius: 18px;
  display: block;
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

.hidden-input {
  display: none;
}

@media (max-width: 980px) {
  .top-nav {
    flex-wrap: wrap;
  }

  .profile-head-row {
    flex-direction: column;
    align-items: flex-start;
  }

  .info-row {
    grid-template-columns: 1fr;
    gap: 8px;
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

  .profile-hero-inner,
  .profile-section {
    padding-left: 20px;
    padding-right: 20px;
  }

  .profile-cover {
    height: 170px;
  }

  .profile-avatar-wrap {
    width: 118px;
    margin-top: -58px;
  }

  .profile-avatar {
    width: 118px;
    height: 118px;
    font-size: 34px;
  }

  .camera-trigger {
    width: 36px;
    height: 36px;
  }

  .profile-title {
    font-size: 42px;
  }
}
</style>
</head>
<body>

<div class="app-shell">
  <nav class="top-nav">
    <a href="<?= htmlspecialchars($dashboard_link) ?>" class="brand">
      <img src="Images/Branding/Logo-Dark_Green.png" alt="LocalHustle Logo" class="brand-mark">
      <div class="brand-text">Local<span>Hustle</span></div>
    </a>

    <div class="nav-actions">
      <?php if (!$is_admin_role): ?>
        <a href="user_dashboard.php" class="nav-action-btn" title="Go to Dashboard">
          <i class="fa-solid fa-display"></i>
        </a>
      <?php endif; ?>

      <div class="profile-menu-wrap">
        <button type="button" class="nav-action-btn" id="menuTrigger" title="Open Menu">
          <i class="fa-solid fa-bars"></i>
        </button>

        <div class="profile-dropdown-menu" id="profileDropdownMenu">
          <?php if ($is_admin_role): ?>
            <a href="<?= htmlspecialchars($dashboard_link) ?>" class="profile-dropdown-item">
              <i class="fa-solid fa-display"></i>
              <div>
                <strong>Go Back to Dashboard</strong>
                <span>Return to your admin control space</span>
              </div>
            </a>

            <a href="logout.php" class="profile-dropdown-item logout">
              <i class="fa-solid fa-right-from-bracket"></i>
              <div>
                <strong>Logout</strong>
                <span>Sign out of your LocalHustle account</span>
              </div>
            </a>
          <?php else: ?>
            <a href="index.php" class="profile-dropdown-item">
              <i class="fa-solid fa-store"></i>
              <div>
                <strong>Marketplace</strong>
                <span>Go back to the main marketplace</span>
              </div>
            </a>

            <a href="<?= htmlspecialchars($seller_action_link) ?>" class="profile-dropdown-item">
              <i class="fa-solid <?= $seller_action_icon ?>"></i>
              <div>
                <strong><?= htmlspecialchars($seller_action_text) ?></strong>
                <span>
                  <?php if ($seller_status === 'approved'): ?>
                    Create and manage your listings
                  <?php elseif ($seller_status === 'none'): ?>
                    Apply to unlock seller access
                  <?php elseif ($seller_status === 'pending'): ?>
                    Check your seller application
                  <?php elseif ($seller_status === 'rejected'): ?>
                    Submit a new seller application
                  <?php else: ?>
                    View your seller account status
                  <?php endif; ?>
                </span>
              </div>
            </a>

            <a href="logout.php" class="profile-dropdown-item logout">
              <i class="fa-solid fa-right-from-bracket"></i>
              <div>
                <strong>Logout</strong>
                <span>Sign out of your LocalHustle account</span>
              </div>
            </a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </nav>

  <main class="page-body">
    <?php
    $photo_status = $_GET['photo'] ?? '';
    $has_status_message = in_array($photo_status, ['success', 'error', 'invalid', 'size']);
    ?>

    <?php if ($has_status_message): ?>
      <div class="status-message <?= $photo_status === 'success' ? 'success' : 'error' ?>" id="statusMessage">
        <?php if ($photo_status === 'success'): ?>
          Profile photo updated successfully.
        <?php elseif ($photo_status === 'error'): ?>
          Something went wrong while uploading your profile photo.
        <?php elseif ($photo_status === 'invalid'): ?>
          Please upload a valid JPG, JPEG, PNG, or WEBP image.
        <?php elseif ($photo_status === 'size'): ?>
          Profile photo is too large. Please choose a smaller file.
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <div class="profile-layout">

      <section class="profile-hero">
        <div class="profile-cover"></div>

        <div class="profile-hero-inner">
          <div class="profile-avatar-wrap">
            <div class="profile-avatar" id="profileAvatar">
              <?php if ($has_profile_image): ?>
                <img src="<?= $profile_image_src ?>" alt="Profile Photo" id="profileAvatarImg">
              <?php else: ?>
                <span id="profileAvatarFallback"><?= $avatar_text ?></span>
                <img src="" alt="Profile Photo" id="profileAvatarImg" style="display:none;">
              <?php endif; ?>
            </div>

            <button type="button" class="camera-trigger" id="cameraTrigger" title="Change profile photo">
              <i class="fa-solid fa-camera"></i>
            </button>

            <div class="photo-menu" id="photoMenu">
              <?php if ($has_profile_image): ?>
                <button type="button" id="viewPhotoBtn">
                  <i class="fa-regular fa-user"></i>
                  <span>View Profile Photo</span>
                </button>
              <?php endif; ?>

              <button type="button" id="changePhotoBtn">
                <i class="fa-regular fa-image"></i>
                <span><?= $has_profile_image ? 'Change Photo' : 'Upload Photo' ?></span>
              </button>
            </div>
          </div>

          <div class="profile-main">
            <div class="profile-head-row">
              <div>
                <div class="profile-title"><?= $full_name !== '' ? $full_name : $username ?></div>
                <div class="profile-username">@<?= $username ?></div>

                <div class="profile-meta">
                  <span><?= $email ?></span>
                  <span class="dot">•</span>
                  <span><?= $role_label ?></span>
                  <span class="dot">•</span>
                  <span>Member since <?= $member_since ?></span>
                </div>

                <?php if (!$is_admin_role): ?>
                  <div class="profile-status-row">
                    <span class="status-pill <?= $seller_status ?>">
                      <?php if ($seller_status === 'approved'): ?>
                        <i class="fa-solid fa-circle-check"></i>
                      <?php elseif ($seller_status === 'pending'): ?>
                        <i class="fa-solid fa-hourglass-half"></i>
                      <?php elseif ($seller_status === 'rejected'): ?>
                        <i class="fa-solid fa-file-xmark"></i>
                      <?php elseif ($seller_status === 'suspended'): ?>
                        <i class="fa-solid fa-ban"></i>
                      <?php else: ?>
                        <i class="fa-solid fa-user"></i>
                      <?php endif; ?>
                      <?= $seller_status_label ?>
                    </span>
                  </div>
                <?php endif; ?>
              </div>

              <a href="edit_profile.php" class="profile-edit-btn">
                <i class="fa-solid fa-pen-to-square me-1"></i> Edit Profile
              </a>
            </div>
          </div>
        </div>
      </section>

      <section class="profile-sheet">
        <div class="profile-section">
          <div class="section-heading">
            <h2>Account Information</h2>
            <p>
              <?php if ($is_admin_role): ?>
                Your admin account details and access identity.
              <?php else: ?>
                Your personal account details and marketplace identity.
              <?php endif; ?>
            </p>
          </div>

          <div class="info-list">
            <div class="info-row">
              <div class="info-label">First Name</div>
              <div class="info-value"><?= $first_name ?></div>
            </div>

            <div class="info-row">
              <div class="info-label">Last Name</div>
              <div class="info-value"><?= $last_name ?></div>
            </div>

            <div class="info-row">
              <div class="info-label">Username</div>
              <div class="info-value">@<?= $username ?></div>
            </div>

            <div class="info-row">
              <div class="info-label">Email</div>
              <div class="info-value"><?= $email ?></div>
            </div>

            <div class="info-row">
              <div class="info-label">Role</div>
              <div class="info-value"><?= $role_label ?></div>
            </div>

            <div class="info-row">
              <div class="info-label">Member Since</div>
              <div class="info-value"><?= $member_since ?></div>
            </div>
          </div>
        </div>

        <?php if (!$is_admin_role): ?>
          <div class="profile-section">
            <div class="section-heading">
              <h2>Seller Status</h2>
              <p>Your current marketplace access and seller application state.</p>
            </div>

            <div class="seller-status-panel <?= $seller_status ?>">
              <div class="seller-status-top">
                <span class="status-pill <?= $seller_status ?>">
                  <?php if ($seller_status === 'approved'): ?>
                    <i class="fa-solid fa-circle-check"></i>
                  <?php elseif ($seller_status === 'pending'): ?>
                    <i class="fa-solid fa-hourglass-half"></i>
                  <?php elseif ($seller_status === 'rejected'): ?>
                    <i class="fa-solid fa-file-xmark"></i>
                  <?php elseif ($seller_status === 'suspended'): ?>
                    <i class="fa-solid fa-ban"></i>
                  <?php else: ?>
                    <i class="fa-solid fa-user"></i>
                  <?php endif; ?>
                  <?= $seller_status_label ?>
                </span>
              </div>

              <div class="seller-status-text">
                <?= $seller_status_text ?>
              </div>

              <div class="seller-status-actions">
                <a href="<?= $seller_action_link ?>" class="seller-action-btn">
                  <i class="fa-solid <?= $seller_action_icon ?>"></i>
                  <?= $seller_action_text ?>
                </a>
              </div>
            </div>
          </div>
        <?php endif; ?>

        <div class="profile-section">
          <div class="section-heading">
            <h2>Account Actions</h2>
            <p>
              <?php if ($is_admin_role): ?>
                Core account controls for your administrative access.
              <?php else: ?>
                Quick account controls and profile management options.
              <?php endif; ?>
            </p>
          </div>

          <div class="action-list">
            <a href="edit_profile.php" class="action-item">
              <div>
                <strong>Edit Profile</strong>
                <span>Update your personal account details and editable fields later.</span>
              </div>
              <i class="fa-solid fa-angle-right"></i>
            </a>

            <a href="change_password.php" class="action-item">
              <div>
                <strong>Change Password</strong>
                <span>Update your login password and improve account security.</span>
              </div>
              <i class="fa-solid fa-angle-right"></i>
            </a>

            <a href="logout.php" class="action-item logout">
              <div>
                <strong>Logout</strong>
                <span>Sign out of your LocalHustle account safely.</span>
              </div>
              <i class="fa-solid fa-right-from-bracket"></i>
            </a>
          </div>
        </div>
      </section>
    </div>
  </main>
</div>

<input type="file" id="photoInput" class="hidden-input" accept=".jpg,.jpeg,.png,.webp">

<div class="overlay" id="previewOverlay">
  <div class="modal-box">
    <div class="modal-title">Preview Photo</div>
    <div class="modal-sub">Review your selected image before uploading it as your new profile photo.</div>

    <div class="preview-wrap">
      <div class="preview-avatar" id="previewAvatar">
        <?= $avatar_text ?>
      </div>
    </div>

    <form action="upload_profile_image.php" method="POST" enctype="multipart/form-data" id="uploadForm">
      <input type="file" name="profile_image" id="realUploadInput" class="hidden-input" accept=".jpg,.jpeg,.png,.webp">

      <div class="modal-actions">
        <button type="button" class="modal-btn" id="cancelPreviewBtn">Cancel</button>
        <button type="submit" class="modal-submit" id="confirmUploadBtn" disabled>Upload Photo</button>
      </div>
    </form>
  </div>
</div>

<div class="overlay" id="lightboxOverlay">
  <div class="lightbox-box">
    <?php if ($has_profile_image): ?>
      <img src="<?= $profile_image_src ?>" alt="Profile Photo Large View" class="lightbox-image">
    <?php endif; ?>

    <div class="modal-actions" style="margin-top:16px;">
      <button type="button" class="modal-btn" id="closeLightboxBtn">Close</button>
    </div>
  </div>
</div>

<script>
const cameraTrigger = document.getElementById('cameraTrigger');
const photoMenu = document.getElementById('photoMenu');
const changePhotoBtn = document.getElementById('changePhotoBtn');
const viewPhotoBtn = document.getElementById('viewPhotoBtn');

const photoInput = document.getElementById('photoInput');
const realUploadInput = document.getElementById('realUploadInput');

const previewOverlay = document.getElementById('previewOverlay');
const cancelPreviewBtn = document.getElementById('cancelPreviewBtn');
const confirmUploadBtn = document.getElementById('confirmUploadBtn');
const previewAvatar = document.getElementById('previewAvatar');

const lightboxOverlay = document.getElementById('lightboxOverlay');
const closeLightboxBtn = document.getElementById('closeLightboxBtn');

const profileAvatarImg = document.getElementById('profileAvatarImg');
const profileAvatarFallback = document.getElementById('profileAvatarFallback');
const avatarText = <?= json_encode($avatar_text) ?>;

cameraTrigger.addEventListener('click', function(e) {
  e.stopPropagation();
  photoMenu.classList.toggle('show');
});

document.addEventListener('click', function(e) {
  if (!photoMenu.contains(e.target) && e.target !== cameraTrigger && !cameraTrigger.contains(e.target)) {
    photoMenu.classList.remove('show');
  }
});

changePhotoBtn.addEventListener('click', function() {
  photoMenu.classList.remove('show');
  photoInput.click();
});

if (viewPhotoBtn) {
  viewPhotoBtn.addEventListener('click', function() {
    photoMenu.classList.remove('show');
    lightboxOverlay.classList.add('show');
  });
}

if (closeLightboxBtn) {
  closeLightboxBtn.addEventListener('click', function() {
    lightboxOverlay.classList.remove('show');
  });
}

lightboxOverlay.addEventListener('click', function(e) {
  if (e.target === lightboxOverlay) {
    lightboxOverlay.classList.remove('show');
  }
});

photoInput.addEventListener('change', function() {
  const file = this.files[0];
  if (!file) return;

  const dt = new DataTransfer();
  dt.items.add(file);
  realUploadInput.files = dt.files;

  const reader = new FileReader();
  reader.onload = function(e) {
    previewAvatar.innerHTML = '<img src="' + e.target.result + '" alt="Preview">';
    previewOverlay.classList.add('show');
    confirmUploadBtn.disabled = false;

    if (profileAvatarImg) {
      profileAvatarImg.src = e.target.result;
      profileAvatarImg.style.display = 'block';
    }

    if (profileAvatarFallback) {
      profileAvatarFallback.style.display = 'none';
    }
  };
  reader.readAsDataURL(file);
});

cancelPreviewBtn.addEventListener('click', function() {
  previewOverlay.classList.remove('show');
  confirmUploadBtn.disabled = true;
  photoInput.value = '';
  realUploadInput.value = '';

  <?php if ($has_profile_image): ?>
    if (profileAvatarImg) {
      profileAvatarImg.src = <?= json_encode($profile_image_src) ?>;
      profileAvatarImg.style.display = 'block';
    }
  <?php else: ?>
    if (profileAvatarImg) {
      profileAvatarImg.src = '';
      profileAvatarImg.style.display = 'none';
    }
    if (profileAvatarFallback) {
      profileAvatarFallback.style.display = 'flex';
    }
  <?php endif; ?>

  previewAvatar.innerHTML = avatarText;
});

previewOverlay.addEventListener('click', function(e) {
  if (e.target === previewOverlay) {
    cancelPreviewBtn.click();
  }
});

const statusMessage = document.getElementById('statusMessage');

if (statusMessage) {
  setTimeout(function() {
    statusMessage.classList.add('hide');

    setTimeout(function() {
      statusMessage.remove();

      const url = new URL(window.location.href);
      url.searchParams.delete('photo');
      window.history.replaceState({}, '', url.pathname + (url.search ? url.search : ''));
    }, 500);
  }, 3200);
}

const menuTrigger = document.getElementById('menuTrigger');
const profileDropdownMenu = document.getElementById('profileDropdownMenu');

if (menuTrigger && profileDropdownMenu) {
  menuTrigger.addEventListener('click', function(e) {
    e.stopPropagation();
    profileDropdownMenu.classList.toggle('show');
  });

  document.addEventListener('click', function(e) {
    if (!profileDropdownMenu.contains(e.target) && !menuTrigger.contains(e.target)) {
      profileDropdownMenu.classList.remove('show');
    }
  });
}
</script>

</body>
</html>