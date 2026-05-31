<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/csrf.php';

$page_title = 'المنتجات';
include __DIR__ . '/includes/header.php';

$conn = getDBConnection();

$cat_stmt = $conn->prepare("SELECT c.id, c.name_ar, c.name_en, c.icon FROM categories c WHERE c.parent_id IS NULL GROUP BY c.name_ar ORDER BY c.name_ar");
$cat_stmt->execute();
$categories = $cat_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$cat_stmt->close();

$selected_category = $_GET['category'] ?? '';
$selected_sort = $_GET['sort'] ?? '';

$where = "p.status = 'active' AND (p.expiry_date IS NULL OR p.expiry_date >= CURDATE())";
$params = [];
$types = "";

if ($selected_category) {
    $where .= " AND p.category_id = ?";
    $params[] = $selected_category;
    $types .= "i";
}

$search = $_GET['search'] ?? '';
if ($search) {
    $where .= " AND (p.name LIKE ? OR p.description LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= "ss";

    if (isLoggedIn()) {
        $user_id = intval($_SESSION['user_id']);
        $search_history_stmt = $conn->prepare("INSERT INTO search_history (user_id, query_text) VALUES (?, ?)");
        if ($search_history_stmt) {
            $search_history_stmt->bind_param("is", $user_id, $search);
            $search_history_stmt->execute();
            $search_history_stmt->close();
        }
    }
}

$order_by = "p.created_at DESC";
if ($selected_sort === 'price_asc') {
    $order_by = 'p.price ASC';
} elseif ($selected_sort === 'price_desc') {
    $order_by = 'p.price DESC';
} elseif ($selected_sort === 'days_left_desc') {

    $order_by = "COALESCE(DATEDIFF(p.expiry_date, CURDATE()), 99999) DESC";
}

$query = "SELECT p.*, p.original_price, p.discount_amount, p.expiry_date, u.first_name, u.last_name, c.name_ar as category_name,
          (SELECT AVG(rating) FROM ratings WHERE product_id = p.id) as avg_rating,
          (SELECT COUNT(*) FROM ratings WHERE product_id = p.id) as rating_count
          FROM products p 
          JOIN users u ON p.seller_id = u.id 
          JOIN categories c ON p.category_id = c.id 
          WHERE $where
          ORDER BY $order_by";

$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$banner_result = $conn->query("SELECT id, title, image, link, product_id, seller_id, created_at FROM banners WHERE status = 'active' ORDER BY created_at DESC");
$all_banners = $banner_result ? $banner_result->fetch_all(MYSQLI_ASSOC) : []; 
$banners = [];
$seen_images = [];

foreach ($all_banners as $row) {
    $img = trim((string)($row['image'] ?? ''));
    if ($img === '') continue; 

    $full_path = __DIR__ . '/uploads/banners/' . $img;

    $exists = is_file($full_path) && file_exists($full_path) && filesize($full_path) >= 512; 
    $mostly_white = false;

    if ($exists) {
        $size = @getimagesize($full_path);
        if ($size && !empty($size['mime'])) {
            $mime = $size['mime'];
            $img_rsrc = null;
            if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
                $img_rsrc = @imagecreatefromjpeg($full_path);
            } elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
                $img_rsrc = @imagecreatefrompng($full_path);
            } elseif ($mime === 'image/gif' && function_exists('imagecreatefromgif')) {
                $img_rsrc = @imagecreatefromgif($full_path);
            }

            if ($img_rsrc) {
                $w = imagesx($img_rsrc);
                $h = imagesy($img_rsrc);
                $samples = [
                    [0.25,0.25],[0.5,0.25],[0.75,0.25],
                    [0.25,0.5],[0.5,0.5],[0.75,0.5],
                    [0.25,0.75],[0.5,0.75],[0.75,0.75]
                ];
                $white = 0; $total = 0;
                foreach ($samples as $pt) {
                    $x = min($w-1, max(0, (int)($w * $pt[0])));
                    $y = min($h-1, max(0, (int)($h * $pt[1])));
                    $rgb = @imagecolorat($img_rsrc, $x, $y);
                    if ($rgb !== false) {
                        $r = ($rgb >> 16) & 0xFF; $g = ($rgb >> 8) & 0xFF; $b = $rgb & 0xFF;
                        $l = 0.2126*$r + 0.7152*$g + 0.0722*$b;
                        if ($l > 240) $white++;
                        $total++;
                    }
                }
                @imagedestroy($img_rsrc);
                if ($total > 0 && ($white / $total) > 0.8) {
                    $mostly_white = true;
                }
            }
        }
    }

    $row['file_exists'] = $exists;
    $row['mostly_white'] = $mostly_white;
    $row['full_path'] = $full_path;
    $row['public_url'] = UPLOAD_URL . 'banners/' . rawurlencode($img);
    $banners[] = $row;
}

