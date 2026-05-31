<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/csrf.php';

function isStrongPassword($password) {
    return strlen($password) >= 8 &&
           preg_match('/[A-Z]/', $password) &&
           preg_match('/[a-z]/', $password) &&
           preg_match('/[0-9]/', $password) &&
           preg_match('/[^A-Za-z0-9]/', $password);
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $error = 'رمز الأمان غير صالح. يرجى المحاولة مرة أخرى.';
    } else {
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name  = trim($_POST['last_name'] ?? '');
        $email      = trim($_POST['email'] ?? '');
        $password   = $_POST['password'] ?? '';
        $confirm    = $_POST['confirm_password'] ?? '';
        $role = ($_POST['role'] === 'seller') ? 'seller' : 'buyer';

        if (!preg_match('/^[A-Za-zأ-ي\s]+$/', $first_name)) {
        $error = 'الاسم يجب أن يحتوي على حروف فقط';
    } elseif (!preg_match('/^[A-Za-zأ-ي\s]+$/', $last_name)) {
        $error = 'اللقب يجب أن يحتوي على حروف فقط';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'البريد الإلكتروني غير صحيح';
    } elseif ($password !== $confirm) {
        $error = 'كلمتا المرور غير متطابقتين';
    } elseif (!isStrongPassword($password)) {
        $error = 'كلمة المرور ضعيفة';
    } else {
        $conn = getDBConnection();
        $stmt = $conn->prepare('SELECT id FROM users WHERE email=?');
        $stmt->bind_param('s', $email);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $error = 'البريد الإلكتروني مستعمل';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare('INSERT INTO users(first_name,last_name,email,password,role) VALUES (?,?,?,?,?)');
            $stmt->bind_param('sssss', $first_name, $last_name, $email, $hash, $role);
            if ($stmt->execute()) {
                header('Location: login.php?success=1');
                exit;
            } else {
                $error = 'خطأ في التسجيل';
            }
        }
        $conn->close();
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="container mt-5">
  <div class="row justify-content-center">
    <div class="col-md-6">
      <div class="card shadow">
        <div class="card-body">
          <h3 class="text-center mb-4">إنشاء حساب</h3>

          <?php if ($error): ?>
          <div class="alert alert-danger"><?= $error ?></div>
          <?php endif; ?>

          <form method="POST" id="registerForm">
            <?php csrf_field(); ?>
            <label>الاسم *</label>
            <input type="text" id="first_name" name="first_name" class="form-control" required>
            <small id="fn_error" class="text-danger d-none">الاسم يجب أن يحتوي على حروف فقط</small>

            <label class="mt-3">اللقب *</label>
            <input type="text" id="last_name" name="last_name" class="form-control" required>
            <small id="ln_error" class="text-danger d-none">اللقب يجب أن يحتوي على حروف فقط</small>

            <label class="mt-3">البريد الإلكتروني *</label>
            <input type="email" id="email" name="email" class="form-control" required>
            <small id="email_error" class="text-danger d-none">البريد الإلكتروني غير صحيح</small>

            <label class="mt-3">كلمة المرور *</label>
            <div class="input-group">
              <input type="password" id="password" name="password" class="form-control" required>
              <button type="button" class="btn btn-outline-secondary" onclick="togglePassword()">👁</button>
            </div>
            <div class="progress mt-2">
              <div id="strength" class="progress-bar" style="width:0%"></div>
            </div>
            <small class="text-muted">كلمة المرور يجب أن تحتوي على 8 أحرف على الأقل، حرف كبير، حرف صغير، رقم ورمز.</small>

            <label class="mt-3">تأكيد كلمة المرور *</label>
            <input type="password" id="confirm" name="confirm_password" class="form-control" required>
            <small id="match" class="text-danger d-none">كلمتا المرور غير متطابقتين</small>

            <label class="mt-3">الدور</label>
            <select name="role" class="form-select">
              <option value="buyer">مشتري</option>
              <option value="seller">بائع</option>
            </select>

            <button class="btn btn-primary w-100 mt-4" id="submitBtn" disabled>إنشاء حساب</button>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
const btn = document.getElementById('submitBtn');

const first_name = document.getElementById('first_name');
const last_name  = document.getElementById('last_name');
const email      = document.getElementById('email');
const password   = document.getElementById('password');
const confirm    = document.getElementById('confirm');

const fn_error = document.getElementById('fn_error');
const ln_error = document.getElementById('ln_error');
const email_error = document.getElementById('email_error');
const match = document.getElementById('match');
const strength = document.getElementById('strength');

function onlyLetters(v){
    return /^[A-Za-zأ-ي\s]+$/.test(v);
}

function validate(){
    let ok = true;

    
    if(!onlyLetters(first_name.value)){
        fn_error.classList.remove('d-none'); 
        ok = false;
    } else fn_error.classList.add('d-none');

    
    if(!onlyLetters(last_name.value)){
        ln_error.classList.remove('d-none'); 
        ok = false;
    } else ln_error.classList.add('d-none');

    
    if(!/^\S+@\S+\.\S+$/.test(email.value)){
        email_error.classList.remove('d-none'); 
        ok = false;
    } else email_error.classList.add('d-none');

    
    let p = password.value;
    let s = 0;
    if(p.length >= 8) s += 20;
    if(/[A-Z]/.test(p)) s += 20;
    if(/[a-z]/.test(p)) s += 20;
    if(/[0-9]/.test(p)) s += 20;
    if(/[^A-Za-z0-9]/.test(p)) s += 20;

    strength.className = 'progress-bar ' + (s < 40 ? 'bg-danger' : s < 80 ? 'bg-warning' : 'bg-success');
    strength.style.width = s + '%';
    if(s < 100) ok = false;

    
    if(password.value !== confirm.value){
        match.classList.remove('d-none'); 
        ok = false;
    } else match.classList.add('d-none');

    
    btn.disabled = !ok;
}

[first_name, last_name, email, password, confirm].forEach(e => e.addEventListener('keyup', validate));

function togglePassword(){
    password.type = password.type === 'password' ? 'text' : 'password';
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

