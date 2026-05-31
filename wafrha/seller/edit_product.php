<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/csrf.php';
requireSeller(); 

$error = '';
$success = '';

$conn = getDBConnection();
$user_id = $_SESSION['user_id'];
$product_id = intval($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT * FROM products WHERE id = ? AND seller_id = ?");
$stmt->bind_param("ii", $product_id, $user_id);
$stmt->execute();
$product = $stmt->get_result()->fetch_assoc();
$stmt->close();

$categories = $conn->query("SELECT MIN(id) AS id, name_ar FROM categories GROUP BY name_ar ORDER BY name_ar")->fetch_all(MYSQLI_ASSOC);

if (!$product) {
    header('Location: dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $price = floatval($_POST['price'] ?? 0);
    $original_price = floatval($_POST['original_price'] ?? 0);
    
    $discount_amount = ($original_price > $price) ? ($original_price - $price) : 0;
    $expiry_date = trim($_POST['expiry_date'] ?? '');
    $quantity = intval($_POST['quantity'] ?? 0);
    $category_id = intval($_POST['category_id'] ?? 0);
    $status = $_POST['status'] ?? 'active';
    
    if (empty($name) || $price <= 0 || $category_id <= 0) {
        $error = 'يرجى ملء جميع الحقول المطلوبة';
    } else {
        $image_name = $product['image'];

        
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = UPLOAD_DIR . 'products/';
            $file_ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
            $image_name = uniqid() . '.' . $file_ext;
            move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir . $image_name);

            
            if ($product['image'] && file_exists($upload_dir . $product['image'])) {
                unlink($upload_dir . $product['image']);
            }
        }

        
        $catCheck = $conn->prepare("SELECT id FROM categories WHERE id = ?");
        $catCheck->bind_param("i", $category_id);
        $catCheck->execute();
        $catRes = $catCheck->get_result();
        $doUpdate = false;
        if ($catRes->num_rows == 0) {
            $error = 'القسم المحدد غير صالح. يرجى اختيار قسم صحيح.';
        } else {
            $doUpdate = true;
        }
        $catCheck->close();
        if ($doUpdate) {
            
            $stmt = $conn->prepare(
                "UPDATE products SET category_id = ?, name = ?, description = ?, price = ?, quantity = ?, image = ?, status = ?, original_price = ?, discount_amount = ?, expiry_date = ? WHERE id = ? AND seller_id = ?"
            );

            if (!$stmt) die("Prepare failed: " . $conn->error);

            $orig_param = $original_price > 0 ? $original_price : null;
            $disc_param = $discount_amount > 0 ? $discount_amount : null;
            $exp_param = $expiry_date ?: null;

            $stmt->bind_param(
                "issdisssdsii",
                $category_id,
                $name,
                $description,
                $price,
                $quantity,
                $image_name,
                $status,
                $orig_param,
                $disc_param,
                $exp_param,
                $product_id,
                $user_id
            );

            if ($stmt->execute()) {
                if ($stmt->affected_rows > 0) {
                    $success = 'تم تحديث المنتج بنجاح';
                    header('Location: dashboard.php?success=product_updated');
                    exit;
                } else {
                    $error = 'لا يوجد أي تغييرات تم تعديلها. تحقق من بيانات المنتج.';
                }
            } else {
                $errMsg = $stmt->error;
                $error = 'خطأ أثناء التحديث: ' . $errMsg;
                @file_put_contents(__DIR__ . '/../logs/product_errors.log', date('Y-m-d H:i:s') . " - EDIT PRODUCT ERROR: " . $errMsg . "\n", FILE_APPEND);
            }
            $stmt->close();
        }
        }
    }

$conn->close();
$page_title = 'تعديل منتج';
include __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-10">
        <div class="card">
            <div class="card-header">
                <h4>تعديل منتج</h4>
            </div>
            <div class="card-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= $error ?></div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data">
                    <?php csrf_field(); ?>
                    <div class="mb-3">
                        <label>اسم المنتج *</label>
                        <input type="text" name="name" value="<?= htmlspecialchars($product['name']) ?>" required class="form-control">
                    </div>
                    <div class="mb-3">
                        <label>الوصف</label>
                        <textarea name="description" class="form-control" rows="5"><?= htmlspecialchars($product['description']) ?></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>السعر بعد التخفيض (دج) *</label>
                            <input type="number" name="price" step="0.01" min="0" value="<?= $product['price'] ?>" required class="form-control">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>السعر الأصلي (دج)</label>
                            <input type="number" name="original_price" step="0.01" min="0" value="<?= isset($product['original_price']) ? $product['original_price'] : '' ?>" class="form-control">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>قيمة التخفيض (محسوبة تلقائياً)</label>
                            <input type="text" id="discount_display_edit" readonly class="form-control" value="<?php echo (isset($product['original_price']) && $product['original_price'] > $product['price']) ? number_format($product['original_price'] - $product['price'], 2) . ' دج' : '0.00 دج'; ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>تاريخ انتهاء الصلاحية</label>
                            <input type="date" name="expiry_date" value="<?= isset($product['expiry_date']) ? $product['expiry_date'] : '' ?>" class="form-control">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>الكمية *</label>
                            <input type="number" name="quantity" min="0" value="<?= $product['quantity'] ?>" required class="form-control">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label>القسم *</label>
                        <select name="category_id" required class="form-select">
                            <option value="">اختر القسم</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo $cat['id']; ?>" <?= $product['category_id'] == $cat['id'] ? 'selected' : '' ?>><?php echo htmlspecialchars($cat['name_ar']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label>الحالة</label>
                        <select name="status" class="form-select">
                            <option value="active" <?= $product['status']==='active'?'selected':'' ?>>نشط</option>
                            <option value="inactive" <?= $product['status']==='inactive'?'selected':'' ?>>غير نشط</option>
                            <option value="sold" <?= $product['status']==='sold'?'selected':'' ?>>مباع</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label>صورة المنتج</label>
                        <?php if ($product['image']): ?>
                            <div class="mb-2">
                                <img src="<?= UPLOAD_URL . 'products/' . $product['image'] ?>" style="max-width:200px;">
                            </div>
                        <?php endif; ?>
                        <input type="file" name="image" accept="image/*">
                    </div>
                    <div class="mb-3">
                        <button type="submit" class="btn btn-primary">تعديل المنتج</button>
                        <a href="dashboard.php" class="btn btn-secondary">إلغاء</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const priceInput = document.querySelector('input[name="price"]');
    const originalPriceInput = document.querySelector('input[name="original_price"]');
    const discountDisplay = document.getElementById('discount_display_edit');

    function updateDiscount() {
        const price = parseFloat(priceInput.value) || 0;
        const originalPrice = parseFloat(originalPriceInput.value) || 0;
        const discount = originalPrice > price ? originalPrice - price : 0;
        discountDisplay.value = discount.toFixed(2) + ' دج';
    }

    priceInput.addEventListener('input', updateDiscount);
    originalPriceInput.addEventListener('input', updateDiscount);
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

