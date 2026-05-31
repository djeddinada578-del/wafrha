<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/csrf.php';

$product_id = $_GET['id'] ?? 0;

$conn = getDBConnection();
$stmt = $conn->prepare("SELECT p.*, u.first_name, u.last_name, u.email as seller_email, u.phone as seller_phone,
                       c.name_ar as category_name
                       FROM products p 
                       JOIN users u ON p.seller_id = u.id 
                       JOIN categories c ON p.category_id = c.id 
                       WHERE p.id = ? AND p.status = 'active' AND (p.expiry_date IS NULL OR p.expiry_date >= CURDATE())");
$stmt->bind_param("i", $product_id);
$stmt->execute();
$product = $stmt->get_result()->fetch_assoc();

if (!$product) {
    header('Location: products.php');
    exit;
}

$rating_stmt = $conn->prepare("SELECT AVG(rating) as avg_rating, COUNT(*) as rating_count FROM ratings WHERE product_id = ?");
$rating_stmt->bind_param("i", $product_id);
$rating_stmt->execute();
$rating_data = $rating_stmt->get_result()->fetch_assoc();
$rating_stmt->close();

$product['avg_rating'] = $rating_data['avg_rating'] ? round($rating_data['avg_rating'], 1) : 0;
$product['rating_count'] = $rating_data['rating_count'];

$success_message = '';
$error_message = '';

if (isset($_GET['success']) || isset($_GET['error'])) {
    error_log("Product details - GET params: " . json_encode($_GET));
}

if (isset($_GET['success']) && $_GET['success'] === 'rating_added') {
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    error_log("Product details - Fresh data requested after rating submission");
}

if (isset($_GET['success'])) {
    error_log("Product details - Processing success: " . $_GET['success']);
    switch ($_GET['success']) {
        case 'rating_added':
            $success_message = '<div class="alert alert-success"><i class="fas fa-check-circle"></i> تم إضافة تقييمك بنجاح! شكراً لمشاركتك رأيك.</div>';
            break;
        case 'rating_deleted':
            $success_message = '<div class="alert alert-success"><i class="fas fa-check-circle"></i> تم حذف التقييم بنجاح</div>';
            break;
        case 'comment_added':
            $success_message = '<div class="alert alert-success"><i class="fas fa-check-circle"></i> تم إضافة تعليقك بنجاح!</div>';
            break;
        case 'rating_updated':
            $success_message = '<div class="alert alert-success"><i class="fas fa-check-circle"></i> تم تحديث تقييمك بنجاح!</div>';
            break;
    }
    error_log("Product details - Success message set: " . ($success_message ? 'YES' : 'NO'));
}

if (isset($_GET['error'])) {
    error_log("Product details - Processing error: " . $_GET['error']);
    switch ($_GET['error']) {
        case 'invalid_rating':
            $error_message = '<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> التقييم غير صالح. يرجى اختيار تقييم من 1 إلى 5 نجوم.</div>';
            break;
        case 'rating_not_found':
            $error_message = '<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> التقييم غير موجود.</div>';
            break;
        case 'no_permission':
            $error_message = '<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> ليس لديك صلاحية لحذف هذا التقييم.</div>';
            break;
        case 'delete_failed':
            $error_message = '<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> فشل حذف التقييم. يرجى المحاولة مرة أخرى.</div>';
            break;
        case 'must_rate_first':
            $error_message = '<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> يجب عليك تقييم المنتج أولاً قبل إضافة تعليق.</div>';
            break;
        case 'no_rating_found':
            $error_message = '<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> لم يتم العثور على تقييم. يرجى تقييم المنتج أولاً.</div>';
            break;
        case 'db':
            $error_message = '<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> حدث خطأ في قاعدة البيانات. يرجى المحاولة مرة أخرى.</div>';
            break;
    }
    error_log("Product details - Error message set: " . ($error_message ? 'YES' : 'NO'));
}

$rv_conn = getDBConnection();
try {
    if (isLoggedIn()) {
        $ins = $rv_conn->prepare("INSERT INTO recent_views (user_id, product_id) VALUES (?, ?)");
        if ($ins) { $ins->bind_param('ii', $_SESSION['user_id'], $product_id); $ins->execute(); $ins->close(); }
    } else {
        $sid = session_id();
        $ins = $rv_conn->prepare("INSERT INTO recent_views (session_id, product_id) VALUES (?, ?)");
        if ($ins) { $ins->bind_param('si', $sid, $product_id); $ins->execute(); $ins->close(); }
    }
} catch (Exception $e) {
}
 $rv_conn->close();

$ratings = [];
$rid_conn = getDBConnection();
$user_id_for_vote = isLoggedIn() ? intval($_SESSION['user_id']) : 0;

$stmt = $rid_conn->prepare("SELECT r.*, u.first_name, u.last_name,
    (SELECT COUNT(*) FROM review_votes rv WHERE rv.review_id = r.id AND rv.is_helpful = 1) AS helpful_yes,
    (SELECT COUNT(*) FROM review_votes rv WHERE rv.review_id = r.id AND rv.is_helpful = 0) AS helpful_no,
    (SELECT is_helpful FROM review_votes rv WHERE rv.review_id = r.id AND rv.user_id = ? LIMIT 1) AS my_vote,
    (CASE WHEN EXISTS(SELECT 1 FROM orders o WHERE o.buyer_id = r.buyer_id AND o.product_id = r.product_id AND o.status = 'delivered') THEN 1 ELSE 0 END) AS verified_buyer
    FROM ratings r
    JOIN users u ON r.buyer_id = u.id
    WHERE r.product_id = ?
    ORDER BY r.created_at DESC");

$stmt->bind_param('ii', $user_id_for_vote, $product_id);

$stmt->execute();
$ratings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

error_log("Ratings query result: " . json_encode([
    'product_id' => $product_id,
    'user_id_for_vote' => $user_id_for_vote,
    'ratings_count' => count($ratings),
    'ratings' => $ratings
]));

foreach ($ratings as &$rating) {
    $replies_stmt = $rid_conn->prepare("SELECT rr.*, u.first_name, u.last_name,
        'seller' as reply_type
        FROM rating_replies rr
        JOIN users u ON rr.seller_id = u.id
        WHERE rr.rating_id = ? AND rr.is_buyer_comment = 0
        ORDER BY rr.created_at ASC");
    $replies_stmt->bind_param('i', $rating['id']);
    $replies_stmt->execute();
    $rating['replies'] = $replies_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $replies_stmt->close();

    error_log("Review loop: rating_id={$rating['id']}, comment='" . (isset($rating['comment']) ? $rating['comment'] : '') . "'");
}
unset($rating);
$rid_conn->close();
$questions_count = 0;
$qconn = getDBConnection();
$q_stmt = $qconn->prepare("SELECT COUNT(*) AS cnt FROM product_questions WHERE product_id = ?");
if ($q_stmt) {
    $q_stmt->bind_param("i", $product_id);
    $q_stmt->execute();
    $qc = $q_stmt->get_result()->fetch_assoc();
    $questions_count = intval($qc['cnt']);
    $q_stmt->close();
}
$qconn->close();

$page_title = $product['name'];
include __DIR__ . '/includes/header.php';
?>

<div class="row">
    <!-- Display success/error messages -->
    <?php if ($success_message): ?>
        <div class="col-12 mb-3">
            <?php echo $success_message; ?>
        </div>
    <?php endif; ?>
    
    <?php if ($error_message): ?>
        <div class="col-12 mb-3">
            <?php echo $error_message; ?>
        </div>
    <?php endif; ?>
    
    <div class="col-md-6 mb-4">
        <?php if ($product['image']): ?>
        <img src="<?php echo UPLOAD_URL . 'products/' . $product['image']; ?>" 
             class="img-fluid rounded" 
             alt="<?php echo htmlspecialchars($product['name']); ?>">
        <?php else: ?>
        <div class="d-flex align-items-center justify-content-center" style="height: 400px; background-color: var(--card-bg); border: 2px solid var(--border-color);">
            <i class="fas fa-image fa-5x text-muted"></i>
        </div>
        <?php endif; ?>
    </div>
    
    <div class="col-md-6">
        <h1><?php echo htmlspecialchars($product['name']); ?></h1>
        <p class="text-muted"><?php echo htmlspecialchars($product['category_name']); ?></p>
        
        <?php if ($product['avg_rating']): ?>
        <div class="mb-3">
            <?php 
            $rating = round($product['avg_rating']);
            for ($i = 1; $i <= 5; $i++): 
            ?>
            <i class="fas fa-star fa-lg <?php echo $i <= $rating ? 'text-warning' : 'text-muted'; ?>"></i>
            <?php endfor; ?>
            <span class="ms-2"><?php echo number_format($product['avg_rating'], 1); ?> (<?php echo $product['rating_count']; ?> تقييم)</span>
        </div>
        <?php endif; ?>
        
        <div class="mb-3">
            <?php if (!empty($product['original_price']) && $product['original_price'] > $product['price']): ?>
                <div><small class="text-muted" style="text-decoration: line-through;"><?php echo number_format($product['original_price'], 2); ?> DA</small></div>
            <?php endif; ?>
            <h2 class="text-primary"><?php echo number_format($product['price'], 2); ?> DA </h2>
            <?php if (!empty($product['discount_amount']) && $product['discount_amount'] > 0): ?>
                <div class="badge bg-danger">وفر <?php echo number_format($product['discount_amount'], 2); ?> دج</div>
            <?php endif; ?>
            <?php if (!empty($product['expiry_date'])): ?>
                <div class="mt-2"><strong>تاريخ الانتهاء:</strong> <?php echo htmlspecialchars($product['expiry_date']); ?></div>
            <?php endif; ?>
        </div>
        
        <div class="mb-3">
            <p><strong>الكمية المتاحة:</strong> <?php echo $product['quantity']; ?></p>
        </div>
        
        <div class="mb-3">
            <p><strong>البائع:</strong> <a href="seller_products.php?seller_id=<?php echo $product['seller_id']; ?>" class="text-decoration-none text-primary fw-bold"><?php echo htmlspecialchars($product['first_name'] . ' ' . $product['last_name']); ?></a></p>
        </div>
        
        <div class="mb-4">
            <h4>الوصف</h4>
            <p><?php echo nl2br(htmlspecialchars($product['description'])); ?></p>
        </div>
        
        <?php if (isLoggedIn() && isBuyer() && $product['status'] === 'active' && $product['quantity'] > 0): ?>
        <div class="mb-3">
            <label class="form-label">الكمية</label>
            <input type="number" class="form-control" id="product_quantity" value="1" min="1" max="<?php echo $product['quantity']; ?>" required>
        </div>
        <div class="d-grid gap-2">
            <div class="row g-2">
                <div class="col-6">
                    <button type="button" class="btn btn-primary btn-lg w-100" onclick="addToCart(<?php echo $product['id']; ?>)">
                        <i class="fas fa-shopping-cart"></i> إضافة إلى السلة
                    </button>
                </div>
                <div class="col-6">
                    <button type="button" class="btn btn-success btn-lg w-100" onclick="buyNow(<?php echo $product['id']; ?>)">
                        <i class="fas fa-bolt"></i> اشترِ الآن
                    </button>
                </div>
            </div>
            <form method="POST" action="#" class="d-inline" onsubmit="addToFavorites(event, <?php echo $product['id']; ?>)">
                <button type="submit" class="btn btn-warning btn-lg w-100" id="favBtn">
                    <i class="fas fa-heart"></i> إضافة إلى المفضلة
                </button>
            </form>
            <script>
            function addToFavorites(e, productId) {
                e.preventDefault();
                var btn = document.getElementById('favBtn');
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
                        btn.innerHTML = '<i class="fas fa-heart"></i> تمت الإضافة!';
                        btn.classList.remove('btn-warning');
                        btn.classList.add('btn-success');
                    } else {
                        btn.innerHTML = '<i class="fas fa-heart-broken"></i> لم تتم الإضافة';
                        btn.classList.remove('btn-warning');
                        btn.classList.add('btn-danger');
                    }
                    setTimeout(()=>{btn.disabled=false;btn.innerHTML='<i class="fas fa-heart"></i> إضافة إلى المفضلة';btn.classList.remove('btn-success','btn-danger');btn.classList.add('btn-warning');}, 2000);
                })
                .catch(()=>{
                    btn.innerHTML = '<i class="fas fa-heart-broken"></i> خطأ';
                    btn.classList.remove('btn-warning');
                    btn.classList.add('btn-danger');
                    setTimeout(()=>{btn.disabled=false;btn.innerHTML='<i class="fas fa-heart"></i> إضافة إلى المفضلة';btn.classList.remove('btn-danger');btn.classList.add('btn-warning');}, 2000);
                });
            }
            </script>
        </div>
        <div id="cart_message" class="mt-2"></div>
        <?php elseif (!isLoggedIn()): ?>
        <div class="alert alert-info">
            <a href="auth/login.php">سجل الدخول</a> لإمكانية الطلب
        </div>
        <?php elseif ($product['quantity'] == 0): ?>
        <div class="alert alert-warning">المنتج غير متوفر حالياً</div>
        <?php endif; ?>
    </div>
