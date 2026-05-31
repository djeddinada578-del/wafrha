<?php

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'wafrha_db');

function getDBConnection() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }
    
    $conn->set_charset("utf8mb4");
    $conn->query("SET NAMES utf8mb4");
    $conn->query("SET CHARACTER SET utf8mb4");
    $conn->query("SET CHARACTER_SET_RESULTS utf8mb4");
    return $conn;
}

function initDatabase() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS);
    
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }
    
    $conn->query("CREATE DATABASE IF NOT EXISTS " . DB_NAME . " CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $conn->close();
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    if ($conn->connect_error) {
        die("Connection to database failed: " . $conn->connect_error);
    }
    
    $conn->set_charset("utf8mb4");
    $conn->query("SET NAMES utf8mb4");
    
    
    $conn->query("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        first_name VARCHAR(100) NOT NULL,
        last_name VARCHAR(100) NOT NULL,
        email VARCHAR(255) UNIQUE NOT NULL,
        phone VARCHAR(20),
        birth_date DATE,
        city VARCHAR(100),
        password VARCHAR(255),
        google_id VARCHAR(255),
        role ENUM('guest', 'buyer', 'seller', 'admin') DEFAULT 'buyer',
        seller_verified TINYINT(1) DEFAULT 0,
        store_name VARCHAR(255) DEFAULT NULL,
        store_description TEXT DEFAULT NULL,
        business_address VARCHAR(500) DEFAULT NULL,
        seller_status ENUM('active', 'inactive', 'suspended') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_email (email),
        INDEX idx_google_id (google_id),
        INDEX idx_role (role),
        INDEX idx_seller_status (seller_status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    
    $conn->query("CREATE TABLE IF NOT EXISTS categories (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name_ar VARCHAR(100) NOT NULL,
        name_en VARCHAR(100) NOT NULL,
        parent_id INT DEFAULT NULL,
        icon VARCHAR(50),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE CASCADE,
        UNIQUE KEY unique_category (name_ar, parent_id),
        INDEX idx_parent (parent_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    
    $conn->query("CREATE TABLE IF NOT EXISTS products (
        id INT AUTO_INCREMENT PRIMARY KEY,
        seller_id INT NOT NULL,
        category_id INT NOT NULL,
        name VARCHAR(255) NOT NULL,
        description TEXT,
        price DECIMAL(10,2) NOT NULL,
        original_price DECIMAL(10,2) NULL,
        discount_amount DECIMAL(10,2) NULL,
        expiry_date DATE NULL,
        quantity INT DEFAULT 0,
        image VARCHAR(255),
        status ENUM('active', 'inactive', 'sold') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE,
        INDEX idx_seller (seller_id),
        INDEX idx_category (category_id),
        INDEX idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    
    $conn->query("CREATE TABLE IF NOT EXISTS orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        buyer_id INT NOT NULL,
        seller_id INT NOT NULL,
        product_id INT NOT NULL,
        quantity INT NOT NULL,
        total_price DECIMAL(10,2) NOT NULL,
        status ENUM('pending', 'confirmed', 'shipped', 'in_transit', 'delivered', 'cancelled', 'rejected') DEFAULT 'pending',
        rejection_reason TEXT,
        shipping_city VARCHAR(100),
        shipping_district VARCHAR(100),
        shipping_street VARCHAR(255),
        shipping_building_number VARCHAR(50),
        shipping_postal_code VARCHAR(20),
        shipping_notes TEXT,
        payment_method VARCHAR(50),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        confirmed_at TIMESTAMP NULL,
        rejected_at TIMESTAMP NULL,
        FOREIGN KEY (buyer_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
        INDEX idx_buyer (buyer_id),
        INDEX idx_seller (seller_id),
        INDEX idx_status (status),
        INDEX idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    
    try {
        $conn->query("ALTER TABLE orders ADD COLUMN rejection_reason TEXT");
    } catch (Exception $e) {}
    try {
        $conn->query("ALTER TABLE orders ADD COLUMN shipping_city VARCHAR(100)");
    } catch (Exception $e) {}
    try {
        $conn->query("ALTER TABLE orders ADD COLUMN shipping_district VARCHAR(100)");
    } catch (Exception $e) {}
    try {
        $conn->query("ALTER TABLE orders ADD COLUMN shipping_street VARCHAR(255)");
    } catch (Exception $e) {}
    try {
        $conn->query("ALTER TABLE orders ADD COLUMN shipping_building_number VARCHAR(50)");
    } catch (Exception $e) {}
    try {
        $conn->query("ALTER TABLE orders ADD COLUMN shipping_postal_code VARCHAR(20)");
    } catch (Exception $e) {}
    try {
        $conn->query("ALTER TABLE orders ADD COLUMN shipping_notes TEXT");
    } catch (Exception $e) {}
    try {
        $conn->query("ALTER TABLE orders ADD COLUMN payment_method VARCHAR(50)");
    } catch (Exception $e) {}
    try {
        $conn->query("ALTER TABLE orders ADD COLUMN confirmed_at TIMESTAMP NULL");
    } catch (Exception $e) {}
    try {
        $conn->query("ALTER TABLE orders ADD COLUMN rejected_at TIMESTAMP NULL");
    } catch (Exception $e) {}
    try {
        $conn->query("ALTER TABLE orders ADD COLUMN discount_applied DECIMAL(10,2) DEFAULT 0");
    } catch (Exception $e) {}
    try {
        $conn->query("ALTER TABLE orders ADD COLUMN points_earned INT DEFAULT 0");
    } catch (Exception $e) {}
    try {
        $conn->query("ALTER TABLE orders ADD COLUMN shipped_at TIMESTAMP NULL");
    } catch (Exception $e) {}
    try {
        $conn->query("ALTER TABLE orders ADD COLUMN wilaya_code INT");
    } catch (Exception $e) {}
    try {
        $conn->query("ALTER TABLE orders ADD COLUMN wilaya_name VARCHAR(100)");
    } catch (Exception $e) {}
    try {
        $conn->query("ALTER TABLE orders ADD COLUMN delivery_fee DECIMAL(10,2)");
    } catch (Exception $e) {}
    
    
    $conn->query("CREATE TABLE IF NOT EXISTS ratings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        buyer_id INT NOT NULL,
        product_id INT NOT NULL,
        order_id INT,
        rating INT NOT NULL CHECK (rating >= 1 AND rating <= 5),
        comment TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (buyer_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
        FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL,
        INDEX idx_product (product_id),
        INDEX idx_buyer_product (buyer_id, product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    
    try {
        $conn->query("ALTER TABLE ratings DROP INDEX unique_rating");
    } catch (Exception $e) {
        
    }

    
    $conn->query("CREATE TABLE IF NOT EXISTS rating_replies (
        id INT AUTO_INCREMENT PRIMARY KEY,
        rating_id INT NOT NULL,
        seller_id INT NOT NULL,
        reply TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (rating_id) REFERENCES ratings(id) ON DELETE CASCADE,
        FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE CASCADE,
        UNIQUE KEY unique_reply (rating_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    
    $conn->query("CREATE TABLE IF NOT EXISTS review_votes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        review_id INT NOT NULL,
        user_id INT NOT NULL,
        is_helpful TINYINT(1) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY ux_review_user (review_id, user_id),
        FOREIGN KEY (review_id) REFERENCES ratings(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    
    $conn->query("CREATE TABLE IF NOT EXISTS product_questions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        product_id INT NOT NULL,
        user_id INT DEFAULT NULL,
        guest_name VARCHAR(255) DEFAULT NULL,
        question TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_product (product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS question_answers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        question_id INT NOT NULL,
        user_id INT NOT NULL,
        answer TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (question_id) REFERENCES product_questions(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        INDEX idx_question (question_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    
    $conn->query("CREATE TABLE IF NOT EXISTS banners (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255),
        image VARCHAR(255) NOT NULL,
        link VARCHAR(500),
        product_id INT,
        status ENUM('active', 'inactive') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL,
        INDEX idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    
    $conn->query("DELETE c1 FROM categories c1
        INNER JOIN categories c2 
        WHERE c1.id > c2.id 
        AND c1.name_ar = c2.name_ar 
        AND (c1.parent_id = c2.parent_id OR (c1.parent_id IS NULL AND c2.parent_id IS NULL))");

    
    $result = $conn->query("SHOW INDEX FROM categories WHERE Key_name = 'unique_category'");
    if ($result->num_rows == 0) {
        $conn->query("ALTER TABLE categories ADD UNIQUE KEY unique_category (name_ar, parent_id)");
    }
    
    
    
    $conn->query("CREATE TABLE IF NOT EXISTS brands (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    
    try {
        $conn->query("ALTER TABLE products ADD COLUMN brand_id INT DEFAULT NULL");
        $conn->query("ALTER TABLE products ADD CONSTRAINT fk_products_brand FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE SET NULL");
    } catch (Exception $e) {
        
    }

    
    $conn->query("CREATE TABLE IF NOT EXISTS search_history (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT DEFAULT NULL,
        query_text VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
        INDEX idx_query (query_text)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    
    $conn->query("CREATE TABLE IF NOT EXISTS recent_views (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT DEFAULT NULL,
        session_id VARCHAR(128) DEFAULT NULL,
        product_id INT NOT NULL,
        viewed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
        INDEX idx_user (user_id),
        INDEX idx_session (session_id),
        INDEX idx_product (product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    
    $conn->query("CREATE TABLE IF NOT EXISTS notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        seller_id INT NOT NULL,
        product_id INT NOT NULL,
        buyer_id INT,
        type ENUM('rating', 'question', 'answer', 'vote') NOT NULL,
        rating_id INT,
        question_id INT,
        answer_id INT,
        message TEXT NOT NULL,
        is_read TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
        FOREIGN KEY (buyer_id) REFERENCES users(id) ON DELETE SET NULL,
        FOREIGN KEY (rating_id) REFERENCES ratings(id) ON DELETE SET NULL,
        FOREIGN KEY (question_id) REFERENCES product_questions(id) ON DELETE SET NULL,
        FOREIGN KEY (answer_id) REFERENCES question_answers(id) ON DELETE SET NULL,
        INDEX idx_seller (seller_id),
        INDEX idx_product (product_id),
        INDEX idx_is_read (is_read),
        INDEX idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    
    $conn->query("CREATE TABLE IF NOT EXISTS buyer_notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        buyer_id INT NOT NULL,
        seller_id INT NOT NULL,
        product_id INT,
        type ENUM('answer', 'rating', 'question', 'order_confirmation', 'order_rejection', 'order_shipped', 'order_delivered', 'vote', 'seller_reply') NOT NULL,
        question_id INT,
        answer_id INT,
        order_id INT,
        rating_id INT,
        message TEXT NOT NULL,
        is_read TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (buyer_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL,
        FOREIGN KEY (question_id) REFERENCES product_questions(id) ON DELETE SET NULL,
        FOREIGN KEY (answer_id) REFERENCES question_answers(id) ON DELETE SET NULL,
        FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL,
        FOREIGN KEY (rating_id) REFERENCES ratings(id) ON DELETE SET NULL,
        INDEX idx_buyer (buyer_id),
        INDEX idx_seller (seller_id),
        INDEX idx_is_read (is_read),
        INDEX idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    
    try {
        $conn->query("ALTER TABLE buyer_notifications ADD COLUMN rating_id INT NULL");
        $conn->query("ALTER TABLE buyer_notifications ADD FOREIGN KEY (rating_id) REFERENCES ratings(id) ON DELETE SET NULL");
    } catch (Exception $e) {
        
    }
    try {
        $conn->query("ALTER TABLE buyer_notifications MODIFY COLUMN type ENUM('answer', 'rating', 'question', 'order_confirmation', 'order_rejection', 'order_shipped', 'order_delivered', 'vote', 'seller_reply') NOT NULL");
    } catch (Exception $e) {
        
    }
    
    
    try {
        $conn->query("ALTER TABLE users ADD COLUMN store_name VARCHAR(255) DEFAULT NULL");
    } catch (Exception $e) {
        
    }
    try {
        $conn->query("ALTER TABLE users ADD COLUMN store_description TEXT DEFAULT NULL");
    } catch (Exception $e) {
        
    }
    try {
        $conn->query("ALTER TABLE users ADD COLUMN business_address VARCHAR(500) DEFAULT NULL");
    } catch (Exception $e) {
        
    }
    try {
        $conn->query("ALTER TABLE users ADD COLUMN seller_status ENUM('active', 'inactive', 'suspended') DEFAULT 'active'");
    } catch (Exception $e) {
        
    }
    try {
        $conn->query("ALTER TABLE users ADD COLUMN updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP");
    } catch (Exception $e) {
        
    }
    try {
        $conn->query("ALTER TABLE users ADD INDEX idx_role (role)");
    } catch (Exception $e) {
        
    }
    try {
        $conn->query("ALTER TABLE users ADD INDEX idx_seller_status (seller_status)");
    } catch (Exception $e) {
        
    }

    
    $conn->query("CREATE TABLE IF NOT EXISTS delivery_fees (
        id INT AUTO_INCREMENT PRIMARY KEY,
        wilaya_code INT UNIQUE NOT NULL,
        wilaya_name VARCHAR(100) NOT NULL,
        delivery_fee DECIMAL(10,2) NOT NULL DEFAULT 400,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_code (wilaya_code)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    
    $check_stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM delivery_fees");
    if ($check_stmt) {
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        $count_row = $check_result->fetch_assoc();
        $check_stmt->close();
        
        if ($count_row && $count_row['cnt'] == 0) {
            $wilayas = [
                [1, 'أدرار', 400], [2, 'الشلف', 400], [3, 'الأغواط', 400], [4, 'أم البواقي', 350],
                [5, 'باتنة', 350], [6, 'بجاية', 350], [7, 'بسكرة', 400], [8, 'بئر الأثر', 350],
                [9, 'بليدة', 300], [10, 'البويرة', 320], [11, 'تمنراست', 500], [12, 'تبسة', 350],
                [13, 'تلمسان', 380], [14, 'تيارت', 350], [15, 'تيسمسيلت', 350], [16, 'الجزائر', 200],
                [17, 'الجلفة', 380], [18, 'جيجل', 350], [19, 'سطيف', 350], [20, 'سعيدة', 380],
                [21, 'سكيكدة', 350], [22, 'سيدي بلعباس', 380], [23, 'عنابة', 350], [24, 'قالمة', 350],
                [25, 'قسنطينة', 350], [26, 'المدية', 320], [27, 'مستغانم', 350], [28, 'المسيلة', 350],
                [29, 'معسكر', 380], [30, 'ورقلة', 450], [31, 'وهران', 350], [32, 'البيض', 420],
                [33, 'إليزي', 500], [34, 'برج باجي مختار', 450], [35, 'برج بوعريريج', 350],
                [36, 'بومهدي', 350], [37, 'الطارف', 350], [38, 'تندوف', 500], [39, 'تيزي وزو', 320],
                [40, 'الونزة', 400], [41, 'خنشلة', 350], [42, 'سوق أهراس', 350], [43, 'تيبازة', 300],
                [44, 'الميلية', 350], [45, 'عين الدفلى', 320], [46, 'عين تموشنت', 350],
                [47, 'غرداية', 450], [48, 'إنسانية', 350]
            ];
            
            $stmt = $conn->prepare("INSERT INTO delivery_fees (wilaya_code, wilaya_name, delivery_fee) VALUES (?, ?, ?)");
            if ($stmt) {
                foreach ($wilayas as $wilaya) {
                    $stmt->bind_param("isd", $wilaya[0], $wilaya[1], $wilaya[2]);
                    $stmt->execute();
                }
                $stmt->close();
            }
        }
    }
    
    
    $conn->query("CREATE TABLE IF NOT EXISTS admin_activity_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        admin_id INT NOT NULL,
        action VARCHAR(255) NOT NULL,
        target_type VARCHAR(50),
        target_id INT,
        old_values JSON DEFAULT NULL,
        new_values JSON DEFAULT NULL,
        description TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE CASCADE,
        INDEX idx_admin (admin_id),
        INDEX idx_action (action),
        INDEX idx_target (target_type, target_id),
        INDEX idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    
    $conn->close();
}

initDatabase();
?>

