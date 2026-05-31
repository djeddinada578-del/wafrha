<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/csrf.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        header('Location: product_details.php?id=' . intval($_POST['product_id'] ?? 0) . '&error=invalid_token');
        exit;
    }
    $rating_id = intval($_POST['rating_id'] ?? 0);
    $product_id = intval($_POST['product_id'] ?? 0);
    $user_id = $_SESSION['user_id'];
    error_log("Delete rating: POST received. rating_id=$rating_id, product_id=$product_id, user_id=$user_id");
    if (!$rating_id || !$product_id) {
        error_log("Delete rating: missing rating_id or product_id. rating_id=$rating_id, product_id=$product_id");
        header('Location: product_details.php?id=' . $product_id . '&error=invalid_params');
        exit;
    }
    $conn = getDBConnection();
    
    $stmt = $conn->prepare("
        SELECT r.id, r.buyer_id, r.product_id, p.seller_id, p.name as product_name
        FROM ratings r
        JOIN products p ON r.product_id = p.id
        WHERE r.id = ?
    ");
    $stmt->bind_param("i", $rating_id);
    $stmt->execute();
    $rating = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$rating) {
        error_log("Delete rating: rating not found. rating_id=$rating_id");
        $conn->close();
        header('Location: product_details.php?id=' . $product_id . '&error=rating_not_found');
        exit;
    }
    
    $is_buyer = ($rating['buyer_id'] == $user_id);
    $is_seller = ($rating['seller_id'] == $user_id);
    if (!$is_buyer && !$is_seller) {
        error_log("Delete rating: no permission. user_id=$user_id, buyer_id={$rating['buyer_id']}, seller_id={$rating['seller_id']}");
        $conn->close();
        header('Location: product_details.php?id=' . $product_id . '&error=no_permission');
        exit;
    }
    
    $delete_stmt = $conn->prepare("DELETE FROM ratings WHERE id = ?");
    $delete_stmt->bind_param("i", $rating_id);
    $success = $delete_stmt->execute();
    if (!$success) {
        error_log("Delete rating: failed to delete rating_id=$rating_id, error=" . $delete_stmt->error);
    } else {
        error_log("Delete rating: success. rating_id=$rating_id");
    }
    $delete_stmt->close();
    $conn->close();
    if ($success) {
        header('Location: product_details.php?id=' . $product_id . '&success=rating_deleted');
    } else {
        header('Location: product_details.php?id=' . $product_id . '&error=delete_failed');
    }
    exit;
}


header('Location: products.php');
exit;
    $stmt->bind_param("i", $rating_id);
    $stmt->execute();
    $rating = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$rating) {
        error_log("Delete rating: rating not found. rating_id=$rating_id");
        $conn->close();
        header('Location: product_details.php?id=' . $product_id . '&error=rating_not_found');
        exit;
    }
    
    $is_buyer = ($rating['buyer_id'] == $user_id);
    $is_seller = ($rating['seller_id'] == $user_id);
    if (!$is_buyer && !$is_seller) {
        error_log("Delete rating: no permission. user_id=$user_id, buyer_id={$rating['buyer_id']}, seller_id={$rating['seller_id']}");
        $conn->close();
        header('Location: product_details.php?id=' . $product_id . '&error=no_permission');
        exit;
    }
    
    $delete_stmt = $conn->prepare("DELETE FROM ratings WHERE id = ?");
    $delete_stmt->bind_param("i", $rating_id);
    $success = $delete_stmt->execute();
    if (!$success) {
        error_log("Delete rating: failed to delete rating_id=$rating_id, error=" . $delete_stmt->error);
    }
    $delete_stmt->close();
    $conn->close();
    if ($success) {
        header('Location: product_details.php?id=' . $product_id . '&success=rating_deleted');
    } else {
        header('Location: product_details.php?id=' . $product_id . '&error=delete_failed');
    }
    exit;
