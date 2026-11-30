<?php
date_default_timezone_set('Asia/Manila');
session_start();
require_once 'config/db.php';
require_once 'includes/appointments.php';
require_once 'includes/reminders.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

$message = '';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_paid_checkin'])) {
    $appt_id = (int)$_POST['appointment_id'];
    if (function_exists('markAppointmentPaidAndCheckedIn') && markAppointmentPaidAndCheckedIn($conn, $appt_id, 500.00)) {
        $message = "Pass #" . str_pad($appt_id, 4, '0', STR_PAD_LEFT) . " marked as Paid & Checked In.";
    } else {
        $stmt = $conn->prepare("UPDATE appointments SET status = 'Completed' WHERE appointment_id = ?");
        $stmt->bind_param("i", $appt_id);
        if ($stmt->execute()) {
            $pay_stmt = $conn->prepare("UPDATE payments SET payment_status = 'Paid' WHERE appointment_id = ?");
            $pay_stmt->bind_param("i", $appt_id);
            $pay_stmt->execute();
            $message = "Pass #" . str_pad($appt_id, 4, '0', STR_PAD_LEFT) . " marked as Paid & Checked In.";
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_reminder_email'])) {
    $appt_id = (int)$_POST['appointment_id'];
    if (function_exists('sendAppointmentReminderById')) {
        if (sendAppointmentReminderById($conn, $appt_id)) {
            $message = "Reminder email sent for Pass #" . str_pad($appt_id, 4, '0', STR_PAD_LEFT) . ".";
        } else {
            $error_msg = "Could not send reminder email for Pass #" . str_pad($appt_id, 4, '0', STR_PAD_LEFT) . ".";
        }
    } else {
        $error_msg = "Reminder module (includes/reminders.php) is not loaded yet.";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $appt_id = (int)$_POST['appointment_id'];
    $new_status = $_POST['status'];

    if (in_array($new_status, ['Booked', 'Completed', 'Cancelled'])) {
        $stmt = $conn->prepare("UPDATE appointments SET status = ? WHERE appointment_id = ? AND status = 'Booked'");
        $stmt->bind_param("si", $new_status, $appt_id);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            if ($new_status === 'Completed') {
                $pay_stmt = $conn->prepare("UPDATE payments SET payment_status = 'Paid' WHERE appointment_id = ?");
                $pay_stmt->bind_param("i", $appt_id);
                $pay_stmt->execute();
            }
            $message = "Appointment #" . str_pad($appt_id, 4, '0', STR_PAD_LEFT) . " updated to " . $new_status . ".";
        }
    }
}

$filter_status = $_GET['status'] ?? 'all';
$filter_date = $_GET['date'] ?? '';

$query = "
    SELECT 
        a.appointment_id,
        a.doctor_id,
        a.appointment_date,
        a.appointment_time,
        a.status,
        p.name AS patient_name,
        p.email AS patient_email,
        p.phone AS patient_phone,
        d.name AS doctor_name,
        dept.name AS dept_name,
        COALESCE(pay.amount, 500.00) AS amount,
        COALESCE(pay.payment_status, 'Pay at Clinic') AS payment_status
    FROM appointments a
    JOIN patients p ON a.patient_id = p.patient_id
    JOIN doctors d ON a.doctor_id = d.doctor_id
    LEFT JOIN departments dept ON d.department_id = dept.department_id
    LEFT JOIN payments pay ON a.appointment_id = pay.appointment_id
    WHERE 1=1
";

$params = [];
$types = '';

if ($filter_status !== 'all') {
    $query .= " AND a.status = ?";
    $params[] = $filter_status;
    $types .= 's';
}

if ($filter_date !== '') {
    $query .= " AND a.appointment_date = ?";
    $params[] = $filter_date;
    $types .= 's';
}

$query .= " ORDER BY a.appointment_date DESC, a.appointment_time ASC";

$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$appointments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=holy_clinic_appointments_' . date('Ymd_His') . '.csv');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Pass #', 'Patient Name', 'Email', 'Phone', 'Doctor', 'Department', 'Date', 'Time', 'Fee (PHP)', 'Payment Status', 'Appointment Status']);
    foreach ($appointments as $row) {
        fputcsv($output, [
            '#' . str_pad($row['appointment_id'], 4, '0', STR_PAD_LEFT),
            $row['patient_name'],
            $row['patient_email'],
            $row['patient_phone'],
            $row['doctor_name'],
            $row['dept_name'] ?? 'General Medicine',
            $row['appointment_date'],
            $row['appointment_time'],
            number_format((float)$row['amount'], 2, '.', ''),
            $row['payment_status'],
            $row['status']
        ]);
    }
    fclose($output);
    exit;
}