usort($banners, function($a, $b){
    $va = !empty($a['file_exists']) ? 1 : 0;
    $vb = !empty($b['file_exists']) ? 1 : 0;
    return $vb - $va; 
});

$conn->close();
?>

<div class="row">

    <div class="col-md-3 mb-4">
        <div class="card">
            <div class="card-header">
                <i class="fas fa-filter"></i> الفلاتر
            </div>
            <div class="card-body">
                <form method="GET" action="" id="filtersForm">
                    <div class="mb-3">
                        <label class="form-label"><i class="fas fa-search"></i> البحث</label>
                        <input type="text" class="form-control" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="ابحث عن منتج...">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><i class="fas fa-folder"></i> القسم الرئيسي</label>
                        <select class="form-select" name="category" id="categorySelect" onchange="submitFormWithScroll()">
                            <option value="">جميع الأقسام</option>
                            <?php foreach ($categories as $cat): 
                                $icon = $cat['icon'] ?: 'folder';
                            ?>
                            <option value="<?php echo $cat['id']; ?>" <?php echo $selected_category == $cat['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat['name_ar']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label"><i class="fas fa-sort"></i> ترتيب حسب</label>
                            <select class="form-select" name="sort" onchange="this.form.submit()">
                                <option value="" <?php echo $selected_sort === '' ? 'selected' : ''; ?>>الافتراضي</option>
                                <option value="price_asc" <?php echo $selected_sort === 'price_asc' ? 'selected' : ''; ?>>السعر من الأقل إلى الأعلى</option>
                                <option value="price_desc" <?php echo $selected_sort === 'price_desc' ? 'selected' : ''; ?>>السعر من الأعلى إلى الأقل</option>
                                <option value="days_left_desc" <?php echo $selected_sort === 'days_left_desc' ? 'selected' : ''; ?>>الأيام المتبقية: من الأعلى إلى الأقل</option>
                            </select>
                    </div>
                    
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-search"></i> بحث
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-md-9" id="productsSection">

        <?php if (!empty($banners)): ?>
        <div class="carousel-wrapper" style="position: relative; max-width: 100%; margin: 0 auto; background: #1a1a1a; border-radius: 10px; overflow: hidden; box-shadow: 0 10px 30px rgba(220, 53, 69, 0.3); margin-bottom: 30px;">
            
            <!-- Slides -->
            <div class="carousel-slides" style="position: relative; width: 100%; height: 200px; overflow: hidden;">
                <?php foreach ($banners as $index => $banner): 
                    $image_url = UPLOAD_URL . 'banners/' . htmlspecialchars($banner['image']);
                ?>
                    <div class="carousel-slide" data-slide-id="<?php echo $banner['id']; ?>" style="
                        position: absolute;
                        width: 100%;
                        height: 100%;
                        opacity: 0;
                        transition: opacity 0.5s ease-in-out;
                        top: 0;
                        left: 0;
                    ">
                        <?php if (!empty($banner['seller_id'])): ?>
                            <a href="seller_products.php?seller_id=<?php echo $banner['seller_id']; ?>" style="display: block; width: 100%; height: 100%; text-decoration: none;">
                                <img src="<?php echo $image_url; ?>" alt="<?php echo htmlspecialchars($banner['title']); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                            </a>
                        <?php elseif (!empty($banner['link'])): ?>
                            <a href="<?php echo htmlspecialchars($banner['link']); ?>" style="display: block; width: 100%; height: 100%; text-decoration: none;">
                                <img src="<?php echo $image_url; ?>" alt="<?php echo htmlspecialchars($banner['title']); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                            </a>
                        <?php else: ?>
                            <img src="<?php echo $image_url; ?>" alt="<?php echo htmlspecialchars($banner['title']); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Navigation Buttons -->
            <?php if (count($banners) > 1): ?>
                <button class="carousel-btn carousel-prev" onclick="carousel.prev()" style="
                    position: absolute;
                    left: 20px;
                    top: 50%;
                    transform: translateY(-50%);
                    background: rgba(0,0,0,0.5);
                    color: white;
                    border: none;
                    padding: 15px 20px;
                    cursor: pointer;
                    border-radius: 5px;
                    font-size: 24px;
                    z-index: 10;
                    transition: background 0.3s;
                ">
                    &laquo;
                </button>

                <button class="carousel-btn carousel-next" onclick="carousel.next()" style="
                    position: absolute;
                    right: 20px;
                    top: 50%;
                    transform: translateY(-50%);
                    background: rgba(0,0,0,0.5);
                    color: white;
                    border: none;
                    padding: 15px 20px;
                    cursor: pointer;
                    border-radius: 5px;
                    font-size: 24px;
                    z-index: 10;
                    transition: background 0.3s;
                ">
                    &raquo;
                </button>

                <!-- Dots Indicators -->
                <div class="carousel-dots" style="
                    position: absolute;
                    bottom: 20px;
                    left: 50%;
                    transform: translateX(-50%);
                    display: flex;
                    gap: 10px;
                    z-index: 10;
                ">
                    <?php foreach ($banners as $index => $banner): ?>
                        <button class="carousel-dot" data-slide="<?php echo $index; ?>" onclick="carousel.goTo(<?php echo $index; ?>)" style="
                            width: 12px;
                            height: 12px;
                            border-radius: 50%;
                            border: none;
                            background: rgba(255,255,255,0.5);
                            cursor: pointer;
                            transition: background 0.3s;
                        "></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <script>
        const carousel = {
            slides: document.querySelectorAll('.carousel-slide'),
            dots: document.querySelectorAll('.carousel-dot'),
            currentIndex: 0,
            autoplayInterval: null,
            autoplayDelay: 5000,

            init: function() {
                if (this.slides.length === 0) return;
                this.show(0);
                this.startAutoplay();
                console.log('✓ Carousel initialized with ' + this.slides.length + ' banners');
            },

            show: function(index) {
                this.slides.forEach(slide => slide.style.opacity = '0');
                this.dots.forEach(dot => dot.style.background = 'rgba(255,255,255,0.5)');
                
                if (this.slides[index]) {
                    this.slides[index].style.opacity = '1';
                }
                if (this.dots[index]) {
                    this.dots[index].style.background = 'rgba(255,255,255,1)';
                }
                this.currentIndex = index;
            },

            next: function() {
                let nextIndex = (this.currentIndex + 1) % this.slides.length;
                this.show(nextIndex);
                this.resetAutoplay();
            },

            prev: function() {
                let prevIndex = (this.currentIndex - 1 + this.slides.length) % this.slides.length;
                this.show(prevIndex);
                this.resetAutoplay();
            },

            goTo: function(index) {
                this.show(index);
                this.resetAutoplay();
            },

            startAutoplay: function() {
                if (this.slides.length <= 1) return;
                this.autoplayInterval = setInterval(() => {
                    this.next();
                }, this.autoplayDelay);
            },

            resetAutoplay: function() {
                clearInterval(this.autoplayInterval);
                this.startAutoplay();
            }
        };

        document.addEventListener('DOMContentLoaded', function() {
            carousel.init();
        });
        </script>

        <?php endif; ?>

        <h2 class="mb-4 section-header">
            <i class="fas fa-shopping-bag"></i> المنتجات
        </h2>
        
        <?php if (empty($products)): ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle"></i> لا توجد منتجات متاحة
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
                        <p class="text-muted small">البائع: <?php echo htmlspecialchars($product['first_name'] . ' ' . $product['last_name']); ?></p>
                        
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
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
function submitFormWithScroll() {
    localStorage.setItem('scrollToProducts', 'true');
    var f = document.getElementById('filtersForm');
    if (f) f.submit(); else document.querySelector('form').submit();
}

document.addEventListener('DOMContentLoaded', function() {
    if (localStorage.getItem('scrollToProducts') === 'true') {
        localStorage.removeItem('scrollToProducts');
        setTimeout(function() {
            const productsSection = document.getElementById('productsSection');
            if (productsSection) {
                productsSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }, 100);
    }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>


