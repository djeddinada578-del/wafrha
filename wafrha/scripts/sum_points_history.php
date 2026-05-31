<?php
require_once __DIR__ . '/../config/database.php';

if (PHP_SAPI !== 'cli') { echo "CLI only\n"; exit(1);} 
$user_id = isset($argv[1]) ? intval($argv[1]) : 0; if ($user_id<=0){ echo "Usage...\n"; exit(1);} 
$conn=getDBConnection();
$stmt=$conn->prepare("SELECT IFNULL(SUM(points_change),0) AS sum_history FROM points_history WHERE user_id = ? AND transaction_type = 'earned'");
$stmt->bind_param('i',$user_id); $stmt->execute(); $sum=$stmt->get_result()->fetch_assoc()['sum_history']; $stmt->close();

echo "Sum points_history (earned) for user {$user_id}: {$sum}\n";


$stmt=$conn->prepare("SELECT id, points_change, points_balance_after, transaction_type, description, created_at FROM points_history WHERE user_id = ? ORDER BY created_at DESC LIMIT 20");
$stmt->bind_param('i',$user_id); $stmt->execute(); $rows=$stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();

foreach($rows as $r){ echo "[{$r['created_at']}] ({$r['transaction_type']}) change={$r['points_change']} balance_after={$r['points_balance_after']} desc={$r['description']}\n"; }

$conn->close();
