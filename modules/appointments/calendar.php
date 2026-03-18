<?php
require_once '../../includes/config.php';
require_once '../../includes/db.php';
require_once '../../includes/auth.php';

// Get month/year to display (default: current month)
$year  = intval($_GET['year']  ?? date('Y'));
$month = intval($_GET['month'] ?? date('n'));

// Clamp month
if ($month < 1)  { $month = 12; $year--; }
if ($month > 12) { $month = 1;  $year++; }

$month_start  = sprintf('%04d-%02d-01', $year, $month);
$month_end    = date('Y-m-t', strtotime($month_start));
$month_label  = date('F Y', strtotime($month_start));
$today        = date('Y-m-d');

// Previous / Next nav links
$prev_month = $month - 1;
$prev_year  = $year;
if ($prev_month < 1) { $prev_month = 12; $prev_year--; }

$next_month = $month + 1;
$next_year  = $year;
if ($next_month > 12) { $next_month = 1; $next_year++; }

// Fetch all appointments this month
$appts_raw = $conn->query("
    SELECT a.id, a.appointment_date, a.appointment_time,
           a.status, a.type,
           CONCAT(p.first_name,' ',p.last_name) as patient_name,
           s.service_name
    FROM appointments a
    LEFT JOIN patients p ON a.patient_id = p.id
    LEFT JOIN services s ON a.service_id = s.id
    WHERE a.appointment_date BETWEEN '$month_start' AND '$month_end'
    ORDER BY a.appointment_time ASC
")->fetch_all(MYSQLI_ASSOC);

// Fetch blocked dates this month
$blocked_raw = $conn->query("
    SELECT blocked_date, reason FROM blocked_dates
    WHERE blocked_date BETWEEN '$month_start' AND '$month_end'
")->fetch_all(MYSQLI_ASSOC);

// Group appointments by date
$appts_by_date   = [];
foreach ($appts_raw as $a) {
    $appts_by_date[$a['appointment_date']][] = $a;
}

// Group blocked dates
$blocked_by_date = [];
foreach ($blocked_raw as $b) {
    $blocked_by_date[$b['blocked_date']] = $b['reason'];
}

// Calendar grid: what day of week does the month start on (0=Sun)
$first_day_of_week = intval(date('w', strtotime($month_start))); // 0=Sun
$days_in_month     = intval(date('t', strtotime($month_start)));

// Status badge color map
$status_colors = [
    'pending'   => 'warning',
    'confirmed' => 'primary',
    'completed' => 'success',
    'cancelled' => 'danger',
    'no-show'   => 'secondary',
];
?>
<!DOCTYPE html>
<html lang="en">
<head><?php include '../../includes/head.php'; ?></head>
<body>
<?php include '../../includes/sidebar.php'; ?>
<div class="main-content">
    <?php include '../../includes/header.php'; ?>
    <div class="page-content">

        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5>Appointment Calendar</h5>
            <a href="add.php" class="btn btn-primary btn-sm">
                <i class="bi bi-plus"></i> Book Appointment
            </a>
        </div>

        <!-- Month Navigation -->
        <div class="d-flex align-items-center gap-3 mb-3">
            <a href="calendar.php?month=<?php echo $prev_month; ?>&year=<?php echo $prev_year; ?>"
               class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-chevron-left"></i> Prev
            </a>
            <h6 class="mb-0"><?php echo $month_label; ?></h6>
            <a href="calendar.php?month=<?php echo $next_month; ?>&year=<?php echo $next_year; ?>"
               class="btn btn-sm btn-outline-secondary">
                Next <i class="bi bi-chevron-right"></i>
            </a>
            <a href="calendar.php" class="btn btn-sm btn-outline-primary ms-2">Today</a>
            <a href="list.php" class="btn btn-sm btn-outline-secondary ms-auto">
                <i class="bi bi-list-ul"></i> List View
            </a>
        </div>

        <!-- Legend -->
        <div class="d-flex gap-3 mb-3 flex-wrap">
            <span class="badge bg-warning text-dark">Pending</span>
            <span class="badge bg-primary">Confirmed</span>
            <span class="badge bg-success">Completed</span>
            <span class="badge bg-danger">Cancelled</span>
            <span class="badge bg-secondary">No-show</span>
            <span class="badge" style="background:#fff3f3;color:#dc3545;border:1px solid #dc3545;">Blocked</span>
        </div>

        <!-- Calendar Grid -->
        <div class="table-responsive">
            <table class="calendar-table w-100">
                <thead>
                    <tr>
                        <th>Sun</th>
                        <th>Mon</th>
                        <th>Tue</th>
                        <th>Wed</th>
                        <th>Thu</th>
                        <th>Fri</th>
                        <th>Sat</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $day = 1;
                $cell = 0;
                $total_cells = ceil(($first_day_of_week + $days_in_month) / 7) * 7;

                echo '<tr>';
                for ($i = 0; $i < $total_cells; $i++) {
                    if ($i % 7 === 0 && $i > 0) echo '</tr><tr>';

                    if ($i < $first_day_of_week || $day > $days_in_month) {
                        echo '<td class="empty-cell"></td>';
                    } else {
                        $date_str  = sprintf('%04d-%02d-%02d', $year, $month, $day);
                        $is_today  = ($date_str === $today);
                        $is_blocked = isset($blocked_by_date[$date_str]);
                        $day_appts = $appts_by_date[$date_str] ?? [];

                        $cell_class = '';
                        if ($is_today)   $cell_class .= ' today-cell';
                        if ($is_blocked) $cell_class .= ' blocked-cell';

                        echo '<td class="' . $cell_class . '">';
                        echo '<div class="day-number">' . $day;
                        if ($is_today) echo ' <span class="badge bg-primary" style="font-size:0.6rem;">Today</span>';
                        echo '</div>';

                        if ($is_blocked) {
                            echo '<span class="appt-pill" style="background:#ffe0e0;color:#c0392b;" title="' . htmlspecialchars($blocked_by_date[$date_str]) . '">🚫 Closed</span>';
                        }

                        // Show up to 3 appointments, then "+X more"
                        $shown = 0;
                        foreach ($day_appts as $a) {
                            if ($shown >= 3) break;
                            $color = $status_colors[$a['status']] ?? 'secondary';
                            $time  = date('h:i A', strtotime($a['appointment_time']));
                            $name  = htmlspecialchars($a['patient_name']);
                            echo '<span class="appt-pill badge bg-' . $color . '" 
                                        data-bs-toggle="tooltip"
                                        title="' . $time . ' — ' . $name . ' | ' . htmlspecialchars($a['service_name'] ?? 'N/A') . ' | ' . ucfirst($a['status']) . '"
                                        onclick="viewDay(\'' . $date_str . '\')">'
                                        . $time . ' ' . $name .
                                '</span>';
                            $shown++;
                        }

                        $remaining = count($day_appts) - $shown;
                        if ($remaining > 0) {
                            echo '<span class="more-link" onclick="viewDay(\'' . $date_str . '\')">+' . $remaining . ' more</span>';
                        }

                        if (!$is_blocked && empty($day_appts)) {
                            echo '<span class="text-muted" style="font-size:0.7rem;">No appts</span>';
                        }

                        echo '</td>';
                        $day++;
                    }
                }
                echo '</tr>';
                ?>
                </tbody>
            </table>
        </div>

    </div>
</div>

<!-- Day Detail Modal -->
<div class="modal fade" id="dayModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title" id="dayModalTitle">Appointments</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="dayModalBody">
                Loading...
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Enable Bootstrap tooltips
document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function(el) {
    new bootstrap.Tooltip(el);
});

var dayModal = new bootstrap.Modal(document.getElementById('dayModal'));

// All appointments data from PHP (for modal display)
var allAppts = <?php echo json_encode($appts_by_date); ?>;

function viewDay(date) {
    var appts   = allAppts[date] || [];
    var title   = 'Appointments for ' + date;
    var body    = '';

    document.getElementById('dayModalTitle').textContent = title;

    if (appts.length === 0) {
        body = '<p class="text-muted">No appointments on this day.</p>';
    } else {
        body = '<table class="table table-sm"><thead><tr><th>Time</th><th>Patient</th><th>Service</th><th>Type</th><th>Status</th></tr></thead><tbody>';
        appts.forEach(function(a) {
            var time = new Date('1970-01-01T' + a.appointment_time);
            var timeStr = time.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' });
            body += '<tr>';
            body += '<td>' + timeStr + '</td>';
            body += '<td>' + a.patient_name + '</td>';
            body += '<td>' + (a.service_name || 'N/A') + '</td>';
            body += '<td>' + a.type + '</td>';
            body += '<td><span class="badge bg-' + statusColor(a.status) + '">' + a.status + '</span></td>';
            body += '</tr>';
        });
        body += '</tbody></table>';
        body += '<a href="list.php?date=' + date + '" class="btn btn-sm btn-outline-primary">View Full List for This Day</a>';
    }

    document.getElementById('dayModalBody').innerHTML = body;
    dayModal.show();
}

function statusColor(status) {
    var map = { pending: 'warning', confirmed: 'primary', completed: 'success', cancelled: 'danger', 'no-show': 'secondary' };
    return map[status] || 'secondary';
}
</script>
</body>
</html>
