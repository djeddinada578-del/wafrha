<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/csrf.php';

$seller_id = $_GET['seller_id'] ?? 0;
if (!$seller_id) {
    header('Location: products.php');
    exit;
}

$conn = getDBConnection();

// Get seller info
$seller_stmt = $conn->prepare("SELECT first_name, last_name, email FROM users WHERE id = ? AND role = 'seller'");
$seller_stmt->bind_param("i", $seller_id);
$seller_stmt->execute();
$seller = $seller_stmt->get_result()->fetch_assoc();
$seller_stmt->close();

if (!$seller) {
    header('Location: products.php');
    exit;
}

$page_title = 'منتجات ' . htmlspecialchars($seller['first_name'] . ' ' . $seller['last_name']);
include __DIR__ . '/includes/header.php';

// Get seller's products
$query = "SELECT p.*, p.original_price, p.discount_amount, p.expiry_date, u.first_name, u.last_name, c.name_ar as category_name,
          (SELECT AVG(rating) FROM ratings WHERE product_id = p.id) as avg_rating,
          (SELECT COUNT(*) FROM ratings WHERE product_id = p.id) as rating_count
          FROM products p
          JOIN users u ON p.seller_id = u.id
          JOIN categories c ON p.category_id = c.id
          WHERE p.seller_id = ? AND p.status = 'active' AND (p.expiry_date IS NULL OR p.expiry_date >= CURDATE())
          ORDER BY p.created_at DESC";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $seller_id);
$stmt->execute();
$products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$conn->close();
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-12">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="index.php">الرئيسية</a></li>
                    <li class="breadcrumb-item"><a href="products.php">المنتجات</a></li>
                    <li class="breadcrumb-item active" aria-current="page">منتجات <?php echo htmlspecialchars($seller['first_name'] . ' ' . $seller['last_name']); ?></li>
                </ol>
            </nav>

            <div class="card mb-4">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="me-3">
                            <i class="fas fa-store fa-3x text-primary"></i>
                        </div>
                        <div>
                            <h2 class="card-title mb-1"><?php echo htmlspecialchars($seller['first_name'] . ' ' . $seller['last_name']); ?></h2>
                            <p class="text-muted mb-0"><?php echo htmlspecialchars($seller['email']); ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <h3 class="mb-4">المنتجات المتاحة (<?php echo count($products); ?> منتج)</h3>

            <?php if (empty($products)): ?>
            <div class="alert alert-info">
                <i class="fas fa-info-circle"></i> لا توجد منتجات متاحة لهذا البائع حالياً
            </div>
            <?php else: ?>
            <div class="row">
                <?php foreach ($products as $product): ?>
                <div class="col-md-4 mb-4">
                    <div class="card product-card h-100">
                        <?php if ($product['image']): ?>
                        <img src="<?php echo UPLOAD_URL . 'products/' . $product['image']; ?>"
                             class="card-img-top product-img"
                             alt="<?php echo htmlspecialchars($product['name']); ?>">
                        <?php else: ?>
                        <div class="product-img d-flex align-items-center justify-content-center" style="background-color: var(--card-bg);">
                            <i class="fas fa-image fa-3x text-muted"></i>
                        </div>
                        <?php endif; ?>
                        <div class="card-body">
                            <h5 class="card-title"><?php echo htmlspecialchars($product['name']); ?></h5>
                            <p class="text-muted small"><?php echo htmlspecialchars($product['category_name']); ?></p>

                            <?php if ($product['avg_rating']): ?>
                            <div class="mb-2">
                                <?php
                                $rating = round($product['avg_rating']);
                                for ($i = 1; $i <= 5; $i++):
                                ?>
                                <i class="fas fa-star <?php echo $i <= $rating ? 'text-warning' : 'text-muted'; ?>"></i>
                                <?php endfor; ?>
                                <small class="text-muted">(<?php echo $product['rating_count']; ?>)</small>
                            </div>
                            <?php endif; ?>

                            <p class="card-text">
                                <?php if (!empty($product['original_price']) && $product['original_price'] > $product['price']): ?>
                                    <small class="text-muted" style="text-decoration: line-through;"><?php echo number_format($product['original_price'], 2); ?> DA</small>
                                    <br>
                                <?php endif; ?>
                                <strong class="text-primary fs-4"><?php echo number_format($product['price'], 2); ?> DA</strong>
                                <?php if (!empty($product['discount_amount']) && $product['discount_amount'] > 0): ?>
                                    <div class="badge bg-danger ms-2">وفر <?php echo number_format($product['discount_amount'], 2); ?> دج</div>
                                <?php endif; ?>
                                <?php if (!empty($product['expiry_date'])): ?>
                                    <div class="badge bg-warning text-dark mt-2">انتهاء: <?php echo htmlspecialchars($product['expiry_date']); ?></div>
                                <?php endif; ?>
                            </p>
                            <p class="text-muted small">الكمية المتاحة: <?php echo $product['quantity']; ?></p>
                            <div class="d-flex gap-2">
                                <a href="product_details.php?id=<?php echo $product['id']; ?>" class="btn btn-primary flex-fill">
                                    <i class="fas fa-eye"></i> عرض التفاصيل
                                </a>
                                <button type="button" class="btn btn-outline-danger" title="إضافة إلى المفضلة" onclick="addToFavoritesList(<?php echo $product['id']; ?>, this)">
                                    <i class="fas fa-heart"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function addToFavoritesList(productId, btn) {
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-heart"></i> ...';
    fetch('add_to_favorites.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'product_id=' + encodeURIComponent(productId) + '&csrf_token=<?php echo getCSRFToken(); ?>'
    })
    .then(r => r.json())
    .then(data => {
        if(data.success){
            btn.innerHTML = '<i class="fas fa-heart"></i>';
            btn.classList.remove('btn-outline-danger');
            btn.classList.add('btn-success');
            btn.title = 'تمت الإضافة للمفضلة';
        } else {
            btn.innerHTML = '<i class="fas fa-heart-broken"></i>';
            btn.classList.remove('btn-outline-danger');
            btn.classList.add('btn-danger');
            btn.title = 'لم تتم الإضافة';
        }
        setTimeout(()=>{btn.disabled=false;btn.innerHTML='<i class="fas fa-heart"></i>';btn.classList.remove('btn-success','btn-danger');btn.classList.add('btn-outline-danger');btn.title='إضافة إلى المفضلة';}, 2000);
    })
    .catch(()=>{
        btn.innerHTML = '<i class="fas fa-heart-broken"></i>';
        btn.classList.remove('btn-outline-danger');
        btn.classList.add('btn-danger');
        btn.title = 'خطأ';
        setTimeout(()=>{btn.disabled=false;btn.innerHTML='<i class="fas fa-heart"></i>';btn.classList.remove('btn-danger');btn.classList.add('btn-outline-danger');btn.title='إضافة إلى المفضلة';}, 2000);
    });
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>