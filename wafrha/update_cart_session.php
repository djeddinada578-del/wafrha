<?php
require_once __DIR__ . "/config/config.php";

header('Content-Type: application/json');

if (isset($_POST['product_id'], $_POST['quantity'])) {
    $product_id = (int)$_POST['product_id'];
    $quantity = (int)$_POST['quantity'];
    
    if ($quantity < 1) {
        $quantity = 1;
    }
    
    if (isset($_SESSION['cart'][$product_id])) {
        $_SESSION['cart'][$product_id]['quantity'] = $quantity;
        echo json_encode(['success' => true, 'message' => 'تم تحديث الكمية بنجاح']);
    } else {
        echo json_encode(['success' => false, 'message' => 'المنتج غير موجود في السلة']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'بيانات غير صحيحة']);
}
exit;
?>

