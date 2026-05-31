<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/csrf.php';
requireAdmin();

$error = '';
$success = '';
$edit_user = null;

$conn = getDBConnection();


function logActivity($conn, $admin_id, $action, $target_type, $target_id, $old_values = null, $new_values = null, $description = '') {
    $stmt = $conn->prepare("INSERT INTO admin_activity_logs (admin_id, action, target_type, target_id, old_values, new_values, description) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $old_json = $old_values ? json_encode($old_values) : null;
    $new_json = $new_values ? json_encode($new_values) : null;
    $stmt->bind_param("ississs", $admin_id, $action, $target_type, $target_id, $old_json, $new_json, $description);
    $stmt->execute();
    $stmt->close();
}


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $error = 'رمز الأمان غير صالح. يرجى المحاولة مرة أخرى.';
    } else {
        if (isset($_POST['action'])) {
            $action = $_POST['action'];
            $admin_id = $_SESSION['user_id'];
            
            if ($action === 'add_user') {
                $first_name = trim($_POST['first_name'] ?? '');
                $last_name = trim($_POST['last_name'] ?? '');
                $email = trim(strtolower($_POST['email'] ?? ''));
                $phone = trim($_POST['phone'] ?? '');
                $password = $_POST['password'] ?? '';
                $confirm_password = $_POST['confirm_password'] ?? '';
                $role = $_POST['role'] ?? 'buyer';
                $store_name = trim($_POST['store_name'] ?? '');
                $store_description = trim($_POST['store_description'] ?? '');
                $business_address = trim($_POST['business_address'] ?? '');
                $seller_status = $_POST['seller_status'] ?? 'active';
                
                if (empty($first_name) || empty($last_name) || empty($email) || empty($password)) {
                    $error = 'جميع الحقول المطلوبة يجب أن تُملأ.';
                } elseif ($role === 'seller' && (empty($store_name) || empty($phone) || empty($business_address))) {
                    $error = 'جميع حقول بيانات البائع مطلوبة.';
                } elseif (strlen($password) < 8) {
                    $error = 'يجب أن تحتوي كلمة المرور على 8 أحرف على الأقل.';
                } elseif ($password !== $confirm_password) {
                    $error = 'كلمات المرور غير متطابقة.';
                } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $error = 'البريد الإلكتروني غير صحيح.';
                } else {
                    $check_stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
                    $check_stmt->bind_param("s", $email);
                    $check_stmt->execute();
                    $check_result = $check_stmt->get_result();
                    
                    if ($check_result->num_rows > 0) {
                        $error = 'البريد الإلكتروني موجود بالفعل.';
                    } else {
                        $hashed_password = password_hash($password, PASSWORD_BCRYPT);
                        
                        if ($role === 'seller') {
                            $insert_stmt = $conn->prepare("INSERT INTO users (first_name, last_name, email, phone, password, role, store_name, store_description, business_address, seller_status, seller_verified) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
                            $insert_stmt->bind_param("ssssssssss", $first_name, $last_name, $email, $phone, $hashed_password, $role, $store_name, $store_description, $business_address, $seller_status);
                        } else {
                            $insert_stmt = $conn->prepare("INSERT INTO users (first_name, last_name, email, phone, password, role) VALUES (?, ?, ?, ?, ?, ?)");
                            $insert_stmt->bind_param("ssssss", $first_name, $last_name, $email, $phone, $hashed_password, $role);
                        }
                        
                        if ($insert_stmt->execute()) {
                            $user_id = $insert_stmt->insert_id;
                            $new_values = [
                                'first_name' => $first_name,
                                'last_name' => $last_name,
                                'email' => $email,
                                'phone' => $phone,
                                'role' => $role
                            ];
                            if ($role === 'seller') {
                                $new_values['store_name'] = $store_name;
                                $new_values['business_address'] = $business_address;
                                $new_values['seller_status'] = $seller_status;
                            }
                            logActivity($conn, $admin_id, 'create', 'user', $user_id, null, $new_values, "إنشاء مستخدم جديد: $email");
                            $success = 'تم إضافة المستخدم بنجاح.';
                        } else {
                            $error = 'حدث خطأ أثناء إضافة المستخدم.';
                        }
                        $insert_stmt->close();
                    }
                    $check_stmt->close();
                }
                
            } elseif ($action === 'edit_user') {
                $user_id = intval($_POST['user_id'] ?? 0);
                $first_name = trim($_POST['first_name'] ?? '');
                $last_name = trim($_POST['last_name'] ?? '');
                $phone = trim($_POST['phone'] ?? '');
                $role = $_POST['role'] ?? 'buyer';
                $store_name = trim($_POST['store_name'] ?? '');
                $store_description = trim($_POST['store_description'] ?? '');
                $business_address = trim($_POST['business_address'] ?? '');
                $seller_status = $_POST['seller_status'] ?? 'active';
                $reset_password = isset($_POST['reset_password']) && $_POST['reset_password'] === 'yes';
                $new_password = $_POST['new_password'] ?? '';
                
                if (empty($first_name) || empty($last_name)) {
                    $error = 'جميع الحقول المطلوبة يجب أن تُملأ.';
                } elseif ($role === 'seller' && (empty($store_name) || empty($phone) || empty($business_address))) {
                    $error = 'جميع حقول بيانات البائع مطلوبة.';
                } elseif ($reset_password && strlen($new_password) < 8) {
                    $error = 'يجب أن تحتوي كلمة المرور على 8 أحرف على الأقل.';
                } else {
                    $old_user = $conn->query("SELECT * FROM users WHERE id = $user_id")->fetch_assoc();
                    
                    if (!$old_user) {
                        $error = 'المستخدم غير موجود.';
                    } else {
                        if ($reset_password) {
                            $hashed_password = password_hash($new_password, PASSWORD_BCRYPT);
                            $update_stmt = $conn->prepare("UPDATE users SET first_name = ?, last_name = ?, phone = ?, role = ?, store_name = ?, store_description = ?, business_address = ?, seller_status = ?, password = ? WHERE id = ?");
                            $update_stmt->bind_param("sssssssssi", $first_name, $last_name, $phone, $role, $store_name, $store_description, $business_address, $seller_status, $hashed_password, $user_id);
                        } else {
                            $update_stmt = $conn->prepare("UPDATE users SET first_name = ?, last_name = ?, phone = ?, role = ?, store_name = ?, store_description = ?, business_address = ?, seller_status = ? WHERE id = ?");
                            $update_stmt->bind_param("ssssssssi", $first_name, $last_name, $phone, $role, $store_name, $store_description, $business_address, $seller_status, $user_id);
                        }
                        
                        if ($update_stmt->execute()) {
                            $new_values = [
                                'first_name' => $first_name,
                                'last_name' => $last_name,
                                'phone' => $phone,
                                'role' => $role
                            ];
                            if ($role === 'seller') {
                                $new_values['store_name'] = $store_name;
                                $new_values['business_address'] = $business_address;
                                $new_values['seller_status'] = $seller_status;
                            }
                            $old_values = [
                                'first_name' => $old_user['first_name'],
                                'last_name' => $old_user['last_name'],
                                'phone' => $old_user['phone'],
                                'role' => $old_user['role']
                            ];
                            if ($old_user['role'] === 'seller' || $role === 'seller') {
                                $old_values['seller_status'] = $old_user['seller_status'] ?? null;
                                $new_values['seller_status'] = $seller_status;
                            }
                            
                            $description = "تعديل مستخدم: {$old_user['email']}";
                            if ($reset_password) {
                                $description .= " | إعادة تعيين كلمة المرور";
                            }
                            
                            logActivity($conn, $admin_id, 'update', 'user', $user_id, $old_values, $new_values, $description);
                            $success = 'تم تعديل بيانات المستخدم بنجاح.';
                        } else {
                            $error = 'حدث خطأ أثناء تعديل المستخدم.';
                        }
                        $update_stmt->close();
                    }
                }
                
            } elseif ($action === 'delete_user') {
                $user_id = intval($_POST['user_id'] ?? 0);
                
                if ($user_id == $_SESSION['user_id']) {
                    $error = 'لا يمكن حذف حسابك الخاص.';
                } else {
                    $user = $conn->query("SELECT * FROM users WHERE id = $user_id")->fetch_assoc();
                    
                    if (!$user) {
                        $error = 'المستخدم غير موجود.';
                    } else {
                        $delete_stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
                        $delete_stmt->bind_param("i", $user_id);
                        
                        if ($delete_stmt->execute()) {
                            $old_values = [
                                'id' => $user['id'],
                                'name' => $user['first_name'] . ' ' . $user['last_name'],
                                'email' => $user['email'],
                                'role' => $user['role']
                            ];
                            
                            logActivity($conn, $admin_id, 'delete', 'user', $user_id, $old_values, null, "حذف مستخدم: {$user['email']}");
                            $success = 'تم حذف المستخدم بنجاح.';
                        } else {
                            $error = 'حدث خطأ أثناء حذف المستخدم.';
                        }
                        $delete_stmt->close();
                    }
                }
            }
        }
    }
}

