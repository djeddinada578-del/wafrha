<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/csrf.php';
requireAdmin();


expirePendingOrders();

$conn = getDBConnection();
$total_users = 0;
$total_sellers = 0;
$pending_verifications = 0;
$total_products = 0;
$total_orders = 0;
$total_banners = 0;
$pending_sellers = [];
$recent_orders = [];
$result = $conn->query("SELECT COUNT(*) as count FROM users");
if ($result) {
    $total_users = $result->fetch_assoc()['count'];
}
$result = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'seller'");
if ($result) {
    $total_sellers = $result->fetch_assoc()['count'];
}
$result = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'seller' AND seller_verified = 0");
if ($result) {
    $pending_verifications = $result->fetch_assoc()['count'];
}
$result = $conn->query("SELECT COUNT(*) as count FROM products");
if ($result) {
    $total_products = $result->fetch_assoc()['count'];
}
$result = $conn->query("SELECT COUNT(*) as count FROM orders");
if ($result) {
    $total_orders = $result->fetch_assoc()['count'];
}
$result = $conn->query("SELECT COUNT(*) as count FROM banners");
if ($result) {
    $total_banners = $result->fetch_assoc()['count'];
}
$result = $conn->query("SELECT * FROM users WHERE role = 'seller' AND seller_verified = 0 ORDER BY created_at DESC");
if ($result) {
    $pending_sellers = $result->fetch_all(MYSQLI_ASSOC);
}
$result = $conn->query("SELECT o.*, p.name as product_name,
    u1.first_name as buyer_first, u1.last_name as buyer_last,
    u2.first_name as seller_first, u2.last_name as seller_last
    FROM orders o 
    LEFT JOIN products p ON o.product_id = p.id 
    LEFT JOIN users u1 ON o.buyer_id = u1.id 
    LEFT JOIN users u2 ON o.seller_id = u2.id 
    ORDER BY o.created_at DESC 
    LIMIT 10");
if ($result) {
    $recent_orders = $result->fetch_all(MYSQLI_ASSOC);
}

$conn->close();

$page_title = 'لوحة التحكم';
include __DIR__ . '/../includes/header.php';
?>

<div class="row mb-4">
    <div class="col-md-3 mb-3">
        <div class="card bg-primary text-white">
            <div class="card-body">
                <h5>إجمالي المستخدمين</h5>
                <h2><?php echo $total_users; ?></h2>
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card bg-info text-white">
            <div class="card-body">
                <h5>البائعون</h5>
                <h2><?php echo $total_sellers; ?></h2>
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card bg-warning text-white">
            <div class="card-body">
                <h5>في انتظار التحقق</h5>
                <h2><?php echo $pending_verifications; ?></h2>
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card bg-success text-white">
            <div class="card-body">
                <h5>المنتجات</h5>
                <h2><?php echo $total_products; ?></h2>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-6 mb-4">
        <div class="card">
            <div class="card-header">
                <h5><i class="fas fa-user-check"></i> البائعون في انتظار التحقق</h5>
            </div>
            <div class="card-body">
                <?php if (empty($pending_sellers)): ?>
                <p class="text-muted">لا توجد طلبات تحقق</p>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>الاسم</th>
                                <th>البريد</th>
                                <th>الهاتف</th>
                                <th>التاريخ</th>
                                <th>الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pending_sellers as $seller): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($seller['first_name'] . ' ' . $seller['last_name']); ?></td>
                                <td><?php echo htmlspecialchars($seller['email']); ?></td>
                                <td><?php echo htmlspecialchars($seller['phone'] ?: '-'); ?></td>
                                <td><?php echo date('Y-m-d', strtotime($seller['created_at'])); ?></td>
                                <td>
                                    <form method="POST" action="verify_seller.php" class="d-inline">
                                        <?php csrf_field(); ?>
                                        <input type="hidden" name="seller_id" value="<?php echo $seller['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-success">
                                            <i class="fas fa-check"></i> توثيق
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <div class="col-md-6 mb-4">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5><i class="fas fa-shopping-cart"></i> الطلبات الأخيرة</h5>
                <a href="orders.php" class="btn btn-sm btn-primary">عرض الكل</a>
            </div>
            <div class="card-body">
                <?php if (empty($recent_orders)): ?>
                <p class="text-muted">لا توجد طلبات</p>
                <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($recent_orders as $order): ?>
                    <div class="list-group-item">
                        <strong><?php echo htmlspecialchars($order['product_name']); ?></strong><br>
                        <small>المشتري: <?php echo htmlspecialchars($order['buyer_first'] . ' ' . $order['buyer_last']); ?></small><br>
                        <small>البائع: <?php echo htmlspecialchars($order['seller_first'] . ' ' . $order['seller_last']); ?></small><br>
                        <small class="text-muted"><?php echo date('Y-m-d H:i', strtotime($order['created_at'])); ?></small>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5><i class="fas fa-cog"></i> إدارة الموقع</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-3 mb-3">
                        <a href="products.php" class="btn btn-outline-primary w-100">
                            <i class="fas fa-box"></i> إدارة المنتجات
                        </a>
                    </div>
                    <div class="col-md-3 mb-3">
                        <a href="banners.php" class="btn btn-outline-primary w-100">
                            <i class="fas fa-image"></i> إدارة الإعلانات
                        </a>
                    </div>
                    <div class="col-md-3 mb-3">
                        <a href="categories.php" class="btn btn-outline-primary w-100">
                            <i class="fas fa-folder"></i> إدارة الأقسام
                        </a>
                    </div>
                    <div class="col-md-3 mb-3">
                        <a href="users.php" class="btn btn-outline-primary w-100">
                            <i class="fas fa-users"></i> إدارة المستخدمين
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>


