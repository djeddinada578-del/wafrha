<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/csrf.php';
requireLogin();

if (!isSeller()) {
    header('Location: ' . SITE_URL . '/index.php');
    exit;
}

$seller_id = $_SESSION['user_id'];
$order_id = intval($_GET['id'] ?? 0);

if (!$order_id) {
    header('Location: ' . SITE_URL . '/seller/dashboard.php');
    exit;
}

$conn = getDBConnection();
$stmt = $conn->prepare("
    SELECT o.*, 
           u.first_name, u.last_name, u.email, u.phone,
           p.name as product_name, p.price as product_price
    FROM orders o
    LEFT JOIN users u ON o.buyer_id = u.id
    LEFT JOIN products p ON o.product_id = p.id
    WHERE o.id = ? AND o.seller_id = ?
");
$stmt->bind_param("ii", $order_id, $seller_id);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order) {
    echo "الطلب غير موجود";
    $conn->close();
    exit;
}
if ((empty($order['first_name']) || empty($order['email'])) && !empty($order['buyer_id'])) {
    $bstmt = $conn->prepare("SELECT first_name, last_name, email, phone FROM users WHERE id = ?");
    if ($bstmt) {
        $bstmt->bind_param("i", $order['buyer_id']);
        $bstmt->execute();
        $binfo = $bstmt->get_result() ? $bstmt->get_result()->fetch_assoc() : null;
        $bstmt->close();
        if ($binfo) {
            if (empty($order['first_name'])) $order['first_name'] = $binfo['first_name'];
            if (empty($order['last_name'])) $order['last_name'] = $binfo['last_name'];
            if (empty($order['email'])) $order['email'] = $binfo['email'];
            if (empty($order['phone'])) $order['phone'] = $binfo['phone'];
        }
    } else {
        error_log('confirm_order.php: failed to prepare buyer fallback - ' . $conn->error);
    }
}

$page_title = 'تأكيد الطلب #' . $order_id;
include __DIR__ . '/../includes/header.php';
?>

