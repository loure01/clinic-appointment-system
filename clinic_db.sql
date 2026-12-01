CREATE TABLE admins (
    admin_id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE departments (
    department_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT
);

CREATE TABLE doctors (
    doctor_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    phone VARCHAR(25) DEFAULT NULL,
    department_id INT NOT NULL,
    work_start VARCHAR(20) DEFAULT '09:00 AM',
    work_end VARCHAR(20) DEFAULT '05:00 PM',
    FOREIGN KEY (department_id) REFERENCES departments(department_id) ON DELETE CASCADE
);

CREATE TABLE patients (
    patient_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    phone VARCHAR(20) NOT NULL
);

CREATE TABLE appointments (
    appointment_id INT AUTO_INCREMENT PRIMARY KEY,
    patient_id INT NOT NULL,
    doctor_id INT NOT NULL,
    appointment_date DATE NOT NULL,
    appointment_time VARCHAR(20) NOT NULL,
    status ENUM('Booked', 'Completed', 'Cancelled') DEFAULT 'Booked',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE CASCADE,
    FOREIGN KEY (doctor_id) REFERENCES doctors(doctor_id) ON DELETE CASCADE
);

CREATE TABLE payments (
    payment_id INT AUTO_INCREMENT PRIMARY KEY,
    appointment_id INT UNIQUE NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_status ENUM('Pending', 'Paid') DEFAULT 'Pending',
    payment_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (appointment_id) REFERENCES appointments(appointment_id) ON DELETE CASCADE
);

CREATE TABLE medical_records (
    record_id INT AUTO_INCREMENT PRIMARY KEY,
    patient_id INT NOT NULL,
    doctor_id INT NOT NULL,
    appointment_id INT UNIQUE NOT NULL,
    diagnosis TEXT NOT NULL,
    prescription TEXT NOT NULL,
    notes TEXT DEFAULT NULL,
    record_date DATE DEFAULT (CURRENT_DATE),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE CASCADE,
    FOREIGN KEY (doctor_id) REFERENCES doctors(doctor_id) ON DELETE CASCADE,
    FOREIGN KEY (appointment_id) REFERENCES appointments(appointment_id) ON DELETE CASCADE
);

INSERT INTO departments (name, description) VALUES 
('General Medicine', 'Primary healthcare and general medical consultations'),
('Dentistry', 'Oral health, teeth cleaning, and dental care'),
('Dermatology', 'Skin, hair, and nail health treatments');

INSERT INTO doctors (name, email, phone, department_id, work_start, work_end) VALUES 
('Dr. Andrew Ras', 'andrew.ras@clinic.ph', '0917-531-2401', 1, '08:00 AM', '04:00 PM'),
('Dr. Christe Mae Castillon', 'christemae.castillon@clinic.ph', '0917-531-2402', 2, '08:30 AM', '04:30 PM'),
('Dr. Reivein Shean Andolana', 'reiveinshean.andolana@clinic.ph', '0917-531-2403', 3, '09:00 AM', '05:00 PM'),
('Dr. Jemfel Kurt Bersabe', 'jemfelkurt.bersabe@clinic.ph', '0917-531-2404', 1, '10:00 AM', '05:00 PM'),
('Dr. Brandon Jay Doluta', 'brandonjay.doluta@clinic.ph', '0917-531-2405', 2, '08:00 AM', '05:00 PM');