<?php
date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/config/db.php';

$appt_id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("
    SELECT 
        a.appointment_id,
        a.appointment_date,
        a.appointment_time,
        a.status,
        d.name AS doctor_name,
        dept.name AS dept_name,
        COALESCE(pay.amount, 500.00) AS amount,
        COALESCE(pay.payment_status, 'Pay at Clinic') AS payment_status
    FROM appointments a
    JOIN doctors d ON a.doctor_id = d.doctor_id
    LEFT JOIN departments dept ON d.department_id = dept.department_id
    LEFT JOIN payments pay ON a.appointment_id = pay.appointment_id
    WHERE a.appointment_id = ?
");
$stmt->bind_param("i", $appt_id);
$stmt->execute();
$appt = $stmt->get_result()->fetch_assoc();

if (!$appt || $appt['status'] !== 'Booked') {
    $passNumber = str_pad($appt_id, 4, '0', STR_PAD_LEFT);
    $page_title = "Appointment Unavailable - Holy Clinic";
    require_once __DIR__ . '/includes/header.php';
    ?>
    <main class="w-full max-w-lg mx-auto px-6 py-16">
        <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center shadow-sm">
            <div class="w-12 h-12 rounded-full bg-red-50 text-red-600 flex items-center justify-center mx-auto mb-4 font-extrabold text-xl">!</div>
            <h1 class="text-xl font-extrabold text-slate-900 mb-2">Calendar Link Expired</h1>
            <p class="text-sm text-slate-600 mb-6">
                Clinic Pass <strong>#<?= htmlspecialchars($passNumber) ?></strong> has already been cancelled or closed, so it can no longer be added to your calendar.
            </p>
            <a href="/schedule" class="inline-flex items-center justify-center px-6 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm transition">
                Book a New Visit
            </a>
        </div>
    </main>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$passNumber = str_pad($appt['appointment_id'], 4, '0', STR_PAD_LEFT);
$startTs    = strtotime($appt['appointment_date'] . ' ' . $appt['appointment_time']);
$endTs      = $startTs + 3600;
$gcalDates  = gmdate('Ymd\THis\Z', $startTs) . '/' . gmdate('Ymd\THis\Z', $endTs);

$gcalUrl = "https://calendar.google.com/calendar/render?action=TEMPLATE"
         . "&text=" . urlencode("Clinic Consultation - " . $appt['doctor_name'])
         . "&dates=" . $gcalDates
         . "&details=" . urlencode("Clinic Pass #{$passNumber}\nDepartment: " . ($appt['dept_name'] ?? 'General Medicine') . "\nConsultation Fee: PHP " . number_format($appt['amount'], 2) . " ({$appt['payment_status']})");

header("Location: " . $gcalUrl);
exit;