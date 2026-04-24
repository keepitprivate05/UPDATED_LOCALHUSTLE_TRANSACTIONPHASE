<?php

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>SuperAdmin Dashboard — Local Hustle</title>

<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=DM+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">

<style>
:root {
  --green-deep:     #0d3320;
  --green-mid:      #1a6b38;
  --green-accent:   #22c55e;
  --cream:          #f5f0e8;
  --cream-deeper:   #dfd7c8;
  --text-main:      #1a2e20;
  --text-muted:     #4a5e50;
  --reddish:        #cd4c4c;

  /* super admin specific shades para magmukhang exec */
  --sa-canvas:      #2e4a3a;
  --sa-topbar:      #3d5c4a;
  --sa-card:        #ffffff;
  --sa-card-border: #d4d0c8;
  --sa-slot:        #cdd4cf;

  --sidebar-w: 240px;
  --topbar-h:  64px;
}

html, body {
  height: 100%;
  overflow: hidden;
}

* {
  margin: 0;
  padding: 0;
  box-sizing: border-box;
  font-family: 'DM Sans', sans-serif;
}

body {
  background: var(--sa-canvas);
  color: var(--text-main);
}

/*  Layout ya */
.layout {
  display: grid;
  grid-template-columns: var(--sidebar-w) 1fr;
  grid-template-rows: var(--topbar-h) 1fr;
  height: 100vh;
}

