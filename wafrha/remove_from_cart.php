<?php
require_once __DIR__ . "/config/config.php";

header('Content-Type: application/json');

if (isset($_POST['product_id'])) {
    $product_id = (int)$_POST['product_id'];
    
    if (isset($_SESSION['cart'][$product_id])) {
        unset($_SESSION['cart'][$product_id]);
        echo json_encode(['success' => true, 'message' => 'تم حذف المنتج بنجاح']);
    } else {
        echo json_encode(['success' => false, 'message' => 'المنتج غير موجود في السلة']);
    }
} elseif (isset($_GET['id'])) {
    
    $product_id = (int)$_GET['id'];
    
    if (isset($_SESSION['cart'][$product_id])) {
        unset($_SESSION['cart'][$product_id]);
    }
    
    header('Location: ' . SITE_URL . '/cart.php');
    exit;
} else {
    echo json_encode(['success' => false, 'message' => 'بيانات غير صحيحة']);
}
exit;
?>

