<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/csrf.php';

if (isLoggedIn()) {
    header('Location: ' . SITE_URL . '/index.php');
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $error = 'رمز الأمان غير صالح. يرجى المحاولة مرة أخرى.';
    } else {
        $email = trim($_POST['email'] ?? '');

        if (empty($email)) {
            $error = 'يرجى إدخال البريد الإلكتروني';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'يرجى إدخال بريد إلكتروني صحيح';
        } else {
            $conn = getDBConnection();
            $stmt = $conn->prepare("SELECT id, first_name FROM users WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();

                // Generate 6-digit code
                $code = sprintf('%06d', mt_rand(0, 999999));

                // Store in session with expiration
                $_SESSION['reset_code'] = $code;
                $_SESSION['reset_email'] = $email;
                $_SESSION['reset_user_id'] = $user['id'];
                $_SESSION['reset_expires'] = time() + (10 * 60); // 10 minutes

                // Send email
                $subject = 'رمز إعادة تعيين كلمة المرور';
                $message = "<html dir='rtl'><body style='font-family: Arial, sans-serif; direction: rtl;'>
                    <h2>رمز إعادة تعيين كلمة المرور</h2>
                    <p>مرحباً " . htmlspecialchars($user['first_name']) . "،</p>
                    <p>لقد طلبت إعادة تعيين كلمة المرور لحسابك في متجر يناير.</p>
                    <p>رمز التحقق الخاص بك هو: <strong style='font-size: 24px; color: #007bff;'>" . $code . "</strong></p>
                    <p>هذا الرمز صالح لمدة 10 دقائق فقط.</p>
                    <p>إذا لم تطلب إعادة التعيين، يرجى تجاهل هذا البريد الإلكتروني.</p>
                    <br>
                    <p>مع خالص التحية،<br>فريق متجر يناير</p>
                </body></html>";

                require_once __DIR__ . '/../config/email_config.php';
                $email_sent = sendEmailSimple($email, $subject, $message);

                if ($email_sent) {
                    header('Location: verify_reset_code.php');
                    exit;
                } else {
                    $lastEmailError = function_exists('getLastEmailError') ? getLastEmailError() : '';
                    if ($lastEmailError) {
                        error_log('Forgot password email error: ' . $lastEmailError);
                    }
                    $error = 'حدث خطأ في إرسال البريد الإلكتروني. يرجى التأكد من إعدادات SMTP والمحاولة مرة أخرى.';
                }
            } else {
                $error = 'البريد الإلكتروني غير موجود في النظام';
            }
            $conn->close();
        }
    }
}

$page_title = 'نسيت كلمة المرور';
include __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-5">
        <div class="card shadow">
            <div class="card-body p-5">
                <h2 class="text-center mb-4"><i class="fas fa-key"></i> نسيت كلمة المرور</h2>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo $success; ?></div>
                <?php endif; ?>

                <p class="text-muted text-center mb-4">
                    أدخل بريدك الإلكتروني المسجل وسنرسل لك رمز التحقق لإعادة تعيين كلمة المرور
                </p>

                <form method="POST" action="">
                    <?php csrf_field(); ?>
                    <div class="mb-3">
                        <label class="form-label">البريد الإلكتروني</label>
                        <input type="email" class="form-control" name="email" required
                               placeholder="أدخل بريدك الإلكتروني">
                    </div>

                    <button type="submit" class="btn btn-primary w-100 mb-3">
                        <i class="fas fa-paper-plane"></i> إرسال رمز التحقق
                    </button>
                </form>

                <div class="text-center">
                    <a href="login.php">العودة إلى تسجيل الدخول</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>