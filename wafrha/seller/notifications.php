<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/csrf.php';
requireLogin();

if (!isSeller()) {
    header('Location: ' . SITE_URL . '/index.php');
    exit;
}

$seller_id = intval($_SESSION['user_id']);
$page = intval($_GET['page'] ?? 1);
$limit = 20;
$offset = ($page - 1) * $limit;

$conn = getDBConnection();

$debug_notifications = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_as_read'])) {
    
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'رمز الأمان غير صالح. يرجى المحاولة مرة أخرى.';
        header('Location: notifications.php');
        exit;
    }
    $notif_id = intval($_POST['notification_id']);
    $mark_stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND seller_id = ?");
    if ($mark_stmt) {
        $mark_stmt->bind_param("ii", $notif_id, $seller_id);
        $mark_stmt->execute();
        $mark_stmt->close();
    } else {
        error_log('notifications.php: prepare() failed for mark_as_read - ' . $conn->error);
    }
}

$unread_count = 0;
$unread_res = $conn->query("SELECT COUNT(*) as cnt FROM notifications WHERE seller_id = $seller_id AND is_read = 0");
if ($unread_res) {
    $row = $unread_res->fetch_assoc();
    $unread_count = intval($row['cnt'] ?? 0);
} else {
    error_log('notifications.php: unread count query failed - ' . $conn->error);
}
if (!empty($debug_notifications)) {
    error_log(sprintf('NOTIF_DEBUG: seller_id=%d unread_count=%d', $seller_id, $unread_count));
}

$notifications = [];

$limit = intval($limit);
$offset = intval($offset);
$query = "SELECT n.*, p.name as product_name, u.first_name, u.last_name
          FROM notifications n
          LEFT JOIN products p ON n.product_id = p.id
          LEFT JOIN users u ON n.buyer_id = u.id
          WHERE n.seller_id = ?
          ORDER BY n.created_at DESC
          LIMIT $limit OFFSET $offset";
$stmt = $conn->prepare($query);
if ($stmt) {
    $stmt->bind_param("i", $seller_id);
    $stmt->execute();
    
    if (method_exists($stmt, 'get_result')) {
        $res = $stmt->get_result();
        if ($res) {
            $notifications = $res->fetch_all(MYSQLI_ASSOC);
        }
    } else {
        $meta = $stmt->result_metadata();
        if ($meta) {
            $fields = [];
            $row = [];
            while ($field = $meta->fetch_field()) {
                $fields[] = &$row[$field->name];
            }
            call_user_func_array([$stmt, 'bind_result'], $fields);
            $notifications = [];
            while ($stmt->fetch()) {
                $rec = [];
                foreach ($row as $key => $val) {
                    $rec[$key] = $val;
                }
                $notifications[] = $rec;
            }
        }
    }
    if (!empty($debug_notifications)) {
        error_log("NOTIF_DEBUG: notifications.php - Fetched " . count($notifications) . " rows for seller_id=$seller_id, unread_count=$unread_count");
        error_log("NOTIF_DEBUG: query=" . $query);
    }
    if (empty($notifications) && $unread_count > 0) {
        error_log("DEBUG: notifications.php - MISMATCH! Query: $query");
        
        $test_res = $conn->query("SELECT COUNT(*) as cnt FROM notifications WHERE seller_id = $seller_id");
        if ($test_res) {
            $test_row = $test_res->fetch_assoc();
            error_log("DEBUG: Raw count query returned: " . $test_row['cnt']);
        }
    }
    $stmt->close();
} else {
    error_log('notifications.php: prepare() failed for notifications select - ' . $conn->error . ' -- Query: ' . $query);
}

$total = 0;
$count_stmt = $conn->prepare("SELECT COUNT(*) as total FROM notifications WHERE seller_id = ?");
if ($count_stmt) {
    $count_stmt->bind_param("i", $seller_id);
    $count_stmt->execute();
    if (method_exists($count_stmt, 'get_result')) {
        $c_res = $count_stmt->get_result();
        if ($c_res) {
            $total = intval($c_res->fetch_assoc()['total'] ?? 0);
        }
    } else {
        $c_meta = $count_stmt->result_metadata();
        if ($c_meta) {
            $c_fields = [];
            $c_row = [];
            while ($f = $c_meta->fetch_field()) {
                $c_fields[] = &$c_row[$f->name];
            }
            call_user_func_array([$count_stmt, 'bind_result'], $c_fields);
            if ($count_stmt->fetch()) {
                $total = intval($c_row['total'] ?? 0);
            }
        }
    }
    if (!empty($debug_notifications)) {
        error_log(sprintf('NOTIF_DEBUG: total_notifications_for_seller=%d', $total));
    }
    $count_stmt->close();
} else {
    error_log('notifications.php: prepare() failed for count select - ' . $conn->error);
}

$conn->close();

