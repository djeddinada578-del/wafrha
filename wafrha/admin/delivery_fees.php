<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/csrf.php';
requireAdmin();

$conn = getDBConnection();
$error = '';
$success = '';


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $error = 'رمز الأمان غير صالح.';
    } elseif (isset($_POST['action']) && $_POST['action'] === 'update_fee') {
        $wilaya_code = intval($_POST['wilaya_code'] ?? 0);
        $delivery_fee = floatval($_POST['delivery_fee'] ?? 0);
        
        if ($wilaya_code > 0 && $delivery_fee >= 0) {
            $stmt = $conn->prepare("UPDATE delivery_fees SET delivery_fee = ? WHERE wilaya_code = ?");
            $stmt->bind_param("di", $delivery_fee, $wilaya_code);
            if ($stmt->execute()) {
                $success = 'تم تحديث رسوم التوصيل بنجاح';
            } else {
                $error = 'حدث خطأ أثناء التحديث';
            }
            $stmt->close();
        } else {
            $error = 'البيانات غير صحيحة';
        }
    }
}


$query = "SELECT * FROM delivery_fees ORDER BY wilaya_code ASC";
$result = $conn->query($query);
$wilayas = $result->fetch_all(MYSQLI_ASSOC);

$page_title = 'إدارة رسوم التوصيل';
include __DIR__ . '/../includes/header.php';
?>

<div class="row mb-4">
    <div class="col-md-12">
        <h2><i class="fas fa-truck"></i> إدارة رسوم التوصيل حسب الولايات</h2>
    </div>
</div>

<?php if (!empty($error)): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert">
    <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<?php if (!empty($success)): ?>
<div class="alert alert-success alert-dismissible fade show" role="alert">
    <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<div class="card shadow-sm">
    <div class="card-header bg-primary text-white">
        <h5 class="mb-0"><i class="fas fa-list"></i> قائمة الولايات والرسوم</h5>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover table-striped">
                <thead class="table-light">
                    <tr>
                        <th>الرمز</th>
                        <th>الولاية</th>
                        <th>رسوم التوصيل (دج)</th>
                        <th>إجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($wilayas as $wilaya): ?>
                    <tr>
                        <td><strong><?php echo str_pad($wilaya['wilaya_code'], 2, '0', STR_PAD_LEFT); ?></strong></td>
                        <td><?php echo htmlspecialchars($wilaya['wilaya_name']); ?></td>
                        <td>
                            <form method="POST" style="display: flex; gap: 5px; align-items: center;">
                                <?php csrf_field(); ?>
                                <input type="hidden" name="action" value="update_fee">
                                <input type="hidden" name="wilaya_code" value="<?php echo $wilaya['wilaya_code']; ?>">
                                <input type="number" name="delivery_fee" value="<?php echo $wilaya['delivery_fee']; ?>" 
                                       min="0" step="0.5" class="form-control" style="width: 120px; padding: 5px;" required>
                                <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-save"></i></button>
                            </form>
                        </td>
                        <td>
                            <span class="badge bg-info"><?php echo htmlspecialchars($wilaya['wilaya_name']); ?></span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
.table td input {
    border: 2px solid var(--primary-color);
    border-radius: 5px;
    padding: 8px !important;
    font-weight: bold;
    color: var(--text-light);
    background-color: var(--accent-black);
}

.table td input:focus {
    outline: none;
    box-shadow: 0 0 0 3px rgba(220, 53, 69, 0.25);
}
</style>

<?php
$conn->close();
include __DIR__ . '/../includes/footer.php';
?>
