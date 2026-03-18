/* ============================================================
   CAP - Global JavaScript
   Handles: Sidebar collapse, active nav, shared UI
   ============================================================ */

document.addEventListener('DOMContentLoaded', function () {

    // ============================================================
    // SIDEBAR COLLAPSE
    // ============================================================
    var sidebar      = document.getElementById('sidebar');
    var mainContent  = document.querySelector('.main-content');
    var toggleBtn    = document.getElementById('sidebarToggle');
    var toggleIcon   = document.getElementById('toggleIcon');

    var isCollapsed = localStorage.getItem('sidebar_collapsed') === 'true';

    function applySidebarState() {
        if (isCollapsed) {
            sidebar.classList.add('collapsed');
            mainContent.classList.add('expanded');
            toggleIcon.className = 'bi bi-layout-sidebar';
        } else {
            sidebar.classList.remove('collapsed');
            mainContent.classList.remove('expanded');
            toggleIcon.className = 'bi bi-layout-sidebar-reverse';
        }
    }

    applySidebarState();

    if (toggleBtn) {
        toggleBtn.addEventListener('click', function () {
            isCollapsed = !isCollapsed;
            localStorage.setItem('sidebar_collapsed', isCollapsed);
            applySidebarState();
        });
    }

    // ============================================================
    // AUTO-SET PAGE TITLE IN TOPBAR
    // ============================================================
    var titleEl = document.getElementById('page-title');
    if (titleEl) {
        var activeLink = document.querySelector('.sidebar-nav a.active .nav-label');
        if (activeLink) {
            titleEl.textContent = activeLink.textContent.trim();
        }
    }

    // ============================================================
    // DISMISS ALERTS AFTER 5 SECONDS
    // ============================================================
    var alerts = document.querySelectorAll('.alert:not(.alert-permanent)');
    alerts.forEach(function (alert) {
        setTimeout(function () {
            alert.style.transition = 'opacity 0.4s ease';
            alert.style.opacity = '0';
            setTimeout(function () { alert.remove(); }, 400);
        }, 5000);
    });

    // ============================================================
    // CONFIRM DIALOGS ON DANGER BUTTONS
    // ============================================================
    document.querySelectorAll('[data-confirm]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            if (!confirm(this.dataset.confirm)) {
                e.preventDefault();
            }
        });
    });

    // ============================================================
    // MOBILE SIDEBAR OVERLAY
    // ============================================================
    if (window.innerWidth <= 768) {
        var overlay = document.createElement('div');
        overlay.id = 'sidebar-overlay';
        overlay.style.cssText = 'display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:99;';
        document.body.appendChild(overlay);

        if (toggleBtn) {
            toggleBtn.addEventListener('click', function () {
                if (window.innerWidth <= 768) {
                    sidebar.classList.toggle('mobile-open');
                    overlay.style.display = sidebar.classList.contains('mobile-open') ? 'block' : 'none';
                }
            });
        }

        overlay.addEventListener('click', function () {
            sidebar.classList.remove('mobile-open');
            overlay.style.display = 'none';
        });
    }

});
