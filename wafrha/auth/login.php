<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/csrf.php';


if (isLoggedIn()) {
    header('Location: ' . SITE_URL . '/index.php');
    exit;
}


$error = '';
$success = $_GET['success'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $error = 'رمز الأمان غير صالح. يرجى المحاولة مرة أخرى.';
    } else {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        
        if (empty($email) || empty($password)) {
        $error = 'يرجى إدخال البريد الإلكتروني وكلمة المرور';
    } else {
        $conn = getDBConnection();
        $stmt = $conn->prepare("SELECT id, first_name, last_name, email, password, role, seller_verified FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            if (password_verify($password, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['first_name'] . ' ' . $user['last_name'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_role'] = $user['role'];
                $_SESSION['seller_verified'] = $user['seller_verified'];

                error_log("Login successful - User: {$user['email']}, Role: {$user['role']}");

                if ($user['role'] === 'admin') {
                    error_log("Redirecting to admin dashboard");
                    header('Location: ' . SITE_URL . '/admin/dashboard.php');
                } elseif ($user['role'] === 'seller') {
                    error_log("Redirecting to seller dashboard");
                    header('Location: ' . SITE_URL . '/seller/dashboard.php');
                } else {
                    error_log("Redirecting to index");
                    header('Location: ' . SITE_URL . '/index.php');
                }
                exit;
            } else {
                $error = 'كلمة المرور غير صحيحة';
            }
        } else {
            $error = 'البريد الإلكتروني غير موجود';
        }
        $conn->close();
        }
    }
}

$page_title = 'تسجيل الدخول';
include __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-5">
        <div class="card shadow">
            <div class="card-body p-5">
                <h2 class="text-center mb-4"><i class="fas fa-sign-in-alt"></i> تسجيل الدخول</h2>
                <style> 
	.password-strength {height: 6px; background: #f5f5f5; border-radius: 5px;}
	.password-strength-bar {height:6px;width:0%;border-radius:5px;background: #dc3545; transition:.3s;} 
	.show-pass {cursor:pointer;font-size:13px;margin-top:4px;color: #666;}
	</style> 
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>
                
                <?php if ($success === 'password_reset'): ?>
                    <div class="alert alert-success">تم إعادة تعيين كلمة المرور بنجاح! يمكنك الآن تسجيل الدخول بكلمة المرور الجديدة</div>
                <?php elseif ($success): ?>
                    <div class="alert alert-success">تم إنشاء الحساب بنجاح! يمكنك الآن تسجيل الدخول</div>
                <?php endif; ?>
                
                <form method="POST" action="">
                    <?php csrf_field(); ?>
                    <div class="mb-3">
                        <label class="form-label">البريد الإلكتروني</label>
                        <input type="email" class="form-control" name="email" required>
                    </div>
                    
                   <div class="mb-3">
    <label class="form-label">كلمة المرور</label>
    <div class="input-group">
        <input type="password" id="password" class="form-control" name="password" required>
        <button type="button" class="btn btn-outline-secondary" onclick="togglePassword()">
            👁️
        </button>
    </div>
</div>

<script>
function togglePassword() {
    const pass = document.getElementById("password");
    if (pass.type === "password") {
        pass.type = "text";
    } else {
        pass.type = "password";
    }
}
</script>

                    
                    
                    <button type="submit" class="btn btn-primary w-100 mb-3">
                        <i class="fas fa-sign-in-alt"></i> تسجيل الدخول
                    </button>
                </form>
                
                <div class="text-center mt-3">
                    <p>ليس لديك حساب؟ <a href="register.php">إنشاء حساب جديد</a></p>
                    <p><a href="forgot_password.php">نسيت كلمة المرور؟</a></p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>


