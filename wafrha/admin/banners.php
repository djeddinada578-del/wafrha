<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/csrf.php';
requireAdmin();

$error = '';
$success = '';
$last_check_results = null;

$conn = getDBConnection();

if (isset($_GET['do']) && $_GET['do'] === 'delete_broken') {
    $res = $conn->query("SELECT id, image FROM banners");
    $deleted = 0;
    while ($row = $res->fetch_assoc()) {
        $img = $row['image'];
        $path = UPLOAD_DIR . 'banners/' . $img;
        if (!file_exists($path) || filesize($path) < 512) {
            $banner_id = intval($row['id']);
            $del = $conn->prepare("DELETE FROM banners WHERE id = ?");
            $del->bind_param("i", $banner_id);
            $del->execute();
            $del->close();

            if ($img) {
                $check_stmt = $conn->prepare("SELECT COUNT(*) as count FROM banners WHERE image = ?");
                $check_stmt->bind_param("s", $img);
                $check_stmt->execute();
                $check_result = $check_stmt->get_result();
                $check_row = $check_result->fetch_assoc();
                $check_stmt->close();
                if ($check_row['count'] == 0) {
                    $file_path = UPLOAD_DIR . 'banners/' . $img;
                    if (file_exists($file_path)) @unlink($file_path);
                }
            }

            $deleted++;
        }
    }

    header('Location: banners.php?deleted_broken=' . $deleted);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $error = 'رمز الأمان غير صالح. يرجى المحاولة مرة أخرى.';
    } else {
        if (isset($_POST['delete'])) {
            $banner_id = intval($_POST['banner_id'] ?? 0);

            $img_stmt = $conn->prepare("SELECT image FROM banners WHERE id = ?");
            $img_stmt->bind_param("i", $banner_id);
            $img_stmt->execute();
            $img_result = $img_stmt->get_result();
            $img_row = $img_result->fetch_assoc();
            $img_stmt->close();

            $stmt = $conn->prepare("DELETE FROM banners WHERE id = ?");
            $stmt->bind_param("i", $banner_id);
            $stmt->execute();

            if ($img_row && $img_row['image']) {
                $check_stmt = $conn->prepare("SELECT COUNT(*) as count FROM banners WHERE image = ?");
                $check_stmt->bind_param("s", $img_row['image']);
                $check_stmt->execute();
                $check_result = $check_stmt->get_result();
                $check_row = $check_result->fetch_assoc();
                $check_stmt->close();

                if ($check_row['count'] == 0) {
                    $file_path = UPLOAD_DIR . 'banners/' . $img_row['image'];
                    if (file_exists($file_path)) {
                        unlink($file_path);
                    }
                }
            }
            
            $stmt->close();
            $success = 'تم حذف الإعلان والصورة بنجاح';
        } elseif (isset($_POST['run_check'])) {

            $check_rows = [];
            $res = $conn->query("SELECT id, image, title, status FROM banners ORDER BY id ASC");
            while ($row = $res->fetch_assoc()) {
                $id = intval($row['id']);
                $img = trim((string)$row['image']);
                $fullPath = UPLOAD_DIR . 'banners/' . $img;
                $reason = null;

                if ($img === '') {
                    $reason = 'empty_filename';
                } elseif (!is_file($fullPath) || !file_exists($fullPath)) {
                    $reason = 'missing_file';
                } else {
                    $size = @filesize($fullPath);
                    if ($size === false || $size < 512) {
                        $reason = 'file_too_small';
                    } else {

                        $mostlyWhite = false;
                        $info = @getimagesize($fullPath);
                        if ($info && !empty($info['mime'])) {
                            $mime = $info['mime'];
                            $img_rsrc = null;
                            if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) $img_rsrc = @imagecreatefromjpeg($fullPath);
                            if ($mime === 'image/png' && function_exists('imagecreatefrompng')) $img_rsrc = @imagecreatefrompng($fullPath);
                            if ($mime === 'image/gif' && function_exists('imagecreatefromgif')) $img_rsrc = @imagecreatefromgif($fullPath);
                            if ($img_rsrc) {
                                $w = imagesx($img_rsrc); $h = imagesy($img_rsrc);
                                $samples = [[0.25,0.25],[0.5,0.25],[0.75,0.25],[0.25,0.5],[0.5,0.5],[0.75,0.5],[0.25,0.75],[0.5,0.75],[0.75,0.75]];
                                $white = 0; $total = 0;
                                foreach ($samples as $pt) {
                                    $x = min($w-1, max(0, (int)($w * $pt[0])));
                                    $y = min($h-1, max(0, (int)($h * $pt[1])));
                                    $rgb = @imagecolorat($img_rsrc, $x, $y);
                                    if ($rgb === false) continue;
                                    $r = ($rgb >> 16) & 0xFF; $g = ($rgb >> 8) & 0xFF; $b = $rgb & 0xFF;
                                    $l = 0.2126*$r + 0.7152*$g + 0.0722*$b;
                                    if ($l > 240) $white++;
                                    $total++;
                                }
                                @imagedestroy($img_rsrc);
                                if ($total > 0 && ($white / $total) > 0.8) $mostlyWhite = true;
                            }
                        }
                        if ($mostlyWhite) $reason = 'mostly_white';
                    }
                }

                if ($reason !== null) {
                    $check_rows[] = [
                        'id' => $id,
                        'image' => $img,
                        'path' => $fullPath,
                        'reason' => $reason,
                        'title' => $row['title'],
                        'status' => $row['status']
                    ];
                }
            }

            $last_check_results = $check_rows;
            $success = 'تم إجراء الفحص — ' . count($check_rows) . ' إعلان(ات) تالفة مكتشفة.';

            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'success' => true,
                    'count' => count($check_rows),
                    'results' => $check_rows,
                    'message' => $success
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
        } elseif (isset($_POST['delete_broken_all'])) {

            $res = $conn->query("SELECT id, image FROM banners");
            $deleted = 0;
            while ($row = $res->fetch_assoc()) {
                $img = $row['image'];
                $path = UPLOAD_DIR . 'banners/' . $img;
                if (!file_exists($path) || filesize($path) < 512) {
                    $banner_id = intval($row['id']);
                    $del = $conn->prepare("DELETE FROM banners WHERE id = ?");
                    $del->bind_param("i", $banner_id);
                    $del->execute();
                    $del->close();

                    if ($img) {
                        $check_stmt = $conn->prepare("SELECT COUNT(*) as count FROM banners WHERE image = ?");
                        $check_stmt->bind_param("s", $img);
                        $check_stmt->execute();
                        $check_result = $check_stmt->get_result();
                        $check_row = $check_result->fetch_assoc();
                        $check_stmt->close();
                        if ($check_row['count'] == 0) {
                            $file_path = UPLOAD_DIR . 'banners/' . $img;
                            if (file_exists($file_path)) @unlink($file_path);
                        }
                    }
                    $deleted++;
                }
            }
            $success = $deleted ? "تم حذف $deleted إعلان تالف" : 'لم يتم العثور على إعلانات تالفة للحذف';
        } else {
        $title = trim($_POST['title'] ?? '');
        $link = trim($_POST['link'] ?? '');
        $product_id = !empty($_POST['product_id']) ? intval($_POST['product_id']) : NULL;
        $seller_id = !empty($_POST['seller_id']) ? intval($_POST['seller_id']) : NULL;
        $status = $_POST['status'] ?? 'active';

        $image_name = '';
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = UPLOAD_DIR . 'banners/';
            $file_ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
            $image_name = uniqid() . '.' . $file_ext;
            $target_path = $upload_dir . $image_name;
            move_uploaded_file($_FILES['image']['tmp_name'], $target_path);

            if (!file_exists($target_path) || filesize($target_path) < 512) {
                if (file_exists($target_path)) @unlink($target_path);
                $error = 'الصورة صغيرة جداً أو تالفة. يرجى تحميل صورة صحيحة (أكبر من 512 بايت).';
            } else {
                $stmt = $conn->prepare("INSERT INTO banners (title, image, link, product_id, seller_id, status) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("sssiss", $title, $image_name, $link, $product_id, $seller_id, $status);
                
                if ($stmt->execute()) {
                    $success = 'تم إضافة الإعلان بنجاح';
                } else {
                    $error = 'حدث خطأ أثناء إضافة الإعلان';
                }
            }
        } else {
            $error = 'يرجى اختيار صورة';
        }
        }
    }
}

