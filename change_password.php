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

$user_id = (int) $_SESSION['user_id'];

$result = sqlsrv_query(
    $conn,
    "SELECT USERNAME, PASSWORD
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
$current_hash = $user['PASSWORD'] ?? '';

$errors = [];
$success_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if ($current_password === '' || $new_password === '' || $confirm_password === '') {
        $errors[] = 'Please fill in all required fields.';
    }

    if (empty($errors) && !password_verify($current_password, $current_hash)) {
        $errors[] = 'Your current password is incorrect.';
    }

    $has_length = strlen($new_password) >= 16 && strlen($new_password) <= 32;
    $has_number = preg_match('/\d/', $new_password);
    $has_special = preg_match('/[^A-Za-z0-9]/', $new_password);

    if (empty($errors) && (!$has_length || !$has_number || !$has_special)) {
        $errors[] = 'New password must be 16 to 32 characters and include at least one number and one special character.';
    }

    if (empty($errors) && $new_password !== $confirm_password) {
        $errors[] = 'New password and confirm password do not match.';
    }

    if (empty($errors) && password_verify($new_password, $current_hash)) {
        $errors[] = 'Your new password must be different from your current password.';
    }

    if (empty($errors)) {
        $new_hash = password_hash($new_password, PASSWORD_DEFAULT);

        $update = sqlsrv_query(
            $conn,
            "UPDATE ACCOUNTS
             SET PASSWORD = ?, UPDATED_AT = SYSDATETIME()
             WHERE ACCOUNT_NO = ?",
            [$new_hash, $user_id]
        );

        if ($update === false) {
            die(print_r(sqlsrv_errors(), true));
        }

        sqlsrv_close($conn);
        header("Location: change_password.php?status=success");
        exit();
    }
}

if (isset($_GET['status']) && $_GET['status'] === 'success') {
    $success_message = 'Password updated successfully.';
}

