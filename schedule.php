<?php
date_default_timezone_set('Asia/Manila');

require_once 'config/db.php';
require_once 'includes/departments.php';
require_once 'includes/doctors.php';
require_once 'includes/patients.php';
require_once 'includes/appointments.php';
require_once 'includes/mailer.php';

$booking_error = '';
$booked_ticket = null;
$email_sent    = false;

$defaultDoctorPhones = [
    1 => '0917-531-2401',
    2 => '0918-642-3502',
    3 => '0927-753-4603',
    4 => '0939-864-5704',
    5 => '0956-975-6805',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_modal_booking'])) {
    $name      = trim($_POST['patient_name'] ?? '');
    $email     = trim($_POST['patient_email'] ?? '');
    $phone     = trim($_POST['patient_phone'] ?? '');
    $doctor_id = (int)($_POST['doctor_id'] ?? 0);
    $date      = $_POST['appointment_date'] ?? '';
    $time      = trim($_POST['appointment_time'] ?? '');
    $amount    = 500.00;

    $day_of_week   = date('N', strtotime($date));
    $slotTimestamp = strtotime($date . ' ' . $time);

    if ($day_of_week >= 6) {
        $booking_error = "Clinic is closed on Saturdays and Sundays.";
    } elseif ($name === '' || $email === '' || $phone === '' || $time === '') {
        $booking_error = "Please complete all patient information fields.";
    } elseif (!preg_match('/^\d{11}$/', $phone)) {
        $booking_error = "Mobile number must be exactly 11 digits (e.g., 09171234567).";
    } elseif ($slotTimestamp <= time()) {
        $booking_error = "That time slot has already passed in Philippine Time. Please select an upcoming schedule.";
    } elseif (function_exists('hasDuplicateBooking') && hasDuplicateBooking($conn, $email, $phone, $doctor_id, $date)) {
        $booking_error = "You already have an active appointment with this specialist on " . date('F j, Y', strtotime($date)) . ".";
    } else {
        $current_booked = getBookedSlots($conn, $doctor_id, $date);

        if (in_array($time, $current_booked)) {
            $booking_error = "Sorry, that time slot was just booked by someone else.";
        } else {
            $patient = getPatientByEmail($conn, $email);
            $patient_id = $patient ? $patient['patient_id'] : createPatient($conn, $name, $email, $phone);

            if ($patient_id) {
                $appt_id = createAppointment($conn, $patient_id, $doctor_id, $date, $time);
                if ($appt_id) {
                    $pay_stmt = $conn->prepare("INSERT INTO payments (appointment_id, amount, payment_status) VALUES (?, ?, 'Pay at Clinic')");
                    $pay_stmt->bind_param("id", $appt_id, $amount);
                    $pay_stmt->execute();

                    $doc_info = getDoctorById($conn, $doctor_id);
                    $doc_phone = !empty($doc_info['phone']) ? $doc_info['phone'] : ($defaultDoctorPhones[$doctor_id] ?? '0917-531-2401');

                    $booked_ticket = [
                        'id'           => $appt_id,
                        'patient'      => $name,
                        'email'        => $email,
                        'doctor'       => $doc_info['name'],
                        'doctor_phone' => $doc_phone,
                        'dept'         => $doc_info['dept_name'],
                        'date'         => $date,
                        'time'         => $time,
                        'amount'       => $amount
                    ];

                    $email_sent = sendClinicPassEmail($booked_ticket);
                } else {
                    $booking_error = "Unable to complete booking. Please try again.";
                }
            }
        }
    }
}

$departments = getAllDepartments($conn);
$doctors     = getAllDoctors($conn);

foreach ($doctors as &$doc) {
    $dId = (int)($doc['doctor_id'] ?? 0);
    if (empty($doc['phone'])) {
        $doc['phone'] = $defaultDoctorPhones[$dId] ?? '0917-531-2401';
    }
}
unset($doc);

$bookedMap             = getUpcomingBookedMap($conn);
$selected_dept         = trim($_GET['dept'] ?? 'all');
$preselected_doctor_id = isset($_GET['doctor_id']) ? (int)$_GET['doctor_id'] : 0;