if (isset($_GET['edit'])) {
    $edit_id = intval($_GET['edit']);
    $edit_user = $conn->query("SELECT * FROM users WHERE id = $edit_id")->fetch_assoc();
}

$search = trim($_GET['search'] ?? '');
$filter_role = $_GET['role'] ?? '';
$filter_status = $_GET['status'] ?? '';

$query = "SELECT * FROM users WHERE 1=1";
if (!empty($search)) {
    $search_escaped = $conn->real_escape_string($search);
    $query .= " AND (first_name LIKE '%$search_escaped%' OR last_name LIKE '%$search_escaped%' OR email LIKE '%$search_escaped%' OR store_name LIKE '%$search_escaped%')";
}
if (!empty($filter_role)) {
    $role_escaped = $conn->real_escape_string($filter_role);
    $query .= " AND role = '$role_escaped'";
}
if (!empty($filter_status) && $filter_role === 'seller') {
    $status_escaped = $conn->real_escape_string($filter_status);
    $query .= " AND seller_status = '$status_escaped'";
}
$query .= " ORDER BY created_at DESC";

$users = $conn->query($query)->fetch_all(MYSQLI_ASSOC);

$page_title = 'إدارة المستخدمين';
include __DIR__ . '/../includes/header.php';
?>

<style>
.users-container {
    color: var(--text-light);
}

