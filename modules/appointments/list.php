<?php
require_once '../../includes/config.php';
require_once '../../includes/db.php';
require_once '../../includes/auth.php';

$status_filter = $_GET['status'] ?? '';
$date_filter   = $_GET['date'] ?? '';
$search        = trim($_GET['search'] ?? '');

$where = "WHERE 1=1";
if ($status_filter) $where .= " AND a.status = '" . $conn->real_escape_string($status_filter) . "'";
if ($date_filter)   $where .= " AND a.appointment_date = '" . $conn->real_escape_string($date_filter) . "'";
if ($search)        $where .= " AND (p.first_name LIKE '%$search%' OR p.last_name LIKE '%$search%' OR a.appointment_code LIKE '%$search%')";

$appointments = $conn->query("
    SELECT a.*, CONCAT(p.first_name,' ',p.last_name) as patient_name, s.service_name
    FROM appointments a
    LEFT JOIN patients p ON a.patient_id = p.id
    LEFT JOIN services s ON a.service_id = s.id
    $where
    ORDER BY a.appointment_date DESC, a.appointment_time ASC
")->fetch_all(MYSQLI_ASSOC);

// Count pending online requests for badge
$online_pending_count = $conn->query("SELECT COUNT(*) as c FROM appointments WHERE type='online' AND status='pending'")->fetch_assoc()['c'];
?>
<!DOCTYPE html>
<html lang="en">
<head><?php include '../../includes/head.php'; ?></head>
<body>
<?php include '../../includes/sidebar.php'; ?>
<div class="main-content">
    <?php include '../../includes/header.php'; ?>
    <div class="page-content">

        <div class="d-flex justify-content-between align-items-center mb-3">
            <div style="display:flex;align-items:center;gap:12px;">
                <h5 style="margin:0;">Appointments</h5>
                <?php if ($online_pending_count > 0): ?>
                <a href="online_requests.php" style="display:flex;align-items:center;gap:6px;padding:5px 12px;background:#fef3c7;border:1.5px solid #fde68a;border-radius:8px;color:#92400e;font-size:0.8rem;font-weight:600;text-decoration:none;">
                    <i class="bi bi-globe"></i> Online Requests
                    <span style="background:#d97706;color:white;border-radius:50%;width:18px;height:18px;display:flex;align-items:center;justify-content:center;font-size:0.68rem;font-weight:700;"><?php echo $online_pending_count; ?></span>
                </a>
                <?php endif; ?>
            </div>
            <a href="add.php" class="btn btn-primary btn-sm">
                <i class="bi bi-plus"></i> Book Appointment
            </a>
        </div>

        <!-- Filters -->
        <form method="GET" class="row g-2 mb-3">
            <div class="col-md-3">
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Search patient or code..." value="<?php echo htmlspecialchars($search); ?>">
            </div>
            <div class="col-md-2">
                <input type="date" name="date" class="form-control form-control-sm" value="<?php echo htmlspecialchars($date_filter); ?>">
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Status</option>
                    <option value="pending"   <?php echo $status_filter === 'pending'   ? 'selected' : ''; ?>>Pending</option>
                    <option value="confirmed" <?php echo $status_filter === 'confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                    <option value="completed" <?php echo $status_filter === 'completed' ? 'selected' : ''; ?>>Completed</option>
                    <option value="cancelled" <?php echo $status_filter === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                    <option value="no-show"   <?php echo $status_filter === 'no-show'   ? 'selected' : ''; ?>>No-show</option>
                </select>
            </div>
            <div class="col-md-2">
                <button class="btn btn-sm btn-outline-secondary w-100" type="submit">Filter</button>
            </div>
            <div class="col-md-1">
                <a href="list.php" class="btn btn-sm btn-outline-danger w-100">Clear</a>
            </div>
        </form>

        <div class="card">
            <div class="card-body p-0">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Patient</th>
                            <th>Service</th>
                            <th>Date</th>
                            <th>Time</th>
                            <th>Type</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($appointments)): ?>
                            <tr><td colspan="8" class="text-center text-muted py-3">No appointments found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($appointments as $a): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($a['appointment_code']); ?></td>
                                <td><?php echo htmlspecialchars($a['patient_name']); ?></td>
                                <td><?php echo htmlspecialchars($a['service_name'] ?? 'N/A'); ?></td>
                                <td><?php echo date('M d, Y', strtotime($a['appointment_date'])); ?></td>
                                <td><?php echo date('h:i A', strtotime($a['appointment_time'])); ?></td>
                                <td><?php echo ucfirst($a['type']); ?></td>
                                <td>
                                    <span class="badge bg-<?php
                                        echo match($a['status']) {
                                            'pending'   => 'warning',
                                            'confirmed' => 'primary',
                                            'completed' => 'success',
                                            'cancelled' => 'danger',
                                            'no-show'   => 'secondary',
                                            default     => 'light'
                                        };
                                    ?>"><?php echo ucfirst($a['status']); ?></span>
                                </td>
                                <td>
                                    <div style="display:flex;gap:5px;flex-wrap:wrap;">
                                        <?php if ($a['status'] === 'confirmed'): ?>
                                        <!-- CHECK-IN: leads to dental record then billing -->
                                        <a href="<?php echo BASE_URL; ?>modules/treatments/add.php?patient_id=<?php echo $a['patient_id']; ?>&appointment_id=<?php echo $a['id']; ?>"
                                           class="btn btn-sm btn-success" title="Check-in: Record Treatment">
                                            <i class="bi bi-person-check"></i> Check-in
                                        </a>
                                        <?php elseif ($a['status'] === 'completed'): ?>
                                        <!-- VIEW RECORD for completed appointments -->
                                        <a href="<?php echo BASE_URL; ?>modules/patients/view.php?id=<?php echo $a['patient_id']; ?>"
                                           class="btn btn-sm btn-outline-success" title="View Patient Record">
                                            <i class="bi bi-clipboard2-check"></i> Record
                                        </a>
                                        <!-- CREATE BILL if not yet billed -->
                                        <a href="<?php echo BASE_URL; ?>modules/billing/create.php?patient_id=<?php echo $a['patient_id']; ?>&appointment_id=<?php echo $a['id']; ?>"
                                           class="btn btn-sm btn-outline-primary" title="Create Bill">
                                            <i class="bi bi-receipt"></i> Bill
                                        </a>
                                        <?php elseif ($a['status'] === 'pending'): ?>
                                        <!-- CONFIRM pending online bookings -->
                                        <button class="btn btn-sm btn-outline-primary" onclick="quickConfirm(<?php echo $a['id']; ?>)" title="Confirm Appointment">
                                            <i class="bi bi-check-lg"></i> Confirm
                                        </button>
                                        <?php endif; ?>
                                        <a href="<?php echo BASE_URL; ?>modules/print/appointment_slip.php?id=<?php echo $a['id']; ?>"
                                           target="_blank" class="btn btn-sm btn-outline-secondary" title="Print Slip">
                                            <i class="bi bi-printer"></i>
                                        </a>
                                        <button class="btn btn-sm btn-outline-secondary" onclick="updateStatus(<?php echo $a['id']; ?>, this)" title="Update Status">
                                            <i class="bi bi-pencil-square"></i>
                                        </button>
                                        <button class="btn btn-sm btn-outline-danger" onclick="confirmDeleteAppt(<?php echo $a['id']; ?>, '<?php echo htmlspecialchars($a['appointment_code'], ENT_QUOTES); ?>')" title="Delete">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Status Update Modal -->
