<?php
require_once '../includes/config.php';
require_once '../includes/db.php';

session_name('dcms_patient'); // Must be before session_start — isolates patient cookies from admin
if (session_status() === PHP_SESSION_NONE) { session_start(); }

// Require patient login
if (!isset($_SESSION['patient_id'])) {
    header('Location: login.php');
    exit();
}

$patient_id    = $_SESSION['patient_id'];
$patient_name  = $_SESSION['patient_name'];
$patient_phone = $_SESSION['patient_phone'] ?? '';
$patient_email = $_SESSION['patient_email'] ?? '';

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: login.php');
    exit();
}

// Load services with descriptions
$services = $conn->query("
    SELECT id, service_name, description, price, duration_minutes
    FROM services WHERE is_active = 1 ORDER BY service_name
")->fetch_all(MYSQLI_ASSOC);

// Load this patient's booking history
$my_bookings = $conn->query("
    SELECT a.id, a.appointment_code, a.appointment_date, a.appointment_time,
           a.status, a.notes, s.service_name
    FROM appointments a
    LEFT JOIN services s ON a.service_id = s.id
    LEFT JOIN patients p ON a.patient_id = p.id
    LEFT JOIN patient_accounts pa ON pa.phone = p.phone
    WHERE pa.id = $patient_id
    ORDER BY a.appointment_date DESC
    LIMIT 5
")->fetch_all(MYSQLI_ASSOC);

// Service icons mapping
$svc_icons = [
    'Dental Checkup'           => '🔍',
    'Tooth Extraction'         => '🦷',
    'Dental Cleaning'          => '✨',
    'Tooth Filling'            => '🔵',
    'Root Canal'               => '⚕️',
    'Orthodontic Consultation' => '😁',
    'Teeth Whitening'          => '🌟',
    'Dentures'                 => '🦷',
    'X-Ray'                    => '📷',
    'Fluoride Treatment'       => '💧',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book a Dental Appointment — DentalCare Clinic</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700&family=Outfit:wght@600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --blue:       #2563eb;
            --blue-dark:  #1e4d8c;
            --blue-light: #eff6ff;
            --blue-mid:   #dbeafe;
            --green:      #16a34a;
            --green-bg:   #dcfce7;
            --danger:     #dc2626;
            --warning:    #d97706;
            --warning-bg: #fef3c7;
            --gray-900:   #0f172a;
            --gray-700:   #334155;
            --gray-600:   #475569;
            --gray-500:   #64748b;
            --gray-400:   #94a3b8;
            --gray-200:   #e2e8f0;
            --gray-100:   #f1f5f9;
            --white:      #ffffff;
        }

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'DM Sans', sans-serif;
            background: linear-gradient(160deg, #0a1628 0%, #1a3a6b 50%, #0f2347 100%);
            min-height: 100vh;
            padding: 24px 16px 48px;
        }

        .wrapper { max-width: 700px; margin: 0 auto; }

        /* Top bar */
        .top-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 22px;
        }
        .greeting {
            display: flex;
            align-items: center;
            gap: 10px;
            color: rgba(255,255,255,0.85);
            font-size: 0.875rem;
        }
        .greeting-avatar {
            width: 32px; height: 32px;
            background: var(--blue);
            border-radius: 8px;
            display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 0.78rem; color: white;
        }
        .btn-logout {
            padding: 6px 14px;
            background: rgba(255,255,255,0.1);
            color: rgba(255,255,255,0.75);
            border: 1px solid rgba(255,255,255,0.2);
            border-radius: 7px;
            font-size: 0.78rem;
            cursor: pointer;
            text-decoration: none;
            font-family: inherit;
            transition: background 0.15s;
        }
        .btn-logout:hover { background: rgba(255,255,255,0.18); }

        /* Clinic header */
        .clinic-header {
            text-align: center;
            margin-bottom: 24px;
            color: white;
        }
        .clinic-logo {
            width: 58px; height: 58px;
            background: var(--blue);
            border-radius: 16px;
            display: flex; align-items: center; justify-content: center;
            font-size: 28px;
            margin: 0 auto 14px;
            box-shadow: 0 4px 24px rgba(37,99,235,0.4);
        }
        .clinic-header h1 {
            font-family: 'Outfit', sans-serif;
            font-size: 1.55rem;
            font-weight: 800;
            margin-bottom: 5px;
        }
        .clinic-header p {
            font-size: 0.82rem;
            color: rgba(255,255,255,0.55);
        }

        /* Main card */
        .booking-card {
            background: var(--white);
            border-radius: 18px;
            padding: 32px 30px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            animation: su 0.3s ease;
        }
        @keyframes su {
            from { opacity: 0; transform: translateY(16px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        /* Step indicator */
        .steps {
            display: flex;
            align-items: center;
            margin-bottom: 26px;
        }
        .step {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 4px;
            position: relative;
        }
        .step:not(:last-child)::after {
            content: '';
            position: absolute;
            top: 12px; left: 55%;
            width: 90%; height: 2px;
            background: var(--gray-200); z-index: 0;
        }
        .step.done:not(:last-child)::after { background: var(--blue); }
        .sn {
            width: 26px; height: 26px;
            border-radius: 50%;
            background: var(--gray-200);
            color: var(--gray-500);
            font-size: 0.72rem; font-weight: 700;
            display: flex; align-items: center; justify-content: center;
            z-index: 1; transition: all 0.2s;
        }
        .step.active .sn { background: var(--blue); color: white; }
        .step.done .sn   { background: var(--green); color: white; }
        .sl {
            font-size: 0.62rem;
            color: var(--gray-400);
            font-weight: 500;
            text-align: center;
        }
        .step.active .sl { color: var(--blue); font-weight: 600; }
        .step.done .sl   { color: var(--green); }

        /* Panels */
        .panel { display: none; }
        .panel.active { display: block; }

        .panel-title {
            font-family: 'Outfit', sans-serif;
            font-size: 0.95rem;
            font-weight: 700;
            color: var(--gray-900);
            margin-bottom: 16px;
            display: flex; align-items: center; gap: 8px;
        }
        .panel-title i { color: var(--blue); }

        /* Service cards grid */
        .services-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
            margin-bottom: 6px;
        }
        .svc-card {
            border: 2px solid var(--gray-200);
            border-radius: 10px;
            padding: 14px 14px;
            cursor: pointer;
            transition: all 0.15s;
            background: var(--white);
            text-align: left;
        }
        .svc-card:hover {
            border-color: var(--blue);
            background: var(--blue-light);
        }
        .svc-card.selected {
            border-color: var(--blue);
            background: var(--blue-light);
            box-shadow: 0 0 0 3px rgba(37,99,235,0.12);
        }
        .svc-icon { font-size: 1.4rem; margin-bottom: 5px; }
        .svc-name {
            font-weight: 700;
            font-size: 0.82rem;
            color: var(--gray-900);
            margin-bottom: 3px;
        }
        .svc-price {
            font-size: 0.75rem;
            color: var(--blue);
            font-weight: 600;
        }
        .svc-dur {
            font-size: 0.68rem;
            color: var(--gray-400);
        }

        /* Date & slots */
        label {
            display: block;
            font-size: 0.79rem;
            font-weight: 600;
            color: var(--gray-700);
            margin-bottom: 5px;
        }
        input, select, textarea {
            width: 100%;
            padding: 10px 13px;
            border: 1.5px solid var(--gray-200);
            border-radius: 8px;
            font-family: 'DM Sans', sans-serif;
            font-size: 0.875rem;
            color: var(--gray-900);
            background: var(--white);
            outline: none;
            transition: border-color 0.15s;
        }
        input:focus, select:focus, textarea:focus {
            border-color: var(--blue);
            box-shadow: 0 0 0 3px rgba(37,99,235,0.1);
        }
        input.err { border-color: var(--danger); }
        .ferr {
            font-size: 0.72rem;
            color: var(--danger);
            margin-top: 3px;
            display: none;
        }
        textarea { resize: vertical; min-height: 80px; }

        .slots-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 7px;
            margin-top: 10px;
        }
        .slot-btn {
            padding: 9px 4px;
            border: 1.5px solid var(--gray-200);
            border-radius: 7px;
            background: var(--white);
            font-family: 'DM Sans', sans-serif;
            font-size: 0.75rem;
            font-weight: 500;
            color: var(--gray-900);
            cursor: pointer;
            text-align: center;
            transition: all 0.13s;
        }
        .slot-btn:hover   { border-color: var(--blue); background: var(--blue-light); color: var(--blue); }
        .slot-btn.sel     { border-color: var(--blue); background: var(--blue); color: white; font-weight: 600; }
        .slot-btn.taken   { background: var(--gray-100); color: var(--gray-400); cursor: not-allowed; border-color: var(--gray-200); text-decoration: line-through; }
        .slots-msg {
            text-align: center;
            padding: 22px;
            color: var(--gray-400);
            font-size: 0.82rem;
        }

        /* Review summary */
        .summary-card {
            background: var(--blue-light);
            border: 1px solid var(--blue-mid);
            border-radius: 10px;
            padding: 16px 18px;
            margin-bottom: 16px;
        }
        .sum-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            padding: 6px 0;
            border-bottom: 1px solid var(--blue-mid);
            font-size: 0.875rem;
        }
        .sum-row:last-child { border-bottom: none; }
        .sum-label { color: var(--gray-600); font-weight: 500; }
        .sum-value { font-weight: 600; color: var(--gray-900); text-align: right; }

        /* Notice box */
        .notice-box {
            background: var(--warning-bg);
            border: 1px solid #fde68a;
            border-radius: 8px;
            padding: 11px 14px;
            font-size: 0.8rem;
            color: #92400e;
            margin-bottom: 12px;
            display: flex;
            gap: 8px;
            align-items: flex-start;
        }

        /* Buttons */
        .btn-main {
            width: 100%;
            padding: 12px;
            background: var(--blue);
            color: white;
            border: none;
            border-radius: 9px;
            font-family: 'DM Sans', sans-serif;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-top: 18px;
            transition: all 0.15s;
        }
        .btn-main:hover { background: var(--blue-dark); transform: translateY(-1px); }
        .btn-main:disabled { background: var(--gray-400); cursor: not-allowed; transform: none; }
        .btn-back {
            background: none;
            border: none;
            color: var(--gray-400);
            font-size: 0.8rem;
            cursor: pointer;
            padding: 0;
            font-family: inherit;
            display: flex;
            align-items: center;
            gap: 4px;
            margin-bottom: 14px;
        }
        .btn-back:hover { color: var(--gray-900); }

        /* Success */
        .success-box {
            text-align: center;
            padding: 10px 0;
        }
        .suc-icon {
            width: 72px; height: 72px;
            background: var(--green-bg);
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 32px;
            margin: 0 auto 16px;
        }
        .req-id {
            display: inline-block;
            font-family: 'Outfit', sans-serif;
            font-size: 1.65rem;
            font-weight: 800;
            color: var(--blue);
            letter-spacing: 0.05em;
            background: var(--blue-light);
            border: 2px solid var(--blue-mid);
            border-radius: 10px;
            padding: 8px 22px;
            margin: 10px 0;
        }
        .info-note {
            background: var(--blue-light);
            border: 1px solid var(--blue-mid);
            border-radius: 8px;
            padding: 12px 14px;
            font-size: 0.8rem;
            color: var(--blue-dark);
            margin-top: 14px;
            text-align: left;
        }
        .info-note ul {
            margin: 8px 0 0 16px;
        }
        .info-note li { margin-bottom: 3px; }

        /* History section */
        .history-section {
            background: var(--white);
            border-radius: 16px;
            padding: 22px 26px;
            margin-top: 16px;
            box-shadow: 0 8px 30px rgba(0,0,0,0.15);
        }
        .history-section h6 {
            font-family: 'Outfit', sans-serif;
            font-size: 0.88rem;
            font-weight: 700;
            color: var(--gray-900);
            margin-bottom: 14px;
            display: flex;
            align-items: center;
            gap: 7px;
        }
        .hist-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 9px 0;
            border-bottom: 1px solid var(--gray-100);
            font-size: 0.82rem;
            gap: 10px;
        }
        .hist-row:last-child { border-bottom: none; }
        .hist-code {
            font-weight: 700;
            color: var(--blue);
            font-size: 0.78rem;
        }
        .hist-date { color: var(--gray-500); font-size: 0.75rem; margin-top: 2px; }
        .status-badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 0.68rem;
            font-weight: 700;
            white-space: nowrap;
            flex-shrink: 0;
        }
        .st-pending   { background: #fef3c7; color: #d97706; }
        .st-confirmed { background: #dbeafe; color: #1d4ed8; }
        .st-completed { background: #dcfce7; color: #16a34a; }
        .st-cancelled { background: #fee2e2; color: #dc2626; }
        .st-no-show   { background: #f1f5f9; color: #64748b; }

        @media (max-width: 520px) {
            .booking-card { padding: 24px 18px; }
            .slots-grid   { grid-template-columns: repeat(3, 1fr); }
            .services-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<div class="wrapper">

    <!-- Top bar -->
    <div class="top-bar">
        <div class="greeting">
            <div class="greeting-avatar">
                <?php echo strtoupper(substr($patient_name, 0, 1)); ?>
            </div>
            <span>Hello, <strong><?php echo htmlspecialchars(explode(' ', $patient_name)[0]); ?></strong> 👋</span>
        </div>
        <a href="?logout=1" class="btn-logout">
            <i class="bi bi-box-arrow-right"></i> Sign out
        </a>
    </div>

    <!-- Clinic Header -->
    <div class="clinic-header">
        <div class="clinic-logo">🦷</div>
        <h1>DentalCare Clinic</h1>
        <p>Book your appointment in 4 easy steps — fast and free</p>
    </div>

    <!-- Booking Card -->
    <div class="booking-card">

        <!-- Steps -->
        <div class="steps" id="stepsBar">
            <div class="step active" id="si1"><div class="sn">1</div><div class="sl">Service</div></div>
            <div class="step"        id="si2"><div class="sn">2</div><div class="sl">Schedule</div></div>
            <div class="step"        id="si3"><div class="sn">3</div><div class="sl">Details</div></div>
            <div class="step"        id="si4"><div class="sn">4</div><div class="sl">Confirm</div></div>
        </div>

        <!-- ======================================================
             PANEL 1: Select Service
        ====================================================== -->
        <div class="panel active" id="p1">
            <div class="panel-title">
                <i class="bi bi-scissors"></i> What service do you need?
            </div>
            <div class="services-grid" id="servicesGrid">
                <?php foreach ($services as $s):
                    $icon = $svc_icons[$s['service_name']] ?? '🦷';
                    $dur  = $s['duration_minutes'] ? $s['duration_minutes'] . ' min' : '';
                ?>
                <div class="svc-card"
                     onclick="selectService(<?php echo $s['id']; ?>, '<?php echo htmlspecialchars($s['service_name'], ENT_QUOTES); ?>', <?php echo $s['price']; ?>, '<?php echo $dur; ?>')"
                     data-id="<?php echo $s['id']; ?>">
                    <div class="svc-icon"><?php echo $icon; ?></div>
                    <div class="svc-name"><?php echo htmlspecialchars($s['service_name']); ?></div>
                    <div class="svc-price">₱<?php echo number_format($s['price'], 2); ?></div>
                    <?php if ($dur): ?>
                    <div class="svc-dur"><i class="bi bi-clock"></i> <?php echo $dur; ?></div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="ferr" id="err_svc" style="margin-top:8px;">Please select a service to continue.</div>
            <button class="btn-main" onclick="goTo2()">
                Next — Choose Schedule <i class="bi bi-arrow-right"></i>
            </button>
        </div>

        <!-- ======================================================
             PANEL 2: Choose Date & Time
        ====================================================== -->
        <div class="panel" id="p2">
            <button class="btn-back" onclick="goTo1()">
                <i class="bi bi-arrow-left"></i> Back to Services
            </button>
            <div class="panel-title">
                <i class="bi bi-calendar3"></i> Choose your preferred date and time
            </div>

            <!-- Selected service reminder -->
            <div id="svc_reminder" style="background:var(--blue-light);border:1px solid var(--blue-mid);border-radius:8px;padding:10px 14px;margin-bottom:16px;font-size:0.82rem;display:flex;align-items:center;gap:8px;">
                <i class="bi bi-check-circle-fill" style="color:var(--blue);"></i>
                <span>Service: <strong id="svc_reminder_name"></strong>
                — <span id="svc_reminder_price" style="color:var(--blue);font-weight:600;"></span></span>
            </div>

            <div style="margin-bottom:16px;">
                <label>Select Date</label>
                <input type="date" id="pub_date" min="">
                <div class="ferr" id="err_date">Please select a date.</div>
            </div>

            <div>
                <label>Available Time Slots</label>
                <div id="slotsContainer">
                    <div class="slots-msg">
                        <i class="bi bi-calendar-event" style="font-size:1.5rem;display:block;margin-bottom:6px;"></i>
                        Select a date above to see available slots
                    </div>
                </div>
                <div class="ferr" id="err_slot">Please select a time slot.</div>
            </div>

            <button class="btn-main" onclick="goTo3()">
                Next — Your Details <i class="bi bi-arrow-right"></i>
            </button>
        </div>

        <!-- ======================================================
             PANEL 3: Patient Details + Complaint
        ====================================================== -->
        <div class="panel" id="p3">
            <button class="btn-back" onclick="goTo2()">
                <i class="bi bi-arrow-left"></i> Back to Schedule
            </button>
            <div class="panel-title">
                <i class="bi bi-person-fill"></i> Your information
            </div>

            <!-- Auto-filled from account — read only -->
            <div style="background:var(--gray-100);border-radius:8px;padding:14px 16px;margin-bottom:16px;">
                <div style="font-size:0.75rem;color:var(--gray-500);font-weight:600;text-transform:uppercase;letter-spacing:0.05em;margin-bottom:8px;">
                    Your registered details
                </div>
                <div style="display:flex;gap:20px;flex-wrap:wrap;font-size:0.85rem;">
                    <div><i class="bi bi-person" style="color:var(--blue);margin-right:5px;"></i>
                        <strong><?php echo htmlspecialchars($patient_name); ?></strong>
                    </div>
                    <div><i class="bi bi-telephone" style="color:var(--blue);margin-right:5px;"></i>
                        <?php echo $patient_phone ? htmlspecialchars($patient_phone) : '<em style="color:var(--gray-400)">No phone — please update your profile</em>'; ?>
                    </div>
                    <div><i class="bi bi-envelope" style="color:var(--blue);margin-right:5px;"></i>
                        <?php echo htmlspecialchars($patient_email); ?>
                    </div>
                </div>
                <div style="font-size:0.72rem;color:var(--gray-400);margin-top:6px;">
                    Not you? <a href="?logout=1" style="color:var(--blue);">Sign out</a> and log in with the correct account.
                </div>
            </div>

            <div style="margin-bottom:14px;">
                <label>Chief Complaint / Reason for Visit <span style="font-weight:400;color:var(--gray-400)">(optional)</span></label>
                <textarea id="pub_notes"
                    placeholder="Describe what's bothering you. Example: 'Toothache on upper left for 3 days' or 'Need cleaning and checkup'..."
                    rows="3"></textarea>
                <div style="font-size:0.72rem;color:var(--gray-400);margin-top:4px;">
                    The more detail you give, the better the dentist can prepare for your visit.
                </div>
            </div>

            <button class="btn-main" onclick="goTo4()">
                Review My Booking <i class="bi bi-arrow-right"></i>
            </button>
        </div>

        <!-- ======================================================
             PANEL 4: Review & Confirm
        ====================================================== -->
        <div class="panel" id="p4">
            <button class="btn-back" onclick="goTo3()">
                <i class="bi bi-arrow-left"></i> Back to Details
            </button>
            <div class="panel-title">
                <i class="bi bi-check-circle"></i> Review your booking
            </div>

            <div class="summary-card" id="summaryBox"></div>

            <div class="notice-box">
                <i class="bi bi-info-circle-fill" style="flex-shrink:0;margin-top:1px;"></i>
                <div>
                    <strong>What happens after you confirm?</strong><br>
                    Your booking will be marked as <strong>Pending</strong> until the clinic staff reviews and confirms it.
                    Please wait for a call or visit the clinic directly to confirm.
                </div>
            </div>

            <button class="btn-main" id="submitBtn" onclick="submitBooking()">
                <i class="bi bi-calendar-check"></i> Confirm Booking
            </button>
        </div>

        <!-- ======================================================
             PANEL 5: Success
        ====================================================== -->
        <div class="panel" id="p5">
            <div class="success-box">
                <div class="suc-icon">✅</div>
                <h5 style="font-family:'Outfit',sans-serif;font-weight:800;color:#15803d;font-size:1.15rem;">
                    Booking Request Submitted!
                </h5>
                <p style="font-size:0.85rem;color:var(--gray-600);margin-top:6px;">
                    Your appointment request has been received.
                </p>
                <div class="req-id" id="reqId"></div>
                <p style="font-size:0.78rem;color:var(--gray-500);margin-top:4px;">
                    Save your Request ID. The clinic will contact you to confirm.
                </p>
                <div class="info-note">
                    <strong style="color:var(--blue-dark);">📋 What to do next:</strong>
                    <ul>
                        <li>Wait for a call or message from the clinic</li>
                        <li>Come 10 minutes before your scheduled time</li>
                        <li>Bring a valid ID</li>
                        <li>Your booking history below will update when confirmed</li>
                    </ul>
                </div>
                <button class="btn-main" onclick="resetAndBookAnother()" style="margin-top:16px;">
                    <i class="bi bi-plus-circle"></i> Book Another Appointment
                </button>
            </div>
        </div>

    </div>
    <!-- /booking card -->

    <!-- Booking History -->
    <?php if (!empty($my_bookings)): ?>
    <div class="history-section">
        <h6><i class="bi bi-clock-history" style="color:var(--blue);"></i> My Recent Bookings</h6>
        <?php foreach ($my_bookings as $b): ?>
        <div class="hist-row">
            <div>
                <div class="hist-code"><?php echo htmlspecialchars($b['appointment_code']); ?></div>
                <div style="font-size:0.82rem;font-weight:500;color:var(--gray-700);">
                    <?php echo htmlspecialchars($b['service_name'] ?? 'N/A'); ?>
                </div>
                <div class="hist-date">
                    <?php echo date('M d, Y', strtotime($b['appointment_date'])); ?> at
                    <?php echo date('h:i A', strtotime($b['appointment_time'])); ?>
                </div>
            </div>
            <span class="status-badge st-<?php echo $b['status']; ?>">
                <?php echo ucfirst($b['status']); ?>
            </span>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <p style="text-align:center;color:rgba(255,255,255,0.3);font-size:0.7rem;margin-top:16px;">
        DentalCare Clinic &copy; <?php echo date('Y'); ?> — Your dental health, our priority
    </p>

</div>
<!-- /wrapper -->

<script>
// ======================================================
// State
// ======================================================
var selServiceId    = null;
var selServiceName  = '';
var selServicePrice = 0;
var selServiceDur   = '';
var selSlot         = '';
var selSlotLabel    = '';

// Set minimum date to tomorrow on load
window.addEventListener('DOMContentLoaded', function() {
    var d = new Date();
    d.setDate(d.getDate() + 1);
    document.getElementById('pub_date').min = d.toISOString().split('T')[0];
    document.getElementById('pub_date').addEventListener('change', loadSlots);
});

// ======================================================
// Service selection
// ======================================================
function selectService(id, name, price, dur) {
    selServiceId    = id;
    selServiceName  = name;
    selServicePrice = price;
    selServiceDur   = dur;

    // Highlight selected card
    document.querySelectorAll('.svc-card').forEach(function(c) {
        c.classList.toggle('selected', parseInt(c.dataset.id) === id);
    });

    // Hide error
    document.getElementById('err_svc').style.display = 'none';
}

// ======================================================
// Load time slots for chosen date
// ======================================================
function loadSlots() {
    var date = document.getElementById('pub_date').value;
    if (!date) return;
    selSlot = ''; selSlotLabel = '';

    var c = document.getElementById('slotsContainer');
    c.innerHTML = '<div class="slots-msg"><div style="display:inline-block;width:22px;height:22px;border:2px solid #bfdbfe;border-top-color:#2563eb;border-radius:50%;animation:spin 0.7s linear infinite;"></div><br>Loading available slots...</div>';

    fetch('<?php echo BASE_URL; ?>api/public.php?action=get_slots&date=' + date)
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (!data.slots || data.slots.length === 0) {
            c.innerHTML = '<div class="slots-msg" style="color:var(--danger);">' +
                '<i class="bi bi-calendar-x" style="font-size:1.5rem;display:block;margin-bottom:6px;"></i>' +
                (data.message || 'No available slots for this date.') + '</div>';
            return;
        }

        var avail = data.slots.filter(function(s) { return s.available; });
        var taken = data.slots.filter(function(s) { return !s.available; });

        var html = '<div class="slots-grid">';
        data.slots.forEach(function(s) {
            if (s.available) {
                html += '<button class="slot-btn" onclick="pickSlot(this,\'' + s.time_24 + '\',\'' + s.time_12 + '\')">' + s.time_12 + '</button>';
            } else {
                html += '<button class="slot-btn taken" disabled title="Already booked">' + s.time_12 + '</button>';
            }
        });
        html += '</div>';
        html += '<div style="font-size:0.72rem;color:var(--gray-400);margin-top:8px;">';
        html += '<i class="bi bi-info-circle"></i> ' + avail.length + ' slots available, ' + taken.length + ' already booked.';
        html += '</div>';
        c.innerHTML = html;
    })
    .catch(function() {
        c.innerHTML = '<div class="slots-msg" style="color:var(--danger);">Failed to load slots. Please try again.</div>';
    });
}

function pickSlot(btn, t24, t12) {
    document.querySelectorAll('.slot-btn').forEach(function(b) { b.classList.remove('sel'); });
    btn.classList.add('sel');
    selSlot      = t24;
    selSlotLabel = t12;
    document.getElementById('err_slot').style.display = 'none';
}

// ======================================================
// Navigation between panels
// ======================================================
function goTo1() { showPanel(1); }

function goTo2() {
    if (!selServiceId) {
        document.getElementById('err_svc').style.display = 'block';
        return;
    }
    // Update the service reminder bar in panel 2
    document.getElementById('svc_reminder_name').textContent  = selServiceName;
    document.getElementById('svc_reminder_price').textContent = '₱' + parseFloat(selServicePrice).toLocaleString('en-PH', {minimumFractionDigits:2});
    showPanel(2);
}

function goTo3() {
    var date = document.getElementById('pub_date').value;
    if (!date) { showErr('err_date', 'pub_date'); return; } else hideErr('err_date', 'pub_date');
    if (!selSlot) { document.getElementById('err_slot').style.display = 'block'; return; }
    document.getElementById('err_slot').style.display = 'none';
    showPanel(3);
}

function goTo4() {
    // Build review summary
    var dateObj = new Date(document.getElementById('pub_date').value + 'T00:00:00');
    var dateStr = dateObj.toLocaleDateString('en-PH', {weekday:'long', year:'numeric', month:'long', day:'numeric'});
    var notes   = document.getElementById('pub_notes').value.trim();

    var html = '';
    html += sumRow('Patient',   '<?php echo htmlspecialchars($patient_name, ENT_QUOTES); ?>');
    html += sumRow('Phone',     '<?php echo htmlspecialchars($patient_phone, ENT_QUOTES); ?>');
    html += sumRow('Service',   selServiceName);
    html += sumRow('Date',      dateStr);
    html += sumRow('Time',      selSlotLabel);
    html += sumRow('Est. Fee',  '₱' + parseFloat(selServicePrice).toLocaleString('en-PH', {minimumFractionDigits:2}));
    if (selServiceDur) html += sumRow('Duration', selServiceDur);
    if (notes) html += sumRow('Notes', notes);

    document.getElementById('summaryBox').innerHTML = html;
    showPanel(4);
}

function sumRow(label, value) {
    return '<div class="sum-row"><span class="sum-label">' + label + '</span><span class="sum-value">' + value + '</span></div>';
}

// ======================================================
// Submit booking
// ======================================================
function submitBooking() {
    var btn = document.getElementById('submitBtn');
    btn.disabled = true;
    btn.innerHTML = '<span style="display:inline-block;width:16px;height:16px;border:2px solid rgba(255,255,255,0.35);border-top-color:white;border-radius:50%;animation:spin 0.7s linear infinite;"></span> Submitting...';

    fetch('<?php echo BASE_URL; ?>api/public.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action:     'submit_booking',
            phone:      '<?php echo htmlspecialchars($patient_phone, ENT_QUOTES); ?>',
            first_name: '<?php echo htmlspecialchars(explode(' ', trim($patient_name))[0] ?? '', ENT_QUOTES); ?>',
            last_name:  '<?php echo htmlspecialchars(implode(' ', array_slice(explode(' ', trim($patient_name)), 1)) ?: '', ENT_QUOTES); ?>',
            service_id: selServiceId,
            date:       document.getElementById('pub_date').value,
            time:       selSlot,
            notes:      document.getElementById('pub_notes').value.trim()
        })
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.status === 'success') {
            document.getElementById('reqId').textContent = data.request_id;
            showPanel(5);
        } else {
            alert('Error: ' + (data.message || 'Could not submit. Please try again.'));
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-calendar-check"></i> Confirm Booking';
        }
    })
    .catch(function() {
        alert('Network error. Please check your connection and try again.');
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-calendar-check"></i> Confirm Booking';
    });
}

