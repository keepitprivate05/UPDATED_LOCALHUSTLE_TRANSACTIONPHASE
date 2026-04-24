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

$notifConnectionOptions = [
    "Database" => "LocalHustle_Notifications",
    "Uid" => "",
    "PWD" => ""
];

$listingsConnectionOptions = [
    "Database" => "LocalHustle_Listings",
    "Uid" => "",
    "PWD" => ""
];

$authConn = sqlsrv_connect($serverName, $authConnectionOptions);
if ($authConn === false) {
    die(print_r(sqlsrv_errors(), true));
}

$notifConn = sqlsrv_connect($serverName, $notifConnectionOptions);
if ($notifConn === false) {
    die(print_r(sqlsrv_errors(), true));
}

$user_id = (int) $_SESSION['user_id'];

$result = sqlsrv_query(
    $authConn,
    "SELECT USERNAME, SELLER_STATUS, PROFILE_IMAGE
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

$seller_status = strtolower(trim($user['SELLER_STATUS'] ?? 'none'));
$user_name = trim($user['USERNAME'] ?? 'User');
$profile_image_path = trim($user['PROFILE_IMAGE'] ?? '');
$is_seller = $seller_status === 'approved';
$active_listing_count = 0;

if ($is_seller) {
    $listingsConn = sqlsrv_connect($serverName, $listingsConnectionOptions);

    if ($listingsConn !== false) {
        $listingCountQuery = sqlsrv_query(
            $listingsConn,
            "SELECT COUNT(*) AS ACTIVE_COUNT
             FROM LISTINGS
             WHERE ACCOUNT_NO = ?
               AND STATUS = 'active'",
            [$user_id]
        );

        if ($listingCountQuery !== false) {
            $listingCountRow = sqlsrv_fetch_array($listingCountQuery, SQLSRV_FETCH_ASSOC);
            $active_listing_count = (int) ($listingCountRow['ACTIVE_COUNT'] ?? 0);
        }

        sqlsrv_close($listingsConn);
    }
}

/* =========================
   USER NOTIFICATIONS
========================= */
$notifCountQuery = sqlsrv_query(
    $notifConn,
    "SELECT COUNT(*) AS TOTAL_UNREAD
     FROM NOTIFICATIONS
     WHERE TARGET_ROLE = 'user'
       AND TARGET_USER_ID = ?
       AND IS_READ = 0",
    [$user_id]
);
$user_notif_count = 0;

if ($notifCountQuery !== false) {
    $notifCountRow = sqlsrv_fetch_array($notifCountQuery, SQLSRV_FETCH_ASSOC);
    $user_notif_count = (int) ($notifCountRow['TOTAL_UNREAD'] ?? 0);
}

$notifQuery = sqlsrv_query(
    $notifConn,
    "SELECT TOP 6
        NOTIF_ID,
        TYPE,
        MESSAGE,
        CREATED_AT,
        REFERENCE_ID,
        REFERENCE_TYPE,
        IS_READ
     FROM NOTIFICATIONS
     WHERE TARGET_ROLE = 'user'
       AND TARGET_USER_ID = ?
     ORDER BY CREATED_AT DESC",
    [$user_id]
);

$user_notifications = [];

if ($notifQuery !== false) {
    while ($row = sqlsrv_fetch_array($notifQuery, SQLSRV_FETCH_ASSOC)) {
        $reference_type = strtolower(trim((string) ($row['REFERENCE_TYPE'] ?? '')));
        $reference_id = (int) ($row['REFERENCE_ID'] ?? 0);

        $link = '#';

        if ($reference_type === 'seller_application' && $reference_id > 0) {
            $link = 'apply_seller.php';
        }

        $row['LINK'] = $link;
        $user_notifications[] = $row;
    }
}

sqlsrv_close($authConn);
sqlsrv_close($notifConn);

$parts = preg_split('/\s+/', trim($user_name));
$avatar_text = '';

foreach ($parts as $part) {
    if ($part !== '') {
        $avatar_text .= strtoupper($part[0]);
    }
}

$avatar_text = substr($avatar_text, 0, 2);

if ($avatar_text === '') {
    $avatar_text = 'U';
}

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

// HERO + SELL NAV BEHAVIOR
$hero_action_text = 'Start Selling';
$hero_action_type = 'modal';
$hero_action_target = '';
$hero_action_class = 'normal';

$sell_nav_type = 'modal';
$sell_nav_target = '';
$sell_nav_locked = false;

if ($seller_status === 'approved') {
    $hero_action_text = 'Seller Hub';
    $hero_action_type = 'link';
    $hero_action_target = 'seller_page.php';

    $sell_nav_type = 'link';
    $sell_nav_target = 'seller_page.php';

} elseif ($seller_status === 'pending') {
    $hero_action_text = 'View Seller Status';
    $hero_action_type = 'link';
    $hero_action_target = 'apply_seller.php';

    $sell_nav_type = 'link';
    $sell_nav_target = 'apply_seller.php';

} elseif ($seller_status === 'rejected') {
    $hero_action_text = 'View Seller Status';
    $hero_action_type = 'link';
    $hero_action_target = 'apply_seller.php';

    $sell_nav_type = 'link';
    $sell_nav_target = 'apply_seller.php';

} elseif ($seller_status === 'suspended') {
    $hero_action_text = 'Selling Locked';
    $hero_action_type = 'link';
    $hero_action_target = 'apply_seller.php';
    $hero_action_class = 'locked';

    $sell_nav_type = 'link';
    $sell_nav_target = 'apply_seller.php';
    $sell_nav_locked = true;
}

$seller_status_action_text = 'Start Selling';
$seller_status_action_link = 'apply_seller.php';

if ($seller_status === 'approved') {
    $seller_status_action_text = 'Open Seller Hub';
    $seller_status_action_link = 'seller_page.php';
} elseif ($seller_status === 'pending') {
    $seller_status_action_text = 'View Application';
    $seller_status_action_link = 'apply_seller.php';
} elseif ($seller_status === 'rejected') {
    $seller_status_action_text = 'Re-Apply';
    $seller_status_action_link = 'apply_seller.php';
} elseif ($seller_status === 'suspended') {
    $seller_status_action_text = 'View Status';
    $seller_status_action_link = 'apply_seller.php';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard — LocalHustle</title>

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
  --gold-soft: #fdf4df;
  --blue-soft: #eef4ff;
  --blue-text: #2d5bba;
  --red-soft: #fdeaea;
  --red-text: #b94141;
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

/* APP SHELL */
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

/* TOP NAV */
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

/* UTILITY BAR */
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

.icon-badge {
  position: absolute;
  top: -2px;
  right: -1px;
  min-width: 24px;
  height: 24px;
  padding: 0 6px;
  border-radius: 999px;
  background: var(--green-accent);
  color: var(--green-deep);
  font-size: 11px;
  font-weight: 800;
  display: flex;
  align-items: center;
  justify-content: center;
}

/* AVATAR */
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

/* DROPDOWNS */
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

/* NOTIFS */
.notif-item {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 12px 10px;
  border-radius: 16px;
  text-decoration: none;
  color: var(--text-main);
  transition: background 0.18s ease, transform 0.18s ease;
}

.notif-item:hover {
  background: var(--cream-soft);
  transform: translateX(2px);
}

.notif-item.unread {
  background: rgba(34,197,94,0.06);
}

.notif-item.unread strong {
  font-weight: 800;
}

.notif-dot {
  width: 10px;
  height: 10px;
  border-radius: 50%;
  margin-top: 6px;
  flex-shrink: 0;
}

.notif-dot.green {
  background: var(--green-accent);
}

.notif-dot.gold {
  background: var(--gold);
}

.notif-dot.blue {
  background: #60a5fa;
}

.notif-content strong {
  display: block;
  font-size: 13px;
  color: var(--text-main);
}

.notif-content span {
  display: block;
  font-size: 12px;
  color: var(--text-soft);
  margin-top: 2px;
  line-height: 1.5;
}

.notif-time {
  display: inline-block;
  margin-top: 6px;
  font-size: 11px;
  font-weight: 700;
  color: var(--text-faint);
}

.dropdown-footer {
  display: flex;
  gap: 8px;
  margin-top: 10px;
  padding-top: 12px;
  border-top: 1px solid rgba(23,32,24,0.08);
}

.dropdown-link {
  flex: 1;
  text-align: center;
  text-decoration: none;
  font-size: 12.5px;
  font-weight: 700;
  color: var(--green-deep);
  padding: 10px 12px;
  border-radius: 14px;
  background: var(--cream-soft);
  transition: background 0.18s ease, transform 0.18s ease;
}

.dropdown-link:hover {
  background: #f3eee5;
  transform: translateY(-1px);
}




/* MAIN CONTENT */
.page-body {
  padding: 28px;
}

.dashboard-grid {
  display: grid;
  gap: 22px;
  animation: pageEnter 0.34s ease;

}

/* HERO */
.hero-card {
  background: linear-gradient(135deg, #dbeafe 0%, #f7efd9 100%);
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
  background: rgba(255,255,255,0.28);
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
}

.primary-btn,
.secondary-btn {
  text-decoration: none;
  border-radius: 999px;
  padding: 13px 20px;
  font-size: 13px;
  font-weight: 700;
  transition: background 0.18s ease, color 0.18s ease, transform 0.18s ease, border-color 0.18s ease;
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

.primary-btn.locked {
  background: rgba(0,0,0,0.25);
  color: #fff;
  cursor: pointer;
}

.primary-btn.locked:hover {
  background: rgba(0,0,0,0.35);
}

.secondary-btn {
  background: rgba(255,255,255,0.58);
  color: var(--text-main);
  border: 1px solid rgba(23,32,24,0.08);
}

.secondary-btn:hover {
  background: rgba(255,255,255,0.88);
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
}

.status-chip.approved {
  background: rgba(34,197,94,0.12);
  color: #15803d;
}

.status-chip.pending {
  background: rgba(212,168,71,0.16);
  color: #a16207;
}

.status-chip.rejected,
.status-chip.suspended {
  background: rgba(205,76,76,0.12);
  color: #b94141;
}

.status-chip.none {
  background: rgba(59,130,246,0.12);
  color: #2563eb;
}

/* SUMMARY CARDS */
.summary-grid {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 18px;
}

.summary-grid.buyer {
  grid-template-columns: repeat(3, 1fr);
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

/* TWO COLUMN BODY */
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

/* CLOCK plus yung CALENDAR */
.time-card {
  display: grid;
  grid-template-columns: 150px 1fr;
  align-items: center;
  gap: 22px;
}

.clock-wrap {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 160px;
  border-radius: 24px;
  background: linear-gradient(
    180deg,
    rgba(240, 236, 226, 0.8),
    rgba(255, 255, 255, 0.95)
  );
  border: 1px solid rgba(23,32,24,0.08);
  box-shadow: inset 0 1px 2px rgba(0,0,0,0.04);
  padding: 6px;
}

.analog-clock {
  width: 118px;
  height: 118px;
  border-radius: 50%;
  background: rgba(255,255,255,0.65);
  border: 1px solid rgba(23,32,24,0.08);
  position: relative;
}

.clock-center {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--green-accent);
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  z-index: 4;
}

.clock-hand {
  position: absolute;
  left: 50%;
  bottom: 50%;
  transform-origin: bottom center;
  transform: translateX(-50%) rotate(0deg);
  border-radius: 999px;
}

.clock-hand.hour {
  width: 4px;
  height: 24px;
  background: var(--text-main);
  z-index: 3;
}

.clock-hand.minute {
  width: 3px;
  height: 34px;
  background: #374151;
  z-index: 2;
}

.clock-hand.second {
  width: 2px;
  height: 40px;
  background: #4f46e5;
  z-index: 1;
}

.clock-mark {
  position: absolute;
  background: rgba(23,32,24,0.18);
  border-radius: 999px;
}

.clock-mark.twelve,
.clock-mark.six {
  width: 2px;
  height: 10px;
  left: 50%;
  transform: translateX(-50%);
}

.clock-mark.twelve {
  top: 10px;
}

.clock-mark.six {
  bottom: 10px;
}

.clock-mark.three,
.clock-mark.nine {
  width: 10px;
  height: 2px;
  top: 50%;
  transform: translateY(-50%);
}

.clock-mark.three {
  right: 10px;
}

.clock-mark.nine {
  left: 10px;
}

.time-info {
  display: flex;
  flex-direction: column;
  justify-content: center;
  gap: 4px;
  min-height: 150px;
}

.time-day {
  font-size: 15px;
  font-weight: 800;
  letter-spacing: 1.5px;
  text-transform: uppercase;
  color: var(--green-deep);
}

.time-value {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 54px;
  line-height: 0.95;
  color: var(--text-main);
  letter-spacing: 1px;
  margin: 4px 0;
}

.time-date {
  font-size: 14px;
  color: var(--text-soft);
  font-weight: 600;
}

/* SELLER STATUS */
.seller-status-box {
  border-radius: 22px;
  padding: 20px;
  background: linear-gradient(135deg, rgba(34,197,94,0.10), rgba(255,255,255,0.92));
  border: 1px solid rgba(34,197,94,0.10);
}

.seller-status-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.seller-status-label {
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 1.2px;
  text-transform: uppercase;
  color: var(--text-faint);
}

.seller-status-pill {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 9px 12px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 700;
}

.seller-status-pill.approved {
  background: rgba(34,197,94,0.12);
  color: #15803d;
}

.seller-status-pill.pending {
  background: rgba(212,168,71,0.16);
  color: #a16207;
}

.seller-status-pill.rejected,
.seller-status-pill.suspended {
  background: rgba(205,76,76,0.12);
  color: #b94141;
}

.seller-status-pill.none {
  background: rgba(59,130,246,0.12);
  color: #2563eb;
}

.seller-status-title {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 28px;
  letter-spacing: 1px;
  color: var(--text-main);
  margin-top: 16px;
  line-height: 1;
}

.seller-status-text {
  font-size: 14px;
  line-height: 1.7;
  color: var(--text-soft);
  margin-top: 10px;
}

.seller-status-action {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  margin-top: 16px;
  text-decoration: none;
  background: #123f0f;
  color: #fff;
  padding: 12px 16px;
  border-radius: 999px;
  font-size: 13px;
  font-weight: 700;
  transition: background 0.18s ease, transform 0.18s ease;
}

.seller-status-action:hover {
  background: #185617;
  transform: translateY(-1px);
}

/* SUGGESTED */
.suggested-list {
  display: grid;
  gap: 12px;
}

.suggested-item {
  display: grid;
  grid-template-columns: 62px 1fr;
  gap: 12px;
  align-items: center;
  padding: 12px;
  border-radius: 18px;
  background: rgba(245,240,232,0.45);
  border: 1px solid rgba(23,32,24,0.05);
  transition: background 0.18s ease, transform 0.18s ease, border-color 0.18s ease;
}

.suggested-item:hover {
  background: rgba(34,197,94,0.08);
  border-color: rgba(34,197,94,0.14);
  transform: translateY(-1px);
}

.suggested-thumb {
  width: 62px;
  height: 62px;
  border-radius: 16px;
  background: linear-gradient(135deg, #dbeafe, #f7efd9);
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--green-mid);
  font-size: 22px;
}

.suggested-name {
  font-size: 14px;
  font-weight: 700;
  color: var(--text-main);
  line-height: 1.4;
}

.suggested-meta {
  margin-top: 4px;
  font-size: 12px;
  color: var(--text-soft);
}

.suggested-price {
  margin-top: 6px;
  font-size: 13px;
  font-weight: 800;
  color: var(--green-deep);
}



/* LOGOUT MODAL */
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
  background: var(--red-soft);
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

/* Seller Modal */

.modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0,0,0,0.35);
  display: flex;
  align-items: center;
  justify-content: center;
  opacity: 0;
  pointer-events: none;
  transition: opacity 0.2s ease;
  z-index: 1000;
}

.modal-overlay.active {
  opacity: 1;
  pointer-events: all;
}

.modal-box {
  background: #fff;
  border-radius: 20px;
  padding: 26px;
  width: 90%;
  max-width: 380px;
  box-shadow: 0 20px 50px rgba(0,0,0,0.15);
}

.modal-title {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 26px;
  letter-spacing: 1px;
  color: var(--text-main);
}

.modal-text {
  margin-top: 10px;
  font-size: 14px;
  color: var(--text-soft);
  line-height: 1.6;
}

.modal-actions {
  display: flex;
  gap: 10px;
  margin-top: 18px;
}

.modal-primary {
  flex: 1;
  text-align: center;
  background: #123f0f;
  color: #fff;
  padding: 11px;
  border-radius: 999px;
  text-decoration: none;
  font-size: 13px;
  font-weight: 700;
}

.modal-primary:hover {
  background: #185617;
}

.modal-secondary {
  flex: 1;
  border: none;
  background: rgba(0,0,0,0.05);
  border-radius: 999px;
  font-size: 13px;
  font-weight: 700;
  cursor: pointer;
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

  .summary-grid,
  .summary-grid.buyer {
    grid-template-columns: repeat(2, 1fr);
  }

  .content-grid {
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

  .summary-grid,
  .summary-grid.buyer {
    grid-template-columns: 1fr;
  }

  .logout-actions {
    flex-direction: column;
  }

  .time-card {
    grid-template-columns: 1fr;
    gap: 16px;
  }

  .clock-wrap,
  .time-info {
    min-height: auto;
  }

  .clock-wrap {
    padding: 18px;
    width: 100%;
  }

  .time-value {
    font-size: 42px;
  }
}
</style>
</head>
<body>

<!--logout modal-->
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

<!--Seller modal-->
<div class="modal-overlay" id="sellerModal">
  <div class="modal-box">
    <div class="modal-title">Start Selling on LocalHustle</div>

    <div class="modal-text">
      You’re currently using a buyer account. To start selling, you’ll need to apply and get approved as a seller.
    </div>

    <div class="modal-actions">
      <a href="apply_seller.php" class="modal-primary">Apply Now</a>
      <button class="modal-secondary" id="closeSellerModal">Cancel</button>
    </div>
  </div>
</div>

<div class="app-shell">

  <!-- TOP NAV -->
  <header class="top-nav">
    <div class="nav-side nav-side-left">
      <a href="index.php" class="brand">
        <img src="Images/Branding/Logo-Dark_Green.png" alt="LocalHustle Logo" class="brand-mark">
        <span class="brand-text">Local<span>Hustle</span></span>
      </a>
    </div>

    <div class="nav-center">
      <nav class="main-nav">
        <a href="user_dashboard.php" class="active">Dashboard</a>
        <a href="#">Orders</a>
        <a href="#">Messages</a>
        <a href="#">Feed</a>
        <a href="saved.php">Saved</a>
        <?php if ($sell_nav_type === 'link'): ?>
          <a href="<?= htmlspecialchars($sell_nav_target) ?>">
            <?= $sell_nav_locked ? '<i class="fa-solid fa-lock"></i> ' : '' ?>Sell
          </a>
        <?php elseif ($sell_nav_type === 'jump'): ?>
          <a href="<?= htmlspecialchars($sell_nav_target) ?>">
            <?= $sell_nav_locked ? '<i class="fa-solid fa-lock"></i> ' : '' ?>Sell
          </a>
        <?php else: ?>
          <a href="#" id="openSellerModalNav">Sell</a>
        <?php endif; ?>
      </nav>
    </div>

    <div class="nav-side nav-side-right">
      <div class="utility-bar">
        <button class="icon-btn" type="button" id="notifBtn" title="Notifications">
          <i class="fa-regular fa-bell"></i>
          <?php if ($user_notif_count > 0): ?>
            <span class="icon-badge"><?= $user_notif_count ?></span>
          <?php endif; ?>
        </button>

        <a href="index.php" class="icon-btn" title="Marketplace">
          <i class="fa-solid fa-store"></i>
        </a>

        <div class="avatar-wrap">
          <button class="avatar-btn" type="button" id="avatarBtn">
            <?php if (!empty($profile_image_path) && file_exists(__DIR__ . '/' . $profile_image_path)): ?>
              <img src="<?= htmlspecialchars($profile_image_path) ?>" alt="Profile" class="avatar-circle avatar-image">
            <?php else: ?>
              <div class="avatar-circle"><?= htmlspecialchars($avatar_text) ?></div>
            <?php endif; ?>
            <div class="avatar-name"><?= htmlspecialchars($user_name) ?></div>
            <div class="avatar-caret"><i class="fa-solid fa-chevron-down"></i></div>
          </button>

          <div class="dropdown-panel" id="avatarPanel">
            <div class="dropdown-title">My Account</div>

            <div class="dropdown-profile-head">
              <?php if (!empty($profile_image_path) && file_exists(__DIR__ . '/' . $profile_image_path)): ?>
                <img src="<?= htmlspecialchars($profile_image_path) ?>" alt="Profile" class="dropdown-profile-avatar dropdown-profile-image">
              <?php else: ?>
                <div class="dropdown-profile-avatar"><?= htmlspecialchars($avatar_text) ?></div>
              <?php endif; ?>
              <div>
                <div class="dropdown-profile-name"><?= htmlspecialchars($user_name) ?></div>
                <div class="dropdown-profile-sub">
                  <?php
                    if ($seller_status === 'approved') echo 'Verified Seller';
                    elseif ($seller_status === 'pending') echo 'Seller Application Pending';
                    elseif ($seller_status === 'rejected') echo 'Seller Application Rejected';
                    elseif ($seller_status === 'suspended') echo 'Seller Access Suspended';
                    else echo 'Buyer Account';
                  ?>
                </div>
              </div>
            </div>

            <a href="profile.php" class="dropdown-item">
              <i class="fa-regular fa-circle-user"></i>
              <div>
                <strong>Profile</strong>
                <span>View and manage your account</span>
              </div>
            </a>

            <a href="#" class="dropdown-item">
              <i class="fa-solid fa-gear"></i>
              <div>
                <strong>Settings</strong>
                <span>Preferences and account options</span>
              </div>
            </a>

            <button type="button" class="dropdown-item logout-item" id="logoutBtn" style="width:100%;border:none;background:none;text-align:left;">
              <i class="fa-solid fa-right-from-bracket"></i>
              <div>
                <strong>Logout</strong>
                <span>Sign out of LocalHustle</span>
              </div>
            </button>
          </div>
        </div>

        <div class="dropdown-panel" id="notifPanel" style="right: 110px;">
          <div class="dropdown-title">Notifications</div>

          <?php if (!empty($user_notifications)): ?>
            <?php foreach ($user_notifications as $item): ?>
              <?php
                $type = strtolower(trim((string) ($item['TYPE'] ?? '')));
                $dot_class = 'blue';

                if (in_array($type, ['seller_approved'])) {
                    $dot_class = 'green';
                } elseif (in_array($type, ['seller_rejected', 'seller_suspended'])) {
                    $dot_class = 'gold';
                }
              ?>
              <a href="<?= htmlspecialchars($item['LINK']) ?>"
                class="notif-item <?= !empty($item['IS_READ']) ? '' : 'unread' ?>"
                data-id="<?= (int) $item['NOTIF_ID'] ?>">
                <div class="notif-dot <?= $dot_class ?>"></div>
                <div class="notif-content">
                  <strong><?= htmlspecialchars($item['MESSAGE']) ?></strong>
                  <div class="notif-time"><?= htmlspecialchars(timeAgo($item['CREATED_AT'])) ?></div>
                </div>
              </a>
            <?php endforeach; ?>
          <?php else: ?>
            <div class="notif-item" style="pointer-events:none; transform:none;">
              <div class="notif-dot blue"></div>
              <div class="notif-content">
                <strong>No notifications yet</strong>
                <span>Seller updates and future account alerts will appear here.</span>
              </div>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </header>

  <main class="page-body">
    <div class="dashboard-grid">

      <!-- HERO / WELCOME SECTION -->
      <section class="hero-card">
          <div class="hero-left">
            <div class="hero-badge">
              <i class="fa-solid fa-display"></i>
              Dashboard
            </div>

            <h1 class="hero-title">Your LocalHustle Dashboard</h1>

            <p class="hero-text">
              Manage your account, keep up with activity, and move through your LocalHustle experience with ease — whether you're here to browse, save, chat, or start selling.
            </p>

            <div class="hero-user">
              @<?= htmlspecialchars($user_name) ?>
            </div>

            <div class="hero-actions">
              <?php if ($hero_action_type === 'link'): ?>

                <a href="<?= htmlspecialchars($hero_action_target) ?>" class="primary-btn <?= $hero_action_class ?>">
                  <?= htmlspecialchars($hero_action_text) ?>
                </a>

              <?php elseif ($hero_action_type === 'jump'): ?>

                <a href="<?= htmlspecialchars($hero_action_target) ?>" class="primary-btn <?= $hero_action_class ?>">
                  <?= htmlspecialchars($hero_action_text) ?>
                </a>

              <?php else: ?>

                <button type="button" class="primary-btn <?= $hero_action_class ?>" id="openSellerModal">
                  <?= htmlspecialchars($hero_action_text) ?>
                </button>

              <?php endif; ?>

              <a href="index.php" class="secondary-btn">Go to Marketplace</a>
            </div>
          </div>

          <div>
            <?php if ($seller_status === 'approved'): ?>
              <div class="status-chip approved"><i class="fa-solid fa-circle-check"></i> Verified Seller</div>
            <?php elseif ($seller_status === 'pending'): ?>
              <div class="status-chip pending"><i class="fa-solid fa-hourglass-half"></i> Seller Application Pending</div>
            <?php elseif ($seller_status === 'rejected'): ?>
              <div class="status-chip rejected"><i class="fa-solid fa-file-xmark"></i> Seller Application Rejected</div>
            <?php elseif ($seller_status === 'suspended'): ?>
              <div class="status-chip suspended"><i class="fa-solid fa-ban"></i> Seller Access Suspended</div>
            <?php else: ?>
              <div class="status-chip none"><i class="fa-solid fa-user"></i> Buyer Account</div>
            <?php endif; ?>
          </div>
      </section>

      <!-- SUMMARY CARDS -->
      <section class="summary-grid <?= $is_seller ? '' : 'buyer' ?>">
        <div class="summary-card">
          <div class="summary-top">
            <div class="summary-label">Orders</div>
            <div class="summary-icon"><i class="fa-solid fa-box-open"></i></div>
          </div>
          <div class="summary-value">3</div>
          <div class="summary-meta">Your recent purchases snapshot</div>
        </div>

        <div class="summary-card">
          <div class="summary-top">
            <div class="summary-label">Messages</div>
            <div class="summary-icon"><i class="fa-regular fa-envelope"></i></div>
          </div>
          <div class="summary-value">4</div>
          <div class="summary-meta">Recent conversations and updates</div>
        </div>

        <div class="summary-card">
          <div class="summary-top">
            <div class="summary-label">Saved</div>
            <div class="summary-icon"><i class="fa-regular fa-bookmark"></i></div>
          </div>
          <div class="summary-value">6</div>
          <div class="summary-meta">Items you want to revisit later</div>
        </div>

        <?php if ($is_seller): ?>
        <div class="summary-card">
          <div class="summary-top">
            <div class="summary-label">Listings</div>
            <div class="summary-icon"><i class="fa-solid fa-tag"></i></div>
          </div>
          <div class="summary-value"><?= number_format($active_listing_count) ?></div>
          <div class="summary-meta">A quick view of your seller activity</div>
        </div>
        <?php endif; ?>
      </section>

      <!-- TWO COLUMN BODY -->
      <section class="content-grid">

        <div class="stack">
          <div class="section-card">
            <div class="section-head">
              <div>
                <div class="section-title">Recent Orders</div>
                <div class="section-sub">Latest activity from your marketplace purchases</div>
              </div>
              <a href="#" class="section-link">View all</a>
            </div>

            <div class="placeholder-box">
              <i class="fa-solid fa-box-open"></i>
              <div>Your recent order entries will appear here once your marketplace order flow is connected.</div>
            </div>
          </div>

          <div class="section-card">
            <div class="section-head">
              <div>
                <div class="section-title">Recent Activity</div>
                <div class="section-sub">A broader look at your latest platform interactions</div>
              </div>
              <a href="#" class="section-link">Open feed</a>
            </div>

            <div class="placeholder-box">
              <i class="fa-solid fa-globe"></i>
              <div>Feed interactions, listing activity, and account events can be surfaced here later.</div>
            </div>
          </div>
        </div>

        <div class="stack">
          <div class="section-card">
            <div class="section-head">
              <div>
                <div class="section-title">Calendar & Time</div>
              </div>
            </div>

            <div class="time-card">
              <div class="clock-wrap">
                <div class="analog-clock">
                  <div class="clock-mark twelve"></div>
                  <div class="clock-mark three"></div>
                  <div class="clock-mark six"></div>
                  <div class="clock-mark nine"></div>

                  <div class="clock-hand hour" id="hourHand"></div>
                  <div class="clock-hand minute" id="minuteHand"></div>
                  <div class="clock-hand second" id="secondHand"></div>
                  <div class="clock-center"></div>
                </div>
              </div>

              <div class="time-info">
                <div class="time-day" id="timeDay">Monday</div>
                <div class="time-value" id="timeValue">12:20 PM</div>
                <div class="time-date" id="timeDate">July 11, 2021</div>
              </div>
            </div>
          </div>

          <div class="section-card" id="sellerStatusBlock">
            <div class="section-head">
              <div>
                <div class="section-title">Seller Status</div>
                <div class="section-sub">Your current seller journey on LocalHustle</div>
              </div>
            </div>

            <div class="seller-status-box">
              <div class="seller-status-top">
                <div class="seller-status-label">Status Overview</div>

                <?php if ($seller_status === 'approved'): ?>
                  <div class="seller-status-pill approved"><i class="fa-solid fa-circle-check"></i> Verified</div>
                <?php elseif ($seller_status === 'pending'): ?>
                  <div class="seller-status-pill pending"><i class="fa-solid fa-hourglass-half"></i> Pending</div>
                <?php elseif ($seller_status === 'rejected'): ?>
                  <div class="seller-status-pill rejected"><i class="fa-solid fa-file-xmark"></i> Rejected</div>
                <?php elseif ($seller_status === 'suspended'): ?>
                  <div class="seller-status-pill suspended"><i class="fa-solid fa-ban"></i> Suspended</div>
                <?php else: ?>
                  <div class="seller-status-pill none"><i class="fa-solid fa-user"></i> Buyer</div>
                <?php endif; ?>
              </div>

              <?php if ($seller_status === 'approved'): ?>
                <div class="seller-status-title">You’re Ready to Sell</div>
                <div class="seller-status-text">
                  Your seller access is active. You can now manage listings and continue building your presence on LocalHustle.
                </div>
                <a href="<?= htmlspecialchars($seller_status_action_link) ?>" class="seller-status-action">
                  <i class="fa-solid fa-plus"></i> <?= htmlspecialchars($seller_status_action_text) ?>
                </a>

              <?php elseif ($seller_status === 'pending'): ?>
                <div class="seller-status-title">Application Under Review</div>
                <div class="seller-status-text">
                  Your application is currently being reviewed. We’ll update you once a decision has been made.
                </div>
                <a href="<?= htmlspecialchars($seller_status_action_link) ?>" class="seller-status-action">
                  <i class="fa-solid fa-eye"></i> <?= htmlspecialchars($seller_status_action_text) ?>
                </a>

              <?php elseif ($seller_status === 'rejected'): ?>
                <div class="seller-status-title">Application Not Approved</div>
                <div class="seller-status-text">
                  Your previous seller application was not approved. You may review your status and prepare to apply again.
                </div>
                <a href="<?= htmlspecialchars($seller_status_action_link) ?>" class="seller-status-action">
                  <i class="fa-solid fa-rotate-right"></i> <?= htmlspecialchars($seller_status_action_text) ?>
                </a>

              <?php elseif ($seller_status === 'suspended'): ?>
                <div class="seller-status-title">Seller Access Suspended</div>
                <div class="seller-status-text">
                  Your seller access is currently suspended. Please review your seller status for the next steps.
                </div>
                <a href="<?= htmlspecialchars($seller_status_action_link) ?>" class="seller-status-action">
                  <i class="fa-solid fa-circle-info"></i> <?= htmlspecialchars($seller_status_action_text) ?>
                </a>

              <?php else: ?>
                <div class="seller-status-title">Start Your Seller Journey</div>
                <div class="seller-status-text">
                  You’re currently using a buyer account. Apply to become a seller and start reaching local buyers.
                </div>
                <a href="<?= htmlspecialchars($seller_status_action_link) ?>" class="seller-status-action">
                  <i class="fa-solid fa-hand-holding-dollar"></i> <?= htmlspecialchars($seller_status_action_text) ?>
                </a>
              <?php endif; ?>
            </div>
          </div>

          <div class="section-card">
            <div class="section-head">
              <div>
                <div class="section-title">Suggested For You</div>
                <div class="section-sub">A few picks based on your activity and interests</div>
              </div>
            </div>

            <div class="suggested-list">
              <div class="suggested-item">
                <div class="suggested-thumb"><i class="fa-solid fa-mobile-screen-button"></i></div>
                <div>
                  <div class="suggested-name">Samsung Galaxy A54</div>
                  <div class="suggested-meta">Electronics • Quezon City</div>
                  <div class="suggested-price">₱12,500</div>
                </div>
              </div>

              <div class="suggested-item">
                <div class="suggested-thumb"><i class="fa-solid fa-couch"></i></div>
                <div>
                  <div class="suggested-name">Minimalist Lounge Chair</div>
                  <div class="suggested-meta">Furniture • Pasig</div>
                  <div class="suggested-price">₱3,800</div>
                </div>
              </div>

              <div class="suggested-item">
                <div class="suggested-thumb"><i class="fa-solid fa-headphones"></i></div>
                <div>
                  <div class="suggested-name">Sony WH-1000XM4</div>
                  <div class="suggested-meta">Audio • Makati</div>
                  <div class="suggested-price">₱9,400</div>
                </div>
              </div>
            </div>
          </div>
        </div>

      </section>
    </div>
  </main>
</div>

<script>
const notifBtn = document.getElementById('notifBtn');
const notifPanel = document.getElementById('notifPanel');
const avatarBtn = document.getElementById('avatarBtn');
const avatarPanel = document.getElementById('avatarPanel');
const logoutBtn = document.getElementById('logoutBtn');
const logoutOverlay = document.getElementById('logoutOverlay');
const closeLogoutBtn = document.getElementById('closeLogoutBtn');

function closePanels() {
  notifPanel.classList.remove('show');
  avatarPanel.classList.remove('show');
  avatarBtn.classList.remove('open');
}

notifBtn.addEventListener('click', function (e) {
  e.stopPropagation();
  const isOpen = notifPanel.classList.contains('show');
  closePanels();
  if (!isOpen) {
    notifPanel.classList.add('show');
  }
});

avatarBtn.addEventListener('click', function (e) {
  e.stopPropagation();
  const isOpen = avatarPanel.classList.contains('show');
  closePanels();
  if (!isOpen) {
    avatarPanel.classList.add('show');
    avatarBtn.classList.add('open');
  }
});

document.addEventListener('click', function () {
  closePanels();
});

notifPanel.addEventListener('click', function (e) {
  e.stopPropagation();
});

avatarPanel.addEventListener('click', function (e) {
  e.stopPropagation();
});

logoutBtn.addEventListener('click', function () {
  avatarPanel.classList.remove('show');
  avatarBtn.classList.remove('open');
  logoutOverlay.classList.add('show');
});

closeLogoutBtn.addEventListener('click', function () {
  logoutOverlay.classList.remove('show');
});

logoutOverlay.addEventListener('click', function (e) {
  if (e.target === logoutOverlay) {
    logoutOverlay.classList.remove('show');
  }
});

document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape') {
    closePanels();
    logoutOverlay.classList.remove('show');
  }
});

