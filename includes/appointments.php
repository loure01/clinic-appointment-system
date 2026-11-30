<?php

function getAllAppointments($conn) {
    $sql = "SELECT
                appointments.*,
                doctors.name AS doctor_name,
                departments.name AS dept_name,
                patients.name AS patient_name,
                patients.email AS patient_email,
                patients.phone AS patient_phone,
                COALESCE(payments.payment_status, 'Pay at Clinic') AS payment_status,
                COALESCE(payments.amount, 500.00) AS amount
            FROM appointments
            INNER JOIN doctors
                ON appointments.doctor_id = doctors.doctor_id
            LEFT JOIN departments
                ON doctors.department_id = departments.department_id
            INNER JOIN patients
                ON appointments.patient_id = patients.patient_id
            LEFT JOIN payments
                ON appointments.appointment_id = payments.appointment_id
            ORDER BY appointments.appointment_date DESC, appointments.appointment_time ASC";

    $result = $conn->query($sql);
    $appointments = [];

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $row['dept_name'] = $row['dept_name'] ?? 'General';
            $appointments[] = $row;
        }
    }
    return $appointments;
}

function createAppointment($conn, $patient_id, $doctor_id, $date, $time) {
    $stmt = $conn->prepare(
        "INSERT INTO appointments
            (patient_id, doctor_id, appointment_date, appointment_time)
         VALUES (?, ?, ?, ?)"
    );

    $stmt->bind_param("iiss", $patient_id, $doctor_id, $date, $time);

    if ($stmt->execute()) {
        return $stmt->insert_id;
    }
    return false;
}

function getBookedSlots($conn, $doctor_id, $date) {
    $stmt = $conn->prepare(
        "SELECT appointment_time
         FROM appointments
         WHERE doctor_id = ?
         AND appointment_date = ?
         AND status != 'Cancelled'"
    );

    $stmt->bind_param("is", $doctor_id, $date);
    $stmt->execute();
    $result = $stmt->get_result();
    $slots = [];

    while ($row = $result->fetch_assoc()) {
        $slots[] = $row['appointment_time'];
    }
    return $slots;
}

function getUpcomingBookedMap($conn) {
    $today = date('Y-m-d');

    $stmt = $conn->prepare(
        "SELECT doctor_id, appointment_date, appointment_time
         FROM appointments
         WHERE appointment_date >= ?
         AND status != 'Cancelled'"
    );

    $stmt->bind_param("s", $today);
    $stmt->execute();
    $result = $stmt->get_result();
    $map = [];

    while ($row = $result->fetch_assoc()) {
        $docId = $row['doctor_id'];
        $date  = $row['appointment_date'];
        $map[$docId][$date][] = $row['appointment_time'];
    }
    return $map;
}

function getAppointmentsByPatient($conn, $patient_id) {
    $stmt = $conn->prepare(
        "SELECT 
            appointments.*, 
            doctors.name AS doctor_name, 
            departments.name AS dept_name,
            COALESCE(payments.payment_status, 'Pay at Clinic') AS payment_status
         FROM appointments
         INNER JOIN doctors ON appointments.doctor_id = doctors.doctor_id
         LEFT JOIN departments ON doctors.department_id = departments.department_id
         LEFT JOIN payments ON appointments.appointment_id = payments.appointment_id
         WHERE appointments.patient_id = ?
         ORDER BY appointments.appointment_date DESC, appointments.appointment_time DESC"
    );

    if (!$stmt) {
        return [];
    }

    $stmt->bind_param("i", $patient_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $appointments = [];

    while ($row = $result->fetch_assoc()) {
        $row['dept_name'] = !empty($row['dept_name']) ? $row['dept_name'] : 'General';
        $appointments[] = $row;
    }
    return $appointments;
}

function cancelAppointment($conn, $appointment_id, $patient_id) {
    date_default_timezone_set('Asia/Manila');

    $stmt = $conn->prepare(
        "SELECT appointment_date, appointment_time, status
         FROM appointments
         WHERE appointment_id = ? AND patient_id = ?
         LIMIT 1"
    );

    $stmt->bind_param("ii", $appointment_id, $patient_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $appt = $result ? $result->fetch_assoc() : null;

    if (!$appt || ($appt['status'] ?? 'Booked') !== 'Booked') {
        return false;
    }

    $apptTimestamp = strtotime($appt['appointment_date'] . ' ' . $appt['appointment_time']);
    if (($apptTimestamp - time()) <= 7200) {
        return false;
    }

    $update = $conn->prepare(
        "UPDATE appointments
         SET status = 'Cancelled'
         WHERE appointment_id = ? AND patient_id = ?"
    );

    $update->bind_param("ii", $appointment_id, $patient_id);
    return $update->execute();
}

function markAppointmentPaidAndCheckedIn($conn, $appointment_id, $default_amount = 500.00) {
    $check = $conn->prepare("SELECT payment_id FROM payments WHERE appointment_id = ? LIMIT 1");
    $check->bind_param("i", $appointment_id);
    $check->execute();
    $res = $check->get_result();

    if ($res && $res->num_rows > 0) {
        $payStmt = $conn->prepare("UPDATE payments SET payment_status = 'Paid' WHERE appointment_id = ?");
        $payStmt->bind_param("i", $appointment_id);
        $payStmt->execute();
    } else {
        $status = 'Paid';
        $payStmt = $conn->prepare("INSERT INTO payments (appointment_id, amount, payment_status) VALUES (?, ?, ?)");
        $payStmt->bind_param("ids", $appointment_id, $default_amount, $status);
        $payStmt->execute();
    }

    $apptStmt = $conn->prepare("UPDATE appointments SET status = 'Completed' WHERE appointment_id = ?");
    $apptStmt->bind_param("i", $appointment_id);
    return $apptStmt->execute();
}

function hasDuplicateBooking($conn, $email, $phone, $doctor_id, $date) {
    $stmt = $conn->prepare(
        "SELECT a.appointment_id
         FROM appointments a
         INNER JOIN patients p ON a.patient_id = p.patient_id
         WHERE a.doctor_id = ?
           AND a.appointment_date = ?
           AND a.status != 'Cancelled'
           AND (p.email = ? OR p.phone = ?)
         LIMIT 1"
    );

    if (!$stmt) {
        return false;
    }

    $stmt->bind_param("isss", $doctor_id, $date, $email, $phone);
    $stmt->execute();
    $result = $stmt->get_result();

    return ($result && $result->num_rows > 0);
}
?>