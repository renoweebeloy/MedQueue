<?php
require_once __DIR__ . '/middleware.php';
require_once __DIR__ . '/../patterns/BehavioralObservers.php';

$actor  = requireApiAuth();
$conn   = DatabaseSingleton::getInstance()->getConnection();
$method = $_SERVER['REQUEST_METHOD'];
$id     = isset($_GET['id']) ? (int)$_GET['id'] : null;

$subject = new AppointmentQueueSubject();
$subject->attach(new ReminderNotificationObserver());
$subject->attach(new DatabaseAuditObserver());

switch ($method) {
    case 'GET':
        requirePermission('view_queue');
        if ($id) {
            $stmt = $conn->prepare("SELECT * FROM appointments WHERE appointment_id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            http_response_code($row ? 200 : 404);
            echo json_encode(["success" => (bool)$row, "data" => $row]);
        } else {
            $res  = $conn->query("SELECT * FROM appointments ORDER BY appointment_id DESC");
            $rows = $res->fetch_all(MYSQLI_ASSOC);

            // Privacy rule: Kung patient ang nagtan-aw, itago ang tunga sa phone number
            if (($_SESSION['role'] ?? '') === 'patient') {
                foreach ($rows as &$r) {
                    $p = $r['patient_phone'];
                    $r['patient_phone'] = strlen($p) >= 7 ? substr($p, 0, 4) . '****' . substr($p, -3) : 'Protected';
                }
            }
            echo json_encode(["success" => true, "data" => $rows]);
        }
        break;

    case 'POST':
        requirePermission('book_appointment');
        $in    = json_decode(file_get_contents('php://input'), true) ?? [];
        $name  = trim($in['patient_name'] ?? '');
        $phone = trim($in['patient_phone'] ?? '');
        $email = trim($in['patient_email'] ?? '');
        $dept  = trim($in['department'] ?? '');
        $date  = trim($in['appointment_date'] ?? date('Y-m-d'));
        $notes = trim($in['notes'] ?? '');

        if ($name === '' || $phone === '' || $dept === '') {
            http_response_code(422);
            echo json_encode(["success" => false, "message" => "Patient name, phone, and department are required."]);
            exit;
        }

        $maxRes  = $conn->query("SELECT COALESCE(MAX(appointment_id), 0) + 1 AS next_id FROM appointments");
        $nextNum = (int)($maxRes->fetch_assoc()['next_id'] ?? 1);
        $queueNo = 'MQ-' . str_pad((string)$nextNum, 3, '0', STR_PAD_LEFT);
        $status  = 'Waiting';

        $stmt = $conn->prepare("INSERT INTO appointments (queue_number, patient_name, patient_phone, patient_email, department, appointment_date, status, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssssss", $queueNo, $name, $phone, $email, $dept, $date, $status, $notes);

        if ($stmt->execute()) {
            $subject->notify([
                'queue_number'  => $queueNo,
                'patient_name'  => $name,
                'patient_phone' => $phone,
                'department'    => $dept,
                'status'        => $status
            ], 'APPOINTMENT_CREATED', $actor);

            http_response_code(201);
            echo json_encode(["success" => true, "message" => "Appointment booked! Queue Number: $queueNo"]);
        } else {
            http_response_code(500);
            echo json_encode(["success" => false, "message" => "Database error."]);
        }
        break;

    case 'PUT':
        requirePermission('manage_queue');
        if (!$id) { http_response_code(400); echo json_encode(["success" => false, "message" => "ID required."]); exit; }
        $in     = json_decode(file_get_contents('php://input'), true) ?? [];
        $status = trim($in['status'] ?? 'Waiting');
        $notes  = trim($in['notes'] ?? '');

        $stmt = $conn->prepare("UPDATE appointments SET status = ?, notes = ? WHERE appointment_id = ?");
        $stmt->bind_param("ssi", $status, $notes, $id);

        if ($stmt->execute()) {
            $fetch = $conn->prepare("SELECT * FROM appointments WHERE appointment_id = ?");
            $fetch->bind_param("i", $id);
            $fetch->execute();
            if ($app = $fetch->get_result()->fetch_assoc()) {
                $subject->notify($app, 'QUEUE_STATUS_UPDATED', $actor);
            }
            echo json_encode(["success" => true, "message" => "Status updated & SMS Reminder dispatched!"]);
        } else {
            http_response_code(500);
            echo json_encode(["success" => false, "message" => "Update failed."]);
        }
        break;

    case 'DELETE':
        requirePermission('delete_queue');
        if (!$id) { http_response_code(400); echo json_encode(["success" => false, "message" => "ID required."]); exit; }
        $stmt = $conn->prepare("DELETE FROM appointments WHERE appointment_id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        echo json_encode(["success" => true, "message" => "Appointment deleted."]);
        break;

    default:
        http_response_code(405);
        echo json_encode(["success" => false, "message" => "Method not allowed."]);
}
?>