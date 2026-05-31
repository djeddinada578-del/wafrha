<?php
require_once __DIR__ . '/../config/config.php';
requireSeller();



$_SESSION['error'] = 'تم تحديث نظام الطلبات، يرجى استخدام صفحة إدارة الطلبات أو صفحة تأكيد الطلب.';
header('Location: ' . SITE_URL . '/seller/orders_management.php');
exit;
?>


