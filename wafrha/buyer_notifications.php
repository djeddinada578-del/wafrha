<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/csrf.php';
requireLogin();

if (!isBuyer()) {
    header('Location: ' . SITE_URL . '/index.php');
    exit;
}

$buyer_id = $_SESSION['user_id'];
$page = intval($_GET['page'] ?? 1);
$limit = 20;
$offset = ($page - 1) * $limit;

$conn = getDBConnection();


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_as_read'])) {
    
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        header('Location: buyer_notifications.php?error=invalid_token');
        exit;
    }
    $notif_id = intval($_POST['notification_id']);
    $mark_stmt = $conn->prepare("UPDATE buyer_notifications SET is_read = 1 WHERE id = ? AND buyer_id = ?");
    if ($mark_stmt) {
        $mark_stmt->bind_param("ii", $notif_id, $buyer_id);
        $mark_stmt->execute();
        $mark_stmt->close();
    }
}


$unread_count = 0;
$unread_stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM buyer_notifications WHERE buyer_id = ? AND is_read = 0");
$unread_stmt->bind_param("i", $buyer_id);
$unread_stmt->execute();
$unread_res = $unread_stmt->get_result();
$unread_stmt->close();
if ($unread_res) {
    $row = $unread_res->fetch_assoc();
    $unread_count = intval($row['cnt'] ?? 0);
}


$notifications = [];
$limit = intval($limit);
$offset = intval($offset);
$query = "SELECT bn.*, p.name as product_name, u.first_name, u.last_name, u.id as seller_id
          FROM buyer_notifications bn
          LEFT JOIN products p ON bn.product_id = p.id
          LEFT JOIN users u ON bn.seller_id = u.id
          WHERE bn.buyer_id = ?
          ORDER BY bn.created_at DESC
          LIMIT $limit OFFSET $offset";
$stmt = $conn->prepare($query);
if ($stmt) {
    $stmt->bind_param("i", $buyer_id);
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
    $stmt->close();
}


$total = 0;
$count_stmt = $conn->prepare("SELECT COUNT(*) as total FROM buyer_notifications WHERE buyer_id = ?");
if ($count_stmt) {
    $count_stmt->bind_param("i", $buyer_id);
    $count_stmt->execute();
    $c_res = $count_stmt->get_result();
    if ($c_res) {
        $total = intval($c_res->fetch_assoc()['total'] ?? 0);
    }
    $count_stmt->close();
}

$conn->close();

$page_title = 'الإشعارات';
include __DIR__ . '/includes/header.php';
?>

<div class="container my-4">
    <div class="row">
        <div class="col-md-12">
            <div class="card" style="border: 2px solid var(--border-color); background: var(--card-bg);">
                <div class="card-header" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--accent-color) 100%); color: #fff;">
                    <i class="fas fa-bell"></i> الإشعارات
                    <?php if ($unread_count > 0): ?>
                        <span class="badge bg-danger" style="float: left; font-size: 1rem;">
                            <?php echo $unread_count; ?> غير مقروءة
                        </span>
                    <?php endif; ?>
                </div>
                
                <div class="card-body p-0">
                    <?php if (empty($notifications)): ?>
                        <div class="alert alert-info text-center" style="margin: 0; padding: 60px; border: 0;">
                            <i class="fas fa-inbox fa-4x mb-3" style="color: var(--text-muted);"></i>
                            <p style="margin-top: 1rem;"><strong>لا توجد إشعارات بعد</strong></p>
                        </div>
                    <?php else: ?>
                        <div class="list-group list-group-flush">
                            <?php foreach ($notifications as $notif): ?>
                            <div class="list-group-item list-group-item-action p-3" style="background: <?php echo $notif['is_read'] ? 'var(--card-bg)' : 'rgba(0,123,255,0.03)'; ?>; border-left: 4px solid <?php echo $notif['is_read'] ? 'transparent' : 'rgba(0,123,255,0.4)'; ?>;">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div style="flex: 1;">
                                        <h6 style="margin-bottom: 0.5rem; color: var(--text-light);">
                                            <?php echo getNotificationIcon($notif['type']); ?>
                                            <?php echo htmlspecialchars($notif['product_name'] ?? 'منتج'); ?>
                                        </h6>
                                        <p style="margin: 0.5rem 0; color: var(--text-light);">
                                            <?php echo htmlspecialchars($notif['message']); ?>
                                        </p>
                                        <small class="text-muted">
                                            <i class="fas fa-clock"></i>
                                            <?php echo date('Y-m-d H:i', strtotime($notif['created_at'])); ?>
                                        </small>
                                    </div>
                                    <div class="ms-3">
                                        <?php if (empty($notif['is_read'])): ?>
                                        <form method="POST" style="display: inline;">
                                            <?php csrf_field(); ?>
                                            <input type="hidden" name="notification_id" value="<?php echo $notif['id']; ?>">
                                            <button type="submit" name="mark_as_read" class="btn btn-sm btn-outline-primary" title="تحديد كمقروؤة">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Pagination -->
            <?php if ($total > $limit): ?>
            <nav aria-label="Page navigation" class="mt-4">
                <ul class="pagination justify-content-center">
                    <?php
                    $pages = ceil($total / $limit);
                    for ($i = 1; $i <= $pages; $i++):
                    ?>
                        <li class="page-item <?php echo $page === $i ? 'active' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $i; ?>">
                                <?php echo $i; ?>
                            </a>
                        </li>
                    <?php endfor; ?>
                </ul>
            </nav>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php
function getNotificationIcon($type) {
    $icons = [
        'answer' => '<i class="fas fa-reply" style="color: var(--primary-color);"></i>',
        'question' => '<i class="fas fa-question-circle" style="color: var(--accent-color);"></i>',
        'rating' => '<i class="fas fa-star" style="color: #ffc107;"></i>',
        'seller_reply' => '<i class="fas fa-comment-dots" style="color: #17a2b8;"></i>',
        'order_confirmation' => '<i class="fas fa-check-circle" style="color: #28a745;"></i>',
        'order_rejection' => '<i class="fas fa-times-circle" style="color: #dc3545;"></i>',
        'order_shipped' => '<i class="fas fa-truck" style="color: #6c757d;"></i>',
    ];
    return $icons[$type] ?? '<i class="fas fa-bell"></i>';
}

include __DIR__ . '/includes/footer.php';
?>
