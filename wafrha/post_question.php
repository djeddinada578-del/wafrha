<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php'); exit;
}

if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
    header('Location: product_details.php?id=' . intval($_POST['product_id'] ?? 0) . '&error=invalid_token');
    exit;
}

$product_id = intval($_POST['product_id'] ?? 0);
$question = trim($_POST['question'] ?? '');
$guest_name = trim($_POST['guest_name'] ?? '');
$user_id = isLoggedIn() ? $_SESSION['user_id'] : null;

if ($product_id <= 0 || $question === '') {
    header('Location: product_details.php?id=' . $product_id . '&error=invalid_question'); exit;
}

$conn = getDBConnection();

$prod_stmt = $conn->prepare("SELECT seller_id FROM products WHERE id = ?");
$prod_stmt->bind_param("i", $product_id);
$prod_stmt->execute();
$prod = $prod_stmt->get_result()->fetch_assoc();
$prod_stmt->close();

if (!$prod) {
    header('Location: products.php');
    exit;
}

$seller_id = $prod['seller_id'];

$stmt = $conn->prepare("INSERT INTO product_questions (product_id, user_id, guest_name, question) VALUES (?, ?, ?, ?)");
$stmt->bind_param('iiss', $product_id, $user_id, $guest_name, $question);
$stmt->execute();
$question_id = $conn->insert_id;
$stmt->close();

$asker_name = $guest_name ?: ($user_id ? (function() use ($conn, $user_id) {
    $u = $conn->query("SELECT first_name FROM users WHERE id = $user_id")->fetch_assoc();
    return $u['first_name'];
})() : 'زائر');

$msg = 'سؤال جديد: "' . substr($question, 0, 60) . '..." - من ' . $asker_name;

$notif_stmt = $conn->prepare("INSERT INTO notifications (seller_id, product_id, buyer_id, type, question_id, message) VALUES (?, ?, ?, 'question', ?, ?)");
if ($notif_stmt) {
    
    $notif_stmt->bind_param("iiiis", $seller_id, $product_id, $user_id, $question_id, $msg);
    $notif_stmt->execute();
    $notif_stmt->close();
} else {
    error_log('post_question.php: failed to prepare notification insert - ' . $conn->error);
}

$conn->close();

header('Location: product_details.php?id=' . $product_id . '&success=question_posted');
exit;
?>