</div>

<!-- Ratings Section -->
<?php
$contextProductId = $product['id'];
$location = 'product';
include __DIR__ . '/includes/recommendations.php';
?>
<div class="row mt-5">
    <div class="col-12">
        <h3><i class="fas fa-star"></i> التقييمات</h3>
        
        <!-- Rating Form - Show for all logged-in buyers (multiple reviews allowed) -->
        <?php if (isLoggedIn() && isBuyer()): ?>
        <div class="card border-warning">
            <div class="card-header bg-warning text-dark">
                <h5 class="mb-0"><i class="fas fa-star"></i> قيّم هذا المنتج</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="rate_product.php" id="ratingForm">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                    
                    <div class="mb-5">
                        <label class="form-label">التقييم (مطلوب)</label>
                        <div class="rating-wrapper">
                            <div class="star-rating">
                                <?php for ($i = 5; $i >= 1; $i--): ?>
                                    <input type="radio" id="star-<?php echo $i; ?>" name="rating" value="<?php echo $i; ?>" required>
                                    <label for="star-<?php echo $i; ?>">
                                        <i class="fas fa-star"></i>
                                    </label>
                                <?php endfor; ?>
                            </div>
                            <div class="rating-text" id="ratingText">اختر تقييماً</div>
                        </div>
                    </div>
                    
                    <div class="mb-5">
                        <label class="form-label">اكتب مراجعتك (اختياري)</label>
                        <textarea class="form-control" name="comment" rows="4" placeholder="شارك تجربتك مع هذا المنتج..."></textarea>
                    </div>
                    
                    <div class="text-center">
                        <button type="submit" class="btn btn-warning btn-lg fw-bold">
                            <i class="fas fa-check"></i> إرسال التقييم
                        </button>
                    </div>
                    <script>
                    function validateComment() {
                        var comment = document.getElementById('commentBox').value;
                        if (comment && comment.trim().length === 0) {
                            alert('لا يمكن إرسال تعليق فارغ أو يحتوي فقط على مسافات.');
                            return false;
                        }
                        return true;
                    }
                    document.getElementById('ratingForm').onsubmit = validateComment;
                    </script>
                </form>
            </div>
        </div>
        <?php else: ?>
        <div class="alert alert-warning">
            <strong>يجب <a href="auth/login.php">تسجيل الدخول</a> لتقييم هذا المنتج</strong>
        </div>
        <?php endif; ?>
        
        <?php if (empty($ratings)): ?>
        <div class="alert alert-info">
            لا توجد تقييمات بعد
        </div>
        <?php else: ?>
        <div class="alert alert-success">
            تم العثور على <?php echo count($ratings); ?> تقييمات
        </div>
        <div class="list-group">
            <?php foreach ($ratings as $rating): ?>
            <div class="list-group-item">
                <div class="d-flex justify-content-between align-items-start">
                    <div class="flex-grow-1">
                        <div class="d-flex align-items-center mb-2">
                            <strong><?php echo htmlspecialchars((isset($rating['first_name']) ? $rating['first_name'] : '') . ' ' . (isset($rating['last_name']) ? $rating['last_name'] : '')); ?></strong>
                            <?php if (!empty($rating['verified_buyer']) && $rating['verified_buyer']): ?>
                                <span class="badge bg-success ms-2">مشتري مؤكد</span>
                            <?php endif; ?>
                            
                            <!-- Delete button for review author or seller (only one method: form) -->
                            <?php 
                            $can_delete = false;
                            if (isLoggedIn()) {
                                $is_review_author = (isset($rating['buyer_id']) && $rating['buyer_id'] == $_SESSION['user_id']);
                                $is_product_seller = (isset($product['seller_id']) && $product['seller_id'] == $_SESSION['user_id']);
                                if (!isset($rating['buyer_id']) && isset($_SESSION['user_id'])) {
                                    $is_review_author = true;
                                }
                                $can_delete = $is_review_author || $is_product_seller;
                            }
                            ?>
                            <?php if ($can_delete): ?>
                                <form method="POST" action="delete_rating.php" style="display: inline;" onsubmit="return confirmDelete(event);">
                                    <?php csrf_field(); ?>
                                    <input type="hidden" name="rating_id" value="<?php echo $rating['id']; ?>">
                                    <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger delete-rating-btn ms-2" title="حذف التقييم">
                                        <i class="fas fa-trash-alt"></i> حذف
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                        
                        <div class="mb-2">
                            <?php 
                            $rating_value = isset($rating['rating']) ? intval($rating['rating']) : 0;
                            if ($rating_value > 5) $rating_value = 5;
                            error_log("Rating display - Rating ID: " . ($rating['id'] ?? 'unknown') . ", Rating Value: " . $rating_value . ", Raw: " . ($rating['rating'] ?? 'null'));
                            for ($i = 1; $i <= 5; $i++): 
                            ?>
                            <i class="fas fa-star <?php echo $i <= $rating_value ? 'text-warning' : 'text-muted'; ?>"></i>
                            <?php endfor; ?>
                            <span class="ms-2 text-muted fw-bold"><?php echo $rating_value; ?>/5</span>
                        </div>
                        
                        <!-- Display main comment from ratings table if exists -->
                        <div class="alert alert-light mb-2 p-3" style="background: #f8f9fa; border-left: 3px solid #ffc107;">
                            <p class="mb-0" style="font-size: 1rem; line-height: 1.6;">
                                <?php 
                                $comment = isset($rating['comment']) ? trim($rating['comment']) : '';
                                echo $comment !== '' ? nl2br(htmlspecialchars($comment)) : '<span class="text-muted">لا يوجد تعليق</span>';
                                ?>
                            </p>
                        </div>

                        <!-- Display seller reply if exists -->
                        <?php if (!empty($rating['replies']) && is_array($rating['replies'])): ?>
                            <?php foreach ($rating['replies'] as $reply): ?>
                                <?php if (isset($reply['reply_type']) && $reply['reply_type'] === 'seller'): ?>
                                    <div class="alert alert-success mt-2 mb-0 p-3" style="border-left: 3px solid #28a745;">
                                        <div style="display: flex; align-items: center; margin-bottom: 0.5rem;">
                                            <i class="fas fa-store" style="font-size: 1.2rem; color: #28a745; margin-left: 8px;"></i>
                                            <b style="font-size: 1rem;">رد البائع:</b>
                                        </div>
                                        <p class="mb-1" style="font-size: 0.95rem; line-height: 1.6;"><?php echo nl2br(htmlspecialchars(isset($reply['reply']) ? $reply['reply'] : '')); ?></p>
                                        <small class="text-muted"><i class="fas fa-clock"></i> <?php echo date('Y-m-d H:i', strtotime(isset($reply['created_at']) ? $reply['created_at'] : date('Y-m-d H:i'))); ?></small>
                                    </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>

                        <!-- Show reply form for sellers only if they haven't replied yet -->
                        <?php 
                        $seller_replied = false;
                        if (!empty($rating['replies']) && is_array($rating['replies'])) {
                            foreach ($rating['replies'] as $reply) {
                                if (isset($reply['reply_type']) && $reply['reply_type'] === 'seller') {
                                    $seller_replied = true;
                                    break;
                                }
                            }
                        }
                        ?>
                        <?php if (!$seller_replied && isLoggedIn() && isSeller() && $_SESSION['user_id'] == $product['seller_id']): ?>
                        <form method="POST" action="reply_rating.php" class="mt-2">
                            <?php csrf_field(); ?>
                            <input type="hidden" name="rating_id" value="<?php echo isset($rating['id']) ? $rating['id'] : ''; ?>">
                            <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                            <div class="input-group">
                                <input type="text" name="reply" class="form-control" placeholder="اكتب ردك على التقييم..." required>
                                <button class="btn btn-outline-primary" type="submit">رد</button>
                            </div>
                        </form>
                        <?php endif; ?>

                        <!-- Helpful voting section -->
                        <div class="mt-3 p-3" style="border-radius:8px;border:2px solid #ffc107;background:#fffbf0;">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <strong class="d-block mb-2" style="color:#333;font-size:1rem;">👍 هل كانت هذه المراجعة مفيدة؟</strong>
                                    <?php 
                                    $yes = isset($rating['helpful_yes']) ? intval($rating['helpful_yes']) : 0; 
                                    $no = isset($rating['helpful_no']) ? intval($rating['helpful_no']) : 0; 
                                    $total_votes = $yes + $no; 
                                    ?>
                                    <?php if ($total_votes > 0): ?>
                                        <div id="help_text_<?php echo $rating['id']; ?>">
                                            <small class="text-success"><strong style="font-size:1.1rem;"><?php echo $yes; ?> من <?php echo $total_votes; ?></strong> وجدوا هذا مفيداً</small>
                                        </div>
                                    <?php else: ?>
                                        <div id="help_text_<?php echo $rating['id']; ?>">
                                            <small class="text-muted" style="font-size:0.95rem;">كن أول من يصوت</small>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if (isLoggedIn()): ?>
                                    <div style="display:flex;gap:8px;margin-top:10px;">
                                        <?php 
                                        $my_vote = isset($rating['my_vote']) ? $rating['my_vote'] : null;
                                        $is_yes_voted = ($my_vote === '1' || $my_vote === 1);
                                        $is_no_voted = ($my_vote === '0' || $my_vote === 0);
                                        ?>
                                        <button type="button" class="vote-btn" data-id="<?php echo $rating['id']; ?>" data-vote="yes" <?php echo $is_yes_voted ? 'disabled' : ''; ?> style="padding:8px 14px;background:#28a745;border:none;color:white;font-weight:bold;border-radius:4px;cursor:pointer;font-size:0.95rem;display:inline-block;<?php echo $is_yes_voted ? 'opacity:0.5;cursor:not-allowed;' : 'hover:background:#218838;' ?>">
                                            <i class="fas fa-thumbs-up"></i> نعم
                                        </button>
                                        <button type="button" class="vote-btn" data-id="<?php echo $rating['id']; ?>" data-vote="no" <?php echo $is_no_voted ? 'disabled' : ''; ?> style="padding:8px 14px;background:#dc3545;border:none;color:white;font-weight:bold;border-radius:4px;cursor:pointer;font-size:0.95rem;display:inline-block;<?php echo $is_no_voted ? 'opacity:0.5;cursor:not-allowed;' : 'hover:background:#c82333;' ?>">
                                            <i class="fas fa-thumbs-down"></i> لا
                                        </button>
                                    </div>
                                <?php else: ?>
                                    <small style="font-size:0.9rem;color:#666;"><a href="auth/login.php" style="color:#0066cc;text-decoration:underline;">سجل الدخول</a> للتصويت</small>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="mt-2 pt-2 border-top d-flex justify-content-between align-items-center">
                        <small class="text-muted">
                            <i class="fas fa-calendar-alt"></i> 
                            <?php echo date('Y-m-d H:i', strtotime(isset($rating['created_at']) ? $rating['created_at'] : date('Y-m-d H:i'))); ?>
                        </small>
                        
                        <!-- Delete button - show for review author or product seller -->
                        <!-- زر الحذف يظهر فقط مرة واحدة في الأعلى -->
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Q&A Section -->
        <?php
        $qconn = getDBConnection();
        $q_stmt = $qconn->prepare("SELECT q.*, u.first_name, u.last_name FROM product_questions q LEFT JOIN users u ON q.user_id = u.id WHERE q.product_id = ? ORDER BY q.created_at DESC");
        $q_stmt->bind_param("i", $product_id);
        $q_stmt->execute();
        $questions = $q_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $q_stmt->close();
        ?>
        <div class="mt-5">
            <h3><i class="fas fa-question-circle"></i> أسئلة العملاء (<?php echo intval($questions_count); ?>)</h3>

            <!-- Ask Question Form -->
            <?php if (isLoggedIn()): ?>
            <div class="card border-info mb-4">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0"><i class="fas fa-pen"></i> اطرح سؤالاً</h5>
                </div>
                <div class="card-body">
                    <form method="POST" action="post_question.php">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="product_id" value="<?php echo $product_id; ?>">
                        <div class="mb-3">
                            <textarea name="question" class="form-control" rows="3" placeholder="اكتب سؤالك هنا..." required></textarea>
                        </div>
                        <button class="btn btn-info" type="submit">
                            <i class="fas fa-paper-plane"></i> إرسال السؤال
                        </button>
                    </form>
                </div>
            </div>
            <?php else: ?>
            <div class="alert alert-info">
                <strong><a href="auth/login.php">سجل الدخول</a> لطرح سؤال</strong>
            </div>
            <?php endif; ?>

            <!-- Questions List -->
            <?php if (empty($questions)): ?>
                <div class="alert alert-secondary">
                    <i class="fas fa-info-circle"></i> لا توجد أسئلة بعد. كن الأول في طرح سؤال!
                </div>
            <?php else: ?>
                <div class="questions-list">
                    <?php foreach ($questions as $q): ?>
                        <div class="card mb-3">
                            <div class="card-body">
                                <!-- Question Header -->
                                <div class="question-header mb-3">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <strong class="fs-5"><?php echo $q['user_id'] ? htmlspecialchars($q['first_name'] . ' ' . $q['last_name']) : htmlspecialchars($q['guest_name'] ?? 'زائر'); ?></strong>
                                            <div class="text-muted small">
                                                <i class="far fa-calendar"></i> <?php echo date('d/m/Y - H:i', strtotime($q['created_at'])); ?>
                                            </div>
                                        </div>
                                    </div>
                                    <p class="mt-2 mb-0"><?php echo nl2br(htmlspecialchars($q['question'])); ?></p>
                                </div>

                                <!-- Answers Section -->
                                <?php
                                $answers_stmt = $qconn->prepare("SELECT qa.*, u.first_name, u.last_name FROM question_answers qa JOIN users u ON qa.user_id = u.id WHERE qa.question_id = ? ORDER BY qa.created_at ASC");
                                $answers_stmt->bind_param("i", $q['id']);
                                $answers_stmt->execute();
                                $answers = $answers_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                                $answers_stmt->close();
                                
                                if (!empty($answers)):
                                ?>
                                    <div class="answers-section border-top pt-3 mt-3">
                                        <h6 class="mb-3"><i class="fas fa-reply"></i> الإجابات (<?php echo count($answers); ?>)</h6>
                                        <?php foreach ($answers as $a): ?>
                                            <div class="mb-3 ps-3 border-start border-success">
                                                <div class="d-flex justify-content-between align-items-start">
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($a['first_name'] . ' ' . $a['last_name']); ?></strong>
                                                        <?php
                                                        $is_seller = false;
                                                        try {
                                                            $owner_check_stmt = $qconn->prepare("SELECT seller_id FROM products WHERE id = ?");
                                                            $owner_check_stmt->bind_param("i", $product_id);
                                                            $owner_check_stmt->execute();
                                                            $owner_result = $owner_check_stmt->get_result();
                                                            if ($owner_result) {
                                                                $row = $owner_result->fetch_assoc();
                                                                if ($row && intval($row['seller_id']) === intval($a['user_id'])) $is_seller = true;
                                                            }
                                                            $owner_check_stmt->close();
                                                        } catch (Exception $e) {}
                                                        if ($is_seller) echo ' <span class="badge bg-success"><i class="fas fa-store"></i> البائع</span>';
                                                        ?>
                                                        <div class="text-muted small">
                                                            <i class="far fa-calendar"></i> <?php echo date('d/m/Y - H:i', strtotime($a['created_at'])); ?>
                                                        </div>
                                                    </div>
                                                </div>
                                                <p class="mt-2 mb-0"><?php echo nl2br(htmlspecialchars($a['answer'])); ?></p>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <!-- Reply Form -->
                                <?php if (isLoggedIn()): ?>
                                    <form method="POST" action="post_answer.php" class="mt-3 pt-3 border-top">
                                        <?php csrf_field(); ?>
                                        <input type="hidden" name="question_id" value="<?php echo $q['id']; ?>">
                                        <div class="mb-2">
                                            <textarea name="answer" class="form-control form-control-sm" rows="2" placeholder="أضف إجابة..." required></textarea>
                                        </div>
                                        <button class="btn btn-sm btn-outline-success" type="submit">
                                            <i class="fas fa-reply"></i> إرسال الإجابة
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <div class="text-muted small mt-3 pt-3 border-top">
                                        <a href="auth/login.php">سجل الدخول</a> للرد على هذا السؤال
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php $qconn->close(); ?>
    </div>
