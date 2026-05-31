<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/csrf.php';
requireLogin();

$page_title = 'تعديل الملف الشخصي';

$conn = getDBConnection();
$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $error = 'رمز الأمان غير صالح. يرجى المحاولة مرة أخرى.';
    } else {
        $phone = trim($_POST['phone'] ?? '');
    $birth_date = trim($_POST['birth_date'] ?? '');
    $city = trim($_POST['city'] ?? '');

    
    $error = '';
    if ($birth_date !== '') {
        $d = date_parse($birth_date);
        if (!checkdate($d['month'] ?? 0, $d['day'] ?? 0, $d['year'] ?? 0)) {
            $error = 'تاريخ الميلاد غير صالح';
        }
    }

    if (empty($error)) {
        $stmt = $conn->prepare("UPDATE users SET phone = ?, birth_date = ?, city = ? WHERE id = ?");
        $stmt->bind_param('sssi', $phone, $birth_date, $city, $user_id);
        if ($stmt->execute()) {
            $stmt->close();
            $conn->close();
            header('Location: profile.php?success=profile_updated');
            exit;
        } else {
            $error = 'فشل حفظ التغييرات';
            $stmt->close();
        }
        }
    }
}

$stmt = $conn->prepare("SELECT phone, birth_date, city, first_name, last_name FROM users WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();
$conn->close();

include __DIR__ . '/includes/header.php';

?>

<div class="container mt-4">
    <h3>تعديل الملف الشخصي</h3>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="card-body">
            <form method="POST">
                <div class="mb-3">
                    <label class="form-label">الاسم الكامل</label>
                    <input type="text" class="form-control" disabled value="<?php echo htmlspecialchars(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')); ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label">رقم الهاتف</label>
                    <input type="text" name="phone" class="form-control" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label">تاريخ الميلاد</label>
                    <input type="date" name="birth_date" class="form-control" value="<?php echo htmlspecialchars($user['birth_date'] ?? ''); ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label">المدينة</label>
                    <input type="text" name="city" class="form-control" value="<?php echo htmlspecialchars($user['city'] ?? ''); ?>">
                </div>

                <div class="d-flex gap-2">
                    <button class="btn btn-primary" type="submit">حفظ التغييرات</button>
                    <a href="profile.php" class="btn btn-secondary">إلغاء</a>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
