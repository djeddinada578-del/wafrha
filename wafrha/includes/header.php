<?php
if (!headers_sent()) {
    header('Content-Type: text/html; charset=utf-8');
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? $page_title . ' - ' : ''; ?><?php echo SITE_NAME; ?></title>
    <link href="<?php echo SITE_URL; ?>/assets/libs/font-awesome.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo SITE_URL; ?>/assets/libs/bootstrap.min.css">
    <link rel="stylesheet" href="<?php echo SITE_URL; ?>/assets/css/style.css">
    <style>
        :root {
            --primary-color: #1a9e6e;
            --secondary-color: #000000;
            --accent-color: #157a55;
            --hover-color: #0f5e40;
            --accent-black: #1a1a1a;
            /* Dark theme colors for cards and text (fallback) */
            --card-bg: #1a1a1a;
            --border-color: #444;
            --border-color-primary: #1a9e6e;
            --text-light: #e0e0e0;
            --text-muted: #999;
            --accent-red: #a02a37;
        }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #000000;
            color: #ffffff;
        }
        .logo {
            font-size: 28px;
            font-weight: bold;
            color: var(--primary-color);
            text-decoration: none;
        }
        .navbar {
            background: linear-gradient(135deg, var(--secondary-color) 0%, var(--accent-black) 100%);
            box-shadow: 0 2px 10px rgba(0,0,0,0.3);
            border-bottom: 3px solid var(--primary-color);
        }
        .navbar-brand {
            color: white !important;
        }
        .navbar-brand:hover {
            color: var(--primary-color) !important;
        }
        .nav-link {
            color: rgba(255,255,255,0.9) !important;
            transition: all 0.3s;
        }
        .nav-link:hover {
            color: var(--primary-color) !important;
            transform: translateY(-2px);
        }
        .banner-section {
            margin: 20px 0;
            border-radius: 10px;
            overflow: hidden;
            border: 2px solid var(--secondary-color);
            background: #1a1a1a;
        }
        .carousel {
            position: relative;
        }
        .carousel-inner {
            position: relative;
            width: 100%;
        }
        .carousel-item {
            display: none;
            position: relative;
            width: 100%;
        }
        .carousel-item.active {
            display: block !important;
        }
        .banner-img {
            width: 100%;
            height: 450px;
            object-fit: cover;
            display: block;
        }
        .category-card {
            transition: transform 0.3s, box-shadow 0.3s;
            border: 2px solid var(--secondary-color);
            border-radius: 10px;
            overflow: hidden;
            background: white;
        }
        .category-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(220, 53, 69, 0.3);
            border-color: var(--primary-color);
        }
        .category-icon {
            font-size: 4rem;
            color: var(--primary-color);
            margin-bottom: 15px;
            transition: transform 0.3s;
        }
        .category-card:hover .category-icon {
            transform: scale(1.1);
            color: var(--accent-red);
        }
        .category-title {
            color: var(--secondary-color);
            font-weight: bold;
            margin-bottom: 10px;
        }
        .btn-primary {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
            color: white;
        }
        .btn-primary:hover {
            background-color: var(--accent-red);
            border-color: var(--accent-red);
        }
        .btn-outline-primary {
            border-color: var(--primary-color);
            color: var(--primary-color);
        }
        .btn-outline-primary:hover {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
            color: white;
        }
        .product-card {
            border: 1px solid #ddd;
            border-radius: 10px;
            overflow: hidden;
            transition: transform 0.3s, box-shadow 0.3s;
            height: 100%;
            background: white;
        }
        .product-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(220, 53, 69, 0.2);
            border-color: var(--primary-color);
        }
        .product-img {
            height: 200px;
            object-fit: cover;
        }
        .text-primary {
            color: var(--primary-color) !important;
        }
        .badge-primary {
            background-color: var(--primary-color);
        }
        .footer {
            background: linear-gradient(135deg, var(--secondary-color) 0%, var(--accent-black) 100%);
            color: white;
            padding: 40px 0;
            margin-top: 50px;
            border-top: 3px solid var(--primary-color);
        }
        .footer a {
            color: var(--primary-color);
        }
        .footer a:hover {
            color: white;
        }
        h2, h3, h4, h5 {
            color: var(--secondary-color);
        }
        .card-header {
            background-color: var(--secondary-color);
            color: white;
            border-bottom: 2px solid var(--primary-color);
        }
        .alert-info {
            border-left: 4px solid var(--primary-color);
        }
        .subcategory-badge {
            display: inline-block;
            padding: 5px 15px;
            margin: 5px;
            background-color: var(--secondary-color);
            color: white;
            border-radius: 20px;
            font-size: 0.9rem;
            transition: all 0.3s;
        }
        .subcategory-badge:hover {
            background-color: var(--primary-color);
            transform: scale(1.05);
        }
        .subcategory-icon {
            margin-left: 5px;
            color: var(--primary-color);
        }
        .btn-danger {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }
        .btn-danger:hover {
            background-color: var(--accent-red);
            border-color: var(--accent-red);
        }
        .btn-success {
            background-color: #28a745;
            border-color: #28a745;
        }
        .btn-success:hover {
            background-color: #218838;
            border-color: #1e7e34;
        }
        .text-danger {
            color: var(--primary-color) !important;
        }
        .border-primary {
            border-color: var(--primary-color) !important;
        }
        .bg-primary {
            background-color: var(--primary-color) !important;
        }
        .bg-dark {
            background-color: var(--secondary-color) !important;
        }
        .cart-dropdown {
            max-height: 500px;
            overflow-y: auto;
            background: var(--card-bg) !important;
            border: 2px solid var(--border-color) !important;
            box-shadow: 0 10px 30px rgba(220, 53, 69, 0.3) !important;
            border-radius: 10px !important;
            padding: 0 !important;
        }
        .cart-dropdown .cart-item {
            transition: all 0.3s ease;
            border-bottom: 1px solid var(--border-color);
            background: var(--card-bg);
        }
        .cart-dropdown .cart-item:hover {
            background: var(--secondary-color);
            transform: translateX(-3px);
            border-right: 3px solid var(--primary-color);
        }
        .cart-qty-input {
            text-align: center;
            background: var(--card-bg);
            border: 2px solid var(--border-color);
            color: var(--text-light);
            border-radius: 5px;
        }
        .cart-qty-input:focus {
            border-color: var(--accent-color);
            box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.25);
        }
        .dropdown-menu {
            background: var(--card-bg) !important;
            border: 2px solid var(--border-color) !important;
            box-shadow: 0 10px 30px rgba(220, 53, 69, 0.3) !important;
        }
        .dropdown-item {
            color: var(--text-light) !important;
            transition: all 0.3s;
        }
        .dropdown-item:hover {
            background-color: var(--primary-color) !important;
            color: white !important;
        }
        .dropdown-item i {
            margin-left: 8px;
            color: var(--primary-color);
        }
        .dropdown-item:hover i {
            color: white;
        }
        .dropdown-divider {
            border-color: var(--border-color) !important;
        }
        .dropdown-item-text {
            color: var(--text-muted);
        }
        .cart-dropdown .bg-light {
            background: var(--secondary-color) !important;
            border-top: 2px solid var(--border-color);
        }
        .cart-dropdown h6 {
            color: var(--text-light) !important;
        }
        .cart-dropdown .text-primary {
            color: var(--primary-color) !important;
        }
        .cart-dropdown .text-muted {
            color: var(--text-muted) !important;
        }
    </style>
