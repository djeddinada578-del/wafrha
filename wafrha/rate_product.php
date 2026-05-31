<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/csrf.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        header('Location: product_details.php?id=' . intval($_POST['product_id'] ?? 0) . '&error=invalid_token');
        exit;
    }
    $product_id = intval($_POST['product_id'] ?? 0);
    $rating = intval($_POST['rating'] ?? 0);
    $comment = isset($_POST['comment']) ? trim($_POST['comment']) : '';
    
    if ($comment === '' || strlen(trim($comment)) === 0) {
        header('Location: product_details.php?id=' . $product_id . '&error=empty_comment');
        exit;
    }
    
    error_log("Rating submission - Product ID: $product_id, Rating: $rating, Comment: '$comment'");
    $buyer_id = $_SESSION['user_id'];
    
    if ($rating > 0 && ($rating < 1 || $rating > 5)) {
        header('Location: product_details.php?id=' . $product_id . '&error=invalid_rating');
        exit;
    }
    $conn = getDBConnection();
    
    $prod_stmt = $conn->prepare("SELECT seller_id FROM products WHERE id = ?");
    if (!$prod_stmt) {
        error_log('rate_product.php: prepare failed (prod_stmt) - ' . $conn->error);
        header('Location: product_details.php?id=' . $product_id . '&error=db');
        exit;
    }
    $prod_stmt->bind_param("i", $product_id);
    $prod_stmt->execute();
    $prod = $prod_stmt->get_result()->fetch_assoc();
    $prod_stmt->close();
    if (!$prod) {
        header('Location: products.php');
        exit;
    }
    $seller_id = $prod['seller_id'];
    $rating_id = null;
    
    if ($rating > 0) {
        
        $dup_stmt = $conn->prepare("SELECT id FROM ratings WHERE buyer_id = ? AND product_id = ? AND rating = ? AND comment = ? AND created_at >= (NOW() - INTERVAL 10 SECOND)");
        $dup_stmt->bind_param("iiis", $buyer_id, $product_id, $rating, $comment);
        $dup_stmt->execute();
        $dup_stmt->store_result();
        if ($dup_stmt->num_rows > 0) {
            $dup_stmt->close();
            header('Location: product_details.php?id=' . $product_id . '&error=duplicate_review');
            exit;
        }
        $dup_stmt->close();
        $stmt = $conn->prepare("INSERT INTO ratings (buyer_id, product_id, rating, comment) VALUES (?, ?, ?, ?)");
        if (!$stmt) {
            error_log('rate_product.php: prepare failed (insert rating) - ' . $conn->error);
            header('Location: product_details.php?id=' . $product_id . '&error=db');
            exit;
        }
        $stmt->bind_param("iiis", $buyer_id, $product_id, $rating, $comment);
        $stmt->execute();
        $stmt->close();
        $rating_id = $conn->insert_id;
    }
    $stars = $rating . '/5 ⭐';
    if (!empty($comment)) {
        $msg = 'عميل جديد قيّم منتجك: ' . $stars . ' وعلق: "' . substr($comment, 0, 50) . '..."';
    } else {
        $msg = 'عميل جديد قيّم منتجك: ' . $stars;
    }
    $notif_stmt = $conn->prepare("INSERT INTO notifications (seller_id, product_id, buyer_id, type, rating_id, message) VALUES (?, ?, ?, 'rating', ?, ?)");
    if ($notif_stmt) {
        $notif_stmt->bind_param("iiiis", $seller_id, $product_id, $buyer_id, $rating_id, $msg);
        $notif_stmt->execute();
        $notif_stmt->close();
        error_log("Notification created for seller_id: $seller_id, product_id: $product_id, message: $msg");
    } else {
        error_log('rate_product.php: prepare failed (notif) - ' . $conn->error);
    }
    
    error_log("Rating submission completed - Redirecting to: product_details.php?id=" . $product_id . "&success=rating_added");
    header('Location: product_details.php?id=' . $product_id . '&success=rating_added');
    exit;
}

header('Location: products.php');
exit;
