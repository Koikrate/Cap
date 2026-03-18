<?php
// ============================================================
// SECURITY AREA  : DATABASE SECURITY + AUTHENTICATION
// FILE LOCATION  : modules/appointments/online_requests.php
// ============================================================
// Auth enforced via auth.php. The approve/reject query uses
// a prepared statement — no raw variables in SQL.
// ============================================================
require_once '../../includes/config.php';
require_once '../../includes/db.php';
require_once '../../includes/auth.php';

$page_title = 'Online Requests';
$msg = '';

// Handle approve
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $appt_id = intval($_POST['appt_id'] ?? 0);
    $action  = $_POST['action_type'] ?? '';

    if ($appt_id && in_array($action, ['approve','reject'])) {
        $new_status = $action === 'approve' ? 'confirmed' : 'cancelled';
        // DATABASE SECURITY: prepared statement — $new_status, $current_user_id, $appt_id are parameters
        $upd = $conn->prepare("UPDATE appointments SET status = ?, handled_by = ? WHERE id = ?");
        $upd->bind_param('sii', $new_status, $current_user_id, $appt_id);
        $upd->execute();
        $upd->close();
        log_action($conn, $current_user_id, $current_user_name, ucfirst($action) . 'd Online Request', 'appointments', $appt_id);

        // Send email notification
        $label = $action === "approve" ? "Approved" : "Rejected";
        $msg = "Appointment {$label} successfully.";
    }
}

// Get all pending online requests
$requests = $conn->query("
    SELECT a.*, CONCAT(p.first_name,' ',p.last_name) as patient_name,
           p.phone, p.email, p.patient_code,
           s.service_name, s.price
    FROM appointments a
    LEFT JOIN patients p ON a.patient_id = p.id
    LEFT JOIN services s ON a.service_id = s.id
    WHERE a.type = 'online' AND a.status = 'pending'
    ORDER BY a.created_at ASC
")->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php include '../../includes/head.php'; ?></head>
<body>
<?php include '../../includes/sidebar.php'; ?>
<div class="main-content">
    <?php include '../../includes/header.php'; ?>
    <div class="page-content">

        <div class="page-header">
            <div>
                <h5>Online Booking Requests</h5>
                <p>Review and approve or reject patient booking requests</p>
            </div>
            <a href="list.php" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Back to All Appointments
            </a>
        </div>

        <?php if ($msg): ?>
            <div class="alert alert-success"><i class="bi bi-check-circle-fill"></i> <?php echo e($msg); ?></div>
        <?php endif; ?>

        <?php if (empty($requests)): ?>
            <div class="card">
                <div class="card-body" style="text-align:center;padding:48px;color:var(--gray-400);">
                    <i class="bi bi-inbox" style="font-size:2.5rem;display:block;margin-bottom:10px;"></i>
                    <strong>No pending online requests</strong>
                    <p style="font-size:0.82rem;margin-top:4px;">All booking requests have been processed.</p>
                </div>
            </div>
        <?php else: ?>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));gap:16px;">
                <?php foreach ($requests as $r): ?>
                <div class="card" style="border-left:4px solid var(--warning);">
                    <div class="card-body">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:12px;">
                            <div>
                                <div style="font-family:'Outfit',sans-serif;font-weight:700;font-size:0.95rem;"><?php echo e($r['patient_name']); ?></div>
                                <div style="font-size:0.75rem;color:var(--gray-400);"><?php echo e($r['patient_code']); ?></div>
                            </div>
                            <span style="font-size:0.7rem;color:var(--warning);background:var(--warning-bg);padding:3px 10px;border-radius:20px;font-weight:600;">Pending</span>
                        </div>

                        <div style="font-size:0.82rem;display:flex;flex-direction:column;gap:5px;margin-bottom:14px;">
                            <div style="display:flex;gap:8px;">
                                <i class="bi bi-calendar3" style="color:var(--blue-500);width:16px;"></i>
                                <span><?php echo date('l, M d, Y', strtotime($r['appointment_date'])); ?></span>
                            </div>
                            <div style="display:flex;gap:8px;">
                                <i class="bi bi-clock" style="color:var(--blue-500);width:16px;"></i>
                                <span><?php echo date('h:i A', strtotime($r['appointment_time'])); ?></span>
                            </div>
                            <div style="display:flex;gap:8px;">
                                <i class="bi bi-scissors" style="color:var(--blue-500);width:16px;"></i>
                                <span><?php echo e($r['service_name'] ?? '—'); ?> — ₱<?php echo number_format($r['price'] ?? 0, 2); ?></span>
                            </div>
                            <div style="display:flex;gap:8px;">
                                <i class="bi bi-telephone" style="color:var(--blue-500);width:16px;"></i>
                                <span><?php echo e($r['phone'] ?? '—'); ?></span>
                            </div>
                            <?php if ($r['notes']): ?>
                            <div style="display:flex;gap:8px;">
                                <i class="bi bi-chat-text" style="color:var(--blue-500);width:16px;"></i>
                                <span style="color:var(--gray-500);"><?php echo e($r['notes']); ?></span>
                            </div>
                            <?php endif; ?>
                            <div style="font-size:0.72rem;color:var(--gray-400);margin-top:2px;">
                                Requested: <?php echo date('M d, Y h:i A', strtotime($r['created_at'])); ?>
                            </div>
                        </div>

                        <div style="display:flex;gap:8px;">
                            <form method="POST" style="flex:1;">
                                <input type="hidden" name="appt_id" value="<?php echo $r['id']; ?>">
                                <input type="hidden" name="action_type" value="approve">
                                <button type="submit" class="btn btn-success btn-sm" style="width:100%;">
                                    <i class="bi bi-check-lg"></i> Approve
                                </button>
                            </form>
                            <form method="POST" style="flex:1;">
                                <input type="hidden" name="appt_id" value="<?php echo $r['id']; ?>">
                                <input type="hidden" name="action_type" value="reject">
                                <button type="submit" class="btn btn-outline-danger btn-sm" style="width:100%;"
                                    onclick="return confirm('Reject this booking request?')">
                                    <i class="bi bi-x-lg"></i> Reject
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
