<?php
require_once __DIR__ . '/middleware.php';

$actor  = requireApiAuth();
$conn   = DatabaseSingleton::getInstance()->getConnection();
$method = $_SERVER['REQUEST_METHOD'];
$id     = isset($_GET['id']) ? (int)$_GET['id'] : null;

switch ($method) {
    case 'GET':
        requirePermission('view_emr');
        $res = $conn->query("SELECT * FROM medical_records ORDER BY record_id DESC");
        echo json_encode(["success" => true, "data" => $res->fetch_all(MYSQLI_ASSOC)]);
        break;

    case 'POST':
        requirePermission('add_emr');
        $in        = json_decode(file_get_contents('php://input'), true) ?? [];
        $patient   = trim($in['patient_name'] ?? '');
        $ageGender = trim($in['age_gender'] ?? '');
        $complaint = trim($in['chief_complaint'] ?? '');
        $vitals    = trim($in['vital_signs'] ?? '');
        $diagnosis = trim($in['diagnosis'] ?? '');
        $rx        = trim($in['prescription'] ?? '');

        if ($patient === '' || $diagnosis === '') {
            http_response_code(422);
            echo json_encode(["success" => false, "message" => "Patient name and diagnosis are required."]);
            exit;
        }

        $stmt = $conn->prepare("INSERT INTO medical_records (patient_name, age_gender, chief_complaint, vital_signs, diagnosis, prescription, attending_staff) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssss", $patient, $ageGender, $complaint, $vitals, $diagnosis, $rx, $actor);
        $stmt->execute();
        http_response_code(201);
        echo json_encode(["success" => true, "message" => "Electronic Medical Record saved."]);
        break;

    case 'PUT':
        requirePermission('add_emr');
        if (!$id) { http_response_code(400); exit; }
        $in        = json_decode(file_get_contents('php://input'), true) ?? [];
        $diagnosis = trim($in['diagnosis'] ?? '');
        $rx        = trim($in['prescription'] ?? '');

        $stmt = $conn->prepare("UPDATE medical_records SET diagnosis = ?, prescription = ? WHERE record_id = ?");
        $stmt->bind_param("ssi", $diagnosis, $rx, $id);
        $stmt->execute();
        echo json_encode(["success" => true, "message" => "Medical record updated."]);
        break;

    case 'DELETE':
        requirePermission('delete_emr');
        if (!$id) { http_response_code(400); exit; }
        $stmt = $conn->prepare("DELETE FROM medical_records WHERE record_id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        echo json_encode(["success" => true, "message" => "Medical record deleted."]);
        break;

    default:
        http_response_code(405);
        echo json_encode(["success" => false, "message" => "Method not allowed."]);
}
?>