</div>

<script>
function addToCart(productId) {
    const quantity = parseInt(document.getElementById('product_quantity').value) || 1;
    const messageDiv = document.getElementById('cart_message');
    
    if (quantity < 1) {
        messageDiv.innerHTML = '<div class="alert alert-danger">الكمية يجب أن تكون على الأقل 1</div>';
        return;
    }
    
    const formData = new FormData();
    formData.append('product_id', productId);
    formData.append('quantity', quantity);
    formData.append('csrf_token', '<?php echo getCSRFToken(); ?>');

    messageDiv.innerHTML = '<div class="alert alert-info"><i class="fas fa-spinner fa-spin"></i> جاري الإضافة...</div>';
    
    fetch('<?php echo SITE_URL; ?>/add_to_cart.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        if (!response.ok) {
            throw new Error('Network response was not ok');
        }
        return response.text();
    })
    .then(text => {
        try {
            const data = JSON.parse(text);
            if (data.success) {
                messageDiv.innerHTML = '<div class="alert alert-success"><i class="fas fa-check-circle"></i> ' + data.message + '</div>';
                if (data.cart_count !== undefined) {
                    updateCartBadge(data.cart_count);
                    if (typeof updateCartTotal === 'function') {
                        setTimeout(() => {
                            location.reload();
                        }, 1000);
                    }
                }
                setTimeout(() => {
                    messageDiv.innerHTML = '';
                }, 3000);
            } else {
                messageDiv.innerHTML = '<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> ' + (data.message || 'حدث خطأ') + '</div>';
            }
        } catch (e) {
            console.error('JSON Parse Error:', e, 'Response:', text);
            messageDiv.innerHTML = '<div class="alert alert-danger">حدث خطأ في معالجة الاستجابة من الخادم</div>';
        }
    })
    .catch(error => {
        console.error('Error:', error);
        messageDiv.innerHTML = '<div class="alert alert-danger">حدث خطأ أثناء إضافة المنتج. يرجى المحاولة مرة أخرى.</div>';
    });
}

