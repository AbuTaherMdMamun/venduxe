<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ── Redirect already-authenticated users ─────────────────────────────────────
if (!empty($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/customer/dashboard.php');
    exit;
}

// ── Run the controller on POST ────────────────────────────────────────────────
require_once __DIR__ . '/controllers/AuthController.php';

$auth = new AuthController($conn);
$auth->handleRegister(); // exits on success; falls through on GET

// ── Repopulate old form values after validation failure ───────────────────────
$old = $_SESSION['reg_old'] ?? [];
unset($_SESSION['reg_old']);

// ── Read & clear flash ────────────────────────────────────────────────────────
$flash = AuthController::getFlash();

// ── Page meta ─────────────────────────────────────────────────────────────────
$pageTitle       = 'Create Account — Venduxe';
$metaDescription = 'Create your Venduxe account to explore and shop our luxury minimalist collection.';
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

        .auth-visual::before {
            content: '';
            position: absolute;
            inset: 0;
            background-image:
                radial-gradient(ellipse at 75% 25%, rgba(168,152,128,0.22) 0%, transparent 55%),
                radial-gradient(ellipse at 15% 85%, rgba(168,152,128,0.12) 0%, transparent 60%);
            pointer-events: none;
        }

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

        .auth-visual__features {
            display: flex;
            flex-direction: column;
            gap: var(--sp-4);
        }

        .auth-visual__feature {
            display: flex;
            align-items: center;
            gap: var(--sp-3);
        }

        .auth-visual__feature-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background-color: var(--clr-accent);
            flex-shrink: 0;
        }

        .auth-visual__feature-text {
            font-size: var(--fs-xs);
            letter-spacing: var(--ls-wider);
            text-transform: uppercase;
            color: rgba(245,245,240,0.55);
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
            padding: var(--sp-16) var(--sp-16);
            overflow-y: auto;
        }

        @media (max-width: 1100px) {
            .auth-panel { padding: var(--sp-10) var(--sp-10); }
        }

        .password-toggle { position: relative; }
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

        /* Password strength meter */
        .strength-meter {
            display: flex;
            gap: 4px;
            margin-top: var(--sp-2);
        }
        .strength-bar {
            flex: 1;
            height: 2px;
            background-color: var(--clr-border);
            border-radius: 1px;
            transition: background-color var(--duration-base) var(--ease-out);
        }
        .strength-bar.weak   { background-color: var(--clr-error); }
        .strength-bar.fair   { background-color: #C08030; }
        .strength-bar.good   { background-color: #7A9A6A; }
        .strength-bar.strong { background-color: var(--clr-success); }

        .strength-label {
            font-size: var(--fs-xs);
            color: var(--clr-text-muted);
            margin-top: var(--sp-1);
            min-height: 1em;
            transition: color var(--duration-fast) var(--ease-out);
        }
    </style>
</head>
<body>

<main>
<section class="auth-section" aria-label="Create account">

    <!-- ── Left: Brand Visual Panel ──────────────────────────────── -->
    <div class="auth-visual" aria-hidden="true">
        <div class="auth-visual__top">
            <span class="auth-visual__logo">VENDUXE</span>
            <div class="auth-visual__sep"></div>
            <p class="auth-visual__tagline">
                Begin with<br>
                <em>intention.</em>
            </p>
        </div>
        <div class="auth-visual__bottom">
            <div class="auth-visual__features">
                <div class="auth-visual__feature">
                    <span class="auth-visual__feature-dot"></span>
                    <span class="auth-visual__feature-text">Curated Minimalist Pieces</span>
                </div>
                <div class="auth-visual__feature">
                    <span class="auth-visual__feature-dot"></span>
                    <span class="auth-visual__feature-text">Saved Wishlists & Order History</span>
                </div>
                <div class="auth-visual__feature">
                    <span class="auth-visual__feature-dot"></span>
                    <span class="auth-visual__feature-text">Seamless Checkout Experience</span>
                </div>
            </div>
        </div>
    </div>

    <!-- ── Right: Registration Form Panel ───────────────────────── -->
    <div class="auth-panel">

        <div style="max-width: 420px; width: 100%;">

            <!-- Heading -->
            <p class="label-caps muted" style="margin-bottom: var(--sp-3);">New customer</p>
            <h1 class="auth-title">Create Account</h1>
            <p class="auth-subtitle">
                Join Venduxe and explore considered clothing for the discerning individual.
            </p>

            <!-- Flash message -->
            <?php if ($flash): ?>
                <div class="alert alert--<?= htmlspecialchars($flash['type'], ENT_QUOTES, 'UTF-8') ?>" role="alert" style="margin-bottom: var(--sp-6);">
                    <span><?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            <?php endif; ?>

            <!-- Registration form -->
            <form
                id="register-form"
                class="form"
                method="POST"
                action="<?= BASE_URL ?>/register.php"
                novalidate
                aria-label="Create account form"
            >
                <!-- Full name -->
                <div class="form-group">
                    <label class="form-label" for="name">Full Name</label>
                    <input
                        id="name"
                        name="name"
                        type="text"
                        class="form-control"
                        placeholder="Your full name"
                        value="<?= htmlspecialchars($old['name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        autocomplete="name"
                        required
                        aria-required="true"
                        minlength="2"
                        maxlength="100"
                    >
                </div>

                <!-- Email -->
                <div class="form-group">
                    <label class="form-label" for="email">Email Address</label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        class="form-control"
                        placeholder="your@email.com"
                        value="<?= htmlspecialchars($old['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        autocomplete="email"
                        required
                        aria-required="true"
                    >
                </div>

                <!-- Password -->
                <div class="form-group">
                    <label class="form-label" for="password">
                        Password
                        <span class="muted" style="font-size:var(--fs-xs); text-transform:none; letter-spacing:0;">
                            (min. 8 chars, 1 uppercase, 1 number)
                        </span>
                    </label>
                    <div class="password-toggle">
                        <input
                            id="password"
                            name="password"
                            type="password"
                            class="form-control"
                            placeholder="••••••••"
                            autocomplete="new-password"
                            required
                            aria-required="true"
                            minlength="8"
                            aria-describedby="strength-label"
                        >
                        <button
                            type="button"
                            class="password-toggle__btn"
                            id="toggle-password"
                            aria-label="Show password"
                        >
                            <svg id="eye-icon" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                        </button>
                    </div>
                    <!-- Strength meter -->
                    <div class="strength-meter" aria-hidden="true">
                        <div class="strength-bar" id="bar-1"></div>
                        <div class="strength-bar" id="bar-2"></div>
                        <div class="strength-bar" id="bar-3"></div>
                        <div class="strength-bar" id="bar-4"></div>
                    </div>
                    <span class="strength-label" id="strength-label" aria-live="polite"></span>
                </div>

                <!-- Confirm password -->
                <div class="form-group">
                    <label class="form-label" for="password_confirm">Confirm Password</label>
                    <div class="password-toggle">
                        <input
                            id="password_confirm"
                            name="password_confirm"
                            type="password"
                            class="form-control"
                            placeholder="••••••••"
                            autocomplete="new-password"
                            required
                            aria-required="true"
                        >
                        <button
                            type="button"
                            class="password-toggle__btn"
                            id="toggle-confirm"
                            aria-label="Show confirm password"
                        >
                            <svg id="eye-icon-2" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                        </button>
                    </div>
                    <span class="form-error" id="match-error" aria-live="polite" style="display:none;">
                        Passwords do not match.
                    </span>
                </div>

                <!-- Submit -->
                <button
                    id="register-submit"
                    type="submit"
                    class="btn-primary btn--full btn--lg"
                    style="margin-top: var(--sp-2);"
                >
                    Create Account
                </button>

                <p class="form-hint text-center" style="margin-top: var(--sp-3);">
                    By creating an account you agree to our
                    <a href="#" style="color: var(--clr-accent); border-bottom: 1px solid currentColor;">Privacy Policy</a>.
                </p>

            </form>

            <!-- Sign-in link -->
            <p class="auth-footer-link">
                Already have an account?
                <a href="<?= BASE_URL ?>/login.php">Sign in here.</a>
            </p>

        </div>
    </div>

</section>
</main>

<script>
/* ── Password visibility toggles ────────────────────────────────────────────── */
(function () {
    const eyeOpen = `<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>`;
    const eyeOff  = `<line x1="17.94" y1="17.94" x2="22.99" y2="23"/><line x1="1" y1="1" x2="6" y2="6"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><path d="M6.24 6.24A18.45 18.45 0 0 0 1 12s4 8 11 8a9.08 9.08 0 0 0 5.25-1.67"/><line x1="1" y1="1" x2="22.99" y2="23"/>`;

    function makeToggle(btnId, fieldId, iconId) {
        const btn   = document.getElementById(btnId);
        const field = document.getElementById(fieldId);
        const icon  = document.getElementById(iconId);
        if (!btn || !field) return;

        btn.addEventListener('click', () => {
            const show   = field.type === 'password';
            field.type   = show ? 'text' : 'password';
            icon.innerHTML = show ? eyeOff : eyeOpen;
            btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        });
    }

    makeToggle('toggle-password', 'password',         'eye-icon');
    makeToggle('toggle-confirm',  'password_confirm', 'eye-icon-2');
})();

/* ── Password strength meter ────────────────────────────────────────────────── */
(function () {
    const pwField = document.getElementById('password');
    const bars    = [1, 2, 3, 4].map(n => document.getElementById('bar-' + n));
    const label   = document.getElementById('strength-label');

    if (!pwField) return;

    const levels = [
        { label: '',         cls: '' },
        { label: 'Weak',     cls: 'weak' },
        { label: 'Fair',     cls: 'fair' },
        { label: 'Good',     cls: 'good' },
        { label: 'Strong',   cls: 'strong' },
    ];

    function score(pw) {
        let s = 0;
        if (pw.length >= 8)                  s++;
        if (/[A-Z]/.test(pw))                s++;
        if (/[0-9]/.test(pw))                s++;
        if (/[^A-Za-z0-9]/.test(pw))         s++;
        return s;
    }

    pwField.addEventListener('input', () => {
        const pw  = pwField.value;
        const lvl = pw.length === 0 ? 0 : Math.max(1, score(pw));

        bars.forEach((bar, i) => {
            bar.className = 'strength-bar';
            if (i < lvl) bar.classList.add(levels[lvl].cls);
        });

        label.textContent = levels[lvl].label;
        label.style.color = lvl === 1 ? 'var(--clr-error)'
                          : lvl === 2 ? '#C08030'
                          : lvl === 3 ? '#7A9A6A'
                          : lvl === 4 ? 'var(--clr-success)'
                          : 'var(--clr-text-muted)';
    });
})();

/* ── Confirm password match indicator ──────────────────────────────────────── */
(function () {
    const pw      = document.getElementById('password');
    const confirm = document.getElementById('password_confirm');
    const errSpan = document.getElementById('match-error');

    if (!confirm) return;

    function check() {
        const mismatch = confirm.value.length > 0 && pw.value !== confirm.value;
        errSpan.style.display = mismatch ? 'block' : 'none';
    }

    confirm.addEventListener('input', check);
    pw.addEventListener('input', check);
})();

/* ── Client-side pre-submit validation ─────────────────────────────────────── */
(function () {
    const form   = document.getElementById('register-form');
    const submit = document.getElementById('register-submit');

    if (!form) return;

    form.addEventListener('submit', function (e) {
        const name    = form.querySelector('#name');
        const email   = form.querySelector('#email');
        const pw      = form.querySelector('#password');
        const confirm = form.querySelector('#password_confirm');
        let   valid   = true;

        [name, email, pw, confirm].forEach(el => el.classList.remove('form-control--error'));

        if (!name.value.trim() || name.value.trim().length < 2) {
            name.classList.add('form-control--error');
            name.focus();
            valid = false;
        }

        if (!email.value.trim() || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value)) {
            email.classList.add('form-control--error');
            if (valid) email.focus();
            valid = false;
        }

        if (pw.value.length < 8 || !/[A-Z]/.test(pw.value) || !/[0-9]/.test(pw.value)) {
            pw.classList.add('form-control--error');
            if (valid) pw.focus();
            valid = false;
        }

        if (pw.value !== confirm.value) {
            confirm.classList.add('form-control--error');
            if (valid) confirm.focus();
            valid = false;
        }

        if (!valid) { e.preventDefault(); return; }

        submit.classList.add('btn--loading');
        submit.disabled    = true;
        submit.textContent = 'Creating account…';
    });
})();
</script>

</body>
</html>
