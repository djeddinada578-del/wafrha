<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/loyalty_points.php';
require_once __DIR__ . '/../includes/csrf.php';
requireLogin();
if (!isAdmin()) {
    header('Location: index.php');
    exit;
}

$page_title = 'إدارة نقاط الولاء';
include __DIR__ . '/../includes/header.php';

$conn = getDBConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['adjust_points'])) {
        $user_id = intval($_POST['user_id']);
        $points_change = intval($_POST['points_change']);
        $description = trim($_POST['description']);
        
        if ($user_id && $points_change && $description) {
            
            $stmt = $conn->prepare("SELECT loyalty_points FROM users WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $current_points = $stmt->get_result()->fetch_assoc()['loyalty_points'];
            $stmt->close();
            
            
            $new_balance = $current_points + $points_change;
            $update_stmt = $conn->prepare("UPDATE users SET loyalty_points = ? WHERE id = ?");
            $update_stmt->bind_param("ii", $new_balance, $user_id);
            $update_stmt->execute();
            $update_stmt->close();
            
            
            $history_stmt = $conn->prepare("INSERT INTO points_history (user_id, points_change, points_balance_after, transaction_type, description) VALUES (?, ?, ?, 'admin_adjustment', ?)");
            $history_stmt->bind_param("iis", $user_id, $points_change, $new_balance, $description);
            $history_stmt->execute();
            $history_stmt->close();
            
            $success_message = "تم تعديل نقاط المستخدم بنجاح";
        }
    }
    
    if (isset($_POST['add_reward'])) {
        $points_required = intval($_POST['points_required']);
        $reward_type = $_POST['reward_type'];
        $reward_value = floatval($_POST['reward_value']);
        $description_ar = trim($_POST['description_ar']);
        
        if ($points_required && $reward_value && $description_ar) {
            $stmt = $conn->prepare("INSERT INTO loyalty_rewards (points_required, reward_type, reward_value, description_ar) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("isds", $points_required, $reward_type, $reward_value, $description_ar);
            $stmt->execute();
            $stmt->close();
            
            $success_message = "تمت إضافة المكافأة بنجاح";
        }
    }

    
    if (isset($_POST['repair_order'])) {
        $input = trim($_POST['repair_target'] ?? '');
        $order_id_input = intval($_POST['repair_order_id'] ?? 0);
        $found_order = null;

        if ($order_id_input > 0) {
            $q = $conn->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
            $q->bind_param("i", $order_id_input);
            $q->execute();
            $found_order = $q->get_result()->fetch_assoc();
            $q->close();
        } elseif (filter_var($input, FILTER_VALIDATE_EMAIL)) {
            
            $u = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
            $u->bind_param("s", $input);
            $u->execute();
            $uid = $u->get_result()->fetch_assoc();
            $u->close();
            if ($uid) {
                $q = $conn->prepare("SELECT * FROM orders WHERE buyer_id = ? AND status NOT IN ('rejected','cancelled') ORDER BY created_at DESC LIMIT 1");
                $q->bind_param("i", $uid['id']);
                $q->execute();
                $found_order = $q->get_result()->fetch_assoc();
                $q->close();
            }
        } elseif (ctype_digit($input)) {
            
            $user_id_input = intval($input);
            $q = $conn->prepare("SELECT * FROM orders WHERE buyer_id = ? AND status NOT IN ('rejected','cancelled') ORDER BY created_at DESC LIMIT 1");
            $q->bind_param("i", $user_id_input);
            $q->execute();
            $found_order = $q->get_result()->fetch_assoc();
            $q->close();
        }

        if (!$found_order) {
            $error = 'لم يتم العثور على طلب صالح لإصلاحه. الرجاء التحقق من رقم الطلب أو المستخدم.';
        } else {
            
            if (!empty($found_order['discount_applied']) && floatval($found_order['discount_applied']) > 0) {
                $error = 'الطلب المحدد يحتوي بالفعل على خصم.';
            } else {
                
                $conn->begin_transaction();
                try {
                    $order_id = intval($found_order['id']);
                    $buyer_id = intval($found_order['buyer_id']);
                    $original_total = floatval($found_order['total_price']);

                    
                    $discount_pct = DISCOUNT_PERCENTAGE;
                    $discount_amount = round($original_total * ($discount_pct / 100), 2);
                    $new_total = round($original_total - $discount_amount, 2);

                    
                    $up = $conn->prepare("UPDATE orders SET total_price = ?, discount_applied = ? WHERE id = ?");
                    $up->bind_param("dii", $new_total, $discount_amount, $order_id);
                    $up->execute();
                    $up->close();

                    
                    $rr = $conn->prepare("SELECT id FROM redeemed_rewards WHERE user_id = ? AND points_used = ? LIMIT 1");
                    $points_needed = POINTS_FOR_DISCOUNT;
                    $rr->bind_param("ii", $buyer_id, $points_needed);
                    $rr->execute();
                    $rr_exists = $rr->get_result()->fetch_assoc();
                    $rr->close();

                    if (!$rr_exists) {
                        
                        $u = $conn->prepare("SELECT loyalty_points FROM users WHERE id = ?");
                        $u->bind_param("i", $buyer_id);
                        $u->execute();
                        $curr = $u->get_result()->fetch_assoc();
                        $u->close();

                        $points_balance = intval($curr['loyalty_points']);
                        if ($points_balance >= POINTS_FOR_DISCOUNT) {
                            
                            $new_balance = $points_balance - POINTS_FOR_DISCOUNT;
                            $du = $conn->prepare("UPDATE users SET loyalty_points = ? WHERE id = ?");
                            $du->bind_param("ii", $new_balance, $buyer_id);
                            $du->execute();
                            $du->close();

                            
                            $desc = "تم خصم " . POINTS_FOR_DISCOUNT . " نقطة لتطبيق خصم على الطلب";
                            $hist = $conn->prepare("INSERT INTO points_history (user_id, points_change, points_balance_after, transaction_type, description) VALUES (?, ?, ?, 'redeemed', ?)");
                            $neg = -POINTS_FOR_DISCOUNT;
                            $hist->bind_param("iiis", $buyer_id, $neg, $new_balance, $desc);
                            $hist->execute();
                            $hist->close();

                            $points_were_deducted = true;
                        } else {
                            
                            $points_were_deducted = false;
                        }

                        
                        $insrr = $conn->prepare("INSERT INTO redeemed_rewards (user_id, reward_id, points_used, discount_value, expires_at, status) VALUES (?, 1, ?, ?, DATE_ADD(NOW(), INTERVAL ? DAY), 'used')");
                        $discount_val = $discount_pct;
                        $expiry_days = DISCOUNT_EXPIRY_DAYS;
                        $insrr->bind_param("iiid", $buyer_id, $points_needed, $discount_val, $expiry_days);
                        $insrr->execute();
                        $insrr->close();
                    }

                    
                    $note = "تم تطبيق خصم الولاء بنسبة {$discount_pct}% على الطلب";
                    $ph = $conn->prepare("INSERT INTO points_history (user_id, points_change, points_balance_after, transaction_type, description) VALUES (?, 0, (SELECT loyalty_points FROM users WHERE id = ?), 'redeemed', ?)");
                    $ph->bind_param("iis", $buyer_id, $buyer_id, $note);
                    $ph->execute();
                    $ph->close();

                    
                    $msg = "تم تطبيق خصم الولاء على طلب";
                    $n = $conn->prepare("INSERT INTO buyer_notifications (buyer_id, seller_id, product_id, type, order_id, message) VALUES (?, 0, 0, 'order_update', ?, ?)");
                    $n->bind_param("iis", $buyer_id, $order_id, $msg);
                    $n->execute();
                    $n->close();

                    $conn->commit();

                    $success_message = "تم تطبيق الخصم على الطلب";
                } catch (Exception $e) {
                    $conn->rollback();
                    $error = 'فشل إصلاح الخصم: ' . $e->getMessage();
                }
            }
        }
    }
}

$total_users = $conn->query("SELECT COUNT(*) FROM users")->fetch_row()[0];
$total_points_awarded = $conn->query("SELECT SUM(total_points_earned) FROM users")->fetch_row()[0];
$total_discounts_used = $conn->query("SELECT COUNT(*) FROM redeemed_rewards WHERE status = 'used'")->fetch_row()[0];

$top_users = $conn->query("SELECT id, first_name, last_name, loyalty_points, total_points_earned FROM users ORDER BY loyalty_points DESC LIMIT 10")->fetch_all(MYSQLI_ASSOC);

$recent_history = $conn->query("SELECT ph.*, u.first_name, u.last_name FROM points_history ph JOIN users u ON ph.user_id = u.id ORDER BY ph.created_at DESC LIMIT 20")->fetch_all(MYSQLI_ASSOC);

$rewards = $conn->query("SELECT * FROM loyalty_rewards ORDER BY points_required ASC")->fetch_all(MYSQLI_ASSOC);
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-md-12">
            <h2><i class="fas fa-coins text-warning"></i> إدارة نقاط الولاء</h2>
        </div>
    </div>

    <?php if (isset($success_message)): ?>
    <div class="alert alert-success">
        <?php echo $success_message; ?>
    </div>
    <?php endif; ?>

    <!-- Statistics -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card text-center border-primary">
                <div class="card-body">
                    <i class="fas fa-users fa-3x text-primary mb-3"></i>
                    <h3><?php echo number_format($total_users); ?></h3>
                    <p class="text-muted">إجمالي المستخدمين</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-center border-success">
                <div class="card-body">
                    <i class="fas fa-coins fa-3x text-success mb-3"></i>
                    <h3><?php echo number_format($total_points_awarded); ?></h3>
                    <p class="text-muted">إجمالي النقاط الممنوحة</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-center border-info">
                <div class="card-body">
                    <i class="fas fa-gift fa-3x text-info mb-3"></i>
                    <h3><?php echo number_format($total_discounts_used); ?></h3>
                    <p class="text-muted">الخصومات المستخدمة</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-center border-warning">
                <div class="card-body">
                    <i class="fas fa-percentage fa-3x text-warning mb-3"></i>
                    <h3><?php echo count($rewards); ?></h3>
                    <p class="text-muted">المكافآت المتاحة</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Adjust User Points -->
    <div class="card mb-4">
        <div class="card-header">
            <h5><i class="fas fa-edit"></i> تعديل نقاط المستخدم</h5>
        </div>
        <div class="card-body">
            <form method="POST">
                <?php csrf_field(); ?>
                <div class="row">
                    <div class="col-md-3">
                        <label class="form-label">المستخدم</label>
                        <select name="user_id" class="form-select" required>
                            <option value="">اختر مستخدم</option>
                            <?php foreach ($top_users as $user): ?>
                            <option value="<?php echo $user['id']; ?>">
                                <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?> 
                                (<?php echo $user['loyalty_points']; ?> نقطة)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">تغيير النقاط</label>
                        <input type="number" name="points_change" class="form-control" required>
                        <small class="text-muted">استخدم + للإضافة، - للخصم</small>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">الوصف</label>
                        <input type="text" name="description" class="form-control" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">&nbsp;</label><br>
                        <button type="submit" name="adjust_points" class="btn btn-primary">
                            <i class="fas fa-save"></i> تعديل النقاط
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Repair: Retroactively apply loyalty discount to an order -->
    <div class="card mb-4 border-warning">
        <div class="card-header bg-warning bg-opacity-10">
            <h5><i class="fas fa-wrench text-warning"></i> إصلاح حالة خصم الولاء المفقود</h5>
        </div>
        <div class="card-body">
            <p class="text-muted">استعمل هذا النموذج لتطبيق خصم 20% على الطلب الأخير للمستخدم أو على طلب محدد (يعوّض المستخدم إذا نُقصت نقاطه لكن لم يُطبّق الخصم).</p>
            <form method="POST" onsubmit="return confirm('تأكيد: تطبيق الخصم على الطلب؟ سيتم تسجيل عملية إصلاح في السجلات.');">
                <?php csrf_field(); ?>
                <div class="row g-2 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label">Order ID (اختياري)</label>
                        <input type="number" name="repair_order_id" class="form-control" placeholder="رقم الطلب إذا كان معروفًا">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">User ID أو Email (إن لم يُعطَ Order ID)</label>
                        <input type="text" name="repair_target" class="form-control" placeholder="مثال: 395 أو user@example.com">
                    </div>
                    <div class="col-md-4 text-end">
                        <button type="submit" name="repair_order" class="btn btn-warning">
                            <i class="fas fa-check"></i> تطبيق الخصم (إصلاح)
                        </button>
                    </div>
                </div>
            </form>
            <small class="text-muted d-block mt-2">سيقوم النظام بتسجيل السجل اللازم وإضافة سجل نقاط/مكافأة إذا لزم الأمر. سيتم التنبيه للمستخدم.</small>
        </div>
    </div>

    <!-- Add New Reward -->
    <div class="card mb-4">
        <div class="card-header">
            <h5><i class="fas fa-plus"></i> إضافة مكافأة جديدة</h5>
        </div>
        <div class="card-body">
            <form method="POST">
                <div class="row">
                    <div class="col-md-2">
                        <label class="form-label">النقاط المطلوبة</label>
                        <input type="number" name="points_required" class="form-control" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">نوع المكافأة</label>
                        <select name="reward_type" class="form-select" required>
                            <option value="percentage_discount">خصم نسبة</option>
                            <option value="fixed_discount">خصم ثابت</option>
                            <option value="free_shipping">شحن مجاني</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">قيمة المكافأة</label>
                        <input type="number" step="0.01" name="reward_value" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">الوصف</label>
                        <input type="text" name="description_ar" class="form-control" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">&nbsp;</label><br>
                        <button type="submit" name="add_reward" class="btn btn-success">
                            <i class="fas fa-plus"></i> إضافة مكافأة
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Current Rewards -->
    <div class="card mb-4">
        <div class="card-header">
            <h5><i class="fas fa-award"></i> المكافآت الحالية</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>النقاط المطلوبة</th>
                            <th>النوع</th>
                            <th>القيمة</th>
                            <th>الوصف</th>
                            <th>الحالة</th>
                            <th>الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rewards as $reward): ?>
                        <tr>
                            <td><?php echo $reward['points_required']; ?></td>
                            <td>
                                <?php
                                $types = [
                                    'percentage_discount' => 'خصم نسبة',
                                    'fixed_discount' => 'خصم ثابت',
                                    'free_shipping' => 'شحن مجاني'
                                ];
                                echo $types[$reward['reward_type']] ?? $reward['reward_type'];
                                ?>
                            </td>
                            <td>
                                <?php 
                                if ($reward['reward_type'] === 'percentage_discount') {
                                    echo $reward['reward_value'] . '%';
                                } elseif ($reward['reward_type'] === 'fixed_discount') {
                                    echo number_format($reward['reward_value']) . ' دج';
                                } else {
                                    echo 'مجاني';
                                }
                                ?>
                            </td>
                            <td><?php echo htmlspecialchars($reward['description_ar']); ?></td>
                            <td>
                                <?php if ($reward['is_active']): ?>
                                    <span class="badge bg-success">نشطة</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">معطلة</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button class="btn btn-sm btn-outline-primary">تعديل</button>
                                <button class="btn btn-sm btn-outline-danger">حذف</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Recent History -->
    <div class="card">
        <div class="card-header">
            <h5><i class="fas fa-history"></i> السجل الحديث</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>المستخدم</th>
                            <th>النوع</th>
                            <th>تغيير النقاط</th>
                            <th>الرصيد بعد</th>
                            <th>الوصف</th>
                            <th>التاريخ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_history as $history): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($history['first_name'] . ' ' . $history['last_name']); ?></td>
                            <td>
                                <?php
                                $types = [
                                    'earned' => '<span class="badge bg-success">مكتسبة</span>',
                                    'redeemed' => '<span class="badge bg-primary">مستخدمة</span>',
                                    'expired' => '<span class="badge bg-warning">منتهية</span>',
                                    'admin_adjustment' => '<span class="badge bg-secondary">تعديل</span>'
                                ];
                                echo $types[$history['transaction_type']] ?? $history['transaction_type'];
                                ?>
                            </td>
                            <td class="<?php echo $history['points_change'] > 0 ? 'text-success' : 'text-danger'; ?>">
                                <?php echo $history['points_change'] > 0 ? '+' : ''; ?><?php echo $history['points_change']; ?>
                            </td>
                            <td><?php echo number_format($history['points_balance_after']); ?></td>
                            <td><?php echo htmlspecialchars($history['description']); ?></td>
                            <td><?php echo $history['created_at']; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