function buyNow(productId) {
    const quantity = parseInt(document.getElementById('product_quantity').value) || 1;
    const messageDiv = document.getElementById('cart_message');
    
    if (quantity < 1) {
        messageDiv.innerHTML = '<div class="alert alert-danger">الكمية يجب أن تكون على الأقل 1</div>';
        return;
    }
    
    const formData = new FormData();
    formData.append('product_id', productId);
    formData.append('quantity', quantity);
    formData.append('csrf_token', '<?php echo getCSRFToken(); ?>');
    formData.append('buy_now', '1');

    messageDiv.innerHTML = '<div class="alert alert-info"><i class="fas fa-spinner fa-spin"></i> جاري التحضير للشراء...</div>';
    
    fetch('<?php echo SITE_URL; ?>/add_to_cart.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        if (!response.ok) {
            throw new Error('Network response was not ok');
        }
        return response.text();
    })
    .then(text => {
        try {
            const data = JSON.parse(text);
            if (data.success) {
                // Redirect to checkout
                window.location.href = '<?php echo SITE_URL; ?>/checkout.php?buy_now=1';
            } else {
                messageDiv.innerHTML = '<div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> ' + (data.message || 'حدث خطأ') + '</div>';
            }
        } catch (e) {
            console.error('JSON Parse Error:', e, 'Response:', text);
            messageDiv.innerHTML = '<div class="alert alert-danger">حدث خطأ في معالجة الاستجابة من الخادم</div>';
        }
    })
    .catch(error => {
        console.error('Error:', error);
        messageDiv.innerHTML = '<div class="alert alert-danger">حدث خطأ أثناء إعداد الشراء. يرجى المحاولة مرة أخرى.</div>';
    });
}

