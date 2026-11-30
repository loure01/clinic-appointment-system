<?php
function getBookedSlots(mysqli $conn, int $doctor_id, string $date): array {
    $stmt = $conn->prepare("
        SELECT appointment_time 
        FROM appointments 
        WHERE doctor_id = ? AND appointment_date = ? AND status != 'Cancelled'
    ");
    $stmt->bind_param("is", $doctor_id, $date);
    $stmt->execute();
    $res = $stmt->get_result();
    $slots = [];
    while ($row = $res->fetch_assoc()) {
        $slots[] = $row['appointment_time'];
    }
    return $slots;
}

function getUpcomingBookedMap(mysqli $conn): array {
    $today = date('Y-m-d');
    $stmt = $conn->prepare("
        SELECT doctor_id, appointment_date, appointment_time 
        FROM appointments 
        WHERE appointment_date >= ? AND status != 'Cancelled'
    ");
    $stmt->bind_param("s", $today);
    $stmt->execute();
    $res = $stmt->get_result();
    $map = [];
    while ($row = $res->fetch_assoc()) {
        $docId = (int)$row['doctor_id'];
        $date  = $row['appointment_date'];
        $map[$docId][$date][] = $row['appointment_time'];
    }
    return $map;
}

function hasDuplicateBooking(mysqli $conn, string $email, string $phone, int $doctor_id, string $date): bool {
    $stmt = $conn->prepare("
        SELECT a.appointment_id 
        FROM appointments a
        INNER JOIN patients p ON a.patient_id = p.patient_id
        WHERE a.doctor_id = ? 
          AND a.appointment_date = ? 
          AND a.status != 'Cancelled'
          AND (p.email = ? OR p.phone = ?)
        LIMIT 1
    ");
    $stmt->bind_param("isss", $doctor_id, $date, $email, $phone);
    $stmt->execute();
    return $stmt->get_result()->num_rows > 0;
}

function createAppointment(mysqli $conn, int $patient_id, int $doctor_id, string $date, string $time): int {
    $stmt = $conn->prepare("
        INSERT INTO appointments (patient_id, doctor_id, appointment_date, appointment_time, status) 
        VALUES (?, ?, ?, ?, 'Booked')
    ");
    $stmt->bind_param("iiss", $patient_id, $doctor_id, $date, $time);
    if ($stmt->execute()) {
        return (int)$conn->insert_id;
    }
    return 0;
}

function getAppointmentsByPatient(mysqli $conn, int $patient_id): array {
    $stmt = $conn->prepare("
        SELECT 
            a.appointment_id,
            a.doctor_id,
            a.appointment_date,
            a.appointment_time,
            a.status,
            d.name AS doctor_name,
            COALESCE(dept.name, 'General Medicine') AS dept_name
        FROM appointments a
        INNER JOIN doctors d ON a.doctor_id = d.doctor_id
        LEFT JOIN departments dept ON d.department_id = dept.department_id
        WHERE a.patient_id = ?
        ORDER BY a.appointment_date DESC, a.appointment_time ASC
    ");
    $stmt->bind_param("i", $patient_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function cancelAppointment(mysqli $conn, int $appointment_id, int $patient_id): bool {
    $stmt = $conn->prepare("
        SELECT appointment_date, appointment_time 
        FROM appointments 
        WHERE appointment_id = ? AND patient_id = ? AND status = 'Booked'
        LIMIT 1
    ");
    $stmt->bind_param("ii", $appointment_id, $patient_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row) {
        return false;
    }

    $apptTimestamp = strtotime($row['appointment_date'] . ' ' . $row['appointment_time']);
    if (($apptTimestamp - time()) <= 7200) {
        return false;
    }

    $upd = $conn->prepare("UPDATE appointments SET status = 'Cancelled' WHERE appointment_id = ? AND patient_id = ?");
    $upd->bind_param("ii", $appointment_id, $patient_id);
    return $upd->execute() && $upd->affected_rows > 0;
}

function markAppointmentPaidAndCheckedIn(mysqli $conn, int $appointment_id, float $amount = 500.00): bool {
    $stmt = $conn->prepare("UPDATE appointments SET status = 'Completed' WHERE appointment_id = ?");
    $stmt->bind_param("i", $appointment_id);
    if (!$stmt->execute()) {
        return false;
    }

    $payStmt = $conn->prepare("
        INSERT INTO payments (appointment_id, amount, payment_status, paid_at)
        VALUES (?, ?, 'Paid', NOW())
        ON DUPLICATE KEY UPDATE payment_status = 'Paid', paid_at = NOW()
    ");
    $payStmt->bind_param("id", $appointment_id, $amount);
    return $payStmt->execute();
}