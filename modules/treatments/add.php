<?php
require_once '../../includes/config.php';
require_once '../../includes/db.php';
require_once '../../includes/auth.php';

$page_title = 'Add Dental Record';
$error   = '';
$success = '';

$pre_patient_id     = intval($_GET['patient_id'] ?? 0);
$pre_appointment_id = intval($_GET['appointment_id'] ?? 0);

$patients = $conn->query("SELECT id, patient_code, first_name, last_name FROM patients WHERE is_active = 1 ORDER BY last_name ASC")->fetch_all(MYSQLI_ASSOC);
$services = $conn->query("SELECT id, service_name FROM services WHERE is_active = 1 ORDER BY service_name ASC")->fetch_all(MYSQLI_ASSOC);

$patient_appointments = [];
if ($pre_patient_id) {
    $patient_appointments = $conn->query("
        SELECT id, appointment_code, appointment_date FROM appointments
        WHERE patient_id = $pre_patient_id AND status IN ('confirmed','completed')
        ORDER BY appointment_date DESC
    ")->fetch_all(MYSQLI_ASSOC);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $patient_id     = intval($_POST['patient_id'] ?? 0);
    $appointment_id = intval($_POST['appointment_id'] ?? 0) ?: null;
    $service_id     = intval($_POST['service_id'] ?? 0) ?: null;
    $tooth_number   = trim($_POST['tooth_number'] ?? '');
    $diagnosis      = trim($_POST['diagnosis'] ?? '');
    $treatment_done = trim($_POST['treatment_done'] ?? '');
    $medications    = trim($_POST['medications_prescribed'] ?? '');
    $next_visit     = trim($_POST['next_visit_notes'] ?? '');
    $visit_date     = $_POST['visit_date'] ?? date('Y-m-d');

    if (!$patient_id || empty($treatment_done)) {
        $error = 'Patient and treatment done are required.';
    } else {
        // Use correct bind types: i i i s s s s s i s
        $stmt = $conn->prepare("
            INSERT INTO dental_records
            (patient_id, appointment_id, service_id, tooth_number, diagnosis,
             treatment_done, medications_prescribed, next_visit_notes, recorded_by, visit_date)
            VALUES (?,?,?,?,?,?,?,?,?,?)
        ");
        $stmt->bind_param(
            'iiisssssis',
            $patient_id, $appointment_id, $service_id,
            $tooth_number, $diagnosis, $treatment_done,
            $medications, $next_visit, $current_user_id, $visit_date
        );

        if ($stmt->execute()) {
            $new_id = $conn->insert_id;
            $stmt->close();

            if ($appointment_id) {
                $upd = $conn->prepare("UPDATE appointments SET status = 'completed' WHERE id = ?");
                $upd->bind_param('i', $appointment_id);
                $upd->execute();
                $upd->close();
            }

            log_action($conn, $current_user_id, $current_user_name, 'Added Dental Record', 'treatments', $new_id, "Patient ID: $patient_id | Visit: $visit_date");

            // Chain: after saving dental record → go to billing
            // Pass patient_id and appointment_id so billing is pre-filled
            if ($patient_id) {
                $billing_url = BASE_URL . "modules/billing/create.php?patient_id=$patient_id";
                if ($appointment_id) $billing_url .= "&appointment_id=$appointment_id";
                $billing_url .= "&from_treatment=1";
                header("Location: $billing_url");
                exit();
            }
            $success = 'Dental record saved successfully.';
        } else {
            $stmt->close();
            $error = 'Failed to save record: ' . $conn->error;
        }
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

        <!-- Workflow breadcrumb -->
        <?php if ($pre_appointment_id): ?>
        <div style="background:var(--blue-50);border:1px solid var(--blue-100);border-radius:8px;padding:12px 16px;margin-bottom:20px;font-size:0.82rem;">
            <strong style="color:var(--blue-600);">Patient Flow:</strong>
            <span style="color:var(--gray-500);">Appointment</span>
            <i class="bi bi-arrow-right" style="color:var(--gray-400);margin:0 6px;"></i>
            <span style="color:var(--gray-500);">Check-in</span>
            <i class="bi bi-arrow-right" style="color:var(--gray-400);margin:0 6px;"></i>
            <strong style="color:var(--blue-600);">Record Treatment</strong>
            <i class="bi bi-arrow-right" style="color:var(--gray-400);margin:0 6px;"></i>
            <span style="color:var(--gray-400);">Create Bill</span>
            <i class="bi bi-arrow-right" style="color:var(--gray-400);margin:0 6px;"></i>
            <span style="color:var(--gray-400);">Done</span>
        </div>
        <?php endif; ?>

        <div class="page-header">
            <div>
                <h5>Record Treatment</h5>
                <p style="font-size:0.82rem;color:var(--gray-500);">
                    Fill in what was done for the patient. After saving, you will be taken to billing.
                </p>
            </div>
            <a href="<?php echo $pre_appointment_id ? BASE_URL.'modules/appointments/list.php' : 'list.php'; ?>" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Back to Appointments
            </a>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger"><i class="bi bi-exclamation-triangle-fill"></i> <?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success"><i class="bi bi-check-circle-fill"></i> <?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header"><i class="bi bi-journal-medical" style="color:var(--blue-500)"></i> Treatment Information</div>
            <div class="card-body">
                <form method="POST">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Patient <span style="color:var(--danger)">*</span></label>
                            <select name="patient_id" id="patient_select" class="form-select" required>
                                <option value="">Select Patient</option>
                                <?php foreach ($patients as $p): ?>
                                    <option value="<?php echo $p['id']; ?>" <?php echo $pre_patient_id == $p['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($p['last_name'].', '.$p['first_name'].' ('.$p['patient_code'].')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Linked Appointment</label>
                            <select name="appointment_id" id="appt_select" class="form-select">
                                <option value="">None / Walk-in</option>
                                <?php foreach ($patient_appointments as $a): ?>
                                    <option value="<?php echo $a['id']; ?>" <?php echo $pre_appointment_id == $a['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($a['appointment_code'].' — '.date('M d, Y', strtotime($a['appointment_date']))); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Service</label>
                            <select name="service_id" class="form-select">
                                <option value="">Select Service</option>
                                <?php foreach ($services as $s): ?>
                                    <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['service_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Visit Date</label>
                            <input type="date" name="visit_date" class="form-control" value="<?php echo date('Y-m-d'); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Tooth Number / Area</label>
                            <input type="text" name="tooth_number" class="form-control" placeholder="e.g. 16, upper left">
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">Diagnosis</label>
                            <textarea name="diagnosis" class="form-control" rows="2" placeholder="Clinical findings..."></textarea>
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">Treatment Done <span style="color:var(--danger)">*</span></label>
                            <textarea name="treatment_done" class="form-control" rows="3" required placeholder="Describe the procedure performed..."></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Medications Prescribed</label>
                            <textarea name="medications_prescribed" class="form-control" rows="2" placeholder="List medications given..."></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Next Visit Notes</label>
                            <textarea name="next_visit_notes" class="form-control" rows="2" placeholder="Follow-up instructions..."></textarea>
                        </div>
                    </div>
                    <div class="mt-3" style="display:flex;gap:10px;">
                        <button type="submit" class="btn btn-success"><i class="bi bi-check-lg"></i> Save Record</button>
                        <a href="<?php echo $pre_patient_id ? '../patients/view.php?id='.$pre_patient_id : 'list.php'; ?>" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.getElementById('patient_select').addEventListener('change', function() {
    var pid = this.value;
    var select = document.getElementById('appt_select');
    select.innerHTML = '<option value="">Loading...</option>';
    if (!pid) { select.innerHTML = '<option value="">None / Walk-in</option>'; return; }
    fetch('<?php echo BASE_URL; ?>api/patients.php?action=get_appointments&patient_id=' + pid)
    .then(r => r.json())
    .then(data => {
        select.innerHTML = '<option value="">None / Walk-in</option>';
        (data.appointments || []).forEach(function(a) {
            var opt = document.createElement('option');
            opt.value = a.id;
            opt.textContent = a.appointment_code + ' — ' + a.appointment_date;
            select.appendChild(opt);
        });
    });
});
</script>
</body>
</html>