function updateCartBadge(count) {
    const badge = document.querySelector('#cartDropdown .badge');
    if (count > 0) {
        if (badge) {
            badge.textContent = count;
        } else {
            const link = document.querySelector('#cartDropdown');
            if (link) {
                const span = document.createElement('span');
                span.className = 'position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger';
                span.style.fontSize = '0.7rem';
                span.textContent = count;
                link.appendChild(span);
            }
        }
    } else {
        if (badge) badge.remove();
    }
}

function confirmDeleteRating(ratingId) {
    if (confirm('هل أنت متأكد من حذف هذا التقييم؟ لا يمكن التراجع عن هذا الإجراء.')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '<?php echo SITE_URL; ?>/delete_rating.php';
        form.style.display = 'none';
        
        const ratingIdInput = document.createElement('input');
        ratingIdInput.type = 'hidden';
        ratingIdInput.name = 'rating_id';
        ratingIdInput.value = ratingId;
        
        const productIdInput = document.createElement('input');
        productIdInput.type = 'hidden';
        productIdInput.name = 'product_id';
        productIdInput.value = '<?php echo $product_id; ?>';
        
        form.appendChild(ratingIdInput);
        form.appendChild(productIdInput);
        document.body.appendChild(form);
        form.submit();
    }
}

document.getElementById('product_quantity').addEventListener('change', function() {
    document.getElementById('order_quantity').value = this.value;
});

