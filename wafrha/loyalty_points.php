<?php
header('Content-Type: text/html; charset=utf-8');
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/loyalty_points.php';
requireLogin();


if (!isBuyer()) {
    header('Location: ' . SITE_URL . '/index.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$loyalty_info = getUserLoyaltyInfo($user_id);
$available_rewards = getAvailableRewards();


cleanupExpiredDiscounts($user_id);

$page_title = 'نقاط الولاء';
include __DIR__ . '/includes/header.php';
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-md-12">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2><i class="fas fa-coins text-warning"></i> نقاط الولاء</h2>
                <a href="profile.php" class="btn btn-outline-secondary">
                    <i class="fas fa-arrow-left"></i> العودة للملف الشخصي
                </a>
            </div>
        </div>
    </div>

    <!-- Points Summary -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card text-center border-primary">
                <div class="card-body">
                    <i class="fas fa-coins fa-3x text-primary mb-3"></i>
                    <h3 class="text-primary"><?php echo number_format($loyalty_info['current_points']); ?></h3>
                    <p class="text-muted">نقطة حالية</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-center border-success">
                <div class="card-body">
                    <i class="fas fa-chart-line fa-3x text-success mb-3"></i>
                    <h3 class="text-success"><?php echo number_format($loyalty_info['total_earned']); ?></h3>
                    <p class="text-muted">إجمالي النقاط المكتسبة</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-center border-info">
                <div class="card-body">
                    <i class="fas fa-gift fa-3x text-info mb-3"></i>
                    <h3 class="text-info"><?php echo $loyalty_info['available_discount'] > 0 ? $loyalty_info['available_discount'] . '%' : '0%'; ?></h3>
                    <p class="text-muted">خصم متاح</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-center border-warning">
                <div class="card-body">
                    <i class="fas fa-shopping-bag fa-3x text-warning mb-3"></i>
                    <h3 class="text-warning"><?php echo floor($loyalty_info['total_earned'] / 100); ?></h3>
                    <p class="text-muted">مشتريات (100 دج)</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Notify eligible for discount (not yet awarded) -->
    <?php if ($loyalty_info['current_points'] >= POINTS_FOR_DISCOUNT && $loyalty_info['available_discount'] == 0): ?>
    <div class="alert alert-success mb-4">
        <strong>🎉 لديك نقاط كافية!</strong> يمكنك استبدال <?php echo POINTS_FOR_DISCOUNT; ?> نقطة للحصول على خصم <?php echo DISCOUNT_PERCENTAGE; ?>% على مشتارك التالي.
    </div>
    <?php endif; ?>

    <!-- Active Discount -->
    <?php if ($loyalty_info['available_discount'] > 0): ?>
    <div class="alert alert-success mb-4">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h5><i class="fas fa-gift"></i> خصم متاح للاستخدام!</h5>
                <p class="mb-0">
                    لديك خصم <strong><?php echo $loyalty_info['available_discount']; ?>%</strong> على مشترياتك التالية<br>
                    <small>صالح حتى: <?php echo date('Y-m-d H:i', strtotime($loyalty_info['discount_expires_at'])); ?></small>
                </p>
            </div>
            <div class="col-md-4 text-center">
                <a href="products.php" class="btn btn-success btn-lg">
                    <i class="fas fa-shopping-cart"></i> استخدم الخصم الآن
                </a>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Progress to Next Reward -->
    <?php if ($loyalty_info['next_reward']): ?>
    <div class="card mb-4">
        <div class="card-header">
            <h5><i class="fas fa-trophy"></i> التقدم للمكافأة التالية</h5>
        </div>
        <div class="card-body">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h6>خصم <?php echo $loyalty_info['next_reward']['discount_percentage']; ?>%</h6>
                    <div class="progress mb-2" style="height: 25px;">
                        <div class="progress-bar bg-gradient" role="progressbar" 
                             style="width: <?php echo $loyalty_info['next_reward']['progress_percentage']; ?>%; background: linear-gradient(90deg, 
                             aria-valuenow="<?php echo $loyalty_info['next_reward']['progress_percentage']; ?>" 
                             aria-valuemin="0" aria-valuemax="100">
                            <?php echo $loyalty_info['current_points']; ?> / <?php echo $loyalty_info['next_reward']['points_required']; ?> نقطة
                        </div>
                    </div>
                    <p class="mb-0">
                        تحتاج <strong><?php echo $loyalty_info['next_reward']['points_needed']; ?></strong> نقطة إضافية 
                        (أو إنفاق <strong><?php echo $loyalty_info['next_reward']['points_needed'] * 100; ?></strong> دج)
                    </p>
                </div>
                <div class="col-md-4 text-center">
                    <div class="card border-primary">
                        <div class="card-body">
                            <i class="fas fa-percentage fa-2x text-primary mb-2"></i>
                            <h5><?php echo $loyalty_info['next_reward']['discount_percentage']; ?>%</h5>
                            <p class="mb-0">خصم قادم</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Available Rewards -->
    <div class="card mb-4">
        <div class="card-header">
            <h5><i class="fas fa-award"></i> جميع المكافآت المتاحة</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <?php foreach ($available_rewards as $reward): ?>
                <div class="col-md-6 mb-3">
                    <div class="card <?php echo $loyalty_info['current_points'] >= $reward['points_required'] ? 'border-success' : 'border-secondary'; ?>">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <h6 class="card-title">
                                        <?php if ($reward['reward_type'] === 'percentage_discount'): ?>
                                            <i class="fas fa-percentage text-primary"></i>
                                        <?php elseif ($reward['reward_type'] === 'fixed_discount'): ?>
                                            <i class="fas fa-money-bill text-success"></i>
                                        <?php else: ?>
                                            <i class="fas fa-truck text-info"></i>
                                        <?php endif; ?>
                                        <?php echo htmlspecialchars($reward['description_ar']); ?>
                                    </h6>
                                    <p class="card-text">
                                        <?php if ($reward['reward_type'] === 'percentage_discount'): ?>
                                            خصم <?php echo $reward['reward_value']; ?>%
                                        <?php elseif ($reward['reward_type'] === 'fixed_discount'): ?>
                                            خصم <?php echo number_format($reward['reward_value']); ?> دج
                                        <?php else: ?>
                                            شحن مجاني
                                        <?php endif; ?>
                                    </p>
                                </div>
                                <div class="text-center">
                                    <h4 class="text-primary"><?php echo $reward['points_required']; ?></h4>
                                    <small class="text-muted">نقطة</small>
                                </div>
                            </div>
                            <?php if ($loyalty_info['current_points'] >= $reward['points_required']): ?>
                                <div class="alert alert-success py-2 mb-0">
                                    <i class="fas fa-check-circle"></i> متاح الآن!
                                </div>
                            <?php else: ?>
                                <div class="alert alert-light py-2 mb-0">
                                    تحتاج <?php echo $reward['points_required'] - $loyalty_info['current_points']; ?> نقطة إضافية
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Points History -->
    <div class="card">
        <div class="card-header">
            <h5><i class="fas fa-history"></i> سجل النقاط</h5>
        </div>
        <div class="card-body">
            <?php if (!empty($loyalty_info['history'])): ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>التاريخ</th>
                            <th>النوع</th>
                            <th>تغيير النقاط</th>
                            <th>الرصيد بعد</th>
                            <th>الوصف</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($loyalty_info['history'] as $history): ?>
                        <tr>
                            <td><?php echo date('Y-m-d H:i', strtotime($history['created_at'])); ?></td>
                            <td>
                                <?php if ($history['transaction_type'] === 'earned'): ?>
                                    <span class="badge bg-success">مكتسبة</span>
                                <?php elseif ($history['transaction_type'] === 'redeemed'): ?>
                                    <span class="badge bg-primary">مستخدمة</span>
                                <?php elseif ($history['transaction_type'] === 'expired'): ?>
                                    <span class="badge bg-warning">منتهية</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">تعديل</span>
                                <?php endif; ?>
                            </td>
                            <td class="<?php echo $history['points_change'] > 0 ? 'text-success' : 'text-danger'; ?>">
                                <?php echo $history['points_change'] > 0 ? '+' : ''; ?><?php echo $history['points_change']; ?>
                            </td>
                            <td><?php echo number_format($history['points_balance_after']); ?></td>
                            <td><?php echo htmlspecialchars($history['description']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="text-center py-4">
                <i class="fas fa-history fa-3x text-muted mb-3"></i>
                <p class="text-muted">لا يوجد سجل نقاط بعد</p>
                <a href="products.php" class="btn btn-primary">
                    <i class="fas fa-shopping-cart"></i> ابدأ كسب النقاط الآن
                </a>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