<div class="container my-4">
    <div class="row">
        <div class="col-md-10 mx-auto">
            <!-- Header -->
            <div class="d-flex justify-content-between align-items-center mb-4 pb-3 border-bottom">
                <h2><i class="fas fa-receipt"></i> تأكيد الطلب #<?php echo $order_id; ?></h2>
                <span class="badge bg-<?php 
                    echo ($order['status'] === 'pending') ? 'warning' : 
                         (($order['status'] === 'confirmed') ? 'success' : 
                         (($order['status'] === 'rejected') ? 'danger' : 'info')); ?>">
                    <?php echo [
                        'pending' => 'قيد الانتظار',
                        'confirmed' => 'مؤكد',
                        'shipped' => 'مرسل',
                        'delivered' => 'تم التسليم',
                        'cancelled' => 'ملغي',
                        'rejected' => 'مرفوض'
                    ][$order['status']] ?? $order['status']; ?>
                </span>
            </div>

            <!-- Order Status -->
            <div class="alert alert-info mb-4">
                <i class="fas fa-info-circle"></i>
                <strong>تاريخ الطلب:</strong> <?php echo date('Y-m-d H:i', strtotime($order['created_at'])); ?>
            </div>

            <!-- Customer Information -->
            <div class="card mb-4">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-user"></i> معلومات العميل</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <p><strong>الاسم:</strong> <?php echo htmlspecialchars($order['first_name'] . ' ' . $order['last_name']); ?></p>
                            <p><strong>البريد الإلكتروني:</strong> <?php echo htmlspecialchars($order['email']); ?></p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>الهاتف:</strong> 
                                <a href="tel:<?php echo htmlspecialchars($order['phone']); ?>" class="btn btn-sm btn-success ms-2">
                                    <i class="fas fa-phone"></i> اتصل
                                </a>
                                <button class="btn btn-sm btn-secondary" onclick="copyToClipboard('<?php echo htmlspecialchars($order['phone']); ?>')">
                                    <i class="fas fa-copy"></i> انسخ الرقم
                                </button>
                                <?php echo htmlspecialchars($order['phone']); ?>
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Shipping Address -->
            <div class="card mb-4">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0"><i class="fas fa-map-marker-alt"></i> عنوان الشحن</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <p><strong>المدينة:</strong> <?php echo htmlspecialchars($order['shipping_city'] ?? 'غير محدد'); ?></p>
                            <p><strong>الحي:</strong> <?php echo htmlspecialchars($order['shipping_district'] ?? 'غير محدد'); ?></p>
                            <p><strong>الشارع:</strong> <?php echo htmlspecialchars($order['shipping_street'] ?? 'غير محدد'); ?></p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>رقم المبنى:</strong> <?php echo htmlspecialchars($order['shipping_building_number'] ?? 'غير محدد'); ?></p>
                            <p><strong>الرمز البريدي:</strong> <?php echo htmlspecialchars($order['shipping_postal_code'] ?? 'غير محدد'); ?></p>
                        </div>
                    </div>
                    <?php if ($order['shipping_notes']): ?>
                        <div class="alert alert-secondary mt-3">
                            <strong>ملاحظات إضافية:</strong><br>
                            <?php echo nl2br(htmlspecialchars($order['shipping_notes'])); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Products -->
            <div class="card mb-4">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="fas fa-box"></i> المنتجات المطلوبة</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered">
                            <thead class="table-light">
                                <tr>
                                    <th>المنتج</th>
                                    <th>السعر الفردي</th>
                                    <th>الكمية</th>
                                    <th>المجموع</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($order['product_name']); ?></strong>
                                    </td>
                                    <td><?php echo number_format($order['product_price'], 2); ?> دج</td>
                                    <td><?php echo $order['quantity']; ?></td>
                                    <td class="fw-bold">
                                        <?php
                                        $s_final_price = floatval($order['total_price']);
                                        $s_discount = floatval($order['discount_applied'] ?? 0);
                                        if ($s_discount > 0) {
                                            $s_original = $s_final_price + $s_discount;
                                            $s_pct = $s_original > 0 ? round(($s_discount / $s_original) * 100) : 0;
                                        ?>
                                            <div><small class="text-muted" style="text-decoration: line-through;"><?php echo number_format($s_original,2); ?> دج</small></div>
                                            <div class="text-success"><strong><?php echo number_format($s_final_price,2); ?> دج</strong>
                                                <span class="badge bg-success">-<?php echo number_format($s_discount,2); ?> دج (<?php echo $s_pct; ?>%)</span>
                                            </div>
                                            <div><small class="text-muted">تم تطبيق خصم</small></div>
                                        <?php } else { ?>
                                            <?php echo number_format($s_final_price, 2); ?> دج
                                        <?php } ?>
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot class="table-light">
                                <tr>
                                    <th colspan="3" class="text-end">المبلغ الإجمالي:</th>
                                    <th class="text-success">
                                        <?php $s_final_total = floatval($order['total_price']); $s_disc_total = floatval($order['discount_applied'] ?? 0); ?>
                                        <?php if ($s_disc_total > 0): $s_orig_total = $s_final_total + $s_disc_total; $s_pct_total = $s_orig_total > 0 ? round(($s_disc_total / $s_orig_total) * 100) : 0; ?>
                                            <div><small class="text-muted" style="text-decoration: line-through;"><?php echo number_format($s_orig_total,2); ?> دج</small></div>
                                            <div class="text-success"><strong><?php echo number_format($s_final_total,2); ?> دج</strong> <span class="badge bg-success">-<?php echo number_format($s_disc_total,2); ?> دج (<?php echo $s_pct_total; ?>%)</span></div>
                                        <?php else: ?>
                                            <?php echo number_format($s_final_total, 2); ?> دج
                                        <?php endif; ?>
                                    </th>
                                </tr>
                                <?php if ($order['payment_method']): ?>
                                    <tr>
                                        <th colspan="3" class="text-end">طريقة الدفع:</th>
                                        <th><?php echo htmlspecialchars($order['payment_method']); ?></th>
                                    </tr>
                                <?php endif; ?>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <?php if ($order['status'] === 'pending'): ?>
                <div class="row mb-4">
                    <div class="col-md-6">
                        <form method="POST" action="<?php echo SITE_URL; ?>/confirm_order_action.php" class="d-inline">
                            <?php csrf_field(); ?>
                            <input type="hidden" name="order_id" value="<?php echo $order_id; ?>">
                            <input type="hidden" name="action" value="confirm">
                            <button type="submit" class="btn btn-success btn-lg w-100">
                                <i class="fas fa-check-circle"></i> تأكيد الطلب
                            </button>
                        </form>
                    </div>
                    <div class="col-md-6">
                        <button type="button" class="btn btn-danger btn-lg w-100" data-bs-toggle="modal" data-bs-target="#rejectModal">
                            <i class="fas fa-times-circle"></i> رفض الطلب
                        </button>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Status Messages -->
            <?php if ($order['status'] === 'confirmed'): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle"></i>
                    <strong>تم تأكيد الطلب</strong> في <?php echo date('Y-m-d H:i', strtotime($order['confirmed_at'])); ?>
                </div>
            <?php elseif ($order['status'] === 'rejected'): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-times-circle"></i>
                    <strong>تم رفض الطلب</strong> في <?php echo date('Y-m-d H:i', strtotime($order['rejected_at'])); ?><br>
                    <?php if (!empty($order['rejection_reason'])): ?>
                        <strong>السبب:</strong> <?php echo nl2br(htmlspecialchars($order['rejection_reason'])); ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <!-- Back Button -->
            <div class="text-center mt-4">
                <a href="<?php echo SITE_URL; ?>/seller/dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> العودة للوحة التحكم
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Reject Modal -->
<div class="modal fade" id="rejectModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="fas fa-times-circle"></i> رفض الطلب</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="<?php echo SITE_URL; ?>/confirm_order_action.php" id="rejectForm">
                <?php csrf_field(); ?>
                <div class="modal-body">
                    <input type="hidden" name="order_id" value="<?php echo $order_id; ?>">
                    <input type="hidden" name="action" value="reject">

                    <div class="mb-3">
                        <label for="rejection_reason" class="form-label"><strong>سبب الرفض</strong></label>
                        <textarea class="form-control" id="rejection_reason" name="rejection_reason" rows="4" required
                                  placeholder="أدخل سبب رفض الطلب (سيتم إرساله للعميل)"
                                  style="resize: vertical; min-height: 100px;"></textarea>
                        <small class="form-text text-muted">هذا السبب سيتم إرساله للعميل عبر البريد الإلكتروني</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-danger" id="rejectBtn">
                        <i class="fas fa-times"></i> تأكيد الرفض
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function copyToClipboard(text) {
    navigator.clipboard.writeText(text).then(function() {
        alert('تم نسخ الرقم بنجاح');
    }, function(err) {
        console.error('خطأ في النسخ:', err);
    });
}
document.addEventListener('DOMContentLoaded', function() {
    const originalShow = $.fn.modal.Constructor.prototype.show;
    $.fn.modal.Constructor.prototype.show = function() {
        this.$element.removeClass('fade');
        return originalShow.apply(this, arguments);
    };

    const rejectModal = document.getElementById('rejectModal');
    const rejectionTextarea = document.getElementById('rejection_reason');
    const rejectForm = document.getElementById('rejectForm');
    const rejectBtn = document.getElementById('rejectBtn');

    if (rejectModal && rejectionTextarea) {
        rejectionTextarea.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
            }
        });
        rejectionTextarea.addEventListener('input', function() {
            requestAnimationFrame(() => {
                this.style.height = 'auto';
                const newHeight = Math.min(this.scrollHeight, 200);
                this.style.height = newHeight + 'px';
            });
        });
        rejectModal.addEventListener('hide.bs.modal', function(e) {
            if (rejectionTextarea.value.trim() !== '' && !confirm('سيتم إلغاء كتابة سبب الرفض. هل أنت متأكد؟')) {
                e.preventDefault();
            }
        });
    }
    if (rejectForm) {
        rejectForm.addEventListener('submit', function(e) {
            const reason = rejectionTextarea.value.trim();
            if (reason.length < 10) {
                e.preventDefault();
                alert('يجب أن يكون سبب الرفض على الأقل 10 أحرف');
                rejectionTextarea.focus();
                return false;
            }
            rejectBtn.disabled = true;
            rejectBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الرفض...';
        });
    }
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

<?php $conn->close(); ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>

