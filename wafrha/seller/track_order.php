<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/loyalty_points.php';
requireSeller();

$conn = getDBConnection();
$seller_id = $_SESSION['user_id'];
$order_id = intval($_GET['id'] ?? 0);

if (!$order_id) {
    header('Location: ' . SITE_URL . '/seller/dashboard.php');
    exit;
}


$stmt = $conn->prepare("SELECT o.*, p.name as product_name, u.first_name, u.last_name, u.email 
                       FROM orders o 
                       LEFT JOIN products p ON o.product_id = p.id
                       LEFT JOIN users u ON o.buyer_id = u.id
                       WHERE o.id = ? AND o.seller_id = ?");
$stmt->bind_param("ii", $order_id, $seller_id);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order) {
    header('Location: ' . SITE_URL . '/seller/dashboard.php');
    exit;
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['new_status'])) {
    
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'رمز الأمان غير صالح. يرجى المحاولة مرة أخرى.';
        header('Location: track_order.php?id=' . $order_id);
        exit;
    }
    $new_status = $_POST['new_status'];
    $shipping_note = $_POST['shipping_note'] ?? '';
    
    
    $valid_transitions = [
        'pending' => ['confirmed', 'rejected', 'cancelled'],
        'confirmed' => ['shipped', 'rejected', 'cancelled'],
        'shipped' => ['in_transit', 'delivered', 'cancelled'],
        'in_transit' => ['delivered', 'cancelled'],
        'delivered' => [],
        'rejected' => [],
        'cancelled' => []
    ];
    
    if (!isset($valid_transitions[$order['status']]) || !in_array($new_status, $valid_transitions[$order['status']])) {
        $_SESSION['error'] = 'انتقال غير صحيح';
    } else {
        
        if ($new_status === 'shipped') {
            $update_stmt = $conn->prepare("UPDATE orders SET status = ?, shipping_notes = ?, shipped_at = NOW() WHERE id = ?");
        } else {
            $update_stmt = $conn->prepare("UPDATE orders SET status = ?, shipping_notes = ? WHERE id = ?");
        }
        
        if (!$update_stmt) {
            $_SESSION['error'] = 'خطأ في تحضير استعلام التحديث: ' . $conn->error;
            header('Location: ' . SITE_URL . '/seller/track_order.php?id=' . $order_id);
            exit;
        }
        
        $update_stmt->bind_param("ssi", $new_status, $shipping_note, $order_id);
        if (!$update_stmt->execute()) {
            $_SESSION['error'] = 'خطأ في تحديث حالة الطلب: ' . $update_stmt->error;
            $update_stmt->close();
            header('Location: ' . SITE_URL . '/seller/track_order.php?id=' . $order_id);
            exit;
        }
        $update_stmt->close();
        
        
        
        $points_earned = 0;
        
        
        if (($new_status === 'rejected' || $new_status === 'cancelled') && $order['points_earned'] > 0) {
            $points_to_remove = $order['points_earned'];
            
            
            $points_stmt = $conn->prepare("UPDATE orders SET points_earned = 0 WHERE id = ?");
            $points_stmt->bind_param("i", $order_id);
            $points_stmt->execute();
            $points_stmt->close();
            
            
            $u_buyer2 = $order['buyer_id'];
            $user_stmt = $conn->prepare("SELECT loyalty_points FROM users WHERE id = ?");
            $user_stmt->bind_param("i", $u_buyer2);
            $user_stmt->execute();
            $current_points = $user_stmt->get_result()->fetch_assoc()['loyalty_points'];
            $user_stmt->close();

            $new_points_balance = max(0, $current_points - $points_to_remove); 
            $update_user_stmt = $conn->prepare("UPDATE users SET loyalty_points = ? WHERE id = ?");
            $update_user_stmt->bind_param("ii", $new_points_balance, $u_buyer2);
            $update_user_stmt->execute();
            $update_user_stmt->close();

            
            $history_stmt = $conn->prepare("INSERT INTO points_history (user_id, order_id, points_change, points_balance_after, transaction_type, description) VALUES (?, ?, ?, ?, 'removed', ?)");
            $description = "تم إزالة {$points_to_remove} نقطة بسبب رفض/إلغاء الطلب";
            $hist_user2 = $order['buyer_id'];
            $hist_change2 = -$points_to_remove;
            $history_stmt->bind_param("iiiss", $hist_user2, $order_id, $hist_change2, $new_points_balance, $description);
            $history_stmt->execute();
            $history_stmt->close();
        }
        
        
        require_once __DIR__ . '/../config/email_config.php';
        
        $status_messages = [
            'shipped' => 'تم شحن طلبك! سيصل إليك قريباً.',
            'in_transit' => 'طلبك في الطريق إليك الآن.',
            'delivered' => 'تم تسليم طلبك بنجاح. شكراً لتعاملك معنا!'
        ];
        
        $email_body = "<p>السلام عليكم ورحمة الله وبركاته</p>";
        $email_body .= "<p>" . ($status_messages[$new_status] ?? 'تم تحديث حالة طلبك') . "</p>";
        if (!empty($shipping_note)) {
            $email_body .= "<p><strong>ملاحظة:</strong> $shipping_note</p>";
        }
        
        sendEmailSimple($order['email'], 'تحديث طلبك #' . $order['id'], $email_body);
        
        $_SESSION['success'] = 'تم تحديث حالة الطلب بنجاح';
        header('Location: ' . SITE_URL . '/seller/track_order.php?id=' . $order_id);
        exit;
    }
}


