<?php
require_once 'session.php';
require_once 'db.php';
if (is_logged_in()) { header('Location: dashboard.php'); exit; }
$error = flash_get('error');
$success = flash_get('success');
$old = $_SESSION['old_signup'] ?? [];
unset($_SESSION['old_signup']);
$activeNav = 'home';

$siteImageStmt = $pdo->prepare("SELECT image_path FROM site_images WHERE page_name = 'signup' LIMIT 1");
$siteImageStmt->execute();
$signupImage = $siteImageStmt->fetchColumn() ?: 'background.jpg';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sign Up — CRMS</title>
<link rel="stylesheet" href="style.css?v=20260919-1">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body class="auth-page" data-flash-success="<?= htmlspecialchars($success ?? '') ?>" data-flash-error="<?= htmlspecialchars($error ?? '') ?>">
<?php include 'header.php'; ?>

<div class="auth-shell">
    <div class="auth-form-side">
        <div class="auth-card">
            <h2>Create Your Account</h2>
            <p>Sign up as a car owner or customer and start using the platform</p>

            <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

            <form action="signup_action.php" method="POST" id="signupForm">
                <div class="field-group">
                    <label for="full_name">Full Name</label>
                    <div class="input-icon">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="8" r="3.2" stroke="currentColor" stroke-width="1.6"/><path d="M5 20c1-3.5 4-5.5 7-5.5s6 2 7 5.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                        <input type="text" id="full_name" name="full_name" placeholder="Enter your full name" value="<?= htmlspecialchars($old['full_name'] ?? '') ?>" required pattern="[A-Za-z]+(?:[ ]+[A-Za-z]+)*" title="Full name may contain letters and spaces only">
                    </div>
                </div>
                <div class="field-group">
                    <label for="phone">Phone Number</label>
                    <div class="input-icon">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M6 3h3l1.5 5-2 1.5a12 12 0 0 0 6 6l1.5-2 5 1.5v3a2 2 0 0 1-2 2C11.5 20 4 12.5 4 5a2 2 0 0 1 2-2z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>
                        <input type="tel" id="phone" name="phone" placeholder="e.g. 0710123456" value="<?= htmlspecialchars($old['phone'] ?? '') ?>" required minlength="10" maxlength="10" pattern="[0-9]{10}" inputmode="numeric" title="Phone number must contain exactly 10 numbers">
                    </div>
                </div>
                <div class="field-group">
                    <label for="email">Email Address</label>
                    <div class="input-icon">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="14" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M3 7l9 6 9-6" stroke="currentColor" stroke-width="1.6"/></svg>
                        <input type="email" id="email" name="email" placeholder="Enter your email" value="<?= htmlspecialchars($old['email'] ?? '') ?>" required>
                    </div>
                </div>
                <div class="field-group">
                    <label for="username">Username</label>
                    <div class="input-icon">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.6"/><path d="M9 10h.01M15 10h.01M8 15c1 1 2 1.5 4 1.5s3-.5 4-1.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                        <input type="text" id="username" name="username" placeholder="Choose your username" value="<?= htmlspecialchars($old['username'] ?? '') ?>" required pattern="(?=.*[A-Za-z])(?=.*[0-9])[A-Za-z0-9]+" title="Username must contain letters and numbers only">
                    </div>
                </div>
                <div class="field-group">
                    <label for="password">Password</label>
                    <div class="input-icon">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><rect x="5" y="10" width="14" height="9" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M8 10V7a4 4 0 0 1 8 0v3" stroke="currentColor" stroke-width="1.6"/></svg>
                        <input type="password" id="password" name="password" placeholder="Create a password" required minlength="6" pattern="(?=.*[A-Za-z])(?=.*[0-9]).{6,}" title="Password must be at least 6 characters and contain a letter and a number">
                        <button type="button" class="toggle-visibility" data-toggle-password="password" aria-label="Show password" title="Show password" style="background:#0b0f1a;border:1px solid rgba(255,255,255,0.15);color:#ffffff;border-radius:999px;display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;padding:0;position:absolute;right:10px;top:50%;transform:translateY(-50%);box-shadow:0 6px 14px rgba(0,0,0,0.2);cursor:pointer;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z" stroke="currentColor" stroke-width="1.7"/><circle cx="12" cy="12" r="2.8" stroke="currentColor" stroke-width="1.7"/></svg>
                        </button>
                    </div>
                </div>
                <div class="field-group">
                    <label for="confirm_password">Confirm Password</label>
                    <div class="input-icon">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><rect x="5" y="10" width="14" height="9" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M8 10V7a4 4 0 0 1 8 0v3" stroke="currentColor" stroke-width="1.6"/></svg>
                        <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter your password" required minlength="6" pattern="(?=.*[A-Za-z])(?=.*[0-9]).{6,}" title="Password must be at least 6 characters and contain a letter and a number">
                        <button type="button" class="toggle-visibility" data-toggle-password="confirm_password" aria-label="Show password" title="Show password" style="background:#0b0f1a;border:1px solid rgba(255,255,255,0.15);color:#ffffff;border-radius:999px;display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;padding:0;position:absolute;right:10px;top:50%;transform:translateY(-50%);box-shadow:0 6px 14px rgba(0,0,0,0.2);cursor:pointer;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z" stroke="currentColor" stroke-width="1.7"/><circle cx="12" cy="12" r="2.8" stroke="currentColor" stroke-width="1.7"/></svg>
                        </button>
                    </div>
                </div>
                <div class="field-group">
                    <label for="payment_account">Payment Account Details</label>
                    <div class="input-icon">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><rect x="3" y="6" width="18" height="13" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M3 10h18" stroke="currentColor" stroke-width="1.6"/></svg>
                        <input type="text" id="payment_account" name="payment_account" placeholder="M-Pesa 0710XXXXXX" value="<?= htmlspecialchars($old['payment_account'] ?? '') ?>">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-block btn-lg">Sign Up</button>
                <p class="auth-foot small">By signing up, you agree to our <a href="#" class="link-accent">Terms and Conditions</a></p>
            </form>
        </div>
    </div>
    <div class="auth-visual" aria-hidden="true" style="background-image: linear-gradient(90deg, rgba(5, 4, 24, 0.18), rgba(5, 4, 24, 0.04)), url('<?= htmlspecialchars(crms_image_url($signupImage)) ?>');"></div>
