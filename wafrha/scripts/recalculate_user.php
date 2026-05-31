<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/loyalty_points.php';

if (PHP_SAPI !== 'cli') {
    echo "This script must be run from CLI.\n";
    exit(1);
}

$user_id = isset($argv[1]) ? intval($argv[1]) : 0;
if ($user_id <= 0) {
    echo "Usage: php recalculate_user.php <user_id>\n";
    exit(1);
}

try {
    $new_points = recalculateBuyerPoints($user_id);
    echo "Recalculated points for user {$user_id}: {$new_points}\n";
    exit(0);
} catch (Throwable $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(2);
}