$valid_transitions = [
    'pending' => ['confirmed', 'rejected', 'cancelled'],
    'confirmed' => ['shipped', 'rejected', 'cancelled'],
    'shipped' => ['in_transit', 'delivered', 'cancelled'],
    'in_transit' => ['delivered', 'cancelled'],
    'delivered' => [],
    'rejected' => [],
    'cancelled' => []
];

$next_statuses = $valid_transitions[$order['status']] ?? [];

$page_title = 'تتبع الطلب #' . $order['id'];
include __DIR__ . '/../includes/header.php';
?>

<div class="container my-4">
    <div class="row">
        <div class="col-md-10 mx-auto">
            <!-- Order Header -->
            <div class="card mb-4">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-tracking"></i> تتبع الطلب #<?php echo $order['id']; ?></h5>
                </div>
                <div class="card-body">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <p><strong>العميل:</strong> <?php echo htmlspecialchars($order['first_name'] . ' ' . $order['last_name']); ?></p>
                            <p><strong>المنتج:</strong> <?php echo htmlspecialchars($order['product_name']); ?></p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>الكمية:</strong> <?php echo $order['quantity']; ?></p>
                            <p><strong>المبلغ:</strong>
                                <?php
                                $final_price = floatval($order['total_price']);
                                $discount_amount = floatval($order['discount_applied'] ?? 0);
                                if ($discount_amount > 0):
                                    $original_price = $final_price + $discount_amount;
                                    $discount_pct = $original_price > 0 ? round(($discount_amount / $original_price) * 100) : 0;
                                ?>
                                    <div><small class="text-muted" style="text-decoration: line-through;"><?php echo number_format($original_price,2); ?> دج</small></div>
                                    <div class="text-success"><?php echo number_format($final_price,2); ?> دج
                                        <span class="badge bg-success">-<?php echo number_format($discount_amount,2); ?> دج (<?php echo $discount_pct; ?>%)</span>
                                    </div>
                                <?php else: ?>
                                    <?php echo number_format($final_price, 2); ?> دج
                                <?php endif; ?>
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Status Timeline -->
            <div class="card mb-4">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0"><i class="fas fa-history"></i> حالة الطلب</h5>
                </div>
                <div class="card-body">
                    <div class="timeline">
                        <?php
                        $statuses = [
                            'pending' => ['name' => 'قيد الانتظار', 'icon' => 'hourglass', 'color' => 'warning'],
                            'confirmed' => ['name' => 'مؤكد', 'icon' => 'check-circle', 'color' => 'success'],
                            'shipped' => ['name' => 'مرسل', 'icon' => 'box', 'color' => 'info'],
                            'in_transit' => ['name' => 'في الطريق', 'icon' => 'truck', 'color' => 'info'],
                            'delivered' => ['name' => 'تم التسليم', 'icon' => 'check', 'color' => 'success'],
                            'rejected' => ['name' => 'مرفوض', 'icon' => 'times', 'color' => 'danger'],
                            'cancelled' => ['name' => 'ملغي', 'icon' => 'ban', 'color' => 'secondary']
                        ];
                        
                        $status_order = ['pending', 'confirmed', 'shipped', 'in_transit', 'delivered'];
                        foreach ($status_order as $s):
                            $is_current = ($order['status'] === $s);
                            $is_past = array_search($order['status'], $status_order) > array_search($s, $status_order);
                        ?>
                        <div class="timeline-item mb-3">
                            <div class="d-flex align-items-center mb-2">
                                <div class="timeline-marker" style="background: <?php echo $is_current ? '#ffc107' : ($is_past ? '#28a745' : '#ddd'); ?>; width: 50px; height: 50px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white;">
                                    <i class="fas fa-<?php echo $statuses[$s]['icon']; ?>"></i>
                                </div>
                                <div class="ms-3">
                                    <h6 class="mb-0"><?php echo $statuses[$s]['name']; ?></h6>
                                    <?php if ($is_current): ?>
                                        <small class="text-warning">الحالة الحالية</small>
                                    <?php elseif ($is_past): ?>
                                        <small class="text-success">تم تجاوزه</small>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Update Status Form -->
            <?php if (!empty($next_statuses)): ?>
            <div class="card mb-4">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="fas fa-edit"></i> تحديث الحالة</h5>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <?php csrf_field(); ?>
                        <div class="mb-3">
                            <label for="new_status" class="form-label"><strong>اختر الحالة الجديدة</strong></label>
                            <select name="new_status" id="new_status" class="form-select form-select-lg" required>
                                <option value="">-- اختر حالة --</option>
                                <?php
                                $status_display = [
                                    'confirmed' => 'مؤكد',
                                    'shipped' => 'مرسل',
                                    'in_transit' => 'في الطريق',
                                    'delivered' => 'تم التسليم',
                                    'rejected' => 'مرفوض',
                                    'cancelled' => 'ملغي'
                                ];
                                foreach ($next_statuses as $s): ?>
                                <option value="<?php echo $s; ?>">
                                    <?php echo $status_display[$s] ?? $s; ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="shipping_note" class="form-label">ملاحظة إضافية (اختيارية)</label>
                            <textarea name="shipping_note" id="shipping_note" class="form-control" rows="3" 
                                      placeholder="مثال: الطلب مع الشركة الفلانية برقم تتبع XYZ123"></textarea>
                        </div>

                        <button type="submit" class="btn btn-success btn-lg w-100">
                            <i class="fas fa-save"></i> تحديث الحالة
                        </button>
                    </form>
                </div>
            </div>
            <?php else: ?>
            <div class="alert alert-info">
                <i class="fas fa-info-circle"></i>
                هذا الطلب في الحالة النهائية ولا يمكن تحديثه.
            </div>
            <?php endif; ?>

            <!-- Order Details -->
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">تفاصيل الطلب الكاملة</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <p><strong>رقم الطلب:</strong> #<?php echo htmlspecialchars($order['id']); ?></p>
                            <p><strong>تاريخ الإنشاء:</strong> <?php echo date('Y-m-d H:i', strtotime($order['created_at'])); ?></p>
                            <p><strong>آخر تحديث:</strong> <?php echo date('Y-m-d H:i', strtotime($order['updated_at'])); ?></p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>عنوان الشحن:</strong></p>
                            <p>
                                <?php echo htmlspecialchars($order['shipping_city'] . ' - ' . $order['shipping_district']); ?><br>
                                <?php echo htmlspecialchars($order['shipping_street']); ?>
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Back Button -->
            <div class="text-center mt-4">
                <a href="<?php echo SITE_URL; ?>/seller/orders_management.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> العودة لقائمة الطلبات
                </a>
            </div>
        </div>
    </div>
</div>

<?php 
$conn->close();
include __DIR__ . '/../includes/footer.php'; 
?>
