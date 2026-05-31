<?php
require_once __DIR__ . '/config/config.php';
requireLogin();

$user_id = $_SESSION['user_id'];
$conn = getDBConnection();

$user_id = intval($user_id);
$fav_products = [];
$sql = "SELECT f.id AS fav_id, p.id AS product_id, p.*, c.name_ar as category_name, u.first_name, u.last_name, p.expiry_date
    FROM favorites f
    LEFT JOIN products p ON f.product_id = p.id
    LEFT JOIN categories c ON p.category_id = c.id
    LEFT JOIN users u ON p.seller_id = u.id
    WHERE f.user_id = $user_id
    ORDER BY f.id DESC";

$result = $conn->query($sql);
if ($result) {
    $delStmt = $conn->prepare("DELETE FROM favorites WHERE id = ?");
    while ($row = $result->fetch_assoc()) {
        $isMissing = empty($row['product_id']);
        $isExpired = false;
        if (!empty($row['expiry_date'])) {
            $isExpired = ($row['expiry_date'] < date('Y-m-d'));
        }

        if ($isMissing || $isExpired) {
            if ($delStmt) {
                $favId = intval($row['fav_id']);
                $delStmt->bind_param('i', $favId);
                $delStmt->execute();
            }
            continue;
        }
        $fav_products[] = $row;
    }
    if ($delStmt) $delStmt->close();
    $result->free();
}

$conn->close();
$page_title = 'قائمة المفضلة';
include __DIR__ . '/includes/header.php';
?>
<div class="container mt-4">
    <h2 class="mb-4"><i class="fas fa-heart text-danger"></i> قائمة المفضلة</h2>
    <?php if (empty($fav_products)): ?>
        <div class="alert alert-info">لا توجد منتجات في قائمة المفضلة.</div>
    <?php else: ?>
        <div class="row">
        <?php foreach ($fav_products as $product): ?>
            <div class="col-md-4 mb-4">
                <div class="card h-100">
                    <?php if ($product['image']): ?>
                        <img src="<?php echo UPLOAD_URL . 'products/' . $product['image']; ?>" class="card-img-top" alt="<?php echo htmlspecialchars($product['name']); ?>">
                    <?php else: ?>
                        <div class="d-flex align-items-center justify-content-center" style="height:200px;background:#f8f9fa;"><i class="fas fa-image fa-3x text-muted"></i></div>
                    <?php endif; ?>
                    <div class="card-body">
                        <h5 class="card-title"><?php echo htmlspecialchars($product['name']); ?></h5>
                        <p class="card-text text-muted"><?php echo htmlspecialchars($product['category_name']); ?></p>
                        <p class="card-text"><strong>السعر:</strong> <?php echo number_format($product['price'],2); ?> دج</p>
                        <p class="card-text"><strong>البائع:</strong> <?php echo htmlspecialchars($product['first_name'] . ' ' . $product['last_name']); ?></p>
                        <a href="product_details.php?id=<?php echo $product['id']; ?>" class="btn btn-primary">عرض المنتج</a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
