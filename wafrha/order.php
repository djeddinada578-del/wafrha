<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/loyalty_points.php';
require_once __DIR__ . '/includes/csrf.php';
if (!function_exists('applyLoyaltyDiscount')) {
    function applyLoyaltyDiscount($user_id, $order_total) {
        return [
            'discount_applied' => false,
            'discount_amount' => 0,
            'new_total' => $order_total
        ];
    }
}

requireLogin();
if (!isBuyer()) {
    header('Location: ' . SITE_URL . '/index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        header('Location: products.php?error=invalid_token');
        exit;
    }
    $product_id = $_POST['product_id'] ?? 0;
    $quantity = intval($_POST['quantity'] ?? 1);
    
    $conn = getDBConnection();
    
    
    $stmt = $conn->prepare("SELECT * FROM products WHERE id = ? AND status = 'active'");
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $product = $stmt->get_result()->fetch_assoc();
    
    if (!$product) {
        header('Location: products.php?error=product_not_found');
        exit;
    }
    
    if ($quantity > $product['quantity']) {
        header('Location: product_details.php?id=' . $product_id . '&error=insufficient_quantity');
        exit;
    }
    
    if ($product['seller_id'] == $_SESSION['user_id']) {
        header('Location: product_details.php?id=' . $product_id . '&error=cannot_order_own_product');
        exit;
    }
    
    $total_price = $product['price'] * $quantity;
    $buyer_id = $_SESSION['user_id'];
    $seller_id = $product['seller_id'];
    
    
    $discount_info = applyLoyaltyDiscount($buyer_id, $total_price);
    $final_total = $discount_info['new_total'];
    $discount_applied = $discount_info['discount_applied'] ? $discount_info['discount_amount'] : 0;
    
    
    $points_earned = 0;
    
    
    $stmt = $conn->prepare("INSERT INTO orders (buyer_id, seller_id, product_id, quantity, total_price, discount_applied, points_earned) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("iiidddi", $buyer_id, $seller_id, $product_id, $quantity, $final_total, $discount_applied, $points_earned);
    
    if ($stmt->execute()) {
        $order_id = $conn->insert_id;
        
        
        $new_quantity = $product['quantity'] - $quantity;
        $stmt = $conn->prepare("UPDATE products SET quantity = ? WHERE id = ?");
        $stmt->bind_param("ii", $new_quantity, $product_id);
        $stmt->execute();
        
        
        
        
        $user_stmt = $conn->prepare("SELECT loyalty_points FROM users WHERE id = ?");
        $user_stmt->bind_param("i", $buyer_id);
        $user_stmt->execute();
        $updated_points = $user_stmt->get_result()->fetch_assoc()['loyalty_points'];
        $user_stmt->close();
        
        
        
        $seller_notif_stmt = $conn->prepare("INSERT INTO notifications (seller_id, product_id, buyer_id, type, order_id, message) VALUES (?, ?, ?, 'order_update', ?, ?)");
        $seller_message = "طلب جديد: " . $product['name'] . " (الكمية: " . $quantity . ")";
        $seller_notif_stmt->bind_param("iiis", $seller_id, $product_id, $buyer_id, $order_id, $seller_message);
        $seller_notif_stmt->execute();
        $seller_notif_stmt->close();
        
        
        $buyer_notif_stmt = $conn->prepare("INSERT INTO buyer_notifications (buyer_id, seller_id, product_id, type, order_id, message) VALUES (?, ?, ?, 'order_update', ?, ?)");
        $buyer_message = "تم تأكيد طلبك: " . $product['name'] . ( $discount_applied > 0 ? " (تم تطبيق خصم)" : "" );
        $buyer_notif_stmt->bind_param("iiis", $buyer_id, $seller_id, $product_id, $order_id, $buyer_message);
        $buyer_notif_stmt->execute();
        $buyer_notif_stmt->close();
        
        $success_message = $discount_applied > 0 ? 
            'order_placed_with_discount' : 
            'order_placed';
        
        header('Location: profile.php?success=' . $success_message);
    } else {
        header('Location: product_details.php?id=' . $product_id . '&error=order_failed');
    }
    
    $conn->close();
    exit;
}

header('Location: products.php');
exit;
?>

