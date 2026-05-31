<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/csrf.php';
requireSeller();

$conn = getDBConnection();
$seller_id = $_SESSION['user_id'];

$status = $_GET['status'] ?? '';
$sort = $_GET['sort'] ?? 'created_at';
$order = $_GET['order'] ?? 'DESC';
$search = $_GET['search'] ?? '';

$valid_sorts = ['id', 'created_at', 'total_price', 'status', 'confirmed_at', 'rejected_at'];
$sort = in_array($sort, $valid_sorts) ? $sort : 'created_at';
$order = in_array(strtoupper($order), ['ASC', 'DESC']) ? strtoupper($order) : 'DESC';

$where = "o.seller_id = " . intval($seller_id);

if (!empty($status)) {
    $status = $conn->real_escape_string(trim($status));
    $where .= " AND o.status = '$status'";
}

if (!empty($search)) {
    $search = $conn->real_escape_string(trim($search));
    $where .= " AND (o.id LIKE '%$search%' OR u.first_name LIKE '%$search%' OR u.last_name LIKE '%$search%' OR u.phone LIKE '%$search%')";
}

$count_query = "SELECT COUNT(*) as total FROM orders o LEFT JOIN users u ON o.buyer_id = u.id WHERE $where";
$count_result = $conn->query($count_query);
if (!$count_result) {
    die("Database error: " . $conn->error);
}
$total = $count_result->fetch_assoc()['total'];

$page = intval($_GET['page'] ?? 1);
if ($page < 1) $page = 1;
$per_page = 20;
$offset = ($page - 1) * $per_page;
$total_pages = ceil($total / $per_page);
$query = "SELECT o.*, p.name as product_name, 
          u.first_name as buyer_first, u.last_name as buyer_last, u.email, u.phone
          FROM orders o 
          LEFT JOIN products p ON o.product_id = p.id
          LEFT JOIN users u ON o.buyer_id = u.id
          WHERE $where
          ORDER BY o.$sort $order
          LIMIT $offset, $per_page";

$result = $conn->query($query);
if (!$result) {
    die("Database error: " . $conn->error);
}
$orders = $result->fetch_all(MYSQLI_ASSOC);
$pending_sql = "SELECT COUNT(*) as cnt FROM orders WHERE seller_id = " . intval($seller_id) . " AND status = 'pending'";
$pending_count = $conn->query($pending_sql)->fetch_assoc()['cnt'];

$confirmed_sql = "SELECT COUNT(*) as cnt FROM orders WHERE seller_id = " . intval($seller_id) . " AND status = 'confirmed'";
$confirmed_count = $conn->query($confirmed_sql)->fetch_assoc()['cnt'];

$shipped_sql = "SELECT COUNT(*) as cnt FROM orders WHERE seller_id = " . intval($seller_id) . " AND status = 'shipped'";
$shipped_count = $conn->query($shipped_sql)->fetch_assoc()['cnt'];

$rejected_sql = "SELECT COUNT(*) as cnt FROM orders WHERE seller_id = " . intval($seller_id) . " AND status = 'rejected'";
$rejected_count = $conn->query($rejected_sql)->fetch_assoc()['cnt'];

$conn->close();

$page_title = 'إدارة الطلبات';
include __DIR__ . '/../includes/header.php';
?>

