<?php
require_once __DIR__ . "/config/config.php";
require_once __DIR__ . '/includes/csrf.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'يجب تسجيل الدخول أولاً']);
    exit;
}

if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
    echo json_encode(['success' => false, 'message' => 'رمز الأمان غير صالح']);
    exit;
}

if (isset($_POST['product_id'], $_POST['quantity'])) {
    $product_id = (int)$_POST['product_id'];
    $quantity = (int)$_POST['quantity'];
    $buy_now = isset($_POST['buy_now']) && $_POST['buy_now'] == '1';
    
    if ($quantity < 1) {
        $quantity = 1;
    }
    
    
    $conn = getDBConnection();
    $stmt = $conn->prepare("SELECT * FROM products WHERE id = ? AND status = 'active' AND (expiry_date IS NULL OR expiry_date >= CURDATE())");
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $product = $result->fetch_assoc();
    $stmt->close();
    $conn->close();
    
    if (!$product) {
        echo json_encode(['success' => false, 'message' => 'المنتج غير موجود']);
        exit;
    }
    
    if ($quantity > $product['quantity']) {
        echo json_encode(['success' => false, 'message' => 'الكمية المطلوبة غير متوفرة']);
        exit;
    }
    
    $cart_key = $buy_now ? 'buy_now_cart' : 'cart';
    
    if (!isset($_SESSION[$cart_key])) {
        $_SESSION[$cart_key] = [];
    }
    
    
    if (isset($_SESSION[$cart_key][$product_id])) {
        
        $new_quantity = $_SESSION[$cart_key][$product_id]['quantity'] + $quantity;
        if ($new_quantity > $product['quantity']) {
            echo json_encode(['success' => false, 'message' => 'الكمية المتاحة غير كافية']);
            exit;
        }
        $_SESSION[$cart_key][$product_id]['quantity'] = $new_quantity;
    } else {
        
        
        $img = '';
        if (!empty($product['image'])) {
            $img = $product['image'];
        } else {
            $img = 'placeholder.png';
        }
        $_SESSION[$cart_key][$product_id] = [
            'name' => $product['name'],
            'price' => $product['price'],
            'quantity' => $quantity,
            'image' => $img
        ];
    }
    
    $message = $buy_now ? 'تم إعداد المنتج للشراء' : 'تم إضافة المنتج إلى السلة بنجاح';
    echo json_encode([
        'success' => true, 
        'message' => $message,
        'cart_count' => count($_SESSION[$cart_key])
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'بيانات غير صحيحة']);
}
exit;
