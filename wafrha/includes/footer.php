    </div>
    <footer class="footer">
        <div class="container">
            <div class="row">
                <div class="col-md-6">
                    <h5><i class="fas fa-store"></i> Wafrha.dz</h5>
                    <p>وفر بذكاء، لا تدعها تذهب هباءً</p>
                    <p>Save Smart, Don't Let It Go to Waste</p>
                </div>
                <div class="col-md-6 text-end">
                    <h5>روابط سريعة</h5>
                    <ul class="list-unstyled">
                        <li><a href="<?php echo SITE_URL; ?>/products.php" class="text-white">المنتجات</a></li>
                        <li><a href="<?php echo SITE_URL; ?>/auth/register.php" class="text-white">إنشاء حساب</a></li>
                    </ul>
                </div>
            </div>
            <hr style="border-color: var(--border-color);">
            <div class="text-center">
                <p>&copy; <?php echo date('Y'); ?> Wafrha.dz. جميع الحقوق محفوظة.</p>
            </div>
        </div>
    </footer>
    <script src="<?php echo SITE_URL; ?>/assets/libs/bootstrap.bundle.min.js"></script>
    <script>
        
        (function() {
            const themeToggle = document.getElementById('themeToggle');
            const themeIcon = document.getElementById('themeIcon');
            const themeText = document.getElementById('themeText');
            const body = document.body;
            
            
            const savedTheme = localStorage.getItem('theme');
            const currentTheme = savedTheme || 'dark-theme';
            
            
            function applyTheme(theme) {
                if (theme === 'light-theme') {
                    body.classList.add('light-theme');
                    body.classList.remove('dark-theme');
                    themeIcon.className = 'fas fa-sun';
                    themeText.textContent = 'الوضع الفاتح';
                } else {
                    body.classList.add('dark-theme');
                    body.classList.remove('light-theme');
                    themeIcon.className = 'fas fa-moon';
                    themeText.textContent = 'الوضع الداكن';
                }
            }
            
            
            applyTheme(currentTheme);
            
            
            if (themeToggle) {
                themeToggle.addEventListener('click', function() {
                    const isLight = body.classList.contains('light-theme');
                    const newTheme = isLight ? 'dark-theme' : 'light-theme';
                    localStorage.setItem('theme', newTheme);
                    applyTheme(newTheme);
                });
            }
        })();

        
        function updateCartQuantity(productId, quantity) {
            if (quantity < 1) {
                quantity = 1;
                document.querySelector(`.cart-qty-input[data-product-id="${productId}"]`).value = 1;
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
                    
                    const price = parseFloat(document.querySelector(`.cart-qty-input[data-product-id="${productId}"]`).dataset.price);
                    const subtotal = price * quantity;
                    const subtotalElement = document.querySelector(`.item-subtotal[data-product-id="${productId}"]`);
                    if (subtotalElement) {
                        subtotalElement.textContent = subtotal.toFixed(2) + ' دج';
                    }

                    
                    updateCartTotal();
                } else {
                    alert('حدث خطأ: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('حدث خطأ أثناء تحديث الكمية');
            });
        }

        function updateCartQuantityDropdown(productId, quantity) {
            if (quantity < 1) {
                quantity = 1;
            }

            
            const priceInput = document.querySelector(`.cart-qty-input[data-product-id="${productId}"]`);
            if (priceInput) {
                const price = parseFloat(priceInput.dataset.price);
                const subtotal = price * quantity;
                const subtotalElement = document.querySelector(`.item-subtotal[data-product-id="${productId}"]`);
                if (subtotalElement) {
                    subtotalElement.textContent = subtotal.toFixed(2) + ' دج';
                }
                
                updateCartTotal();
            }
        }

        function updateCartTotal() {
            let total = 0;
            document.querySelectorAll('.item-subtotal').forEach(function(element) {
                const text = element.textContent.replace(' دج', '').replace(/,/g, '').trim();
                const value = parseFloat(text);
                if (!isNaN(value)) {
                    total += value;
                }
            });

            const totalElement = document.querySelector('.cart-total');
            if (totalElement) {
                totalElement.textContent = total.toFixed(2) + ' دج';
            }
        }

        function confirmDeleteItem(productId, productName) {
            if (confirm('هل أنت متأكد من حذف "' + productName + '" من السلة؟')) {
                deleteCartItem(productId);
            }
        }

        function deleteCartItem(productId) {
            const formData = new FormData();
            formData.append('product_id', productId);

            fetch('<?php echo SITE_URL; ?>/remove_from_cart.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    
                    const cartItem = document.querySelector(`.cart-item[data-product-id="${productId}"]`);
                    if (cartItem) {
                        cartItem.remove();
                    }

                    
                    updateCartBadge();

                    
                    updateCartTotal();

                    
                    const cartItems = document.querySelectorAll('.cart-item');
                    if (cartItems.length === 0) {
                        location.reload();
                    }
                } else {
                    alert('حدث خطأ: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('حدث خطأ أثناء حذف المنتج');
            });
        }

        function updateCartBadge() {
            const cartItems = document.querySelectorAll('.cart-item');
            let badge = document.querySelector('.nav-item.dropdown .nav-link .badge');
            const cartLink = document.querySelector('.nav-item.dropdown .nav-link');

            if (cartItems.length === 0) {
                if (badge) badge.remove();
            } else {
                if (!badge) {
                    const span = document.createElement('span');
                    span.className = 'position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger';
                    span.style.fontSize = '0.7rem';
                    span.textContent = cartItems.length;
                    if (cartLink) cartLink.appendChild(span);
                } else {
                    badge.textContent = cartItems.length;
                }
            }
        }
    </script>
</body>
</html>