</div>

<script src="main.js"></script>
<script>
document.getElementById('signupForm').addEventListener('submit', function(e){
    const fullName = document.getElementById('full_name');
    const phone = document.getElementById('phone');
    const username = document.getElementById('username');
    const password = document.getElementById('password');
    const confirmPassword = document.getElementById('confirm_password');

    if (!validateRequiredFields(this)) {
        e.preventDefault();
        showToast('Please fill in all required fields');
        return;
    }

    if (!/^\d{10}$/.test(phone.value)) {
        e.preventDefault();
        phone.focus();
        showToast('Phone number must contain exactly 10 numbers.');
        return;
    }

    if (!/^[A-Za-z]+(?:\s+[A-Za-z]+)*$/.test(fullName.value.trim())) {
        e.preventDefault();
        fullName.focus();
        showToast('Full name must contain letters and spaces only.');
        return;
    }

    if (!/^(?=.*[A-Za-z])(?=.*\d)[A-Za-z0-9]+$/.test(username.value)) {
        e.preventDefault();
        username.focus();
        showToast('Username must contain at least one letter and one number.');
        return;
    }

    if (!/^(?=.*[A-Za-z])(?=.*\d).{6,}$/.test(password.value)) {
        e.preventDefault();
        password.focus();
        showToast('Password must be at least 6 characters and contain a letter and a number.');
        return;
    }

    if (password.value !== confirmPassword.value) {
        e.preventDefault();
        confirmPassword.focus();
        confirmPassword.style.borderColor = 'var(--red)';
        showToast('Password mismatch. Please make sure both passwords match.');
    }
});
</script>
</body>
</html>
