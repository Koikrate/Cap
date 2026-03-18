<?php
// ============================================================
// SECURITY AREA  : DATABASE SECURITY + AUTHENTICATION
// FILE LOCATION  : modules/patients/edit.php
// ============================================================
// Auth enforced via auth.php. $id is sanitized with
// secure_int() before any query. Update uses prepared statement.
// ============================================================
require_once '../../includes/config.php';
require_once '../../includes/db.php';
require_once '../../includes/auth.php';

$id = secure_int($_GET['id'] ?? 0);
if (!$id) { header('Location: list.php'); exit(); }

// DATABASE SECURITY: $id is secure_int() — safe positive integer only
$patient = $conn->query("SELECT * FROM patients WHERE id = $id AND is_active = 1 LIMIT 1")->fetch_assoc();
if (!$patient) { header('Location: list.php'); exit(); }

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $first_name  = trim($_POST['first_name'] ?? '');
    $last_name   = trim($_POST['last_name'] ?? '');
    $middle_name = trim($_POST['middle_name'] ?? '');
    $dob         = $_POST['date_of_birth'] ?? '';
    $gender      = $_POST['gender'] ?? '';
    $civil       = $_POST['civil_status'] ?? 'single';
    $address     = trim($_POST['address'] ?? '');
    $phone       = trim($_POST['phone'] ?? '');
    $email       = trim($_POST['email'] ?? '');
    $ec_name     = trim($_POST['emergency_contact_name'] ?? '');
    $ec_phone    = trim($_POST['emergency_contact_phone'] ?? '');
    $blood       = trim($_POST['blood_type'] ?? '');
    $allergies   = trim($_POST['allergies'] ?? '');
    $med_notes   = trim($_POST['medical_notes'] ?? '');

    if (empty($first_name) || empty($last_name)) {
        $error = 'First name and last name are required.';
    } else {
        $stmt = $conn->prepare("
            UPDATE patients SET
                first_name=?, last_name=?, middle_name=?, date_of_birth=?, gender=?, civil_status=?,
                address=?, phone=?, email=?, emergency_contact_name=?, emergency_contact_phone=?,
                blood_type=?, allergies=?, medical_notes=?
            WHERE id=?
        ");
        $stmt->bind_param(
            'ssssssssssssssi',
            $first_name, $last_name, $middle_name, $dob, $gender, $civil,
            $address, $phone, $email, $ec_name, $ec_phone,
            $blood, $allergies, $med_notes, $id
        );

        if ($stmt->execute()) {
            log_action($conn, $current_user_id, $current_user_name, 'Edited Patient', 'patients', $id, "Updated: $first_name $last_name");
            $success = 'Patient record updated successfully.';
            // Refresh patient data
            $patient = $conn->query("SELECT * FROM patients WHERE id = $id LIMIT 1")->fetch_assoc();
        } else {
            $error = 'Failed to update. Please try again.';
        }
        $stmt->close();
    }
}

// Soft delete
if (isset($_GET['delete']) && is_admin()) {
    $conn->query("UPDATE patients SET is_active = 0 WHERE id = $id");
    log_action($conn, $current_user_id, $current_user_name, 'Deleted Patient', 'patients', $id, "Soft deleted patient ID: $id");
    header('Location: list.php');
    exit();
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
            <h5>Edit Patient — <?php echo htmlspecialchars($patient['patient_code']); ?></h5>
            <div class="d-flex gap-2">
                <a href="view.php?id=<?php echo $id; ?>" class="btn btn-sm btn-outline-info">View Profile</a>
                <?php if (is_admin()): ?>
                <a href="edit.php?id=<?php echo $id; ?>&delete=1"
                   class="btn btn-sm btn-outline-danger"
                   onclick="return confirm('Archive this patient? They will not appear in the list.')">
                    <i class="bi bi-archive"></i> Archive
                </a>
                <?php endif; ?>
                <a href="list.php" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-arrow-left"></i> Back
                </a>
            </div>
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

                    <h6 class="mb-3">Personal Information</h6>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label">First Name <span class="text-danger">*</span></label>
                            <input type="text" name="first_name" class="form-control" required value="<?php echo htmlspecialchars($patient['first_name']); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Last Name <span class="text-danger">*</span></label>
                            <input type="text" name="last_name" class="form-control" required value="<?php echo htmlspecialchars($patient['last_name']); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Middle Name</label>
                            <input type="text" name="middle_name" class="form-control" value="<?php echo htmlspecialchars($patient['middle_name'] ?? ''); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Date of Birth</label>
                            <input type="date" name="date_of_birth" class="form-control" value="<?php echo $patient['date_of_birth']; ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Gender</label>
                            <select name="gender" class="form-select">
                                <option value="">Select</option>
                                <option value="male"   <?php echo $patient['gender'] === 'male'   ? 'selected' : ''; ?>>Male</option>
                                <option value="female" <?php echo $patient['gender'] === 'female' ? 'selected' : ''; ?>>Female</option>
                                <option value="other"  <?php echo $patient['gender'] === 'other'  ? 'selected' : ''; ?>>Other</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Civil Status</label>
                            <select name="civil_status" class="form-select">
                                <option value="single"    <?php echo $patient['civil_status'] === 'single'    ? 'selected' : ''; ?>>Single</option>
                                <option value="married"   <?php echo $patient['civil_status'] === 'married'   ? 'selected' : ''; ?>>Married</option>
                                <option value="widowed"   <?php echo $patient['civil_status'] === 'widowed'   ? 'selected' : ''; ?>>Widowed</option>
                                <option value="separated" <?php echo $patient['civil_status'] === 'separated' ? 'selected' : ''; ?>>Separated</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Blood Type</label>
                            <input type="text" name="blood_type" class="form-control" value="<?php echo htmlspecialchars($patient['blood_type'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Address</label>
                            <input type="text" name="address" class="form-control" value="<?php echo htmlspecialchars($patient['address'] ?? ''); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" class="form-control" value="<?php echo htmlspecialchars($patient['phone'] ?? ''); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($patient['email'] ?? ''); ?>">
                        </div>
                    </div>

                    <h6 class="mb-3">Emergency Contact</h6>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Contact Name</label>
                            <input type="text" name="emergency_contact_name" class="form-control" value="<?php echo htmlspecialchars($patient['emergency_contact_name'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Contact Phone</label>
                            <input type="text" name="emergency_contact_phone" class="form-control" value="<?php echo htmlspecialchars($patient['emergency_contact_phone'] ?? ''); ?>">
                        </div>
                    </div>

                    <h6 class="mb-3">Medical Background</h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label">Known Allergies</label>
                            <textarea name="allergies" class="form-control" rows="2"><?php echo htmlspecialchars($patient['allergies'] ?? ''); ?></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Medical Notes</label>
                            <textarea name="medical_notes" class="form-control" rows="2"><?php echo htmlspecialchars($patient['medical_notes'] ?? ''); ?></textarea>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary">Save Changes</button>
                    <a href="view.php?id=<?php echo $id; ?>" class="btn btn-outline-secondary ms-2">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
