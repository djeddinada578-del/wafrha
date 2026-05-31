<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


define('SITE_NAME', 'Wafrha.dz');
define('BASE_URL', 'http://' . $_SERVER['HTTP_HOST'] . '/wafrha/');
define('SITE_URL', BASE_URL);
define('UPLOAD_DIR', __DIR__ . '/../uploads/');
define('UPLOAD_URL', SITE_URL . '/uploads/');

define('MIN_ORDER_AMOUNT', 1500);


define('GOOGLE_CLIENT_ID', 'YOUR_GOOGLE_CLIENT_ID');
define('GOOGLE_CLIENT_SECRET', 'YOUR_GOOGLE_CLIENT_SECRET');
define('GOOGLE_REDIRECT_URI', SITE_URL . '/auth/google_callback.php');


require_once __DIR__ . '/database.php';


function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function getUserRole() {
    return $_SESSION['user_role'] ?? 'guest';
}

function isAdmin() {
    return getUserRole() === 'admin';
}

function isSeller() {
    return getUserRole() === 'seller';
}

function isBuyer() {
    return getUserRole() === 'buyer';
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ' . SITE_URL . '/auth/login.php');
        exit;
    }
}

function requireAdmin() {
    requireLogin();
    if (!isAdmin()) {
        header('Location: ' . SITE_URL . '/index.php');
        exit;
    }
}

function requireSeller() {
    requireLogin();
    if (!isSeller()) {
        header('Location: ' . SITE_URL . '/index.php');
        exit;
    }
}


function expirePendingOrders() {
    $conn = getDBConnection();
    
    $res = $conn->query("SELECT id, product_id, quantity FROM orders WHERE status = 'pending' AND expires_at <= NOW()");
    if ($res && $res->num_rows > 0) {
        while ($row = $res->fetch_assoc()) {
            $order_id = intval($row['id']);
            $product_id = intval($row['product_id']);
            $qty = intval($row['quantity']);

            
            $u = $conn->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
            if ($u) {
                $u->bind_param('ii', $qty, $product_id);
                $u->execute();
                $u->close();
            }

            
            $c = $conn->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ?");
            if ($c) {
                $c->bind_param('i', $order_id);
                $c->execute();
                $c->close();
            }
        }
    }
    $conn->close();
}


function getSmartRecommendations($userId = null, $contextProductId = null, $limit = 6) {
    $conn = getDBConnection();
    
    
    $limit = min($limit, 6);
    $limit = max($limit, 4);

    $products = [];

    
    if ($contextProductId) {
        $pstmt = $conn->prepare("SELECT category_id FROM products WHERE id = ? LIMIT 1");
        if ($pstmt) {
            $pstmt->bind_param('i', $contextProductId);
            $pstmt->execute();
            $prow = $pstmt->get_result()->fetch_assoc();
            
            if ($prow && !empty($prow['category_id'])) {
                $category_id = intval($prow['category_id']);
                
                
                
                $sql = "SELECT p.id, p.name, p.image, p.price, p.expiry_date,
                        (SELECT COUNT(*) FROM orders WHERE product_id = p.id) as purchase_count,
                        (SELECT AVG(rating) FROM ratings WHERE product_id = p.id) as avg_rating
                        FROM products p
                        WHERE p.category_id = ? 
                        AND p.id != ? 
                        AND p.status = 'active'
                        AND (p.expiry_date IS NULL OR p.expiry_date > CURDATE())
                        ORDER BY 
                            IF(p.expiry_date IS NULL, 1, 0),
                            p.expiry_date ASC,
                            purchase_count DESC,
                            p.created_at DESC
                        LIMIT ?";
                
                $stmt = $conn->prepare($sql);
                if ($stmt) {
                    $stmt->bind_param('iii', $category_id, $contextProductId, $limit);
                    $stmt->execute();
                    $products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    $stmt->close();
                }
            }
            $pstmt->close();
        }
    } else {
        
        $sql = "SELECT p.id, p.name, p.image, p.price, p.expiry_date,
                (SELECT COUNT(*) FROM orders WHERE product_id = p.id) as purchase_count,
                (SELECT AVG(rating) FROM ratings WHERE product_id = p.id) as avg_rating
                FROM products p
                WHERE p.status = 'active'
                AND (p.expiry_date IS NULL OR p.expiry_date > CURDATE())
                ORDER BY 
                    IF(p.expiry_date IS NULL, 1, 0),
                    p.expiry_date ASC,
                    purchase_count DESC,
                    p.created_at DESC
                LIMIT ?";
        
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param('i', $limit);
            $stmt->execute();
            $products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
    }

    $conn->close();
    return $products;
}


if (!file_exists(UPLOAD_DIR)) {
    mkdir(UPLOAD_DIR, 0777, true);
    mkdir(UPLOAD_DIR . 'products/', 0777, true);
    mkdir(UPLOAD_DIR . 'banners/', 0777, true);
    mkdir(UPLOAD_DIR . 'users/', 0777, true);
}
?>
