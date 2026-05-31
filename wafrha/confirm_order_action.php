<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/email_config.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/loyalty_points.php';
requireLogin();

$conn = getDBConnection();


if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
    $_SESSION['error'] = 'رمز الأمان غير صالح. يرجى المحاولة مرة أخرى.';
    header('Location: ' . SITE_URL . '/seller/orders_management.php');
    exit;
}

$order_id = intval($_POST['order_id'] ?? 0);
$action = $_POST['action'] ?? '';

if (!$order_id || !in_array($action, ['confirm', 'reject', 'ship'])) {
    header('Location: ' . SITE_URL . '/seller/dashboard.php');
    exit;
}


$stmt = $conn->prepare("
    SELECT o.*, p.name as product_name, p.price as product_price, 
           u.email as buyer_email, u.first_name as buyer_first, u.last_name as buyer_last, u.phone
    FROM orders o 
    LEFT JOIN products p ON o.product_id = p.id
    LEFT JOIN users u ON o.buyer_id = u.id
    WHERE o.id = ? AND o.seller_id = ?
");
$seller_id = $_SESSION['user_id'];
$stmt->bind_param("ii", $order_id, $seller_id);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order || ($action === 'confirm' && $order['status'] !== 'pending') || ($action === 'reject' && $order['status'] !== 'pending') || ($action === 'ship' && $order['status'] !== 'confirmed')) {
    $error_message = 'لا يمكن تعديل هذا الطلب';
    if ($action === 'ship' && $order && $order['status'] !== 'confirmed') {
        $error_message = 'يمكن شحن الطلب فقط بعد تأكيده أولاً';
    }
    $_SESSION['error'] = $error_message;
    header('Location: ' . SITE_URL . '/seller/orders_management.php');
    exit;
}

// Build a buyer array with expected keys for email templates (order exists now)
$buyer = [
    'first_name' => $order['buyer_first'] ?? '',
    'last_name' => $order['buyer_last'] ?? '',
    'email' => $order['buyer_email'] ?? ''
];

