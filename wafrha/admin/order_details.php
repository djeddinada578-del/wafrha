<?php
require_once __DIR__ . '/../config/config.php';
requireAdmin();

$order_id = intval($_GET['id'] ?? 0);

if ($order_id <= 0) {
    header('Location: ' . SITE_URL . '/admin/orders.php');
    exit;
}

$conn = getDBConnection();


$stmt = $conn->prepare("SELECT o.*, p.name as product_name, p.description as product_description, p.image,
    u1.first_name as buyer_first, u1.last_name as buyer_last, u1.email as buyer_email, u1.phone as buyer_phone,
    u2.first_name as seller_first, u2.last_name as seller_last, u2.email as seller_email, u2.phone as seller_phone
    FROM orders o 
    JOIN products p ON o.product_id = p.id 
    JOIN users u1 ON o.buyer_id = u1.id 
    JOIN users u2 ON o.seller_id = u2.id 
    WHERE o.id = ?");
$stmt->bind_param("i", $order_id);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();

if (!$order) {
    header('Location: ' . SITE_URL . '/admin/orders.php');
    exit;
}

$conn->close();

$page_title = 'تفاصيل الطلب';
include __DIR__ . '/../includes/header.php';

$status_colors = [
    'pending' => 'warning',
    'confirmed' => 'info',
    'shipped' => 'primary',
    'delivered' => 'success',
    'cancelled' => 'danger'
];
$status_labels = [
    'pending' => 'قيد الانتظار',
    'confirmed' => 'موثق',
    'shipped' => 'مشحون',
    'delivered' => 'تم التسليم',
    'cancelled' => 'ملغى'
];
$color = $status_colors[$order['status']] ?? 'secondary';
$label = $status_labels[$order['status']] ?? $order['status'];
?>

<div class="container-fluid">
    <div class="row mb-4">
        <div class="col-md-12">
            <a href="orders.php" class="btn btn-secondary mb-3">
                <i class="fas fa-arrow-left"></i> العودة للطلبات
            </a>
            <h2><i class="fas fa-receipt"></i> تفاصيل الطلب 
        </div>
    </div>

    <div class="row">
        <div class="col-md-6 mb-4">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">معلومات المشتري</h5>
                </div>
                <div class="card-body">
                    <p><strong>الاسم:</strong> <?php echo htmlspecialchars($order['buyer_first'] . ' ' . $order['buyer_last']); ?></p>
                    <p><strong>البريد الإلكتروني:</strong> <?php echo htmlspecialchars($order['buyer_email']); ?></p>
                    <p><strong>الهاتف:</strong> <?php echo htmlspecialchars($order['buyer_phone'] ?? '-'); ?></p>
                </div>
            </div>
        </div>

        <div class="col-md-6 mb-4">
            <div class="card">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0">معلومات البائع</h5>
                </div>
                <div class="card-body">
                    <p><strong>الاسم:</strong> <?php echo htmlspecialchars($order['seller_first'] . ' ' . $order['seller_last']); ?></p>
                    <p><strong>البريد الإلكتروني:</strong> <?php echo htmlspecialchars($order['seller_email']); ?></p>
                    <p><strong>الهاتف:</strong> <?php echo htmlspecialchars($order['seller_phone'] ?? '-'); ?></p>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-8 mb-4">
            <div class="card">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0">معلومات المنتج</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4">
                            <?php if ($order['image']): ?>
                                <img src="<?php echo UPLOAD_URL . 'products/' . htmlspecialchars($order['image']); ?>" 
                                     alt="<?php echo htmlspecialchars($order['product_name']); ?>"
                                     style="max-width: 100%; height: auto; border-radius: 8px;">
                            <?php else: ?>
                                <div class="alert alert-secondary text-center">لا توجد صورة</div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-8">
                            <p><strong>اسم المنتج:</strong> <?php echo htmlspecialchars($order['product_name']); ?></p>
                            <p><strong>الكمية:</strong> <?php echo $order['quantity']; ?></p>
                            <p><strong>السعر للوحدة:</strong> <?php echo number_format($order['total_price'] / $order['quantity'], 2); ?> DA</p>
                            <p><strong>السعر الإجمالي:</strong>
                                <?php
                                $final_price = floatval($order['total_price']);
                                $discount_amount = floatval($order['discount_applied'] ?? 0);
                                if ($discount_amount > 0):
                                    $original_price = $final_price + $discount_amount;
                                    $discount_pct = $original_price > 0 ? round(($discount_amount / $original_price) * 100) : 0;
                                ?>
                                    <div><small class="text-muted" style="text-decoration: line-through;"><?php echo number_format($original_price,2); ?> DA</small></div>
                                    <div><span class="badge bg-success" style="font-size: 1rem;"><?php echo number_format($final_price, 2); ?> DA</span>
                                        <span class="badge bg-warning ms-2">-<?php echo number_format($discount_amount,2); ?> DA (<?php echo $discount_pct; ?>%)</span>
                                    </div>
                                <?php else: ?>
                                    <span class="badge bg-success" style="font-size: 1rem;"><?php echo number_format($final_price, 2); ?> DA</span>
                                <?php endif; ?>
                            </p>
                            <?php if ($order['product_description']): ?>
                            <hr>
                            <p><strong>الوصف:</strong></p>
                            <p><?php echo htmlspecialchars($order['product_description']); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-4 mb-4">
            <div class="card">
                <div class="card-header bg-dark text-white">
                    <h5 class="mb-0">حالة الطلب</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <p><strong>الحالة:</strong></p>
                        <span class="badge bg-<?php echo $color; ?>" style="font-size: 1rem;"><?php echo $label; ?></span>
                    </div>
                    <div class="mb-3">
                        <p><strong>تاريخ الطلب:</strong><br><?php echo date('Y-m-d H:i', strtotime($order['created_at'])); ?></p>
                    </div>
                    <?php if ($order['points_earned']): ?>
                    <div class="mb-3">
                        <p><strong>النقاط المكتسبة:</strong><br><span class="badge bg-primary"><?php echo $order['points_earned']; ?> نقطة</span></p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
