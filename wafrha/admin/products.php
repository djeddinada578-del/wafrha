<?php
require_once __DIR__ . '/../config/config.php';
requireAdmin();

$conn = getDBConnection();
$products = $conn->query("SELECT p.*, u.first_name, u.last_name, c.name_ar as category_name
    FROM products p 
    JOIN users u ON p.seller_id = u.id 
    JOIN categories c ON p.category_id = c.id 
    ORDER BY p.created_at DESC")->fetch_all(MYSQLI_ASSOC);

$conn->close();

$page_title = 'إدارة المنتجات';
include __DIR__ . '/../includes/header.php';
?>

<div class="card shadow">
    <div class="card-header bg-primary text-white">
        <h5 class="mb-0"><i class="fas fa-box"></i> إدارة المنتجات</h5>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped table-hover">
                <thead class="table-dark">
                    <tr>
                        <th>المنتج</th>
                        <th>البائع</th>
                        <th>الفئة</th>
                        <th>السعر</th>
                        <th>المخزون</th>
                        <th>الحالة</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $product): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($product['name']); ?></td>
                        <td><?php echo htmlspecialchars($product['first_name'] . ' ' . $product['last_name']); ?></td>
                        <td><?php echo htmlspecialchars($product['category_name']); ?></td>
                        <td><?php echo number_format($product['price'], 2); ?> DA</td>
                        <td><?php echo $product['quantity']; ?></td>
                        <td>
                            <span class="badge bg-<?php echo $product['status'] === 'active' ? 'success' : 'warning'; ?>">
                                <?php echo $product['status'] === 'active' ? 'نشط' : 'معطّل'; ?>
                            </span>
                        </td>
                        <td>
                            <button class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#viewModal<?php echo $product['id']; ?>">
                                <i class="fas fa-eye"></i>
                            </button>
                            <button class="btn btn-sm btn-danger" onclick="deleteProduct(<?php echo $product['id']; ?>)">
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php foreach ($products as $product): ?>
<!-- Modal for viewing product details -->
<div class="modal fade" id="viewModal<?php echo $product['id']; ?>" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">تفاصيل المنتج</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold">اسم المنتج</label>
                        <p><?php echo htmlspecialchars($product['name']); ?></p>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold">البائع</label>
                        <p><?php echo htmlspecialchars($product['first_name'] . ' ' . $product['last_name']); ?></p>
                    </div>
                </div>
                <div class="row mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold">الفئة</label>
                        <p><?php echo htmlspecialchars($product['category_name']); ?></p>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold">السعر</label>
                        <p><?php echo number_format($product['price'], 2); ?> DA</p>
                    </div>
                </div>
                <div class="row mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold">المخزون</label>
                        <p><?php echo $product['quantity']; ?></p>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold">الحالة</label>
                        <p>
                            <span class="badge bg-<?php echo $product['status'] === 'active' ? 'success' : 'warning'; ?>">
                                <?php echo $product['status'] === 'active' ? 'نشط' : 'معطّل'; ?>
                            </span>
                        </p>
                    </div>
                </div>
                <?php if ($product['image']): ?>
                <div class="mb-3">
                    <label class="form-label fw-bold">صورة المنتج</label><br>
                    <img src="<?php echo UPLOAD_URL . 'products/' . htmlspecialchars($product['image']); ?>" 
                         alt="<?php echo htmlspecialchars($product['name']); ?>" 
                         style="max-width: 300px; max-height: 300px;">
                </div>
                <?php endif; ?>
                <div class="mb-3">
                    <label class="form-label fw-bold">الوصف</label>
                    <p><?php echo htmlspecialchars($product['description'] ?? 'لا يوجد وصف'); ?></p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إغلاق</button>
            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>

<script>
function deleteProduct(id) {
    if (confirm('هل أنت متأكد من حذف هذا المنتج؟')) {
        console.log('حذف المنتج ' + id);
    }
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

