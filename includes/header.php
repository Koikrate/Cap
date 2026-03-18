<?php
// includes/header.php
$initials = strtoupper(substr($current_user_name ?? 'U', 0, 1));
$notif_count = 0;
if (isset($conn)) {
    $nr = $conn->query("SELECT COUNT(*) as c FROM notifications WHERE (user_id = $current_user_id OR user_id IS NULL) AND is_read = 0");
    if ($nr) $notif_count = $nr->fetch_assoc()['c'];
}
?>
<div id="topbar">
    <div class="topbar-left">
        <button id="sidebar-toggle" title="Toggle Sidebar">
            <i class="bi bi-layout-sidebar"></i>
        </button>
        <span class="page-title" id="page-title">
            <?php
            $path = $_SERVER['PHP_SELF'];
            if (strpos($path, 'dashboard') !== false)       echo 'Dashboard';
            elseif (strpos($path, '/patients/list') !== false) echo 'Patient Records';
            elseif (strpos($path, '/patients/add') !== false)  echo 'Add Patient';
            elseif (strpos($path, '/patients/edit') !== false) echo 'Edit Patient';
            elseif (strpos($path, '/patients/view') !== false) echo 'Patient Profile';
            elseif (strpos($path, '/walkin') !== false)        echo 'Walk-in Registration';
            elseif (strpos($path, '/treatments') !== false)    echo 'Dental Records';
            elseif (strpos($path, '/appointments/list') !== false) echo 'Appointments';
            elseif (strpos($path, '/appointments/add') !== false)  echo 'Book Appointment';
            elseif (strpos($path, '/appointments/calendar') !== false) echo 'Calendar';
            elseif (strpos($path, '/schedule') !== false)      echo 'Schedule Management';
            elseif (strpos($path, '/analytics') !== false)     echo 'Analytics';
            elseif (strpos($path, '/reports') !== false)       echo 'Reports';
            elseif (strpos($path, '/users') !== false)         echo 'User Management';
            elseif (strpos($path, '/logs') !== false)          echo 'Audit Logs';
            else echo APP_NAME;
            ?>
        </span>
    </div>
    <div class="topbar-right">
        <!-- Dark mode toggle -->
        <button id="theme-toggle" class="notif-btn" title="Toggle dark mode" onclick="toggleTheme()">
            <i class="bi bi-moon-fill" id="theme-icon"></i>
        </button>
        <div class="notif-btn" title="Notifications">
            <i class="bi bi-bell"></i>
            <?php if ($notif_count > 0): ?>
                <span class="notif-badge"><?php echo $notif_count; ?></span>
            <?php endif; ?>
        </div>
        <div class="topbar-user">
            <div class="mini-avatar"><?php echo $initials; ?></div>
            <span><?php echo htmlspecialchars($current_user_name); ?></span>
            <span class="badge bg-<?php echo $current_user_role === 'admin' ? 'primary' : 'secondary'; ?> ms-1">
                <?php echo ucfirst($current_user_role); ?>
            </span>
        </div>
        <a href="<?php echo BASE_URL; ?>logout.php" class="btn-logout">
            <i class="bi bi-box-arrow-right"></i> Logout
        </a>
    </div>
</div>

<script>
// Sidebar toggle — runs as soon as topbar loads
(function() {
    var toggle = document.getElementById('sidebar-toggle');
    var sidebar = document.getElementById('sidebar');
    var main = document.querySelector('.main-content');
    var collapsed = localStorage.getItem('sidebar_collapsed') === 'true';

    if (collapsed) {
        sidebar.classList.add('collapsed');
        main && main.classList.add('expanded');
    }

    toggle && toggle.addEventListener('click', function() {
        sidebar.classList.toggle('collapsed');
        main && main.classList.toggle('expanded');
        localStorage.setItem('sidebar_collapsed', sidebar.classList.contains('collapsed'));
    });
})();

// Dark mode toggle
function toggleTheme() {
    var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    var next = isDark ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', next);
    document.documentElement.setAttribute('data-bs-theme', next); // Bootstrap dark mode
    localStorage.setItem('theme', next);
    updateThemeIcon();
}
function updateThemeIcon() {
    var icon = document.getElementById('theme-icon');
    if (!icon) return;
    icon.className = document.documentElement.getAttribute('data-theme') === 'dark'
        ? 'bi bi-sun-fill' : 'bi bi-moon-fill';
}
document.addEventListener('DOMContentLoaded', updateThemeIcon);
</script>
