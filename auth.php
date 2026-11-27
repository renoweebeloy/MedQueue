<?php
header("Content-Type: application/json; charset=utf-8");
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../patterns/CreationalPatterns.php';

$conn  = DatabaseSingleton::getInstance()->getConnection();
$input = json_decode(file_get_contents('php://input'), true);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_array($input)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Invalid request."]);
    exit;
}

$action = $input['action'] ?? '';

if ($action === 'login') {
    $email    = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';
    $remember = !empty($input['remember']);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        http_response_code(422);
        echo json_encode(["success" => false, "message" => "Valid email and password are required."]);
        exit;
    }

    $stmt = $conn->prepare("SELECT user_id, full_name, email, password_hash, role, oauth_provider FROM users WHERE email = ? LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        http_response_code(401);
        echo json_encode(["success" => false, "message" => "Invalid email or password."]);
        exit;
    }

    session_regenerate_id(true);
    $_SESSION['user_id']     = $user['user_id'];
    $_SESSION['full_name']   = $user['full_name'];
    $_SESSION['email']       = $user['email'];
    $_SESSION['role']        = $user['role'];
    $_SESSION['auth_method'] = strtoupper($user['oauth_provider']) . ' + Session';

    // Set PHP Cookies (Setting, Storing, Retrieving)
    setcookie("medqueue_last_login", date("M d, Y h:i A"), time() + (86400 * 30), "/");
    if ($remember) {
        setcookie("medqueue_remember_email", $user['email'], time() + (86400 * 30), "/");
    } else {
        setcookie("medqueue_remember_email", "", time() - 3600, "/");
    }

    http_response_code(200);
    echo json_encode(["success" => true, "message" => "Welcome, " . $user['full_name'] . "!"]);
    exit;
}

if ($action === 'register') {
    $fullName     = trim($input['full_name'] ?? '');
    $email        = trim($input['email'] ?? '');
    $phone        = trim($input['phone'] ?? '');
    $allowedRoles = ['admin', 'doctor', 'nurse', 'pharmacist', 'patient'];
    $role         = in_array($input['role'] ?? '', $allowedRoles, true) ? $input['role'] : 'patient';
    $password     = $input['password'] ?? '';

    if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
        http_response_code(422);
        echo json_encode(["success" => false, "message" => "Complete all fields (password min. 6 chars)."]);
        exit;
    }

    $check = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
    $check->bind_param("s", $email);
    $check->execute();
    if ($check->get_result()->num_rows > 0) {
        http_response_code(409);
        echo json_encode(["success" => false, "message" => "Email is already registered."]);
        exit;
    }

    $hash = password_hash($password, PASSWORD_BCRYPT);
    $stmt = $conn->prepare("INSERT INTO users (full_name, email, password_hash, role, phone, oauth_provider) VALUES (?, ?, ?, ?, ?, 'local')");
    $stmt->bind_param("sssss", $fullName, $email, $hash, $role, $phone);

    if ($stmt->execute()) {
        http_response_code(201);
        echo json_encode(["success" => true, "message" => "Account created! Please sign in."]);
    } else {
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Database error."]);
    }
    exit;
}

if ($action === 'set_branch_cookie') {
    $branch = trim($input['branch'] ?? 'Main Campus School Clinic');
    setcookie("medqueue_branch", $branch, time() + (86400 * 30), "/");
    echo json_encode(["success" => true, "message" => "Preferred clinic branch saved in PHP Cookie!"]);
    exit;
}

http_response_code(400);
echo json_encode(["success" => false, "message" => "Unknown action."]);
?>