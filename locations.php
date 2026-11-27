<?php
require_once __DIR__ . '/middleware.php';
require_once __DIR__ . '/../patterns/StructuralAdapters.php';

requireApiAuth();
$conn   = DatabaseSingleton::getInstance()->getConnection();
$method = $_SERVER['REQUEST_METHOD'];
$id     = isset($_GET['id']) ? (int)$_GET['id'] : null;

switch ($method) {
    case 'GET':
        requirePermission('view_map');
        $res = $conn->query("SELECT * FROM clinic_locations ORDER BY location_id DESC");
        echo json_encode(["success" => true, "data" => $res->fetch_all(MYSQLI_ASSOC)]);
        break;

    case 'POST':
        requirePermission('manage_map');
        $in      = json_decode(file_get_contents('php://input'), true) ?? [];
        $name    = trim($in['facility_name'] ?? '');
        $type    = in_array($in['facility_type'] ?? '', ['School Clinic', 'RHU', 'Partner Pharmacy']) ? $in['facility_type'] : 'RHU';
        $address = trim($in['address'] ?? '');
        $contact = trim($in['contact_number'] ?? '');
        $lat     = isset($in['latitude']) && $in['latitude'] !== '' ? (float)$in['latitude'] : null;
        $lng     = isset($in['longitude']) && $in['longitude'] !== '' ? (float)$in['longitude'] : null;

        if ($name === '' || $address === '') {
            http_response_code(422);
            echo json_encode(["success" => false, "message" => "Facility name and address are required."]);
            exit;
        }

        if ($lat === null || $lng === null) {
            $geo = (new ClinicMapAdapter())->geocodeAddress($address);
            $lat = $geo['latitude'];
            $lng = $geo['longitude'];
        }

        $stmt = $conn->prepare("INSERT INTO clinic_locations (facility_name, facility_type, address, latitude, longitude, contact_number) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssdds", $name, $type, $address, $lat, $lng, $contact);
        $stmt->execute();

        http_response_code(201);
        echo json_encode(["success" => true, "message" => "Facility pinned on Map API!"]);
        break;

    case 'DELETE':
        requirePermission('manage_map');
        if (!$id) { http_response_code(400); exit; }
        $stmt = $conn->prepare("DELETE FROM clinic_locations WHERE location_id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        echo json_encode(["success" => true, "message" => "Facility removed from map."]);
        break;

    default:
        http_response_code(405);
        echo json_encode(["success" => false, "message" => "Method not allowed."]);
}
?>