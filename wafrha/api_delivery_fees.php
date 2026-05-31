<?php
require_once __DIR__ . '/config/config.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$action = $_GET['action'] ?? '';

$conn = getDBConnection();

if ($action === 'get_all') {
    
    $result = $conn->query("SELECT wilaya_code, wilaya_name, delivery_fee FROM delivery_fees ORDER BY wilaya_code ASC");
    $wilayas = $result->fetch_all(MYSQLI_ASSOC);
    echo json_encode(['success' => true, 'wilayas' => $wilayas]);
} elseif ($action === 'get_fee') {
    
    $wilaya_code = intval($_GET['wilaya_code'] ?? 0);
    if ($wilaya_code > 0) {
        $stmt = $conn->prepare("SELECT delivery_fee, wilaya_name FROM delivery_fees WHERE wilaya_code = ?");
        $stmt->bind_param("i", $wilaya_code);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            echo json_encode(['success' => true, 'delivery_fee' => $row['delivery_fee'], 'wilaya_name' => $row['wilaya_name']]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Wilaya not found']);
        }
        $stmt->close();
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid wilaya code']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid action']);
}

$conn->close();
?>
