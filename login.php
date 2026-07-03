<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ── Redirect already-authenticated users ─────────────────────────────────────
if (!empty($_SESSION['user_id'])) {
    $role = $_SESSION['role'] ?? 'customer';
    $map  = [
        'customer'      => '/customer/dashboard.php',
        'staff'         => '/staff/dashboard.php',
        'stock_manager' => '/stock_manager/dashboard.php',
        'admin'         => '/admin/dashboard.php',
    ];
    header('Location: ' . ($map[$role] ?? '/index.php'));
    exit;
}

// ── Run the controller on POST ────────────────────────────────────────────────
require_once __DIR__ . '/controllers/AuthController.php';

$auth = new AuthController($conn);
$auth->handleLogin(); // exits on success; falls through on GET

// ── Read & clear any flash message ───────────────────────────────────────────
$flash       = AuthController::getFlash();
$signedOut   = isset($_GET['signed_out']);

// ── Page meta ─────────────────────────────────────────────────────────────────
$pageTitle       = 'Sign In — Venduxe';
$metaDescription = 'Sign in to your Venduxe account to shop our luxury minimalist collection.';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="description" content="<?= htmlspecialchars($metaDescription, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,500;1,300;1,400&family=Inter:wght@300;400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css">
    <style>
        /* Auth-page-specific overrides */
        body { overflow: hidden; }

        @media (max-width: 860px) { body { overflow: auto; } }

        .auth-visual {
            background-color: #1A1A1A;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: var(--sp-16) var(--sp-12);
            position: relative;
            overflow: hidden;
        }

        /* Subtle grain texture overlay */
        .auth-visual::before {
            content: '';
            position: absolute;
            inset: 0;
            background-image:
                radial-gradient(ellipse at 20% 80%, rgba(168,152,128,0.18) 0%, transparent 60%),
                radial-gradient(ellipse at 80% 20%, rgba(168,152,128,0.10) 0%, transparent 55%);
            pointer-events: none;
        }

        /* Fine dot grid */
        .auth-visual::after {
            content: '';
            position: absolute;
            inset: 0;
            background-image: radial-gradient(circle, rgba(168,152,128,0.15) 1px, transparent 1px);
            background-size: 28px 28px;
            pointer-events: none;
        }

        .auth-visual__top,
        .auth-visual__bottom { position: relative; z-index: 1; }

        .auth-visual__logo {
            font-family: var(--ff-display);
            font-size: var(--fs-2xl);
            font-weight: var(--fw-light);
            letter-spacing: var(--ls-widest);
            color: var(--clr-bg);
        }

        .auth-visual__tagline {
            font-family: var(--ff-display);
            font-size: clamp(2.5rem, 4.5vw, 4rem);
            font-weight: var(--fw-light);
            line-height: 1.08;
            letter-spacing: -0.02em;
            color: var(--clr-bg);
            margin-top: var(--sp-6);
        }

        .auth-visual__tagline em {
            display: block;
            font-style: italic;
            color: var(--clr-accent);
        }

        .auth-visual__caption {
            font-size: var(--fs-xs);
            letter-spacing: var(--ls-widest);
            text-transform: uppercase;
            color: rgba(245,245,240,0.4);
        }

        .auth-visual__sep {
            width: 32px;
            height: 1px;
            background-color: var(--clr-accent);
            margin-block: var(--sp-5);
        }

        .auth-panel {
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: var(--sp-20) var(--sp-16);
            overflow-y: auto;
        }

        @media (max-width: 1100px) {
            .auth-panel { padding: var(--sp-12) var(--sp-10); }
        }

        .password-toggle {
            position: relative;
        }

        .password-toggle .form-control { padding-right: var(--sp-10); }

        .password-toggle__btn {
            position: absolute;
            right: var(--sp-4);
            top: 50%;
            transform: translateY(-50%);
            color: var(--clr-text-muted);
            background: none;
            border: none;
            cursor: pointer;
            padding: var(--sp-1);
            line-height: 1;
            transition: color var(--duration-fast) var(--ease-out);
        }

        .password-toggle__btn:hover { color: var(--clr-text); }
    </style>
</head>
<body>

