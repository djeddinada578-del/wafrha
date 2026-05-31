<?php
require_once __DIR__ . '/config/config.php';


if (!isLoggedIn()) {
    header('Location: ' . SITE_URL . '/auth/login.php');
    exit;
}

if (!isBuyer()) {
    header('Location: ' . SITE_URL . '/index.php');
    exit;
}

$page_title = 'سلة المشتريات';
include __DIR__ . '/includes/header.php';


$cart = isset($_SESSION['cart']) ? $_SESSION['cart'] : [];
$cart_total = 0;


$conn = getDBConnection();


$cart_items = [];
if (!empty($cart)) {
    foreach ($cart as $product_id => $item) {
        
        $stmt = $conn->prepare("SELECT * FROM products WHERE id = ? AND status = 'active'");
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $product = $result->fetch_assoc();
        $stmt->close();
        
        if ($product) {
            $item['id'] = $product_id;
            $item['available_quantity'] = $product['quantity'];
            $item['product_name'] = $product['name'];
            $item['image'] = $product['image'];
            $item['subtotal'] = $item['price'] * $item['quantity'];
            $cart_items[] = $item;
            $cart_total += $item['subtotal'];
        }
    }
}

$conn->close();
?>

<div class="container py-5">
    <div class="row">
        <div class="col-12">
            <h1 class="mb-4" style="color: var(--text-light);">
                <i class="fas fa-shopping-cart"></i> سلة المشتريات
            </h1>
        </div>
    </div>

    <?php if (empty($cart_items)): ?>
    <div class="row">
        <div class="col-12">
            <div class="alert alert-info text-center py-5" role="alert" style="background: linear-gradient(135deg, rgba(220, 53, 69, 0.1) 0%, rgba(0, 0, 0, 0.3) 100%); border: 2px solid var(--border-color); border-radius: 15px;">
                <i class="fas fa-shopping-cart fa-3x mb-3" style="color: var(--text-muted);"></i>
                <h4 style="color: var(--text-light);">السلة فارغة</h4>
                <p style="color: var(--text-muted);">لم تقم بإضافة أي منتجات إلى السلة حتى الآن.</p>
                <a href="<?php echo SITE_URL; ?>/products.php" class="btn btn-primary mt-3">
                    <i class="fas fa-shopping-bag"></i> ابدأ التسوق
                </a>
            </div>
        </div>
    </div>
    <?php else: ?>
    <div class="row">
        <!-- Cart Items -->
        <div class="col-lg-8 mb-4">
            <div class="card" style="border: 2px solid var(--border-color); border-radius: 10px; background: rgba(255, 255, 255, 0.05);">
                <div class="card-body p-0">
                    <?php foreach ($cart_items as $item):
                        $img_src = $item['image'] ?? '';
                        if (preg_match('/^https?:\/\//i', $img_src)) {
                        } elseif (empty($img_src)) {
                            $img_src = UPLOAD_URL . 'products/placeholder.png';
                        } else {
                            $img_src = UPLOAD_URL . 'products/' . $img_src;
                        }
                    ?>
                    <div class="row g-0 p-3 border-bottom cart-item-row" data-product-id="<?php echo htmlspecialchars($item['id']); ?>" style="border-color: var(--border-color);">
                        <div class="col-md-2">
                            <img src="<?php echo htmlspecialchars($img_src); ?>" 
                                 alt="<?php echo htmlspecialchars($item['product_name']); ?>" 
                                 class="img-fluid rounded"
                                 style="width: 100%; height: 120px; object-fit: cover; border: 2px solid var(--border-color);">
                        </div>
                        <div class="col-md-4 ps-3">
                            <h5 style="color: var(--text-light);">
                                <?php echo htmlspecialchars($item['product_name']); ?>
                            </h5>
                            <p class="mb-2" style="color: var(--text-muted);">
                                <small>السعر الواحد: <span class="text-primary" style="color: var(--primary-color); font-weight: bold;"><?php echo number_format($item['price'], 2); ?> دج</span></small>
                            </p>
                            <p class="mb-0" style="color: var(--text-muted); font-size: 0.9rem;">
                                <small>المتوفر: <?php echo $item['available_quantity']; ?> وحدة</small>
                            </p>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" style="color: var(--text-muted); font-size: 0.9rem;">الكمية:</label>
                            <div class="input-group">
                                <button class="btn btn-sm" 
                                        onclick="decreaseQuantity(<?php echo intval($item['id']); ?>)"
                                        style="background: var(--primary-color); border-color: var(--primary-color); color: white;">
                                    <i class="fas fa-minus"></i>
                                </button>
                                <input type="number" 
                                       class="form-control text-center cart-qty-input" 
                                       id="qty_<?php echo intval($item['id']); ?>"
                                       value="<?php echo intval($item['quantity']); ?>" 
                                       min="1" 
                                       max="<?php echo intval($item['available_quantity']); ?>"
                                       data-product-id="<?php echo intval($item['id']); ?>"
                                       data-price="<?php echo floatval($item['price']); ?>"
                                       onchange="updateQuantity(<?php echo intval($item['id']); ?>, this.value)"
                                       style="background: rgba(255, 255, 255, 0.1); color: var(--text-light); border-color: var(--border-color);">
                                <button class="btn btn-sm" 
                                        onclick="increaseQuantity(<?php echo intval($item['id']); ?>, <?php echo intval($item['available_quantity']); ?>)"
                                        style="background: var(--primary-color); border-color: var(--primary-color); color: white;">
                                    <i class="fas fa-plus"></i>
                                </button>
                            </div>
                        </div>
                        <div class="col-md-2 text-center">
                            <p class="mb-2" style="color: var(--text-muted); font-size: 0.9rem;">المجموع</p>
                            <p class="mb-0" style="color: var(--primary-color); font-size: 1.1rem; font-weight: bold;" data-product-id="<?php echo intval($item['id']); ?>">
                                <?php echo number_format($item['subtotal'], 2); ?> دج
                            </p>
                        </div>
                        <div class="col-md-1 text-center">
                            <button class="btn btn-sm btn-danger" 
                                    onclick="confirmDeleteItem(<?php echo intval($item['id']); ?>, '<?php echo htmlspecialchars(addslashes($item['product_name'])); ?>')"
                                    title="حذف المنتج"
                                    style="background: var(--primary-color); border-color: var(--primary-color);">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Cart Summary -->
        <div class="col-lg-4">
            <div class="card" style="border: 2px solid var(--border-color); border-radius: 10px; background: rgba(255, 255, 255, 0.05); position: sticky; top: 20px;">
                <div class="card-header" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--accent-color) 100%); border: none; border-radius: 8px 8px 0 0;">
                    <h5 class="mb-0" style="color: white; font-weight: bold;">
                        <i class="fas fa-receipt"></i> ملخص الطلب
                    </h5>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span style="color: var(--text-light);">عدد المنتجات:</span>
                        <span style="color: var(--primary-color); font-weight: bold;"><?php echo count($cart_items); ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span style="color: var(--text-light);">إجمالي المنتجات:</span>
                        <span id="products-total" style="color: var(--primary-color); font-weight: bold; font-size: 1.1rem;">
                            <?php echo number_format($cart_total, 2); ?> دج
                        </span>
                    </div>
                    <hr style="border-color: var(--border-color);">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <span style="color: var(--text-light); font-size: 1.1rem; font-weight: bold;">المجموع الكلي:</span>
                        <span style="color: var(--primary-color); font-size: 1.3rem; font-weight: bold;">
                            <?php echo number_format($cart_total, 2); ?> دج
                        </span>
                    </div>

                    <?php if ($cart_total < MIN_ORDER_AMOUNT): ?>
                    <div class="alert alert-warning mb-3" style="background: linear-gradient(135deg, rgba(255, 193, 7, 0.1) 0%, rgba(255, 193, 7, 0.05) 100%); border: 2px solid #ffc107; border-radius: 8px;">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <i class="fas fa-exclamation-triangle" style="color: #ffc107; font-size: 1.3rem; flex-shrink: 0;"></i>
                            <div style="color: #333;">
                                <strong>تكلفة التوصيل مرتفعة مقارنة بطلبك</strong>
                                <div style="font-size: 0.9rem; color: #555; margin-top: 5px;">
                                    إجمالي طلبك: <strong><?php echo number_format($cart_total, 2); ?> دج</strong>
                                    <br>تكلفة التوصيل: <strong>400 دج</strong>
                                </div>
                                <div style="color: #d9534f; margin-top: 8px; font-size: 0.85rem;">
                                    💡 نصيحة: لتوفير المال، نصيحك بشراء على الأقل 8 قطع على الأقل!
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <button class="btn w-100 mb-2" id="checkoutBtn"
                       style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--accent-color) 100%); border: none; color: white; font-weight: bold; padding: 12px; border-radius: 5px; transition: all 0.3s;" onclick="handleCheckout()">
                        <i class="fas fa-check-circle"></i> تابع الشراء
                    </button>
                    
                    <a href="<?php echo SITE_URL; ?>/products.php" class="btn btn-outline-secondary w-100">
                        <i class="fas fa-shopping-bag"></i> المزيد من المنتجات
                    </a>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="row mt-5">
        <div class="col-12">
            <a href="<?php echo SITE_URL; ?>/index.php" class="btn btn-link" style="color: var(--primary-color);">
                <i class="fas fa-arrow-right"></i> العودة إلى الرئيسية
            </a>
        </div>
    </div>
