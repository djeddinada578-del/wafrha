<?php



define('POINTS_PER_100_DA', 1); 
define('POINTS_FOR_DISCOUNT', 400); 
define('DISCOUNT_PERCENTAGE', 20); 
define('DISCOUNT_EXPIRY_DAYS', 30); 



function calculatePointsEarned($amount) {
    
    $blocks = floor($amount / 100);
    return intval($blocks * POINTS_PER_100_DA);
}



function addLoyaltyPoints($user_id, $order_id, $order_amount) {
    $conn = getDBConnection();
    
    
    $check_stmt = $conn->prepare("SELECT points_earned FROM orders WHERE id = ? AND buyer_id = ?");
    $check_stmt->bind_param("ii", $order_id, $user_id);
    $check_stmt->execute();
    $existing_order = $check_stmt->get_result()->fetch_assoc();
    $check_stmt->close();
    
    if (!$existing_order) {
        $conn->close();
        return false; 
    }
    
    
    if ($existing_order['points_earned'] > 0) {
        $conn->close();
        return false; 
    }
    
    
    $points_to_add = calculatePointsEarned($order_amount);
    
    if ($points_to_add <= 0) {
        $conn->close();
        return false;
    }
    
    
    $stmt = $conn->prepare("SELECT loyalty_points FROM users WHERE id = ?");
    if (!$stmt) {
        $conn->close();
        return false;
    }
    
    $stmt->bind_param("i", $user_id);
    if (!$stmt->execute()) {
        $stmt->close();
        $conn->close();
        return false;
    }
    
    $result = $stmt->get_result();
    if ($result->num_rows === 0) {
        $stmt->close();
        $conn->close();
        return false;
    }
    
    $current_points = $result->fetch_assoc()['loyalty_points'];
    $stmt->close();
    
    
    $new_balance = $current_points + $points_to_add;
    
    $update_stmt = $conn->prepare("UPDATE users SET loyalty_points = ?, total_points_earned = total_points_earned + ? WHERE id = ?");
    if (!$update_stmt) {
        $conn->close();
        return false;
    }
    
    $update_stmt->bind_param("iii", $new_balance, $points_to_add, $user_id);
    if (!$update_stmt->execute()) {
        $update_stmt->close();
        $conn->close();
        return false;
    }
    
    $update_stmt->close();
    
    
    $history_stmt = $conn->prepare("INSERT INTO points_history (user_id, order_id, points_change, points_balance_after, transaction_type, description) VALUES (?, ?, ?, ?, 'earned', ?)");
    if (!$history_stmt) {
        $conn->close();
        return false;
    }
    
    $description = "اكتسبت {$points_to_add} نقطة من الشراء";
    $history_stmt->bind_param("iiis", $user_id, $order_id, $points_to_add, $new_balance, $description);
    if (!$history_stmt->execute()) {
        $history_stmt->close();
        $conn->close();
        return false;
    }
    
    $history_stmt->close();
    
    
    $order_stmt = $conn->prepare("UPDATE orders SET points_earned = ? WHERE id = ?");
    if (!$order_stmt) {
        $conn->close();
        return false;
    }
    
    $order_stmt->bind_param("ii", $points_to_add, $order_id);
    if (!$order_stmt->execute()) {
        $order_stmt->close();
        $conn->close();
        return false;
    }
    
    $order_stmt->close();
    
    
    checkAndAwardDiscount($user_id, $new_balance);
    
    $conn->close();
    return true;
}



function checkAndAwardDiscount($user_id, $current_points) {
    $conn = getDBConnection();
    
    
    $stmt = $conn->prepare("SELECT available_discount, discount_expires_at FROM users WHERE id = ? AND available_discount > 0 AND discount_expires_at > NOW()");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $existing_discount = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if ($existing_discount) {
        $conn->close();
        return false; 
    }
    
    
    if ($current_points >= POINTS_FOR_DISCOUNT) {
        
        $discount_percentage = DISCOUNT_PERCENTAGE;
        $expires_at = date('Y-m-d H:i:s', strtotime('+' . DISCOUNT_EXPIRY_DAYS . ' days'));
        
        $update_stmt = $conn->prepare("UPDATE users SET available_discount = ?, discount_expires_at = ? WHERE id = ?");
        $update_stmt->bind_param("dsi", $discount_percentage, $expires_at, $user_id);
        $update_stmt->execute();
        $update_stmt->close();
        
        
        $history_stmt = $conn->prepare("INSERT INTO points_history (user_id, points_change, points_balance_after, transaction_type, description) VALUES (?, ?, ?, 'redeemed', ?)");
        $new_balance = $current_points - POINTS_FOR_DISCOUNT;
        $description = "استخدمت " . POINTS_FOR_DISCOUNT . " نقطة للحصول على خصم {$discount_percentage}%";
        $points_used = POINTS_FOR_DISCOUNT;
        $history_stmt->bind_param("iiis", $user_id, $points_used, $new_balance, $description);
        $history_stmt->execute();
        $history_stmt->close();
        
        
        $points_update_stmt = $conn->prepare("UPDATE users SET loyalty_points = ? WHERE id = ?");
        $points_update_stmt->bind_param("ii", $new_balance, $user_id);
        $points_update_stmt->execute();
        $points_update_stmt->close();
        
        
        $redeem_stmt = $conn->prepare("INSERT INTO redeemed_rewards (user_id, reward_id, points_used, discount_value, expires_at) VALUES (?, 1, ?, ?, ?)");
        $points_used = POINTS_FOR_DISCOUNT;
        $discount_value = $discount_percentage;
        $redeem_stmt->bind_param("iids", $user_id, $points_used, $discount_value, $expires_at);
        $redeem_stmt->execute();
        $redeem_stmt->close();
        
        $conn->close();
        return true;
    }
    
    $conn->close();
    return false;
}



