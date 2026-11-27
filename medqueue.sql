CREATE DATABASE IF NOT EXISTS `medqueue` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `medqueue`;

DROP TABLE IF EXISTS `audit_logs`;
DROP TABLE IF EXISTS `clinic_locations`;
DROP TABLE IF EXISTS `medicines`;
DROP TABLE IF EXISTS `medical_records`;
DROP TABLE IF EXISTS `appointments`;
DROP TABLE IF EXISTS `users`;

-- 1. USERS TABLE (Standard Auth + Google OAuth)
CREATE TABLE `users` (
  `user_id` INT NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(150) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'staff', 'patient') NOT NULL DEFAULT 'staff',
  `phone` VARCHAR(30) DEFAULT NULL,
  `oauth_provider` VARCHAR(50) NOT NULL DEFAULT 'local',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 2. APPOINTMENTS & QUEUE TABLE
CREATE TABLE `appointments` (
  `appointment_id` INT NOT NULL AUTO_INCREMENT,
  `queue_number` VARCHAR(20) NOT NULL,
  `patient_name` VARCHAR(150) NOT NULL,
  `patient_phone` VARCHAR(30) NOT NULL,
  `patient_email` VARCHAR(150) DEFAULT NULL,
  `department` VARCHAR(100) NOT NULL,
  `appointment_date` DATE NOT NULL,
  `status` ENUM('Waiting', 'In Consultation', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Waiting',
  `notes` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`appointment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 3. ELECTRONIC MEDICAL RECORDS (EMR) TABLE
CREATE TABLE `medical_records` (
  `record_id` INT NOT NULL AUTO_INCREMENT,
  `patient_name` VARCHAR(150) NOT NULL,
  `age_gender` VARCHAR(50) NOT NULL,
  `chief_complaint` TEXT NOT NULL,
  `vital_signs` VARCHAR(150) NOT NULL,
  `diagnosis` TEXT NOT NULL,
  `prescription` TEXT NOT NULL,
  `attending_staff` VARCHAR(150) NOT NULL,
  `visit_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`record_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 4. PHARMACY INVENTORY TABLE
CREATE TABLE `medicines` (
  `medicine_id` INT NOT NULL AUTO_INCREMENT,
  `generic_name` VARCHAR(150) NOT NULL,
  `brand_name` VARCHAR(150) NOT NULL,
  `category` VARCHAR(100) NOT NULL,
  `stock_qty` INT NOT NULL DEFAULT 0,
  `unit` VARCHAR(50) NOT NULL DEFAULT 'Tablets',
  `expiry_date` DATE NOT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`medicine_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 5. CLINIC & RHU LOCATIONS TABLE (Para sa Map API)
CREATE TABLE `clinic_locations` (
  `location_id` INT NOT NULL AUTO_INCREMENT,
  `facility_name` VARCHAR(150) NOT NULL,
  `facility_type` ENUM('School Clinic', 'RHU', 'Partner Pharmacy') NOT NULL DEFAULT 'RHU',
  `address` VARCHAR(255) NOT NULL,
  `latitude` DECIMAL(10, 7) NOT NULL,
  `longitude` DECIMAL(10, 7) NOT NULL,
  `contact_number` VARCHAR(40) DEFAULT NULL,
  `status` ENUM('Open', 'Closed') NOT NULL DEFAULT 'Open',
  PRIMARY KEY (`location_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 6. AUDIT & SMS NOTIFICATION LOGS (Behavioral Observer Output)
CREATE TABLE `audit_logs` (
  `log_id` INT NOT NULL AUTO_INCREMENT,
  `event_type` VARCHAR(80) NOT NULL,
  `description` TEXT NOT NULL,
  `triggered_by` VARCHAR(150) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- SAMPLE DATA (Default Password: password)
INSERT INTO `users` (`full_name`, `email`, `password_hash`, `role`, `phone`, `oauth_provider`) VALUES
('Dr. Maria Santos', 'admin@medqueue.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', '09171234567', 'local'),
('Nurse Juan Dela Cruz', 'nurse@medqueue.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'staff', '09187654321', 'local');

INSERT INTO `appointments` (`queue_number`, `patient_name`, `patient_phone`, `patient_email`, `department`, `appointment_date`, `status`, `notes`) VALUES
('MQ-001', 'Carlo Mendoza', '09191112222', 'carlo@student.edu.ph', 'General Consultation', CURDATE(), 'In Consultation', 'Fever and headache for 2 days'),
('MQ-002', 'Alyssa Reyes', '09203334444', 'alyssa@student.edu.ph', 'Dental Checkup', CURDATE(), 'Waiting', 'Routine oral checkup');

INSERT INTO `medical_records` (`patient_name`, `age_gender`, `chief_complaint`, `vital_signs`, `diagnosis`, `prescription`, `attending_staff`) VALUES
('Carlo Mendoza', '20 / Male', 'Fever and mild cough', 'BP: 110/70 | Temp: 38.2°C', 'Acute Viral Upper Respiratory Infection', 'Paracetamol 500mg every 6 hrs as needed', 'Dr. Maria Santos');

INSERT INTO `medicines` (`generic_name`, `brand_name`, `category`, `stock_qty`, `unit`, `expiry_date`) VALUES
('Paracetamol', 'Biogesic 500mg', 'Analgesic / Antipyretic', 250, 'Tablets', '2027-08-15'),
('Amoxicillin', 'Amoxil 500mg', 'Antibiotic', 18, 'Capsules', '2027-03-10'),
('Cetirizine', 'Alnix 10mg', 'Antihistamine', 120, 'Tablets', '2027-11-20');

INSERT INTO `clinic_locations` (`facility_name`, `facility_type`, `address`, `latitude`, `longitude`, `contact_number`, `status`) VALUES
('Main Campus School Clinic', 'School Clinic', 'University Main Campus, Mati City, Davao Oriental', 6.9317000, 126.2546000, '(087) 388-3195', 'Open'),
('City Rural Health Unit (RHU)', 'RHU', 'Poblacion Central, Mati City, Davao Oriental', 6.9551000, 126.2166000, '0917-555-0102', 'Open'),
('MedQueue Partner Pharmacy', 'Partner Pharmacy', 'Rizal Street, Mati City, Davao Oriental', 6.9522000, 126.2194000, '0918-555-0199', 'Open');