if ($action === 'confirm') {
    
    $update_stmt = $conn->prepare("UPDATE orders SET status = 'confirmed', confirmed_at = NOW() WHERE id = ?");
    if (!$update_stmt) {
        $_SESSION['error'] = 'خطأ في تحضير استعلام التحديث: ' . $conn->error;
        header('Location: ' . SITE_URL . '/seller/orders_management.php');
        exit;
    }
    $update_stmt->bind_param("i", $order_id);
    if (!$update_stmt->execute()) {
        $_SESSION['error'] = 'خطأ في تحديث حالة الطلب: ' . $update_stmt->error;
        $update_stmt->close();
        header('Location: ' . SITE_URL . '/seller/orders_management.php');
        exit;
    }
    $update_stmt->close();

    
    $points_earned = 0;

    
    $notif_stmt = $conn->prepare("
        INSERT INTO buyer_notifications (buyer_id, seller_id, product_id, type, message, is_read, created_at)
        VALUES (?, ?, ?, 'order_confirmation', ?, 0, NOW())
    ");
    $message = 'تم تأكيد طلبك';
    if ($points_earned > 0) {
        $message .= ' | حصلت على ' . $points_earned . ' نقطة ولاء!';
    }
    if ($notif_stmt) {
        
        $bn_buyer_id = $order['buyer_id'];
        $bn_product_id = $order['product_id'];
        $notif_stmt->bind_param("iiis", $bn_buyer_id, $seller_id, $bn_product_id, $message);
        $notif_stmt->execute();
        $notif_stmt->close();
    } else {
        error_log('confirm_order_action.php: failed to prepare buyer notification insert (confirm) - ' . $conn->error);
    }

    
    try {
        $email_body = getOrderConfirmationEmail($order, $buyer);
        sendEmailSimple($buyer['email'], 'تأكيد الطلب', $email_body);
    } catch (Exception $e) {
        error_log('Email sending failed: ' . $e->getMessage());
        
    }

    $_SESSION['success'] = 'تم تأكيد الطلب بنجاح';
} elseif ($action === 'reject') {
    $rejection_reason = $_POST['rejection_reason'] ?? '';

    if (empty($rejection_reason)) {
        $_SESSION['error'] = 'يجب كتابة سبب الرفض';
        header('Location: ' . SITE_URL . '/seller/confirm_order.php?id=' . $order_id);
        exit;
    }

    
    $update_stmt = $conn->prepare("UPDATE orders SET status = 'rejected', rejection_reason = ?, rejected_at = NOW() WHERE id = ?");
    if (!$update_stmt) {
        $_SESSION['error'] = 'خطأ في تحضير استعلام التحديث: ' . $conn->error;
        header('Location: ' . SITE_URL . '/seller/orders_management.php');
        exit;
    }
    $update_stmt->bind_param("si", $rejection_reason, $order_id);
    if (!$update_stmt->execute()) {
        $_SESSION['error'] = 'خطأ في تحديث حالة الطلب: ' . $update_stmt->error;
        $update_stmt->close();
        header('Location: ' . SITE_URL . '/seller/orders_management.php');
        exit;
    }
    $update_stmt->close();

    
    if ($order['points_earned'] > 0) {
        $points_to_remove = intval($order['points_earned']);

        
        $conn->begin_transaction();
        try {
            
            $update_user_stmt = $conn->prepare("UPDATE users SET loyalty_points = GREATEST(loyalty_points - ?, 0) WHERE id = ?");
            $u_buyer_id = $order['buyer_id'];
            $update_user_stmt->bind_param("ii", $points_to_remove, $u_buyer_id);
            $update_user_stmt->execute();
            $update_user_stmt->close();

            
            $user_stmt = $conn->prepare("SELECT loyalty_points FROM users WHERE id = ?");
            $user_stmt->bind_param("i", $u_buyer_id);
            $user_stmt->execute();
            $new_points_balance = intval($user_stmt->get_result()->fetch_assoc()['loyalty_points']);
            $user_stmt->close();

            
            $history_stmt = $conn->prepare("INSERT INTO points_history (user_id, order_id, points_change, points_balance_after, transaction_type, description) VALUES (?, ?, ?, ?, 'correction', ?)");
            $description = "تم إزالة {$points_to_remove} نقطة بسبب رفض الطلب";
            $hist_user_id = $order['buyer_id'];
            $hist_points_change = -$points_to_remove;
            $history_stmt->bind_param("iiiss", $hist_user_id, $order_id, $hist_points_change, $new_points_balance, $description);
            $history_stmt->execute();
            $history_stmt->close();

            
            $reset_points_stmt = $conn->prepare("UPDATE orders SET points_earned = 0 WHERE id = ?");
            $reset_points_stmt->bind_param("i", $order_id);
            $reset_points_stmt->execute();
            $reset_points_stmt->close();

            $conn->commit();
        } catch (Exception $e) {
            $conn->rollback();
            error_log('Failed to remove loyalty points on reject: ' . $e->getMessage());
        }
    }

    
    $restore_stmt = $conn->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
    $rs_qty = $order['quantity'];
    $rs_product_id = $order['product_id'];
    $restore_stmt->bind_param("ii", $rs_qty, $rs_product_id);
    $restore_stmt->execute();
    $restore_stmt->close();

    
    $notif_stmt = $conn->prepare("
        INSERT INTO buyer_notifications (buyer_id, seller_id, product_id, type, message, is_read, created_at)
        VALUES (?, ?, ?, 'order_rejection', ?, 0, NOW())
    ");
    $notif_message = 'تم رفض طلبك';
    if ($notif_stmt) {
        $bn_buyer_id = $order['buyer_id'];
        $bn_product_id = $order['product_id'];
        $notif_stmt->bind_param("iiis", $bn_buyer_id, $seller_id, $bn_product_id, $notif_message);
        $notif_stmt->execute();
        $notif_stmt->close();
    } else {
        error_log('confirm_order_action.php: failed to prepare buyer notification insert (reject) - ' . $conn->error);
    }

    
    try {
        $email_body = getOrderRejectionEmail($order, $buyer, $rejection_reason);
        sendEmailSimple($buyer['email'], 'رفض الطلب', $email_body);
    } catch (Exception $e) {
        error_log('Email sending failed: ' . $e->getMessage());
        
    }

    $_SESSION['success'] = 'تم رفض الطلب';
} elseif ($action === 'ship') {
    
    $update_stmt = $conn->prepare("UPDATE orders SET status = 'shipped', shipped_at = NOW() WHERE id = ?");
    if (!$update_stmt) {
        $_SESSION['error'] = 'خطأ في تحضير استعلام التحديث: ' . $conn->error;
        header('Location: ' . SITE_URL . '/seller/orders_management.php');
        exit;
    }
    $update_stmt->bind_param("i", $order_id);
    if (!$update_stmt->execute()) {
        $_SESSION['error'] = 'خطأ في تحديث حالة الطلب: ' . $update_stmt->error;
        $update_stmt->close();
        header('Location: ' . SITE_URL . '/seller/orders_management.php');
        exit;
    }
    $update_stmt->close();

    
    
    $points_earned = calculatePointsEarned($order['total_price']);
    if ($points_earned > 0) {
        $u_buyer_id2 = $order['buyer_id'];

        $conn->begin_transaction();
        try {
            
            $points_stmt = $conn->prepare("UPDATE orders SET points_earned = ? WHERE id = ? AND points_earned = 0");
            if (!$points_stmt) throw new Exception('خطأ في إعداد تحديث نقاط الطلب: ' . $conn->error);
            $points_stmt->bind_param("ii", $points_earned, $order_id);
            $points_stmt->execute();
            $affected = $points_stmt->affected_rows;
            $points_stmt->close();

            if ($affected > 0) {
                
                $update_user_stmt = $conn->prepare("UPDATE users SET loyalty_points = loyalty_points + ?, total_points_earned = total_points_earned + ? WHERE id = ?");
                if (!$update_user_stmt) throw new Exception('خطأ في إعداد تحديث نقاط المستخدم: ' . $conn->error);
                $update_user_stmt->bind_param("iii", $points_earned, $points_earned, $u_buyer_id2);
                $update_user_stmt->execute();
                $update_user_stmt->close();

                
                $user_stmt = $conn->prepare("SELECT loyalty_points FROM users WHERE id = ?");
                $user_stmt->bind_param("i", $u_buyer_id2);
                $user_stmt->execute();
                $new_points_balance = intval($user_stmt->get_result()->fetch_assoc()['loyalty_points']);
                $user_stmt->close();

                
                $history_stmt = $conn->prepare("INSERT INTO points_history (user_id, order_id, points_change, points_balance_after, transaction_type, description) VALUES (?, ?, ?, ?, 'earned', ?)");
                if (!$history_stmt) throw new Exception('خطأ في إعداد سجل النقاط: ' . $conn->error);
                $description = "اكتسبت {$points_earned} نقطة من الشراء المشحون";
                $hist_user_id2 = $order['buyer_id'];
                $hist_points_change2 = $points_earned;
                $history_stmt->bind_param("iiiss", $hist_user_id2, $order_id, $hist_points_change2, $new_points_balance, $description);
                $history_stmt->execute();
                $history_stmt->close();
            } else {
                
                $q = $conn->prepare("SELECT points_earned FROM orders WHERE id = ?");
                $q->bind_param("i", $order_id);
                $q->execute();
                $existing = $q->get_result()->fetch_assoc();
                $points_earned = intval($existing['points_earned']);
                $q->close();
            }

            $conn->commit();
        } catch (Exception $e) {
            $conn->rollback();
            error_log('Failed to award loyalty points on ship: ' . $e->getMessage());
        }
    }

    
    $notif_stmt = $conn->prepare("INSERT INTO buyer_notifications (buyer_id, seller_id, product_id, type, message, is_read, created_at) VALUES (?, ?, ?, 'order_shipped', ?, 0, NOW())");
    if (!$notif_stmt) {
        die('خطأ في إشعار المشتري: ' . $conn->error);
    }
    $message = 'تم شحن طلبك';
    if ($points_earned > 0) {
        $message .= ' | حصلت على ' . $points_earned . ' نقطة ولاء!';
    }
    $bn_buyer_id2 = $order['buyer_id'];
    $bn_product_id2 = $order['product_id'];
    $notif_stmt->bind_param("iiis", $bn_buyer_id2, $seller_id, $bn_product_id2, $message);
    $notif_stmt->execute();
    $notif_stmt->close();

    
    try {
        
        $email_body = "<html dir='rtl'><body>\n";
        $email_body .= "<p>تم شحن طلبك</p>\n";
        $email_body .= "<p>المنتج: " . htmlspecialchars($order['product_name']) . "</p>\n";
        $email_body .= "<p>سيصل الطلب إليك قريباً.</p>\n";
        if ($points_earned > 0) {
            $email_body .= "<p>مكافأة: حصلت على $points_earned نقطة ولاء!</p>\n";
        }
        $email_body .= "<p>شكراً لتسوقك معنا!</p>\n</body></html>";
        sendEmailSimple($buyer['email'], 'تم شحن طلبك', $email_body);
    } catch (Exception $e) {
        error_log('Email sending failed: ' . $e->getMessage());
        
    }

    $_SESSION['success'] = 'تم شحن الطلب بنجاح' . ($points_earned > 0 ? " ومنح $points_earned نقطة ولاء للعميل" : '');
}

$conn->close();
header('Location: ' . SITE_URL . '/seller/orders_management.php');
exit;
?>
