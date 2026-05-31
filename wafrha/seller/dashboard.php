<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/csrf.php';
requireSeller();

expirePendingOrders();

$conn = getDBConnection();
$user_id = intval($_SESSION['user_id']);
$total_products = 0;
$result = $conn->query("SELECT COUNT(*) as count FROM products WHERE seller_id = $user_id");
if ($result) {
    $total_products = $result->fetch_assoc()['count'];
}

$active_products = 0;
$result = $conn->query("SELECT COUNT(*) as count FROM products WHERE seller_id = $user_id AND status = 'active'");
if ($result) {
    $active_products = $result->fetch_assoc()['count'];
}

$total_orders = 0;
$result = $conn->query("SELECT COUNT(*) as count FROM orders WHERE seller_id = $user_id");
if ($result) {
    $total_orders = $result->fetch_assoc()['count'];
}

$pending_orders = 0;
$result = $conn->query("SELECT COUNT(*) as count FROM orders WHERE seller_id = $user_id AND status = 'pending'");
if ($result) {
    $pending_orders = $result->fetch_assoc()['count'];
}

$products = [];
$result = $conn->query("SELECT p.*, c.name_ar as category_name,
    (SELECT COUNT(*) FROM orders WHERE product_id = p.id) as order_count
    FROM products p 
    LEFT JOIN categories c ON p.category_id = c.id 
    WHERE p.seller_id = $user_id 
    ORDER BY p.created_at DESC");
if ($result) {
    $products = $result->fetch_all(MYSQLI_ASSOC);
}

$recent_orders = [];
$result = $conn->query("SELECT o.*, p.name as product_name,
    u.first_name as buyer_first, u.last_name as buyer_last
    FROM orders o 
    LEFT JOIN products p ON o.product_id = p.id 
    LEFT JOIN users u ON o.buyer_id = u.id 
    WHERE o.seller_id = $user_id 
    ORDER BY o.created_at DESC 
    LIMIT 10");
if ($result) {
    $recent_orders = $result->fetch_all(MYSQLI_ASSOC);
}

$pending_orders_list = [];
$result = $conn->query("SELECT o.*, p.name as product_name,
    u.first_name as buyer_first, u.last_name as buyer_last
    FROM orders o 
    LEFT JOIN products p ON o.product_id = p.id 
    LEFT JOIN users u ON o.buyer_id = u.id 
    WHERE o.seller_id = $user_id AND o.status = 'pending'
    ORDER BY o.created_at DESC 
    LIMIT 10");
if ($result) {
    $pending_orders_list = $result->fetch_all(MYSQLI_ASSOC);
}

$conn->close();

$page_title = 'لوحة البائع';
include __DIR__ . '/../includes/header.php';
?>

<!-- Pending Orders Alert -->
<?php if ($pending_orders > 0): ?>
<div class="alert alert-warning alert-dismissible fade show mb-4" role="alert">
    <div class="d-flex align-items-center">
        <i class="fas fa-exclamation-triangle me-3 fa-2x"></i>
        <div>
            <h4 class="alert-heading">لديك طلبات معلقة!</h4>
            <p class="mb-0">يوجد <strong><?php echo $pending_orders; ?></strong> طلب(بات) بانتظار التأكيد. 
                <a href="<?php echo SITE_URL; ?>/seller/orders_management.php" style="color: var(--primary-color); font-weight: bold;">عرض الطلبات المعلقة</a>
            </p>
        </div>
    </div>
</div>
<?php endif; ?>

<?php

$exp_conn = getDBConnection();
$today = date('Y-m-d');
$in3 = date('Y-m-d', strtotime('+3 days'));
$exp_res = $exp_conn->query("SELECT id, name, expiry_date, seller_id FROM products WHERE seller_id = $user_id AND status = 'active' AND expiry_date BETWEEN '$today' AND '$in3' ORDER BY expiry_date ASC");
$expiring = $exp_res ? $exp_res->fetch_all(MYSQLI_ASSOC) : [];
$exp_conn->close();
?>
<?php if (!empty($expiring)): ?>
<div class="mb-4">
    <div class="card border-danger">
        <div class="card-body">
            <h5 class="mb-2"><i class="fas fa-exclamation-circle text-danger"></i> تنبيهات انتهاء الصلاحية</h5>
            <?php foreach ($expiring as $ep): 
                $daysLeft = floor((strtotime($ep['expiry_date']) - strtotime($today)) / 86400);
                $cls = $daysLeft === 0 ? 'alert-danger' : ($daysLeft === 1 ? 'alert-warning' : 'alert-info');
            ?>
            <div class="alert <?php echo $cls; ?> py-2">
                <strong><?php echo htmlspecialchars($ep['name']); ?></strong>
                - <?php echo $daysLeft === 0 ? 'انتهت صلاحيته اليوم' : ($daysLeft === 1 ? 'ستنتهي غداً' : "ستنتهي بعد $daysLeft أيام"); ?>
                <a href="edit_product.php?id=<?php echo $ep['id']; ?>" class="btn btn-sm btn-outline-light float-start">إدارة</a>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="row mb-4">
    <div class="col-md-3 mb-3">
        <div class="card" style="border: 2px solid var(--border-color); background: var(--card-bg); box-shadow: 0 5px 15px rgba(220, 53, 69, 0.2); transition: all 0.3s;" onmouseover="this.style.transform='translateY(-5px)'; this.style.boxShadow='0 10px 25px rgba(220, 53, 69, 0.3)';" onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 5px 15px rgba(220, 53, 69, 0.2)';">
            <div class="card-body text-center" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--accent-color) 100%); border-radius: 8px; padding: 25px;">
                <i class="fas fa-box fa-3x mb-3" style="color: white; opacity: 0.9;"></i>
                <h5 style="color: white; margin-bottom: 10px;">إجمالي المنتجات</h5>
                <h2 style="color: white; font-weight: bold; font-size: 2.5rem;"><?php echo $total_products; ?></h2>
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card" style="border: 2px solid var(--border-color); background: var(--card-bg); box-shadow: 0 5px 15px rgba(40, 167, 69, 0.2); transition: all 0.3s;" onmouseover="this.style.transform='translateY(-5px)'; this.style.boxShadow='0 10px 25px rgba(40, 167, 69, 0.3)';" onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 5px 15px rgba(40, 167, 69, 0.2)';">
            <div class="card-body text-center" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%); border-radius: 8px; padding: 25px;">
                <i class="fas fa-check-circle fa-3x mb-3" style="color: white; opacity: 0.9;"></i>
                <h5 style="color: white; margin-bottom: 10px;">المنتجات النشطة</h5>
                <h2 style="color: white; font-weight: bold; font-size: 2.5rem;"><?php echo $active_products; ?></h2>
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-3">
        <a href="notifications.php" class="card" style="border: 2px solid var(--border-color); background: var(--card-bg); box-shadow: 0 5px 15px rgba(255, 193, 7, 0.2); transition: all 0.3s; text-decoration: none;" onmouseover="this.style.transform='translateY(-5px)'; this.style.boxShadow='0 10px 25px rgba(255, 193, 7, 0.3)';" onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 5px 15px rgba(255, 193, 7, 0.2)';">
            <div class="card-body text-center" style="background: linear-gradient(135deg, #ffc107 0%, #ffb300 100%); border-radius: 8px; padding: 25px;">
                <i class="fas fa-bell fa-3x mb-3" style="color: white; opacity: 0.9;"></i>
                <h5 style="color: white; margin-bottom: 10px;">الإشعارات</h5>
                <h2 style="color: white; font-weight: bold; font-size: 2.5rem;">
                    <?php 
                    $n_conn = getDBConnection();
                    $n_res = $n_conn->query("SELECT COUNT(*) as cnt FROM notifications WHERE seller_id = $user_id AND is_read = 0");
                    $n_count = $n_res->fetch_assoc()['cnt'];
                    $n_conn->close();
                    echo $n_count;
                    ?>
                </h2>
            </div>
        </a>
    </div>
    <div class="col-md-3 mb-3">
        <a href="manage_questions.php" class="card" style="border: 2px solid var(--border-color); background: var(--card-bg); box-shadow: 0 5px 15px rgba(23, 162, 184, 0.2); transition: all 0.3s; text-decoration: none;" onmouseover="this.style.transform='translateY(-5px)'; this.style.boxShadow='0 10px 25px rgba(23, 162, 184, 0.3)';" onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 5px 15px rgba(23, 162, 184, 0.2)';">
            <div class="card-body text-center" style="background: linear-gradient(135deg, #17a2b8 0%, #138496 100%); border-radius: 8px; padding: 25px;">
                <i class="fas fa-comments fa-3x mb-3" style="color: white; opacity: 0.9;"></i>
                <h5 style="color: white; margin-bottom: 10px;">الأسئلة والإجابات</h5>
                <h2 style="color: white; font-weight: bold; font-size: 2.5rem;">
                    <?php 
                    $q_conn = getDBConnection();
                    $q_res = $q_conn->query("SELECT COUNT(*) as cnt FROM product_questions pq 
                                           JOIN products p ON pq.product_id = p.id 
                                           WHERE p.seller_id = $user_id");
                    $q_count = $q_res->fetch_assoc()['cnt'];
                    $q_conn->close();
                    echo $q_count;
                    ?>
                </h2>
            </div>
        </a>
    </div>
</div>

<div class="row mb-4">
    <div class="col-md-3 mb-3">
        <a href="<?php echo SITE_URL; ?>/seller/orders_management.php" class="text-decoration-none">
            <div class="card" style="border: 2px solid var(--border-color); background: var(--card-bg); box-shadow: 0 5px 15px rgba(13, 110, 253, 0.2); transition: all 0.3s;" onmouseover="this.style.transform='translateY(-5px)'; this.style.boxShadow='0 10px 25px rgba(13, 110, 253, 0.3)';" onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 5px 15px rgba(13, 110, 253, 0.2)';">
                <div class="card-body text-center" style="background: linear-gradient(135deg, #0d6efd 0%, #0b5ed7 100%); border-radius: 8px; padding: 25px;">
                    <i class="fas fa-list fa-3x mb-3" style="color: white; opacity: 0.9;"></i>
                    <h5 style="color: white; margin-bottom: 10px;">الطلبات</h5>
                    <h2 style="color: white; font-weight: bold; font-size: 2.5rem;"><?php echo $total_orders; ?></h2>
                </div>
            </div>
        </a>
    </div>
    <div class="col-md-3 mb-3">
        <div class="card" style="border: 2px solid var(--border-color); background: var(--card-bg); box-shadow: 0 5px 15px rgba(255, 193, 7, 0.2); transition: all 0.3s;" onmouseover="this.style.transform='translateY(-5px)'; this.style.boxShadow='0 10px 25px rgba(255, 193, 7, 0.3)';" onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 5px 15px rgba(255, 193, 7, 0.2)';">
            <div class="card-body text-center" style="background: linear-gradient(135deg, #ffc107 0%, #ff9800 100%); border-radius: 8px; padding: 25px;">
                <i class="fas fa-clock fa-3x mb-3" style="color: white; opacity: 0.9;"></i>
                <h5 style="color: white; margin-bottom: 10px;">الطلبات المعلقة</h5>
                <h2 style="color: white; font-weight: bold; font-size: 2.5rem;"><?php echo $pending_orders; ?></h2>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-8">
        <div class="card mb-4" style="border: 2px solid var(--border-color); background: var(--card-bg); box-shadow: 0 10px 30px rgba(220, 53, 69, 0.2);">
            <div class="card-header d-flex justify-content-between align-items-center" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--accent-color) 100%); border-bottom: 3px solid var(--accent-color);">
                <h5 class="mb-0" style="color: white; font-weight: bold;">
                    <i class="fas fa-box"></i> منتجاتي
                </h5>
                <a href="add_product.php" class="btn btn-sm" style="background: white; color: var(--primary-color); border: none; font-weight: bold; transition: all 0.3s;" onmouseover="this.style.transform='translateY(-2px)'; this.style.boxShadow='0 5px 15px rgba(255,255,255,0.3)';" onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='none';">
                    <i class="fas fa-plus"></i> إضافة منتج جديد
                </a>
            </div>
            <div class="card-body" style="background: var(--card-bg);">
                <?php if (empty($products)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-box-open fa-4x mb-3" style="color: var(--text-muted);"></i>
                    <p style="color: var(--text-light);">لا توجد منتجات. <a href="add_product.php" style="color: var(--primary-color);">أضف منتجك الأول</a></p>
                </div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0" style="color: var(--text-light);">
                        <thead style="background: var(--secondary-color); border-bottom: 2px solid var(--border-color);">
                            <tr>
                                <th style="color: var(--text-light); border-color: var(--border-color);"><i class="fas fa-image"></i> الصورة</th>
                                <th style="color: var(--text-light); border-color: var(--border-color);"><i class="fas fa-tag"></i> الاسم</th>
                                <th style="color: var(--text-light); border-color: var(--border-color);"><i class="fas fa-folder"></i> القسم</th>
                                <th style="color: var(--text-light); border-color: var(--border-color);"><i class="fas fa-dollar-sign"></i> السعر</th>
                                <th style="color: var(--text-light); border-color: var(--border-color);"><i class="fas fa-sort-numeric-up"></i> الكمية</th>
                                <th style="color: var(--text-light); border-color: var(--border-color);"><i class="fas fa-shopping-cart"></i> الطلبات</th>
                                <th style="color: var(--text-light); border-color: var(--border-color);"><i class="fas fa-info-circle"></i> الحالة</th>
                                <th style="color: var(--text-light); border-color: var(--border-color);"><i class="fas fa-cog"></i> الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($products as $product): ?>
                            <tr style="border-color: var(--border-color); transition: all 0.3s;">
                                <td style="border-color: var(--border-color);">
                                    <?php if ($product['image']): ?>
                                    <img src="<?php echo UPLOAD_URL . 'products/' . $product['image']; ?>" 
                                         style="width: 60px; height: 60px; object-fit: cover; border: 2px solid var(--border-color); border-radius: 8px;" 
                                         class="rounded">
                                    <?php else: ?>
                                    <div style="width: 60px; height: 60px; background: var(--secondary-color); border: 2px solid var(--border-color); border-radius: 8px; display: flex; align-items: center; justify-content: center;">
                                        <i class="fas fa-image" style="color: var(--text-muted);"></i>
                                    </div>
                                    <?php endif; ?>
                                </td>
                                <td style="border-color: var(--border-color); color: var(--text-light); font-weight: bold;"><?php echo htmlspecialchars($product['name']); ?></td>
                                <td style="border-color: var(--border-color); color: var(--text-muted);"><?php echo htmlspecialchars($product['category_name']); ?></td>
                                <td style="border-color: var(--border-color); color: var(--primary-color); font-weight: bold;"><?php echo number_format($product['price'], 2); ?> دج</td>
                                <td style="border-color: var(--border-color); color: var(--text-light);"><?php echo $product['quantity']; ?></td>
                                <td style="border-color: var(--border-color); color: var(--text-light);">
                                    <span class="badge" style="background: var(--primary-color); color: white; padding: 5px 10px; border-radius: 5px;">
                                        <?php echo $product['order_count']; ?>
                                    </span>
                                </td>
                                <td style="border-color: var(--border-color);">
                                    <?php 
                                    $statuses = ['active' => 'نشط', 'inactive' => 'غير نشط', 'sold' => 'مباع'];
                                    $badge_colors = ['active' => '#28a745', 'inactive' => '#6c757d', 'sold' => '#ffc107'];
                                    ?>
                                    <span class="badge" style="background: <?php echo $badge_colors[$product['status']]; ?>; color: white; padding: 5px 10px; border-radius: 5px;">
                                        <?php echo $statuses[$product['status']]; ?>
                                    </span>
                                </td>
                                <td style="border-color: var(--border-color);">
                                    <div class="d-flex gap-2 justify-content-center">
                                        <a href="edit_product.php?id=<?php echo $product['id']; ?>"
                                           class="btn btn-sm"
                                           style="background: #0d6efd; color: white; border: none; font-weight: bold;"
                                           onmouseover="this.style.background='#0b5ed7';"
                                           onmouseout="this.style.background='#0d6efd';">
                                            <i class="fas fa-edit"></i> تعديل
                                        </a>
                                        <a href="delete_product.php?id=<?php echo $product['id']; ?>" 
                                           class="btn btn-sm"
                                           style="background: #dc3545; color: white; border: none; font-weight: bold;"
                                           onclick="return confirm('هل أنت متأكد أنك تريد حذف هذا المنتج؟');"
                                           onmouseover="this.style.background='#c82333';"
                                           onmouseout="this.style.background='#dc3545';">
                                            <i class="fas fa-trash"></i> حذف
                                        </a>
                                    </div>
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
    
    <div class="col-md-4">
        <div class="card" style="border: 2px solid var(--border-color); background: var(--card-bg); box-shadow: 0 10px 30px rgba(220, 53, 69, 0.2);">
            <div class="card-header" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--accent-color) 100%); border-bottom: 3px solid var(--accent-color);">
                <h5 class="mb-0" style="color: white; font-weight: bold;">
                    <i class="fas fa-bell"></i> الطلبات الأخيرة
                </h5>
            </div>
            <div class="card-body" style="background: var(--card-bg); max-height: 500px; overflow-y: auto;">
                <?php if (empty($recent_orders)): ?>
                <div class="text-center py-4">
                    <i class="fas fa-inbox fa-3x mb-3" style="color: var(--text-muted);"></i>
                    <p style="color: var(--text-muted);">لا توجد طلبات</p>
                </div>
                <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($recent_orders as $order): ?>
                    <div class="list-group-item mb-2" style="background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 8px; transition: all 0.3s;" onmouseover="this.style.background='var(--secondary-color)'; this.style.borderColor='var(--primary-color)'; this.style.transform='translateX(-3px)';" onmouseout="this.style.background='var(--card-bg)'; this.style.borderColor='var(--border-color)'; this.style.transform='translateX(0)';">
                        <div class="d-flex align-items-start">
                            <i class="fas fa-shopping-bag me-2 mt-1" style="color: var(--primary-color);"></i>
                            <div class="flex-grow-1">
                                <strong style="color: var(--text-light); display: block; margin-bottom: 5px;"><?php echo htmlspecialchars($order['product_name']); ?></strong>
                                <small style="color: var(--text-muted); display: block; margin-bottom: 3px;">
                                    <i class="fas fa-user"></i> من: <?php echo htmlspecialchars($order['buyer_first'] . ' ' . $order['buyer_last']); ?>
                                </small>
                                <small style="color: var(--text-muted);">
                                    <i class="fas fa-clock"></i> <?php echo date('Y-m-d H:i', strtotime($order['created_at'])); ?>
                                </small>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Pending Orders Section -->