.users-container .card {
    background-color: var(--card-bg);
    border-color: var(--border-color, #ddd);
    color: var(--text-light);
}

.users-container .card-header {
    background-color: var(--primary-color) !important;
    color: white !important;
    border-color: var(--primary-color);
}

.users-container .card-body {
    background-color: var(--card-bg);
}

.users-container .form-control,
.users-container .form-select,
.users-container textarea {
    background-color: var(--accent-black);
    color: var(--text-light);
    border-color: #444;
}

.users-container .form-control:focus,
.users-container .form-select:focus,
.users-container textarea:focus {
    background-color: var(--accent-black);
    color: var(--text-light);
    border-color: var(--primary-color);
    box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.25);
}

.users-container .form-label {
    color: var(--text-light);
}

.users-container .table {
    background-color: var(--card-bg);
    color: var(--text-light);
    border-color: #444;
}

.users-container .table thead {
    background-color: var(--accent-black);
    color: var(--text-light);
}

.users-container .table tbody tr {
    border-bottom-color: #444;
}

.users-container .table tbody tr:hover {
    background-color: var(--accent-black);
}

.users-container .badge {
    font-weight: 600;
}

.users-container .alert {
    background-color: var(--card-bg);
    border-color: #444;
    color: var(--text-light);
}

.users-container .alert-danger {
    background-color: rgba(220, 53, 69, 0.1);
    border-color: #dc3545;
    color: #dc3545;
}