</head>
<body class="dark-theme">
    <nav class="navbar navbar-expand-md navbar-dark">
        <div class="container">
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo SITE_URL; ?>/index.php">
                            <i class="fas fa-home"></i> الرئيسية
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo SITE_URL; ?>/products.php">
                            <i class="fas fa-shopping-bag"></i> المنتجات
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo SITE_URL; ?>/favorites.php">
                            <i class="fas fa-heart"></i> قائمة المفضلة
                        </a>
                    </li>
                    <?php 
                    $cart_count = 0;
                    $cart_items = [];
                    $cart_total = 0;
                    if (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
                        $cart_items = $_SESSION['cart'];
                        $cart_count = count($cart_items);
                        foreach ($cart_items as $item) {
                            $cart_total += $item['price'] * $item['quantity'];
                        }
                    }
                    ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link position-relative dropdown-toggle" href="#" id="cartDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fas fa-shopping-cart"></i> سلة المشتريات
                            <?php if ($cart_count > 0): ?>
                                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size: 0.7rem;">
                                    <?php echo $cart_count; ?>
                                </span>
                            <?php endif; ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end cart-dropdown" aria-labelledby="cartDropdown" style="min-width: 350px; max-width: 400px;">
                            <?php if (empty($cart_items)): ?>
                                <li class="dropdown-item-text text-center py-3">
                                    <i class="fas fa-shopping-cart fa-2x text-muted mb-2"></i>
                                    <p class="mb-0">السلة فارغة</p>
                                </li>
                            <?php else: ?>
                                <li class="px-3 py-3" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--accent-color) 100%); border-bottom: 2px solid var(--accent-color);">
                                    <h6 class="mb-0" style="color: white; font-weight: bold;">
                                        <i class="fas fa-shopping-bag"></i> سلة المشتريات
                                    </h6>
                                </li>
                                <?php foreach ($cart_items as $product_id => $item): 
                                    $item_subtotal = $item['price'] * $item['quantity'];
                                    $img_src = isset($item['image']) ? $item['image'] : '';
                                    if (!empty($img_src) && !preg_match('/^https?:\/\//i', $img_src)) {
                                        $img_src = UPLOAD_URL . 'products/' . $img_src;
                                    } elseif (empty($img_src)) {
                                        $img_src = UPLOAD_URL . 'products/placeholder.png';
                                    }
                                ?>
                                <li class="px-3 py-3 border-bottom cart-item" data-product-id="<?php echo $product_id; ?>" style="border-color: var(--border-color);">
                                    <div class="d-flex align-items-start">
                                        <img src="<?php echo htmlspecialchars($img_src); ?>" 
                                             alt="<?php echo htmlspecialchars($item['name']); ?>" 
                                             class="rounded me-3" 
                                             style="width: 60px; height: 60px; object-fit: cover; border: 2px solid var(--border-color);">
                                        <div class="flex-grow-1">
                                            <h6 class="mb-2" style="font-size: 0.95rem; color: var(--text-light); font-weight: bold;">
                                                <?php echo htmlspecialchars($item['name']); ?>
                                            </h6>
                                            <p class="mb-2" style="font-size: 0.85rem; color: var(--text-muted);">
                                                <span style="color: var(--primary-color); font-weight: bold;">
                                                    <?php echo number_format($item['price'], 2); ?> دج
                                                </span> × 
                                                <input type="number" 
                                                       class="form-control form-control-sm d-inline-block cart-qty-input" 
                                                       value="<?php echo $item['quantity']; ?>" 
                                                       min="1" 
                                                       data-product-id="<?php echo $product_id; ?>"
                                                       data-price="<?php echo $item['price']; ?>"
                                                       style="width: 65px; display: inline-block; margin: 0 5px;">
                                            </p>
                                            <div class="d-flex justify-content-between align-items-center">
                                                <span class="text-primary fw-bold item-subtotal" data-product-id="<?php echo $product_id; ?>" style="color: var(--primary-color); font-size: 1rem;">
                                                    <?php echo number_format($item_subtotal, 2); ?> دج
                                                </span>
                                                <button class="btn btn-sm" 
                                                        onclick="confirmDeleteItem(<?php echo $product_id; ?>, '<?php echo htmlspecialchars(addslashes($item['name'])); ?>')"
                                                        title="حذف المنتج"
                                                        style="background: var(--primary-color); border-color: var(--primary-color); color: white; padding: 5px 10px;">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </li>
                                <?php endforeach; ?>
                                <li class="px-3 py-3" style="background: var(--secondary-color); border-top: 2px solid var(--border-color);">
                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <strong style="color: var(--text-light); font-size: 1.1rem;">
                                            <i class="fas fa-calculator"></i> المجموع:
                                        </strong>
                                        <strong class="cart-total" style="color: var(--primary-color); font-size: 1.3rem; font-weight: bold;">
                                            <?php echo number_format($cart_total, 2); ?> دج
                                        </strong>
                                    </div>
                                    <a href="<?php echo SITE_URL; ?>/cart.php" 
                                       class="btn btn-sm w-100"
                                       style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--accent-color) 100%); border: none; color: white; font-weight: bold; padding: 10px; border-radius: 5px; transition: all 0.3s;"
                                       onmouseover="this.style.transform='translateY(-2px)'; this.style.boxShadow='0 5px 15px rgba(220, 53, 69, 0.4)';"
                                       onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='none';">
                                        <i class="fas fa-shopping-cart"></i> عرض السلة الكاملة
                                    </a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo SITE_URL; ?>/cart.php">
                            <i class="fas fa-shopping-bag"></i> صفحة السلة
                        </a>
                    </li>
                    <li class="nav-item">
                        <button class="btn nav-link theme-toggle" id="themeToggle" title="تبديل الوضع">
                            <i class="fas fa-moon" id="themeIcon"></i> <span id="themeText">الوضع الداكن</span>
                        </button>
                    </li>
                    <?php if (isLoggedIn()): ?>
                        <?php if (isSeller()): ?>
                            <li class="nav-item">
                                <a class="nav-link" href="<?php echo SITE_URL; ?>/seller/notifications.php">
                                    <i class="fas fa-bell"></i> الإشعارات
                                    <?php 
                                    $unread_conn = getDBConnection();
                                    $unread_stmt = $unread_conn->prepare("SELECT COUNT(*) as cnt FROM notifications WHERE seller_id = ? AND is_read = 0");
                                    $session_user_id = $_SESSION['user_id'];
                                    $unread_stmt->bind_param("i", $session_user_id);
                                    $unread_stmt->execute();
                                    $unread_count = $unread_stmt->get_result()->fetch_assoc()['cnt'];
                                    $unread_stmt->close();
                                    $unread_conn->close();
                                    if ($unread_count > 0): 
                                    ?>
                                        <span class="badge bg-danger ms-2"><?php echo $unread_count; ?></span>
                                    <?php endif; ?>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" href="<?php echo SITE_URL; ?>/seller/dashboard.php">
                                    <i class="fas fa-store-alt"></i> لوحة البائع
                                </a>
                            </li>
                        <?php elseif (isBuyer()): ?>
                            <li class="nav-item">
                                <a class="nav-link" href="<?php echo SITE_URL; ?>/buyer_notifications.php">
                                    <i class="fas fa-bell"></i> الإشعارات
                                    <?php 
                                    $buyer_unread_conn = getDBConnection();
                                    $buyer_stmt = $buyer_unread_conn->prepare("SELECT COUNT(*) as cnt FROM buyer_notifications WHERE buyer_id = ? AND is_read = 0");
                                    $session_buyer_id = $_SESSION['user_id'];
                                    $buyer_stmt->bind_param("i", $session_buyer_id);
                                    $buyer_stmt->execute();
                                    $buyer_unread_count = $buyer_stmt->get_result()->fetch_assoc()['cnt'];
                                    $buyer_stmt->close();
                                    $buyer_unread_conn->close();
                                    if ($buyer_unread_count > 0): 
                                    ?>
                                        <span class="badge bg-danger ms-2"><?php echo $buyer_unread_count; ?></span>
                                    <?php endif; ?>
                                </a>
                            </li>
                        <?php endif; ?>
                        <?php if (isAdmin()): ?>
                            <li class="nav-item">
                                <a class="nav-link" href="<?php echo SITE_URL; ?>/admin/dashboard.php">
                                    <i class="fas fa-cog"></i> لوحة التحكم
                                </a>
                            </li>
                        <?php endif; ?>
                        <li class="nav-item">
                            <a class="nav-link" href="<?php echo SITE_URL; ?>/profile.php">
                                <i class="fas fa-user"></i> الملف الشخصي
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="<?php echo SITE_URL; ?>/auth/logout.php">
                                <i class="fas fa-sign-out-alt"></i> تسجيل الخروج
                            </a>
                        </li>
                    <?php else: ?>
                        <li class="nav-item">
                            <a class="nav-link" href="<?php echo SITE_URL; ?>/auth/login.php">
                                <i class="fas fa-sign-in-alt"></i> تسجيل الدخول
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="<?php echo SITE_URL; ?>/auth/register.php">
                                <i class="fas fa-user-plus"></i> إنشاء حساب
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
            <a class="navbar-brand logo ms-auto" href="<?php echo SITE_URL; ?>/index.php">
                <i class="fas fa-store"></i> Wafrha.dz
            </a>
        </div>
    </nav>
    <div class="container mt-4">