<?php if (!empty($pending_orders_list)): ?>
<div class="row mt-5" id="pending-orders">
    <div class="col-md-12">
        <div class="card" style="border: 2px solid var(--border-color); background: var(--card-bg); box-shadow: 0 10px 30px rgba(220, 53, 69, 0.2);">
            <div class="card-header" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--accent-color) 100%); border-bottom: 3px solid var(--accent-color);">
                <h5 class="mb-0" style="color: white; font-weight: bold;">
                    <i class="fas fa-hourglass-half"></i> الطلبات المعلقة (<?php echo count($pending_orders_list); ?>)
                </h5>
            </div>
            <div class="card-body" style="background: var(--card-bg);">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead style="background: var(--secondary-color);">
                            <tr>
                                <th>رقم الطلب</th>
                                <th>العميل</th>
                                <th>المنتج</th>
                                <th>الكمية</th>
                                <th>المبلغ</th>
                                <th>التاريخ</th>
                                <th>الإجراء</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pending_orders_list as $order): ?>
                            <tr style="border-color: var(--border-color);">
                                <td style="color: var(--text-light);"><strong>#<?php echo htmlspecialchars($order['id']); ?></strong></td>
                                <td style="color: var(--text-light);"><?php echo htmlspecialchars($order['buyer_first'] . ' ' . $order['buyer_last']); ?></td>
                                <td><?php echo htmlspecialchars($order['product_name']); ?></td>
                                <td><span class="badge bg-info"><?php echo $order['quantity']; ?></span></td>
                                <td class="fw-bold">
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
                                </td>
                                <td><?php echo date('Y-m-d', strtotime($order['created_at'])); ?></td>
                                <td>
                                    <a href="<?php echo SITE_URL; ?>/seller/confirm_order.php?id=<?php echo $order['id']; ?>" 
                                       class="btn btn-sm btn-warning">
                                        <i class="fas fa-check"></i> تأكيد
                                    </a>
                                    <button type="button" class="btn btn-sm btn-danger ms-1" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="
                                        <i class="fas fa-times"></i> رفض
                                    </button>
                                    
                                    <!-- Reject Modal for dashboard -->
                                    <div class="modal fade" id="dashboardRejectModal<?php echo $order['id']; ?>" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <div class="modal-content">
                                                <div class="modal-header bg-danger text-white">
                                                    <h5 class="modal-title"><i class="fas fa-times-circle"></i> رفض الطلب 
                                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                                </div>
                                                <form method="POST" action="<?php echo SITE_URL; ?>/confirm_order_action.php" class="dashboard-reject-form" data-order-id="<?php echo $order['id']; ?>">
                                                    <?php csrf_field(); ?>
                                                    <div class="modal-body">
                                                        <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                                        <input type="hidden" name="action" value="reject">

                                                        <div class="mb-3">
                                                            <label for="dashboard_rejection_reason_<?php echo $order['id']; ?>" class="form-label">
                                                                <strong>سبب الرفض</strong>
                                                            </label>
                                                            <textarea class="form-control dashboard-rejection-textarea"
                                                                      id="dashboard_rejection_reason_<?php echo $order['id']; ?>"
                                                                      name="rejection_reason"
                                                                      rows="4" required
                                                                      placeholder="أدخل سبب رفض الطلب (سيتم إرساله للعميل)"
                                                                      style="resize: vertical; min-height: 100px;"></textarea>
                                                            <small class="form-text text-muted">هذا السبب سيتم إرساله للعميل عبر الإشعار والبريد الإلكتروني</small>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                                                        <button type="submit" class="btn btn-danger dashboard-reject-btn" data-order-id="<?php echo $order['id']; ?>">
                                                            <i class="fas fa-times"></i> تأكيد الرفض
                                                        </button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script>