document.querySelectorAll('.vote-btn').forEach(btn => {
    btn.addEventListener('click', function(e){
        e.preventDefault();
        if(this.disabled) {
            console.log('Button already disabled');
            return;
        }
        const reviewId = this.dataset.id;
        const vote = this.dataset.vote;
        
        if (!reviewId || !vote) {
            console.error('Missing data:', reviewId, vote);
            alert('بيانات غير صحيحة');
            return;
        }
        
        const fd = new FormData(); 
        fd.append('review_id', reviewId); 
        fd.append('vote', vote);
        fd.append('csrf_token', '<?php echo getCSRFToken(); ?>');
        
        console.log('Sending vote:', reviewId, vote);
        
        fetch('<?php echo SITE_URL; ?>/vote_review.php', { 
            method: 'POST', 
            body: fd 
        })
        .then(r => {
            console.log('Response status:', r.status);
            return r.json();
        })
        .then(d => {
            console.log('Response data:', d);
            if (d && d.success) {
                const helpText = document.getElementById('help_text_' + reviewId);
                if (helpText) {
                    const yes = d.helpful_yes || 0; 
                    const no = d.helpful_no || 0; 
                    const total = yes + no;
                    if (total > 0) {
                        helpText.innerHTML = '<small class="text-success"><strong style="font-size:1.1rem;">' + yes + ' من ' + total + '</strong> وجدوا هذا مفيداً</small>';
                    } else {
                        helpText.innerHTML = '<small class="text-muted">لم يُصوّت بعد</small>';
                    }
                }
                document.querySelectorAll('.vote-btn[data-id="' + reviewId + '"]').forEach(b => {
                    b.disabled = true;
                    b.style.opacity = '0.5';
                    b.style.cursor = 'not-allowed';
                });
                alert('شكراً لتصويتك!');
            } else {
                alert(d.message || 'حدث خطأ في التصويت');
            }
        }).catch(err => {
            console.error('Fetch error:', err);
            alert('خطأ في الشبكة: ' + err.message);
        });
    });
});
function confirmDelete(event) {
    return confirm('هل أنت متأكد من حذف هذا التقييم؟ لا يمكن التراجع عن هذا الإجراء.');
}
</script>