sqlsrv_close($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Change Password — LocalHustle</title>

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
  --red: #dc2626;
  --orange: #f59e0b;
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

.input {
  width: 100%;
  border: 1px solid rgba(23,32,24,0.10);
  background: rgba(255,255,255,0.82);
  border-radius: 16px;
  padding: 14px 48px 14px 16px;
  font-size: 14px;
  color: var(--text-main);
  outline: none;
  transition: border-color 0.18s ease, box-shadow 0.18s ease, background 0.18s ease;
}

/* Hide browser built-in password reveal controls */
input[type="password"]::-ms-reveal,
input[type="password"]::-ms-clear {
  display: none;
}

input[type="password"]::-webkit-credentials-auto-fill-button,
input[type="password"]::-webkit-textfield-decoration-container {
  display: none !important;
}

input[type="password"] {
  appearance: none;
  -webkit-appearance: none;
  -moz-appearance: none;
}

.input:focus {
  border-color: rgba(34,197,94,0.35);
  box-shadow: 0 0 0 4px rgba(34,197,94,0.08);
}

.field-help {
  font-size: 12px;
  color: var(--text-soft);
  line-height: 1.6;
}

/* Password UI */
.pw-wrap {
  position: relative;
}

.toggle {
  position: absolute;
  right: 16px;
  top: 16px;
  color: var(--green-mid);
  cursor: pointer;
  font-size: 16px;
}

.rules-box {
  margin-top: 10px;
  padding: 14px;
  border: 1px solid rgba(20,83,45,0.18);
  border-radius: 16px;
  background: #fcfcfc;
  display: none;
}

.rules-box.show {
  display: block;
}

.rule-title {
  font-size: 12px;
  font-weight: 800;
  margin-bottom: 8px;
  color: var(--green-deep);
  text-transform: uppercase;
  letter-spacing: 1px;
}

.rule {
  font-size: 12px;
  margin-bottom: 6px;
  font-weight: 700;
  color: var(--red);
  transition: all .2s ease;
}

.rule.valid {
  color: var(--green-mid);
}

.match-note {
  font-size: 12px;
  margin-top: 8px;
  font-weight: 700;
  color: var(--red);
  display: none;
}

.match-note.show {
  display: block;
}

.strength-wrap {
  margin-top: 10px;
}

.strength-label {
  font-size: 12px;
  font-weight: 800;
  margin-bottom: 6px;
  color: var(--green-deep);
  text-transform: uppercase;
  letter-spacing: 1px;
}

.strength-bar {
  width: 100%;
  height: 10px;
  background: #e5e7eb;
  border-radius: 999px;
  overflow: hidden;
}

.strength-fill {
  height: 100%;
  width: 0%;
  border-radius: 999px;
  transition: width .25s ease, background .25s ease;
  background: var(--red);
}

.strength-text {
  margin-top: 6px;
  font-size: 12px;
  font-weight: 700;
  color: rgba(0,0,0,0.6);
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

.primary-btn:disabled {
  background: #9ca3af;
  color: #f3f4f6;
  cursor: not-allowed;
  transform: none;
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
  margin-top: 26px;
  display: flex;
  justify-content: center;
  gap: 16px;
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
      <button type="button" class="nav-action-btn" id="backBtn" title="Back to Profile">
         <i class="fa-solid fa-arrow-left"></i>
      </button>
    </div>
  </nav>

  <main class="page-body">
    <div class="page-stack">
      <section class="page-card">
        <div class="page-head">
          <div class="page-title">Change Password</div>
          <div class="page-sub">
            Update your password to keep your LocalHustle account secure. Your new password must meet the same security rules used during signup.
          </div>
        </div>

        <?php if ($success_message !== ''): ?>
          <div class="status-message success" id="statusMessage"><?= htmlspecialchars($success_message) ?></div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
          <div class="status-message error">
            <?php foreach ($errors as $error): ?>
              <div><?= htmlspecialchars($error) ?></div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <div class="form-wrap">
          <form method="POST" id="changePasswordForm" novalidate>
            <div class="form-grid">

              <div class="form-row">
                <div class="form-label">Current Password</div>
                <div class="form-field">
                  <div class="pw-wrap">
                    <input type="password" name="current_password" id="currentPassword" class="input" placeholder="Enter your current password" required>
                    <i class="fa-solid fa-eye toggle" data-target="currentPassword"></i>
                  </div>
                  <div class="field-help">Enter your existing password before setting a new one.</div>
                </div>
              </div>

              <div class="form-row">
                <div class="form-label">New Password</div>
                <div class="form-field">
                  <div class="pw-wrap">
                    <input type="password" name="new_password" id="newPassword" class="input" placeholder="Create a new password" required minlength="16" maxlength="32">
                    <i class="fa-solid fa-eye toggle" data-target="newPassword"></i>
                  </div>

                  <div class="rules-box" id="rulesBox">
                    <div class="rule-title">Password Requirements</div>
                    <div class="rule" id="ruleLength">• Must be 16 to 32 characters</div>
                    <div class="rule" id="ruleNumber">• Must contain at least 1 number</div>
                    <div class="rule" id="ruleSpecial">• Must contain at least 1 special character</div>

                    <div class="strength-wrap">
                      <div class="strength-label">Security Level</div>
                      <div class="strength-bar">
                        <div class="strength-fill" id="strengthFill"></div>
                      </div>
                      <div class="strength-text" id="strengthText">Too weak</div>
                    </div>
                  </div>
                </div>
              </div>

              <div class="form-row">
                <div class="form-label">Confirm Password</div>
                <div class="form-field">
                  <div class="pw-wrap">
                    <input type="password" name="confirm_password" id="confirmPassword" class="input" placeholder="Confirm your new password" required minlength="16" maxlength="32">
                    <i class="fa-solid fa-eye toggle" data-target="confirmPassword"></i>
                  </div>
                  <div id="matchNote" class="match-note">• Passwords do not match</div>
                </div>
              </div>

            </div>

            <div class="form-actions">
              <button type="button" class="secondary-btn" id="cancelBtn">Cancel</button>
              <button type="submit" class="primary-btn" id="updatePasswordBtn" disabled>Update Password</button>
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
      You have unsaved changes. If you leave now, your password update will be lost.
    </div>

    <div class="modal-actions">
      <button type="button" class="secondary-btn" id="keepEditingBtn">Keep Editing</button>
      <button type="button" class="danger-btn" id="discardBtn">Discard Changes</button>
    </div>
  </div>
</div>

<script src="form_guard.js"></script>

<script>

const form = document.getElementById('changePasswordForm');
const statusMessage = document.getElementById('statusMessage');

const currentPassword = document.getElementById('currentPassword');
const newPassword = document.getElementById('newPassword');
const confirmPassword = document.getElementById('confirmPassword');
const updatePasswordBtn = document.getElementById('updatePasswordBtn');

const rulesBox = document.getElementById('rulesBox');
const ruleLength = document.getElementById('ruleLength');
const ruleNumber = document.getElementById('ruleNumber');
const ruleSpecial = document.getElementById('ruleSpecial');
const matchNote = document.getElementById('matchNote');
const strengthFill = document.getElementById('strengthFill');
const strengthText = document.getElementById('strengthText');

function changePasswordIsDirty() {
  return (
    currentPassword.value !== '' ||
    newPassword.value !== '' ||
    confirmPassword.value !== ''
  );
}

const passwordGuard = setupFormGuard({
  formId: 'changePasswordForm',
  cancelBtnId: 'cancelBtn',
  backBtnId: 'backBtn',
  discardOverlayId: 'discardOverlay',
  keepEditingBtnId: 'keepEditingBtn',
  discardBtnId: 'discardBtn',
  redirectUrl: 'profile.php',
  isDirty: changePasswordIsDirty
});

document.querySelectorAll('.toggle').forEach(function(icon) {
  icon.addEventListener('click', function() {
    const targetId = this.getAttribute('data-target');
    const field = document.getElementById(targetId);

    if (field.type === 'password') {
      field.type = 'text';
      this.classList.remove('fa-eye');
      this.classList.add('fa-eye-slash');
    } else {
      field.type = 'password';
      this.classList.remove('fa-eye-slash');
      this.classList.add('fa-eye');
    }
  });
});

function validatePasswords() {
  const val = newPassword.value;
  const cval = confirmPassword.value;

  const hasLength = val.length >= 16 && val.length <= 32;
  const hasNumber = /\d/.test(val);
  const hasSpecial = /[^A-Za-z0-9]/.test(val);
  const hasUpper = /[A-Z]/.test(val);
  const hasLower = /[a-z]/.test(val);

  ruleLength.classList.toggle('valid', hasLength);
  ruleNumber.classList.toggle('valid', hasNumber);
  ruleSpecial.classList.toggle('valid', hasSpecial);

  let score = 0;
  if (hasLength) score++;
  if (hasNumber) score++;
  if (hasSpecial) score++;
  if (hasUpper) score++;
  if (hasLower) score++;

  let width = 0;
  let text = 'Too weak';
  let color = '#dc2626';

  if (score === 1) {
    width = 20;
    text = 'Very weak';
    color = '#dc2626';
  } else if (score === 2) {
    width = 40;
    text = 'Weak';
    color = '#f97316';
  } else if (score === 3) {
    width = 60;
    text = 'Fair';
    color = '#f59e0b';
  } else if (score === 4) {
    width = 80;
    text = 'Strong';
    color = '#84cc16';
  } else if (score === 5) {
    width = 100;
    text = 'Very strong';
    color = '#22c55e';
  }

  if (val.length === 0) {
    width = 0;
    text = 'Too weak';
    color = '#dc2626';
  }

  strengthFill.style.width = width + '%';
  strengthFill.style.background = color;
  strengthText.textContent = text;

  const passwordValid = hasLength && hasNumber && hasSpecial;
  const confirmFilled = cval.length > 0;
  const confirmValid = confirmFilled && val === cval;

  if (confirmFilled && !confirmValid) {
    matchNote.classList.add('show');
  } else {
    matchNote.classList.remove('show');
  }

  updatePasswordBtn.disabled = !(passwordValid && confirmValid);
}

newPassword.addEventListener('focus', function() {
  rulesBox.classList.add('show');
});

newPassword.addEventListener('input', validatePasswords);
confirmPassword.addEventListener('input', validatePasswords);

form.addEventListener('submit', function(e) {
  const val = newPassword.value;
  const cval = confirmPassword.value;

  const hasLength = val.length >= 16 && val.length <= 32;
  const hasNumber = /\d/.test(val);
  const hasSpecial = /[^A-Za-z0-9]/.test(val);

  if (!hasLength || !hasNumber || !hasSpecial) {
    e.preventDefault();
    rulesBox.classList.add('show');
    return;
  }

  if (val !== cval) {
    e.preventDefault();
    matchNote.classList.add('show');
    return;
  }
});

if (statusMessage) {
  setTimeout(function() {
    statusMessage.style.transition = 'opacity 0.35s ease, transform 0.35s ease';
    statusMessage.style.opacity = '0';
    statusMessage.style.transform = 'translateY(-8px)';

    setTimeout(function() {
      if (passwordGuard) {
        passwordGuard.allowRedirect();
      }
      window.location.href = 'profile.php';
    }, 350);
  }, 2200);
}

</script>

</body>
</html>