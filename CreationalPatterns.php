<?php
require_once __DIR__ . '/../config/config.php';

// CREATIONAL PATTERN 1: SINGLETON
class DatabaseSingleton {
    private static ?DatabaseSingleton $instance = null;
    private mysqli $conn;

    private function __construct() {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        try {
            $port = defined('DB_PORT') ? DB_PORT : 3306;
            $this->conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, $port);
            $this->conn->set_charset("utf8mb4");
        } catch (Throwable $e) {
            http_response_code(500);
            die(json_encode(["success" => false, "message" => "Database Error: " . $e->getMessage()]));
        }
    }

    public static function getInstance(): DatabaseSingleton {
        if (self::$instance === null) {
            self::$instance = new DatabaseSingleton();
        }
        return self::$instance;
    }

    public function getConnection(): mysqli {
        return $this->conn;
    }
}

// CREATIONAL PATTERN 2: FACTORY METHOD (5 Distinct Clinic Roles)
interface UserRoleProfile {
    public function getRoleBadge(): string;
    public function getDashboardSubtitle(): string;
    public function getDefaultTab(): string;
    public function getPermissions(): array;
}

class AdminRoleProfile implements UserRoleProfile {
    public function getRoleBadge(): string {
        return '<span class="badge bg-danger">Clinic Administrator</span>';
    }
    public function getDashboardSubtitle(): string {
        return 'Full System Control: Queue, EMR, Pharmacy, Clinic Map & Observer Audit Logs';
    }
    public function getDefaultTab(): string {
        return 'tabQueue';
    }
    public function getPermissions(): array {
        return [
            'view_queue', 'book_appointment', 'manage_queue', 'delete_queue',
            'view_emr', 'add_emr', 'delete_emr',
            'view_pharmacy', 'manage_pharmacy', 'drug_lookup', 'delete_pharmacy',
            'view_map', 'manage_map', 'view_logs'
        ];
    }
}

class DoctorRoleProfile implements UserRoleProfile {
    public function getRoleBadge(): string {
        return '<span class="badge bg-primary">Attending Doctor</span>';
    }
    public function getDashboardSubtitle(): string {
        return 'Physician Workspace: Patient Consultations, Clinical Diagnosis, Rx & Drug Reference API';
    }
    public function getDefaultTab(): string {
        return 'tabEmr';
    }
    public function getPermissions(): array {
        return [
            'view_queue', 'manage_queue',
            'view_emr', 'add_emr',
            'view_pharmacy', 'drug_lookup',
            'view_map'
        ];
    }
}

class NurseRoleProfile implements UserRoleProfile {
    public function getRoleBadge(): string {
        return '<span class="badge bg-info text-dark">Triage Nurse</span>';
    }
    public function getDashboardSubtitle(): string {
        return 'Nursing & Triage Desk: Outpatient Queueing, Walk-in Booking & Vital Signs Intake';
    }
    public function getDefaultTab(): string {
        return 'tabQueue';
    }
    public function getPermissions(): array {
        return [
            'view_queue', 'book_appointment', 'manage_queue',
            'view_emr', 'add_emr',
            'view_pharmacy', 'view_map'
        ];
    }
}

class PharmacistRoleProfile implements UserRoleProfile {
    public function getRoleBadge(): string {
        return '<span class="badge bg-warning text-dark">Clinic Pharmacist</span>';
    }
    public function getDashboardSubtitle(): string {
        return 'Pharmacy Workspace: Medicine Stock Inventory, Dispensing, OpenFDA Lookup & Rx Verification';
    }
    public function getDefaultTab(): string {
        return 'tabPharmacy';
    }
    public function getPermissions(): array {
        return [
            'view_emr',
            'view_pharmacy', 'manage_pharmacy', 'drug_lookup',
            'view_map'
        ];
    }
}

class PatientRoleProfile implements UserRoleProfile {
    public function getRoleBadge(): string {
        return '<span class="badge bg-success">Outpatient / Student</span>';
    }
    public function getDashboardSubtitle(): string {
        return 'Patient Portal: Online Appointment Booking, Live Queue Monitor & Clinic Locator Map';
    }
    public function getDefaultTab(): string {
        return 'tabQueue';
    }
    public function getPermissions(): array {
        return ['view_queue', 'book_appointment', 'view_map'];
    }
}

class UserRoleFactory {
    public static function createProfile(string $role): UserRoleProfile {
        return match (strtolower($role)) {
            'admin'      => new AdminRoleProfile(),
            'doctor'     => new DoctorRoleProfile(),
            'nurse'      => new NurseRoleProfile(),
            'pharmacist' => new PharmacistRoleProfile(),
            default      => new PatientRoleProfile(),
        };
    }
}
?>