.users-container .alert-success {
    background-color: rgba(40, 167, 69, 0.1);
    border-color: #28a745;
    color: #28a745;
}

.users-container .alert-info {
    background-color: rgba(23, 162, 184, 0.1);
    border-color: #17a2b8;
    color: #17a2b8;
}

.users-container .modal-content {
    background-color: var(--card-bg);
    border-color: var(--primary-color);
}

.users-container .modal-header {
    background-color: var(--primary-color);
    color: white;
    border-color: var(--primary-color);
}

.users-container .modal-body {
    background-color: var(--card-bg);
    color: var(--text-light);
}

.users-container .modal-footer {
    background-color: var(--card-bg);
    border-color: #444;
}

.users-container .btn-close {
    filter: invert(1);
}

body.light-theme .users-container .btn-close {
    filter: none;
}

.users-container .text-muted {
    color: var(--text-muted) !important;
}

.users-container .btn-info {
    background-color: #17a2b8;
    border-color: #17a2b8;
}

.users-container .btn-info:hover {
    background-color: #138496;
    border-color: #117a8b;
}

.users-container .filter-status-group {
    display: block !important;
}
</style>

<div class="row mb-4 users-container">
<div class="row mb-4">
    <div class="col-md-12">
        <div class="d-flex justify-content-between align-items-center mb-4" style="color: var(--text-light);">
            <h2><i class="fas fa-users"></i> إدارة المستخدمين</h2>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#userModal">
                <i class="fas fa-plus"></i> إضافة مستخدم
            </button>
        </div>
    </div>
</div>

<?php if (!empty($error)): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert" style="background-color: rgba(220, 53, 69, 0.1); border-color: #dc3545;">
    <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" style="filter: invert(1);"></button>
</div>
<?php endif; ?>

<?php if (!empty($success)): ?>
<div class="alert alert-success alert-dismissible fade show" role="alert" style="background-color: rgba(40, 167, 69, 0.1); border-color: #28a745;">
    <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" style="filter: invert(1);"></button>
</div>
<?php endif; ?>

