<?php
require_once __DIR__ . '/config/config.php';

$page_title = 'الرئيسية';
include __DIR__ . '/includes/header.php';

$conn = getDBConnection();

$result = $conn->query("SELECT * FROM categories WHERE parent_id IS NULL ORDER BY id");
$categories = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

$category_ids = array_column($categories, 'id');
$subcategories_map = [];
if (!empty($category_ids)) {
    $ids_str = implode(',', $category_ids);
    $result = $conn->query("SELECT * FROM categories WHERE parent_id IN ($ids_str) ORDER BY parent_id, name_ar");
    $subcategories = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    foreach ($subcategories as $subcat) {
        $subcategories_map[$subcat['parent_id']][] = $subcat;
    }
}

$result = $conn->query("SELECT p.*, u.first_name, u.last_name, c.name_ar as category_name, c.icon as category_icon,
    (SELECT AVG(rating) FROM ratings WHERE product_id = p.id) as avg_rating,
    (SELECT COUNT(*) FROM ratings WHERE product_id = p.id) as rating_count
    FROM products p 
    JOIN users u ON p.seller_id = u.id 
    JOIN categories c ON p.category_id = c.id 
    WHERE p.status = 'active' 
    ORDER BY p.created_at DESC 
    LIMIT 8");
$products = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

$conn->close();
?>

<!-- Banners removed from homepage. Banners are now displayed on the products page above the product list. -->

<!-- Hero Section -->
<div class="hero-section mb-5 text-center py-5" style="background: linear-gradient(135deg, rgba(220, 53, 69, 0.1) 0%, rgba(0, 0, 0, 0.3) 100%); border: 2px solid var(--border-color); border-radius: 15px; padding: 40px;">
    <h1 class="display-4 mb-3" style="color: var(--text-light); font-weight: bold;">
        <i class="fas fa-store" style="color: var(--primary-color);"></i> مرحباً بك في Wafrha.dz
    </h1>
    <p class="lead mb-4" style="color: var(--text-muted); font-size: 1.2rem;">
        وفر بذكاء، لا تدعها تذهب هباءً<br>
        Save Smart, Don't Let It Go to Waste
    </p>
    <p class="mb-4" style="color: var(--text-muted); font-size: 1rem;">
        اكتشف أفضل العروض على المنتجات القريبة من تاريخ الانتهاء ووفر المال مع تقليل هدر المنتجات
    </p>
    <a href="products.php" class="btn btn-primary btn-lg px-5">
        <i class="fas fa-shopping-bag"></i> تصفح المنتجات
    </a>
</div>

<!-- كيف يعمل الموقع Section -->
<div class="row mb-5">
    <div class="col-12">
        <h2 class="mb-4 section-header text-center">
            <i class="fas fa-question-circle"></i> كيف يعمل الموقع
        </h2>
    </div>
    <div class="col-md-4 mb-4">
        <div class="card h-100 text-center" style="border: 2px solid var(--primary-color); border-radius: 15px; transition: transform 0.3s;">
            <div class="card-body p-4">
                <div style="width: 70px; height: 70px; background-color: var(--primary-color); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 20px; font-size: 30px; color: white;">
                    <i class="fas fa-search"></i>
                </div>
                <h4 class="card-title mb-3">تصفح المنتجات</h4>
                <p class="text-muted">استكشف مجموعة واسعة من المنتجات الغذائية والمؤسسات المنزلية القريبة من تاريخ الانتهاء بأسعار مخفضة</p>
            </div>
        </div>
    </div>
    <div class="col-md-4 mb-4">
        <div class="card h-100 text-center" style="border: 2px solid var(--primary-color); border-radius: 15px; transition: transform 0.3s;">
            <div class="card-body p-4">
                <div style="width: 70px; height: 70px; background-color: var(--primary-color); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 20px; font-size: 30px; color: white;">
                    <i class="fas fa-shopping-cart"></i>
                </div>
                <h4 class="card-title mb-3">أضف إلى السلة</h4>
                <p class="text-muted">اختر المنتجات التي تريدها وأضفها إلى سلة التسوق. الخصومات تطبق تلقائياً حسب قرب تاريخ الانتهاء</p>
            </div>
        </div>
    </div>
    <div class="col-md-4 mb-4">
        <div class="card h-100 text-center" style="border: 2px solid var(--primary-color); border-radius: 15px; transition: transform 0.3s;">
            <div class="card-body p-4">
                <div style="width: 70px; height: 70px; background-color: var(--primary-color); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 20px; font-size: 30px; color: white;">
                    <i class="fas fa-truck"></i>
                </div>
                <h4 class="card-title mb-3">احصل على طلبك</h4>
                <p class="text-muted">أكمل عملية الشراء واحصل على منتجاتك بأسعار مميزة مع المساهمة في تقليل هدر المنتجات</p>
            </div>
        </div>
    </div>
</div>

<!-- لماذا Wafrha.dz Section -->
<div class="row mb-5">
    <div class="col-12">
            <h2 class="mb-4 section-header text-center">
            لماذا Wafrha.dz?
        </h2>
    </div>
    <div class="col-md-3 mb-4">
        <div class="card h-100 text-center" style="border: none; background-color: rgba(220, 53, 69, 0.1); border-radius: 15px;">
            <div class="card-body">
                <div style="font-size: 40px; margin-bottom: 15px; color: var(--primary-color);">
                    <i class="fas fa-clock"></i>
                </div>
                <h5 class="card-title mb-2">تحديثات فورية</h5>
                <p class="text-muted small">المنتجات المنتهية الصلاحية تزال تلقائياً من الموقع</p>
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-4">
        <div class="card h-100 text-center" style="border: none; background-color: rgba(40, 167, 69, 0.1); border-radius: 15px;">
            <div class="card-body">
                <div style="font-size: 40px; margin-bottom: 15px; color: var(--primary-color);">
                    <i class="fas fa-shield-alt"></i>
                </div>
                <h5 class="card-title mb-2">منتجات آمنة</h5>
                <p class="text-muted small">نبيع فقط المنتجات القريبة من الانتهاء وليس المنتهية الصلاحية</p>
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-4">
        <div class="card h-100 text-center" style="border: none; background-color: rgba(23, 162, 184, 0.1); border-radius: 15px;">
            <div class="card-body">
                <div style="font-size: 40px; margin-bottom: 15px; color: var(--primary-color);">
                    <i class="fas fa-leaf"></i>
                </div>
                <h5 class="card-title mb-2">حماية البيئة</h5>
                <p class="text-muted small">ساهم في تقليل هدر المنتجات وحماية البيئة</p>
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-4">
        <div class="card h-100 text-center" style="border: none; background-color: rgba(255, 193, 7, 0.1); border-radius: 15px;">
            <div class="card-body">
                <div style="font-size: 40px; margin-bottom: 15px; color: var(--primary-color);">
                    <i class="fas fa-tag"></i>
                </div>
                <h5 class="card-title mb-2">أسعار ممتازة</h5>
                <p class="text-muted small">خصومات تلقائية تصل إلى 50% على المنتجات القريبة من الانتهاء</p>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>

<?php

