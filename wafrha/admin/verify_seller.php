<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/csrf.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'رمز الأمان غير صالح. يرجى المحاولة مرة أخرى.';
        header('Location: dashboard.php');
        exit;
    }
    $seller_id = intval($_POST['seller_id'] ?? 0);
    
    $conn = getDBConnection();
    $stmt = $conn->prepare("UPDATE users SET seller_verified = 1 WHERE id = ? AND role = 'seller'");
    $stmt->bind_param("i", $seller_id);
    $stmt->execute();
    $conn->close();
    
    header('Location: dashboard.php?success=seller_verified');
    exit;
}

header('Location: dashboard.php');
exit;
?>


