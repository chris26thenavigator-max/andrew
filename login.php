<?php
require_once 'session.php';
require_once 'db.php';
if (is_logged_in()) { header('Location: dashboard.php'); exit; }
$error = flash_get('error');
$success = flash_get('success');
$activeNav = 'home';

$siteImageStmt = $pdo->prepare("SELECT image_path FROM site_images WHERE page_name = 'login' LIMIT 1");
$siteImageStmt->execute();
$loginImage = $siteImageStmt->fetchColumn() ?: 'background.jpg';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login — CRMS</title>
<link rel="stylesheet" href="style.css?v=20260919-1">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body class="auth-page">
<?php include 'header.php'; ?>

<div class="auth-shell">
    <div class="auth-form-side">
        <div class="auth-card">
            <h2>Welcome Back</h2>
            <p>Car owners and administrators can log in here. Customers can continue as guests.</p>

            <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
            <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

            <form action="login_action.php" method="POST" id="loginForm">
                <div class="field-group">
                    <label for="identifier">Username or Email</label>
                    <div class="input-icon">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="8" r="3.2" stroke="currentColor" stroke-width="1.6"/><path d="M5 20c1-3.5 4-5.5 7-5.5s6 2 7 5.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                        <input type="text" id="identifier" name="identifier" placeholder="Enter your username or email" required title="Enter a username with letters and numbers, or a valid email address">
                    </div>
                </div>
                <div class="field-group">
                    <label for="password">Password</label>
                    <div class="input-icon">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><rect x="5" y="10" width="14" height="9" rx="2" stroke="currentColor" stroke-width="1.6"/><path d="M8 10V7a4 4 0 0 1 8 0v3" stroke="currentColor" stroke-width="1.6"/></svg>
                        <input type="password" id="password" name="password" placeholder="Enter your password" required minlength="6" pattern="(?=.*[A-Za-z])(?=.*[0-9]).{6,}" title="Password must be at least 6 characters and contain a letter and a number">
                        <button type="button" class="toggle-visibility" data-toggle-password="password" aria-label="Show password" title="Show password" style="background:#0b0f1a;border:1px solid rgba(255,255,255,0.15);color:#ffffff;border-radius:999px;display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;padding:0;position:absolute;right:10px;top:50%;transform:translateY(-50%);box-shadow:0 6px 14px rgba(0,0,0,0.2);cursor:pointer;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z" stroke="currentColor" stroke-width="1.7"/><circle cx="12" cy="12" r="2.8" stroke="currentColor" stroke-width="1.7"/></svg>
                        </button>
                    </div>
                </div>
                <div class="field-row-inline">
                    <label><input type="checkbox" name="remember"> Remember me</label>
                    <a href="#" class="link-accent">Forgot password?</a>
                </div>
                <button type="submit" class="btn btn-primary btn-block btn-lg">Log In</button>
            </form>

            <div class="divider-or">OR</div>
            <a href="browse-cars.php" class="btn btn-outline btn-block">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="8" r="3.2" stroke="currentColor" stroke-width="1.6"/><path d="M5 20c1-3.5 4-5.5 7-5.5s6 2 7 5.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                Continue as Guest
            </a>

            <p class="auth-foot">Don't have an account? <a href="signup.php" class="link-accent">Sign Up</a></p>
        </div>
    </div>
    <div class="auth-visual" aria-hidden="true" style="background-image: linear-gradient(90deg, rgba(5, 4, 24, 0.18), rgba(5, 4, 24, 0.04)), url('<?= htmlspecialchars(crms_image_url($loginImage)) ?>');"></div>
</div>

<script src="main.js"></script>
<script>
document.getElementById('loginForm').addEventListener('submit', function(e){
    const identifier = document.getElementById('identifier');
    const password = document.getElementById('password');

    if (!validateRequiredFields(this)) {
        e.preventDefault();
        showToast('Please fill in all required fields');
        return;
    }

    const isEmail = identifier.value.includes('@');
    if (!isEmail && !/^(?=.*[A-Za-z])(?=.*\d)[A-Za-z0-9]+$/.test(identifier.value)) {
        e.preventDefault();
        identifier.focus();
        showToast('Username must contain at least one letter and one number.');
        return;
    }

    if (!/^(?=.*[A-Za-z])(?=.*\d).{6,}$/.test(password.value)) {
        e.preventDefault();
        password.focus();
        showToast('Password must be at least 6 characters and contain a letter and a number.');
    }
});
</script>
</body>
</html>