</div>

<!-- High Delivery Fee Warning Modal -->
<div class="modal fade" id="deliveryWarningModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content" style="border: 3px solid var(--primary-color); border-radius: 15px;
               background: var(--card-bg);">
            <div class="modal-header" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--accent-color) 100%);
                   border: none; border-radius: 12px 12px 0 0;">
                <h5 class="modal-title" style="color: white; font-weight: bold;">
                    <i class="fas fa-exclamation-circle" style="margin-left: 8px;"></i>
                    تنبيه: تكلفة التوصيل مرتفعة مقارنة بطلبك
                </h5>
            </div>
            <div class="modal-body" style="background: var(--card-bg); color: var(--text-light); padding: 25px;">
                <div class="text-center mb-4">
                    <div style="font-size: 2.5rem; margin-bottom: 15px;">⚠️</div>
                </div>
                
<div class="alert alert-info"
     style="background: rgba(23, 162, 184, 0.1); border: 2px solid #17a2b8;">

    <p class="mb-2" style="color: var(--text-light); font-size: 0.95rem;">
        <strong>إجمالي طلبك:</strong>
        <span id="warningCartTotal"
              style="color: var(--primary-color); font-weight: bold;">
              0
        </span> دج
    </p>

    <p class="mb-0" style="color: var(--text-light); font-size: 0.95rem;">
        <strong>تكلفة التوصيل:</strong>
        <span id="warningDeliveryFee"
              style="color: var(--primary-color); font-weight: bold;">
              400
        </span> دج
    </p>

