<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/loyalty_points.php';
require_once __DIR__ . '/includes/csrf.php';
requireLogin();
if (!isBuyer()) {
    header('Location: ' . SITE_URL . '/index.php');
    exit;
}

$cart = (!isset($_SESSION['cart']) || empty($_SESSION['cart'])) ? [] : $_SESSION['cart'];
$buy_now = isset($_GET['buy_now']) && $_GET['buy_now'] == '1';
if ($buy_now && isset($_SESSION['buy_now_cart']) && !empty($_SESSION['buy_now_cart'])) {
    $cart = $_SESSION['buy_now_cart'];
}
if (empty($cart)) {
    header('Location: cart.php');
    exit;
}

$delivery_fee = 400;
$products_total = 0;
foreach ($cart as $id => $item) {
    $products_total += $item['price'] * $item['quantity'];
}
$final_total = $products_total + $delivery_fee;

$buyer_id = $_SESSION['user_id'];
$loyalty_info = getUserLoyaltyInfo($buyer_id);
$discount_amount = 0;
$discount_percentage = 0;
$final_total_with_discount = $final_total;
$eligible_for_loyalty_discount = ($loyalty_info['available_discount'] > 0) || ($loyalty_info['current_points'] >= POINTS_FOR_DISCOUNT);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        $error = 'رمز الأمان غير صالح. يرجى المحاولة مرة أخرى.';
    } else {

        $shipping_name = htmlspecialchars(trim($_POST['shipping_name'] ?? ''), ENT_QUOTES, 'UTF-8');
        $shipping_country = htmlspecialchars(trim($_POST['shipping_country'] ?? ''), ENT_QUOTES, 'UTF-8');
        $shipping_city = htmlspecialchars(trim($_POST['shipping_city'] ?? ''), ENT_QUOTES, 'UTF-8');
        $shipping_district = htmlspecialchars(trim($_POST['shipping_district'] ?? ''), ENT_QUOTES, 'UTF-8');
        $shipping_street = htmlspecialchars(trim($_POST['shipping_street'] ?? ''), ENT_QUOTES, 'UTF-8');
        $shipping_building_number = htmlspecialchars(trim($_POST['shipping_building_number'] ?? ''), ENT_QUOTES, 'UTF-8');
        $shipping_postal_code = htmlspecialchars(trim($_POST['shipping_postal_code'] ?? ''), ENT_QUOTES, 'UTF-8');
        $shipping_address = htmlspecialchars(trim($_POST['shipping_address'] ?? ''), ENT_QUOTES, 'UTF-8');
        $shipping_phone = htmlspecialchars(trim($_POST['shipping_phone'] ?? ''), ENT_QUOTES, 'UTF-8');
        $payment_method = htmlspecialchars(trim($_POST['payment_method'] ?? 'cod'), ENT_QUOTES, 'UTF-8');
        $partial_amount = floatval($_POST['partial_amount'] ?? 0);
        $agree = isset($_POST['agree']) ? 1 : 0;

        $use_points = isset($_POST['use_points']) && $_POST['use_points'] === '1';

        $loyalty_info = getUserLoyaltyInfo($buyer_id);

        $discount_percentage_to_apply = ($loyalty_info['available_discount'] > 0) ? $loyalty_info['available_discount'] : ( $loyalty_info['current_points'] >= POINTS_FOR_DISCOUNT ? DISCOUNT_PERCENTAGE : 0 );

        if ($use_points && $discount_percentage_to_apply <= 0) {
            $error = 'لا تملك نقاطاً كافية لاستخدام الخصم.';
        }

        if (empty($error) && $use_points && $discount_percentage_to_apply > 0) {
            $discount_percentage = $discount_percentage_to_apply;

            $discount_amount = ($products_total * ($discount_percentage / 100));
            $final_total_with_discount = $final_total - $discount_amount;
        } else {
            $discount_amount = 0;
            $discount_percentage = 0;
            $final_total_with_discount = $final_total;
        }

        if (empty($error) && (empty($shipping_name) || empty($shipping_country) || empty($shipping_city) || empty($shipping_district) || empty($shipping_street) || empty($shipping_building_number) || empty($shipping_postal_code) || empty($shipping_phone) || !$agree)) {
            $error = 'يرجى ملء جميع بيانات التوصيل المطلوبة والموافقة على الشروط';
        }

        if (empty($error) && $payment_method === 'ccp') {
            if ($partial_amount <= 0 || $partial_amount >= $final_total_with_discount) {
                $error = 'المبلغ الجزئي يجب أن يكون أكبر من 0 وأقل من المجموع النهائي';
            }
        }

    if (empty($error)) {
        $conn = getDBConnection();
        $all_ok = true;

        $usingLoyalty = (!empty($use_points) && $discount_amount > 0);
        if ($usingLoyalty) {
            $conn->begin_transaction();
        }

        foreach ($cart as $id => $item) {

            $stmt = $conn->prepare("SELECT * FROM products WHERE id = ? AND status = 'active'");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $product = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$product || $item['quantity'] > $product['quantity']) {
                $all_ok = false;
                $error = 'بعض المنتجات غير متوفرة بعد. يرجى تحديث السلة.';
                break;
            }

            $total_price = $item['price'] * $item['quantity'];
            $seller_id = $product['seller_id'];

            $points_earned = 0;

            $item_discount = 0;
            if ($discount_amount > 0) {
                $item_discount = ($total_price / $products_total) * $discount_amount;
                $total_price = $total_price - $item_discount;
            }

            $stmt = $conn->prepare("INSERT INTO orders (buyer_id, seller_id, product_id, quantity, total_price, discount_applied, points_earned, shipping_city, shipping_district, shipping_street, shipping_building_number, shipping_postal_code, shipping_notes, payment_method, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')");
            if (!$stmt) { $all_ok = false; $error = 'DB error: ' . $conn->error; break; }
            $stmt->bind_param("iiiiidisssssss", $buyer_id, $seller_id, $id, $item['quantity'], $total_price, $item_discount, $points_earned, $shipping_city, $shipping_district, $shipping_street, $shipping_building_number, $shipping_postal_code, $shipping_address, $payment_method);
            if (!$stmt->execute()) { $all_ok = false; $error = 'DB error: ' . $stmt->error; $stmt->close(); break; }
            $order_id = $conn->insert_id;
            $stmt->close();

            $new_qty = $product['quantity'] - $item['quantity'];
            $u = $conn->prepare("UPDATE products SET quantity = ? WHERE id = ?");
            $u->bind_param("ii", $new_qty, $id);
            $u->execute();
            $u->close();

            $msg = "تم استلام طلب جديد للمنتج: " . $product['name'];
            $n = $conn->prepare("INSERT INTO notifications (seller_id, order_id, message) VALUES (?, ?, ?)");
            $n->bind_param("iis", $seller_id, $order_id, $msg);
            $n->execute();
            $n->close();
        }

        if ($all_ok) {

            if ($usingLoyalty) {
                $redeem_res = redeemPointsForOrderConn($conn, $buyer_id);
                if (!$redeem_res['success']) {

                    $conn->rollback();
                    $conn->close();
                    $error = 'حدث خطأ أثناء معالجة نقاط الولاء: ' . htmlspecialchars($redeem_res['message']);

                    $all_ok = false;
                }
            }
        }

        if ($all_ok) {
            if ($usingLoyalty) {
                $conn->commit();
            }

            unset($_SESSION['cart']);
            if ($buy_now) {
                unset($_SESSION['buy_now_cart']);
            }
            $conn->close();

            $redirect_url = ($discount_amount > 0) ? 'profile.php?success=order_placed_with_discount' : 'profile.php?success=order_placed';
            header('Location: ' . $redirect_url);
            exit;
        } else {

            if ($usingLoyalty) {

                @$conn->rollback();
            }
            $conn->close();
        }
        }
    }
}

