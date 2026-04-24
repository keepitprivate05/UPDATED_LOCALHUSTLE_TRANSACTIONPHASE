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

/* cooldown config */
/* testing: 5 minutes = 300 */
/* production: 30 days = 30 * 24 * 60 * 60 */
$username_cooldown_seconds = 300;

$user_id = (int) $_SESSION['user_id'];

$result = sqlsrv_query(
    $conn,
    "SELECT FIRST_NAME, LAST_NAME, USERNAME, EMAIL, ROLE, SELLER_STATUS, CREATED_AT, USERNAME_UPDATED_AT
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

$first_name = trim($user['FIRST_NAME'] ?? '');
$last_name = trim($user['LAST_NAME'] ?? '');
$username = trim($user['USERNAME'] ?? '');
$email = trim($user['EMAIL'] ?? '');
$role_raw = strtolower(trim($user['ROLE'] ?? 'user'));
$role = ucfirst($role_raw);
$is_admin_role = in_array($role_raw, ['admin', 'superadmin']);
$seller_status = ucfirst(strtolower($user['SELLER_STATUS'] ?? 'none'));

if (strtolower($user['SELLER_STATUS'] ?? '') === 'none') {
    $seller_status = 'Buyer Only';
}

$member_since = 'Recently joined';
if (!empty($user['CREATED_AT']) && $user['CREATED_AT'] instanceof DateTime) {
    $member_since = $user['CREATED_AT']->format('F Y');
}

$username_updated_at = $user['USERNAME_UPDATED_AT'] ?? null;
$username_can_change = true;
$username_next_change_text = '';

$sql_now_result = sqlsrv_query($conn, "SELECT SYSDATETIME() AS CURRENT_DB_TIME");
if ($sql_now_result === false) {
    die(print_r(sqlsrv_errors(), true));
}

$sql_now_row = sqlsrv_fetch_array($sql_now_result, SQLSRV_FETCH_ASSOC);
$current_db_time = $sql_now_row['CURRENT_DB_TIME'] ?? null;

if ($username_updated_at instanceof DateTime && $current_db_time instanceof DateTime) {
    $last_change_timestamp = $username_updated_at->getTimestamp();
    $current_db_timestamp = $current_db_time->getTimestamp();
    $elapsed = $current_db_timestamp - $last_change_timestamp;

    if ($elapsed < $username_cooldown_seconds) {
        $username_can_change = false;
        $next_change_timestamp = $last_change_timestamp + $username_cooldown_seconds;
        $username_next_change_text = date('F j, Y g:i A', $next_change_timestamp);
    }
}

$errors = [];
$success_message = '';

$form_first_name = $first_name;
$form_last_name = $last_name;
$form_username = $username;
$form_email = $email;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form_first_name = trim($_POST['first_name'] ?? '');
    $form_last_name = trim($_POST['last_name'] ?? '');
    $form_username = trim($_POST['username'] ?? '');
    $form_email = trim($_POST['email'] ?? '');

    if ($form_first_name === '' || $form_last_name === '' || $form_username === '' || $form_email === '') {
        $errors[] = 'Please fill in all required fields.';
    }

    if ($form_email !== '' && !filter_var($form_email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    $username_changed = strcasecmp($form_username, $username) !== 0;
    $email_changed = strcasecmp($form_email, $email) !== 0;

    $first_name_changed = strcmp($form_first_name, $first_name) !== 0;
    $last_name_changed = strcmp($form_last_name, $last_name) !== 0;

    $no_changes_made = !$first_name_changed && !$last_name_changed && !$username_changed && !$email_changed;

    if ($no_changes_made) {
        $errors[] = 'No changes were made.';
    }

    if ($username_changed && !$username_can_change) {
        $errors[] = 'You cannot change your username yet. You may change it again on ' . $username_next_change_text . '.';
    }

    if (empty($errors)) {
        $check = sqlsrv_query(
            $conn,
            "SELECT ACCOUNT_NO, USERNAME, EMAIL
             FROM ACCOUNTS
             WHERE (USERNAME = ? OR EMAIL = ?) AND ACCOUNT_NO <> ?",
            [$form_username, $form_email, $user_id]
        );

        if ($check === false) {
            die(print_r(sqlsrv_errors(), true));
        }

        while ($row = sqlsrv_fetch_array($check, SQLSRV_FETCH_ASSOC)) {
            if (strcasecmp($row['USERNAME'], $form_username) === 0) {
                $errors[] = 'That username is already taken.';
            }
            if (strcasecmp($row['EMAIL'], $form_email) === 0) {
                $errors[] = 'That email is already in use.';
            }
        }
    }

    if (empty($errors)) {
        if ($username_changed) {
            $update = sqlsrv_query(
                $conn,
                "UPDATE ACCOUNTS
                 SET FIRST_NAME = ?, LAST_NAME = ?, USERNAME = ?, EMAIL = ?, USERNAME_UPDATED_AT = SYSDATETIME(), UPDATED_AT = SYSDATETIME()
                 WHERE ACCOUNT_NO = ?",
                [$form_first_name, $form_last_name, $form_username, $form_email, $user_id]
            );
        } else {
            $update = sqlsrv_query(
                $conn,
                "UPDATE ACCOUNTS
                 SET FIRST_NAME = ?, LAST_NAME = ?, EMAIL = ?, UPDATED_AT = SYSDATETIME()
                 WHERE ACCOUNT_NO = ?",
                [$form_first_name, $form_last_name, $form_email, $user_id]
            );
        }

        if ($update === false) {
            die(print_r(sqlsrv_errors(), true));
        }

        $_SESSION['user_name'] = $form_username;

        sqlsrv_close($conn);
        header("Location: edit_profile.php?status=success");
        exit();
    }
}

if (isset($_GET['status']) && $_GET['status'] === 'success') {
    $success_message = 'Profile details updated successfully.';
}

sqlsrv_close($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Edit Profile — LocalHustle</title>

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
  --shadow-soft: 0 18px 50px rgba(15, 31, 20, 0.08);
  --radius-lg: 30px;
}

* {
  box-sizing: border-box;
  margin: 0;
  padding: 0;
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

/* Top Nav */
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

/* Page */
.page-body {
  padding: 28px;
}

.page-stack {
  display: grid;
  gap: 22px;
}

.page-card {
  background: rgba(255,255,255,0.88);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-soft);
  border: 1px solid rgba(23,32,24,0.06);
  overflow: hidden;
}

.page-head {
  padding: 28px 30px 10px;
}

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
}

/* Messages */
.status-message {
  margin: 0 30px 0;
  padding: 14px 16px;
  border-radius: 16px;
  font-size: 13px;
  font-weight: 700;
}

.status-message.success {
  background: rgba(34,197,94,0.12);
  color: #166534;
  border: 1px solid rgba(34,197,94,0.25);
}

.status-message.error {
  background: rgba(205,76,76,0.12);
  color: var(--red-text);
  border: 1px solid rgba(205,76,76,0.25);
}

/* Form */
.form-wrap {
  padding: 20px 30px 30px;
}

.form-grid {
  display: grid;
  gap: 18px;
}

.form-row {
  display: grid;
  grid-template-columns: 220px 1fr;
  gap: 18px;
  align-items: start;
  padding: 18px 0;
  border-bottom: 1px solid rgba(235,227,213,0.85);
}

.form-row:last-child {
  border-bottom: none;
}

.form-label {
  font-size: 13px;
  font-weight: 800;
  letter-spacing: 0.4px;
  color: var(--text-faint);
  text-transform: uppercase;
  padding-top: 12px;
}

.form-field {
  display: grid;
  gap: 8px;
}

.input,
.readonly-box {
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

.input:focus {
  border-color: rgba(34,197,94,0.35);
  box-shadow: 0 0 0 4px rgba(34,197,94,0.08);
}

.input[disabled] {
  background: rgba(245,240,232,0.55);
  color: var(--text-faint);
  cursor: not-allowed;
}

.readonly-box {
  background: rgba(245,240,232,0.55);
}

.field-help {
  font-size: 12px;
  color: var(--text-soft);
  line-height: 1.6;
}

.field-help.success {
  color: #15803d;
}

.field-help.error {
  color: var(--red-text);
}

.field-help.neutral {
  color: var(--text-soft);
}

.field-help.warning {
  color: #9a6700;
}

/* Actions */
.form-actions {
  display: flex;
  gap: 12px;
  justify-content: flex-end;
  margin-top: 24px;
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

/* Modal */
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

.modal-actions button {
  flex: 1;
}

@media (max-width: 860px) {
  .form-row {
    grid-template-columns: 1fr;
    gap: 8px;
  }

  .form-label {
    padding-top: 0;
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

  .form-actions {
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
      <button type="button" class="nav-action-btn" id="backBtn" title="Back to Profile">
        <i class="fa-solid fa-arrow-left"></i>
      </button>
    </div>
  </nav>

  <main class="page-body">
    <div class="page-stack">
      <section class="page-card">
        <div class="page-head">
          <div class="page-title">Edit Profile</div>
          <div class="page-sub">
            Update your account identity details. Username changes are limited to protect trust and account consistency.
          </div>
        </div>

        <?php if ($success_message !== ''): ?>
          <div class="status-message success" id="statusMessage"><?= htmlspecialchars($success_message) ?></div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
          <div class="status-message error">
            <?php foreach ($errors as $index => $error): ?>
              <div><?= htmlspecialchars($error) ?></div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <div class="form-wrap">
          <form method="POST" id="editProfileForm" novalidate>
            <div class="form-grid">

              <div class="form-row">
                <div class="form-label">First Name</div>
                <div class="form-field">
                  <input type="text" name="first_name" class="input" value="<?= htmlspecialchars($form_first_name) ?>" required>
                  <div class="field-help">Use the name you want displayed on your LocalHustle account.</div>
                </div>
              </div>

              <div class="form-row">
                <div class="form-label">Last Name</div>
                <div class="form-field">
                  <input type="text" name="last_name" class="input" value="<?= htmlspecialchars($form_last_name) ?>" required>
                  <div class="field-help">Keep your account details accurate and up to date.</div>
                </div>
              </div>

              <div class="form-row">
                <div class="form-label">Username</div>
                <div class="form-field">
                    <?php if ($username_can_change): ?>
                    <input
                        type="text"
                        name="username"
                        id="usernameField"
                        class="input"
                        value="<?= htmlspecialchars($form_username) ?>"
                        data-original="<?= htmlspecialchars($username) ?>"
                        required
                    >
                    <div class="field-help" id="usernameHelp">
                        Your username is part of your marketplace identity. Once changed, it will be locked until the cooldown ends.
                    </div>
                    <?php else: ?>
                    <input type="text" name="username" class="input" value="<?= htmlspecialchars($form_username) ?>" disabled>
                    <input type="hidden" name="username" value="<?= htmlspecialchars($form_username) ?>">
                    <div class="field-help warning">
                        Username editing is locked until <?= htmlspecialchars($username_next_change_text) ?>.
                    </div>
                    <?php endif; ?>
                </div>
              </div>

              <div class="form-row">
                <div class="form-label">Email</div>
                <div class="form-field">
                    <input
                    type="email"
                    name="email"
                    id="emailField"
                    class="input"
                    value="<?= htmlspecialchars($form_email) ?>"
                    data-original="<?= htmlspecialchars($email) ?>"
                    required
                    >
                    <div class="field-help" id="emailHelp">
                    Make sure this email remains valid and unique to your account.
                    </div>
                </div>
              </div>

              <div class="form-row">
                <div class="form-label">Role</div>
                <div class="form-field">
                  <div class="readonly-box"><?= htmlspecialchars($role) ?></div>
                  <div class="field-help">This field is managed by the system and cannot be edited.</div>
                </div>
              </div>

              <?php if (!$is_admin_role): ?>
              <div class="form-row">
                <div class="form-label">Seller Status</div>
                <div class="form-field">
                  <div class="readonly-box"><?= htmlspecialchars($seller_status) ?></div>
                  <div class="field-help">Your seller access is handled separately from profile editing.</div>
                </div>
              </div>
              <?php endif; ?>

              <div class="form-row">
                <div class="form-label">Member Since</div>
                <div class="form-field">
                  <div class="readonly-box"><?= htmlspecialchars($member_since) ?></div>
                  <div class="field-help">This is based on your account creation date.</div>
                </div>
              </div>

            </div>

            <div class="form-actions">
              <button type="button" class="secondary-btn" id="cancelBtn">Cancel</button>
              <button type="submit" class="primary-btn" id="saveBtn">Save Changes</button>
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
      You have unsaved changes. If you leave now, your edits will be lost.
    </div>

    <div class="modal-actions">
      <button type="button" class="secondary-btn" id="keepEditingBtn">Keep Editing</button>
      <button type="button" class="danger-btn" id="discardBtn">Discard Changes</button>
    </div>
  </div>
</div>

<script src="form_guard.js"></script>

<script>
const form = document.getElementById('editProfileForm');
const statusMessage = document.getElementById('statusMessage');

const initialData = new FormData(form);

function editProfileIsDirty() {
  const currentData = new FormData(form);

  for (const [key, value] of currentData.entries()) {
    if ((initialData.get(key) || '') !== value) {
      return true;
    }
  }
  return false;
}

const editProfileGuard = setupFormGuard({
  formId: 'editProfileForm',
  cancelBtnId: 'cancelBtn',
  backBtnId: 'backBtn',
  discardOverlayId: 'discardOverlay',
  keepEditingBtnId: 'keepEditingBtn',
  discardBtnId: 'discardBtn',
  redirectUrl: 'profile.php',
  isDirty: editProfileIsDirty
});

if (statusMessage) {
  setTimeout(function() {
    statusMessage.style.transition = 'opacity 0.35s ease, transform 0.35s ease';
    statusMessage.style.opacity = '0';
    statusMessage.style.transform = 'translateY(-8px)';

    setTimeout(function() {
      window.location.href = 'profile.php';
    }, 350);
  }, 2200);
}

const usernameField = document.getElementById('usernameField');
const emailField = document.getElementById('emailField');
const usernameHelp = document.getElementById('usernameHelp');
const emailHelp = document.getElementById('emailHelp');

const currentUserId = <?= json_encode($user_id) ?>;

function debounce(fn, delay) {
  let timer;
  return function (...args) {
    clearTimeout(timer);
    timer = setTimeout(() => fn.apply(this, args), delay);
  };
}

async function checkAvailability(field, value, originalValue, helpEl) {
  const trimmedValue = value.trim();
  const trimmedOriginal = originalValue.trim();

  helpEl.classList.remove('success', 'error', 'neutral');

  if (trimmedValue === '') {
    helpEl.textContent = field === 'username' ? 'Username is required.' : 'Email is required.';
    helpEl.classList.add('error');
    return;
  }

  if (field === 'email') {
    const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailPattern.test(trimmedValue)) {
      helpEl.textContent = 'Please enter a valid email address.';
      helpEl.classList.add('error');
      return;
    }
  }

  if (trimmedValue.toLowerCase() === trimmedOriginal.toLowerCase()) {
    helpEl.textContent = field === 'username'
      ? 'This is your current username.'
      : 'This is your current email.';
    helpEl.classList.add('neutral');
    return;
  }

  helpEl.textContent = 'Checking availability...';
  helpEl.classList.add('neutral');

  try {
    const response = await fetch(
      `check_availability.php?field=${encodeURIComponent(field)}&value=${encodeURIComponent(trimmedValue)}&exclude_id=${encodeURIComponent(currentUserId)}`
    );

    const data = await response.json();

    helpEl.classList.remove('success', 'error', 'neutral');

    if (data.error) {
      helpEl.textContent = 'Unable to check right now.';
      helpEl.classList.add('error');
      return;
    }

    if (data.taken) {
      helpEl.textContent = field === 'username'
        ? 'That username is already taken.'
        : 'That email is already in use.';
      helpEl.classList.add('error');
    } else {
      helpEl.textContent = field === 'username'
        ? 'Username is available.'
        : 'Email is available.';
      helpEl.classList.add('success');
    }
  } catch (error) {
    helpEl.classList.remove('success', 'error', 'neutral');
    helpEl.textContent = 'Unable to check right now.';
    helpEl.classList.add('error');
  }
}

if (usernameField && usernameHelp) {
  const debouncedUsernameCheck = debounce(function () {
    checkAvailability(
      'username',
      usernameField.value,
      usernameField.dataset.original || '',
      usernameHelp
    );
  }, 450);

  usernameField.addEventListener('input', debouncedUsernameCheck);
  usernameField.addEventListener('blur', debouncedUsernameCheck);
}

if (emailField && emailHelp) {
  const debouncedEmailCheck = debounce(function () {
    checkAvailability(
      'email',
      emailField.value,
      emailField.dataset.original || '',
      emailHelp
    );
  }, 450);

  emailField.addEventListener('input', debouncedEmailCheck);
  emailField.addEventListener('blur', debouncedEmailCheck);
}
</script>

</body>
</html>