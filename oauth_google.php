<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../patterns/CreationalPatterns.php';

$conn = DatabaseSingleton::getInstance()->getConnection();

// CASE 1: Live Google OAuth 2.0 kung gi-configure na ang GOOGLE_CLIENT_ID sa config.php
if (GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_SECRET !== '') {
    if (!isset($_GET['code'])) {
        $authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id'     => GOOGLE_CLIENT_ID,
            'redirect_uri'  => GOOGLE_REDIRECT_URI,
            'response_type' => 'code',
            'scope'         => 'openid email profile',
            'prompt'        => 'select_account'
        ]);
        header("Location: $authUrl");
        exit();
    }

    // Exchange authorization code for access token
    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_POSTFIELDS     => http_build_query([
            'code'          => $_GET['code'],
            'client_id'     => GOOGLE_CLIENT_ID,
            'client_secret' => GOOGLE_CLIENT_SECRET,
            'redirect_uri'  => GOOGLE_REDIRECT_URI,
            'grant_type'    => 'authorization_code'
        ])
    ]);
    $tokenData = json_decode(curl_exec($ch), true);
    curl_close($ch);

    if (!empty($tokenData['access_token'])) {
        $ch = curl_init('https://www.googleapis.com/oauth2/v2/userinfo');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $tokenData['access_token']]
        ]);
        $profile = json_decode(curl_exec($ch), true);
        curl_close($ch);

        $email = $profile['email'] ?? 'google.user@medqueue.local';
        $name  = $profile['name'] ?? 'Google Authenticated User';
    } else {
        header("Location: ../login.php?error=oauth_failed");
        exit();
    }
} else {
    // CASE 2: Local OAuth 2.0 Sandbox Mode (para ma-demo sa defense bisan offline)
    $email = 'dr.oauth@medqueue.local';
    $name  = 'Dr. Elena Cruz (Google OAuth)';
}

// Check or auto-provision OAuth user sa database
$stmt = $conn->prepare("SELECT user_id, full_name, email, role FROM users WHERE email = ? LIMIT 1");
$stmt->bind_param("s", $email);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    $dummyHash = password_hash(bin2hex(random_bytes(12)), PASSWORD_BCRYPT);
    $role = 'nurse';
    $ins = $conn->prepare("INSERT INTO users (full_name, email, password_hash, role, oauth_provider) VALUES (?, ?, ?, ?, 'google_oauth')");
    $ins->bind_param("ssss", $name, $email, $dummyHash, $role);
    $ins->execute();
    $user = ['user_id' => $conn->insert_id, 'full_name' => $name, 'email' => $email, 'role' => $role];
}

session_regenerate_id(true);
$_SESSION['user_id']     = $user['user_id'];
$_SESSION['full_name']   = $user['full_name'];
$_SESSION['email']       = $user['email'];
$_SESSION['role']        = $user['role'];
$_SESSION['auth_method'] = 'Google OAuth 2.0 + Session';

setcookie("medqueue_last_login", date("M d, Y h:i A"), time() + (86400 * 30), "/");
header("Location: ../dashboard.php");
exit();
?>