document.addEventListener('DOMContentLoaded', function() {    
    if (typeof $ !== 'undefined' && $.fn.modal) {
        const originalShow = $.fn.modal.Constructor.prototype.show;
        $.fn.modal.Constructor.prototype.show = function() {
            
            this.$element.removeClass('fade');
            return originalShow.apply(this, arguments);
        };
    }
    
    const rejectionTextareas = document.querySelectorAll('.dashboard-rejection-textarea');
    const rejectForms = document.querySelectorAll('.dashboard-reject-form');
    const rejectBtns = document.querySelectorAll('.dashboard-reject-btn');

    rejectionTextareas.forEach(function(textarea) {
        
        textarea.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
            }
        });

        
        textarea.addEventListener('input', function() {
            
            requestAnimationFrame(() => {
                this.style.height = 'auto';
                const newHeight = Math.min(this.scrollHeight, 200); 
                this.style.height = newHeight + 'px';
            });
        });
    });

    
    rejectForms.forEach(function(form) {
        form.addEventListener('submit', function(e) {
            const orderId = form.getAttribute('data-order-id');
            const textarea = document.getElementById('dashboard_rejection_reason_' + orderId);
            const reason = textarea.value.trim();

            if (reason.length < 10) {
                e.preventDefault();
                alert('يجب أن يكون سبب الرفض على الأقل 10 أحرف');
                textarea.focus();
                return false;
            }

            
            const btn = document.querySelector('.dashboard-reject-btn[data-order-id="' + orderId + '"]');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الرفض...';
            }
        });
    });

    
    document.querySelectorAll('[id^="dashboardRejectModal"]').forEach(function(modal) {
        modal.addEventListener('hide.bs.modal', function(e) {
            const orderId = modal.id.replace('dashboardRejectModal', '');
            const textarea = document.getElementById('dashboard_rejection_reason_' + orderId);
            if (textarea && textarea.value.trim() !== '' && !confirm('سيتم إلغاء كتابة سبب الرفض. هل أنت متأكد؟')) {
                e.preventDefault();
            }
        });
    });

    
    document.addEventListener('mouseover', function(e) {
        if (document.body.classList.contains('modal-open')) {
            
            const modal = document.querySelector('.modal.show');
            if (modal && !modal.contains(e.target)) {
                e.stopPropagation();
                e.preventDefault();
            }
        }
    }, true);

    
    document.addEventListener('mouseenter', function(e) {
        if (document.body.classList.contains('modal-open')) {
            const modal = document.querySelector('.modal.show');
            if (modal && !modal.contains(e.target)) {
                
                e.target.style.transform = 'none !important';
                e.target.style.boxShadow = 'none !important';
                e.target.style.transition = 'none !important';
            }
        }
    }, true);
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

