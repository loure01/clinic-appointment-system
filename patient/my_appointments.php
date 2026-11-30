<?php
date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/patients.php';
require_once __DIR__ . '/../includes/appointments.php';

if (file_exists(__DIR__ . '/../includes/medical_records.php')) {
    require_once __DIR__ . '/../includes/medical_records.php';
}

$email = trim($_GET['email'] ?? $_POST['email'] ?? '');

if ($email === '') {
    header("Location: /schedule");
    exit;
}

$patient = getPatientByEmail($conn, $email);
$message = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_appointment_id'])) {
    $appt_id = (int)$_POST['cancel_appointment_id'];

    if ($patient && cancelAppointment($conn, $appt_id, $patient['patient_id'])) {
        $message = "Your appointment has been successfully cancelled.";
    } else {
        $error = "Unable to cancel this appointment. It may have already been cancelled or is within 2 hours of the scheduled time.";
    }
}

$appointments = $patient ? getAppointmentsByPatient($conn, $patient['patient_id']) : [];

$medicalRecords = [];
if ($patient) {
    if (function_exists('getMedicalRecordsByPatient')) {
        $medicalRecords = getMedicalRecordsByPatient($conn, $patient['patient_id']);
    } else {
        $recStmt = $conn->prepare("
            SELECT 
                mr.record_id,
                mr.appointment_id,
                mr.diagnosis,
                mr.prescription,
                mr.notes,
                mr.created_at,
                d.name AS doctor_name,
                COALESCE(dept.name, 'General Medicine') AS dept_name,
                a.appointment_date
            FROM medical_records mr
            INNER JOIN appointments a ON mr.appointment_id = a.appointment_id
            INNER JOIN doctors d ON a.doctor_id = d.doctor_id
            LEFT JOIN departments dept ON d.department_id = dept.department_id
            WHERE a.patient_id = ?
            ORDER BY a.appointment_date DESC, mr.record_id DESC
        ");
        if ($recStmt) {
            $recStmt->bind_param("i", $patient['patient_id']);
            $recStmt->execute();
            $res = $recStmt->get_result();
            if ($res) {
                $medicalRecords = $res->fetch_all(MYSQLI_ASSOC);
            }
        }
    }
}

$recordsByAppt = [];
foreach ($medicalRecords as $rec) {
    if (!empty($rec['appointment_id'])) {
        $recordsByAppt[(int)$rec['appointment_id']] = $rec;
    }
}

$page_title = "Scheduled Visits - Holy Clinic";
require_once __DIR__ . '/../includes/header.php';
?>

<header class="w-full bg-white border-b border-slate-200/80 sticky top-0 z-40">
    <div class="w-full max-w-7xl mx-auto px-6 sm:px-10 h-20 flex items-center justify-between">
        <a href="/index" class="flex items-center gap-3 text-slate-900 no-underline">
            <img src="/images/holy_clinic.png" alt="Holy Clinic Logo" class="w-11 h-11 rounded-xl object-cover shadow-sm border border-emerald-900/10">
            <div>
                <div class="font-extrabold text-xl leading-none text-slate-900">Holy Clinic</div>
                <div class="text-xs font-medium text-emerald-600 tracking-wide mt-0.5">Medical &amp; Wellness</div>
            </div>
        </a>

        <a href="/index" title="Home" class="w-10 h-10 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200/80 flex items-center justify-center transition">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25"/>
            </svg>
        </a>
    </div>
</header>

<main class="w-full max-w-5xl mx-auto px-6 sm:px-10 py-10">

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <span class="text-xs font-bold uppercase tracking-wider text-emerald-600">Patient Portal</span>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 mt-1">Scheduled Visits &amp; Health Records</h1>
            <p class="text-sm text-slate-500 mt-1">
                Showing records for <strong><?= htmlspecialchars($patient['name'] ?? $email) ?></strong> (<?= htmlspecialchars($email) ?>)
            </p>
        </div>

        <a href="/schedule" class="inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs sm:text-sm shadow-sm transition no-underline">
            + Book New Appointment
        </a>
    </div>

    <?php if ($message): ?>
        <div class="alert success"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if (!$patient || empty($appointments)): ?>
        <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center shadow-sm">
            <h3 class="text-lg font-bold text-slate-800 mb-2">No Appointments Found</h3>
            <p class="text-sm text-slate-500 mb-5">We couldn't find any booked consultations under this email address.</p>
            <a href="/schedule" class="inline-flex items-center justify-center px-6 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm transition no-underline">
                View Live Schedule
            </a>
        </div>
    <?php else: ?>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden mb-8">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-base font-bold text-slate-800 m-0">Your Clinic Passes</h2>
                <span class="text-xs font-semibold text-slate-500"><?= count($appointments) ?> Total Visit(s)</span>
            </div>
            <div class="overflow-x-auto">
                <table style="margin-top: 0; box-shadow: none; border-radius: 0; width: 100%; min-width: 680px;">
                    <thead>
                        <tr>
                            <th>Pass #</th>
                            <th>Specialist</th>
                            <th>Department</th>
                            <th>Date</th>
                            <th>Time Slot</th>
                            <th>Status</th>
                            <th style="text-align: right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($appointments as $appt): 
                            $aid = (int)$appt['appointment_id'];
                            $docId = (int)($appt['doctor_id'] ?? 0);
                            $status = $appt['status'] ?? 'Booked';
                            $passNo = str_pad($aid, 4, '0', STR_PAD_LEFT);
                            $apptTimestamp = strtotime($appt['appointment_date'] . ' ' . $appt['appointment_time']);
                            $canCancel = ($status === 'Booked' && ($apptTimestamp - time()) > 7200);
                            $hasRecord = isset($recordsByAppt[$aid]);
                        ?>
                            <tr>
                                <td>
                                    <strong>#<?= $passNo ?></strong>
                                    <?php if ($hasRecord): ?>
                                        <div style="margin-top: 3px;">
                                            <a href="#record-<?= $aid ?>" style="font-size: 0.72rem; font-weight: 700; color: #059669; text-decoration: none;">
                                                &#128196; View Notes
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td><strong><?= htmlspecialchars($appt['doctor_name']) ?></strong></td>
                                <td><span class="badge"><?= htmlspecialchars($appt['dept_name']) ?></span></td>
                                <td><?= date('M j, Y', strtotime($appt['appointment_date'])) ?></td>
                                <td><strong><?= htmlspecialchars($appt['appointment_time']) ?></strong></td>
                                <td>
                                    <?php if ($status === 'Booked'): ?>
                                        <span class="status-booked">Booked</span>
                                    <?php elseif ($status === 'Completed'): ?>
                                        <span class="status-completed">Completed</span>
                                    <?php else: ?>
                                        <span class="status-cancelled">Cancelled</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: right; white-space: nowrap;">
                                    <?php if ($canCancel): ?>
                                        <form method="POST" action="my_appointments.php" onsubmit="return confirm('Are you sure you want to cancel Pass #<?= $passNo ?>?');" style="display: inline;">
                                            <input type="hidden" name="email" value="<?= htmlspecialchars($email) ?>">
                                            <input type="hidden" name="cancel_appointment_id" value="<?= $aid ?>">
                                            <button type="button"
                                                    onclick="confirmCancel(this, '<?= $passNo ?>')"
                                                    class="btn-cancel"
                                                    style="border: none; cursor: pointer; min-height: 40px; padding: 8px 14px; touch-action: manipulation; position: relative; z-index: 10;">
                                                Cancel Visit
                                            </button>
                                        </form>
                                    <?php elseif ($status === 'Booked'): ?>
                                        <span class="text-xs text-slate-400 italic">Locked (&lt; 2 hrs)</span>
                                    <?php elseif ($status === 'Completed'): ?>
                                        <a href="/schedule?doctor_id=<?= $docId ?>"
                                           class="inline-flex items-center justify-center px-3.5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-sm transition no-underline">
                                            &#8635; Book Follow-Up
                                        </a>
                                    <?php else: ?>
                                        <a href="/schedule?doctor_id=<?= $docId ?>"
                                           class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg border border-slate-300 hover:border-emerald-500 text-slate-600 hover:text-emerald-700 font-semibold text-xs transition no-underline">
                                            Rebook
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2 bg-slate-50/70">
                <div>
                    <h2 class="text-base font-bold text-slate-800 m-0">Clinical Consultation Summary</h2>
                    <p class="text-xs text-slate-500 mt-0.5 mb-0">Diagnoses, prescriptions, and specialist recommendations from completed visits</p>
                </div>
                <span class="text-xs font-bold px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                    <?= count($medicalRecords) ?> Record(s)
                </span>
            </div>

            <div class="p-6">
                <?php if (empty($medicalRecords)): ?>
                    <div class="text-center py-6">
                        <p class="text-sm text-slate-500 m-0">No clinical consultation notes recorded yet. Notes appear here after your doctor completes your visit.</p>
                    </div>
                <?php else: ?>
                    <div style="display: grid; gap: 1rem;">
                        <?php foreach ($medicalRecords as $rec): 
                            $recApptId = (int)($rec['appointment_id'] ?? 0);
                            $recPass   = $recApptId > 0 ? '#' . str_pad($recApptId, 4, '0', STR_PAD_LEFT) : 'Record';
                            $visitDate = !empty($rec['appointment_date']) ? date('F j, Y', strtotime($rec['appointment_date'])) : (!empty($rec['created_at']) ? date('F j, Y', strtotime($rec['created_at'])) : 'Completed Visit');
                        ?>
                            <div id="record-<?= $recApptId ?>" style="border: 1px solid #e2e8f0; border-left: 4px solid #059669; border-radius: 12px; padding: 1rem 1.25rem; background: #f8fafc;">
                                <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 0.5rem; margin-bottom: 0.65rem;">
                                    <div>
                                        <span style="font-size: 0.72rem; font-weight: 800; color: #059669; text-transform: uppercase; letter-spacing: 0.5px;">
                                            Pass <?= htmlspecialchars($recPass) ?> &bull; <?= htmlspecialchars($visitDate) ?>
                                        </span>
                                        <h3 style="font-size: 1.05rem; font-weight: 700; color: #0f172a; margin: 0.15rem 0 0 0;">
                                            <?= htmlspecialchars($rec['doctor_name'] ?? 'Attending Specialist') ?>
                                            <span class="badge" style="margin-left: 0.35rem;"><?= htmlspecialchars($rec['dept_name'] ?? 'General Medicine') ?></span>
                                        </h3>
                                    </div>
                                </div>

                                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0.75rem; font-size: 0.86rem;">
                                    <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 0.65rem 0.85rem;">
                                        <div style="font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase; margin-bottom: 0.2rem;">Diagnosis / Findings</div>
                                        <div style="color: #0f172a; font-weight: 600;"><?= nl2br(htmlspecialchars($rec['diagnosis'] ?? 'Routine Consultation')) ?></div>
                                    </div>

                                    <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 0.65rem 0.85rem;">
                                        <div style="font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase; margin-bottom: 0.2rem;">Prescription / Rx</div>
                                        <div style="color: #0f172a; font-weight: 600;"><?= nl2br(htmlspecialchars($rec['prescription'] ?? 'None prescribed')) ?></div>
                                    </div>
                                </div>

                                <?php if (!empty($rec['notes'])): ?>
                                    <div style="margin-top: 0.65rem; font-size: 0.83rem; color: #475569; background: #ffffff; border: 1px dashed #cbd5e1; border-radius: 8px; padding: 0.55rem 0.85rem;">
                                        <strong>Doctor's Advice:</strong> <?= nl2br(htmlspecialchars($rec['notes'])) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <script>
        function confirmCancel(btn, passNo) {
            if (btn.dataset.confirmed === 'true') {
                btn.disabled = true;
                btn.textContent = 'Cancelling...';
                btn.closest('form').submit();
                return;
            }
            btn.dataset.confirmed = 'true';
            btn.textContent = 'Tap again to confirm #' + passNo;
            btn.style.backgroundColor = '#b91c1c';
            btn.style.color = '#ffffff';
            setTimeout(() => {
                btn.dataset.confirmed = 'false';
                btn.textContent = 'Cancel Visit';
                btn.style.backgroundColor = '';
                btn.style.color = '';
            }, 4000);
        }
        </script>
    <?php endif; ?>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>