<!-- Smart recommendations are shown instead (includes/recommendations.php) -->

<style>
/* Rating Form Styles */
#ratingForm {
    max-width: 400px;
    margin: 0 auto;
}

#ratingForm .form-label {
    margin-bottom: 15px;
    display: block;
    font-size: 1rem;
    font-weight: bold;
    text-align: center;
}

/* Star Rating Container */
.rating-wrapper {
    text-align: center;
    margin: 15px 0;
    padding: 15px;
    background: #f8f9fa;
    border-radius: 8px;
}

/* Stars Container */
.star-rating {
    display: inline-flex;
    flex-direction: row-reverse;
    justify-content: center;
    margin-bottom: 15px;
}

/* Hide radio buttons */
.star-rating input[type="radio"] {
    display: none;
}

/* Star labels */
.star-rating label {
    font-size: 1.8rem;
    color: #ddd;
    cursor: pointer;
    transition: all 0.2s ease;
    margin: 0 3px;
    display: inline-block;
}

/* Hover effect - highlight current and all previous stars */
.star-rating label:hover,
.star-rating label:hover ~ label {
    color: #ffc107;
}

/* Selected state - highlight current and all previous stars */
.star-rating input[type="radio"]:checked ~ label {
    color: #ffc107;
}

/* Rating text */
.rating-text {
    font-size: 0.95rem;
    color: #666;
    font-weight: bold;
    margin-top: 10px;
    min-height: 20px;
}

