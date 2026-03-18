<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

$action = $_GET['action'] ?? '';

// Get appointments for a patient (used in treatment + payment forms)
if ($action === 'get_appointments') {
    $patient_id = intval($_GET['patient_id'] ?? 0);
    if (!$patient_id) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid patient ID']);
        exit();
    }

    $result = $conn->query("
        SELECT a.id, a.appointment_code,
               DATE_FORMAT(a.appointment_date, '%M %d, %Y') as appointment_date,
               s.service_name, s.price
        FROM appointments a
        LEFT JOIN services s ON a.service_id = s.id
        WHERE a.patient_id = $patient_id
        AND a.status IN ('confirmed', 'completed')
        ORDER BY a.appointment_date DESC
        LIMIT 20
    ");

    $appointments = $result->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['status' => 'ok', 'appointments' => $appointments]);
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Unknown action.']);
?>