if ($preselected_doctor_id > 0 && $selected_dept === 'all') {
    foreach ($doctors as $d) {
        if ((int)$d['doctor_id'] === $preselected_doctor_id && !empty($d['dept_name'])) {
            $selected_dept = $d['dept_name'];
            break;
        }
    }
}

$page_title      = "Live Schedule - Holy Clinic";
$load_booking_js = true;

require_once 'includes/header.php';
?>

<main class="container matrix-page-container" 
      id="bookingApp"
      data-doctors='<?= htmlspecialchars(json_encode($doctors), ENT_QUOTES, "UTF-8") ?>'
      data-booked='<?= htmlspecialchars(json_encode($bookedMap), ENT_QUOTES, "UTF-8") ?>'
      data-today="<?= date('Y-m-d') ?>"
      data-now-hour="<?= (int)date('G') ?>"
      data-preselect-doctor="<?= $preselected_doctor_id ?>">

    <?php if ($booking_error): ?>
        <div class="alert error"><?= htmlspecialchars($booking_error) ?></div>
    <?php endif; ?>

    <div class="panel" style="padding: 1.15rem 1.35rem; margin-bottom: 4.5rem;">
        <div class="matrix-topbar">
            <div class="date-title-group" style="flex-wrap: wrap;">
                <a href="index" class="icon-nav-btn" title="Back to Home" style="text-decoration: none; font-size: 0.85rem; width: auto; padding: 0 0.75rem;">&larr; Home</a>
                <svg style="width: 20px; height: 20px; color: #059669;" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/>
                </svg>
                <h1 id="matrixDateHeading" style="font-size: 1.3rem; color: #0f172a; margin: 0;">Tue, Nov 17</h1>
                <span id="todayBadge" class="today-pill">Today</span>
                <span style="font-size: 0.78rem; font-weight: 600; color: #065f46; background: #ecfdf5; border: 1px solid #a7f3d0; padding: 0.2rem 0.65rem; border-radius: 999px;">
                    08:00 AM – 05:00 PM
                </span>
            </div>

            <div class="slot-legend" style="margin: 0;">
                <span><i class="box open"></i> Available</span>
                <span><i class="box booked"></i> Booked</span>
                <span><i class="box selected"></i> Selected</span>
                <span><i class="box offduty"></i> Off Duty / Passed</span>
            </div>

            <div class="matrix-controls">
                <select id="deptFilterSelect" style="margin:0; width:auto; padding:0.4rem 0.75rem;">
                    <option value="all">All Departments</option>
                    <?php foreach ($departments as $dept): ?>
                        <option value="<?= htmlspecialchars($dept['name']) ?>" <?= $selected_dept === $dept['name'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($dept['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <div class="nav-btn-group">
                    <button type="button" id="prevDayBtn" class="icon-nav-btn" title="Previous Weekday">&lsaquo;</button>
                    <label class="icon-nav-btn calendar-trigger" title="Select Date">
                        <svg style="width: 17px; height: 17px; color: #064e3b;" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/>
                        </svg>
                        <input type="date" id="matrixDatePicker" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>">
                    </label>
                    <button type="button" id="nextDayBtn" class="icon-nav-btn" title="Next Weekday">&rsaquo;</button>
                </div>
            </div>
        </div>

        <div class="matrix-wrapper" style="margin-top: 0.85rem;">
            <table class="schedule-matrix" id="scheduleMatrix">
                <thead id="matrixHead"></thead>
                <tbody id="matrixBody"></tbody>
            </table>
        </div>
    </div>

    <div class="sticky-bottom-bar" id="ticketBar" style="display: none;">
        <div class="sticky-bar-inner">
            <span id="ticketDetails" style="display: none;"></span>
            <button type="button" id="openModalBtn" class="btn-book" style="border-radius: 999px; padding: 1.1rem 4.5rem; font-size: 1.35rem; font-weight: 800; letter-spacing: 1px; box-shadow: 0 6px 18px rgba(5, 150, 105, 0.35);">
                BOOK NOW
            </button>
        </div>
    </div>

    <div class="modal-backdrop" id="bookingModal" style="display: none;">
        <div class="modal-card">
            <div class="modal-header">
                <div>
                    <span class="modal-step-tag" id="modalStepTag">STEP 1 OF 2</span>
                    <h2 id="modalTitle" style="font-size: 1.35rem; color: #0f172a;">Appointment Details</h2>
                    <p id="modalSubtitle" style="font-size: 0.85rem; color: #64748b;">Review your consultation schedule and enter patient details</p>
                </div>
                <button type="button" class="modal-close-btn" id="closeModalBtn">&times;</button>
            </div>

            <div class="modal-progress-track">
                <div class="modal-progress-fill" id="modalProgressFill" style="width: 50%;"></div>
            </div>

            <form method="POST" action="schedule.php" id="modalBookingForm">
                <input type="hidden" name="doctor_id" id="modalDoctorId">
                <input type="hidden" name="appointment_date" id="modalDate">
                <input type="hidden" name="appointment_time" id="modalTime">

                <div id="modalStep1" class="modal-body">
                    <div class="summary-box">
                        <div class="summary-section-title">CONSULTATION SUMMARY</div>
                        <div class="summary-row">
                            <span>Specialist</span>
                            <div style="text-align: right;">
                                <strong id="sumDoctor">—</strong>
                                <div id="sumDoctorPhone" style="font-size: 0.78rem; color: #059669; font-weight: 600;"></div>
                            </div>
                        </div>
                        <div class="summary-row">
                            <span>Department</span>
                            <span class="badge" id="sumDept">—</span>
                        </div>
                        <div class="summary-row">
                            <span>Date &amp; Time</span>
                            <div style="text-align: right;">
                                <strong id="sumDate" style="color: #059669;">—</strong>
                                <span style="color: #94a3b8; margin: 0 4px;">•</span>
                                <strong id="sumTime">—</strong>
                                <span class="duration-pill">1 hr</span>
                            </div>
                        </div>
                        <div class="summary-total-row">
                            <span>Consultation Fee</span>
                            <strong style="font-size: 1.2rem; color: #0f172a;">₱500 <span style="font-size: 0.78rem; font-weight: 600; color: #64748b;">(Pay at Clinic)</span></strong>
                        </div>
                    </div>

                    <div class="summary-box" style="margin-top: 1rem;">
                        <div class="summary-section-title">PATIENT INFORMATION</div>
                        <label>Full Name</label>
                        <input type="text" name="patient_name" id="inputPatientName" placeholder="e.g., Juan Dela Cruz" required>

                        <label>Email Address</label>
                        <input type="email" name="patient_email" id="inputPatientEmail" placeholder="e.g., juan@email.com" required>

                        <label>Mobile Number <span style="font-size: 0.78rem; color: #64748b; font-weight: 400;">(11 digits)</span></label>
                        <input type="tel" 
                               name="patient_phone" 
                               id="inputPatientPhone" 
                               placeholder="e.g., 09171234567" 
                               maxlength="11" 
                               minlength="11" 
                               pattern="\d{11}" 
                               inputmode="numeric"
                               title="Please enter an exact 11-digit mobile number (e.g., 09171234567)"
                               required 
                               style="margin-bottom: 0;">
                        <small id="phoneErrorMsg" style="display: none; color: #dc2626; font-size: 0.78rem; margin-top: 4px; font-weight: 600;">
                            Mobile number must be exactly 11 digits.
                        </small>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn-outline" id="cancelStep1Btn" onclick="document.getElementById('bookingModal').style.display='none'">Cancel</button>
                        <button type="button" class="btn-navy" id="toStep2Btn">Review Booking &rsaquo;</button>
                    </div>
                </div>

                <div id="modalStep2" class="modal-body" style="display: none;">
                    <div class="summary-box" style="background: #f8fafc;">
                        <div class="summary-section-title">CONFIRMATION</div>
                        <div class="summary-row"><span>Patient</span><strong id="revName">—</strong></div>
                        <div class="summary-row"><span>Email</span><strong id="revEmail">—</strong></div>
                        <div class="summary-row"><span>Phone</span><strong id="revPhone">—</strong></div>
                        <div class="summary-row"><span>Specialist</span><strong id="revDoctor">—</strong></div>
                        <div class="summary-row"><span>Date &amp; Time</span><strong id="revSchedule" style="color: #0f62fe;">—</strong></div>
                        <div class="summary-total-row"><span>Consultation Fee</span><strong>₱500.00 (Pay at Clinic)</strong></div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn-outline" id="backToStep1Btn">&lsaquo; Back</button>
                        <button type="submit" name="confirm_modal_booking" class="btn-navy" style="background-color: #059669;">Confirm Appointment</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <?php if ($booked_ticket): ?>
    <div class="modal-backdrop" id="successTicketModal" style="display: flex;">
        <div class="modal-card" style="border-top: 6px solid #10b981;">
            <div class="modal-header">
                <div>
                    <span class="status-booked">CONFIRMED</span>
                    <h2 style="font-size: 1.35rem; margin-top: 0.35rem;">Clinic Pass #<?= str_pad($booked_ticket['id'], 4, '0', STR_PAD_LEFT) ?></h2>
                    <?php if ($email_sent): ?>
                        <p style="font-size: 0.82rem; color: #059669; font-weight: 600; margin-top: 0.25rem; display: flex; align-items: center; gap: 5px;">
                            <svg style="width: 15px; height: 15px;" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75"/>
                            </svg>
                            Clinic Pass sent to your Gmail account.
                        </p>
                    <?php endif; ?>
                </div>
                <button type="button" class="modal-close-btn" onclick="document.getElementById('successTicketModal').style.display='none'">&times;</button>
            </div>
            <div class="modal-body">
                <div class="summary-box" style="background: #f8fafc; border-style: dashed;">
                    <div class="summary-row"><span>Patient</span><strong><?= htmlspecialchars($booked_ticket['patient']) ?></strong></div>
                    <div class="summary-row">
                        <span>Specialist</span>
                        <div style="text-align: right;">
                            <strong><?= htmlspecialchars($booked_ticket['doctor']) ?> (<?= htmlspecialchars($booked_ticket['dept']) ?>)</strong>
                            <?php if (!empty($booked_ticket['doctor_phone'])): ?>
                                <div style="font-size: 0.78rem; color: #059669;">📞 <?= htmlspecialchars($booked_ticket['doctor_phone']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="summary-row"><span>Date &amp; Time</span><strong style="color:#0f62fe;"><?= htmlspecialchars($booked_ticket['date']) ?> @ <?= htmlspecialchars($booked_ticket['time']) ?></strong></div>
                    <div class="summary-total-row"><span>Consultation Fee</span><strong>₱<?= number_format($booked_ticket['amount'], 2) ?> (Pay at Clinic)</strong></div>
                </div>
                <p style="font-size: 0.85rem; color: #475569; text-align: center; margin: 1rem 0 0 0;">
                    Please check your Gmail account (<strong><?= htmlspecialchars($booked_ticket['email']) ?></strong>) for your official Clinic Pass.
                </p>
                <div class="modal-footer" style="grid-template-columns: 1fr;">
                    <button type="button" class="btn-navy" style="width: 100%;" onclick="document.getElementById('successTicketModal').style.display='none'">Done</button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

</main>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const deptSelect = document.getElementById('deptFilterSelect');
    if (deptSelect && deptSelect.value !== 'all') {
        deptSelect.dispatchEvent(new Event('change'));
    }

    const bookingApp = document.getElementById('bookingApp');
    if (bookingApp) {
        const doctorsList = JSON.parse(bookingApp.dataset.doctors || '[]');
        const todayStr = bookingApp.dataset.today || '';
        const preselectDoctorId = parseInt(bookingApp.dataset.preselectDoctor || '0', 10);
        const matrixHead = document.getElementById('matrixHead');
        const matrixBody = document.getElementById('matrixBody');
        const datePicker = document.getElementById('matrixDatePicker');

        const parseHour24 = (label) => {
            const match = label.match(/(\d{1,2}):(\d{2})\s*(AM|PM)/i);
            if (!match) return null;
            let hour = parseInt(match[1], 10);
            const period = match[3].toUpperCase();
            if (period === 'PM' && hour !== 12) hour += 12;
            if (period === 'AM' && hour === 12) hour = 0;
            return hour;
        };

        const lockPastSlotsForToday = () => {
            if (!matrixBody || !datePicker) return;
            const isToday = (datePicker.value === todayStr);
            const currentHour = new Date().getHours();

            matrixBody.querySelectorAll('tr').forEach((row) => {
                const timeCell = row.querySelector('th, td:first-child');
                if (!timeCell) return;
                const slotHour = parseHour24(timeCell.textContent);
                if (slotHour === null) return;

                const isPast = isToday && (slotHour <= currentHour);
                row.querySelectorAll('button, .slot-btn, td[data-time]').forEach((cell) => {
                    if (isPast && !cell.classList.contains('booked') && !cell.classList.contains('offduty')) {
                        cell.classList.remove('open', 'available', 'selected');
                        cell.classList.add('offduty', 'past-locked');
                        if (cell.tagName === 'BUTTON') {
                            cell.disabled = true;
                            cell.textContent = 'Passed';
                        } else {
                            cell.style.pointerEvents = 'none';
                            cell.style.opacity = '0.55';
                            cell.title = 'This time slot has already passed today';
                        }
                    }
                });
            });
        };

        const attachDoctorPhones = () => {
            if (!matrixHead) return;
            const headers = matrixHead.querySelectorAll('th');
            headers.forEach((th) => {
                if (th.dataset.phoneInjected === 'true') return;
                const matchedDoc = doctorsList.find(d => d.name && th.textContent.includes(d.name));
                if (matchedDoc) {
                    if (matchedDoc.phone) {
                        const phoneLink = document.createElement('a');
                        phoneLink.href = 'tel:' + matchedDoc.phone.replace(/[^0-9+]/g, '');
                        phoneLink.textContent = '📞 ' + matchedDoc.phone;
                        phoneLink.style.cssText = 'display:block; font-size:0.73rem; font-weight:600; color:#059669; text-decoration:none; margin-top:3px;';
                        th.appendChild(phoneLink);
                    }
                    if (preselectDoctorId > 0 && parseInt(matchedDoc.doctor_id, 10) === preselectDoctorId) {
                        th.style.backgroundColor = '#ecfdf5';
                        th.style.borderBottom = '3px solid #059669';
                    }
                    th.dataset.phoneInjected = 'true';
                }
            });
        };

        attachDoctorPhones();
        lockPastSlotsForToday();

        if (matrixHead) {
            new MutationObserver(attachDoctorPhones).observe(matrixHead, { childList: true, subtree: true });
        }
        if (matrixBody) {
            new MutationObserver(lockPastSlotsForToday).observe(matrixBody, { childList: true, subtree: true });
        }

        const openModalBtn = document.getElementById('openModalBtn');
        if (openModalBtn) {
            openModalBtn.addEventListener('click', () => {
                setTimeout(() => {
                    const docId = parseInt(document.getElementById('modalDoctorId')?.value || '0', 10);
                    const docObj = doctorsList.find(d => parseInt(d.doctor_id, 10) === docId);
                    const phoneEl = document.getElementById('sumDoctorPhone');
                    if (phoneEl) {
                        phoneEl.textContent = (docObj && docObj.phone) ? '📞 ' + docObj.phone : '';
                    }
                }, 30);
            });
        }
    }

    const phoneInput = document.getElementById('inputPatientPhone');
    const phoneErrorMsg = document.getElementById('phoneErrorMsg');
    const toStep2Btn = document.getElementById('toStep2Btn');

    if (phoneInput) {
        phoneInput.addEventListener('input', () => {
            phoneInput.value = phoneInput.value.replace(/\D/g, '').slice(0, 11);
            if (phoneInput.value.length === 11 && phoneErrorMsg) {
                phoneErrorMsg.style.display = 'none';
                phoneInput.style.borderColor = '';
            }
        });
    }

    if (toStep2Btn && phoneInput) {
        toStep2Btn.addEventListener('click', (e) => {
            const digitsOnly = phoneInput.value.replace(/\D/g, '');
            if (digitsOnly.length !== 11) {
                e.preventDefault();
                e.stopImmediatePropagation();
                if (phoneErrorMsg) phoneErrorMsg.style.display = 'block';
                phoneInput.style.borderColor = '#dc2626';
                phoneInput.focus();
            }
        }, true);
    }
});
</script>

<?php require_once 'includes/footer.php'; ?>