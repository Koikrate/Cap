<?php
require_once '../includes/config.php';
require_once '../includes/db.php';

session_name('dcms_patient'); // Must be before session_start — isolates patient cookies from admin
if (session_status() === PHP_SESSION_NONE) { session_start(); }

if (isset($_SESSION['patient_id'])) { header('Location: book.php'); exit(); }

$error   = '';
$success = '';
$view    = $_GET['view'] ?? 'login';

// ============================================================
// GOOGLE SIGN-IN
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['google_credential'])) {
    $id_token = trim($_POST['google_credential'] ?? '');
    if (!$id_token) {
        $error = 'Google sign-in failed. Please try again.';
    } else {
        $parts   = explode('.', $id_token);
        $raw     = $parts[1] ?? '';
        $padded  = str_pad(strtr($raw, '-_', '+/'), strlen($raw) + (4 - strlen($raw) % 4) % 4, '=');
        $payload = json_decode(base64_decode($padded), true);

        $google_email = $payload['email']       ?? '';
        $google_first = $payload['given_name']  ?? 'User';
        $google_last  = $payload['family_name'] ?? '';

        if (!$google_email) {
            $error = 'Could not retrieve your Google account email.';
        } else {
            $stmt = $conn->prepare("SELECT * FROM patient_accounts WHERE email = ? LIMIT 1");
            $stmt->bind_param('s', $google_email);
            $stmt->execute();
            $account = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$account) {
                $placeholder = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);
                $empty_phone = '';
                $ins = $conn->prepare("INSERT INTO patient_accounts (first_name, last_name, email, phone, password) VALUES (?,?,?,?,?)");
                $ins->bind_param('sssss', $google_first, $google_last, $google_email, $empty_phone, $placeholder);
                $ins->execute();
                $nid = $conn->insert_id;
                $ins->close();
                $account = $conn->query("SELECT * FROM patient_accounts WHERE id = $nid LIMIT 1")->fetch_assoc();
            }

            $_SESSION['patient_id']    = $account['id'];
            $_SESSION['patient_name']  = trim($account['first_name'] . ' ' . $account['last_name']);
            $_SESSION['patient_email'] = $account['email'];
            $_SESSION['patient_phone'] = $account['phone'];
            header('Location: book.php'); exit();
        }
    }
}

// ============================================================
// REGISTER
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    $first = trim($_POST['first_name']  ?? '');
    $last  = trim($_POST['last_name']   ?? '');
    $email = trim($_POST['email']       ?? '');
    $phone = trim($_POST['phone']       ?? '');
    $pass  = $_POST['password']         ?? '';
    $pass2 = $_POST['confirm_password'] ?? '';
    $view  = 'register';

    if (!$first || !$last || !$email || !$phone || !$pass) {
        $error = 'All fields are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (!preg_match('/^(09|\+639)\d{9}$/', $phone)) {
        $error = 'Enter a valid Philippine phone number (09XXXXXXXXX).';
    } elseif (strlen($pass) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($pass !== $pass2) {
        $error = 'Passwords do not match.';
    } else {
        $chk = $conn->prepare("SELECT id FROM patient_accounts WHERE email = ? LIMIT 1");
        $chk->bind_param('s', $email); $chk->execute();
        $exists = $chk->get_result()->fetch_assoc(); $chk->close();

        if ($exists) {
            $error = 'That email is already registered. Please sign in instead.';
        } else {
            $hashed = password_hash($pass, PASSWORD_BCRYPT);
            $ins    = $conn->prepare("INSERT INTO patient_accounts (first_name, last_name, email, phone, password) VALUES (?,?,?,?,?)");
            $ins->bind_param('sssss', $first, $last, $email, $phone, $hashed);
            $ins->execute(); $ins->close();
            $success = 'Account created! You can now sign in.';
            $view    = 'login';
        }
    }
}

// ============================================================
// LOGIN
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $email = trim($_POST['email']    ?? '');
    $pass  = trim($_POST['password'] ?? '');

    if (!$email || !$pass) {
        $error = 'Email and password are required.';
    } else {
        $stmt = $conn->prepare("SELECT * FROM patient_accounts WHERE email = ? LIMIT 1");
        $stmt->bind_param('s', $email); $stmt->execute();
        $account = $stmt->get_result()->fetch_assoc(); $stmt->close();

        if ($account && password_verify($pass, $account['password'])) {
            $_SESSION['patient_id']    = $account['id'];
            $_SESSION['patient_name']  = trim($account['first_name'] . ' ' . $account['last_name']);
            $_SESSION['patient_email'] = $account['email'];
            $_SESSION['patient_phone'] = $account['phone'];
            header('Location: book.php'); exit();
        } else {
            $error = 'Incorrect email or password.';
        }
    }
}