<main>
<section class="auth-section" aria-label="Sign in">

    <!-- ── Left: Brand Visual Panel ──────────────────────────────── -->
    <div class="auth-visual" aria-hidden="true">
        <div class="auth-visual__top">
            <span class="auth-visual__logo">VENDUXE</span>
            <div class="auth-visual__sep"></div>
            <p class="auth-visual__tagline">
                Dressed in<br>
                <em>quiet authority.</em>
            </p>
        </div>
        <div class="auth-visual__bottom">
            <p class="auth-visual__caption">New Season — Double Gauze &amp; Waffle Weave</p>
        </div>
    </div>

    <!-- ── Right: Form Panel ─────────────────────────────────────── -->
    <div class="auth-panel">

        <div style="max-width: 400px; width: 100%;">

            <!-- Page heading -->
            <p class="label-caps muted" style="margin-bottom: var(--sp-3);">Welcome back</p>
            <h1 class="auth-title">Sign In</h1>
            <p class="auth-subtitle">
                Access your Venduxe account to continue shopping.
            </p>

            <!-- Flash message -->
            <?php if ($signedOut): ?>
                <div class="alert alert--info" role="alert" style="margin-bottom: var(--sp-6);">
                    <span>You have been signed out successfully.</span>
                </div>
            <?php elseif ($flash): ?>
                <div class="alert alert--<?= htmlspecialchars($flash['type'], ENT_QUOTES, 'UTF-8') ?>" role="alert" style="margin-bottom: var(--sp-6);">
                    <span><?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            <?php endif; ?>

            <!-- Login form -->
            <form
                id="login-form"
                class="form"
                method="POST"
                action="<?= BASE_URL ?>/login.php"
                novalidate
                aria-label="Sign in form"
            >
                <!-- Email -->
                <div class="form-group">
                    <label class="form-label" for="email">Email Address</label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        class="form-control"
                        placeholder="your@email.com"
                        value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        autocomplete="email"
                        required
                        aria-required="true"
                    >
                </div>

                <!-- Password -->
                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <div class="password-toggle">
                        <input
                            id="password"
                            name="password"
                            type="password"
                            class="form-control"
                            placeholder="••••••••"
                            autocomplete="current-password"
                            required
                            aria-required="true"
                        >
                        <button
                            type="button"
                            class="password-toggle__btn"
                            id="toggle-password"
                            aria-label="Show password"
                            title="Toggle password visibility"
                        >
                            <svg id="eye-icon" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Submit -->
                <button
                    id="login-submit"
                    type="submit"
                    class="btn-primary btn--full btn--lg"
                    style="margin-top: var(--sp-2);"
                >
                    Sign In
                </button>
            </form>

            <!-- Register link -->
            <p class="auth-footer-link">
                Don't have an account?
                <a href="<?= BASE_URL ?>/register.php">Create one — it's free.</a>
            </p>

        </div>
    </div>

</section>
</main>

<script>
/* ── Password visibility toggle ────────────────────────────────────────────── */
(function () {
    const btn   = document.getElementById('toggle-password');
    const field = document.getElementById('password');
    const icon  = document.getElementById('eye-icon');

    if (!btn || !field) return;

    const eyeOpen = `<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>`;
    const eyeOff  = `<line x1="17.94" y1="17.94" x2="22.99" y2="23"/><line x1="1" y1="1" x2="6" y2="6"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><path d="M6.24 6.24A18.45 18.45 0 0 0 1 12s4 8 11 8a9.08 9.08 0 0 0 5.25-1.67"/><line x1="1" y1="1" x2="22.99" y2="23"/>`;

    btn.addEventListener('click', () => {
        const isPassword = field.type === 'password';
        field.type       = isPassword ? 'text' : 'password';
        icon.innerHTML   = isPassword ? eyeOff : eyeOpen;
        btn.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
    });
})();

/* ── Client-side validation feedback ───────────────────────────────────────── */
(function () {
    const form   = document.getElementById('login-form');
    const submit = document.getElementById('login-submit');

    if (!form) return;

    form.addEventListener('submit', function (e) {
        const email    = form.querySelector('#email');
        const password = form.querySelector('#password');
        let   valid    = true;

        [email, password].forEach(el => el.classList.remove('form-control--error'));

        if (!email.value.trim() || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value)) {
            email.classList.add('form-control--error');
            email.focus();
            valid = false;
        }

        if (!password.value) {
            password.classList.add('form-control--error');
            if (valid) password.focus();
            valid = false;
        }

        if (!valid) {
            e.preventDefault();
            return;
        }

        // Loading state on submit
        submit.classList.add('btn--loading');
        submit.disabled = true;
        submit.textContent = 'Signing in…';
    });
})();
</script>

</body>
</html>
