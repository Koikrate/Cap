<?php
require_once '../../includes/config.php';
require_once '../../includes/db.php';
require_once '../../includes/auth.php';
require_admin(); // Admin only

// ============================================================
// Analytics Data Queries
// ============================================================

// Patients per month (last 6 months)
$patients_per_month = $conn->query("
    SELECT DATE_FORMAT(created_at, '%b %Y') as month,
           DATE_FORMAT(created_at, '%Y-%m') as sort_key,
           COUNT(*) as total
    FROM patients
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY sort_key, month
    ORDER BY sort_key ASC
")->fetch_all(MYSQLI_ASSOC);

// Appointments per month (last 6 months)
$appts_per_month = $conn->query("
    SELECT DATE_FORMAT(appointment_date, '%b %Y') as month,
           DATE_FORMAT(appointment_date, '%Y-%m') as sort_key,
           COUNT(*) as total
    FROM appointments
    WHERE appointment_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY sort_key, month
    ORDER BY sort_key ASC
")->fetch_all(MYSQLI_ASSOC);

// Most used services
$top_services = $conn->query("
    SELECT s.service_name, COUNT(a.id) as total
    FROM appointments a
    JOIN services s ON a.service_id = s.id
    WHERE a.status = 'completed'
    GROUP BY s.id, s.service_name
    ORDER BY total DESC
    LIMIT 6
")->fetch_all(MYSQLI_ASSOC);

// Appointment status breakdown (this month)
$status_breakdown = $conn->query("
    SELECT status, COUNT(*) as total
    FROM appointments
    WHERE appointment_date >= DATE_FORMAT(NOW(),'%Y-%m-01')
    GROUP BY status
")->fetch_all(MYSQLI_ASSOC);

// Peak booking days (by day of week)
$peak_days = $conn->query("
    SELECT DAYNAME(appointment_date) as day_name,
           DAYOFWEEK(appointment_date) as day_num,
           COUNT(*) as total
    FROM appointments
    GROUP BY day_num, day_name
    ORDER BY day_num ASC
")->fetch_all(MYSQLI_ASSOC);

// New vs Returning patients this month
$new_patients = $conn->query("
    SELECT COUNT(*) as c FROM patients
    WHERE created_at >= DATE_FORMAT(NOW(),'%Y-%m-01')
")->fetch_assoc()['c'];

$returning = $conn->query("
    SELECT COUNT(DISTINCT patient_id) as c
    FROM appointments
    WHERE appointment_date >= DATE_FORMAT(NOW(),'%Y-%m-01')
    AND patient_id NOT IN (
        SELECT id FROM patients WHERE created_at >= DATE_FORMAT(NOW(),'%Y-%m-01')
    )
")->fetch_assoc()['c'];

// Revenue this month
$revenue = $conn->query("
    SELECT COALESCE(SUM(amount_paid), 0) as total
    FROM bills
    WHERE DATE(created_at) >= DATE_FORMAT(NOW(),'%Y-%m-01')
")->fetch_assoc()['total'];

// Encode data for charts
$pm_labels  = json_encode(array_column($patients_per_month, 'month'));
$pm_data    = json_encode(array_column($patients_per_month, 'total'));
$am_labels  = json_encode(array_column($appts_per_month, 'month'));
$am_data    = json_encode(array_column($appts_per_month, 'total'));
$svc_labels = json_encode(array_column($top_services, 'service_name'));
$svc_data   = json_encode(array_column($top_services, 'total'));
$day_labels = json_encode(array_column($peak_days, 'day_name'));
$day_data   = json_encode(array_column($peak_days, 'total'));

$status_map = [];
foreach ($status_breakdown as $row) { $status_map[$row['status']] = $row['total']; }
$status_labels = json_encode(array_keys($status_map));
$status_data   = json_encode(array_values($status_map));
?>
<!DOCTYPE html>
<html lang="en">
<head><?php include '../../includes/head.php'; ?></head>
<body>
<?php include '../../includes/sidebar.php'; ?>
<div class="main-content">
    <?php include '../../includes/header.php'; ?>
    <div class="page-content">

        <h5 class="mb-4">Business Analytics Dashboard</h5>

        <?php
            $total_this_month = array_sum(array_column($status_breakdown, 'total'));
            $completed_count  = $status_map['completed'] ?? 0;
            $rate = $total_this_month > 0 ? round(($completed_count / $total_this_month) * 100, 1) : 0;
        ?>
        <!-- KPI Cards -->
        <div class="row g-3 mb-4">
            <div class="col-md-3 col-sm-6">
                <div class="stat-card">
                    <div class="stat-icon blue"><i class="bi bi-person-plus-fill"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">New Patients</div>
                        <div class="stat-value"><?php echo $new_patients; ?></div>
                        <div class="stat-sub">This month</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="stat-card">
                    <div class="stat-icon cyan"><i class="bi bi-arrow-repeat"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">Returning Patients</div>
                        <div class="stat-value"><?php echo $returning; ?></div>
                        <div class="stat-sub">This month</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="stat-card">
                    <div class="stat-icon green"><i class="bi bi-cash-coin"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">Revenue</div>
                        <div class="stat-value" style="font-size:1.35rem;">₱<?php echo number_format($revenue, 0); ?></div>
                        <div class="stat-sub">This month</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="stat-card">
                    <div class="stat-icon yellow"><i class="bi bi-graph-up-arrow"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">Completion Rate</div>
                        <div class="stat-value"><?php echo $rate; ?>%</div>
                        <div class="stat-sub"><?php echo $completed_count; ?> of <?php echo $total_this_month; ?> appointments</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Row 1 -->
        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">New Patients per Month</div>
                    <div class="card-body">
                        <canvas id="patientsChart" height="120"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">Appointments per Month</div>
                    <div class="card-body">
                        <canvas id="apptsChart" height="120"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Row 2 -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header">Appointment Status (This Month)</div>
                    <div class="card-body">
                        <canvas id="statusChart" height="160"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header">Top Services</div>
                    <div class="card-body">
                        <canvas id="servicesChart" height="160"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header">Peak Booking Days</div>
                    <div class="card-body">
                        <canvas id="daysChart" height="160"></canvas>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
// Helper: show "no data" message if dataset is empty
function noDataPlugin(message) {
    return {
        id: 'noData',
        afterDraw(chart) {
            if (chart.data.datasets[0].data.length === 0 ||
                chart.data.datasets[0].data.every(v => v == 0)) {
                var ctx = chart.ctx;
                var w = chart.width, h = chart.height;
                chart.clear();
                ctx.save();
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillStyle = '#94a3b8';
                ctx.font = '14px DM Sans, sans-serif';
                ctx.fillText(message || 'No data yet', w / 2, h / 2);
                ctx.restore();
            }
        }
    };
}

var chartDefaults = {
    responsive: true,
    maintainAspectRatio: true,
    plugins: { legend: { display: false } }
};

// 1. Patients per month - Line
new Chart(document.getElementById('patientsChart'), {
    type: 'line',
    plugins: [noDataPlugin('No patients registered yet')],
    data: {
        labels: <?php echo $pm_labels ?: '[]'; ?>,
        datasets: [{
            label: 'New Patients',
            data: <?php echo $pm_data ?: '[]'; ?>,
            borderColor: '#2563eb',
            backgroundColor: 'rgba(37,99,235,0.08)',
            tension: 0.4, fill: true, pointRadius: 5,
            pointBackgroundColor: '#2563eb'
        }]
    },
    options: { ...chartDefaults }
});

// 2. Appointments per month - Bar
new Chart(document.getElementById('apptsChart'), {
    type: 'bar',
    plugins: [noDataPlugin('No appointments yet')],
    data: {
        labels: <?php echo $am_labels ?: '[]'; ?>,
        datasets: [{
            label: 'Appointments',
            data: <?php echo $am_data ?: '[]'; ?>,
            backgroundColor: 'rgba(14,165,233,0.7)',
            borderRadius: 6
        }]
    },
    options: { ...chartDefaults }
});

// 3. Status Breakdown - Doughnut
var statusLabels = <?php echo $status_labels ?: '[]'; ?>;
var statusData   = <?php echo $status_data   ?: '[]'; ?>;
new Chart(document.getElementById('statusChart'), {
    type: 'doughnut',
    plugins: [noDataPlugin('No appointments this month')],
    data: {
        labels: statusLabels,
        datasets: [{
            data: statusData,
            backgroundColor: ['#f59e0b','#2563eb','#16a34a','#dc2626','#64748b'],
            borderWidth: 2, borderColor: '#fff'
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: { display: true, position: 'bottom', labels: { font: { size: 11 } } }
        }
    }
});

// 4. Top Services - Horizontal Bar
new Chart(document.getElementById('servicesChart'), {
    type: 'bar',
    plugins: [noDataPlugin('No completed appointments yet')],
    data: {
        labels: <?php echo $svc_labels ?: '[]'; ?>,
        datasets: [{
            label: 'Completed',
            data: <?php echo $svc_data ?: '[]'; ?>,
            backgroundColor: 'rgba(22,163,74,0.7)',
            borderRadius: 5
        }]
    },
    options: { ...chartDefaults, indexAxis: 'y' }
});

// 5. Peak Booking Days - Bar
new Chart(document.getElementById('daysChart'), {
    type: 'bar',
    plugins: [noDataPlugin('No bookings yet')],
    data: {
        labels: <?php echo $day_labels ?: '[]'; ?>,
        datasets: [{
            label: 'Bookings',
            data: <?php echo $day_data ?: '[]'; ?>,
            backgroundColor: 'rgba(111,63,193,0.7)',
            borderRadius: 5
        }]
    },
    options: { ...chartDefaults }
});
</script>
</body>
</html>
