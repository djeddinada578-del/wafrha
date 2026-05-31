<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/csrf.php';
header('Content-Type: application/json');
if (!isLoggedIn() || !isBuyer()) {
    echo json_encode(['success'=>false,'message'=>'يجب تسجيل الدخول كمشتري']);
    exit;
}

if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
    echo json_encode(['success'=>false,'message'=>'رمز الأمان غير صالح']);
    exit;
}
$product_id = intval($_POST['product_id'] ?? 0);
$user_id = $_SESSION['user_id'];
if ($product_id <= 0) {
    echo json_encode(['success'=>false,'message'=>'منتج غير صالح']);
    exit;
}

$conn = getDBConnection();
$conn->query("CREATE TABLE IF NOT EXISTS favorites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    product_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_fav (user_id, product_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$pchk = $conn->prepare("SELECT id FROM products WHERE id = ? AND status = 'active' AND (expiry_date IS NULL OR expiry_date >= CURDATE()) LIMIT 1");
$pchk->bind_param("i", $product_id);
$pchk->execute();
$pres = $pchk->get_result()->fetch_assoc();
$pchk->close();
if (!$pres) {
    echo json_encode(['success'=>false,'message'=>'لا يمكن إضافة منتج منتهي/غير متاح']);
    exit;
}

$stmt = $conn->prepare("INSERT IGNORE INTO favorites (user_id, product_id) VALUES (?, ?)");
$stmt->bind_param("ii", $user_id, $product_id);
$ok = $stmt->execute();
$stmt->close();
$conn->close();
echo json_encode(['success'=>$ok]);
