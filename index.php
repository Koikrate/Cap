<?php
require_once 'includes/config.php';
session_name('dcms_admin'); // MUST be before session_start — keeps admin cookie separate from patient portal
session_start();

if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit();
}

require_once 'includes/db.php';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (empty($username) || empty($password)) {
        $error = 'Please enter your username and password.';
    } else {
        $stmt = $conn->prepare("SELECT * FROM users WHERE username = ? AND is_active = 1 LIMIT 1");
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['username']  = $user['username'];
            $_SESSION['role']      = $user['role'];

            log_action($conn, $user['id'], $user['full_name'], 'Logged In', 'auth', $user['id'], 'User logged in.');
            header('Location: dashboard.php');
            exit();
        } else {
            $error = 'Invalid username or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="login-page">

<div class="login-card">
    <div class="login-logo">🦷</div>
    <h1 class="login-title">DentalCare</h1>
    <p class="login-subtitle">Sign in to your management system</p>

    <?php if ($error): ?>
        <div class="alert alert-danger">
            <i class="bi bi-exclamation-circle"></i>
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>
    <?php if (isset($_GET['timeout'])): ?>
        <div class="alert alert-warning">
            <i class="bi bi-clock"></i>
            Your session has expired. Please log in again.
        </div>
    <?php endif; ?>

    <form method="POST" action="index.php">
        <div style="margin-bottom:16px;">
            <label class="form-label">Username</label>
            <div style="position:relative;">
                <i class="bi bi-person" style="position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--gray-400);"></i>
                <input type="text" name="username" class="form-control" placeholder="Enter username"
                       style="padding-left:36px;" required autofocus
                       value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
            </div>
        </div>
        <div style="margin-bottom:24px;">
            <label class="form-label">Password</label>
            <div style="position:relative;">
                <i class="bi bi-lock" style="position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--gray-400);"></i>
                <input type="password" name="password" id="passwordInput" class="form-control"
                       placeholder="Enter password" style="padding-left:36px;" required>
                <i class="bi bi-eye" id="togglePw"
                   style="position:absolute;right:12px;top:50%;transform:translateY(-50%);color:var(--gray-400);cursor:pointer;"></i>
            </div>
        </div>
        <button type="submit" class="btn btn-primary btn-lg" style="width:100%;justify-content:center;">
            <i class="bi bi-box-arrow-in-right"></i> Sign In
        </button>
    </form>

    <p style="text-align:center;font-size:0.75rem;color:var(--gray-400);margin-top:24px;">
        <?php echo APP_NAME; ?> &copy; <?php echo date('Y'); ?>
    </p>
</div>

<script>
document.getElementById('togglePw').addEventListener('click', function() {
    var inp = document.getElementById('passwordInput');
    var isText = inp.type === 'text';
    inp.type = isText ? 'password' : 'text';
    this.className = isText ? 'bi bi-eye' : 'bi bi-eye-slash';
    this.style.cssText = 'position:absolute;right:12px;top:50%;transform:translateY(-50%);color:var(--gray-400);cursor:pointer;';
});
</script>
</body>
</html>
