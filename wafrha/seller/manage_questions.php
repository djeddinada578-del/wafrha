<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/csrf.php';
requireLogin();

if (!isSeller()) {
    header('Location: ' . SITE_URL . '/index.php');
    exit;
}

$seller_id = $_SESSION['user_id'];
$conn = getDBConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['question_id'])) {
    
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'رمز الأمان غير صالح. يرجى المحاولة مرة أخرى.';
        header('Location: manage_questions.php');
        exit;
    }
    $question_id = intval($_POST['question_id']);
    $answer = trim($_POST['answer'] ?? '');
    
    if (!empty($answer)) {
        
        $check_stmt = $conn->prepare("SELECT COUNT(*) as count FROM question_answers WHERE question_id = ? AND user_id = ?");
        $check_stmt->bind_param("ii", $question_id, $seller_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        $existing_count = $check_result->fetch_assoc()['count'];
        $check_stmt->close();
        
        if ($existing_count == 0) {
            
            $verify_sql = "SELECT pq.id FROM product_questions pq JOIN products p ON pq.product_id = p.id WHERE pq.id = ? AND p.seller_id = ?";
            $verify_stmt = $conn->prepare($verify_sql);
            if ($verify_stmt === false) {
                error_log("manage_questions.php prepare failed (verify_stmt): " . $conn->error);
            } else {
                $verify_stmt->bind_param("ii", $question_id, $seller_id);
                $verify_stmt->execute();
                $verify_res = $verify_stmt->get_result();
                if ($verify_res && $verify_res->num_rows > 0) {
                    $verify_stmt->close();

                    
                    $ans_stmt = $conn->prepare("INSERT INTO question_answers (question_id, user_id, answer) VALUES (?, ?, ?)");
                    if ($ans_stmt === false) {
                        error_log("manage_questions.php prepare failed (ans_stmt): " . $conn->error);
                    } else {
                        $ans_stmt->bind_param("iis", $question_id, $seller_id, $answer);
                        $ans_stmt->execute();
                        $ans_stmt->close();
                        
                        
                        $q_stmt = $conn->prepare("SELECT user_id, product_id FROM product_questions WHERE id = ?");
                        if ($q_stmt === false) {
                            error_log("manage_questions.php prepare failed (q_stmt): " . $conn->error);
                        } else {
                            $q_stmt->bind_param("i", $question_id);
                            $q_stmt->execute();
                            $result = $q_stmt->get_result();
                            $q_info = $result ? $result->fetch_assoc() : null;
                            $q_stmt->close();

                            if ($q_info && !empty($q_info['user_id'])) {
                                $buyer_id = $q_info['user_id'];
                                $product_id = $q_info['product_id'];
                                $notif_msg = 'البائع رد على سؤالك: "' . substr($answer, 0, 60) . '..."';
                                
                                
                                $buyer_notif_stmt = $conn->prepare("INSERT INTO buyer_notifications (buyer_id, seller_id, product_id, type, question_id, message) VALUES (?, ?, ?, 'answer', ?, ?)");
                                if ($buyer_notif_stmt !== false) {
                                    $buyer_notif_stmt->bind_param("iiiis", $buyer_id, $seller_id, $product_id, $question_id, $notif_msg);
                                    $buyer_notif_stmt->execute();
                                    $buyer_notif_stmt->close();
                                }
                            }
                        }
                    }

                    header('Location: manage_questions.php?success=answer_posted&product_id=' . $product_id);
                    exit;
                } else {
                    $verify_stmt->close();
                }
            }
        } else {
            header('Location: manage_questions.php?error=answer_exists&product_id=' . ($_POST['product_id'] ?? 0));
            exit;
        }
    }
}

