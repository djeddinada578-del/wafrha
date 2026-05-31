<?php
require_once __DIR__ . '/../config/config.php';
requireSeller();

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: dashboard.php?error=invalid_id');
    exit;
}

$product_id = intval($_GET['id']);
$user_id = $_SESSION['user_id'];

$conn = getDBConnection();

$stmt = $conn->prepare("DELETE FROM products WHERE id = ? AND seller_id = ?");
$stmt->bind_param("ii", $product_id, $user_id);
$stmt->execute();
$stmt->close();
$conn->close();

header('Location: dashboard.php?success=product_deleted');
exit;
