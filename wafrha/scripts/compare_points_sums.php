<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/loyalty_points.php';

if (PHP_SAPI !== 'cli') {
    echo "CLI only\n";
    exit(1);
}

$user_id = isset($argv[1]) ? intval($argv[1]) : 0;
if ($user_id <= 0) {
    echo "Usage: php compare_points_sums.php <user_id>\n";
    exit(1);
}

$conn = getDBConnection();


$stmt = $conn->prepare("SELECT IFNULL(SUM(points_earned),0) AS sum_points_earned FROM orders WHERE buyer_id = ?");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$sum_points_earned = $stmt->get_result()->fetch_assoc()['sum_points_earned'];
$stmt->close();


$stmt = $conn->prepare("SELECT id, total_price, status, points_earned FROM orders WHERE buyer_id = ?");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$sum_calc_all = 0;
$sum_calc_only_for_zero_points = 0;
$sum_combined = 0;
$sum_combined_exclude_rejected = 0;
$sum_points_earned_exclude_rejected = 0;

foreach ($orders as $o) {
    $calc = intval(floor(floatval($o['total_price']) / 50));
    $sum_calc_all += $calc;
    if (intval($o['points_earned']) === 0) $sum_calc_only_for_zero_points += $calc;

    
    $used = (intval($o['points_earned']) > 0) ? intval($o['points_earned']) : $calc;
    $sum_combined += $used;

    if (!in_array($o['status'], ['rejected','cancelled'])) {
        $sum_combined_exclude_rejected += $used;
        if (intval($o['points_earned']) > 0) $sum_points_earned_exclude_rejected += intval($o['points_earned']);
    }
}


$u = $conn->prepare("SELECT loyalty_points, total_points_earned FROM users WHERE id = ?");
$u->bind_param('i', $user_id);
$u->execute();
$user = $u->get_result()->fetch_assoc();
$u->close();

echo "User: {$user_id}\n";
echo "Stored loyalty_points: " . intval($user['loyalty_points']) . "\n";
echo "Stored total_points_earned: " . intval($user['total_points_earned']) . "\n\n";

echo "Sum points_earned (orders, all statuses): {$sum_points_earned}\n";
echo "Sum calc_points for all orders (floor(total/50)): {$sum_calc_all}\n";
echo "Sum calc_points only where points_earned == 0: {$sum_calc_only_for_zero_points}\n";
echo "Sum combined (use points_earned if >0 else calc): {$sum_combined}\n";
echo "Sum combined excluding rejected/cancelled orders: {$sum_combined_exclude_rejected}\n";
echo "Sum points_earned excluding rejected/cancelled: {$sum_points_earned_exclude_rejected}\n";

$conn->close();
exit(0);