/* CSS block for sidebarrr */
.sidebar {
  grid-column: 1;
  grid-row: 1 / -1;
  height: 100vh;
  overflow-y: auto;
  background: linear-gradient(to bottom, #0d3320, #0a2718);
  border-right: 1px solid rgba(34,197,94,0.12);
  display: flex;
  flex-direction: column;
}

.sidebar-logo {
  padding: 20px 24px;
  border-bottom: 1px solid rgba(34,197,94,0.12);
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.sidebar-logoText {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 22px;
  letter-spacing: 2px;
  color: var(--cream);
}

.sidebar-logoText span {
  color: var(--green-accent);
  font-family: 'Bebas Neue', sans-serif;
}

/* white/ghost tag so it reads above admin and user */
.superadmin-tag {
  background: rgba(0,0,0,0.15);
  border: 1px solid rgba(255,255,255,0.25);
  color: #ffffff;
  font-size: 9px;
  font-weight: 700;
  letter-spacing: 1.5px;
  text-transform: uppercase;
  padding: 3px 8px;
  border-radius: 2px;
}

.vertNav { padding-top: 10px; }

.vertNav-section { padding: 22px 18px 12px; }

.vertNav-label {
  font-size: 9px;
  font-weight: 700;
  letter-spacing: 2px;
  text-transform: uppercase;
  color: rgba(245,240,232,0.35);
  margin-bottom: 10px;
  padding-left: 6px;
}

.vertNav-item {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 12px;
  border-radius: 6px;
  text-decoration: none;
  font-size: 14px;
  color: rgba(245,240,232,0.6);
  transition: all 0.2s ease;
  margin-bottom: 4px;
}

.vertNav-item:hover {
  background: rgba(34,197,94,0.12);
  color: var(--cream);
}

/* white accent active item to diff from admin green */
.vertNav-itemActive {
  background: rgba(255,255,255,0.1);
  color: #ffffff;
  border-left: 2px solid rgba(255,255,255,0.6);
  padding-left: 10px;
}

.vertNav-icon {
  width: 18px;
  text-align: center;
  font-size: 15px;
}

/* Topbars */
.topbar {
  grid-column: 2;
  grid-row: 1;
  height: var(--topbar-h);
  position: sticky;
  top: 0;
  z-index: 50;
  background: var(--sa-topbar);
  border-bottom: 1px solid rgba(0,0,0,0.15);
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0 28px;
  box-shadow: 0 1px 8px rgba(0,0,0,0.15);
}

.topleft-block { display: flex; align-items: center; }

.top-titleBlock { display: flex; flex-direction: column; }

.top-pageTitle {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 22px;
  letter-spacing: 2px;
  color: var(--cream);
}

.top-crumb {
  font-size: 12px;
  color: rgba(245,240,232,0.6);
}

/* breadcrumb uli */
.top-crumb span {
  color: var(--green-accent);
  font-weight: 600;
}

.topright-block {
  display: flex;
  align-items: center;
  gap: 10px;
}

/* search bar */
.topbar-search {
  background: rgba(0,0,0,0.15);
  border: 1.5px solid rgba(255,255,255,0.15);
  border-radius: 8px;
  padding: 9px 14px;
  color: var(--cream);
  font-size: 13px;
  outline: none;
  width: 220px;
  transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.topbar-search::placeholder { 
  color: rgba(245,240,232,0.5); 
}

.topbar-search:focus {
  border-color: var(--green-accent);
  box-shadow: 0 0 0 3px rgba(34,197,94,0.15);
}

/*  buttons grouped sa isang pill */
.topBtnGroup {
  display: flex;
  align-items: center;
  gap: 4px;
  background: rgba(0,0,0,0.15);
  border: 1.5px solid rgba(255,255,255,0.15);
  border-radius: 8px;
  padding: 4px 6px;
}

.topBtn {
  background: transparent;
  border: none;
  border-radius: 6px;
  padding: 5px 8px;
  cursor: pointer;
  font-size: 15px;
  color: rgba(245,240,232,0.7);
  transition: all 0.18s ease;
  line-height: 1;
}

.topBtn:hover {
  background: rgba(34,197,94,0.15);
  color: var(--green-accent);
}

/* date chip  */
.topDate {
  font-size: 11.5px;
  font-family: monospace;
  color: rgba(245,240,232,0.7);
  background: rgba(0,0,0,0.15);
  border: 1.5px solid rgba(255,255,255,0.15);
  border-radius: 8px;
  padding: 9px 14px;
  white-space: nowrap;
}

/* Main content areaa */
.main {
  grid-column: 2;
  grid-row: 2;
  overflow-y: auto;
  background: var(--sa-canvas);
  padding: 30px;
}

.dashContainer {
  display: flex;
  flex-direction: column;
  gap: 24px;
  max-width: 1200px;
}

/* mga stat cards */
.dashStatsRow {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 16px;
}

.dashStatCard {
  background: var(--sa-card);
  border: 1.5px solid var(--sa-card-border);
  border-radius: 12px;
  padding: 22px 22px 18px;
  transition: all 0.22s ease;
  box-shadow: 0 2px 10px rgba(0,0,0,0.2);
  position: relative;
  overflow: hidden;
}

/* green accent line on hover */
.dashStatCard::before {
  content: '';
  position: absolute;
  top: 0; left: 0; right: 0;
  height: 3px;
  background: linear-gradient(90deg, var(--green-accent), transparent);
  border-radius: 12px 12px 0 0;
  opacity: 0;
  transition: opacity 0.2s;
}

.dashStatCard:hover {
  border-color: rgba(34,197,94,0.4);
  transform: translateY(-2px);
  box-shadow: 0 8px 22px rgba(0,0,0,0.25);
}

.dashStatCard:hover::before { opacity: 1; }

.dashStatTop {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 14px;
}

.dashStatLabel {
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 1.5px;
  text-transform: uppercase;
  color: var(--reddish);
}

.dashStatIcon {
  font-size: 20px;
  width: 38px; 
  height: 38px;
  background: rgba(34,197,94,0.08);
  border-radius: 8px;
  display: flex; 
  align-items: center; 
  justify-content: center;
  border: 1.5px solid var(--cream-deeper);
}

.dashStatValue {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 40px;
  letter-spacing: 1px;
  color: var(--text-main);
  line-height: 1;
  margin-bottom: 8px;
}

.dashStatMeta { 
  font-size: 12px; 
  font-weight: 500; 
}

.dashMetaUp   { 
  color: var(--green-mid); 
}
.dashMetaDown { 
  color: #dc2626; 
}

/* mga panels */
.dashPanelsRow {
  display: grid;
  grid-template-columns: 2fr 1fr;
  gap: 16px;
}

.dashPanel {
  background: var(--sa-card);
  border: 1.5px solid var(--sa-card-border);
  border-radius: 12px;
  padding: 24px;
  box-shadow: 0 2px 10px rgba(0,0,0,0.2);
  transition: all 0.22s ease;
  display: flex;
  flex-direction: column;
}

.dashPanel:hover {
  border-color: rgba(34,197,94,0.35);
  box-shadow: 0 8px 22px rgba(0,0,0,0.25);
  transform: translateY(-2px);
}

.dashPanelHeader {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  margin-bottom: 20px;
}

.dashPanelTitle {
  font-family: 'Bebas Neue', sans-serif;
  font-size: 20px;
  letter-spacing: 1.5px;
  color: var(--text-main);
}

.dashPanelSub {
  font-size: 12px;
  color: var(--text-muted);
  margin-top: 2px;
}

.dashPanelBody { flex: 1; }

/* mga filter buttongs */
.dashFilterGroup { display: flex; gap: 5px; }

.dashFilterBtn {
  background: var(--cream);
  border: 1.5px solid var(--cream-deeper);
  color: var(--text-muted);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 1px;
  padding: 6px 12px;
  border-radius: 6px;
  cursor: pointer;
  transition: all 0.2s ease;
}

.dashFilterBtn:hover {
  background: #edf7f0;
  border-color: rgba(34,197,94,0.35);
  color: var(--green-mid);
}

.dashFilterActive {
  background: var(--green-deep);
  color: var(--cream);
  border-color: var(--green-deep);
  box-shadow: 0 2px 8px rgba(13,51,32,0.2);
}

.dashFilterActive:hover {
  background: var(--green-mid);
  border-color: var(--green-mid);
  color: var(--cream);
}

/* system status rows inside the panel */
.statusList {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.statusItem {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 11px 14px;
  background: #f7f5f0;
  border: 1.5px solid var(--sa-card-border);
  border-radius: 8px;
}

.statusDot {
  width: 9px;
  height: 9px;
  border-radius: 50%;
  flex-shrink: 0;
}

.dot-green  { background: #22c55e; box-shadow: 0 0 6px rgba(34,197,94,0.5); }
.dot-yellow { background: #f59e0b; box-shadow: 0 0 6px rgba(245,158,11,0.5); }
.dot-red    { background: #ef4444; box-shadow: 0 0 6px rgba(239,68,68,0.5); }

.statusLabel {
  font-weight: 600;
  font-size: 13px;
  color: var(--text-main);
}

.statusDesc {
  font-size: 12px;
  color: var(--text-muted);
  margin-top: 1px;
}

/* placeholder lang for empty charts */
.emptySlot {
  height: 200px;
  background: var(--sa-slot);
  border: 1.5px dashed rgba(255,255,255,0.25);
  border-radius: 8px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--text-muted);
  font-size: 13px;
  letter-spacing: 0.5px;
}
</style>
</head>

<body>

<div class="layout">

<!-- SIDEBAR -->
<aside class="sidebar">

  <div class="sidebar-logo">
    <div class="sidebar-logoText">Local<span>Hustle</span></div>
    <div class="superadmin-tag">Super</div>
  </div>

  <div class="vertNav">

    <!-- overview sect -->
    <div class="vertNav-section">
      <div class="vertNav-label">Overview</div>
      <a href="#" class="vertNav-item vertNav-itemActive">
        <span class="vertNav-icon">📊</span>Dashboard</a>
      <a href="#" class="vertNav-item">
        <span class="vertNav-icon">📈</span>Platform Analytics</a>
      <a href="#" class="vertNav-item">
        <span class="vertNav-icon">💰</span>Revenue</a>
    </div>

    <!-- only super admin can manage other admins -->
    <div class="vertNav-section">
      <div class="vertNav-label">Admin Control</div>
      <a href="#" class="vertNav-item">
        <span class="vertNav-icon">🛡️</span>Manage Admins</a>
      <a href="#" class="vertNav-item">
        <span class="vertNav-icon">🔑</span>Permissions</a>
      <a href="#" class="vertNav-item">
        <span class="vertNav-icon">🧑‍💼</span>All Users</a>
    </div>

    <!-- platform wide content controls -->
    <div class="vertNav-section">
      <div class="vertNav-label">Platform</div>
      <a href="#" class="vertNav-item">
        <span class="vertNav-icon">🛒</span>All Listings</a>
      <a href="#" class="vertNav-item">
        <span class="vertNav-icon">🤝</span>Transactions</a>
      <a href="#" class="vertNav-item">
        <span class="vertNav-icon">🚩</span>Flagged Content</a>
      <a href="#" class="vertNav-item">
        <span class="vertNav-icon">🚫</span>Banned Accounts</a>
    </div>

    <!-- root level system controls -->
    <div class="vertNav-section">
      <div class="vertNav-label">System</div>
      <a href="#" class="vertNav-item">
        <span class="vertNav-icon">🖥️</span>System Health</a>
      <a href="#" class="vertNav-item">
        <span class="vertNav-icon">⚙️</span>Platform Config</a>
      <a href="#" class="vertNav-item">
        <span class="vertNav-icon">📑</span>Audit Logs</a>
          <a href="logout.php" class="vertNav-item">
            <span class="vertNav-icon"><i class="fa-solid fa-right-from-bracket"></i></span>Logout
          </a>
    </div>

  </div>

</aside>

  <!-- TOPBAR -->
  <header class="topbar">
    <div class="topleft-block">
      <div class="top-titleBlock">
        <div class="top-pageTitle">Dashboard</div>
        <div class="top-crumb">LocalHustle / <span>Super Admin Overview</span></div>
      </div>
    </div>

    <div class="topright-block">
      <input type="text" class="topbar-search" name="adsearchInput" id="adsearchInput"
        placeholder="🔍 Search Users / Listings..">

      <!-- bell and settings grouped into one pill -->
      <div class="topBtnGroup">
        <button class="topBtn">🔔</button>
        <button class="topBtn">⚙️</button>
      </div>

      <div class="topDate"><?php echo date("l, F d, Y"); ?></div>
    </div>
  </header>

  <!-- MAIN -->
  <main class="main">
    <div class="dashContainer">

      <!-- STAT CARDS -->
      <div class="dashStatsRow">

        <div class="dashStatCard">
          <div class="dashStatTop">
            <div class="dashStatLabel">Total Platform Revenue</div>
            <div class="dashStatIcon">🌍</div>
          </div>
          <div class="dashStatValue">₱10</div>
          <div class="dashStatMeta dashMetaUp">▲ 0.02% from last month</div>
        </div>

        <div class="dashStatCard">
          <div class="dashStatTop">
            <div class="dashStatLabel">Admin Accounts</div>
            <div class="dashStatIcon">🛡️</div>
          </div>
          <div class="dashStatValue">2</div>
          <div class="dashStatMeta dashMetaUp">▲ 0.01% from last month</div>
        </div>

        <div class="dashStatCard">
          <div class="dashStatTop">
            <div class="dashStatLabel">System Health</div>
            <div class="dashStatIcon">🖥️</div>
          </div>
          <div class="dashStatValue">99%</div>
          <div class="dashStatMeta dashMetaUp">All services operational</div>
        </div>

        <div class="dashStatCard">
          <div class="dashStatTop">
            <div class="dashStatLabel">Critical Reports</div>
            <div class="dashStatIcon">🚨</div>
          </div>
          <div class="dashStatValue">1</div>
          <div class="dashStatMeta dashMetaDown">▲ 1 new today — review needed</div>
        </div>

      </div>

      <!-- PANELS -->
      <div class="dashPanelsRow">

        <!-- system status panel - only makes sense for super admin -->
        <div class="dashPanel">
          <div class="dashPanelHeader">
            <div>
              <div class="dashPanelTitle">System Status</div>
              <div class="dashPanelSub">Live infrastructure overview</div>
            </div>
          </div>
          <div class="dashPanelBody">
            <div class="statusList">
              <div class="statusItem">
                <div class="statusDot dot-green"></div>
                <div>
                  <div class="statusLabel">API Server</div>
                  <div class="statusDesc">Operational — 12ms avg response</div>
                </div>
              </div>
              <div class="statusItem">
                <div class="statusDot dot-green"></div>
                <div>
                  <div class="statusLabel">Database</div>
                  <div class="statusDesc">Healthy — no errors detected</div>
                </div>
              </div>
              <div class="statusItem">
                <div class="statusDot dot-yellow"></div>
                <div>
                  <div class="statusLabel">Cache Layer</div>
                  <div class="statusDesc">Moderate load — monitoring</div>
                </div>
              </div>
              <div class="statusItem">
                <div class="statusDot dot-green"></div>
                <div>
                  <div class="statusLabel">File Storage</div>
                  <div class="statusDesc">72% used — within limits</div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="dashPanel">
          <div class="dashPanelHeader">
            <div>
              <div class="dashPanelTitle">Platform Summary</div>
              <div class="dashPanelSub">Global insights</div>
            </div>
          </div>
          <div class="dashPanelBody">
            <div class="emptySlot">Summary goes here</div>
          </div>
        </div>

      </div>

    </div>
  </main>

</div>

</body>
</html>