<div class="container my-4">
    <!-- Display success/error messages -->
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle"></i> <?php echo $_SESSION['success']; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-triangle"></i> <?php echo $_SESSION['error']; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <div class="row mb-4">
        <div class="col-md-12">
            <h2 class="mb-4"><i class="fas fa-shopping-cart"></i> إدارة الطلبات</h2>

            <!-- Status Cards -->
            <div class="row mb-4">
                <div class="col-md-3">
                    <a href="?status=pending" class="text-decoration-none">
                        <div class="card bg-warning text-white">
                            <div class="card-body">
                                <h5 class="card-title"><i class="fas fa-hourglass"></i> قيد الانتظار</h5>
                                <h2><?php echo $pending_count; ?></h2>
                            </div>
                        </div>
                    </a>
                </div>
                <div class="col-md-3">
                    <a href="?status=confirmed" class="text-decoration-none">
                        <div class="card bg-success text-white">
                            <div class="card-body">
                                <h5 class="card-title"><i class="fas fa-check"></i> مؤكد</h5>
                                <h2><?php echo $confirmed_count; ?></h2>
                            </div>
                        </div>
                    </a>
                </div>
                <div class="col-md-3">
                    <a href="?status=shipped" class="text-decoration-none">
                        <div class="card bg-info text-white">
                            <div class="card-body">
                                <h5 class="card-title"><i class="fas fa-truck"></i> مرسل</h5>
                                <h2><?php echo $shipped_count; ?></h2>
                            </div>
                        </div>
                    </a>
                </div>
                <div class="col-md-3">
                    <a href="?status=rejected" class="text-decoration-none">
                        <div class="card bg-danger text-white">
                            <div class="card-body">
                                <h5 class="card-title"><i class="fas fa-times"></i> مرفوض</h5>
                                <h2><?php echo $rejected_count; ?></h2>
                            </div>
                        </div>
                    </a>
                </div>
            </div>

            <!-- Filters -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">البحث</label>
                            <input type="text" name="search" class="form-control" placeholder="رقم الطلب، اسم العميل، الهاتف..." 
                                   value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">الحالة</label>
                            <select name="status" class="form-select">
                                <option value="">جميع الحالات</option>
                                <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>قيد الانتظار</option>
                                <option value="confirmed" <?php echo $status === 'confirmed' ? 'selected' : ''; ?>>مؤكد</option>
                                <option value="shipped" <?php echo $status === 'shipped' ? 'selected' : ''; ?>>مرسل</option>
                                <option value="delivered" <?php echo $status === 'delivered' ? 'selected' : ''; ?>>تم التسليم</option>
                                <option value="rejected" <?php echo $status === 'rejected' ? 'selected' : ''; ?>>مرفوض</option>
                                <option value="cancelled" <?php echo $status === 'cancelled' ? 'selected' : ''; ?>>ملغي</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">الترتيب</label>
                            <select name="sort" class="form-select">
                                <option value="created_at" <?php echo $sort === 'created_at' ? 'selected' : ''; ?>>التاريخ</option>
                                <option value="total_price" <?php echo $sort === 'total_price' ? 'selected' : ''; ?>>المبلغ</option>
                                <option value="status" <?php echo $sort === 'status' ? 'selected' : ''; ?>>الحالة</option>
                                <option value="id" <?php echo $sort === 'id' ? 'selected' : ''; ?>>رقم الطلب</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">الاتجاه</label>
                            <select name="order" class="form-select">
                                <option value="DESC" <?php echo $order === 'DESC' ? 'selected' : ''; ?>>تنازلي</option>
                                <option value="ASC" <?php echo $order === 'ASC' ? 'selected' : ''; ?>>تصاعدي</option>
                            </select>
                        </div>
                        <div class="col-md-12">
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-search"></i> بحث وتصفية
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Orders Table -->
            <div class="card">
                <div class="card-body">
                    <?php if (empty($orders)): ?>
                        <div class="text-center py-5">
                            <i class="fas fa-inbox fa-4x text-muted mb-3"></i>
                            <p class="text-muted">لا توجد طلبات</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th>رقم الطلب</th>
                                        <th>العميل</th>
                                        <th>المنتج</th>
                                        <th>الكمية</th>
                                        <th>المبلغ</th>
                                        <th>الحالة</th>
                                        <th>التاريخ</th>
                                        <th>الإجراء</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($orders as $order): ?>
                                    <tr>
                                        <td><strong>#<?php echo htmlspecialchars($order['id']); ?></strong></td>
                                        <td>
                                            <?php echo htmlspecialchars($order['buyer_first'] . ' ' . $order['buyer_last']); ?>
                                            <br>
                                            <small class="text-muted"><?php echo htmlspecialchars($order['phone']); ?></small>
                                        </td>
                                        <td><?php echo htmlspecialchars(substr($order['product_name'], 0, 30)); ?></td>
                                        <td><span class="badge bg-secondary"><?php echo $order['quantity']; ?></span></td>
                                        <td class="fw-bold">
                                            <?php
                                            $final_price = floatval($order['total_price']);
                                            $discount_amount = floatval($order['discount_applied'] ?? 0);
                                            if ($discount_amount > 0):
                                                $original_price = $final_price + $discount_amount;
                                                $discount_pct = $original_price > 0 ? round(($discount_amount / $original_price) * 100) : 0;
                                            ?>
                                                <div><small class="text-muted" style="text-decoration: line-through;"><?php echo number_format($original_price,2); ?> دج</small></div>
                                                <div class="text-success"><strong><?php echo number_format($final_price,2); ?> دج</strong>
                                                    <span class="badge bg-success">-<?php echo number_format($discount_amount,2); ?> دج (<?php echo $discount_pct; ?>%)</span>
                                                </div>
                                            <?php else: ?>
                                                <?php echo number_format($final_price, 2); ?> دج
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php 
                                            $status_colors = [
                                                'pending' => 'warning',
                                                'confirmed' => 'success',
                                                'shipped' => 'info',
                                                'delivered' => 'primary',
                                                'rejected' => 'danger',
                                                'cancelled' => 'secondary'
                                            ];
                                            $status_names = [
                                                'pending' => 'قيد الانتظار',
                                                'confirmed' => 'مؤكد',
                                                'shipped' => 'مرسل',
                                                'delivered' => 'تم التسليم',
                                                'rejected' => 'مرفوض',
                                                'cancelled' => 'ملغي'
                                            ];
                                            $order_status = $order['status'] ?? 'pending';
                                            $color = $status_colors[$order_status] ?? 'secondary';
                                            $name = $status_names[$order_status] ?? $order_status;
                                            ?>
                                            <span class="badge bg-<?php echo $color; ?>"><?php echo $name; ?></span>
                                        </td>
                                        <td><?php echo date('Y-m-d', strtotime($order['created_at'])); ?></td>
                                        <td>
                                            <a href="<?php echo SITE_URL; ?>/seller/confirm_order.php?id=<?php echo $order['id']; ?>" 
                                               class="btn btn-sm btn-primary">
                                                <i class="fas fa-eye"></i> عرض
                                            </a>
                                            <?php if ($order_status === 'pending'): ?>
                                                <button type="button" class="btn btn-sm btn-danger ms-1" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#rejectModal<?php echo $order['id']; ?>">
                                                    <i class="fas fa-times"></i> رفض
                                                </button>
                                                
                                                <!-- Reject Modal for each order -->
                                                <div class="modal fade" id="rejectModal<?php echo $order['id']; ?>" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
                                                    <div class="modal-dialog modal-dialog-centered">
                                                        <div class="modal-content">
                                                            <div class="modal-header bg-danger text-white">
                                                            <h5 class="modal-title"><i class="fas fa-times-circle"></i> رفض الطلب</h5>
                                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                                        </div>
                                                            <form method="POST" action="<?php echo SITE_URL; ?>/confirm_order_action.php" class="reject-form" data-order-id="<?php echo $order['id']; ?>">
                                                                <?php csrf_field(); ?>
                                                                <div class="modal-body">
                                                                    <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                                                    <input type="hidden" name="action" value="reject">

                                                                    <div class="mb-3">
                                                                        <label for="rejection_reason_<?php echo $order['id']; ?>" class="form-label">
                                                                            <strong>سبب الرفض</strong>
                                                                        </label>
                                                                        <textarea class="form-control rejection-textarea"
                                                                                  id="rejection_reason_<?php echo $order['id']; ?>"
                                                                                  name="rejection_reason"
                                                                                  rows="4" required
                                                                                  placeholder="أدخل سبب رفض الطلب (سيتم إرساله للعميل)"
                                                                                  style="resize: vertical; min-height: 100px;"></textarea>
                                                                        <small class="form-text text-muted">هذا السبب سيتم إرساله للعميل عبر الإشعار والبريد الإلكتروني</small>
                                                                    </div>
                                                                </div>
                                                                <div class="modal-footer">
                                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                                                                    <button type="submit" class="btn btn-danger reject-btn" data-order-id="<?php echo $order['id']; ?>">
                                                                        <i class="fas fa-times"></i> تأكيد الرفض
                                                                    </button>
                                                                </div>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php elseif ($order_status === 'confirmed'): ?>
                                                <!-- Ship order directly via POST (no JS dependency) -->
                                                <form method="POST"
                                                      action="<?php echo SITE_URL; ?>/confirm_order_action.php"
                                                      class="d-inline"
                                                      onsubmit="return confirm('هل أنت متأكد من شحن هذا الطلب؟ سيتم منح العميل نقاط الولاء تلقائياً.');">
                                                    <?php csrf_field(); ?>
                                                    <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                                    <input type="hidden" name="action" value="ship">
                                                    <button type="submit" class="btn btn-sm btn-info ms-1">
                                                        <i class="fas fa-shipping-fast"></i> شحن
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Pagination -->
                        <?php if ($total_pages > 1): ?>
                        <nav class="mt-4">
                            <ul class="pagination justify-content-center">
                                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?>&status=<?php echo $status; ?>&sort=<?php echo $sort; ?>&order=<?php echo $order; ?>&search=<?php echo urlencode($search); ?>">
                                        <?php echo $i; ?>
                                    </a>
                                </li>
                                <?php endfor; ?>
                            </ul>
                        </nav>
                        <?php endif; ?>

                        <div class="text-center text-muted mt-3">
                            <small>عدد الطلبات: <?php echo $total; ?></small>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>

document.addEventListener('DOMContentLoaded', function() {
    
    if (typeof $ !== 'undefined' && $.fn.modal) {
        const originalShow = $.fn.modal.Constructor.prototype.show;
        $.fn.modal.Constructor.prototype.show = function() {
            
            this.$element.removeClass('fade');
            return originalShow.apply(this, arguments);
        };
    }

    
    const rejectionTextareas = document.querySelectorAll('.rejection-textarea');
    const rejectForms = document.querySelectorAll('.reject-form');
    const rejectBtns = document.querySelectorAll('.reject-btn');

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
            const textarea = document.getElementById('rejection_reason_' + orderId);
            const reason = textarea.value.trim();

            if (reason.length < 10) {
                e.preventDefault();
                alert('يجب أن يكون سبب الرفض على الأقل 10 أحرف');
                textarea.focus();
                return false;
            }

            
            const btn = document.querySelector('.reject-btn[data-order-id="' + orderId + '"]');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الرفض...';
            }
        });
    });

    
    document.querySelectorAll('[id^="rejectModal"]').forEach(function(modal) {
        modal.addEventListener('hide.bs.modal', function(e) {
            const orderId = modal.id.replace('rejectModal', '');
            const textarea = document.getElementById('rejection_reason_' + orderId);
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