</div>

<div style="background: rgba(255, 193, 7, 0.1);
            border-left: 4px solid #ffc107;
            padding: 15px;">

    <p style="color: var(--text-light);
              margin: 0;
              font-size: 0.9rem;
              line-height: 1.6;">

        🔔 <strong>تكلفة التوصيل أعلى من سعر المنتجات!</strong>
        <br><br>
        💡 <strong>نصيحة:</strong>
        لتوفير المال، ننصحك بشراء
        <span id="recommendedQty"
              style="color: var(--primary-color); font-weight: bold;">
              2
        </span>
        قطعة على الأقل

    </p>

</div>

                <p style="color: var(--text-muted); font-size: 0.85rem; text-align: center; margin: 0;">
                    هل تريد المتابعة في أي حال؟
                </p>
            </div>
            <div class="modal-footer" style="background: var(--card-bg); border-top: 2px solid var(--border-color); border-radius: 0 0 12px 12px; padding: 15px;">
                <button type="button" class="btn" onclick="goBackToCart()" style="background: var(--text-muted); color: white; border: none; padding: 8px 20px; border-radius: 5px; font-weight: bold;">
                    <i class="fas fa-arrow-right"></i> العودة للسلة
                </button>
                <button type="button" class="btn" onclick="proceedToCheckout()" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--accent-color) 100%); color: white; border: none; padding: 8px 20px; border-radius: 5px; font-weight: bold;">
                    <i class="fas fa-check-circle"></i> متابعة الطلب
                </button>
            </div>
        </div>
    </div>