$products = $conn->query("SELECT DISTINCT p.id, p.name, 
    (SELECT COUNT(*) FROM product_questions WHERE product_id = p.id) as question_count
    FROM products p
    WHERE p.seller_id = $seller_id AND EXISTS(SELECT 1 FROM product_questions WHERE product_id = p.id)
    ORDER BY p.name")->fetch_all(MYSQLI_ASSOC);

$product_id = intval($_GET['product_id'] ?? 0);

$questions = [];
if ($product_id > 0) {
    
    $verify = $conn->query("SELECT id FROM products WHERE id = $product_id AND seller_id = $seller_id");
    if ($verify->num_rows > 0) {
        $stmt = $conn->prepare("SELECT q.*, u.first_name, u.last_name, 
                               (SELECT COUNT(*) FROM question_answers WHERE question_id = q.id) as answer_count
                               FROM product_questions q
                               LEFT JOIN users u ON q.user_id = u.id
                               WHERE q.product_id = ?
                               ORDER BY q.created_at DESC");
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $questions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
}

$conn->close();

$page_title = 'إدارة الأسئلة والإجابات';
include __DIR__ . '/../includes/header.php';
?>

<div class="container my-4">
    <?php if (isset($_GET['success']) && $_GET['success'] === 'answer_posted'): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle"></i>
            <strong>تم إضافة الإجابة بنجاح!</strong>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_GET['error']) && $_GET['error'] === 'answer_exists'): ?>
        <div class="alert alert-warning alert-dismissible fade show">
            <i class="fas fa-exclamation-triangle"></i>
            <strong>لقد أجبت على هذا السؤال بالفعل!</strong>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <div class="row">
        <div class="col-md-3">
            <div class="card mb-4" style="border: 2px solid var(--border-color); background: var(--card-bg);">
                <div class="card-header" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--accent-color) 100%); color: white; font-weight: bold;">
                    <i class="fas fa-question-circle"></i> المنتجات
                </div>
                <div class="list-group list-group-flush">
                    <?php foreach ($products as $prod): ?>
                        <a href="?product_id=<?php echo $prod['id']; ?>" 
                           class="list-group-item list-group-item-action <?php echo $product_id === $prod['id'] ? 'active' : ''; ?>"
                           style="background: <?php echo $product_id === $prod['id'] ? 'var(--primary-color)' : 'var(--secondary-color)'; ?>; color: var(--text-light);">
                            <div class="d-flex justify-content-between">
                                <span><?php echo htmlspecialchars(substr($prod['name'], 0, 25)); ?></span>
                                <span class="badge" style="background: <?php echo $product_id === $prod['id'] ? 'white' : 'var(--primary-color)'; ?>; color: <?php echo $product_id === $prod['id'] ? 'var(--primary-color)' : 'white'; ?>;"> 
                                    <?php echo $prod['question_count']; ?>
                                </span>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="col-md-9">
            <?php if (!$product_id || empty($questions)): ?>
                <div class="alert alert-info text-center" style="padding:60px;">
                    <i class="fas fa-inbox fa-4x mb-3" style="color: var(--text-muted);"></i>
                    <p><strong><?php echo empty($products) ? 'لا توجد أسئلة بعد' : 'اختر منتج لعرض الأسئلة'; ?></strong></p>
                </div>
            <?php else: ?>
                <div class="card" style="border: 2px solid var(--border-color); background: var(--card-bg);">
                    <div class="card-header" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--accent-color) 100%); color: white; font-weight: bold;">
                        <i class="fas fa-comments"></i> الأسئلة والإجابات
                    </div>
                    <div class="card-body">
                        <?php foreach ($questions as $q): ?>
                        <div class="card mb-3" style="border: 1px solid var(--border-color); background: var(--secondary-color);">
                            <div class="card-body">
                                <!-- Question -->
                                <div class="mb-3 pb-3" style="border-bottom: 1px solid var(--border-color);">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <div>
                                            <h6 style="color: var(--primary-color); font-weight: bold;">
                                                <i class="fas fa-question-circle"></i> 
                                                <?php echo htmlspecialchars($q['first_name'] ?? 'زائر'); ?> يسأل:
                                            </h6>
                                        </div>
                                        <small class="text-muted">
                                            <?php echo date('Y-m-d H:i', strtotime($q['created_at'])); ?>
                                        </small>
                                    </div>
                                    <p style="color: var(--text-light); margin: 0;">
                                        <?php echo htmlspecialchars($q['question']); ?>
                                    </p>
                                </div>

                                <!-- Answers -->
                                <?php 
                                $ans_conn = getDBConnection();
                                $answers = $ans_conn->query("SELECT qa.*, u.first_name, u.last_name FROM question_answers qa 
                                                            JOIN users u ON qa.user_id = u.id 
                                                            WHERE qa.question_id = " . $q['id'] . " 
                                                            ORDER BY qa.created_at ASC")->fetch_all(MYSQLI_ASSOC);
                                $ans_conn->close();
                                ?>
                                
                                <?php foreach ($answers as $ans): ?>
                                <?php 
                                $is_seller_answer = ($ans['user_id'] == $seller_id);
                                $border_color = $is_seller_answer ? '#28a745' : '#0d6efd';
                                $text_color = $is_seller_answer ? '#28a745' : '#0d6efd';
                                $icon = $is_seller_answer ? 'fa-check-circle' : 'fa-user-circle';
                                $user_label = $is_seller_answer ? 'البائع' : htmlspecialchars($ans['first_name'] . ' ' . $ans['last_name']);
                                ?>
                                <div class="mb-3 p-3" style="background: var(--card-bg); border-right: 4px solid <?php echo $border_color; ?>; border-radius: 4px;">
                                    <h6 style="color: <?php echo $text_color; ?>; font-weight: bold; margin-bottom: 0.5rem;">
                                        <i class="fas <?php echo $icon; ?>"></i> 
                                        <?php echo $user_label; ?>:
                                        <?php if ($is_seller_answer): ?>
                                            <span class="badge bg-success ms-2" style="font-size: 0.7rem;">بائع</span>
                                        <?php else: ?>
                                            <span class="badge bg-info ms-2" style="font-size: 0.7rem;">مشتري</span>
                                        <?php endif; ?>
                                    </h6>
                                    <p style="color: var(--text-light); margin: 0;">
                                        <?php echo htmlspecialchars($ans['answer']); ?>
                                    </p>
                                    <small class="text-muted mt-2 d-block">
                                        <?php echo date('Y-m-d H:i', strtotime($ans['created_at'])); ?>
                                    </small>
                                </div>
                                <?php endforeach; ?>

                                <!-- Answer Form -->
                                <?php if ($q['answer_count'] == 0): ?>
                                <form method="POST" class="mt-3">
                                    <?php csrf_field(); ?>
                                    <input type="hidden" name="question_id" value="<?php echo $q['id']; ?>">
                                    <div class="mb-2">
                                        <textarea name="answer" class="form-control" rows="3" 
                                                  placeholder="اكتب ردك على هذا السؤال..." 
                                                  style="background: var(--card-bg); border-color: var(--border-color); color: var(--text-light);"
                                                  required></textarea>
                                    </div>
                                    <button type="submit" class="btn btn-success btn-sm">
                                        <i class="fas fa-paper-plane"></i> إرسال الإجابة
                                    </button>
                                </form>
                                <?php else: ?>
                                <div class="alert alert-success mt-3 mb-0" style="background: rgba(40,167,69,0.1); border-color: #28a745;">
                                    <i class="fas fa-check-circle"></i> تمت الإجابة على هذا السؤال
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
