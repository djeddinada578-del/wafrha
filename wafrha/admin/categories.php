<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/csrf.php';
requireAdmin();

$conn = getDBConnection();
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $name_ar = trim($_POST['name_ar'] ?? '');
    
    if (empty($name_ar)) {
        $error = "يرجى إدخال اسم القسم";
    } else {
        $name_en = $name_ar; 
        $stmt = $conn->prepare("INSERT INTO categories (name_ar, name_en) VALUES (?, ?)");
        
        if ($stmt === false) {
            $error = "خطأ في قاعدة البيانات: " . $conn->error;
        } else {
            $stmt->bind_param("ss", $name_ar, $name_en);
            
            if ($stmt->execute()) {
                $success = "تم إضافة القسم بنجاح";
            } else {
                if (strpos($stmt->error, 'Duplicate') !== false) {
                    $error = "هذا القسم موجود بالفعل";
                } else {
                    $error = "حدث خطأ في الإضافة";
                }
            }
            $stmt->close();
        }
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $error = 'رمز الأمان غير صالح. يرجى المحاولة مرة أخرى.';
    } else {
        $category_id = intval($_POST['category_id']);
        $stmt = $conn->prepare("SELECT id FROM categories WHERE id = ? AND name_ar = 'غير مصنف'");
        if ($stmt === false) {
            $error = "خطأ في قاعدة البيانات: " . $conn->error;
        } else {
            $stmt->bind_param("i", $category_id);
            $stmt->execute();
            
            if ($stmt->get_result()->num_rows > 0) {
                $error = "لا يمكن حذف قسم 'غير مصنف'";
                $stmt->close();
            } else {
                $stmt->close();
                $stmt = $conn->prepare("SELECT COUNT(*) as count FROM products WHERE category_id = ?");
                $stmt->bind_param("i", $category_id);
                $stmt->execute();
                $result = $stmt->get_result();
                $check = $result->fetch_assoc();
                $product_count = $check['count'];
                $stmt->close();

                $stmt = $conn->prepare("SELECT id FROM categories WHERE name_ar = 'غير مصنف' LIMIT 1");
                $stmt->execute();
                $uncategorized = $stmt->get_result()->fetch_assoc();
                $uncategorized_id = $uncategorized['id'] ?? null;
                $stmt->close();
                
                if ($product_count > 0 && $uncategorized_id) {

                    $stmt = $conn->prepare("UPDATE products SET category_id = ? WHERE category_id = ?");
                    $stmt->bind_param("ii", $uncategorized_id, $category_id);
                    $stmt->execute();
                    $stmt->close();
                }

                $stmt = $conn->prepare("DELETE FROM categories WHERE id = ?");
                $stmt->bind_param("i", $category_id);
                
                if ($stmt->execute()) {
                    $success = "تم حذف القسم بنجاح" . ($product_count > 0 ? " وتم نقل $product_count منتج(ات) إلى 'غير مصنف'" : "");
                } else {
                    $error = "حدث خطأ في الحذف";
                }
                $stmt->close();
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $error = 'رمز الأمان غير صالح. يرجى المحاولة مرة أخرى.';
    } else {
        $category_id = intval($_POST['category_id']);
        $name_ar = trim($_POST['name_ar'] ?? '');

        if (empty($name_ar)) {
            $error = 'يرجى إدخال اسم القسم';
        } else {
            $stmt = $conn->prepare("UPDATE categories SET name_ar = ?, name_en = ? WHERE id = ?");
            if ($stmt === false) {
                $error = "خطأ في قاعدة البيانات: " . $conn->error;
            } else {
                $name_en = $name_ar;
                $stmt->bind_param("ssi", $name_ar, $name_en, $category_id);
                if ($stmt->execute()) {
                    $success = 'تم تحديث القسم بنجاح';
                } else {
                    $error = 'حدث خطأ في التحديث';
                }
                $stmt->close();
            }
        }
    }
}

$stmt = $conn->prepare("SELECT c.id, c.name_ar, c.name_en, COUNT(p.id) as product_count 
    FROM categories c 
    LEFT JOIN products p ON c.id = p.category_id 
    GROUP BY c.id 
    ORDER BY c.name_ar");

if ($stmt === false) {
    $error = "خطأ في قاعدة البيانات: " . $conn->error;
    $categories = [];
} else {
    $stmt->execute();
    $result = $stmt->get_result();
    $categories = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$conn->close();

$page_title = 'إدارة الأقسام';
include __DIR__ . '/../includes/header.php';
?>

<?php if ($error): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert">
    <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<?php if ($success): ?>
<div class="alert alert-success alert-dismissible fade show" role="alert">
    <i class="fas fa-check-circle"></i> <?php echo $success; ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<div class="row mb-4">
    <div class="col-md-12">
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
            <i class="fas fa-plus"></i> إضافة قسم جديد
        </button>
    </div>
</div>

<div class="card shadow">
    <div class="card-header bg-primary text-white">
        <h5 class="mb-0"><i class="fas fa-folder"></i> إدارة الأقسام</h5>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped table-hover">
                <thead class="table-dark">
                    <tr>
                        <th>اسم القسم</th>
                        <th>عدد المنتجات</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($categories as $category): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($category['name_ar']); ?></td>
                        <td>
                            <span class="badge bg-info"><?php echo $category['product_count']; ?></span>
                        </td>
                        <td>
                            <button class="btn btn-sm btn-warning" type="button" onclick="openEditModal(<?php echo $category['id']; ?>, '<?php echo htmlspecialchars(addslashes($category['name_ar'])); ?>')" data-bs-toggle="modal" data-bs-target="#editCategoryModal" title="تعديل القسم">
                                <i class="fas fa-edit"></i>
                            </button>
                            <form method="POST" style="display:inline;" onsubmit="return deleteCategory(<?php echo $category['id']; ?>, <?php echo $category['product_count']; ?>, '<?php echo htmlspecialchars($category['name_ar']); ?>');">
                                <?php csrf_field(); ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="category_id" value="<?php echo $category['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-danger" title="حذف القسم" <?php if ($category['name_ar'] === 'غير مصنف') echo 'disabled'; ?>>
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal for adding category -->
<div class="modal fade" id="addCategoryModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">إضافة قسم جديد</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <?php csrf_field(); ?>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">اسم القسم *</label>
                        <input type="text" class="form-control" name="name_ar" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إغلاق</button>
                    <input type="hidden" name="action" value="add">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-plus"></i> إضافة
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal for editing category -->
<div class="modal fade" id="editCategoryModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">تعديل القسم</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <?php csrf_field(); ?>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">اسم القسم *</label>
                        <input type="text" class="form-control" name="name_ar" id="edit_category_name" required>
                        <input type="hidden" name="category_id" id="edit_category_id">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إغلاق</button>
                    <input type="hidden" name="action" value="edit">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> حفظ
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function deleteCategory(categoryId, productCount, categoryName) {
    let message = 'هل أنت متأكد من حذف القسم "' + categoryName + '"؟';
    
    if (productCount > 0) {
        message += '\n\n⚠️ تنبيه: هذا القسم يحتوي على ' + productCount + ' منتج(ات).\nسيتم نقل المنتجات إلى قسم "غير مصنف" تلقائياً.';
    }
    
    return confirm(message);
}
</script>

<script>
function openEditModal(id, name) {
    const nameInput = document.getElementById('edit_category_name');
    const idInput = document.getElementById('edit_category_id');
    if (nameInput && idInput) {
        nameInput.value = name;
        idInput.value = id;
    }
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
