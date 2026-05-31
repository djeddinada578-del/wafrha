<?php
require_once __DIR__ . '/../config/config.php';
requireAdmin();

$conn = getDBConnection();


$orders = $conn->query("SELECT o.*, p.name as product_name,
    u1.first_name as buyer_first, u1.last_name as buyer_last, u1.email as buyer_email,
    u2.first_name as seller_first, u2.last_name as seller_last, u2.email as seller_email
    FROM orders o 
    JOIN products p ON o.product_id = p.id 
    JOIN users u1 ON o.buyer_id = u1.id 
    JOIN users u2 ON o.seller_id = u2.id 
    ORDER BY o.created_at DESC")->fetch_all(MYSQLI_ASSOC);

$conn->close();

$page_title = 'إدارة الطلبات';
include __DIR__ . '/../includes/header.php';
?>

<div class="container-fluid">
    <div class="row mb-4">
        <div class="col-md-12">
            <h2><i class="fas fa-shopping-cart"></i> إدارة الطلبات</h2>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <?php if (empty($orders)): ?>
            <p class="text-muted text-center">لا توجد طلبات</p>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped table-hover">
                    <thead class="table-dark">
                        <tr>
                            <th>المنتج</th>
                            <th>المشتري</th>
                            <th>البائع</th>
                            <th>الحالة</th>
                            <th>السعر</th>
                            <th>التاريخ</th>
                            <th>الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $order): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($order['product_name']); ?></td>
                            <td>
                                <strong><?php echo htmlspecialchars($order['buyer_first'] . ' ' . $order['buyer_last']); ?></strong><br>
                                <small class="text-muted"><?php echo htmlspecialchars($order['buyer_email']); ?></small>
                            </td>
                            <td>
                                <strong><?php echo htmlspecialchars($order['seller_first'] . ' ' . $order['seller_last']); ?></strong><br>
                                <small class="text-muted"><?php echo htmlspecialchars($order['seller_email']); ?></small>
                            </td>
                            <td>
                                <?php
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
                                <span class="badge bg-<?php echo $color; ?>"><?php echo $label; ?></span>
                            </td>
                            <td class="fw-bold">
                                <?php
                                $final_price = floatval($order['total_price']);
                                $discount_amount = floatval($order['discount_applied'] ?? 0);
                                if ($discount_amount > 0):
                                    $original_price = $final_price + $discount_amount;
                                    $discount_pct = $original_price > 0 ? round(($discount_amount / $original_price) * 100) : 0;
                                ?>
                                    <div><small class="text-muted" style="text-decoration: line-through;"><?php echo number_format($original_price,2); ?> د.ج</small></div>
                                    <div class="text-success"><strong><?php echo number_format($final_price,2); ?> د.ج</strong>
                                        <span class="badge bg-success">-<?php echo number_format($discount_amount,2); ?> د.ج (<?php echo $discount_pct; ?>%)</span>
                                    </div>
                                <?php else: ?>
                                    <?php echo number_format($final_price, 2); ?> د.ج
                                <?php endif; ?>
                            </td>
                            <td><?php echo date('Y-m-d H:i', strtotime($order['created_at'])); ?></td>
                            <td>
                                <a href="order_details.php?id=<?php echo $order['id']; ?>" class="btn btn-sm btn-info" target="_blank">
                                    <i class="fas fa-eye"></i> عرض
                                </a>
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

<?php include __DIR__ . '/../includes/footer.php'; ?>
