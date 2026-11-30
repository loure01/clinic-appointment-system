<?php
require_once __DIR__ . '/mailer.php';

function sendAppointmentReminderById(mysqli $conn, int $appointment_id): bool {
    $stmt = $conn->prepare("
        SELECT 
            a.appointment_id,
            a.appointment_date,
            a.appointment_time,
            p.name AS patient_name,
            p.email AS patient_email,
            d.name AS doctor_name,
            d.phone AS doctor_phone,
            COALESCE(dept.name, 'General Medicine') AS dept_name,
            COALESCE(pay.amount, 500.00) AS amount
        FROM appointments a
        INNER JOIN patients p ON a.patient_id = p.patient_id
        INNER JOIN doctors d ON a.doctor_id = d.doctor_id
        LEFT JOIN departments dept ON d.department_id = dept.department_id
        LEFT JOIN payments pay ON a.appointment_id = pay.appointment_id
        WHERE a.appointment_id = ? AND a.status = 'Booked'
        LIMIT 1
    ");
    $stmt->bind_param("i", $appointment_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row) {
        return false;
    }

    $ticket = [
        'id'           => (int)$row['appointment_id'],
        'patient'      => $row['patient_name'],
        'email'        => $row['patient_email'],
        'doctor'       => $row['doctor_name'],
        'doctor_phone' => !empty($row['doctor_phone']) ? $row['doctor_phone'] : '0917-531-2401',
        'dept'         => $row['dept_name'],
        'date'         => $row['appointment_date'],
        'time'         => $row['appointment_time'],
        'amount'       => (float)$row['amount'],
        'is_reminder'  => true
    ];

    if (function_exists('sendClinicPassEmail')) {
        return sendClinicPassEmail($ticket);
    }
    return false;
}