// ============================================================
// FORGOT PASSWORD
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['forgot'])) {
    $email = trim($_POST['email'] ?? '');
    $view  = 'forgot';

    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $stmt = $conn->prepare("SELECT id FROM patient_accounts WHERE email = ? LIMIT 1");
        $stmt->bind_param('s', $email); $stmt->execute();
        $found = $stmt->get_result()->fetch_assoc(); $stmt->close();

        if ($found) {
            $token   = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
            $upd = $conn->prepare("UPDATE patient_accounts SET reset_token = ?, reset_expires = ? WHERE id = ?");
            $upd->bind_param('ssi', $token, $expires, $found['id']); $upd->execute(); $upd->close();
            $success = 'RESET_LINK:' . BASE_URL . 'public/login.php?view=reset&token=' . $token;
        } else {
            $success = 'If that email is registered, a reset link has been generated.';
        }
    }
}

// ============================================================
// RESET PASSWORD
// ============================================================
$reset_token_val = $_GET['token'] ?? '';
if ($view === 'reset' && !$reset_token_val) { $view = 'login'; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset'])) {
    $token = trim($_POST['reset_token'] ?? '');
    $pass  = $_POST['new_password']     ?? '';
    $pass2 = $_POST['confirm_password'] ?? '';
    $view  = 'reset'; $reset_token_val = $token;

    if (!$token || !$pass || !$pass2) { $error = 'All fields are required.'; }
    elseif (strlen($pass) < 6)        { $error = 'Password must be at least 6 characters.'; }
    elseif ($pass !== $pass2)         { $error = 'Passwords do not match.'; }
    else {
        $now  = date('Y-m-d H:i:s');
        $stmt = $conn->prepare("SELECT id FROM patient_accounts WHERE reset_token = ? AND reset_expires > ? LIMIT 1");
        $stmt->bind_param('ss', $token, $now); $stmt->execute();
        $acct = $stmt->get_result()->fetch_assoc(); $stmt->close();

        if (!$acct) {
            $error = 'This link has expired or is invalid. Please request a new one.';
        } else {
            $hashed = password_hash($pass, PASSWORD_BCRYPT);
            $upd    = $conn->prepare("UPDATE patient_accounts SET password = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?");
            $upd->bind_param('si', $hashed, $acct['id']); $upd->execute(); $upd->close();
            $success = 'Password updated! You can now sign in.';
            $view    = 'login';
        }
    }
}

$reset_link_to_show = '';
if (str_starts_with($success, 'RESET_LINK:')) {
    $reset_link_to_show = substr($success, 11);
    $success = 'Reset link generated — copy the link below and open it in your browser.';
}

