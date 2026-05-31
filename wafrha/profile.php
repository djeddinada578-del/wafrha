<?php
header('Content-Type: text/html; charset=utf-8');
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/loyalty_points.php';
require_once __DIR__ . '/includes/csrf.php';
requireLogin();

expirePendingOrders();

if (!function_exists('getUserLoyaltyInfo')) {
    function getUserLoyaltyInfo($user_id) {
        return array(
            'current_points' => 0,
            'available_discount' => 0,
            'discount_expires_at' => null,
            'next_reward' => null
        );
    }
}

if (!function_exists('cleanupExpiredDiscounts')) {
    function cleanupExpiredDiscounts($user_id) {
        return true;
    }
}

$conn = getDBConnection();
$user_id = intval($_SESSION['user_id']);

$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

$loyalty_info = null;
if ($user['role'] === 'buyer') {
    $loyalty_info = getUserLoyaltyInfo($user_id);
    
    cleanupExpiredDiscounts($user_id);
}

$orders = [];
$result = $conn->query("SELECT o.*, p.name as product_name, p.image as product_image, 
    u.first_name as seller_first, u.last_name as seller_last
    FROM orders o 
    LEFT JOIN products p ON o.product_id = p.id 
    LEFT JOIN users u ON o.seller_id = u.id 
    WHERE o.buyer_id = $user_id 
    ORDER BY o.created_at DESC");
if ($result) {
    $orders = $result->fetch_all(MYSQLI_ASSOC);
}

$seller_orders = [];
if (isSeller()) {
    $result = $conn->query("SELECT o.*, p.name as product_name, p.image as product_image,
        u.first_name as buyer_first, u.last_name as buyer_last
        FROM orders o 
        LEFT JOIN products p ON o.product_id = p.id 
        LEFT JOIN users u ON o.buyer_id = u.id 
        WHERE o.seller_id = $user_id 
        ORDER BY o.created_at DESC");
    if ($result) {
        $seller_orders = $result->fetch_all(MYSQLI_ASSOC);
    }
}

$page_title = 'الملف الشخصي';
include __DIR__ . '/includes/header.php';
?>

<div class="row">
    <div class="col-md-4 mb-4">
        <div class="card">
            <div class="card-body text-center">
                <i class="fas fa-user-circle fa-5x text-primary mb-3"></i>
                <h4><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></h4>
                <p class="text-muted"><?php echo htmlspecialchars($user['email']); ?></p>
                <p><strong>الدور:</strong> 
                    <?php 
                    $roles = ['buyer' => 'مشتري', 'seller' => 'بائع', 'admin' => 'مدير'];
                    echo $roles[$user['role']] ?? $user['role'];
                    ?>
                </p>
                <?php if ($user['role'] === 'seller'): ?>
                <p>
                    <strong>حالة التحقق:</strong> 
                    <?php if ($user['seller_verified']): ?>
                        <span class="badge bg-success">موثق</span>
                    <?php else: ?>
                        <span class="badge bg-warning">في انتظار التحقق</span>
                    <?php endif; ?>
                </p>
                <?php endif; ?>
            </div>
        </div>
        
        <?php if ($user['role'] === 'buyer'): ?>
        <div class="card mt-3">
            <div class="card-header bg-gradient" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
                <h5 class="mb-0"><i class="fas fa-coins"></i> نقاط الولاء</h5>
            </div>
            <div class="card-body">
                <div class="text-center mb-3">
                    <h2 class="text-primary mb-0"><?php echo number_format($loyalty_info['current_points']); ?></h2>
                    <p class="text-muted">نقطة حالية</p>
                </div>
                
                <?php if ($loyalty_info['available_discount'] > 0): ?>
                <div class="alert alert-success mb-3">
                    <strong><i class="fas fa-gift"></i> خصم متاح!</strong><br>
                    خصم <?php echo $loyalty_info['available_discount']; ?>% على مشترياتك التالية<br>
                    <small>صالح حتى: <?php echo $loyalty_info['discount_expires_at'] ? date('Y-m-d', strtotime($loyalty_info['discount_expires_at'])) : 'غير محدد'; ?></small>
                </div>
                <?php endif; ?>
                
                <?php if ($loyalty_info['next_reward']): ?>
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span>التقدم للخصم التالي:</span>
                        <strong><?php echo $loyalty_info['current_points']; ?> / <?php echo $loyalty_info['next_reward']['points_required']; ?></strong>
                    </div>
                    <div class="progress" style="height: 20px;">
                        <div class="progress-bar bg-gradient" role="progressbar" 
                             style="width: <?php echo $loyalty_info['next_reward']['progress_percentage']; ?>%; background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);"
                             aria-valuenow="<?php echo $loyalty_info['next_reward']['progress_percentage']; ?>" 
                             aria-valuemin="0" aria-valuemax="100">
                            <?php echo round($loyalty_info['next_reward']['progress_percentage']); ?>%
                        </div>
                    </div>
                    <small class="text-muted">
                        تحتاج <?php echo $loyalty_info['next_reward']['points_needed']; ?> نقطة إضافية للحصول على خصم <?php echo $loyalty_info['next_reward']['discount_percentage']; ?>%
                    </small>
                </div>
                <?php endif; ?>
                
                <div class="text-center">
                    <button class="btn btn-outline-primary btn-sm me-2" data-bs-toggle="modal" data-bs-target="#loyaltyInfoModal">
                        <i class="fas fa-info-circle"></i> كيف تكسب النقاط؟
                    </button>
                    <a href="loyalty_points.php" class="btn btn-outline-success btn-sm">
                        <i class="fas fa-chart-line"></i> تفاصيل النقاط
                    </a>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <div class="card mt-3">
            <div class="card-header">معلومات الحساب</div>
            <div class="card-body">
                <p><strong>رقم الهاتف:</strong> <?php echo htmlspecialchars($user['phone'] ?: 'غير محدد'); ?></p>
                <p><strong>تاريخ الميلاد:</strong> <?php echo $user['birth_date'] ? date('Y-m-d', strtotime($user['birth_date'])) : 'غير محدد'; ?></p>
                <p><strong>المدينة:</strong> <?php echo htmlspecialchars($user['city'] ?: 'غير محدد'); ?></p>
                    <div class="mt-3">
                        <a href="profile_edit.php" class="btn btn-outline-primary">تعديل الملف</a>
                    </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-8">
        <?php if (isset($_GET['success'])): ?>
        <?php 
        $success_message = '';
        $loyalty_info = '';
        
        switch ($_GET['success']) {
            case 'order_placed':
                $success_message = '<div class="alert alert-success"><i class="fas fa-check-circle"></i> تم تأكيد طلبك بنجاح! سيتم إعلام البائع بالطلب.</div>';
                break;
            case 'order_placed_with_discount':
                $success_message = '<div class="alert alert-success"><i class="fas fa-check-circle"></i> تم تأكيد طلبك بنجاح مع تطبيق الخصم! سيتم إعلام البائع بالطلب.</div>';
                break;
            default:
                $success_message = '<div class="alert alert-success"><i class="fas fa-check-circle"></i> تم تنفيذ العملية بنجاح!</div>';
                break;
        }
        echo $success_message;
        ?>
        
        <?php 
        
        if (isset($_GET['success']) && in_array(explode('&', $_GET['success'])[0], ['order_placed', 'order_placed_with_discount']) && $user['role'] === 'buyer') {
            
            $points_earned = isset($_GET['points_earned']) ? intval($_GET['points_earned']) : 0;
            $new_balance = isset($_GET['new_balance']) ? intval($_GET['new_balance']) : 0;
            
            if ($points_earned > 0) {
                
                if ($new_balance == 0) {
                    $new_balance = $user['loyalty_points'];
                }
                echo '<div class="alert alert-info"><i class="fas fa-coins text-warning"></i> <strong>مكافأة!</strong> اكتسبت ' . $points_earned . ' نقطة ولاء من هذا الشراء! <strong>رصيدك الجديد: ' . $new_balance . ' نقطة</strong>. <a href="loyalty_points.php" class="alert-link">عرض نقاطي</a></div>';
            } else {
                
                $recent_order = $conn->query("SELECT points_earned FROM orders WHERE buyer_id = $user_id ORDER BY created_at DESC LIMIT 1")->fetch_assoc();
                if ($recent_order && $recent_order['points_earned'] > 0) {
                    echo '<div class="alert alert-info"><i class="fas fa-coins text-warning"></i> <strong>مكافأة!</strong> اكتسبت ' . $recent_order['points_earned'] . ' نقطة ولاء من هذا الشراء. <a href="loyalty_points.php" class="alert-link">عرض نقاطي</a></div>';
                }
            }
        }
        ?>
        <?php endif; ?>
        
        <div class="card mb-4">
            <div class="card-header">
                <h5><i class="fas fa-shopping-cart"></i> طلباتي</h5>
            </div>
            <div class="card-body">
                <?php if (empty($orders)): ?>
                <p class="text-muted">لا توجد طلبات</p>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>المنتج</th>
                                <th>البائع</th>
                                <th>الكمية</th>
                                <th>السعر</th>
                                <th>الحالة</th>
                                <th>التاريخ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $order): ?>
                            <tr>
                                <td>
                                    <a href="product_details.php?id=<?php echo $order['product_id']; ?>">
                                        <?php echo htmlspecialchars($order['product_name']); ?>
                                    </a>
                                </td>
                                <td><?php echo htmlspecialchars($order['seller_first'] . ' ' . $order['seller_last']); ?></td>
                                <td><?php echo $order['quantity']; ?></td>
                                <td>
                                    <?php
                                    $final_price = floatval($order['total_price']);
                                    $discount_amount = floatval($order['discount_applied'] ?? 0);
                                    if ($discount_amount > 0):
                                        $original_price = $final_price + $discount_amount;
                                        $discount_pct = $original_price > 0 ? round(($discount_amount / $original_price) * 100) : 0;
                                    ?>
                                        <div><small class="text-muted" style="text-decoration: line-through;"><?php echo number_format($original_price,2); ?> DA</small></div>
                                        <div><strong class="text-success"><?php echo number_format($final_price,2); ?> DA</strong>
                                            <span class="badge bg-success">-<?php echo number_format($discount_amount,2); ?> دج (<?php echo $discount_pct; ?>%)</span>
                                        </div>
                                        <div><small class="text-muted">تم تطبيق خصم</small></div>
                                    <?php else: ?>
                                        <?php echo number_format($final_price, 2); ?> DA
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php 
                                    $statuses = [
                                        'pending' => ['text' => 'قيد الانتظار', 'class' => 'warning'],
                                        'confirmed' => ['text' => 'مؤكد', 'class' => 'info'],
                                        'shipped' => ['text' => 'شُحن', 'class' => 'primary'],
                                        'delivered' => ['text' => 'تم التسليم', 'class' => 'success'],
                                        'rejected' => ['text' => 'مرفوض', 'class' => 'danger'],
                                        'cancelled' => ['text' => 'ملغي', 'class' => 'secondary']
                                    ];
                                    $status = $statuses[$order['status']] ?? ['text' => $order['status'], 'class' => 'secondary'];
                                    ?>
                                    <span class="badge bg-<?php echo $status['class']; ?>"><?php echo $status['text']; ?></span>
                                    <?php if ($order['status'] === 'rejected' && !empty($order['rejection_reason'])): ?>
                                        <br><small class="text-danger">
                                            <strong>السبب:</strong> <?php echo nl2br(htmlspecialchars($order['rejection_reason'])); ?>
                                        </small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('Y-m-d', strtotime($order['created_at'])); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if (isSeller() && !empty($seller_orders)): ?>
        <div class="card">
            <div class="card-header">
                <h5><i class="fas fa-store"></i> طلبات البيع</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>المنتج</th>
                                <th>المشتري</th>
                                <th>الكمية</th>
                                <th>السعر</th>
                                <th>الحالة</th>
                                <th>الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($seller_orders as $order): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($order['product_name']); ?></td>
                                <td><?php echo htmlspecialchars($order['buyer_first'] . ' ' . $order['buyer_last']); ?></td>
                                <td><?php echo $order['quantity']; ?></td>
                                <td>
                                    <?php $s_final = floatval($order['total_price']); $s_disc = floatval($order['discount_applied'] ?? 0); ?>
                                    <?php if ($s_disc > 0): ?>
                                        <?php $s_orig = $s_final + $s_disc; ?>
                                        <div><small class="text-muted" style="text-decoration: line-through;"><?php echo number_format($s_orig,2); ?> DA</small></div>
                                        <div><strong><?php echo number_format($s_final,2); ?> DA</strong>
                                            <span class="badge bg-success">خصم <?php echo number_format($s_disc,2); ?> دج</span>
                                        </div>
                                    <?php else: ?>
                                        <?php echo number_format($s_final, 2); ?> DA
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-<?php echo $statuses[$order['status']]['class']; ?>">
                                        <?php echo $statuses[$order['status']]['text']; ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($order['status'] === 'pending'): ?>
                                    <form method="POST" action="<?php echo SITE_URL; ?>/confirm_order_action.php" class="d-inline">
                                        <?php csrf_field(); ?>
                                        <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                        <input type="hidden" name="action" value="confirm">
                                        <button type="submit" class="btn btn-sm btn-success">تأكيد</button>
                                    </form>
                                    <button type="button" class="btn btn-sm btn-danger ms-1" data-bs-toggle="modal" data-bs-target="#rejectModalProfile<?php echo $order['id']; ?>">
                                        <i class="fas fa-times"></i> رفض
                                    </button>
                                    <?php elseif ($order['status'] === 'confirmed'): ?>
                                    <form method="POST" action="seller/update_order.php" class="d-inline">
                                        <?php csrf_field(); ?>
                                        <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                        <input type="hidden" name="status" value="shipped">
                                        <button type="submit" class="btn btn-sm btn-primary">تم الشحن</button>
                                    </form>
                                    <?php endif; ?>
                                </td>
                            </tr>

                            <?php if ($order['status'] === 'pending'): ?>
                            <div class="modal fade" id="rejectModalProfile<?php echo $order['id']; ?>" tabindex="-1" aria-labelledby="rejectModalLabel<?php echo $order['id']; ?>" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered">
                                    <div class="modal-content">
                                        <div class="modal-header bg-danger text-white">
                                            <h5 class="modal-title" id="rejectModalLabel<?php echo $order['id']; ?>">
                                                <i class="fas fa-times-circle"></i> رفض الطلب
                                            </h5>
                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <form method="POST" action="<?php echo SITE_URL; ?>/confirm_order_action.php">
                                            <?php csrf_field(); ?>
                                            <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                            <input type="hidden" name="action" value="reject">
                                            <div class="modal-body">
                                                <div class="mb-3">
                                                    <label for="rejection_reason_profile_<?php echo $order['id']; ?>" class="form-label"><strong>سبب الرفض</strong></label>
                                                    <textarea id="rejection_reason_profile_<?php echo $order['id']; ?>" name="rejection_reason" class="form-control" rows="4" required placeholder="أدخل سبب رفض الطلب"></textarea>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                                                <button type="submit" class="btn btn-danger">
                                                    <i class="fas fa-times"></i> تأكيد الرفض
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="modal fade" id="loyaltyInfoModal" tabindex="-1" aria-labelledby="loyaltyInfoModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-gradient" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
                <h5 class="modal-title" id="loyaltyInfoModalLabel">
                    <i class="fas fa-coins"></i> برنامج نقاط الولاء
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" style="max-height: 70vh; overflow-y: auto;">
                <h6><i class="fas fa-star text-warning"></i> كيف تكسب النقاط؟</h6>
                <ul>
                    <li>اكسب 1 نقطة لكل 100 دج تنفقها على الشراء</li>
                    <li>تضاف النقاط تلقائيا بعد تأكيد الطلب</li>
                    <li>كلما اشتريت أكثر، كلما زادت نقاطك</li>
                </ul>
                
                <h6 class="mt-3"><i class="fas fa-gift text-success"></i> جميع المكافآت المتاحة</h6>
                <div class="row">
                    <div class="col-md-6 mb-2">
                        <div class="card border-primary">
                            <div class="card-body text-center">
                                <h5 class="text-primary">400 نقطة</h5>
                                <p class="mb-0"><strong style="font-size: 18px; color: var(--primary-color);">20%</strong> خصم على مشترياتك التالية</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 mb-2">
                        <div class="card border-info">
                            <div class="card-body text-center">
                                <h5 class="text-info">800 نقطة</h5>
                                <p class="mb-0"><strong style="font-size: 18px; color: #0d6efd;">30%</strong> خصم على مشترياتك التالية</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 mb-2">
                        <div class="card border-success">
                            <div class="card-body text-center">
                                <h5 class="text-success">1200 نقطة</h5>
                                <p class="mb-0"><strong style="font-size: 18px; color: #198754;">40%</strong> خصم على مشترياتك التالية</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 mb-2">
                        <div class="card border-warning">
                            <div class="card-body text-center">
                                <h5 class="text-warning">2000 نقطة</h5>
                                <p class="mb-0">خصم <strong style="font-size: 18px; color: #ffc107;">50%</strong> على مشترياتك التالية</p>
                            </div>
                        </div>
                    </div>
                </div>
                
                <h6 class="mt-3"><i class="fas fa-info-circle text-info"></i> شروط الاستخدام</h6>
                <ul>
                    <li>الخصومات صالحة لمدة 30 يوماً من تاريخ الحصول عليها</li>
                    <li>تستخدم الخصومات تلقائياً عند الشراء</li>
                    <li>يتم خصم النقاط المستخدمة من رصيدك</li>
                    <li>يمكنك كسب نقاط جديدة حتى بعد استخدام الخصم</li>
                </ul>
                
                <div class="alert alert-light">
                    <i class="fas fa-leaf text-success"></i> <strong>مفهوم إنقاذ المنتجات:</strong> 
                    من خلال شرائك، تساهم في إنقاذ المنتجات من الهدر وتدعم الاقتصاد المستدام!
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إغلاق</button>
                <a href="products.php" class="btn btn-primary">
                    <i class="fas fa-shopping-cart"></i> ابدأ التسوق الآن
                </a>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>

<?php $conn->close(); ?>
