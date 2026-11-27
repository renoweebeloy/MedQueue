<?php
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, X-API-KEY, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../patterns/CreationalPatterns.php';

function requireApiAuth(): string {
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $providedKey = $_SERVER['HTTP_X_API_KEY']
        ?? ($headers['X-API-KEY'] ?? ($headers['x-api-key'] ?? ($_GET['api_key'] ?? '')));

    $validApiKey = is_string($providedKey) && hash_equals(MEDQUEUE_API_KEY, $providedKey);
    $hasSession  = isset($_SESSION['user_id']);

    if (!$validApiKey) {
        http_response_code(401);
        echo json_encode([
            "success" => false,
            "message" => "Unauthorized: Missing or invalid X-API-KEY header."
        ]);
        exit;
    }

    return $hasSession ? ($_SESSION['full_name'] ?? 'Clinic Staff') : 'Authorized API Client';
}

function requirePermission(string $permission): void {
    // Kung naay active browser session, i-check ang role rules sa UserRoleFactory
    if (isset($_SESSION['role'])) {
        $profile = UserRoleFactory::createProfile($_SESSION['role']);
        if (!in_array($permission, $profile->getPermissions(), true)) {
            http_response_code(403);
            echo json_encode([
                "success" => false,
                "message" => "Forbidden: Your role (" . strtoupper($_SESSION['role']) . ") cannot perform this action."
            ]);
            exit;
        }
    }
}
?>