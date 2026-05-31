<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/loyalty_points.php';

if (PHP_SAPI !== 'cli') {
    echo "This script must be run from CLI.\n";
    exit(1);
}

$user_id = isset($argv[1]) ? intval($argv[1]) : 0;
if ($user_id <= 0) {
    echo "Usage: php explain_user_points.php <user_id>\n";
    exit(1);
}

$conn = getDBConnection();
$stmt = $conn->prepare("SELECT id, total_price, points_earned, status, created_at FROM orders WHERE buyer_id = ? AND (points_earned > 0 OR status IN ('shipped','delivered','completed')) ORDER BY created_at ASC");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

if (empty($orders)) {
    echo "No qualifying orders found for user {$user_id}.\n";
    $conn->close();
    exit(0);
}

$total = 0;
echo "Order breakdown for user {$user_id}:\n";
echo str_pad("OrderID",10) . str_pad("Status",15) . str_pad("Total",12) . str_pad("Points_Earned",15) . str_pad("Calc_Points",12) . "\n";
echo str_repeat('-', 64) . "\n";
foreach ($orders as $o) {
    $calc = calculatePointsEarned(floatval($o['total_price']));
    $used = (isset($o['points_earned']) && intval($o['points_earned']) > 0) ? intval($o['points_earned']) : $calc;
    $total += $used;
    echo str_pad($o['id'],10) . str_pad($o['status'],15) . str_pad(number_format($o['total_price'],2),12) . str_pad($o['points_earned'] ?? 0,15) . str_pad($calc,12) . "\n";
}


$u = $conn->prepare("SELECT loyalty_points, total_points_earned FROM users WHERE id = ?");
$u->bind_param("i", $user_id);
$u->execute();
$user = $u->get_result()->fetch_assoc();
$u->close();

echo "\nCalculated total points from qualifying orders: {$total}\n";
if ($user) {
    echo "Stored user loyalty_points: " . intval($user['loyalty_points']) . "\n";
    echo "Stored total_points_earned: " . intval($user['total_points_earned']) . "\n";
}

$conn->close();
exit(0);