function updateClock() {
  const now = new Date();

  const hours = now.getHours();
  const minutes = now.getMinutes();
  const seconds = now.getSeconds();

  const hourHand = document.getElementById('hourHand');
  const minuteHand = document.getElementById('minuteHand');
  const secondHand = document.getElementById('secondHand');

  const hourDeg = (hours % 12) * 30 + minutes * 0.5;
  const minuteDeg = minutes * 6 + seconds * 0.1;
  const secondDeg = seconds * 6;

  hourHand.style.transform = `translateX(-50%) rotate(${hourDeg}deg)`;
  minuteHand.style.transform = `translateX(-50%) rotate(${minuteDeg}deg)`;
  secondHand.style.transform = `translateX(-50%) rotate(${secondDeg}deg)`;

  const dayText = now.toLocaleDateString('en-US', { weekday: 'long' });
  const timeText = now.toLocaleTimeString('en-US', {
    hour: 'numeric',
    minute: '2-digit',
    hour12: true
  });
  const dateText = now.toLocaleDateString('en-US', {
    month: 'long',
    day: 'numeric',
    year: 'numeric'
  });

  document.getElementById('timeDay').textContent = dayText;
  document.getElementById('timeValue').textContent = timeText;
  document.getElementById('timeDate').textContent = dateText;
}

updateClock();
setInterval(updateClock, 1000);

const sellerModal = document.getElementById('sellerModal');
const openSellerModal = document.getElementById('openSellerModal');
const openSellerModalNav = document.getElementById('openSellerModalNav');
const closeSellerModal = document.getElementById('closeSellerModal');

if (openSellerModal) {
  openSellerModal.addEventListener('click', () => {
    sellerModal.classList.add('active');
  });
}

if (openSellerModalNav) {
  openSellerModalNav.addEventListener('click', (e) => {
    e.preventDefault();
    sellerModal.classList.add('active');
  });
}

if (closeSellerModal) {
  closeSellerModal.addEventListener('click', () => {
    sellerModal.classList.remove('active');
  });
}

sellerModal.addEventListener('click', (e) => {
  if (e.target === sellerModal) {
    sellerModal.classList.remove('active');
  }
});

document.querySelectorAll('.notif-item[data-id]').forEach(function (item) {
  item.addEventListener('click', function (e) {
    e.preventDefault();

    const id = this.dataset.id;
    const targetUrl = this.getAttribute('href');

    fetch('mark_user_notification_read.php', {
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
