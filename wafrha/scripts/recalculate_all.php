<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/loyalty_points.php';

if (PHP_SAPI !== 'cli') {
    echo "This script must be run from CLI.\n";
    exit(1);
}

try {
    $results = recalculateAllBuyersPoints();
    echo "Recalculation complete for " . count($results) . " buyers\n";
    foreach ($results as $r) {
        echo "User {$r['buyer_id']} ({$r['buyer_name']}): old={$r['old_points']} new={$r['new_points']} diff={$r['difference']}\n";
    }
    exit(0);
} catch (Throwable $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(2);
}