// ======================================================
// Reset and book another
// ======================================================
function resetAndBookAnother() {
    selServiceId = null; selServiceName = ''; selServicePrice = 0; selServiceDur = '';
    selSlot = ''; selSlotLabel = '';
    document.querySelectorAll('.svc-card').forEach(function(c) { c.classList.remove('selected'); });
    document.getElementById('pub_date').value = '';
    document.getElementById('pub_notes').value = '';
    document.getElementById('slotsContainer').innerHTML =
        '<div class="slots-msg"><i class="bi bi-calendar-event" style="font-size:1.5rem;display:block;margin-bottom:6px;"></i>Select a date above to see available slots</div>';
    showPanel(1);
    location.reload(); // refresh booking history
}

// ======================================================
// Panel switcher
// ======================================================
function showPanel(n) {
    [1, 2, 3, 4, 5].forEach(function(i) {
        var p = document.getElementById('p' + i);
        if (p) p.classList.toggle('active', i === n);
        var si = document.getElementById('si' + i);
        if (si) {
            si.classList.remove('active', 'done');
            if (i < n)       si.classList.add('done');
            else if (i === n) si.classList.add('active');
        }
    });
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function showErr(eId, iId) {
    document.getElementById(eId).style.display = 'block';
    var el = document.getElementById(iId);
    if (el) el.classList.add('err');
}
function hideErr(eId, iId) {
    document.getElementById(eId).style.display = 'none';
    var el = document.getElementById(iId);
    if (el) el.classList.remove('err');
}

// Spinner keyframe
var styleEl = document.createElement('style');
styleEl.textContent = '@keyframes spin { to { transform: rotate(360deg); } }';
document.head.appendChild(styleEl);
</script>
</body>
</html>