function getUserLoyaltyInfo($user_id) {
    $conn = getDBConnection();
    
    $stmt = $conn->prepare("SELECT loyalty_points, total_points_earned, available_discount, discount_expires_at FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $user_info = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    
    $next_reward = null;
    if ($user_info['loyalty_points'] < POINTS_FOR_DISCOUNT) {
        $points_needed = POINTS_FOR_DISCOUNT - $user_info['loyalty_points'];
        $next_reward = [
            'points_needed' => $points_needed,
            'points_required' => POINTS_FOR_DISCOUNT,
            'discount_percentage' => DISCOUNT_PERCENTAGE,
            'progress_percentage' => ($user_info['loyalty_points'] / POINTS_FOR_DISCOUNT) * 100
        ];
    }
    
    
    $history_stmt = $conn->prepare("SELECT * FROM points_history WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
    $history_stmt->bind_param("i", $user_id);
    $history_stmt->execute();
    $history = $history_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $history_stmt->close();
    
    $conn->close();
    
    return [
        'current_points' => intval($user_info['loyalty_points']),
        'total_earned' => intval($user_info['total_points_earned']),
        'available_discount' => floatval($user_info['available_discount']),
        'discount_expires_at' => $user_info['discount_expires_at'],
        'next_reward' => $next_reward,
        'history' => $history
    ];
}



function applyLoyaltyDiscount($user_id, $order_total) {
    $conn = getDBConnection();
    
    $stmt = $conn->prepare("SELECT available_discount, discount_expires_at FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $user_info = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if (!$user_info || $user_info['available_discount'] <= 0 || $user_info['discount_expires_at'] < date('Y-m-d H:i:s')) {
        $conn->close();
        return [
            'discount_applied' => false,
            'discount_amount' => 0,
            'new_total' => $order_total,
            'message' => 'لا يوجد خصم متاح'
        ];
    }
    
    $discount_percentage = $user_info['available_discount'];
    $discount_amount = $order_total * ($discount_percentage / 100);
    $new_total = $order_total - $discount_amount;
    
    
    $clear_stmt = $conn->prepare("UPDATE users SET available_discount = 0, discount_expires_at = NULL WHERE id = ?");
    $clear_stmt->bind_param("i", $user_id);
    $clear_stmt->execute();
    $clear_stmt->close();
    
    
    $history_stmt = $conn->prepare("INSERT INTO points_history (user_id, points_change, points_balance_after, transaction_type, description) VALUES (?, 0, ?, 'redeemed', ?)");
    $current_points_stmt = $conn->prepare("SELECT loyalty_points FROM users WHERE id = ?");
    $current_points_stmt->bind_param("i", $user_id);
    $current_points_stmt->execute();
    $current_points = $current_points_stmt->get_result()->fetch_assoc()['loyalty_points'];
    $current_points_stmt->close();
    
    $description = "تم استخدام خصم {$discount_percentage}% على طلب بقيمة " . number_format($order_total, 2) . " دج";
    $history_stmt->bind_param("iis", $user_id, $current_points, $description);
    $history_stmt->execute();
    $history_stmt->close();
    
    $conn->close();
    
    return [
        'discount_applied' => true,
        'discount_percentage' => $discount_percentage,
        'discount_amount' => $discount_amount,
        'new_total' => $new_total,
        'message' => "تم تطبيق خصم {$discount_percentage}% بنجاح!"
    ];
}



function redeemPointsForOrder($user_id) {
    $conn = getDBConnection();
    
    $conn->begin_transaction();
    try {
        
        $res = redeemPointsForOrderConn($conn, $user_id);
        if ($res['success']) {
            $conn->commit();
        } else {
            $conn->rollback();
        }
        $conn->close();
        return $res;
    } catch (Exception $e) {
        $conn->rollback();
        $conn->close();
        return ['success' => false, 'message' => 'Internal error: ' . $e->getMessage()];
    }
}



function redeemPointsForOrderConn($conn, $user_id) {
    
    $stmt = $conn->prepare("SELECT loyalty_points, available_discount, discount_expires_at FROM users WHERE id = ? FOR UPDATE");
    if (!$stmt) return ['success' => false, 'message' => 'DB prepare failed'];
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user) {
        return ['success' => false, 'message' => 'User not found'];
    }

    $current_points = intval($user['loyalty_points']);
    $had_available_discount = floatval($user['available_discount']) > 0;

    if ($had_available_discount) {
        
        $points_used = POINTS_FOR_DISCOUNT;
        $redeem_check = $conn->prepare("SELECT id FROM redeemed_rewards WHERE user_id = ? AND points_used = ? LIMIT 1");
        if (!$redeem_check) return ['success' => false, 'message' => 'DB prepare failed'];
        $redeem_check->bind_param("ii", $user_id, $points_used);
        $redeem_check->execute();
        $exists = $redeem_check->get_result()->fetch_assoc();
        $redeem_check->close();

        if ($exists) {
            $update_redeem = $conn->prepare("UPDATE redeemed_rewards SET status = 'used' WHERE id = ?");
            if (!$update_redeem) return ['success' => false, 'message' => 'DB prepare failed'];
            $update_redeem->bind_param("i", $exists['id']);
            if (!$update_redeem->execute()) return ['success' => false, 'message' => 'DB execute failed'];
            $update_redeem->close();
        } else {
            $expires_at = date('Y-m-d H:i:s', strtotime('+' . DISCOUNT_EXPIRY_DAYS . ' days'));
            $discount_value = DISCOUNT_PERCENTAGE;
            $ins = $conn->prepare("INSERT INTO redeemed_rewards (user_id, reward_id, points_used, discount_value, expires_at, status) VALUES (?, 1, ?, ?, ?, 'used')");
            if (!$ins) return ['success' => false, 'message' => 'DB prepare failed'];
            $ins->bind_param("iids", $user_id, $points_used, $discount_value, $expires_at);
            if (!$ins->execute()) return ['success' => false, 'message' => 'DB execute failed'];
            $ins->close();
        }

        $clear = $conn->prepare("UPDATE users SET available_discount = 0, discount_expires_at = NULL WHERE id = ?");
        if (!$clear) return ['success' => false, 'message' => 'DB prepare failed'];
        $clear->bind_param("i", $user_id);
        if (!$clear->execute()) return ['success' => false, 'message' => 'DB execute failed'];
        $clear->close();

        return ['success' => true, 'deducted' => false, 'new_balance' => $current_points, 'message' => 'Discount applied (points were previously reserved)'];
    }

    if ($current_points >= POINTS_FOR_DISCOUNT) {
        $new_balance = $current_points - POINTS_FOR_DISCOUNT;

        $upd = $conn->prepare("UPDATE users SET loyalty_points = ? WHERE id = ?");
        if (!$upd) return ['success' => false, 'message' => 'DB prepare failed'];
        $upd->bind_param("ii", $new_balance, $user_id);
        if (!$upd->execute()) return ['success' => false, 'message' => 'DB execute failed'];
        $upd->close();

        $desc = "استخدمت " . POINTS_FOR_DISCOUNT . " نقطة للحصول على خصم " . DISCOUNT_PERCENTAGE . "%";
        $hist = $conn->prepare("INSERT INTO points_history (user_id, points_change, points_balance_after, transaction_type, description) VALUES (?, ?, ?, 'redeemed', ?)");
        if (!$hist) return ['success' => false, 'message' => 'DB prepare failed'];
        $neg = -POINTS_FOR_DISCOUNT;
        $hist->bind_param("iiis", $user_id, $neg, $new_balance, $desc);
        if (!$hist->execute()) return ['success' => false, 'message' => 'DB execute failed'];
        $hist->close();

        $expires_at = date('Y-m-d H:i:s', strtotime('+' . DISCOUNT_EXPIRY_DAYS . ' days'));
        $ins2 = $conn->prepare("INSERT INTO redeemed_rewards (user_id, reward_id, points_used, discount_value, expires_at, status) VALUES (?, 1, ?, ?, ?, 'used')");
        if (!$ins2) return ['success' => false, 'message' => 'DB prepare failed'];
        $points_used = POINTS_FOR_DISCOUNT;
        $discount_value = DISCOUNT_PERCENTAGE;
        $ins2->bind_param("iids", $user_id, $points_used, $discount_value, $expires_at);
        if (!$ins2->execute()) return ['success' => false, 'message' => 'DB execute failed'];
        $ins2->close();

        $clear2 = $conn->prepare("UPDATE users SET available_discount = 0, discount_expires_at = NULL WHERE id = ?");
        if (!$clear2) return ['success' => false, 'message' => 'DB prepare failed'];
        $clear2->bind_param("i", $user_id);
        if (!$clear2->execute()) return ['success' => false, 'message' => 'DB execute failed'];
        $clear2->close();

        return ['success' => true, 'deducted' => true, 'new_balance' => $new_balance, 'message' => 'Points deducted and discount applied'];
    }

    return ['success' => false, 'message' => 'Not enough points to redeem'];
}



function getAvailableRewards() {
    $conn = getDBConnection();
    
    $stmt = $conn->prepare("SELECT * FROM loyalty_rewards WHERE is_active = 1 ORDER BY points_required ASC");
    $stmt->execute();
    $rewards = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $conn->close();
    
    return $rewards;
}



function cleanupExpiredDiscounts($user_id) {
    $conn = getDBConnection();
    
    $stmt = $conn->prepare("UPDATE users SET available_discount = 0, discount_expires_at = NULL WHERE id = ? AND discount_expires_at < NOW()");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $affected_rows = $stmt->affected_rows;
    $stmt->close();
    $conn->close();
    
    return $affected_rows > 0;
}



function recalculateBuyerPoints($buyer_id) {
    $conn = getDBConnection();
    
    
    
    
    $stmt = $conn->prepare(
        "SELECT total_price, points_earned, status FROM orders WHERE buyer_id = ? AND (status IN ('shipped','delivered','completed') OR (points_earned > 0 AND status NOT IN ('rejected','cancelled')))"
    );
    $stmt->bind_param("i", $buyer_id);
    $stmt->execute();
    $orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    
    $correct_total_points = 0;
    foreach ($orders as $order) {
        
        
        
        if (isset($order['points_earned']) && intval($order['points_earned']) > 0) {
            $correct_total_points += intval($order['points_earned']);
        } else {
            $correct_total_points += calculatePointsEarned($order['total_price']);
        }
    }
    
    
    $user_stmt = $conn->prepare("SELECT loyalty_points, total_points_earned FROM users WHERE id = ?");
    $user_stmt->bind_param("i", $buyer_id);
    $user_stmt->execute();
    $user = $user_stmt->get_result()->fetch_assoc();
    $user_stmt->close();
    if (!$user) {
        
        $conn->close();
        return 0;
    }

    $current_points = intval($user['loyalty_points']);
    $current_total_earned = intval($user['total_points_earned']);
    
    
    $update_stmt = $conn->prepare("UPDATE users SET loyalty_points = ? WHERE id = ?");
    $update_stmt->bind_param("ii", $correct_total_points, $buyer_id);
    $update_stmt->execute();
    $update_stmt->close();
    
    
    if ($correct_total_points < $current_points) {
        $points_reduced = $current_points - $correct_total_points;
        $history_stmt = $conn->prepare("
            INSERT INTO points_history (user_id, points_change, points_balance_after, transaction_type, description) 
            VALUES (?, ?, ?, 'correction', ?)
        ");
        $negative_points = -$points_reduced;
        $description = "تصحيح رصيد النقاط: تم إزالة {$points_reduced} نقطة من الطلبات المرفوضة";
        $history_stmt->bind_param("iiis", $buyer_id, $negative_points, $correct_total_points, $description);
        $history_stmt->execute();
        $history_stmt->close();
    }
    
    $conn->close();
    return $correct_total_points;
}



function recalculateAllBuyersPoints() {
    $conn = getDBConnection();
    
    
    $stmt = $conn->prepare("
        SELECT DISTINCT u.id, u.first_name, u.last_name, u.loyalty_points as current_points
        FROM users u 
        JOIN orders o ON u.id = o.buyer_id 
        WHERE u.role = 'buyer'
    ");
    $stmt->execute();
    $buyers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    $results = [];
    foreach ($buyers as $buyer) {
        $correct_points = recalculateBuyerPoints($buyer['id']);
        $results[] = [
            'buyer_id' => $buyer['id'],
            'buyer_name' => $buyer['first_name'] . ' ' . $buyer['last_name'],
            'old_points' => $buyer['current_points'],
            'new_points' => $correct_points,
            'difference' => $correct_points - $buyer['current_points']
        ];
    }
    
    $conn->close();
    return $results;
}
?>
