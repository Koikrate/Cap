<?php
// ============================================================
// SECURITY AREA  : DATABASE SECURITY + AUTHENTICATION
// FILE LOCATION  : api/appointments.php
// ============================================================
// Auth enforced via auth.php (require_once).
// All queries that touch user-supplied data use prepared
// statements — no raw variable concatenation in SQL.
// ============================================================
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

$action = $_GET['action'] ?? ($_POST['action'] ?? '');

// Read JSON body for POST requests
$body = json_decode(file_get_contents('php://input'), true) ?? [];
if (!empty($body)) $action = $body['action'] ?? $action;

// ============================================================
// GET AVAILABLE TIME SLOTS FOR A DATE
// ============================================================
if ($action === 'get_slots') {
    $date = $_GET['date'] ?? '';
    if (empty($date)) {
        echo json_encode(['status' => 'error', 'message' => 'Date required']);
        exit();
    }

    $day = strtolower(date('l', strtotime($date)));

    // Check if date is blocked
    // DATABASE SECURITY: prepared statement — $date is a parameter
    $bl_stmt = $conn->prepare("SELECT id FROM blocked_dates WHERE blocked_date = ? LIMIT 1");
    $bl_stmt->bind_param('s', $date);
    $bl_stmt->execute();
    $blocked = $bl_stmt->get_result()->num_rows;
    $bl_stmt->close();
    if ($blocked > 0) {
        echo json_encode(['status' => 'ok', 'slots' => [], 'message' => 'Clinic is closed on this date.']);
        exit();
    }

    // Get clinic schedule for that day
    // DATABASE SECURITY: prepared statement — $day is a parameter
    $sc_stmt = $conn->prepare("SELECT * FROM schedules WHERE day_of_week = ? AND is_open = 1 LIMIT 1");
    $sc_stmt->bind_param('s', $day);
    $sc_stmt->execute();
    $sched = $sc_stmt->get_result()->fetch_assoc();
    $sc_stmt->close();
    if (!$sched) {
        echo json_encode(['status' => 'ok', 'slots' => [], 'message' => 'Clinic is closed on this day.']);
        exit();
    }

    // Generate slots from open_time to close_time
    $slots   = [];
    $start   = strtotime($sched['open_time']);
    $end     = strtotime($sched['close_time']);
    $step    = $sched['slot_duration_minutes'] * 60;

    // Get already booked appointments WITH their service durations for this date.
    // We need duration_minutes so we can block every slot that falls inside an
    // existing appointment's time window, not just the exact start time.
    // e.g. A root canal booked at 13:00 for 90 min must also block 13:30.
    // DATABASE SECURITY: prepared statement — $date is a parameter
    $slot_dur  = intval($sched['slot_duration_minutes']);
    $br_stmt   = $conn->prepare("
        SELECT a.appointment_time,
               COALESCE(s.duration_minutes, $slot_dur) AS duration_minutes
        FROM   appointments a
        LEFT JOIN services s ON s.id = a.service_id
        WHERE  a.appointment_date = ?
        AND    a.status NOT IN ('cancelled', 'no-show')
    ");
    $br_stmt->bind_param('s', $date);
    $br_stmt->execute();
    $booked_result = $br_stmt->get_result();
    $br_stmt->close();
    $booked_windows = [];
    while ($row = $booked_result->fetch_assoc()) {
        $appt_start = strtotime($row['appointment_time']);
        $booked_windows[] = [
            'start' => $appt_start,
            'end'   => $appt_start + (intval($row['duration_minutes']) * 60),
        ];
    }

    for ($t = $start; $t < $end; $t += $step) {
        $time_24 = date('H:i', $t);
        $time_12 = date('h:i A', $t);

        // A slot is blocked if it falls anywhere inside an existing appointment window.
        // Condition: appt_start <= slot_time < appt_end
        $is_blocked = false;
        foreach ($booked_windows as $win) {
            if ($t >= $win['start'] && $t < $win['end']) {
                $is_blocked = true;
                break;
            }
        }

        $slots[] = [
            'time_24'   => $time_24,
            'time_12'   => $time_12,
            'available' => !$is_blocked,
        ];
    }

    echo json_encode(['status' => 'ok', 'slots' => $slots]);
    exit();
}

// ============================================================
// UPDATE APPOINTMENT STATUS
// ============================================================
if ($action === 'update_status') {
    $id     = intval($body['id'] ?? 0);
    $status = $body['status'] ?? '';
    $allowed = ['pending', 'confirmed', 'completed', 'cancelled', 'no-show'];

    if (!$id || !in_array($status, $allowed)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid data.']);
        exit();
    }

    $stmt = $conn->prepare("UPDATE appointments SET status = ? WHERE id = ?");
    $stmt->bind_param('si', $status, $id);
    if ($stmt->execute()) {
        log_action($conn, $current_user_id, $current_user_name, 'Updated Appointment Status', 'appointments', $id, "Status changed to: $status");
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Update failed.']);
    }
    $stmt->close();
    exit();
}

// ============================================================
// DELETE APPOINTMENT (hard delete with related payments)
// ============================================================
if ($action === 'delete_appointment') {
    $id = intval($body['id'] ?? 0);

    if (!$id) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid appointment ID.']);
        exit();
    }

    // DATABASE SECURITY: $id is intval() above — safe positive integer
    $appt = $conn->query("SELECT appointment_code FROM appointments WHERE id = $id LIMIT 1")->fetch_assoc();
    if (!$appt) {
        echo json_encode(['status' => 'error', 'message' => 'Appointment not found.']);
        exit();
    }

    // Delete related payments first then appointment
    // DATABASE SECURITY: $id is intval() above — safe positive integer
    $conn->query("DELETE FROM bills    WHERE appointment_id = $id");
    $del = $conn->query("DELETE FROM appointments WHERE id = $id");

    if ($del) {
        log_action($conn, $current_user_id, $current_user_name, 'Deleted Appointment', 'appointments', $id, "Permanently deleted: " . $appt['appointment_code']);
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Delete failed.']);
    }
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Unknown action.']);
?>