<div class="card shadow-sm mb-4" style="background-color: var(--card-bg); border-color: var(--border-color, #ddd);">
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-4">
                <label class="form-label" style="color: var(--text-light);">البحث</label>
                <input type="text" name="search" class="form-control" placeholder="الاسم أو البريد..." value="<?php echo htmlspecialchars($search); ?>" style="background-color: var(--accent-black); color: var(--text-light); border-color: #444;">
            </div>
            
            <div class="col-md-3">
                <label class="form-label" style="color: var(--text-light);">النوع</label>
                <select name="role" class="form-select" id="filterRole" onchange="document.querySelector('.filter-status-group').style.display = this.value === 'seller' ? 'block' : 'none';" style="background-color: var(--accent-black); color: var(--text-light); border-color: #444;">
                    <option value="">الكل</option>
                    <option value="admin" <?php echo $filter_role === 'admin' ? 'selected' : ''; ?>>مسؤول</option>
                    <option value="seller" <?php echo $filter_role === 'seller' ? 'selected' : ''; ?>>بائع</option>
                    <option value="buyer" <?php echo $filter_role === 'buyer' ? 'selected' : ''; ?>>مشتري</option>
                </select>
            </div>
            
            <div class="col-md-3 filter-status-group" style="display: <?php echo $filter_role === 'seller' ? 'block' : 'none'; ?>;">
                <label class="form-label" style="color: var(--text-light);">حالة البائع</label>
                <select name="status" class="form-select" style="background-color: var(--accent-black); color: var(--text-light); border-color: #444;">
                    <option value="">الكل</option>
                    <option value="active" <?php echo $filter_status === 'active' ? 'selected' : ''; ?>>نشط</option>
                    <option value="inactive" <?php echo $filter_status === 'inactive' ? 'selected' : ''; ?>>غير نشط</option>
                    <option value="suspended" <?php echo $filter_status === 'suspended' ? 'selected' : ''; ?>>معلق</option>
                </select>
            </div>
            
            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-outline-primary w-100">
                    <i class="fas fa-search"></i> بحث
                </button>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm" style="background-color: var(--card-bg); border-color: var(--border-color, #ddd);">
    <div class="card-header bg-primary text-white" style="background-color: var(--primary-color) !important; color: white !important;">
        <h5 class="mb-0"><i class="fas fa-list"></i> قائمة المستخدمين</h5>
    </div>
    <div class="card-body" style="background-color: var(--card-bg);">
        <?php if (empty($users)): ?>
        <div class="alert alert-info text-center" style="background-color: rgba(23, 162, 184, 0.1); border-color: #17a2b8;">
            <i class="fas fa-inbox"></i> لا توجد مستخدمين
        </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover table-striped" style="background-color: var(--card-bg); color: var(--text-light);">
                <thead class="table-dark" style="background-color: var(--secondary-color) !important; color: white !important;">
                    <tr>
                        <th style="color: white;">الاسم</th>
                        <th style="color: white;">البريد الإلكتروني</th>
                        <th style="color: white;">النوع</th>
                        <th style="color: white;">الهاتف</th>
                        <th style="color: white;">الحالة</th>
                        <th style="color: white;">التاريخ</th>
                        <th style="color: white;">الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                    <tr style="border-bottom-color: #444;">
                        <td style="color: var(--text-light); font-weight: bold;"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></td>
                        <td style="color: var(--text-light);"><?php echo htmlspecialchars($user['email']); ?></td>
                        <td>
                            <span class="badge bg-<?php 
                                if ($user['role'] === 'admin') echo 'danger';
                                elseif ($user['role'] === 'seller') echo 'warning';
                                elseif ($user['role'] === 'buyer') echo 'info';
                                else echo 'secondary';
                            ?>" style="color: white !important;">
                                <?php
                                $role_text = [
                                    'admin' => 'مسؤول',
                                    'seller' => 'بائع',
                                    'buyer' => 'مشتري',
                                    'guest' => 'ضيف'
                                ];
                                echo $role_text[$user['role']] ?? $user['role'];
                                ?>
                            </span>
                        </td>
                        <td style="color: var(--text-light);"><?php echo htmlspecialchars($user['phone'] ?? '-'); ?></td>
                        <td>
                            <?php if ($user['role'] === 'seller'): ?>
                                <span class="badge bg-<?php 
                                    if ($user['seller_status'] === 'active') echo 'success';
                                    elseif ($user['seller_status'] === 'suspended') echo 'danger';
                                    else echo 'warning';
                                ?>" style="color: white !important;">
                                    <?php
                                    $status_text = [
                                        'active' => 'نشط',
                                        'inactive' => 'غير نشط',
                                        'suspended' => 'معلق'
                                    ];
                                    echo $status_text[$user['seller_status']] ?? 'نشط';
                                    ?>
                                </span>
                            <?php else: ?>
                                <span style="color: var(--text-light);">-</span>
                            <?php endif; ?>
                        </td>
                        <td style="color: var(--text-light);"><?php echo date('Y-m-d', strtotime($user['created_at'])); ?></td>
                        <td>
                            <button class="btn btn-sm btn-info" onclick="openViewUserModal(<?php echo htmlspecialchars(json_encode($user)); ?>)" data-bs-toggle="modal" data-bs-target="#viewUserModal" title="عرض">
                                <i class="fas fa-eye"></i>
                            </button>
                            <button class="btn btn-sm btn-primary" onclick="openEditUserModal(<?php echo htmlspecialchars(json_encode($user)); ?>)" data-bs-toggle="modal" data-bs-target="#userModal" title="تعديل">
                                <i class="fas fa-edit"></i>
                            </button>
                            <?php if ($user['id'] != $_SESSION['user_id']): ?>
                            <button class="btn btn-sm btn-danger" onclick="confirmDelete(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars(addslashes($user['first_name'] . ' ' . $user['last_name'])); ?>')" data-bs-toggle="modal" data-bs-target="#deleteConfirmModal" title="حذف">
                                <i class="fas fa-trash"></i>
                            </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Add/Edit User Modal -->
<div class="modal fade" id="userModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background-color: var(--card-bg); border-color: var(--primary-color);">
            <div class="modal-header" style="background-color: var(--primary-color); color: white; border-color: var(--primary-color);">
                <h5 class="modal-title" id="modalTitle"><i class="fas fa-user-plus"></i> إضافة مستخدم جديد</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            
            <form method="POST" id="userForm">
                <div class="modal-body" style="background-color: var(--card-bg);">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="action" id="formAction" value="add_user">
                    <input type="hidden" name="user_id" id="userId">
                    
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label for="firstName" class="form-label" style="color: var(--text-light);">الاسم الأول *</label>
                            <input type="text" class="form-control" id="firstName" name="first_name" required style="background-color: var(--accent-black); color: var(--text-light); border-color: #444;">
                        </div>
                        <div class="col-md-6">
                            <label for="lastName" class="form-label" style="color: var(--text-light);">الاسم الأخير *</label>
                            <input type="text" class="form-control" id="lastName" name="last_name" required style="background-color: var(--accent-black); color: var(--text-light); border-color: #444;">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="email" class="form-label" style="color: var(--text-light);">البريد الإلكتروني *</label>
                        <input type="email" class="form-control" id="email" name="email" required style="background-color: var(--accent-black); color: var(--text-light); border-color: #444;">
                    </div>
                    
                    <div class="mb-3">
                        <label for="phone" class="form-label" style="color: var(--text-light);">رقم الهاتف</label>
                        <input type="tel" class="form-control" id="phone" name="phone" style="background-color: var(--accent-black); color: var(--text-light); border-color: #444;">
                    </div>
                    
                    <div class="mb-3">
                        <label for="userRole" class="form-label" style="color: var(--text-light);">نوع المستخدم *</label>
                        <select class="form-select" id="userRole" name="role" required onchange="toggleSellerFields()" style="background-color: var(--accent-black); color: var(--text-light); border-color: #444;"> 
                            <option value="buyer">مشتري</option>
                            <option value="seller">بائع</option>
                            <option value="admin">مسؤول</option>
                        </select>
                    </div>
                    
                    <!-- Seller-specific fields -->
                    <div id="sellerFields" style="display: none;">
                        <div class="card" style="background-color: var(--accent-black); border-color: #444;">
                            <div class="card-header" style="background-color: var(--accent-black); border-color: #444;">
                                <h6 class="mb-0" style="color: var(--text-light);">بيانات البائع</h6>
                            </div>
                            <div class="card-body" style="background-color: var(--accent-black);">
                                <div class="mb-3">
                                    <label for="storeName" class="form-label" style="color: var(--text-light);">اسم المتجر *</label>
                                    <input type="text" class="form-control" id="storeName" name="store_name" style="background-color: var(--card-bg); color: var(--text-light); border-color: #444;">
                                </div>
                                
                                <div class="mb-3">
                                    <label for="storeDescription" class="form-label" style="color: var(--text-light);">وصف المتجر</label>
                                    <textarea class="form-control" id="storeDescription" name="store_description" rows="3" style="background-color: var(--card-bg); color: var(--text-light); border-color: #444;"></textarea>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="businessAddress" class="form-label" style="color: var(--text-light);">عنوان العمل *</label>
                                    <input type="text" class="form-control" id="businessAddress" name="business_address" style="background-color: var(--card-bg); color: var(--text-light); border-color: #444;">
                                </div>
                                
                                <div class="mb-3">
                                    <label for="sellerStatus" class="form-label" style="color: var(--text-light);">حالة الحساب *</label>
                                    <select class="form-select" id="sellerStatus" name="seller_status" style="background-color: var(--card-bg); color: var(--text-light); border-color: #444;"> 
                                        <option value="active">نشط</option>
                                        <option value="inactive">غير نشط</option>
                                        <option value="suspended">معلق</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div id="passwordSection">
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="password" class="form-label" style="color: var(--text-light);">كلمة المرور *</label>
                                <input type="password" class="form-control" id="password" name="password" required style="background-color: var(--accent-black); color: var(--text-light); border-color: #444;">
                            </div>
                            <div class="col-md-6">
                                <label for="confirmPassword" class="form-label" style="color: var(--text-light);">تأكيد كلمة المرور *</label>
                                <input type="password" class="form-control" id="confirmPassword" name="confirm_password" required style="background-color: var(--accent-black); color: var(--text-light); border-color: #444;">
                            </div>
                        </div>
                    </div>
                    
                    <div id="passwordResetSection" style="display: none;">
                        <div class="card" style="background-color: var(--accent-black); border-color: #444;">
                            <div class="card-header" style="background-color: var(--accent-black); border-color: #444;"> 
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="resetPassword" name="reset_password" value="yes" onchange="togglePasswordFields()">
                                    <label class="form-check-label" for="resetPassword" style="color: var(--text-light);">
                                        إعادة تعيين كلمة المرور
                                    </label>
                                </div>
                            </div>
                            <div class="card-body" id="passwordFields" style="display: none; background-color: var(--accent-black);">
                                <div class="mb-3">
                                    <label for="newPassword" class="form-label" style="color: var(--text-light);">كلمة المرور الجديدة *</label>
                                    <input type="password" class="form-control" id="newPassword" name="new_password" style="background-color: var(--card-bg); color: var(--text-light); border-color: #444;">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer" style="background-color: var(--card-bg); border-color: #444;">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> حفظ
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- View User Modal -->
<div class="modal fade" id="viewUserModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="background-color: var(--card-bg); border-color: var(--primary-color);">
            <div class="modal-header" style="background-color: var(--primary-color); color: white; border-color: var(--primary-color);">
                <h5 class="modal-title"><i class="fas fa-user-circle"></i> تفاصيل المستخدم</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="viewUserContent" style="background-color: var(--card-bg); color: var(--text-light);"></div>
            <div class="modal-footer" style="background-color: var(--card-bg); border-color: #444;">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إغلاق</button>
            </div>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteConfirmModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="background-color: var(--card-bg); border-color: var(--primary-color);">
            <div class="modal-header" style="background-color: var(--primary-color); color: white; border-color: var(--primary-color);">
                <h5 class="modal-title"><i class="fas fa-exclamation-triangle"></i> تأكيد الحذف</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="background-color: var(--card-bg); color: var(--text-light);">
                <p>هل أنت متأكد من رغبتك في حذف <strong id="deleteName"></strong>؟</p>
            </div>
            <form method="POST" class="modal-footer" style="background-color: var(--card-bg); border-color: #444;"> 
                <?php csrf_field(); ?>
                <input type="hidden" name="action" value="delete_user">
                <input type="hidden" name="user_id" id="deleteId">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                <button type="submit" class="btn btn-danger">
                    <i class="fas fa-trash"></i> حذف
                </button>
            </form>
        </div>
    </div>
</div>

<script>
function openEditUserModal(user) {
    document.getElementById('formAction').value = 'edit_user';
    document.getElementById('modalTitle').innerHTML = '<i class="fas fa-edit"></i> تعديل بيانات المستخدم';
    document.getElementById('userId').value = user.id;
    document.getElementById('firstName').value = user.first_name;
    document.getElementById('lastName').value = user.last_name;
    document.getElementById('email').value = user.email;
    document.getElementById('phone').value = user.phone || '';
    document.getElementById('userRole').value = user.role;
    document.getElementById('storeName').value = user.store_name || '';
    document.getElementById('storeDescription').value = user.store_description || '';
    document.getElementById('businessAddress').value = user.business_address || '';
    document.getElementById('sellerStatus').value = user.seller_status || 'active';
    
    document.getElementById('passwordSection').style.display = 'none';
    document.getElementById('passwordResetSection').style.display = 'block';
    document.getElementById('resetPassword').checked = false;
    document.getElementById('email').setAttribute('readonly', 'readonly');
    togglePasswordFields();
    toggleSellerFields();
}

function toggleSellerFields() {
    const role = document.getElementById('userRole').value;
    document.getElementById('sellerFields').style.display = role === 'seller' ? 'block' : 'none';
    
    const sellerInputs = document.querySelectorAll('#storeName, #businessAddress');
    sellerInputs.forEach(input => {
        input.required = role === 'seller';
    });
}

function togglePasswordFields() {
    const resetPassword = document.getElementById('resetPassword').checked;
    document.getElementById('passwordFields').style.display = resetPassword ? 'block' : 'none';
    document.getElementById('newPassword').required = resetPassword;
}

function openViewUserModal(user) {
    let sellerInfo = '';
    if (user.role === 'seller') {
        sellerInfo = `
            <div class="mb-3">
                <label class="form-label fw-bold" style="color: var(--text-light);">اسم المتجر</label>
                <p style="color: var(--text-muted);">${user.store_name || '-'}</p>
            </div>
            <div class="mb-3">
                <label class="form-label fw-bold" style="color: var(--text-light);">عنوان العمل</label>
                <p style="color: var(--text-muted);">${user.business_address || '-'}</p>
            </div>
            <div class="mb-3">
                <label class="form-label fw-bold" style="color: var(--text-light);">وصف المتجر</label>
                <p style="color: var(--text-muted);">${user.store_description || '-'}</p>
            </div>
            <div class="mb-3">
                <label class="form-label fw-bold" style="color: var(--text-light);">حالة الحساب</label>
                <p><span class="badge bg-${user.seller_status === 'active' ? 'success' : user.seller_status === 'suspended' ? 'danger' : 'warning'}">${getStatus(user.seller_status || 'active')}</span></p>
            </div>
        `;
    }
    
    const content = `
        <div class="mb-3">
            <label class="form-label fw-bold" style="color: var(--text-light);">الاسم</label>
            <p style="color: var(--text-muted);">${user.first_name} ${user.last_name}</p>
        </div>
        <div class="mb-3">
            <label class="form-label fw-bold" style="color: var(--text-light);">البريد الإلكتروني</label>
            <p style="color: var(--text-muted);">${user.email}</p>
        </div>
        <div class="mb-3">
            <label class="form-label fw-bold" style="color: var(--text-light);">الهاتف</label>
            <p style="color: var(--text-muted);">${user.phone || '-'}</p>
        </div>
        <div class="mb-3">
            <label class="form-label fw-bold" style="color: var(--text-light);">النوع</label>
            <p><span class="badge bg-${getRoleBg(user.role)}">${getRole(user.role)}</span></p>
        </div>
        ${sellerInfo}
        <div class="mb-3">
            <label class="form-label fw-bold" style="color: var(--text-light);">التاريخ</label>
            <p style="color: var(--text-muted);">${new Date(user.created_at).toLocaleDateString('ar-SA')}</p>
        </div>
    `;
    document.getElementById('viewUserContent').innerHTML = content;
}

function getRole(role) {
    const roles = {'admin': 'مسؤول', 'seller': 'بائع', 'buyer': 'مشتري', 'guest': 'ضيف'};
    return roles[role] || role;
}

function getStatus(status) {
    const statuses = {'active': 'نشط', 'inactive': 'غير نشط', 'suspended': 'معلق'};
    return statuses[status] || status;
}

function getRoleBg(role) {
    const roleBg = {'admin': 'danger', 'seller': 'warning', 'buyer': 'info', 'guest': 'secondary'};
    return roleBg[role] || 'secondary';
}

function confirmDelete(userId, userName) {
    document.getElementById('deleteId').value = userId;
    document.getElementById('deleteName').textContent = userName;
}
</script>

<?php
$conn->close();
include __DIR__ . '/../includes/footer.php';
?>
