<?php
function completeAppointmentWithRecord($conn, $patient_id, $doctor_id, $appointment_id, $diagnosis, $prescription) {
    date_default_timezone_set('Asia/Manila');

    $check = $conn->prepare("SELECT record_id FROM medical_records WHERE appointment_id = ?");
    $check->bind_param("i", $appointment_id);
    $check->execute();
    if ($check->get_result()->num_rows > 0) {
        return "Record already exists for this appointment.";
    }

    $record_date = date('Y-m-d');
    $stmt = $conn->prepare("INSERT INTO medical_records (patient_id, doctor_id, appointment_id, diagnosis, prescription, record_date) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("iiisss", $patient_id, $doctor_id, $appointment_id, $diagnosis, $prescription, $record_date);
    
    if ($stmt->execute()) {
        $update = $conn->prepare("UPDATE appointments SET status = 'Completed' WHERE appointment_id = ?");
        $update->bind_param("i", $appointment_id);
        $update->execute();
        return true;
    }
    return "Failed to save record.";
}

function getMedicalRecordsByPatient($conn, $patient_id) {
    $stmt = $conn->prepare(
        "SELECT mr.*, a.appointment_date, a.doctor_id, d.name AS doctor_name
         FROM medical_records mr
         INNER JOIN appointments a ON mr.appointment_id = a.appointment_id
         INNER JOIN doctors d ON a.doctor_id = d.doctor_id
         WHERE a.patient_id = ?
         ORDER BY a.appointment_date DESC"
    );
    if (!$stmt) {
        return [];
    }
    $stmt->bind_param("i", $patient_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $records = [];
    while ($row = $result->fetch_assoc()) {
        $records[(int)$row['appointment_id']] = $row;
    }
    return $records;
}
?>