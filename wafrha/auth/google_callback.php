<?php
require_once __DIR__ . '/../config/config.php';

if (!isset($_GET['code'])) {
    header('Location: login.php?error=google_auth_failed');
    exit;
}

$code = $_GET['code'];


$token_url = "https:
$token_data = [
    'code' => $code,
    'client_id' => GOOGLE_CLIENT_ID,
    'client_secret' => GOOGLE_CLIENT_SECRET,
    'redirect_uri' => GOOGLE_REDIRECT_URI,
    'grant_type' => 'authorization_code',
];

$ch = curl_init($token_url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($token_data));
$response = curl_exec($ch);
curl_close($ch);

$token = json_decode($response, true);

if (!isset($token['access_token'])) {
    header('Location: login.php?error=google_token_failed');
    exit;
}


$user_info_url = "https:
$user_info = json_decode(file_get_contents($user_info_url), true);

if (!$user_info || !isset($user_info['email'])) {
    header('Location: login.php?error=google_user_info_failed');
    exit;
}

$conn = getDBConnection();
$google_id = $user_info['id'];
$email = $user_info['email'];
$first_name = $user_info['given_name'] ?? '';
$last_name = $user_info['family_name'] ?? '';


$stmt = $conn->prepare("SELECT id, first_name, last_name, email, role, seller_verified FROM users WHERE google_id = ? OR email = ?");
$stmt->bind_param("ss", $google_id, $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    
    $user = $result->fetch_assoc();
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_name'] = $user['first_name'] . ' ' . $user['last_name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['seller_verified'] = $user['seller_verified'];
} else {
    
    $role = 'buyer';
    $stmt = $conn->prepare("INSERT INTO users (first_name, last_name, email, google_id, role) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("sssss", $first_name, $last_name, $email, $google_id, $role);
    $stmt->execute();
    
    $user_id = $conn->insert_id;
    $_SESSION['user_id'] = $user_id;
    $_SESSION['user_name'] = $first_name . ' ' . $last_name;
    $_SESSION['user_email'] = $email;
    $_SESSION['user_role'] = $role;
    $_SESSION['seller_verified'] = 0;
}

$conn->close();
header('Location: ' . SITE_URL . '/index.php');
exit;
?>


