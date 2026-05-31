<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/csrf.php';

if (isLoggedIn()) {
    header('Location: ' . SITE_URL . '/index.php');
    exit;
}

// Check if reset session exists and code was verified
if (!isset($_SESSION['reset_user_id']) || !isset($_SESSION['reset_code'])) {
    header('Location: forgot_password.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $error = 'رمز الأمان غير صالح. يرجى المحاولة مرة أخرى.';
    } else {
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if (empty($password)) {
            $error = 'يرجى إدخال كلمة المرور الجديدة';
        } elseif (strlen($password) < 6) {
            $error = 'كلمة المرور يجب أن تكون على الأقل 6 أحرف';
        } elseif ($password !== $confirm_password) {
            $error = 'كلمة المرور وتأكيدها غير متطابقين';
        } else {
            // Update password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $user_id = $_SESSION['reset_user_id'];

            $conn = getDBConnection();
            $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->bind_param("si", $hashed_password, $user_id);

            if ($stmt->execute()) {
                // Clear reset session
                unset($_SESSION['reset_code'], $_SESSION['reset_email'], $_SESSION['reset_user_id'], $_SESSION['reset_expires']);

                $conn->close();
                header('Location: login.php?success=password_reset');
                exit;
            } else {
                $error = 'حدث خطأ في تحديث كلمة المرور. يرجى المحاولة مرة أخرى.';
            }
            $conn->close();
        }
    }
}

$page_title = 'إعادة تعيين كلمة المرور';
include __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-5">
        <div class="card shadow">
            <div class="card-body p-5">
                <h2 class="text-center mb-4"><i class="fas fa-lock"></i> إعادة تعيين كلمة المرور</h2>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>

                <p class="text-muted text-center mb-4">
                    أدخل كلمة المرور الجديدة
                </p>

                <form method="POST" action="">
                    <?php csrf_field(); ?>
                    <div class="mb-3">
                        <label class="form-label">كلمة المرور الجديدة</label>
                        <div class="input-group">
                            <input type="password" id="password" class="form-control" name="password" required minlength="6">
                            <button type="button" class="btn btn-outline-secondary" onclick="togglePassword('password')">
                                👁️
                            </button>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">تأكيد كلمة المرور</label>
                        <div class="input-group">
                            <input type="password" id="confirm_password" class="form-control" name="confirm_password" required minlength="6">
                            <button type="button" class="btn btn-outline-secondary" onclick="togglePassword('confirm_password')">
                                👁️
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-success w-100 mb-3">
                        <i class="fas fa-save"></i> حفظ كلمة المرور الجديدة
                    </button>
                </form>

                <div class="text-center">
                    <a href="forgot_password.php">العودة إلى البداية</a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function togglePassword(inputId) {
    const input = document.getElementById(inputId);
    if (input.type === "password") {
        input.type = "text";
    } else {
        input.type = "password";
    }
}

// Password strength indicator (optional)
document.getElementById('password').addEventListener('input', function() {
    const password = this.value;
    const confirm = document.getElementById('confirm_password');

    if (confirm.value && password !== confirm.value) {
        confirm.setCustomValidity('كلمة المرور غير متطابقة');
    } else {
        confirm.setCustomValidity('');
    }
});

document.getElementById('confirm_password').addEventListener('input', function() {
    const confirm = this.value;
    const password = document.getElementById('password').value;

    if (password && confirm !== password) {
        this.setCustomValidity('كلمة المرور غير متطابقة');
    } else {
        this.setCustomValidity('');
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>