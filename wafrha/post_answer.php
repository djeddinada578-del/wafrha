<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/csrf.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php'); exit;
}


if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
    header('Location: product_details.php?id=' . intval($_POST['product_id'] ?? 0) . '&error=invalid_token');
    exit;
}

$question_id = intval($_POST['question_id'] ?? 0);
$answer = trim($_POST['answer'] ?? '');
$user_id = $_SESSION['user_id'];

if ($question_id <= 0 || $answer === '') {
    header('Location: index.php'); exit;
}

$conn = getDBConnection();


$q_stmt = $conn->prepare("SELECT pq.*, p.seller_id, p.name as product_name FROM product_questions pq JOIN products p ON pq.product_id = p.id WHERE pq.id = ?");
if ($q_stmt) {
    $q_stmt->bind_param("i", $question_id);
    $q_stmt->execute();
    $question = $q_stmt->get_result()->fetch_assoc();
    $q_stmt->close();
    
    if ($question) {
        
        $stmt = $conn->prepare("INSERT INTO question_answers (question_id, user_id, answer) VALUES (?, ?, ?)");
        $stmt->bind_param('iis', $question_id, $user_id, $answer);
        $stmt->execute();
        $answer_id = $conn->insert_id;
        $stmt->close();
        
        
        if ($user_id == $question['seller_id']) {
            
            $notif_msg = 'البائع رد على سؤالك: "' . substr($answer, 0, 60) . '..."';
            
            $buyer_notif_stmt = $conn->prepare("INSERT INTO buyer_notifications (buyer_id, seller_id, product_id, type, question_id, answer_id, message) VALUES (?, ?, ?, 'answer', ?, ?, ?)");
            if ($buyer_notif_stmt) {
                $buyer_notif_stmt->bind_param("iiiiis", $question['user_id'], $question['seller_id'], $question['product_id'], $question_id, $answer_id, $notif_msg);
                $buyer_notif_stmt->execute();
                $buyer_notif_stmt->close();
            }
        } else {
            
            $user_stmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
            $user_stmt->bind_param("i", $user_id);
            $user_stmt->execute();
            $user = $user_stmt->get_result()->fetch_assoc();
            $user_stmt->close();
            
            $buyer_name = $user['first_name'] . ' ' . $user['last_name'];
            $notif_msg = $buyer_name . ' رد على إجابة البائع: "' . substr($answer, 0, 60) . '..."';
            
            $seller_notif_stmt = $conn->prepare("INSERT INTO notifications (seller_id, product_id, buyer_id, type, question_id, answer_id, message) VALUES (?, ?, ?, 'answer', ?, ?, ?)");
            if ($seller_notif_stmt) {
                $seller_notif_stmt->bind_param("iiiiis", $question['seller_id'], $question['product_id'], $user_id, $question_id, $answer_id, $notif_msg);
                $seller_notif_stmt->execute();
                $seller_notif_stmt->close();
            }
        }
    }
}

$conn->close();


header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'index.php'));
exit;
