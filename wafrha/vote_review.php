<?php
require_once __DIR__ . '/config/config.php';
header('Content-Type: application/json');

if (!isLoggedIn()) {
    echo json_encode(['success'=>false,'message'=>'يجب تسجيل الدخول للتصويت']);
    exit;
}

$review_id = intval($_POST['review_id'] ?? 0);
$vote = $_POST['vote'] ?? '';
if ($review_id <= 0 || !in_array($vote, ['yes','no'])) {
    echo json_encode(['success'=>false,'message'=>'طلب غير صالح']);
    exit;
}
$user_id = $_SESSION['user_id'];
$is_helpful = $vote === 'yes' ? 1 : 0;

$conn = getDBConnection();

$rating_stmt = $conn->prepare("SELECT r.product_id, r.buyer_id, u.first_name FROM ratings r JOIN users u ON r.buyer_id = u.id WHERE r.id = ?");
$rating_stmt->bind_param("i", $review_id);
$rating_stmt->execute();
$rating_info = $rating_stmt->get_result()->fetch_assoc();
$rating_stmt->close();

if (!$rating_info) {
    echo json_encode(['success'=>false,'message'=>'التقييم غير موجود']);
    exit;
}

$prod_stmt = $conn->prepare("SELECT seller_id FROM products WHERE id = ?");
$prod_stmt->bind_param("i", $rating_info['product_id']);
$prod_stmt->execute();
$prod = $prod_stmt->get_result()->fetch_assoc();
$prod_stmt->close();

$seller_id = $prod ? $prod['seller_id'] : 0;

$stmt = $conn->prepare("INSERT INTO review_votes (review_id, user_id, is_helpful) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE is_helpful = VALUES(is_helpful), created_at = CURRENT_TIMESTAMP");
$stmt->bind_param('iii', $review_id, $user_id, $is_helpful);
$ok = $stmt->execute();
$stmt->close();

    if ($ok && $is_helpful && $seller_id > 0) {
        $msg = 'تصويت: شخص وجد تقييم المنتج مفيداً';
        $notif_stmt = $conn->prepare("INSERT INTO notifications (seller_id, product_id, buyer_id, type, rating_id, message) VALUES (?, ?, ?, 'vote', ?, ?)");
        if ($notif_stmt) {
            
            $notif_stmt->bind_param("iiiis", $seller_id, $rating_info['product_id'], $user_id, $review_id, $msg);
            $notif_stmt->execute();
            $notif_stmt->close();
        } else {
            error_log('vote_review.php: failed to prepare notification insert - ' . $conn->error);
        }
    }

$res = $conn->query("SELECT SUM(is_helpful=1) AS helpful_yes, SUM(is_helpful=0) AS helpful_no FROM review_votes WHERE review_id = " . intval($review_id));
$counts = $res ? $res->fetch_assoc() : ['helpful_yes'=>0,'helpful_no'=>0];
$conn->close();

echo json_encode(['success'=>$ok, 'helpful_yes'=>intval($counts['helpful_yes']), 'helpful_no'=>intval($counts['helpful_no'])]);
?>