$page_title = 'الإشعارات';
include __DIR__ . '/../includes/header.php';
?>

<div class="container my-4">
    <div class="row">
        <div class="col-md-12">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2><i class="fas fa-bell"></i> الإشعارات</h2>
                <?php if ($unread_count > 0): ?>
                    <span class="badge bg-danger" style="font-size:1rem;padding:8px 12px;">
                        <?php echo $unread_count; ?> غير مقروءة
                    </span>
                <?php endif; ?>
            </div>

            <?php if (empty($notifications)): ?>
                <div class="alert alert-info text-center" style="padding:40px;">
                    <i class="fas fa-inbox" style="font-size:3rem;color: var(--text-muted);"></i>
                    <p class="mt-3 mb-0"><strong>لا توجد إشعارات في الوقت الحالي</strong></p>
                </div>
            <?php else: ?>
                <div class="list-group">
                    <?php foreach ($notifications as $notif): 
                        $notif_type = $notif['type'] ?? '';
                        
                        if ($notif_type === 'rating') {
                            $color = '#ffc107';
                        } elseif ($notif_type === 'question') {
                            $color = '#0d6efd';
                        } elseif ($notif_type === 'answer') {
                            $color = '#28a745';
                        } elseif ($notif_type === 'expiry_3days') {
                            $color = '#ffc107';
                        } elseif ($notif_type === 'expiry_1day') {
                            $color = '#f57c00';
                        } elseif ($notif_type === 'expired_today') {
                            $color = '#dc3545';
                        } else {
                            $color = '#6c757d';
                        }
                        $type_names = [
                            'rating' => 'تقييم',
                            'question' => 'سؤال',
                            'answer' => 'إجابة',
                            'vote' => 'تصويت',
                            'expiry_3days' => 'انقضاء قريب',
                            'expiry_1day' => 'إنتهاء غداً',
                            'expired_today' => 'منتهي اليوم'
                        ];
                    ?>
                    <div class="list-group-item list-group-item-action <?php echo $notif['is_read'] ? '' : 'bg-light'; ?>" style="border-left:4px solid <?php echo $color; ?>; padding:1rem;margin-bottom:0.5rem;">
                        
                        <div class="d-flex justify-content-between align-items-start">
                            <div class="flex-grow-1">
                                <div class="mb-2">
                                    <span class="badge" style="background:<?php echo $color; ?>;">
                                        <?php echo $type_names[$notif['type']] ?? $notif['type']; ?>
                                    </span>
                                    <?php if (!$notif['is_read']): ?>
                                        <span class="badge bg-danger ms-2">جديد</span>
                                    <?php endif; ?>
                                </div>
                                
                                <h6 class="mb-1"><?php echo htmlspecialchars($notif['product_name'] ?? 'منتج غير محدد'); ?></h6>
                                <p class="mb-2"><?php echo nl2br(htmlspecialchars($notif['message'])); ?></p>
                                
                                <small class="text-muted">
                                    <i class="far fa-clock"></i> 
                                    <?php echo date('Y-m-d H:i', strtotime($notif['created_at'])); ?>
                                </small>
                                
                                <?php if ($notif['type'] === 'rating' && $notif['rating_id']): ?>
                                    <div class="mt-2">
                                        <a href="<?php echo SITE_URL; ?>/product_details.php?id=<?php echo $notif['product_id']; ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-eye"></i> عرض التقييم
                                        </a>
                                    </div>
                                <?php elseif ($notif['type'] === 'question' && $notif['question_id']): ?>
                                    <div class="mt-2">
                                        <a href="<?php echo SITE_URL; ?>/product_details.php?id=<?php echo $notif['product_id']; ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-reply"></i> الرد على السؤال
                                        </a>
                                    </div>
                                <?php elseif (in_array($notif['type'], ['expiry_3days','expiry_1day','expired_today'])): ?>
                                    <div class="mt-2">
                                        <a href="<?php echo SITE_URL; ?>/seller/edit_product.php?id=<?php echo $notif['product_id']; ?>" class="btn btn-sm btn-outline-warning">
                                            <i class="fas fa-edit"></i> إدارة المنتج
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <div style="margin-right:1rem;">
                                <?php if (!$notif['is_read']): ?>
                                    <form method="POST" style="display:inline;">
                                        <?php csrf_field(); ?>
                                        <input type="hidden" name="notification_id" value="<?php echo $notif['id']; ?>">
                                        <button type="submit" name="mark_as_read" class="btn btn-sm btn-secondary" title="تحديد كمقروء">
                                            <i class="fas fa-check"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Pagination -->
                <?php if ($total > $limit): ?>
                <nav class="mt-4">
                    <ul class="pagination justify-content-center">
                        <?php 
                        $total_pages = ceil($total / $limit);
                        for ($i = 1; $i <= $total_pages; $i++): 
                        ?>
                            <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                    </ul>
                </nav>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
