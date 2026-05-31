<?php


require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

$opts = array_slice($argv, 1);
$apply = in_array('--apply', $opts, true);
$deleteFiles = in_array('--delete-files', $opts, true);
$minSize = 512; 

echo "[check_banners] starting (apply=" . ($apply ? 'yes' : 'no') . ", deleteFiles=" . ($deleteFiles ? 'yes' : 'no') . ")\n";

$conn = getDBConnection();
$result = $conn->query("SELECT id, image, title, status, created_at FROM banners ORDER BY id ASC");
if (!$result) {
    echo "Failed to query banners: " . $conn->error . "\n";
    exit(1);
}

$rows = $result->fetch_all(MYSQLI_ASSOC);
$total = count($rows);
$broken = [];

function isMostlyWhiteImage($path) {
    if (!function_exists('getimagesize')) return false;
    $info = @getimagesize($path);
    if (!$info || empty($info['mime'])) return false;

    $mime = $info['mime'];
    $img = null;
    if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
        $img = @imagecreatefromjpeg($path);
    } elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
        $img = @imagecreatefrompng($path);
    } elseif ($mime === 'image/gif' && function_exists('imagecreatefromgif')) {
        $img = @imagecreatefromgif($path);
    }
    if (!$img) return false;

    $w = imagesx($img); $h = imagesy($img);
    $samples = [ [0.25,0.25],[0.5,0.25],[0.75,0.25],[0.25,0.5],[0.5,0.5],[0.75,0.5],[0.25,0.75],[0.5,0.75],[0.75,0.75] ];
    $white = 0; $totalSamples = 0;
    foreach ($samples as $pt) {
        $x = min($w-1, max(0, (int)($w * $pt[0])));
        $y = min($h-1, max(0, (int)($h * $pt[1])));
        $rgb = @imagecolorat($img, $x, $y);
        if ($rgb === false) continue;
        $r = ($rgb >> 16) & 0xFF; $g = ($rgb >> 8) & 0xFF; $b = $rgb & 0xFF;
        $l = 0.2126*$r + 0.7152*$g + 0.0722*$b;
        if ($l > 240) $white++;
        $totalSamples++;
    }
    @imagedestroy($img);
    if ($totalSamples === 0) return false;
    return ($white / $totalSamples) > 0.8; 
}

foreach ($rows as $r) {
    $id = (int)$r['id'];
    $img = trim((string)$r['image']);
    $reason = null;
    $fullPath = __DIR__ . '/../uploads/banners/' . $img;

    if ($img === '') {
        $reason = 'empty_filename';
    } elseif (!is_file($fullPath) || !file_exists($fullPath)) {
        $reason = 'missing_file';
    } else {
        $size = @filesize($fullPath);
        if ($size === false || $size < $minSize) {
            $reason = 'file_too_small';
        } else {
            
            if (isMostlyWhiteImage($fullPath)) {
                $reason = 'mostly_white';
            }
        }
    }

    if ($reason !== null) {
        $broken[] = [
            'id' => $id,
            'image' => $img,
            'path' => $fullPath,
            'reason' => $reason,
            'status' => $r['status'],
            'title' => $r['title']
        ];
    }
}

echo "Total banners: $total, Broken found: " . count($broken) . "\n";
if (count($broken) === 0) {
    echo "Nothing to do.\n";
    exit(0);
}

foreach ($broken as $b) {
    echo sprintf(" - ID %d | %s | %s -> %s\n", $b['id'], $b['image'] ?: '(empty)', $b['reason'], $b['path']);
}

if ($apply) {
    echo "Applying fixes: marking broken banners as 'inactive'...\n";
    $updStmt = $conn->prepare("UPDATE banners SET status = 'inactive' WHERE id = ?");
    foreach ($broken as $b) {
        $updStmt->bind_param('i', $b['id']);
        $updStmt->execute();
        echo " - marked ID {$b['id']} inactive\n";

        if ($deleteFiles && !empty($b['image'])) {
            
            $chk = $conn->prepare("SELECT COUNT(*) as cnt FROM banners WHERE image = ? AND id != ?");
            $chk->bind_param('si', $b['image'], $b['id']);
            $chk->execute();
            $res = $chk->get_result()->fetch_assoc();
            $chk->close();
            if (intval($res['cnt']) === 0 && is_file($b['path'])) {
                @unlink($b['path']);
                echo "   -> deleted orphan file: {$b['path']}\n";
            } else {
                echo "   -> not deleting file (referenced by other rows or missing)\n";
            }
        }
    }
    $updStmt->close();
    echo "Fixes applied.\n";
} else {
    echo "Dry-run mode (no DB changes). Run with --apply to mark inactive. Use --delete-files with --apply to also remove orphan images.\n";
}

$conn->close();
exit(0);