$google_client_id = defined('GOOGLE_CLIENT_ID') ? GOOGLE_CLIENT_ID : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book a Dental Appointment — DentalCare Clinic</title>
    <meta name="description" content="Sign in or register to book your dental appointment online at DentalCare Clinic.">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <?php if ($google_client_id): ?>
    <script src="https://accounts.google.com/gsi/client" async defer></script>
    <?php endif; ?>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --teal:        #0d9488;
            --teal-dark:   #0f766e;
            --teal-light:  #f0fdfa;
            --teal-mid:    #99f6e4;
            --teal-border: #ccfbf1;
            --warm:        #fef9f0;
            --accent:      #f59e0b;
            --text:        #111827;
            --muted:       #6b7280;
            --border:      #e5e7eb;
            --white:       #ffffff;
            --err-bg:      #fef2f2;
            --err-border:  #fecaca;
            --err-text:    #991b1b;
            --ok-bg:       #f0fdf4;
            --ok-border:   #bbf7d0;
            --ok-text:     #166534;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: var(--warm);
            min-height: 100vh;
            display: flex;
            align-items: stretch;
        }

        /* ---- LEFT PANEL ---- */
        .left-panel {
            width: 420px;
            flex-shrink: 0;
            background: linear-gradient(160deg, #134e4a 0%, #0d9488 45%, #0f766e 100%);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 40px 38px;
            position: relative;
            overflow: hidden;
        }
        .left-panel::before {
            content: '';
            position: absolute;
            width: 280px; height: 280px;
            border-radius: 50%;
            background: rgba(255,255,255,0.06);
            top: -60px; right: -80px;
        }
        .left-panel::after {
            content: '';
            position: absolute;
            width: 200px; height: 200px;
            border-radius: 50%;
            background: rgba(255,255,255,0.04);
            bottom: 40px; left: -60px;
        }
        .panel-logo {
            display: flex;
            align-items: center;
            gap: 12px;
            z-index: 1;
        }
        .logo-icon {
            width: 46px; height: 46px;
            background: rgba(255,255,255,0.18);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            backdrop-filter: blur(4px);
        }
        .logo-name {
            font-size: 1.15rem;
            font-weight: 800;
            color: white;
            line-height: 1.2;
        }
        .logo-sub {
            font-size: 0.72rem;
            color: rgba(255,255,255,0.55);
            font-weight: 400;
        }
        .panel-main { z-index: 1; }
        .panel-main h2 {
            font-size: 1.75rem;
            font-weight: 800;
            color: white;
            line-height: 1.25;
            margin-bottom: 14px;
        }
        .panel-main h2 span { color: var(--teal-mid); }
        .panel-main p {
            font-size: 0.875rem;
            color: rgba(255,255,255,0.6);
            line-height: 1.6;
            margin-bottom: 28px;
        }
        .feature-list { list-style: none; display: flex; flex-direction: column; gap: 12px; }
        .feature-list li {
            display: flex;
            align-items: center;
            gap: 11px;
            font-size: 0.85rem;
            color: rgba(255,255,255,0.82);
        }
        .feature-list li .fi {
            width: 30px; height: 30px;
            background: rgba(255,255,255,0.12);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            flex-shrink: 0;
        }
        .panel-footer {
            z-index: 1;
            font-size: 0.7rem;
            color: rgba(255,255,255,0.3);
        }

        /* ---- RIGHT PANEL ---- */
        .right-panel {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 32px 24px;
            overflow-y: auto;
        }
        .form-box {
            width: 100%;
            max-width: 400px;
            animation: fadeUp 0.35s ease;
        }
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(14px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .form-title {
            font-size: 1.55rem;
            font-weight: 800;
            color: var(--text);
            margin-bottom: 3px;
        }
        .form-sub {
            font-size: 0.82rem;
            color: var(--muted);
            margin-bottom: 22px;
        }

        /* ---- FORM ELEMENTS ---- */
        .fg { margin-bottom: 14px; }
        label {
            display: block;
            font-size: 0.78rem;
            font-weight: 600;
            color: #374151;
            margin-bottom: 5px;
        }
        .input-wrap { position: relative; }
        .input-wrap i.ico {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: #9ca3af;
            font-size: 15px;
            pointer-events: none;
        }
        input {
            width: 100%;
            padding: 10px 13px 10px 38px;
            border: 1.5px solid var(--border);
            border-radius: 9px;
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.875rem;
            color: var(--text);
            background: var(--white);
            outline: none;
            transition: border-color 0.15s, box-shadow 0.15s;
        }
        input:focus {
            border-color: var(--teal);
            box-shadow: 0 0 0 3px rgba(13,148,136,0.12);
        }
        input.no-icon { padding-left: 13px; }
        .hint { font-size: 0.69rem; color: #9ca3af; margin-top: 3px; }
        .row2 { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 14px; }
        .row2 input { padding-left: 13px; }

        /* password toggle */
        .pw-wrap { position: relative; }
        .pw-wrap input { padding-right: 38px; }
        .pw-toggle {
            position: absolute;
            right: 12px; top: 50%;
            transform: translateY(-50%);
            color: #9ca3af;
            cursor: pointer;
            font-size: 15px;
            background: none;
            border: none;
            padding: 0;
            line-height: 1;
        }
        .pw-toggle:hover { color: var(--teal); }

        /* ---- BUTTONS ---- */
        .btn {
            width: 100%;
            padding: 11px;
            border: none;
            border-radius: 9px;
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.88rem;
            font-weight: 700;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.15s;
            margin-top: 4px;
        }
        .btn-teal { background: var(--teal); color: #fff; }
        .btn-teal:hover { background: var(--teal-dark); transform: translateY(-1px); box-shadow: 0 4px 14px rgba(13,148,136,0.25); }
        .btn-google {
            background: var(--white);
            color: #374151;
            border: 1.5px solid var(--border);
            margin-top: 10px;
        }
        .btn-google:hover { background: #f9fafb; border-color: #d1d5db; }
        .btn-google img { width: 17px; height: 17px; }

        /* ---- DIVIDER ---- */
        .divider {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 14px 0;
            color: #d1d5db;
            font-size: 0.7rem;
        }
        .divider::before, .divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: var(--border);
        }

        /* ---- ALERTS ---- */
        .alert {
            padding: 10px 13px;
            border-radius: 9px;
            font-size: 0.81rem;
            margin-bottom: 16px;
            display: flex;
            gap: 9px;
            align-items: flex-start;
            line-height: 1.45;
        }
        .alert i { margin-top: 1px; flex-shrink: 0; }
        .alert-err  { background: var(--err-bg);  border: 1px solid var(--err-border);  color: var(--err-text); }
        .alert-ok   { background: var(--ok-bg);   border: 1px solid var(--ok-border);   color: var(--ok-text); }

        /* ---- FOOTER LINKS ---- */
        .link-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 16px;
            font-size: 0.79rem;
            color: var(--muted);
            flex-wrap: wrap;
            gap: 6px;
        }
        a.lnk { color: var(--teal); font-weight: 700; text-decoration: none; }
        a.lnk:hover { text-decoration: underline; }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: var(--muted);
            font-size: 0.79rem;
            text-decoration: none;
            margin-bottom: 18px;
            font-weight: 500;
        }
        .back-btn:hover { color: var(--text); }

        .reset-box {
            background: var(--teal-light);
            border: 1.5px solid var(--teal-border);
            border-radius: 9px;
            padding: 13px;
            margin-top: 10px;
            word-break: break-all;
            font-size: 0.73rem;
            color: var(--teal-dark);
            line-height: 1.6;
        }
        .reset-box a { color: var(--teal); font-weight: 700; }

        /* ---- MOBILE ---- */
        @media (max-width: 820px) {
            body { flex-direction: column; }
            .left-panel {
                width: 100%;
                padding: 24px 22px;
                min-height: auto;
            }
            .left-panel::before, .left-panel::after { display: none; }
            .panel-main { display: none; }
            .panel-footer { display: none; }
            .right-panel { padding: 24px 18px; }
        }
    </style>
</head>
<body>

<!-- ============================================================
     LEFT PANEL
============================================================ -->
<div class="left-panel">
    <div class="panel-logo">
        <div class="logo-icon">🦷</div>
        <div>
            <div class="logo-name">DentalCare Clinic</div>
            <div class="logo-sub">Online Booking Portal</div>
        </div>
    </div>

    <div class="panel-main">
        <h2>Your smile is<br><span>in good hands.</span></h2>
        <p>Book your dental appointment in minutes — no phone calls, no waiting. Just pick a service, choose your time, and you're set.</p>
        <ul class="feature-list">
            <li><div class="fi">📅</div> See real-time available slots</li>
            <li><div class="fi">⚡</div> Instant booking confirmation request</li>
            <li><div class="fi">🔒</div> Your information stays private</li>
            <li><div class="fi">📋</div> View your booking history anytime</li>
        </ul>
    </div>

    <div class="panel-footer">
        DentalCare Clinic &copy; <?php echo date('Y'); ?> &mdash; Your dental health, our priority
    </div>
</div>

<!-- ============================================================
     RIGHT PANEL
============================================================ -->
<div class="right-panel">
<div class="form-box">

<?php if ($view === 'login'): ?>
<!-- LOGIN -->
<div class="form-title">Welcome back 👋</div>
<p class="form-sub">Sign in to book your appointment</p>

<?php if ($error): ?>
<div class="alert alert-err"><i class="bi bi-exclamation-circle-fill"></i><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>
<?php if ($success): ?>
<div class="alert alert-ok"><i class="bi bi-check-circle-fill"></i><?php echo htmlspecialchars($success); ?></div>
<?php endif; ?>

<form method="POST">
    <div class="fg">
        <label>Email Address</label>
        <div class="input-wrap">
            <i class="bi bi-envelope ico"></i>
            <input type="email" name="email" placeholder="your@email.com" required autocomplete="email">
        </div>
    </div>
    <div class="fg">
        <label>Password</label>
        <div class="input-wrap pw-wrap">
            <i class="bi bi-lock ico"></i>
            <input type="password" name="password" id="pwLogin" placeholder="Your password" required autocomplete="current-password">
            <button type="button" class="pw-toggle" onclick="togglePw('pwLogin',this)"><i class="bi bi-eye"></i></button>
        </div>
    </div>
    <button type="submit" name="login" class="btn btn-teal">
        <i class="bi bi-box-arrow-in-right"></i> Sign In
    </button>
</form>

<div class="divider">or</div>

<?php if ($google_client_id): ?>
<form method="POST" id="googleForm">
    <input type="hidden" name="google_credential" id="googleCredentialInput">
    <div id="g_id_onload" data-client_id="<?php echo htmlspecialchars($google_client_id); ?>"
         data-callback="handleGoogleSignIn" data-auto_prompt="false"></div>
    <button type="button" class="btn btn-google" onclick="google.accounts.id.prompt()">
        <img src="https://www.gstatic.com/firebasejs/ui/2.0.0/images/auth/google.svg" alt="">
        Continue with Google
    </button>
</form>
<?php else: ?>
<button type="button" class="btn btn-google" onclick="alert('Google Sign-In is not configured yet.\n\nTo enable it:\n1. Go to console.cloud.google.com\n2. Create OAuth 2.0 credentials\n3. Add to includes/config.php:\n   define(\'GOOGLE_CLIENT_ID\', \'your-id.apps.googleusercontent.com\');')">
    <img src="https://www.gstatic.com/firebasejs/ui/2.0.0/images/auth/google.svg" alt="">
    Continue with Google
</button>
<?php endif; ?>

<div class="link-row">
    <a href="login.php?view=forgot" class="lnk">Forgot password?</a>
    <span>No account? <a href="login.php?view=register" class="lnk">Register free</a></span>
</div>


<?php elseif ($view === 'register'): ?>
<!-- REGISTER -->
<a href="login.php" class="back-btn"><i class="bi bi-arrow-left"></i> Back to Sign In</a>
<div class="form-title">Create Account</div>
<p class="form-sub">Register to book appointments online — it's free</p>

<?php if ($error): ?>
<div class="alert alert-err"><i class="bi bi-exclamation-circle-fill"></i><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>

<form method="POST">
    <div class="row2">
        <div>
            <label>First Name *</label>
            <input type="text" name="first_name" required placeholder="Juan" value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>">
        </div>
        <div>
            <label>Last Name *</label>
            <input type="text" name="last_name" required placeholder="Dela Cruz" value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>">
        </div>
    </div>
    <div class="fg">
        <label>Email Address *</label>
        <div class="input-wrap">
            <i class="bi bi-envelope ico"></i>
            <input type="email" name="email" required placeholder="your@email.com"
                   value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" autocomplete="email">
        </div>
        <div class="hint">Used to sign in and receive booking updates</div>
    </div>
    <div class="fg">
        <label>Contact Number *</label>
        <div class="input-wrap">
            <i class="bi bi-telephone ico"></i>
            <input type="text" name="phone" required placeholder="09XXXXXXXXX"
                   value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
        </div>
        <div class="hint">Philippine format — the clinic will use this to contact you</div>
    </div>
    <div class="fg">
        <label>Password *</label>
        <div class="input-wrap pw-wrap">
            <i class="bi bi-lock ico"></i>
            <input type="password" name="password" id="pwReg1" required placeholder="At least 6 characters" autocomplete="new-password">
            <button type="button" class="pw-toggle" onclick="togglePw('pwReg1',this)"><i class="bi bi-eye"></i></button>
        </div>
    </div>
    <div class="fg">
        <label>Confirm Password *</label>
        <div class="input-wrap pw-wrap">
            <i class="bi bi-lock ico"></i>
            <input type="password" name="confirm_password" id="pwReg2" required placeholder="Repeat password" autocomplete="new-password">
            <button type="button" class="pw-toggle" onclick="togglePw('pwReg2',this)"><i class="bi bi-eye"></i></button>
        </div>
    </div>
    <button type="submit" name="register" class="btn btn-teal">
        <i class="bi bi-person-check"></i> Create Account
    </button>
</form>

<div class="link-row" style="justify-content:center;margin-top:14px;">
    Already have an account? <a href="login.php" class="lnk" style="margin-left:4px;">Sign in</a>
</div>


<?php elseif ($view === 'forgot'): ?>
<!-- FORGOT PASSWORD -->
<a href="login.php" class="back-btn"><i class="bi bi-arrow-left"></i> Back to Sign In</a>
<div class="form-title">Forgot Password?</div>
<p class="form-sub">Enter your email and we'll generate a reset link for you</p>

<?php if ($error): ?>
<div class="alert alert-err"><i class="bi bi-exclamation-circle-fill"></i><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>
<?php if ($success): ?>
<div class="alert alert-ok"><i class="bi bi-check-circle-fill"></i><?php echo htmlspecialchars($success); ?></div>
<?php if ($reset_link_to_show): ?>
<div class="reset-box">
    <strong>Your reset link (valid 1 hour):</strong><br><br>
    <a href="<?php echo htmlspecialchars($reset_link_to_show); ?>"><?php echo htmlspecialchars($reset_link_to_show); ?></a>
</div>
<?php endif; ?>
<a href="login.php" class="btn btn-teal" style="display:flex;align-items:center;justify-content:center;gap:8px;margin-top:14px;text-decoration:none;">
    <i class="bi bi-arrow-left"></i> Back to Sign In
</a>
<?php else: ?>
<form method="POST">
    <div class="fg">
        <label>Email Address</label>
        <div class="input-wrap">
            <i class="bi bi-envelope ico"></i>
            <input type="email" name="email" required placeholder="your@email.com" autocomplete="email">
        </div>
    </div>
    <button type="submit" name="forgot" class="btn btn-teal">
        <i class="bi bi-key"></i> Get Reset Link
    </button>
</form>
<?php endif; ?>


<?php elseif ($view === 'reset'): ?>
<!-- RESET PASSWORD -->
<div class="form-title">Set New Password</div>
<p class="form-sub">Enter and confirm your new password</p>

<?php if ($error): ?>
<div class="alert alert-err"><i class="bi bi-exclamation-circle-fill"></i><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>
<?php if ($success): ?>
<div class="alert alert-ok"><i class="bi bi-check-circle-fill"></i><?php echo htmlspecialchars($success); ?></div>
<a href="login.php" class="btn btn-teal" style="display:flex;align-items:center;justify-content:center;gap:8px;margin-top:8px;text-decoration:none;">
    <i class="bi bi-box-arrow-in-right"></i> Sign In
</a>
<?php else: ?>
<form method="POST">
    <input type="hidden" name="reset_token" value="<?php echo htmlspecialchars($reset_token_val); ?>">
    <div class="fg">
        <label>New Password</label>
        <div class="input-wrap pw-wrap">
            <i class="bi bi-lock ico"></i>
            <input type="password" name="new_password" id="pwNew1" required placeholder="At least 6 characters" autocomplete="new-password">
            <button type="button" class="pw-toggle" onclick="togglePw('pwNew1',this)"><i class="bi bi-eye"></i></button>
        </div>
    </div>
    <div class="fg">
        <label>Confirm New Password</label>
        <div class="input-wrap pw-wrap">
            <i class="bi bi-lock ico"></i>
            <input type="password" name="confirm_password" id="pwNew2" required placeholder="Repeat new password" autocomplete="new-password">
            <button type="button" class="pw-toggle" onclick="togglePw('pwNew2',this)"><i class="bi bi-eye"></i></button>
        </div>
    </div>
    <button type="submit" name="reset" class="btn btn-teal">
        <i class="bi bi-shield-check"></i> Update Password
    </button>
</form>
<?php endif; ?>

<?php endif; ?>

</div><!-- /form-box -->
</div><!-- /right-panel -->

<script>
function togglePw(id, btn) {
    var inp = document.getElementById(id);
    var showing = inp.type === 'text';
    inp.type = showing ? 'password' : 'text';
    btn.innerHTML = showing ? '<i class="bi bi-eye"></i>' : '<i class="bi bi-eye-slash"></i>';
}
<?php if ($google_client_id): ?>
function handleGoogleSignIn(response) {
    document.getElementById('googleCredentialInput').value = response.credential;
    document.getElementById('googleForm').submit();
}
<?php endif; ?>
</script>

</body>
</html>