<div class="modal fade" id="statusModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title">Update Appointment Status</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="appt_id">
                <label class="form-label">New Status</label>
                <select id="new_status" class="form-select">
                    <option value="pending">Pending</option>
                    <option value="confirmed">Confirmed</option>
                    <option value="completed">Completed</option>
                    <option value="cancelled">Cancelled</option>
                    <option value="no-show">No-show</option>
                </select>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary btn-sm" onclick="saveStatus()">Save</button>
            </div>
        </div>
    </div>
</div>

<!-- Delete Appointment Modal -->
<div class="modal fade" id="deleteApptModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title" style="color:var(--danger);"><i class="bi bi-exclamation-triangle-fill"></i> Delete Appointment</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="font-size:0.875rem;">
                Permanently delete appointment <strong id="deleteApptCode"></strong>?
                <div style="margin-top:10px;padding:10px;background:var(--danger-bg);border-radius:6px;font-size:0.78rem;color:var(--danger);">
                    <i class="bi bi-exclamation-triangle-fill"></i> <strong>Warning:</strong> This will permanently delete the appointment and its payment records. This cannot be undone.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">No, Keep It</button>
                <button type="button" class="btn btn-sm btn-danger" onclick="doDeleteAppt()">
                    <i class="bi bi-trash"></i> Yes, Delete It
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
var statusModal = new bootstrap.Modal(document.getElementById('statusModal'));
var deleteApptModal = new bootstrap.Modal(document.getElementById('deleteApptModal'));
var deleteApptId = null;

function updateStatus(id, btn) {
    document.getElementById('appt_id').value = id;
    statusModal.show();
}

function saveStatus() {
    var id     = document.getElementById('appt_id').value;
    var status = document.getElementById('new_status').value;
    fetch('<?php echo BASE_URL; ?>api/appointments.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'update_status', id: id, status: status })
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') { statusModal.hide(); location.reload(); }
        else alert('Error: ' + data.message);
    });
}

function confirmDeleteAppt(id, code) {
    deleteApptId = id;
    document.getElementById('deleteApptCode').textContent = code;
    deleteApptModal.show();
}

function doDeleteAppt() {
    fetch('<?php echo BASE_URL; ?>api/appointments.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'delete_appointment', id: deleteApptId })
    })
    .then(res => res.json())
    .then(data => {
        deleteApptModal.hide();
        if (data.status === 'success') location.reload();
        else alert('Error: ' + data.message);
    });
}

// Quick confirm pending → confirmed
function quickConfirm(id) {
    fetch('<?php echo BASE_URL; ?>api/appointments.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'update_status', id: id, status: 'confirmed' })
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') location.reload();
        else alert('Error: ' + data.message);
    });
}
</script>
</body>
</html>
