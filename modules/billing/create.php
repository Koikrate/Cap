<?php
require_once '../../includes/config.php';
require_once '../../includes/db.php';
require_once '../../includes/auth.php';

$page_title = 'Create Bill';
$error   = '';
$success = '';

// Pre-fill from appointment if passed
$pre_patient_id    = intval($_GET['patient_id'] ?? 0);
$pre_appt_id       = intval($_GET['appointment_id'] ?? 0);
$pre_from_treatment = isset($_GET['from_treatment']); // came from treatment record flow

$patients = $conn->query(
    "SELECT id, patient_code, first_name, last_name FROM patients WHERE is_active = 1 ORDER BY last_name ASC"
)->fetch_all(MYSQLI_ASSOC);

$services = $conn->query(
    "SELECT id, service_name, price FROM services WHERE is_active = 1 ORDER BY service_name ASC"
)->fetch_all(MYSQLI_ASSOC);

// Get appointments for patient (populated via JS)
$appointments = [];
if ($pre_patient_id) {
    $appointments = $conn->query("
        SELECT a.id, a.appointment_code, a.appointment_date, s.service_name, s.id as service_id, s.price
        FROM appointments a
        LEFT JOIN services s ON a.service_id = s.id
        WHERE a.patient_id = $pre_patient_id
        AND a.status = 'completed'
        ORDER BY a.appointment_date DESC
    ")->fetch_all(MYSQLI_ASSOC);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $patient_id     = intval($_POST['patient_id'] ?? 0);
    $appointment_id = intval($_POST['appointment_id'] ?? 0);
    $service_id     = intval($_POST['service_id'] ?? 0);
    $amount_due     = floatval($_POST['amount_due'] ?? 0);
    $amount_paid    = floatval($_POST['amount_paid'] ?? 0);
    $payment_method = $_POST['payment_method'] ?? 'cash';
    $notes          = trim($_POST['notes'] ?? '');
    $gcash_ref      = trim($_POST['gcash_ref'] ?? '');
    $bank_ref       = trim($_POST['bank_ref'] ?? '');

    // Determine status
    if ($amount_paid <= 0)                          $status = 'unpaid';
    elseif ($amount_paid >= $amount_due)            $status = 'paid';
    else                                            $status = 'partial';

    if (!$patient_id || $amount_due <= 0) {
        $error = 'Patient and amount due are required.';
    } else {
        $bill_code   = generate_code($conn, 'bills', 'BILL');
        $payment_ref = $gcash_ref ?: $bank_ref ?: '';

        $stmt = $conn->prepare("
            INSERT INTO bills
            (bill_code, patient_id, appointment_id, service_id, amount_due, amount_paid,
             payment_method, payment_ref, status, notes, created_by)
            VALUES (?,?,?,?,?,?,?,?,?,?,?)
        ");
        // s=bill_code i=patient_id i=appt_id i=service_id d=amount_due d=amount_paid
        // s=method s=ref s=status s=notes i=created_by
        $stmt->bind_param(
            'siiiddssssi',
            $bill_code, $patient_id, $appointment_id, $service_id,
            $amount_due, $amount_paid,
            $payment_method, $payment_ref, $status, $notes, $current_user_id
        );
        $stmt->execute();
        $new_id = $conn->insert_id;
        $stmt->close();

        log_action($conn, $current_user_id, $current_user_name,
            'Created Bill', 'billing', $new_id,
            "Bill: $bill_code | Patient ID: $patient_id | ₱$amount_paid / ₱$amount_due | $status"
        );

        // Pass flow context so view page shows the right success message
        $suffix = $pre_from_treatment ? '&flow=done' : '';
        header('Location: view.php?id=' . $new_id . '&created=1' . $suffix);
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><?php include '../../includes/head.php'; ?></head>
<body>
<?php include '../../includes/sidebar.php'; ?>
<div class="main-content">
    <?php include '../../includes/header.php'; ?>
    <div class="page-content">

        <!-- Workflow breadcrumb (shown when coming from treatment flow) -->
        <?php if ($pre_from_treatment): ?>
        <div style="background:var(--blue-50);border:1px solid var(--blue-100);border-radius:8px;padding:12px 16px;margin-bottom:20px;font-size:0.82rem;">
            <strong style="color:var(--blue-600);">Patient Flow:</strong>
            <span style="color:var(--gray-400);">Appointment</span>
            <i class="bi bi-arrow-right" style="color:var(--gray-400);margin:0 6px;"></i>
            <span style="color:var(--gray-400);">Check-in</span>
            <i class="bi bi-arrow-right" style="color:var(--gray-400);margin:0 6px;"></i>
            <span style="color:var(--gray-500);">Record Treatment</span>
            <i class="bi bi-arrow-right" style="color:var(--gray-400);margin:0 6px;"></i>
            <strong style="color:var(--blue-600);">Create Bill</strong>
            <i class="bi bi-arrow-right" style="color:var(--gray-400);margin:0 6px;"></i>
            <span style="color:var(--gray-400);">Done ✓</span>
        </div>
        <?php endif; ?>

        <div class="page-header">
            <div>
                <h5>Create Bill</h5>
                <p style="font-size:0.82rem;color:var(--gray-500);">
                    Record what the patient paid — Cash, GCash, or Bank Transfer.
                    <?php if ($pre_from_treatment): ?>
                    <strong style="color:var(--success);">Last step before you're done!</strong>
                    <?php endif; ?>
                </p>
            </div>
            <a href="<?php echo $pre_from_treatment ? BASE_URL.'modules/appointments/list.php' : 'list.php'; ?>" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> <?php echo $pre_from_treatment ? 'Back to Appointments' : 'Back to Billing'; ?>
            </a>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger"><i class="bi bi-exclamation-triangle-fill"></i> <?php echo e($error); ?></div>
        <?php endif; ?>

        <div class="card" style="max-width:680px;">
            <div class="card-header">
                <i class="bi bi-receipt" style="color:var(--blue-500)"></i> Bill Details
            </div>
            <div class="card-body">
                <form method="POST" id="billForm">

                    <!-- Patient & Appointment -->
                    <div style="background:var(--gray-50);border-radius:8px;padding:16px;margin-bottom:20px;">
                        <p style="font-family:'Outfit',sans-serif;font-weight:700;font-size:0.78rem;color:var(--blue-600);text-transform:uppercase;letter-spacing:0.06em;margin-bottom:12px;">
                            Patient Information
                        </p>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Patient <span style="color:var(--danger)">*</span></label>
                                <select name="patient_id" id="patient_select" class="form-select" required onchange="loadAppointments(this.value)">
                                    <option value="">Select Patient</option>
                                    <?php foreach ($patients as $p): ?>
                                    <option value="<?php echo $p['id']; ?>"
                                        <?php echo $pre_patient_id === $p['id'] ? 'selected' : ''; ?>>
                                        <?php echo e($p['last_name'].', '.$p['first_name'].' ('.$p['patient_code'].')'); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Linked Appointment <span style="font-size:0.72rem;color:var(--gray-400)">(optional)</span></label>
                                <select name="appointment_id" id="appt_select" class="form-select">
                                    <option value="">Select patient first</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Service & Amount -->
                    <div style="background:var(--gray-50);border-radius:8px;padding:16px;margin-bottom:20px;">
                        <p style="font-family:'Outfit',sans-serif;font-weight:700;font-size:0.78rem;color:var(--blue-600);text-transform:uppercase;letter-spacing:0.06em;margin-bottom:12px;">
                            Service & Amount
                        </p>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Service</label>
                                <select name="service_id" id="service_select" class="form-select" onchange="fillPrice(this)">
                                    <option value="">Select Service</option>
                                    <?php foreach ($services as $s): ?>
                                    <option value="<?php echo $s['id']; ?>" data-price="<?php echo $s['price']; ?>">
                                        <?php echo e($s['service_name']); ?> — ₱<?php echo number_format($s['price'],2); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Amount Due (₱) <span style="color:var(--danger)">*</span></label>
                                <input type="number" name="amount_due" id="amount_due" class="form-control"
                                    step="0.01" min="0" required placeholder="0.00">
                            </div>
                        </div>
                    </div>

                    <!-- Payment -->
                    <div style="background:var(--gray-50);border-radius:8px;padding:16px;margin-bottom:20px;">
                        <p style="font-family:'Outfit',sans-serif;font-weight:700;font-size:0.78rem;color:var(--blue-600);text-transform:uppercase;letter-spacing:0.06em;margin-bottom:12px;">
                            Payment Received
                        </p>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Payment Method</label>
                                <select name="payment_method" id="method_select" class="form-select" onchange="toggleRef(this.value)">
                                    <option value="cash">💵 Cash</option>
                                    <option value="gcash">📱 GCash</option>
                                    <option value="bank">🏦 Bank Transfer</option>
                                    <option value="other">💳 Other</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Amount Paid (₱)</label>
                                <input type="number" name="amount_paid" id="amount_paid" class="form-control"
                                    step="0.01" min="0" value="0" placeholder="0.00"
                                    oninput="updateBalance()">
                            </div>

                            <!-- GCash reference -->
                            <div class="col-md-6" id="gcash_ref_row" style="display:none;">
                                <label class="form-label">GCash Reference No.</label>
                                <input type="text" name="gcash_ref" class="form-control" placeholder="e.g. 1234567890">
                            </div>

                            <!-- Bank reference -->
                            <div class="col-md-6" id="bank_ref_row" style="display:none;">
                                <label class="form-label">Bank / Transfer Reference</label>
                                <input type="text" name="bank_ref" class="form-control" placeholder="e.g. Bank ref number">
                            </div>
                        </div>

                        <!-- Balance display -->
                        <div id="balance_display" style="margin-top:14px;padding:12px 16px;border-radius:8px;background:var(--gray-100);display:none;">
                            <div style="display:flex;justify-content:space-between;font-size:0.875rem;margin-bottom:4px;">
                                <span style="color:var(--gray-600);">Amount Due</span>
                                <span id="bd_due" style="font-weight:600;">₱0.00</span>
                            </div>
                            <div style="display:flex;justify-content:space-between;font-size:0.875rem;margin-bottom:4px;">
                                <span style="color:var(--gray-600);">Amount Paid</span>
                                <span id="bd_paid" style="font-weight:600;color:var(--success);">₱0.00</span>
                            </div>
                            <div style="display:flex;justify-content:space-between;font-size:0.95rem;border-top:1px solid var(--gray-300);padding-top:6px;margin-top:6px;">
                                <span style="font-weight:700;">Balance</span>
                                <span id="bd_balance" style="font-weight:700;">₱0.00</span>
                            </div>
                            <div id="bd_status" style="text-align:center;margin-top:8px;font-size:0.8rem;font-weight:600;"></div>
                        </div>
                    </div>

                    <!-- Notes -->
                    <div class="mb-4">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" rows="2"
                            placeholder="Optional remarks about this bill..."></textarea>
                    </div>

                    <div style="display:flex;gap:10px;">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save"></i> Save Bill
                        </button>
                        <a href="list.php" class="btn btn-outline-secondary">Cancel</a>
                    </div>

                </form>
            </div>
        </div>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function fillPrice(sel) {
    var price = sel.options[sel.selectedIndex]?.dataset?.price;
    if (price) {
        document.getElementById('amount_due').value = parseFloat(price).toFixed(2);
        updateBalance();
    }
}

function updateBalance() {
    var due   = parseFloat(document.getElementById('amount_due').value) || 0;
    var paid  = parseFloat(document.getElementById('amount_paid').value) || 0;
    var bal   = due - paid;
    var disp  = document.getElementById('balance_display');

    if (due > 0) {
        disp.style.display = 'block';
        document.getElementById('bd_due').textContent     = '₱' + due.toFixed(2);
        document.getElementById('bd_paid').textContent    = '₱' + paid.toFixed(2);
        document.getElementById('bd_balance').textContent = '₱' + Math.max(bal,0).toFixed(2);

        var st = document.getElementById('bd_status');
        if (paid <= 0)       { st.textContent = '⚪ Unpaid';  st.style.color = 'var(--danger)'; }
        else if (paid < due) { st.textContent = '🟡 Partial Payment'; st.style.color = 'var(--warning)'; }
        else                 { st.textContent = '✅ Fully Paid'; st.style.color = 'var(--success)'; }

        disp.style.background = paid >= due ? 'var(--success-bg)' : (paid > 0 ? 'var(--warning-bg)' : 'var(--danger-bg)');
    } else {
        disp.style.display = 'none';
    }
}

function toggleRef(method) {
    document.getElementById('gcash_ref_row').style.display = method === 'gcash' ? 'block' : 'none';
    document.getElementById('bank_ref_row').style.display  = method === 'bank'  ? 'block' : 'none';
}

function loadAppointments(patient_id) {
    var sel = document.getElementById('appt_select');
    sel.innerHTML = '<option value="">Loading...</option>';
    if (!patient_id) { sel.innerHTML = '<option value="">Select patient first</option>'; return; }

    fetch('<?php echo BASE_URL; ?>api/billing.php?action=get_appointments&patient_id=' + patient_id)
    .then(r => r.json())
    .then(data => {
        sel.innerHTML = '<option value="">-- No linked appointment --</option>';
        (data.appointments || []).forEach(function(a) {
            sel.innerHTML += '<option value="' + a.id + '">' + a.appointment_code + ' — ' + a.appointment_date + ' (' + (a.service_name||'No service') + ')</option>';
        });
    });
}

// Load on page load if patient pre-selected
<?php if ($pre_patient_id): ?>
loadAppointments(<?php echo $pre_patient_id; ?>);
<?php endif; ?>
</script>
</body>
</html>
