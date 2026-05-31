<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/csrf.php';
requireSeller();

$error = '';
$success = '';

$form_conn = getDBConnection();
$cat_stmt = $form_conn->prepare("SELECT id, name_ar FROM categories ORDER BY id");
$cat_stmt->execute();
$categories_raw = $cat_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$cat_stmt->close();
$form_conn->close();

$unique_categories = [];
foreach ($categories_raw as $cat) {
    $nameKey = trim($cat['name_ar']);
    if (!isset($unique_categories[$nameKey])) {
        $unique_categories[$nameKey] = $cat;
    }
}
$categories = array_values($unique_categories);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $error = 'رمز الأمان غير صالح. يرجى المحاولة مرة أخرى.';
    } else {
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $price = floatval($_POST['price'] ?? 0); 
    $original_price = floatval($_POST['original_price'] ?? 0);
    
    $discount_amount = ($original_price > $price) ? ($original_price - $price) : 0;
    $discount_percent = ($original_price > 0 && $original_price > $price) ? round((($original_price - $price) / $original_price) * 100, 2) : 0;
    $expiry_date = trim($_POST['expiry_date'] ?? '');
    $quantity = intval($_POST['quantity'] ?? 0);
    $category_id = intval($_POST['category_id'] ?? 0);
    
    if (empty($name) || $price <= 0 || $category_id <= 0) {
        $error = 'يرجى ملء جميع الحقول المطلوبة';
    } else {
        
        $conn = getDBConnection();
        $catCheck = $conn->prepare("SELECT id FROM categories WHERE id = ?");
        $catCheck->bind_param("i", $category_id);
        $catCheck->execute();
        $catRes = $catCheck->get_result();
        if ($catRes->num_rows == 0) {
            $error = 'القسم المحدد غير صالح. يرجى اختيار قسم صحيح.';
            $catCheck->close();
            $conn->close();
        } else {
            $catCheck->close();
            
        
        $image_name = '';
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = UPLOAD_DIR . 'products/';
            $file_ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
            $image_name = uniqid() . '.' . $file_ext;
            move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir . $image_name);
        }
        
            $seller_id = $_SESSION['user_id'];
            $stmt = $conn->prepare("INSERT INTO products (seller_id, category_id, name, description, price, quantity, image, original_price, discount_amount, expiry_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) die('Prepare failed: ' . $conn->error);
        $original_param = $original_price > 0 ? $original_price : null;
        $discount_param = $discount_amount > 0 ? $discount_amount : null;
        $expiry_param = $expiry_date ?: null;
        $stmt->bind_param("iissdisdds", $seller_id, $category_id, $name, $description, $price, $quantity, $image_name, $original_param, $discount_param, $expiry_param);
        
        if ($stmt->execute()) {
            $success = 'تم إضافة المنتج بنجاح';
            header('Location: dashboard.php?success=product_added');
            exit;
        } else {
            $errMsg = $stmt->error;
            $error = 'حدث خطأ أثناء إضافة المنتج: ' . $errMsg;
            
            @file_put_contents(__DIR__ . '/../logs/product_errors.log', date('Y-m-d H:i:s') . " - ADD PRODUCT ERROR: " . $errMsg . "\n", FILE_APPEND);
        }
            $conn->close();
        }
        }
    }
}