$today_manila = date('Y-m-d');
$queueMap = [];
$qRes = $conn->query("
    SELECT appointment_id, doctor_id, appointment_time
    FROM appointments
    WHERE appointment_date = '$today_manila' AND status != 'Cancelled'
    ORDER BY doctor_id ASC, STR_TO_DATE(appointment_time, '%h:%i %p') ASC, appointment_id ASC
");
if ($qRes) {
    $docCounters = [];
    while ($qRow = $qRes->fetch_assoc()) {
        $dId = (int)$qRow['doctor_id'];
        $docCounters[$dId] = ($docCounters[$dId] ?? 0) + 1;
        $queueMap[(int)$qRow['appointment_id']] = 'DR' . $dId . '-' . str_pad($docCounters[$dId], 2, '0', STR_PAD_LEFT);
    }
}

$stats_res = $conn->query("
    SELECT 
        COUNT(*) AS total,
        SUM(status = 'Booked') AS booked,
        SUM(status = 'Completed') AS completed,
        SUM(status = 'Cancelled') AS cancelled
    FROM appointments
");
$stats = $stats_res->fetch_assoc();

$weekStart = date('Y-m-d', strtotime('monday this week'));
$weekEnd   = date('Y-m-d', strtotime('friday this week'));

$weeklyStmt = $conn->prepare("
    SELECT COUNT(*) AS weekly_count
    FROM appointments
    WHERE appointment_date BETWEEN ? AND ?
      AND status != 'Cancelled'
");
$weeklyStmt->bind_param("ss", $weekStart, $weekEnd);
$weeklyStmt->execute();
$weeklyBookings = (int)($weeklyStmt->get_result()->fetch_assoc()['weekly_count'] ?? 0);

$revRes = $conn->query("
    SELECT
        COALESCE(SUM(CASE WHEN COALESCE(pay.payment_status, 'Pay at Clinic') = 'Paid' THEN COALESCE(pay.amount, 500.00) ELSE 0 END), 0) AS collected_revenue,
        COALESCE(SUM(CASE WHEN a.status = 'Booked' AND COALESCE(pay.payment_status, 'Pay at Clinic') != 'Paid' THEN COALESCE(pay.amount, 500.00) ELSE 0 END), 0) AS pending_revenue
    FROM appointments a
    LEFT JOIN payments pay ON a.appointment_id = pay.appointment_id
");
$revData = $revRes ? $revRes->fetch_assoc() : ['collected_revenue' => 0, 'pending_revenue' => 0];

$deptChartLabels = [];
$deptBookingCounts = [];
$deptRevenueTotals = [];

$deptRes = $conn->query("
    SELECT
        COALESCE(dept.name, 'General Medicine') AS dept_name,
        COUNT(a.appointment_id) AS total_bookings,
        COALESCE(SUM(CASE WHEN COALESCE(pay.payment_status, 'Pay at Clinic') = 'Paid' THEN COALESCE(pay.amount, 500.00) ELSE 0 END), 0) AS dept_revenue
    FROM departments dept
    LEFT JOIN doctors d ON dept.department_id = d.department_id
    LEFT JOIN appointments a ON d.doctor_id = a.doctor_id AND a.status != 'Cancelled'
    LEFT JOIN payments pay ON a.appointment_id = pay.appointment_id
    GROUP BY dept.department_id, dept.name
    ORDER BY total_bookings DESC, dept.name ASC
");
if ($deptRes) {
    while ($dRow = $deptRes->fetch_assoc()) {
        $deptChartLabels[] = $dRow['dept_name'];
        $deptBookingCounts[] = (int)$dRow['total_bookings'];
        $deptRevenueTotals[] = (float)$dRow['dept_revenue'];
    }
}

$dateParam = $filter_date !== '' ? '&date=' . urlencode($filter_date) : '';
$exportUrl = 'dashboard.php?export=csv&status=' . urlencode($filter_status) . $dateParam;

$page_title = "Staff Dashboard - Clinic Appointment System";
require_once 'includes/header.php';
?>

<main class="container">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.5rem;">
        <div>
            <h1 style="font-size: 1.65rem; color: #064e3b;">Clinic Operations &amp; Analytics Dashboard</h1>
            <p style="color: #64748b; font-size: 0.92rem;">
                Welcome back, <strong><?= htmlspecialchars($_SESSION['admin_username']) ?></strong> &bull;
                <span style="color: #059669; font-weight: 600;"><?= date('l, F j, Y (h:i A)') ?> PHT</span>
            </p>
        </div>
        <div style="display: flex; gap: 0.65rem; align-items: center; flex-wrap: wrap;">
            <a href="<?= htmlspecialchars($exportUrl) ?>" class="btn" style="text-decoration: none; background-color: #047857; display: inline-flex; align-items: center; gap: 0.4rem;">
                &#11015; Export CSV
            </a>
            <a href="logout.php" class="btn-outline" style="text-decoration: none; border-color: #ef4444; color: #dc2626;">
                Log Out
            </a>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert success"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div class="alert error"><?= htmlspecialchars($error_msg) ?></div>
    <?php endif; ?>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 1.25rem;">
        <div class="card" style="margin: 0; border-top: 4px solid #059669; padding: 1.15rem; background: linear-gradient(135deg, #ffffff 0%, #ecfdf5 100%);">
            <span style="font-size: 0.76rem; font-weight: 700; color: #065f46; text-transform: uppercase; letter-spacing: 0.5px;">Collected Revenue</span>
            <div style="font-size: 1.8rem; font-weight: 800; color: #064e3b; margin-top: 0.25rem;">₱<?= number_format((float)$revData['collected_revenue'], 2) ?></div>
            <div style="font-size: 0.78rem; color: #047857; margin-top: 0.2rem;">From paid &amp; completed visits</div>
        </div>

        <div class="card" style="margin: 0; border-top: 4px solid #0284c7; padding: 1.15rem; background: linear-gradient(135deg, #ffffff 0%, #f0f9ff 100%);">
            <span style="font-size: 0.76rem; font-weight: 700; color: #0369a1; text-transform: uppercase; letter-spacing: 0.5px;">This Week's Bookings</span>
            <div style="font-size: 1.8rem; font-weight: 800; color: #0c4a6e; margin-top: 0.25rem;"><?= $weeklyBookings ?></div>
            <div style="font-size: 0.78rem; color: #0284c7; margin-top: 0.2rem;"><?= date('M d', strtotime($weekStart)) ?> – <?= date('M d, Y', strtotime($weekEnd)) ?></div>
        </div>

        <div class="card" style="margin: 0; border-top: 4px solid #d97706; padding: 1.15rem; background: linear-gradient(135deg, #ffffff 0%, #fffbeb 100%);">
            <span style="font-size: 0.76rem; font-weight: 700; color: #b45309; text-transform: uppercase; letter-spacing: 0.5px;">Pending Clinic Collections</span>
            <div style="font-size: 1.8rem; font-weight: 800; color: #78350f; margin-top: 0.25rem;">₱<?= number_format((float)$revData['pending_revenue'], 2) ?></div>
            <div style="font-size: 0.78rem; color: #b45309; margin-top: 0.2rem;">Pay at Clinic receivables</div>
        </div>

        <div class="card" style="margin: 0; border-top: 4px solid #7c3aed; padding: 1.15rem; background: linear-gradient(135deg, #ffffff 0%, #f5f3ff 100%);">
            <span style="font-size: 0.76rem; font-weight: 700; color: #6d28d9; text-transform: uppercase; letter-spacing: 0.5px;">Today's Active Queue</span>
            <div style="font-size: 1.8rem; font-weight: 800; color: #4c1d95; margin-top: 0.25rem;"><?= count($queueMap) ?></div>
            <div style="font-size: 0.78rem; color: #6d28d9; margin-top: 0.2rem;">Patients scheduled today</div>
        </div>
    </div>

    <div class="panel" style="margin-bottom: 1.5rem; padding: 1.25rem 1.4rem;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem; margin-bottom: 0.85rem;">
            <div>
                <h2 style="font-size: 1.15rem; color: #0f172a; margin: 0;">Department Performance &amp; Revenue Overview</h2>
                <p style="font-size: 0.82rem; color: #64748b; margin: 0.15rem 0 0 0;">Active consultation volume and collected revenue per clinical department</p>
            </div>
            <span class="badge" style="background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0;">Live Database Metrics</span>
        </div>
        <div style="position: relative; height: 270px; width: 100%;">
            <canvas id="deptPerformanceChart"></canvas>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
        <a href="dashboard.php?status=all<?= $dateParam ?>#appointmentsTable"
           class="card"
           style="margin: 0; border-left: 4px solid #064e3b; padding: 1.15rem; text-decoration: none; display: block; transition: transform 0.15s, box-shadow 0.15s; <?= $filter_status === 'all' ? 'background: #f0fdf4; box-shadow: 0 4px 12px rgba(6, 78, 59, 0.12);' : '' ?>">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span style="font-size: 0.78rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Total Consultations</span>
                <span style="font-size: 0.72rem; font-weight: 700; color: #064e3b;">View &rarr;</span>
            </div>
            <div style="font-size: 1.75rem; font-weight: 800; color: #064e3b; margin-top: 0.25rem;"><?= (int)$stats['total'] ?></div>
        </a>

        <a href="dashboard.php?status=Booked<?= $dateParam ?>#appointmentsTable"
           class="card"
           style="margin: 0; border-left: 4px solid #10b981; padding: 1.15rem; text-decoration: none; display: block; transition: transform 0.15s, box-shadow 0.15s; <?= $filter_status === 'Booked' ? 'background: #ecfdf5; box-shadow: 0 4px 12px rgba(16, 185, 129, 0.15);' : '' ?>">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span style="font-size: 0.78rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Active Bookings</span>
                <span style="font-size: 0.72rem; font-weight: 700; color: #059669;">View &rarr;</span>
            </div>
            <div style="font-size: 1.75rem; font-weight: 800; color: #059669; margin-top: 0.25rem;"><?= (int)$stats['booked'] ?></div>
        </a>

        <a href="dashboard.php?status=Completed<?= $dateParam ?>#appointmentsTable"
           class="card"
           style="margin: 0; border-left: 4px solid #047857; padding: 1.15rem; text-decoration: none; display: block; transition: transform 0.15s, box-shadow 0.15s; <?= $filter_status === 'Completed' ? 'background: #ecfdf5; box-shadow: 0 4px 12px rgba(4, 120, 87, 0.15);' : '' ?>">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span style="font-size: 0.78rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Completed</span>
                <span style="font-size: 0.72rem; font-weight: 700; color: #047857;">View &rarr;</span>
            </div>
            <div style="font-size: 1.75rem; font-weight: 800; color: #047857; margin-top: 0.25rem;"><?= (int)$stats['completed'] ?></div>
        </a>

        <a href="dashboard.php?status=Cancelled<?= $dateParam ?>#appointmentsTable"
           class="card"
           style="margin: 0; border-left: 4px solid #ef4444; padding: 1.15rem; text-decoration: none; display: block; transition: transform 0.15s, box-shadow 0.15s; <?= $filter_status === 'Cancelled' ? 'background: #fef2f2; box-shadow: 0 4px 12px rgba(239, 68, 68, 0.15);' : '' ?>">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span style="font-size: 0.78rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Cancelled</span>
                <span style="font-size: 0.72rem; font-weight: 700; color: #dc2626;">View &rarr;</span>
            </div>
            <div style="font-size: 1.75rem; font-weight: 800; color: #dc2626; margin-top: 0.25rem;"><?= (int)$stats['cancelled'] ?></div>
        </a>
    </div>

    <div class="panel" id="appointmentsTable">
        <div class="panel-header" style="flex-wrap: wrap;">
            <h2>
                Patient Appointments
                <?php if ($filter_status !== 'all'): ?>
                    <span style="font-size: 0.85rem; font-weight: 600; color: #059669; margin-left: 0.4rem;">
                        (<?= htmlspecialchars($filter_status === 'Booked' ? 'Active Bookings' : $filter_status) ?>)
                    </span>
                <?php endif; ?>
            </h2>
            <form method="GET" action="dashboard.php" style="display: flex; gap: 0.6rem; flex-wrap: wrap; align-items: center;">
                <input type="date" name="date" value="<?= htmlspecialchars($filter_date) ?>" style="padding: 0.45rem 0.75rem;">
                <select name="status" style="padding: 0.45rem 0.75rem;">
                    <option value="all" <?= $filter_status === 'all' ? 'selected' : '' ?>>All Statuses</option>
                    <option value="Booked" <?= $filter_status === 'Booked' ? 'selected' : '' ?>>Booked</option>
                    <option value="Completed" <?= $filter_status === 'Completed' ? 'selected' : '' ?>>Completed</option>
                    <option value="Cancelled" <?= $filter_status === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                </select>
                <button type="submit" class="btn" style="padding: 0.48rem 1rem;">Filter</button>
                <?php if ($filter_status !== 'all' || $filter_date !== ''): ?>
                    <a href="dashboard.php" class="btn-outline" style="padding: 0.45rem 0.85rem; text-decoration: none; font-size: 0.85rem;">Reset</a>
                <?php endif; ?>
            </form>
        </div>

        <div style="overflow-x: auto;">
            <table>
                <thead>
                    <tr>
                        <th>Pass / Queue</th>
                        <th>Patient Details</th>
                        <th>Specialist</th>
                        <th>Date &amp; Time</th>
                        <th>Fee &amp; Payment</th>
                        <th>Status</th>
                        <th>Front-Desk Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($appointments)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 2rem; color: #64748b;">
                                No appointments found for the selected filter.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($appointments as $row): ?>
                            <?php $aid = (int)$row['appointment_id']; ?>
                            <tr>
                                <td>
                                    <strong>#<?= str_pad($aid, 4, '0', STR_PAD_LEFT) ?></strong>
                                    <?php if (isset($queueMap[$aid])): ?>
                                        <div style="margin-top: 4px;">
                                            <span style="display: inline-block; background: #064e3b; color: #ecfdf5; font-size: 0.72rem; font-weight: 800; padding: 2px 7px; border-radius: 6px; letter-spacing: 0.5px;">
                                                <?= htmlspecialchars($queueMap[$aid]) ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?= htmlspecialchars($row['patient_name']) ?></strong><br>
                                    <small style="color: #64748b;"><?= htmlspecialchars($row['patient_email']) ?> &bull; <?= htmlspecialchars($row['patient_phone']) ?></small>
                                </td>
                                <td>
                                    <strong><?= htmlspecialchars($row['doctor_name']) ?></strong><br>
                                    <span class="badge"><?= htmlspecialchars($row['dept_name'] ?? 'General Medicine') ?></span>
                                </td>
                                <td>
                                    <strong><?= date('M d, Y', strtotime($row['appointment_date'])) ?></strong><br>
                                    <span style="color: #059669; font-weight: 600;"><?= htmlspecialchars($row['appointment_time']) ?></span>
                                </td>
                                <td>
                                    <strong>₱<?= number_format($row['amount'], 2) ?></strong><br>
                                    <?php if ($row['payment_status'] === 'Paid'): ?>
                                        <span style="font-size: 0.73rem; font-weight: 700; color: #047857; background: #d1fae5; padding: 2px 6px; border-radius: 999px;">Paid</span>
                                    <?php else: ?>
                                        <span style="font-size: 0.73rem; font-weight: 600; color: #b45309; background: #fef3c7; padding: 2px 6px; border-radius: 999px;">Pay at Clinic</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                        $badge_class = 'status-booked';
                                        if ($row['status'] === 'Completed') $badge_class = 'status-completed';
                                        if ($row['status'] === 'Cancelled') $badge_class = 'status-cancelled';
                                    ?>
                                    <span class="<?= $badge_class ?>"><?= htmlspecialchars($row['status']) ?></span>
                                </td>
                                <td>
                                    <?php if ($row['status'] === 'Booked'): ?>
                                        <div style="display: flex; flex-direction: column; gap: 0.4rem;">
                                            <div style="display: flex; gap: 0.35rem; flex-wrap: wrap;">
                                                <form method="POST" action="dashboard.php" style="margin: 0;">
                                                    <input type="hidden" name="appointment_id" value="<?= $aid ?>">
                                                    <button type="submit" name="mark_paid_checkin" class="btn" style="padding: 0.35rem 0.65rem; font-size: 0.76rem; background-color: #059669;">
                                                        &#10003; Paid &amp; Check In
                                                    </button>
                                                </form>
                                                <form method="POST" action="dashboard.php" style="margin: 0;">
                                                    <input type="hidden" name="appointment_id" value="<?= $aid ?>">
                                                    <button type="submit" name="send_reminder_email" class="btn-outline" style="padding: 0.32rem 0.6rem; font-size: 0.76rem; border-color: #0284c7; color: #0369a1;">
                                                        &#9993; Remind
                                                    </button>
                                                </form>
                                            </div>
                                            <form method="POST" action="dashboard.php" style="display: flex; gap: 0.35rem; align-items: center; margin: 0;">
                                                <input type="hidden" name="appointment_id" value="<?= $aid ?>">
                                                <select name="status" style="width: auto; margin: 0; padding: 0.28rem 0.45rem; font-size: 0.78rem;">
                                                    <option value="Booked" selected>Booked</option>
                                                    <option value="Completed">Completed</option>
                                                    <option value="Cancelled">Cancelled</option>
                                                </select>
                                                <button type="submit" name="update_status" class="btn-outline" style="padding: 0.28rem 0.6rem; font-size: 0.76rem;">Save</button>
                                            </form>
                                        </div>
                                    <?php elseif ($row['status'] === 'Completed'): ?>
                                        <span style="font-size: 0.8rem; font-weight: 600; color: #047857;">&#10003; Paid &amp; Done</span>
                                    <?php else: ?>
                                        <span style="font-size: 0.8rem; color: #94a3b8; font-style: italic;">Cancelled</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const ctx = document.getElementById('deptPerformanceChart');
    if (!ctx) return;

    const labels = <?= json_encode($deptChartLabels) ?>;
    const bookingCounts = <?= json_encode($deptBookingCounts) ?>;
    const revenueTotals = <?= json_encode($deptRevenueTotals) ?>;

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Total Consultations',
                    data: bookingCounts,
                    backgroundColor: 'rgba(5, 150, 105, 0.85)',
                    borderColor: '#047857',
                    borderWidth: 1,
                    borderRadius: 6,
                    yAxisID: 'y'
                },
                {
                    label: 'Collected Revenue (₱)',
                    data: revenueTotals,
                    backgroundColor: 'rgba(2, 132, 199, 0.75)',
                    borderColor: '#0369a1',
                    borderWidth: 1,
                    borderRadius: 6,
                    yAxisID: 'y1'
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                mode: 'index',
                intersect: false
            },
            plugins: {
                legend: {
                    position: 'top',
                    labels: {
                        usePointStyle: true,
                        font: { size: 12, weight: '600' }
                    }
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            if (context.datasetIndex === 1) {
                                return ' Collected Revenue: ₱' + Number(context.parsed.y).toLocaleString('en-PH', { minimumFractionDigits: 2 });
                            }
                            return ' Consultations: ' + context.parsed.y;
                        }
                    }
                }
            },
            scales: {
                y: {
                    type: 'linear',
                    position: 'left',
                    beginAtZero: true,
                    ticks: { precision: 0 },
                    title: {
                        display: true,
                        text: 'Consultations',
                        color: '#065f46',
                        font: { weight: '700' }
                    }
                },
                y1: {
                    type: 'linear',
                    position: 'right',
                    beginAtZero: true,
                    grid: { drawOnChartArea: false },
                    ticks: {
                        callback: function(value) {
                            return '₱' + Number(value).toLocaleString('en-PH');
                        }
                    },
                    title: {
                        display: true,
                        text: 'Revenue (PHP)',
                        color: '#0369a1',
                        font: { weight: '700' }
                    }
                }
            }
        }
    });
});
</script>

<?php require_once 'includes/footer.php'; ?>