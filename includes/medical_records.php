<?php
function getMedicalRecordsByPatient(mysqli $conn, int $patient_id): array {
    $stmt = $conn->prepare("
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
    $stmt->bind_param("i", $patient_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function saveMedicalRecord(mysqli $conn, int $appointment_id, string $diagnosis, string $prescription, string $notes = ''): bool {
    $stmt = $conn->prepare("
        INSERT INTO medical_records (appointment_id, diagnosis, prescription, notes)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            diagnosis = VALUES(diagnosis),
            prescription = VALUES(prescription),
            notes = VALUES(notes)
    ");
    $stmt->bind_param("isss", $appointment_id, $diagnosis, $prescription, $notes);
    return $stmt->execute();
}