$page_title = 'إضافة منتج';
include __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-10">
        <div class="card" style="border: 2px solid var(--border-color); background: var(--card-bg); box-shadow: 0 10px 30px rgba(220, 53, 69, 0.2);">
            <div class="card-header" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--accent-color) 100%); border-bottom: 3px solid var(--accent-color);">
                <h4 class="mb-0" style="color: white; font-weight: bold;">
                    <i class="fas fa-plus"></i> إضافة منتج جديد
                </h4>
            </div>
            <div class="card-body" style="background: var(--card-bg); padding: 30px;">
                <?php if ($error): ?>
                <div class="alert alert-danger" style="background: var(--card-bg); border: 2px solid var(--primary-color); border-left: 4px solid var(--primary-color); color: var(--text-light);">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                </div>
                <?php endif; ?>
                
                <form method="POST" enctype="multipart/form-data">
                    <?php csrf_field(); ?>
                    <div class="mb-4">
                        <label class="form-label" style="color: var(--text-light); font-weight: bold;">
                            <i class="fas fa-tag"></i> اسم المنتج *
                        </label>
                        <input type="text" class="form-control" name="name" required style="background: var(--card-bg); border: 2px solid var(--border-color); color: var(--text-light);">
                    </div>
                    
                    <div class="mb-4">
                        <label class="form-label" style="color: var(--text-light); font-weight: bold;">
                            <i class="fas fa-align-right"></i> الوصف
                        </label>
                        <textarea class="form-control" name="description" rows="5" style="background: var(--card-bg); border: 2px solid var(--border-color); color: var(--text-light);"></textarea>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-4">
                            <label class="form-label" style="color: var(--text-light); font-weight: bold;">
                                <i class="fas fa-dollar-sign"></i> السعر بعد التخفيض (دج) *
                            </label>
                            <input type="number" class="form-control" name="price" step="0.01" min="0" required style="background: var(--card-bg); border: 2px solid var(--border-color); color: var(--text-light);">
                        </div>
                        <div class="col-md-6 mb-4">
                            <label class="form-label" style="color: var(--text-light); font-weight: bold;">
                                <i class="fas fa-tag"></i> السعر الأصلي (دج)
                            </label>
                            <input type="number" class="form-control" name="original_price" step="0.01" min="0" style="background: var(--card-bg); border: 2px solid var(--border-color); color: var(--text-light);">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-4">
                            <label class="form-label" style="color: var(--text-light); font-weight: bold;">
                                <i class="fas fa-percent"></i> نسبة التخفيض (%) (تحسب تلقائياً)
                            </label>
                            <input type="text" id="discount_display" readonly class="form-control" style="background: var(--card-bg); border: 2px solid var(--border-color); color: var(--text-light);">
                        </div>
                        <div class="col-md-6 mb-4">
                            <label class="form-label" style="color: var(--text-light); font-weight: bold;">
                                <i class="fas fa-calendar-alt"></i> تاريخ انتهاء الصلاحية
                            </label>
                            <input type="date" class="form-control" name="expiry_date" style="background: var(--card-bg); border: 2px solid var(--border-color); color: var(--text-light);">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-4">
                            <label class="form-label" style="color: var(--text-light); font-weight: bold;">
                                <i class="fas fa-sort-numeric-up"></i> الكمية *
                            </label>
                            <input type="number" class="form-control" name="quantity" min="0" required style="background: var(--card-bg); border: 2px solid var(--border-color); color: var(--text-light);">
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label class="form-label" style="color: var(--text-light); font-weight: bold;">
                            <i class="fas fa-folder"></i> القسم *
                        </label>
                        <select class="form-select" name="category_id" required style="background: var(--card-bg); border: 2px solid var(--border-color); color: var(--text-light);">
                            <option value="">اختر القسم</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo $cat['id']; ?>"><?php echo htmlspecialchars($cat['name_ar']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted" style="color: var(--text-muted);">اختر القسم المناسب لمنتجك</small>
                    </div>
                    
                    <div class="mb-4">
    <label class="form-label" style="color: var(--text-light); font-weight: bold;">
        <i class="fas fa-image"></i> صورة المنتج
    </label>

    <input
        type="file"
        class="form-control"
        name="image"
        accept="image/*"
        style="background: var(--card-bg); border: 2px solid var(--border-color); color: var(--text-light);"
    >
</div>

<div class="text-center">
    <button type="submit" class="btn btn-success btn-lg">
        <i class="fas fa-plus-circle"></i>
        نشر المنتج
    </button>
</div>

                </form>
            </div>
        </div>
    </div>
</div>

<script>
    // حساب نسبة التخفيض تلقائياً
    const priceInput = document.querySelector('input[name="price"]');
    const originalPriceInput = document.querySelector('input[name="original_price"]');
    const discountDisplay = document.getElementById('discount_display');

    function calculateDiscount() {
        const price = parseFloat(priceInput.value) || 0;
        const originalPrice = parseFloat(originalPriceInput.value) || 0;

        if (originalPrice > 0 && originalPrice > price) {
            const discountPercent = Math.round(((originalPrice - price) / originalPrice) * 100 * 100) / 100;
            discountDisplay.value = discountPercent + '%';
        } else if (originalPrice > 0 && originalPrice === price) {
            discountDisplay.value = '0%';
        } else {
            discountDisplay.value = '';
        }
    }

    // حساب عند تغيير السعر
    priceInput.addEventListener('input', calculateDiscount);
    
    // حساب عند تغيير السعر الأصلي
    originalPriceInput.addEventListener('input', calculateDiscount);

    // حساب عند تحميل الصفحة إذا كانت هناك قيم
    calculateDiscount();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>