$banner_dir = UPLOAD_DIR . 'banners/';
if (is_dir($banner_dir)) {
    $files = scandir($banner_dir);
    foreach ($files as $file) {
        if ($file !== '.' && $file !== '..') {
            $check = $conn->query("SELECT COUNT(*) as cnt FROM banners WHERE image = '$file'");
            $row = $check->fetch_assoc();
            if ($row['cnt'] == 0) {
                @unlink($banner_dir . $file);
            }
        }
    }
}

$result = $conn->query("SELECT b.*, p.name as product_name, u.first_name, u.last_name as seller_name
    FROM banners b 
    LEFT JOIN products p ON b.product_id = p.id 
    LEFT JOIN users u ON b.seller_id = u.id
    ORDER BY b.created_at DESC");
$banners = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

$broken_banners = [];
foreach ($banners as $b_item) {
    $fp = UPLOAD_DIR . 'banners/' . ($b_item['image'] ?? '');
    if (empty($b_item['image']) || !file_exists($fp) || filesize($fp) < 512) {
        $broken_banners[] = $b_item;
    }
}

$result = $conn->query("SELECT id, name FROM products ORDER BY name");
$products = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

// Get sellers with active discounts
$sellers_result = $conn->query("SELECT DISTINCT u.id, u.first_name, u.last_name 
    FROM users u 
    JOIN products p ON u.id = p.seller_id 
    WHERE u.role = 'seller' AND p.status = 'active' AND p.discount_amount > 0 
    ORDER BY u.first_name, u.last_name");
$sellers = $sellers_result ? $sellers_result->fetch_all(MYSQLI_ASSOC) : [];

$conn->close();

if (isset($_GET['deleted_broken'])) {
    $count = intval($_GET['deleted_broken']);
    $success = $count > 0 ? ("تم حذف $count إعلان تالف") : 'لم يتم العثور على إعلانات تالفة للحذف';
}

$page_title = 'إدارة الإعلانات';
include __DIR__ . '/../includes/header.php';
?>

<div class="row">
    <div class="col-md-4 mb-4">
        <div class="card">
            <div class="card-header">
                <h5><i class="fas fa-plus"></i> إضافة إعلان جديد</h5>
            </div>
            <div class="card-body">
                <?php if ($error): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>
                
                <?php if ($success): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
                <?php endif; ?>
                
                <form method="POST" enctype="multipart/form-data">
                    <?php csrf_field(); ?>
                    <div class="mb-3">
                        <label class="form-label">العنوان</label>
                        <input type="text" class="form-control" name="title">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">الصورة *</label>
                        <input type="file" class="form-control" name="image" accept="image/*" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">رابط (اختياري)</label>
                        <input type="url" class="form-control" name="link" placeholder="https://...">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">ربط ببائع (مطلوب للإعلانات)</label>
                        <select class="form-select" name="seller_id" id="sellerSelect" required>
                            <option value="">اختر بائع</option>
                            <?php foreach ($sellers as $seller): ?>
                            <option value="<?php echo $seller['id']; ?>"><?php echo htmlspecialchars($seller['first_name'] . ' ' . $seller['last_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">يجب اختيار بائع لديه منتجات بخصومات نشطة</div>
                        <div id="sellerPreview" class="mt-2" style="display: none;">
                            <small class="text-success">البائع المحدد: <span id="sellerName"></span></small>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">الحالة</label>
                        <select class="form-select" name="status">
                            <option value="active">نشط</option>
                            <option value="inactive">غير نشط</option>
                        </select>
                    </div>
                    
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-save"></i> حفظ
                    </button>
                </form>
            </div>
        </div>
    </div>
    
    <div class="col-md-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-image"></i> الإعلانات</h5>
                <form method="POST" id="runCheckForm" action="banners.php#scan-results" class="m-0 d-flex align-items-center" onsubmit="this.querySelector('button[type=submit]').disabled=true; this.querySelector('#run-check-spinner').style.display='inline-block';">
                    <?php csrf_field(); ?>
                    <button type="submit" id="run-check-btn" name="run_check" value="1" class="btn btn-sm btn-primary me-2" title="اضغط لتشغيل فحص الإعلانات الآن">
                        <span id="run-check-spinner" style="display:none; margin-right:6px;"><i class="fas fa-circle-notch fa-spin"></i></span>
                        <i class="fas fa-search"></i> فحص الآن
                    </button>
                </form>
            </div>
            <div class="card-body">
                <?php if (!empty($broken_banners)): ?>
                <div class="alert alert-warning d-flex justify-content-between align-items-center">
                    <div>
                        <strong>إعلانات تالفة:</strong> <?php echo count($broken_banners); ?> — تحتوي على صورة مفقودة أو تالفة.
                    </div>
                    <form method="POST" onsubmit="return confirm('هل تريد حذف جميع الإعلانات التالفة؟');" class="m-0">
                        <?php csrf_field(); ?>
                        <button type="submit" name="delete_broken_all" value="1" class="btn btn-sm btn-danger">حذف الكل</button>
                    </form>
                </div>
                <div class="row mb-3">
                    <?php foreach ($broken_banners as $b): ?>
                    <div class="col-md-6 mb-2">
                        <div class="card border-danger">
                            <div class="card-body py-2">
                                <h6 class="mb-1"><?php echo htmlspecialchars($b['title'] ?: 'بدون عنوان'); ?></h6>
                                <p class="small text-muted mb-1">ملف: <?php echo htmlspecialchars($b['image']); ?> — ID: <?php echo $b['id']; ?></p>
                                <form method="POST" class="d-inline" onsubmit="return confirm('هل أنت متأكد من حذف هذا الإعلان؟');">
                                    <?php csrf_field(); ?>
                                    <input type="hidden" name="banner_id" value="<?php echo $b['id']; ?>">
                                    <input type="hidden" name="delete" value="1">
                                    <button type="submit" class="btn btn-sm btn-danger"><i class="fas fa-trash"></i> حذف</button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <!-- Last run check results (when admin clicked "فحص الآن") -->
                <?php if ($last_check_results !== null): ?>
                <div class="card mb-3" id="scan-results">
                    <div class="card-header">
                        نتيجة الفحص الآن — <?php echo count($last_check_results); ?> إعلان(ات) تالفة
                    </div>
                    <div class="card-body small">
                        <?php if (empty($last_check_results)): ?>
                            <div class="alert alert-success">لا توجد إعلانات تالفة.</div>
                        <?php else: ?>
                            <ul class="list-unstyled mb-0">
                                <?php foreach ($last_check_results as $cr): ?>
                                    <li style="padding:6px 0; border-bottom:1px dashed #eee;">
                                        <strong>ID: <?php echo intval($cr['id']); ?></strong>
                                        — reason: <code><?php echo htmlspecialchars($cr['reason']); ?></code>
                                        — DB: <code><?php echo htmlspecialchars($cr['image'] ?: '(empty)'); ?></code>
                                        <div class="text-muted mt-1">Path: <code><?php echo htmlspecialchars($cr['path']); ?></code></div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (empty($banners)): ?>
                <p class="text-muted">لا توجد إعلانات</p>
                <?php else: ?>
                <div class="row">
                    <?php foreach ($banners as $banner): ?>
                    <div class="col-md-6 mb-4">
                        <div class="card">
                            <?php
                            $banner_img_path = UPLOAD_DIR . 'banners/' . $banner['image'];
                            if (!empty($banner['image']) && file_exists($banner_img_path) && filesize($banner_img_path) >= 512): ?>
                                <img src="<?php echo UPLOAD_URL . 'banners/' . $banner['image']; ?>" class="card-img-top" style="height: 200px; object-fit: cover;">
                            <?php else: ?>
                                <div class="card-img-top d-flex align-items-center justify-content-center" style="height:200px; background:#f8f9fa;">
                                    <i class="fas fa-image fa-3x text-muted"></i>
                                </div>
                            <?php endif; ?>
                            <div class="card-body">
                                <h6><?php echo htmlspecialchars($banner['title'] ?: 'بدون عنوان'); ?></h6>
                                <?php if (!empty($banner['image']) && file_exists($banner_img_path) && filesize($banner_img_path) >= 1):
                                    $fsize = round(filesize($banner_img_path)/1024);
                                    $dims = @getimagesize($banner_img_path);
                                ?>
                                    <div class="small text-muted mb-1">ملف: <a href="<?php echo UPLOAD_URL . 'banners/' . rawurlencode($banner['image']); ?>" target="_blank">عرض الصورة الأصلية</a>
                                    <?php if (!empty($fsize)): ?> — <?php echo $fsize; ?> KB<?php endif; ?>
                                    <?php if (!empty($dims)): ?> — <?php echo intval($dims[0]) . '×' . intval($dims[1]); ?><?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (empty($banner['image']) || !file_exists($banner_img_path) || filesize($banner_img_path) < 512): ?>
                                    <span class="badge bg-danger ms-2">ملف مفقود/تالف</span>
                                <?php endif; ?>
                                <?php if ($banner['product_name']): ?>
                                <p class="small text-muted">منتج: <?php echo htmlspecialchars($banner['product_name']); ?></p>
                                <?php endif; ?>
                                <?php if ($banner['seller_name']): ?>
                                <p class="small text-muted">البائع: <?php echo htmlspecialchars($banner['first_name'] . ' ' . $banner['seller_name']); ?></p>
                                <?php endif; ?>
                                <p>
                                    <span class="badge bg-<?php echo $banner['status'] === 'active' ? 'success' : 'secondary'; ?>">
                                        <?php echo $banner['status'] === 'active' ? 'نشط' : 'غير نشط'; ?>
                                    </span>
                                </p>
                                <form method="POST" class="d-inline" onsubmit="return confirm('هل أنت متأكد من حذف هذا الإعلان؟');">
                                    <?php csrf_field(); ?>
                                    <input type="hidden" name="banner_id" value="<?php echo $banner['id']; ?>">
                                    <input type="hidden" name="delete" value="1">
                                    <button type="submit" class="btn btn-sm btn-danger">
                                        <i class="fas fa-trash"></i> حذف
                                    </button>
                                </form>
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

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('runCheckForm');
    if (!form) return;
    form.addEventListener('submit', function(e) {
        e.preventDefault();
        const btn = document.getElementById('run-check-btn');
        const spinner = document.getElementById('run-check-spinner');
        btn.disabled = true;
        spinner.style.display = 'inline-block';

        const fd = new FormData(form);
        fd.set('run_check', '1');

        fetch('banners.php', {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(r => {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.json();
        }).then(data => {
            btn.disabled = false;
            spinner.style.display = 'none';

            let html = '<div class="card mb-3" id="scan-results">';
            html += '<div class="card-header">نتيجة الفحص الآن — ' + (data.count || 0) + ' إعلان(ات) تالفة</div>';
            html += '<div class="card-body small">';
            if (!data.count) {
                html += '<div class="alert alert-success">لا توجد إعلانات تالفة.</div>';
            } else {
                html += '<ul class="list-unstyled mb-0">';
                data.results.forEach(function(cr){
                    html += '<li style="padding:6px 0; border-bottom:1px dashed #eee;">';
                    html += '<strong>ID: ' + cr.id + '</strong> — reason: <code>' + cr.reason + '</code> — DB: <code>' + (cr.image || '(empty)') + '</code>';
                    html += '<div class="text-muted mt-1">Path: <code>' + (cr.path || '') + '</code></div>';
                    html += '</li>';
                });
                html += '</ul>';
            }
            html += '</div></div>';

            const existing = document.getElementById('scan-results');
            const container = document.querySelector('.col-md-8 .card .card-body');
            if (existing) existing.remove();
            if (container) {
                container.insertAdjacentHTML('afterbegin', html);
                document.getElementById('scan-results').scrollIntoView({behavior:'smooth'});
            } else {
                alert(data.message || 'تم');
            }

            const leftBody = document.querySelector('.col-md-4 .card .card-body');
            if (leftBody) {
                const prev = leftBody.querySelector('.alert-run-check');
                if (prev) prev.remove();
                const a = document.createElement('div');
                a.className = 'alert alert-success alert-run-check';
                a.textContent = data.message || ('تم إجراء الفحص — ' + (data.count || 0));
                leftBody.insertAdjacentElement('afterbegin', a);
                setTimeout(()=>{ a.remove(); }, 5000);
            }
        }).catch(err => {
            btn.disabled = false;
            spinner.style.display = 'none';
            alert('خطأ أثناء الفحص: ' + err.message);
        });
    });
});

// Seller preview functionality
document.getElementById('sellerSelect').addEventListener('change', function() {
    const select = this;
    const preview = document.getElementById('sellerPreview');
    const sellerName = document.getElementById('sellerName');
    
    if (select.value) {
        const option = select.querySelector('option[value="' + select.value + '"]');
        if (option) {
            sellerName.textContent = option.textContent;
            preview.style.display = 'block';
        }
    } else {
        preview.style.display = 'none';
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
