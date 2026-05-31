<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/csrf.php';
requireSeller();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        header('Location: product_details.php?id=' . intval($_POST['product_id'] ?? 0) . '&error=invalid_token');
        exit;
    }
    $rating_id = intval($_POST['rating_id'] ?? 0);
    $product_id = intval($_POST['product_id'] ?? 0);
    $reply = trim($_POST['reply'] ?? '');
    $seller_id = $_SESSION['user_id'];

    if ($rating_id && $reply && $seller_id) {
        $conn = getDBConnection();
        
        $stmt = $conn->prepare("SELECT r.id, r.buyer_id, r.product_id, p.name as product_name FROM ratings r JOIN products p ON r.product_id = p.id WHERE r.id = ? AND p.seller_id = ?");
        $stmt->bind_param("ii", $rating_id, $seller_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $rating = $result->fetch_assoc();
            $stmt->close();
            
            
            $check = $conn->prepare("SELECT id FROM rating_replies WHERE rating_id = ? AND is_buyer_comment = 0");
            $check->bind_param("i", $rating_id);
            $check->execute();
            if ($check->get_result()->num_rows == 0) {
                $ins = $conn->prepare("INSERT INTO rating_replies (rating_id, seller_id, reply, is_buyer_comment) VALUES (?, ?, ?, 0)");
                $ins->bind_param("iis", $rating_id, $seller_id, $reply);
                $ins->execute();
                $ins->close();
                
                
                $notif_msg = 'البائع رد على تقييمك للمنتج: ' . $rating['product_name'];
                
                
                $buyer_notif_stmt = $conn->prepare("INSERT INTO buyer_notifications (buyer_id, seller_id, product_id, type, rating_id, message) VALUES (?, ?, ?, 'seller_reply', ?, ?)");
                if ($buyer_notif_stmt) {
                    
                    $buyer_notif_stmt->bind_param("iiiis", $rating['buyer_id'], $seller_id, $rating['product_id'], $rating_id, $notif_msg);
                    $buyer_notif_stmt->execute();
                    $buyer_notif_stmt->close();
                    
                    
                    error_log("Seller reply notification sent - Buyer ID: " . $rating['buyer_id'] . ", Product: " . $rating['product_name'] . ", Message: " . $notif_msg);
                }
            }
            $check->close();
        } else {
            $stmt->close();
        }
        $conn->close();
    }
    header('Location: product_details.php?id=' . $product_id . '&reply=success');
    exit;
}
header('Location: products.php');
exit;
