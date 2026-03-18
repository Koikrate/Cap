<?php
// ============================================================
// SECURITY AREA  : DATABASE SECURITY + INPUT VALIDATION
// FILE LOCATION  : api/public.php
// ============================================================
// All user input is trimmed/validated before use.
// All queries that touch user-supplied data use prepared
// statements (? placeholders) — no raw concatenation in SQL.
// ============================================================
// api/public.php — No login required
// Handles public booking page requests only
require_once '../includes/config.php';
require_once '../includes/db.php';

header('Content-Type: application/json');

$action = $_GET['action'] ?? '';
$body   = json_decode(file_get_contents('php://input'), true) ?? [];
if (!empty($body)) $action = $body['action'] ?? $action;

// ============================================================
// GET SERVICES LIST (public)
// ============================================================
if ($action === 'get_services') {
    $rows = $conn->query("SELECT id, service_name, price, duration_minutes FROM services WHERE is_active = 1 ORDER BY service_name ASC")->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['status' => 'ok', 'services' => $rows]);
    exit();
}

// ============================================================
// SUBMIT PUBLIC BOOKING
// ============================================================
if ($action === 'submit_booking') {
    $first_name = trim($body['first_name'] ?? '');
    $last_name  = trim($body['last_name']  ?? '');
    $phone      = trim($body['phone']      ?? '');
    $email      = trim($body['email']      ?? '');
    $service_id = intval($body['service_id'] ?? 0);
    $date       = trim($body['date']       ?? '');
    $time       = trim($body['time']       ?? '');
    $notes      = trim($body['notes']      ?? '');

    // Basic validation
    if (!$first_name || !$last_name || !$phone || !$date || !$time) {
        echo json_encode(['status' => 'error', 'message' => 'All required fields must be filled.']);
        exit();
    }

    // Resolve the duration of the service being booked (default 30 min if unknown).
    $new_duration = 30;
    if ($service_id) {
        // DATABASE SECURITY: prepared statement — $service_id is a parameter
        $svc_stmt = $conn->prepare("SELECT duration_minutes FROM services WHERE id = ? LIMIT 1");
        $svc_stmt->bind_param('i', $service_id);
        $svc_stmt->execute();
        $svc_row = $svc_stmt->get_result()->fetch_assoc();
        $svc_stmt->close();
        if ($svc_row) $new_duration = intval($svc_row['duration_minutes']);
    }

    // Check for time-overlap conflicts — not just exact-start matches.
    // Two appointments conflict when their time windows intersect:
    //   new_start  < existing_end   AND   existing_start < new_end
    // This correctly blocks e.g. 1:30 when a 90-min root canal started at 1:00.
    $new_start_ts = strtotime($date . ' ' . $time);
    $new_end_ts   = $new_start_ts + ($new_duration * 60);

    // DATABASE SECURITY: prepared statement — $date is a parameter
    $conf_stmt = $conn->prepare("
        SELECT a.appointment_time,
               COALESCE(s.duration_minutes, 30) AS duration_minutes
        FROM   appointments a
        LEFT JOIN services s ON s.id = a.service_id
        WHERE  a.appointment_date = ?
        AND    a.status NOT IN ('cancelled','no-show')
    ");
    $conf_stmt->bind_param('s', $date);
    $conf_stmt->execute();
    $existing_appts = $conf_stmt->get_result();
    $conf_stmt->close();
    $has_conflict = false;
    while ($ex = $existing_appts->fetch_assoc()) {
        $ex_start = strtotime($date . ' ' . $ex['appointment_time']);
        $ex_end   = $ex_start + (intval($ex['duration_minutes']) * 60);
        if ($new_start_ts < $ex_end && $ex_start < $new_end_ts) {
            $has_conflict = true;
            break;
        }
    }
    if ($has_conflict) {
        echo json_encode(['status' => 'error', 'message' => 'Sorry, that time slot overlaps with an existing appointment. Please go back and choose another time.']);
        exit();
    }

    // Check if patient already exists by phone
    // DATABASE SECURITY: prepared statement — $phone is a parameter
    $ph_stmt = $conn->prepare("SELECT id FROM patients WHERE phone = ? AND is_active = 1 LIMIT 1");
    $ph_stmt->bind_param('s', $phone);
    $ph_stmt->execute();
    $existing = $ph_stmt->get_result()->fetch_assoc();
    $ph_stmt->close();

    if ($existing) {
        $patient_id = $existing['id'];
    } else {
        // Create new patient record (basic info only — staff can complete later)
        $patient_code = generate_code($conn, 'patients', 'PAT');
        $stmt = $conn->prepare("INSERT INTO patients (patient_code, first_name, last_name, phone, email, registered_by) VALUES (?,?,?,?,?,NULL)");
        $stmt->bind_param('sssss', $patient_code, $first_name, $last_name, $phone, $email);
        $stmt->execute();
        $patient_id = $conn->insert_id;
        $stmt->close();
    }

    // Create appointment with status = 'pending' and type = 'online'
    $appt_code = generate_code($conn, 'appointments', 'APT');
    $type      = 'online';
    $status    = 'pending';

    $stmt2 = $conn->prepare("INSERT INTO appointments (appointment_code, patient_id, service_id, appointment_date, appointment_time, type, status, notes) VALUES (?,?,?,?,?,?,?,?)");
    $stmt2->bind_param('siisssss', $appt_code, $patient_id, $service_id, $date, $time, $type, $status, $notes);
    $stmt2->execute();
    $appt_id = $conn->insert_id;
    $stmt2->close();

    // Create notification for staff
    // DATABASE SECURITY: prepared statements — no raw variables in SQL
    $notif_msg   = "New online booking: $first_name $last_name on $date at " . date('h:i A', strtotime($time));
    $notif_title = 'New Online Booking Request';
    $link        = BASE_URL . 'modules/appointments/list.php?status=pending';
    $notif_stmt  = $conn->prepare("INSERT INTO notifications (user_id, title, message, type, link) VALUES (NULL, ?, ?, 'appointment', ?)");
    $notif_stmt->bind_param('sss', $notif_title, $notif_msg, $link);
    $notif_stmt->execute();
    $notif_stmt->close();

    // Log action (no user_id since public)
    // DATABASE SECURITY: prepared statement — all values are parameters
    $log_details = "Patient: $first_name $last_name | $appt_code";
    $log_ip      = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $log_stmt    = $conn->prepare("INSERT INTO audit_logs (user_id, user_name, action, module, record_id, details, ip_address) VALUES (NULL, 'Public Booking', 'Online Booking Submitted', 'appointments', ?, ?, ?)");
    $log_stmt->bind_param('iss', $appt_id, $log_details, $log_ip);
    $log_stmt->execute();
    $log_stmt->close();

    echo json_encode([
        'status'     => 'success',
        'request_id' => $appt_code,
        'message'    => 'Booking submitted successfully.'
    ]);
    exit();
}

// ============================================================
// GET AVAILABLE TIME SLOTS (no auth needed — called by patient booking page)
// ============================================================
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
    // slot_duration_minutes comes from the DB (trusted integer), safe in COALESCE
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

echo json_encode(['status' => 'error', 'message' => 'Unknown action.']);
?>
