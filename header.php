<?php
// Expects $activeNav to be set by the including page (home, browse, how, contact)
$activeNav = $activeNav ?? '';
$loggedIn  = function_exists('is_logged_in') ? is_logged_in() : false;
$user      = $loggedIn ? current_user() : null;
?>
<header class="site-header">
    <div class="nav-wrap container">
        <a href="index.php" class="brand">
            <span class="brand-icon">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M3 13l1.5-4.5A2 2 0 0 1 6.4 7h11.2a2 2 0 0 1 1.9 1.5L21 13v5a1 1 0 0 1-1 1h-1a1 1 0 0 1-1-1v-1H6v1a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-5z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
                    <circle cx="7" cy="16" r="1.4" fill="currentColor"/>
                    <circle cx="17" cy="16" r="1.4" fill="currentColor"/>
                </svg>
            </span>
            <span class="brand-text">CRMS<small>Car Rental Marketplace</small></span>
        </a>

        <nav class="main-nav" id="mainNav">
            <a href="index.php" class="<?= $activeNav === 'home' ? 'active' : '' ?>">Home</a>
            <a href="browse-cars.php" class="<?= $activeNav === 'browse' ? 'active' : '' ?>">Browse Cars</a>
            <a href="index.php#how-it-works" class="<?= $activeNav === 'how' ? 'active' : '' ?>">How It Works</a>
            <a href="index.php#contact" class="<?= $activeNav === 'contact' ? 'active' : '' ?>">Contact</a>
        </nav>

        <div class="nav-actions">
            <?php if ($loggedIn): ?>
                <a href="dashboard.php" class="user-chip">
                    <span class="avatar"><?= strtoupper(substr($user['full_name'],0,1)) ?></span>
                    <?= htmlspecialchars(explode(' ', $user['full_name'])[0]) ?>
                </a>
            <?php else: ?>
                <a href="login.php" class="btn btn-outline btn-sm">Login</a>
                <a href="signup.php" class="btn btn-primary btn-sm">Sign Up</a>
            <?php endif; ?>
            <button class="nav-toggle" id="navToggle" aria-label="Toggle menu">
                <span></span><span></span><span></span>
            </button>
        </div>
    </div>
</header>
