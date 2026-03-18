<?php
require_once '../../includes/config.php';
require_once '../../includes/db.php';
require_once '../../includes/auth.php';

// Support both bill_id (new) and id (old payments table)
$bill_id = intval($_GET['bill_id'] ?? $_GET['id'] ?? 0);
if (!$bill_id) { header('Location: ../billing/list.php'); exit(); }

$bill = $conn->query("
    SELECT b.*,
           CONCAT(p.first_name,' ',p.last_name) as patient_name,
           p.patient_code, p.address, p.phone,
           s.service_name,
           a.appointment_code, a.appointment_date,
           u.full_name as received_by_name
    FROM bills b
    LEFT JOIN patients p ON b.patient_id = p.id
    LEFT JOIN services s ON b.service_id = s.id
    LEFT JOIN appointments a ON b.appointment_id = a.id
    LEFT JOIN users u ON b.created_by = u.id
    WHERE b.id = $bill_id LIMIT 1
")->fetch_assoc();

if (!$bill) { header('Location: ../billing/list.php'); exit(); }

$balance  = $bill['amount_due'] - $bill['amount_paid'];
$or_num   = 'OR-' . str_pad($bill_id, 5, '0', STR_PAD_LEFT);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Receipt — <?php echo e($or_num); ?></title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/print.css">
</head>
<body>
<div class="print-toolbar">
    <button onclick="window.print()" style="padding:8px 16px;background:#2563eb;color:#fff;border:none;border-radius:8px;cursor:pointer;font-family:inherit;">
        🖨️ Print Receipt
    </button>
    <button onclick="downloadPDF('receipt','<?php echo $or_num; ?>')" style="padding:8px 16px;background:#fff;color:#2563eb;border:1.5px solid #2563eb;border-radius:8px;cursor:pointer;font-family:inherit;">
        📄 Download PDF
    </button>
    <a href="../billing/view.php?id=<?php echo $bill_id; ?>" style="padding:8px 16px;background:#fff;color:#64748b;border:1.5px solid #e2e8f0;border-radius:8px;text-decoration:none;">
        ← Back
    </a>
</div>

<div class="print-page" id="receipt" style="max-width:480px;">
    <div class="doc-header">
        <div class="clinic-info">
            <div class="clinic-logo">🦷</div>
            <div>
                <div class="clinic-name">DentalCare Clinic</div>
                <div class="clinic-sub">Official Receipt</div>
            </div>
        </div>
        <div class="doc-meta">
            <div class="doc-title">Receipt</div>
            <div class="doc-code"><?php echo e($or_num); ?></div>
            <div class="doc-date"><?php echo date('M d, Y h:i A', strtotime($bill['created_at'])); ?></div>
        </div>
    </div>

    <div class="doc-section">
        <div class="section-title">Billed To</div>
        <div class="info-grid">
            <div class="info-item">
                <div class="info-label">Patient Name</div>
                <div class="info-value"><?php echo e($bill['patient_name']); ?></div>
            </div>
            <div class="info-item">
                <div class="info-label">Patient Code</div>
                <div class="info-value"><?php echo e($bill['patient_code']); ?></div>
            </div>
            <?php if ($bill['phone']): ?>
            <div class="info-item">
                <div class="info-label">Phone</div>
                <div class="info-value"><?php echo e($bill['phone']); ?></div>
            </div>
            <?php endif; ?>
            <?php if ($bill['appointment_code']): ?>
            <div class="info-item">
                <div class="info-label">Appointment</div>
                <div class="info-value"><?php echo e($bill['appointment_code']); ?></div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="doc-section">
        <div class="section-title">Payment Details</div>
        <table class="doc-table">
            <thead><tr><th>Description</th><th style="text-align:right;">Amount</th></tr></thead>
            <tbody>
                <tr>
                    <td><?php echo e($bill['service_name'] ?? 'Dental Service'); ?></td>
                    <td style="text-align:right;">₱<?php echo number_format($bill['amount_due'],2); ?></td>
                </tr>
            </tbody>
        </table>

        <div style="margin-top:12px;padding:14px;background:#f8fafc;border-radius:8px;">
            <div style="display:flex;justify-content:space-between;padding:5px 0;font-size:0.85rem;">
                <span style="color:#64748b;">Total Due</span>
                <span>₱<?php echo number_format($bill['amount_due'],2); ?></span>
            </div>
            <div style="display:flex;justify-content:space-between;padding:5px 0;font-size:0.85rem;">
                <span style="color:#64748b;">Amount Paid</span>
                <span style="color:#16a34a;font-weight:700;">₱<?php echo number_format($bill['amount_paid'],2); ?></span>
            </div>
            <div style="display:flex;justify-content:space-between;padding:5px 0;font-size:0.85rem;">
                <span style="color:#64748b;">Payment Method</span>
                <span><?php
                    echo match($bill['payment_method']) {
                        'cash'  => '💵 Cash',
                        'gcash' => '📱 GCash',
                        'bank'  => '🏦 Bank Transfer',
                        default => ucfirst($bill['payment_method'])
                    };
                ?></span>
            </div>
            <?php if ($bill['payment_ref']): ?>
            <div style="display:flex;justify-content:space-between;padding:5px 0;font-size:0.85rem;">
                <span style="color:#64748b;">Reference No.</span>
                <span style="font-weight:600;"><?php echo e($bill['payment_ref']); ?></span>
            </div>
            <?php endif; ?>
            <?php if ($balance > 0): ?>
            <div style="display:flex;justify-content:space-between;padding:8px 0;border-top:1px solid #e2e8f0;margin-top:4px;font-weight:700;color:#dc2626;">
                <span>Remaining Balance</span>
                <span>₱<?php echo number_format($balance,2); ?></span>
            </div>
            <?php else: ?>
            <div style="display:flex;justify-content:space-between;padding:8px 0;border-top:1px solid #e2e8f0;margin-top:4px;font-weight:700;color:#16a34a;font-size:1rem;">
                <span>✅ PAID IN FULL</span><span>₱<?php echo number_format($bill['amount_paid'],2); ?></span>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="sig-row">
        <div class="sig-item">
            <div class="sig-line"></div>
            <div class="sig-label">Patient Signature</div>
        </div>
        <div class="sig-item">
            <div class="sig-line"></div>
            <div class="sig-label">Received by: <?php echo e($bill['received_by_name'] ?? ''); ?></div>
        </div>
    </div>

    <div class="doc-footer">
        Thank you for your payment! — DentalCare Clinic<br>
        <?php echo e($or_num); ?> — Printed: <?php echo date('M d, Y h:i A'); ?>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script>
function downloadPDF(elementId, filename) {
    html2pdf().set({
        margin: 8, filename: filename + '.pdf',
        image: { type: 'jpeg', quality: 0.98 },
        html2canvas: { scale: 2 },
        jsPDF: { unit: 'mm', format: 'a5', orientation: 'portrait' }
    }).from(document.getElementById(elementId)).save();
}
</script>
</body>
</html>
