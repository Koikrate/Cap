<?php
require_once '../../includes/config.php';
require_once '../../includes/db.php';
require_once '../../includes/auth.php';

$error   = '';
$success = '';

$patients = $conn->query("SELECT id, patient_code, first_name, last_name FROM patients WHERE is_active = 1 ORDER BY last_name ASC")->fetch_all(MYSQLI_ASSOC);
$services = $conn->query("SELECT id, service_name, duration_minutes, price FROM services WHERE is_active = 1 ORDER BY service_name ASC")->fetch_all(MYSQLI_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $patient_id = intval($_POST['patient_id'] ?? 0);
    $service_id = intval($_POST['service_id'] ?? 0);
    $appt_date  = $_POST['appointment_date'] ?? '';
    $appt_time  = $_POST['appointment_time'] ?? '';
    $type       = $_POST['type'] ?? 'online';
    $notes      = trim($_POST['notes'] ?? '');

    if (!$patient_id || !$appt_date || !$appt_time) {
        $error = 'Patient, date, and time are required.';
    } else {
        // Resolve the duration of the service being booked (default 30 min if none selected).
        $new_duration = 30;
        if ($service_id) {
            $svc_row = $conn->query("SELECT duration_minutes FROM services WHERE id = $service_id LIMIT 1")->fetch_assoc();
            if ($svc_row) $new_duration = intval($svc_row['duration_minutes']);
        }

        // Check for time-overlap conflicts — not just exact-start matches.
        // Two appointments conflict when their time windows intersect:
        //   new_start < existing_end   AND   existing_start < new_end
        // This correctly blocks e.g. 1:30 when a 90-min root canal started at 1:00.
        $new_start_ts = strtotime($appt_date . ' ' . $appt_time);
        $new_end_ts   = $new_start_ts + ($new_duration * 60);

        $existing_appts = $conn->query("
            SELECT a.appointment_time,
                   COALESCE(s.duration_minutes, 30) AS duration_minutes
            FROM   appointments a
            LEFT JOIN services s ON s.id = a.service_id
            WHERE  a.appointment_date = '$appt_date'
            AND    a.status NOT IN ('cancelled', 'no-show')
        ");
        $conflict = false;
        while ($ex = $existing_appts->fetch_assoc()) {
            $ex_start = strtotime($appt_date . ' ' . $ex['appointment_time']);
            $ex_end   = $ex_start + (intval($ex['duration_minutes']) * 60);
            if ($new_start_ts < $ex_end && $ex_start < $new_end_ts) {
                $conflict = true;
                break;
            }
        }

        if ($conflict) {
            $error = 'That time slot overlaps with an existing appointment. Please choose another time.';
        } else {
            $appt_code = generate_code($conn, 'appointments', 'APT');
            $stmt = $conn->prepare("
                INSERT INTO appointments
                (appointment_code, patient_id, service_id, appointment_date, appointment_time, type, notes, handled_by)
                VALUES (?,?,?,?,?,?,?,?)
            ");
            $stmt->bind_param('siissssi', $appt_code, $patient_id, $service_id, $appt_date, $appt_time, $type, $notes, $current_user_id);

            if ($stmt->execute()) {
                $new_id = $conn->insert_id;
                log_action($conn, $current_user_id, $current_user_name, 'Booked Appointment', 'appointments', $new_id, "Appointment: $appt_code on $appt_date $appt_time");
                $success = "Appointment $appt_code booked successfully.";
            } else {
                $error = 'Failed to book appointment. Please try again.';
            }
            $stmt->close();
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

        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5>Book Appointment</h5>
            <a href="list.php" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Back
            </a>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-body">
                <form method="POST">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Patient <span class="text-danger">*</span></label>
                            <select name="patient_id" class="form-select" required>
                                <option value="">Select Patient</option>
                                <?php foreach ($patients as $p): ?>
                                    <option value="<?php echo $p['id']; ?>">
                                        <?php echo htmlspecialchars($p['last_name'] . ', ' . $p['first_name'] . ' (' . $p['patient_code'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Service</label>
                            <select name="service_id" class="form-select" id="service_select">
                                <option value="">Select Service</option>
                                <?php foreach ($services as $s): ?>
                                    <option value="<?php echo $s['id']; ?>" data-price="<?php echo $s['price']; ?>">
                                        <?php echo htmlspecialchars($s['service_name']); ?> — ₱<?php echo number_format($s['price'], 2); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Date <span class="text-danger">*</span></label>
                            <input type="date" name="appointment_date" id="appt_date" class="form-control" min="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Time <span class="text-danger">*</span></label>
                            <select name="appointment_time" id="appt_time" class="form-select" required>
                                <option value="">Select date first</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Type</label>
                            <select name="type" class="form-select">
                                <option value="online">Online Booking</option>
                                <option value="walk-in">Walk-in</option>
                            </select>
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">Patient Notes / Complaint</label>
                            <textarea name="notes" class="form-control" rows="3" placeholder="Describe the patient's concern..."></textarea>
                        </div>
                    </div>
                    <div class="mt-3">
                        <button type="submit" class="btn btn-primary">Book Appointment</button>
                        <a href="list.php" class="btn btn-outline-secondary ms-2">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Load available time slots when date is selected
document.getElementById('appt_date').addEventListener('change', function() {
    var date = this.value;
    var select = document.getElementById('appt_time');
    select.innerHTML = '<option value="">Loading slots...</option>';

    fetch('<?php echo BASE_URL; ?>api/appointments.php?action=get_slots&date=' + date)
    .then(res => res.json())
    .then(data => {
        select.innerHTML = '<option value="">Select time</option>';
        if (data.slots && data.slots.length > 0) {
            data.slots.forEach(function(slot) {
                var opt = document.createElement('option');
                opt.value = slot.time_24;
                opt.textContent = slot.time_12 + (slot.available ? '' : ' (Booked)');
                opt.disabled = !slot.available;
                select.appendChild(opt);
            });
        } else {
            select.innerHTML = '<option value="">No slots available for this date</option>';
        }
    });
});
</script>
</body>
</html>
