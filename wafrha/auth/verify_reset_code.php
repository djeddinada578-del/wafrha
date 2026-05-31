<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/csrf.php';

if (isLoggedIn()) {
    header('Location: ' . SITE_URL . '/index.php');
    exit;
}

// Check if reset session exists
if (!isset($_SESSION['reset_code']) || !isset($_SESSION['reset_expires'])) {
    header('Location: forgot_password.php');
    exit;
}

// Check if code has expired
if (time() > $_SESSION['reset_expires']) {
    unset($_SESSION['reset_code'], $_SESSION['reset_email'], $_SESSION['reset_user_id'], $_SESSION['reset_expires']);
    $error = 'انتهت صلاحية رمز التحقق. يرجى طلب رمز جديد.';
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['resend'])) {
        // Resend code
        if (!isset($_SESSION['reset_email'])) {
            $error = 'جلسة إعادة التعيين غير صالحة';
        } else {
            $email = $_SESSION['reset_email'];

            $conn = getDBConnection();
            $stmt = $conn->prepare("SELECT first_name FROM users WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();

                // Generate new 6-digit code
                $code = sprintf('%06d', mt_rand(0, 999999));

                // Update session
                $_SESSION['reset_code'] = $code;
                $_SESSION['reset_expires'] = time() + (10 * 60); // 10 minutes

                // Send email
                $subject = 'رمز إعادة تعيين كلمة المرور (إعادة إرسال)';
                $message = "<html dir='rtl'><body style='font-family: Arial, sans-serif; direction: rtl;'>
                    <h2>رمز إعادة تعيين كلمة المرور</h2>
                    <p>مرحباً " . htmlspecialchars($user['first_name']) . "،</p>
                    <p>رمز التحقق الجديد الخاص بك هو: <strong style='font-size: 24px; color: #007bff;'>" . $code . "</strong></p>
                    <p>هذا الرمز صالح لمدة 10 دقائق فقط.</p>
                    <br>
                    <p>مع خالص التحية،<br>فريق متجر يناير</p>
                </body></html>";

                require_once __DIR__ . '/../config/email_config.php';
                $email_sent = sendEmailSimple($email, $subject, $message);

                if ($email_sent) {
                    $success = 'تم إرسال رمز التحقق الجديد إلى بريدك الإلكتروني';
                } else {
                    $error = 'حدث خطأ في إرسال البريد الإلكتروني';
                }
            } else {
                $error = 'حدث خطأ في العثور على المستخدم';
            }
            $conn->close();
        }
    } elseif (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $error = 'رمز الأمان غير صالح. يرجى المحاولة مرة أخرى.';
    } else {
        $code = trim($_POST['code'] ?? '');

        if (empty($code)) {
            $error = 'يرجى إدخال رمز التحقق';
        } elseif (!preg_match('/^\d{6}$/', $code)) {
            $error = 'رمز التحقق يجب أن يكون 6 أرقام';
        } elseif (time() > $_SESSION['reset_expires']) {
            $error = 'انتهت صلاحية رمز التحقق. يرجى طلب رمز جديد.';
        } elseif ($code !== $_SESSION['reset_code']) {
            $error = 'رمز التحقق غير صحيح';
        } else {
            // Code is correct, proceed to reset password
            header('Location: reset_password.php');
            exit;
        }
    }
}

$page_title = 'التحقق من رمز إعادة التعيين';
include __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-5">
        <div class="card shadow">
            <div class="card-body p-5">
                <h2 class="text-center mb-4"><i class="fas fa-shield-alt"></i> التحقق من الرمز</h2>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo $success; ?></div>
                <?php endif; ?>

                <p class="text-muted text-center mb-4">
                    تم إرسال رمز التحقق المكون من 6 أرقام إلى بريدك الإلكتروني
                    <strong><?php echo htmlspecialchars($_SESSION['reset_email'] ?? ''); ?></strong>
                </p>

                <form method="POST" action="">
                    <?php csrf_field(); ?>
                    <div class="mb-3">
                        <label class="form-label">رمز التحقق (6 أرقام)</label>
                        <input type="text" class="form-control text-center" name="code"
                               maxlength="6" pattern="\d{6}" required
                               placeholder="000000" style="font-size: 24px; letter-spacing: 8px;">
                    </div>

                    <button type="submit" class="btn btn-primary w-100 mb-3">
                        <i class="fas fa-check"></i> التحقق والمتابعة
                    </button>
                </form>

                <div class="text-center mb-3">
                    <form method="POST" action="" class="d-inline">
                        <?php csrf_field(); ?>
                        <button type="submit" name="resend" value="1" class="btn btn-link">
                            <i class="fas fa-redo"></i> إعادة إرسال الرمز
                        </button>
                    </form>
                </div>

                <div class="text-center">
                    <a href="forgot_password.php">العودة إلى إدخال البريد الإلكتروني</a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Auto-focus the code input
document.addEventListener('DOMContentLoaded', function() {
    const codeInput = document.querySelector('input[name="code"]');
    if (codeInput) {
        codeInput.focus();
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>