</div>

<script>
const DELIVERY_FEE = 400;
const cartTotal = <?php echo floatval($cart_total); ?>;


function handleCheckout() {
    
    if (cartTotal < (DELIVERY_FEE * 2)) {
        showDeliveryWarning();
    } else {
        proceedToCheckout();
    }
}


function showDeliveryWarning() {
    
    const recommendedTotal = DELIVERY_FEE * 2;
    let recommendedQty = 2;
    
    
    <?php if (!empty($cart_items)): ?>
    const firstProductPrice = <?php echo floatval($cart_items[0]['price']); ?>;
    recommendedQty = Math.ceil(recommendedTotal / firstProductPrice);
    <?php endif; ?>
    
    
    document.getElementById('warningCartTotal').textContent = cartTotal.toLocaleString('ar-SA', { maximumFractionDigits: 2 });
    document.getElementById('recommendedQty').textContent = recommendedQty;
    
    
    const modal = new bootstrap.Modal(document.getElementById('deliveryWarningModal'));
    modal.show();
}


function goBackToCart() {
    const modal = bootstrap.Modal.getInstance(document.getElementById('deliveryWarningModal'));
    if (modal) {
        modal.hide();
    }
}


function proceedToCheckout() {
    window.location.href = '<?php echo SITE_URL; ?>/checkout.php';
}


function updateQuantity(productId, quantity) {
    quantity = parseInt(quantity);
    
    if (quantity < 1) {
        quantity = 1;
    }
    
    
    const row = document.querySelector(`[data-product-id="${productId}"]`);
    const maxQty = parseInt(row.querySelector('input[type="number"]').getAttribute('max'));
    
    if (quantity > maxQty) {
        alert('الكمية المتاحة غير كافية');
        quantity = maxQty;
        document.getElementById('qty_' + productId).value = quantity;
    }
    
    
    const formData = new FormData();
    formData.append('product_id', productId);
    formData.append('quantity', quantity);
    
    fetch('<?php echo SITE_URL; ?>/update_cart_session.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert(data.message || 'حدث خطأ');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('حدث خطأ في تحديث الكمية');
    });
}


function increaseQuantity(productId, maxQty) {
    const input = document.getElementById('qty_' + productId);
    let qty = parseInt(input.value) + 1;
    
    if (qty > maxQty) {
        alert('الكمية المتاحة غير كافية');
        return;
    }
    
    input.value = qty;
    updateQuantity(productId, qty);
}


function decreaseQuantity(productId) {
    const input = document.getElementById('qty_' + productId);
    let qty = parseInt(input.value) - 1;
    
    if (qty < 1) {
        qty = 1;
    }
    
    input.value = qty;
    updateQuantity(productId, qty);
}


function confirmDeleteItem(productId, productName) {
    if (confirm('هل تريد بالفعل حذف ' + productName + ' من السلة؟')) {
        deleteItem(productId);
    }
}

function deleteItem(productId) {
    const formData = new FormData();
    formData.append('product_id', productId);
    
    fetch('<?php echo SITE_URL; ?>/remove_from_cart.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert(data.message || 'حدث خطأ');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('حدث خطأ في حذف المنتج');
    });
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
