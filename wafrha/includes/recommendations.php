<?php


require_once __DIR__ . '/../config/config.php';

$userId = isLoggedIn() ? $_SESSION['user_id'] : null;
$context = $contextProductId ?? ($_GET['id'] ?? null);
$recs = getSmartRecommendations($userId, $context, 6);

if (empty($recs)) return;

$title = 'قد يعجبك أيضاً';
if (isset($location) && $location === 'cart') $title = 'منتجات قد تهمك قبل إتمام الطلب';
if (isset($location) && $location === 'home') $title = 'توصيات ذكية لك';

?>
<div class="recommendations-section mt-5">
    <h3 class="section-header"><i class="fas fa-thumbs-up"></i> <?php echo $title; ?></h3>
    <div class="row row-cols-2 row-cols-md-4 g-3">
        <?php foreach ($recs as $p): ?>
        <div class="col">
            <div class="card h-100 product-card">
                <?php if (!empty($p['image'])): ?>
                <img src="<?php echo UPLOAD_URL . 'products/' . $p['image']; ?>" class="card-img-top" style="height:140px;object-fit:cover;" alt="<?php echo htmlspecialchars($p['name']); ?>">
                <?php else: ?>
                <div class="card-img-top d-flex align-items-center justify-content-center" style="height:140px;background:#f5f5f5;">
                    <i class="fas fa-image fa-2x text-muted"></i>
                </div>
                <?php endif; ?>
                <div class="card-body p-2">
                    <h6 class="card-title mb-1" style="font-size:0.95rem;"><?php echo htmlspecialchars($p['name']); ?></h6>
                    <div class="d-flex justify-content-between align-items-center">
                        <div class="price text-primary fw-bold"><?php echo number_format($p['price'],2); ?> دج</div>
                        <div>
                            <button class="btn btn-sm btn-outline-primary add-reco-cart" data-id="<?php echo $p['id']; ?>">أضف للسلة</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<script>

document.querySelectorAll('.add-reco-cart').forEach(btn => {
    btn.addEventListener('click', function(){
        const id = this.dataset.id;
        const fd = new FormData(); fd.append('product_id', id); fd.append('quantity', 1);
        fetch('add_to_cart.php', { method: 'POST', body: fd })
        .then(r => r.json()).then(d => {
            if (d && d.success) {
                
                alert('تمت الإضافة إلى السلة');
                
                const cartCount = document.querySelector('.cart-count');
                if (cartCount && d.cart_count !== undefined) cartCount.textContent = d.cart_count;
            } else {
                alert(d.message || 'حدث خطأ أثناء الإضافة');
            }
        }).catch(()=> alert('خطأ في الشبكة'));
    });
});
</script>