/* Comment section */
#ratingForm textarea {
    margin-top: 15px;
    min-height: 80px;
    font-size: 0.9rem;
}

/* Submit button */
#ratingForm .btn {
    margin-top: 20px;
    padding: 10px 30px;
    font-size: 1rem;
}

/* Card improvements */
.card-body {
    padding: 25px;
}

/* Compact form spacing */
.mb-5 {
    margin-bottom: 1.5rem !important;
}

/* Make the rating card more compact */
.card {
    margin-bottom: 1rem;
}

.card-header {
    padding: 12px 20px;
}

.card-header h5 {
    font-size: 1.1rem;
    margin: 0;
}

/* Delete rating button styling */
.delete-rating-btn {
    font-size: 0.85rem;
    padding: 4px 10px;
    transition: all 0.2s ease;
}

.delete-rating-btn:hover {
    background-color: #dc3545;
    color: white;
    border-color: #dc3545;
    transform: scale(1.05);
}

.delete-rating-btn i {
    font-size: 0.9rem;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const stars = document.querySelectorAll('.star-rating input[type="radio"]');
    const ratingText = document.getElementById('ratingText');
    const starLabels = {
        1: 'ضعيف جداً',
        2: 'ضعيف',
        3: 'جيد',
        4: 'جيد جداً',
        5: 'ممتاز'
    };
    function getRatingFromInput(input) {
        return parseInt(input.value);
    }

    function getRatingFromLabel(label) {
        const labels = Array.from(document.querySelectorAll('.star-rating label'));
        const idx = labels.indexOf(label);
        return 5 - idx;
    }

    stars.forEach((star) => {
        star.addEventListener('change', function() {
            const rating = getRatingFromInput(this);
            ratingText.textContent = `${rating} نجوم - ${starLabels[rating]}`;
        });
    });
    const starLabels_elements = document.querySelectorAll('.star-rating label');
    starLabels_elements.forEach((label) => {
        label.addEventListener('mouseenter', function() {
            const rating = getRatingFromLabel(this);
            ratingText.textContent = `${rating} نجوم - ${starLabels[rating]}`;
        });
    });
    const starsContainer = document.querySelector('.star-rating');
    starsContainer.addEventListener('mouseleave', function() {
        const checkedStar = document.querySelector('.star-rating input[type="radio"]:checked');
        if (checkedStar) {
            const rating = getRatingFromInput(checkedStar);
            ratingText.textContent = `${rating} نجوم - ${starLabels[rating]}`;
        } else {
            ratingText.textContent = 'اختر تقييماً';
        }
    });

    const ratingForm = document.getElementById('ratingForm');
    if (ratingForm) {
        ratingForm.addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const submitBtn = this.querySelector('button[type="submit"]');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الإرسال...';
            submitBtn.disabled = true;
            
            fetch('rate_product.php', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (response.ok) {
                    const productId = formData.get('product_id');
                    window.location.href = `product_details.php?id=${productId}&success=rating_added`;
                } else {
                    throw new Error('Network response was not ok');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
                alert('حدث خطأ أثناء إرسال التقييم. يرجى المحاولة مرة أخرى.');
            });
        });
    }
});
</script>

<style>
/* Q&A Section Styles */
.questions-list .card {
    border: 1px solid #e0e0e0;
    transition: box-shadow 0.3s ease;
}

.questions-list .card:hover {
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

.question-header {
    padding-bottom: 0.5rem;
}

.answers-section {
    background-color: #f9f9f9;
    border-radius: 4px;
    padding: 1rem;
}

.answers-section .border-start {
    border-left-width: 4px !important;
    padding-left: 1rem;
}

.answers-section .border-success {
    border-left-color: #28a745 !important;
}

.badge {
    font-size: 0.75rem;
    padding: 0.35rem 0.6rem;
}
</style>

<?php include __DIR__ . '/includes/footer.php'; ?>