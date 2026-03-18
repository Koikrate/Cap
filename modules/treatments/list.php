<?php
require_once '../../includes/config.php';
require_once '../../includes/db.php';
require_once '../../includes/auth.php';

$search = trim($_GET['search'] ?? '');
$where  = "WHERE 1=1";

if ($search) {
    $s = $conn->real_escape_string($search);
    $where .= " AND (p.first_name LIKE '%$s%' OR p.last_name LIKE '%$s%' OR p.patient_code LIKE '%$s%' OR dr.treatment_done LIKE '%$s%')";
}

$records = $conn->query("
    SELECT dr.*, s.service_name,
           CONCAT(p.first_name,' ',p.last_name) as patient_name,
           p.patient_code,
           CONCAT(u.full_name) as recorded_by_name
    FROM dental_records dr
    LEFT JOIN patients p ON dr.patient_id = p.id
    LEFT JOIN services s ON dr.service_id = s.id
    LEFT JOIN users u ON dr.recorded_by = u.id
    $where
    ORDER BY dr.visit_date DESC
    LIMIT 100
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

        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5>Dental / Treatment Records</h5>
            <a href="add.php" class="btn btn-sm btn-success">
                <i class="bi bi-plus"></i> Add Record
            </a>
        </div>

        <form method="GET" class="mb-3">
            <div class="input-group" style="max-width:400px;">
                <input type="text" name="search" class="form-control" placeholder="Search patient name, code, or treatment..." value="<?php echo htmlspecialchars($search); ?>">
                <button class="btn btn-outline-secondary" type="submit"><i class="bi bi-search"></i></button>
                <?php if ($search): ?>
                    <a href="list.php" class="btn btn-outline-danger">Clear</a>
                <?php endif; ?>
            </div>
        </form>

        <div class="card">
            <div class="card-body p-0">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Patient</th>
                            <th>Visit Date</th>
                            <th>Service</th>
                            <th>Tooth</th>
                            <th>Treatment Done</th>
                            <th>Recorded By</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($records)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-3">No dental records found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($records as $r): ?>
                            <tr>
                                <td>
                                    <a href="../patients/view.php?id=<?php echo $r['patient_id']; ?>">
                                        <?php echo htmlspecialchars($r['patient_name']); ?>
                                    </a>
                                    <br><small class="text-muted"><?php echo htmlspecialchars($r['patient_code']); ?></small>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($r['visit_date'])); ?></td>
                                <td><?php echo htmlspecialchars($r['service_name'] ?? '—'); ?></td>
                                <td><?php echo htmlspecialchars($r['tooth_number'] ?? '—'); ?></td>
                                <td style="max-width:250px;">
                                    <span title="<?php echo htmlspecialchars($r['treatment_done']); ?>">
                                        <?php echo htmlspecialchars(strlen($r['treatment_done']) > 60 ? substr($r['treatment_done'], 0, 60) . '...' : $r['treatment_done']); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($r['recorded_by_name'] ?? '—'); ?></td>
                                <td>
                                    <a href="../patients/view.php?id=<?php echo $r['patient_id']; ?>" class="btn btn-sm btn-outline-info">
                                        View Patient
                                    </a>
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
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
