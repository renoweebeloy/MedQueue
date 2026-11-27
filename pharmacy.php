<?php
require_once __DIR__ . '/middleware.php';
require_once __DIR__ . '/../patterns/StructuralAdapters.php';

requireApiAuth();
$conn   = DatabaseSingleton::getInstance()->getConnection();
$method = $_SERVER['REQUEST_METHOD'];
$id     = isset($_GET['id']) ? (int)$_GET['id'] : null;

switch ($method) {
    case 'GET':
        if (isset($_GET['lookup'])) {
            requirePermission('drug_lookup');
            $adapter = new DrugReferenceAdapter();
            echo json_encode(["success" => true, "data" => $adapter->lookupMedicine(trim($_GET['lookup']))]);
            exit;
        }
        requirePermission('view_pharmacy');
        $res = $conn->query("SELECT * FROM medicines ORDER BY medicine_id DESC");
        echo json_encode(["success" => true, "data" => $res->fetch_all(MYSQLI_ASSOC)]);
        break;

    case 'POST':
        requirePermission('manage_pharmacy');
        $in       = json_decode(file_get_contents('php://input'), true) ?? [];
        $generic  = trim($in['generic_name'] ?? '');
        $brand    = trim($in['brand_name'] ?? '');
        $category = trim($in['category'] ?? '');
        $qty      = max(0, (int)($in['stock_qty'] ?? 0));
        $unit     = trim($in['unit'] ?? 'Tablets');
        $expiry   = trim($in['expiry_date'] ?? date('Y-m-d', strtotime('+1 year')));

        if ($generic === '' || $brand === '') {
            http_response_code(422);
            echo json_encode(["success" => false, "message" => "Generic and brand names are required."]);
            exit;
        }

        $stmt = $conn->prepare("INSERT INTO medicines (generic_name, brand_name, category, stock_qty, unit, expiry_date) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssiss", $generic, $brand, $category, $qty, $unit, $expiry);
        $stmt->execute();
        http_response_code(201);
        echo json_encode(["success" => true, "message" => "Medicine added to inventory."]);
        break;

    case 'PUT':
        requirePermission('manage_pharmacy');
        if (!$id) { http_response_code(400); exit; }
        $in  = json_decode(file_get_contents('php://input'), true) ?? [];
        $qty = max(0, (int)($in['stock_qty'] ?? 0));

        $stmt = $conn->prepare("UPDATE medicines SET stock_qty = ? WHERE medicine_id = ?");
        $stmt->bind_param("ii", $qty, $id);
        $stmt->execute();
        echo json_encode(["success" => true, "message" => "Inventory stock updated to $qty."]);
        break;

    case 'DELETE':
        requirePermission('delete_pharmacy');
        if (!$id) { http_response_code(400); exit; }
        $stmt = $conn->prepare("DELETE FROM medicines WHERE medicine_id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        echo json_encode(["success" => true, "message" => "Medicine deleted."]);
        break;

    default:
        http_response_code(405);
        echo json_encode(["success" => false, "message" => "Method not allowed."]);
}
?>