$page_title = 'إتمام الطلب';
include __DIR__ . '/includes/header.php';

$imageMap = [];
$conn_img = getDBConnection();
foreach ($cart as $pid => $it) {

    if (!empty($it['image'])) {
        $img = $it['image'];
        if (strpos($img, 'http') === 0 || strpos($img, 'uploads/') === 0 || strpos($img, UPLOAD_URL) === 0) {
            $imageMap[$pid] = $img;
            continue;
        }

        $imageMap[$pid] = UPLOAD_URL . 'products/' . $img;
        continue;
    }

    $stmt = $conn_img->prepare("SELECT image FROM products WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $pid);
    if ($stmt->execute()) {
        $r = $stmt->get_result()->fetch_assoc();
        if (!empty($r['image'])) {
            $imageMap[$pid] = UPLOAD_URL . 'products/' . $r['image'];
        } else {
            $imageMap[$pid] = UPLOAD_URL . 'products/placeholder.png';
        }
    } else {
        $imageMap[$pid] = UPLOAD_URL . 'products/placeholder.png';
    }
    $stmt->close();
}
$conn_img->close();
?>

<div class="container mt-4">
    <h2>صفحة الدفع</h2>
    <?php if ($discount_amount > 0): ?>
    <div class="alert alert-success" role="alert">
        <i class="fas fa-gift"></i> <strong>خصم الولاء مطبق!</strong> سيتم خصم <?= number_format($discount_amount, 2) ?> دج من طلبك (خصم <?= $discount_percentage ?>%)
    </div>
    <?php endif; ?>
    <?php if ($error): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="row">
        <div class="col-md-6">
            <form method="POST" id="checkoutForm">
                <?php csrf_field(); ?>
                <div class="mb-3">
                    <label class="form-label">اسم المستلم</label>
                    <input type="text" name="shipping_name" class="form-control" required>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">البلد</label>
                        <input type="text" name="shipping_country" class="form-control" value="الجزائر" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">المدينة / الولاية *</label>
                        <select name="shipping_city" id="wilayaSelect" class="form-control" required>
                            <option value="">اختر الولاية</option>
                            <?php
                            $conn_wilaya = getDBConnection();
                            $result = $conn_wilaya->query("SELECT wilaya_code, wilaya_name, delivery_fee FROM delivery_fees ORDER BY wilaya_code ASC");
                            if ($result) {
                                while ($wilaya = $result->fetch_assoc()) {
                                    echo "<option value='{$wilaya['wilaya_code']}' data-fee='{$wilaya['delivery_fee']}'>";
                                    echo htmlspecialchars($wilaya['wilaya_code'] . ' - ' . $wilaya['wilaya_name']);
                                    echo "</option>";
                                }
                            }
                            $conn_wilaya->close();
                            ?>
                        </select>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label">الحي / المقاطعة *</label>
                    <input type="text" name="shipping_district" class="form-control" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">الشارع *</label>
                    <input type="text" name="shipping_street" class="form-control" required>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">رقم المبنى *</label>
                        <input type="text" name="shipping_building_number" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">الرمز البريدي *</label>
                        <input type="text" name="shipping_postal_code" class="form-control" required>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label">ملاحظات إضافية (اختياري)</label>
                    <textarea name="shipping_address" class="form-control" rows="2" placeholder="مثال: بالقرب من محطة..."></textarea>
                </div>

                <div class="mb-3">
                    <label class="form-label">هاتف المستلم</label>
                    <input type="text" name="shipping_phone" class="form-control" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">طريقة الدفع</label>

                    <style>
                    .payment-option{display:block;border:1px solid #ddd;padding:10px;border-radius:6px;margin-bottom:8px;cursor:pointer;position:relative}
                    .payment-option input{position:absolute;left:10px;top:50%;transform:translateY(-50%);opacity:0}
                    .payment-option .option-content{margin-left:34px}
                    .payment-option input:checked + .option-content{border-left:4px solid #198754;padding-left:10px;background:#f8fdf6}
                    .payment-option .method-title{font-weight:600}
                    </style>

                    <label class="payment-option">
                        <input type="radio" name="payment_method" value="cod" checked>
                        <div class="option-content">
                            <div class="method-title">الدفع عند الاستلام</div>
                            <div class="small text-muted">ادفع عند استلام المنتج من المندوب.</div>
                        </div>
                    </label>

                    <label class="payment-option">
                        <input type="radio" name="payment_method" value="ccp">
                        <div class="option-content">
                            <div class="method-title">دفع جزئي (CCP)</div>
                            <div class="small text-muted">ادفع جزءًا الآن وتكمل الدفعة لاحقاً.</div>
                        </div>
                    </label>

                    <label class="payment-option">
                        <input type="radio" name="payment_method" value="paridiMop">
                        <div class="option-content">
                            <div class="method-title">paridiMop</div>
                            <div class="small text-muted">خيارات دفع إلكترونية متنوعة.</div>
                        </div>
                    </label>
                </div>

                <!-- Loyalty points usage -->
                <div class="card mb-3 p-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <strong>نقاطي: </strong> <span id="lpBalance" class="text-primary"><?php echo number_format($loyalty_info['current_points']); ?></span>
                            <div class="small text-muted">كل 100 دج = <?php echo POINTS_PER_100_DA; ?> نقطة</div>
                        </div>
                        <div class="text-end">
                            <div>
                                <?php $canUse = ($loyalty_info['available_discount'] > 0) || ($loyalty_info['current_points'] >= POINTS_FOR_DISCOUNT); ?>
                                <label class="form-check-label me-2" for="usePointsCheckbox">
                                    <input type="checkbox" id="usePointsCheckbox" name="use_points" value="1" class="form-check-input" <?php echo $canUse ? '' : 'disabled'; ?>>
                                    استخدم نقاطي للحصول على خصم <?php echo DISCOUNT_PERCENTAGE; ?>%
                                </label>
                            </div>
                            <?php if (!$canUse): ?>
                                <div class="small text-muted mt-2">تحتاج <?php echo POINTS_FOR_DISCOUNT - $loyalty_info['current_points']; ?> نقطة إضافية للحصول على الخصم</div>
                            <?php else: ?>
                                <?php if ($loyalty_info['available_discount'] > 0): ?>
                                    <div class="small text-success mt-2">لديك خصم متاح: <?php echo $loyalty_info['available_discount']; ?>% (سيُستخدم عند تأكيد الطلب)</div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="mb-3" id="partialControls" style="display:none;">
                    <label class="form-label">اختر نسبة الدفع المبدئي (%)</label>
                    <input type="range" id="partialPercent" min="5" max="99" value="30" class="form-range">
                    <div class="d-flex align-items-center gap-2 mt-2">
                        <input type="text" id="partialPercentDisplay" class="form-control" style="width:80px;" readonly>
                        <div class="flex-grow-1">
                            <label class="form-label mb-0">المبلغ الجزئي المحسوب</label>
                            <input type="number" step="0.01" name="partial_amount" id="partialAmount" class="form-control" placeholder="0.00" readonly>
                        </div>
                    </div>
                    <small class="form-text text-muted">يمكنك تعديل النسبة لتحديث المبلغ الجزئي تلقائياً.</small>
                </div>
                
                <?php if ($discount_amount > 0): ?>
                <div class="alert alert-success mb-4">
                    <i class="fas fa-gift"></i> <strong>خصم ولاء مطبق!</strong> سيتم خصم <?= number_format($discount_amount, 2) ?> دج من الطلب.
                </div>
                <?php endif; ?>

                <div class="mb-4">
                    <label class="agree-box" for="agree">
                        <input type="checkbox" id="agree" name="agree" style="display:none;">
                        <span class="custom-check"></span>
                        <span class="agree-text">أوافق على <a href="#" style="color:#198754;text-decoration:underline;">الشروط والأحكام</a></span>
                    </label>
                    <style>
                    .agree-box {
                        display: flex;
                        align-items: center;
                        cursor: pointer;
                        border: 1.5px solid #eee;
                        border-radius: 8px;
                        padding: 12px 18px;
                        background: #f9f9f9;
                        transition: box-shadow 0.2s;
                        box-shadow: 0 2px 8px rgba(0,0,0,0.04);
                    }
                    .agree-box:hover {
                        box-shadow: 0 4px 16px rgba(25,135,84,0.08);
                        border-color: #198754;
                    }
                    .custom-check {
                        width: 24px;
                        height: 24px;
                        border: 2px solid #198754;
                        border-radius: 6px;
                        background: #fff;
                        margin-left: 12px;
                        position: relative;
                        transition: background 0.2s, border-color 0.2s;
                    }
                    #agree:checked + .custom-check {
                        background: #198754;
                        border-color: #198754;
                    }
                    #agree:checked + .custom-check:after {
                        content: '';
                        position: absolute;
                        left: 6px;
                        top: 2px;
                        width: 8px;
                        height: 14px;
                        border: solid #fff;
                        border-width: 0 3px 3px 0;
                        transform: rotate(45deg);
                        display: block;
                    }
                    .agree-text {
                        font-weight: 500;
                        color: #222;
                        font-size: 1.1rem;
                    }
                    </style>
                </div>



                <!-- زر إرسال النموذج تمت إزالته من هنا وتم نقله أسفل ملخص الطلب ليكون ظاهراً كما في التصميم -->
            </form>
        </div>

        <div class="col-md-6">
            <div class="card p-3">
                <h5>ملخص الطلب</h5>
                <div class="alert alert-warning">تنبيه: إذا لم يقم البائع أو المشتري بتأكيد الطلب خلال 24 ساعة، سيتم إلغاؤه تلقائياً.</div>
                <p>ثمن المنتجات: <strong><?= number_format($products_total,2) ?> دج</strong></p>
                <p>التوصيل: <strong><?= number_format($delivery_fee,2) ?> دج</strong></p>
                <hr>
                <?php if ($discount_amount > 0): ?>
                <p class="text-success"><i class="fas fa-gift"></i> الخصم (<?= $discount_percentage ?>%): <strong>-<?= number_format($discount_amount,2) ?> دج</strong></p>
                <hr>
                <?php endif; ?>
                <h4>المجموع النهائي: <strong id="finalTotalDisplay" class="<?= $discount_amount > 0 ? 'text-success' : '' ?>"><?= number_format($final_total_with_discount,2) ?> دج</strong></h4>
                <?php if ($discount_amount > 0): ?>
                <small class="text-success"><i class="fas fa-check-circle"></i> تم تطبيق خصم الولاء بنجاح!</small>
                <?php endif; ?>

                <h6 class="mt-3">العناصر</h6>
                <ul class="list-unstyled">
                    <?php foreach ($cart as $id => $item): ?>
                        <li class="d-flex align-items-center mb-2">
                            <img src="<?= htmlspecialchars($imageMap[$id] ?? ($item['image'] ?? 'uploads/products/placeholder.png')) ?>" style="width:60px;height:60px;object-fit:cover;border:1px solid #ddd;margin-right:12px" alt="">
                            <div>
                                <div><?= htmlspecialchars($item['name']) ?> × <?= $item['quantity'] ?></div>
                                <div class="text-muted small"><?= number_format($item['price'] * $item['quantity'],2) ?> دج</div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <div class="mt-3">
                    <button type="submit" form="checkoutForm" class="btn btn-success btn-lg w-100">
                        <i class="fas fa-credit-card"></i> تأكيد الطلب
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>

let deliveryFee = <?= json_encode((float)$delivery_fee) ?>;
let currentTotal = <?= json_encode((float)$final_total) ?>;

const wilayaSelect = document.getElementById('wilayaSelect');

wilayaSelect?.addEventListener('change', function(){
    const selectedOption = this.options[this.selectedIndex];
    const fee = parseFloat(selectedOption.dataset.fee || <?= json_encode((float)$delivery_fee) ?>);

    deliveryFee = fee;

    const productsTotal = <?= json_encode((float)$products_total) ?>;
    currentTotal = productsTotal + deliveryFee;

    const allParagraphs = document.querySelectorAll('div.card p');
    let deliveryFeeElem = null;
    
    allParagraphs.forEach(p => {
        if (p.textContent.includes('التوصيل:')) {
            deliveryFeeElem = p;
        }
    });
    
    if (deliveryFeeElem) {
        deliveryFeeElem.innerHTML = 'التوصيل: <strong>' + parseFloat(deliveryFee).toFixed(2) + ' دج</strong>';
    }

    const finalTotalElem = document.getElementById('finalTotalDisplay');
    if (finalTotalElem) {
        finalTotalElem.textContent = parseFloat(currentTotal).toFixed(2) + ' دج';
        finalTotalElem.dataset.baseTotal = currentTotal;
    }

    if (typeof updateLoyaltyPreview === 'function') {
        updateLoyaltyPreview();
    }
});

const FINAL_TOTAL = <?= json_encode((float)$final_total) ?>;
const PRODUCTS_TOTAL = <?= json_encode((float)$products_total) ?>;
const LOYALTY_DISCOUNT_PERCENT = <?= json_encode(($loyalty_info['available_discount'] > 0) ? $loyalty_info['available_discount'] : ( $loyalty_info['current_points'] >= POINTS_FOR_DISCOUNT ? DISCOUNT_PERCENTAGE : 0 )) ?>;

function formatDA(v){ return parseFloat(v).toFixed(2) + ' دج'; }

document.addEventListener('DOMContentLoaded', function(){
    const pmRadios = document.querySelectorAll('input[name="payment_method"]');
    const partialControls = document.getElementById('partialControls');
    const percent = document.getElementById('partialPercent');
    const percentDisplay = document.getElementById('partialPercentDisplay');
    const partialAmount = document.getElementById('partialAmount');
    const form = document.getElementById('checkoutForm');
    const usePointsCheckbox = document.getElementById('usePointsCheckbox');
    const finalTotalDisplay = document.getElementById('finalTotalDisplay');

    function updatePartialUI(){
        const selected = document.querySelector('input[name="payment_method"]:checked').value;
        if(selected === 'ccp'){
            partialControls.style.display = 'block';
            computePartial();
        } else {
            partialControls.style.display = 'none';
            partialAmount.value = '';
        }
    }

    function computePartial(){
        const p = parseFloat(percent.value || 0);
        percentDisplay.value = p + '%';
        const amt = (parseFloat(finalTotalDisplay.dataset.baseTotal || currentTotal) * p / 100).toFixed(2);
        partialAmount.value = amt;
    }

    function updateLoyaltyPreview(){
        const checked = usePointsCheckbox && usePointsCheckbox.checked;
        const productsBase = parseFloat(PRODUCTS_TOTAL);

        if(checked && LOYALTY_DISCOUNT_PERCENT > 0){
            const discount = productsBase * (LOYALTY_DISCOUNT_PERCENT/100);
            const newTotal = currentTotal - discount;

            finalTotalDisplay.innerText = formatDA(newTotal);
            finalTotalDisplay.classList.add('text-success');

            if (!document.getElementById('lpPreviewNote')){
                const note = document.createElement('div');
                note.id = 'lpPreviewNote';
                note.className = 'small text-muted mt-2';
                note.innerHTML = 'مجموع المنتجات: <strong>' + formatDA(productsBase) + '</strong> — خصم ' + LOYALTY_DISCOUNT_PERCENT + '%: <strong>' + formatDA(discount) + '</strong>';
                finalTotalDisplay.parentNode.insertBefore(note, finalTotalDisplay.nextSibling);
            } else {
                document.getElementById('lpPreviewNote').innerHTML = 'مجموع المنتجات: <strong>' + formatDA(productsBase) + '</strong> — خصم ' + LOYALTY_DISCOUNT_PERCENT + '%: <strong>' + formatDA(discount) + '</strong>';
            }
        } else {

            const base = parseFloat(finalTotalDisplay.dataset.baseTotal || FINAL_TOTAL);
            finalTotalDisplay.innerText = formatDA(base);
            finalTotalDisplay.classList.remove('text-success');
            const existing = document.getElementById('lpPreviewNote'); if(existing) existing.remove();
        }
        computePartial();
    }

    pmRadios.forEach(r => r.addEventListener('change', updatePartialUI));
    percent.addEventListener('input', computePartial);
    updatePartialUI();

    if (usePointsCheckbox) {

        finalTotalDisplay.dataset.baseTotal = currentTotal;
        usePointsCheckbox.addEventListener('change', updateLoyaltyPreview);
        updateLoyaltyPreview();
    }

    form.addEventListener('submit', function(e){
        const method = document.querySelector('input[name="payment_method"]:checked').value;
        if(method === 'ccp'){
            const amt = parseFloat(partialAmount.value || '0');
            const baseTotal = parseFloat(finalTotalDisplay.dataset.baseTotal || currentTotal);
            if(!(amt > 0 && amt < baseTotal)){
                e.preventDefault();
                alert('المبلغ الجزئي غير صالح. الرجاء اختيار نسبة أو مبلغ جزئي صحيح أقل من المجموع النهائي.');
            }
        }
    });
});
</script>

<?php include __DIR__ . '/includes/footer.php';
