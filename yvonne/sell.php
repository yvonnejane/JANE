<?php
require_once 'db.php';
requireLogin();

// Add password protection to staff page
$staff_password = getenv('STAFF_PASSWORD') ?: 'yvonne2024';
$staff_verified = isset($_SESSION['staff_verified']) && $_SESSION['staff_verified'] === true;

// Handle lock action
if (isset($_GET['action']) && $_GET['action'] === 'lock') {
    unset($_SESSION['staff_verified']);
    $staff_verified = false;
}

$password_error = '';
if (!$staff_verified && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'verify_staff_password') {
    $submitted_password = $_POST['staff_password'] ?? '';
    if ($submitted_password === $staff_password) {
        $_SESSION['staff_verified'] = true;
        $staff_verified = true;
    } else {
        $password_error = 'Invalid password';
    }
}

if (!$staff_verified):
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Access - <?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { display: flex; align-items: center; justify-content: center; min-height: 100vh; background: #f5f5f5; }
        .staff-password-box { background: white; padding: 40px; border-radius: 10px; box-shadow: 0 4px 20px rgba(0,0,0,0.1); text-align: center; max-width: 400px; width: 100%; }
        .staff-password-box h2 { margin-bottom: 20px; color: #333; }
        .staff-password-box input { width: 100%; padding: 12px; margin: 10px 0; border: 2px solid #ddd; border-radius: 5px; }
        .staff-password-box button { width: 100%; padding: 12px; background: #28a745; color: white; border: none; border-radius: 5px; cursor: pointer; }
        .staff-password-box button:hover { background: #218838; }
        .error { color: red; margin-top: 10px; }
    </style>
</head>
<body>
    <div class="staff-password-box">
        <i class="fas fa-user-lock" style="font-size: 48px; color: #28a745; margin-bottom: 20px;"></i>
        <h2>Staff Access Required</h2>
        <p style="color: #666; margin-bottom: 20px;">Enter password to access staff features</p>
        <form method="POST">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="verify_staff_password">
            <input type="password" name="staff_password" placeholder="Enter staff password" required>
            <?php if ($password_error): ?>
                <p class="error"><?php echo sanitize($password_error); ?></p>
            <?php endif; ?>
            <button type="submit"><i class="fas fa-sign-in-alt"></i> Access</button>
        </form>
    </div>
</body>
</html>
<?php
 exit();
endif;

$user = getCurrentUser();
$db = getDB();

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'complete_sale') {
    try {
        $db->beginTransaction();

        $customer_id = !empty($_POST['customer_id']) ? intval($_POST['customer_id']) : null;
        $payment_method = sanitize($_POST['payment_method']);
        $payment_status = sanitize($_POST['payment_status']);
        $notes = sanitize($_POST['notes']);
        $items = json_decode($_POST['items'], true);

        if (empty($items)) {
            throw new Exception("No items in cart");
        }
        
        // Validate inventory - check stock levels before processing
        foreach ($items as $item) {
            $part_id = $item['id'];
            $quantity = $item['quantity'];
            
            // Get current stock level
            $sql = "SELECT part_name, quantity_in_stock FROM parts WHERE id = ?";
            $part = $db->fetchOne($sql, [$part_id]);
            
            if (!$part) {
                throw new Exception("Part not found: ID " . $part_id);
            }
            
            if ($part['quantity_in_stock'] < $quantity) {
                throw new Exception("Insufficient stock for '" . $part['part_name'] . "'. Available: " . $part['quantity_in_stock'] . ", Requested: " . $quantity);
            }
        }

        $invoice_number = generateInvoiceNumber();
        $subtotal = 0;

        foreach ($items as $item) {
            $subtotal += $item['quantity'] * $item['price'];
        }

        $tax_rate = 0.16;
        $tax_amount = $subtotal * $tax_rate;
        $discount_amount = floatval($_POST['discount'] ?? 0);
        $total_amount = $subtotal + $tax_amount - $discount_amount;

        $sql = "INSERT INTO sales (invoice_number, customer_id, subtotal, tax_amount, discount_amount, total_amount, payment_method, payment_status, notes, created_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $db->query($sql, [
            $invoice_number,
            $customer_id,
            $subtotal,
            $tax_amount,
            $discount_amount,
            $total_amount,
            $payment_method,
            $payment_status,
            $notes,
            $user['id']
        ]);
        $sale_id = $db->lastInsertId();

        foreach ($items as $item) {
            $part_id = $item['id'];
            $quantity = $item['quantity'];
            $unit_price = $item['price'];
            $total_price = $quantity * $unit_price;

            $sql = "INSERT INTO sale_items (sale_id, part_id, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?)";
            $db->query($sql, [$sale_id, $part_id, $quantity, $unit_price, $total_price]);

            $sql = "UPDATE parts SET quantity_in_stock = quantity_in_stock - ? WHERE id = ?";
            $db->query($sql, [$quantity, $part_id]);

            $sql = "UPDATE parts SET status = CASE 
                    WHEN quantity_in_stock = 0 THEN 'out_of_stock' 
                    WHEN quantity_in_stock <= reorder_level THEN 'low_stock' 
                    ELSE 'available' END 
                    WHERE id = ?";
            $db->query($sql, [$part_id]);

            $sql = "INSERT INTO stock_movements (part_id, movement_type, quantity, reference_number, notes, performed_by) 
                    VALUES (?, 'sale', ?, ?, ?, ?)";
            $db->query($sql, [$part_id, -$quantity, $invoice_number, "Sale transaction", $user['id']]);
        }

        $db->commit();
        logActivity($user['id'], 'New Sale', "Completed sale: $invoice_number - " . formatCurrency($total_amount));
        
        header("Location: sell.php?success=" . urlencode("Sale completed! Invoice: $invoice_number"));
        exit();

    } catch (Exception $e) {
        $db->rollback();
        $message = 'Error: ' . $e->getMessage();
        $message_type = 'error';
    }
}

$sql = "SELECT * FROM customers WHERE status = 'active' ORDER BY customer_name";
$customers = $db->fetchAll($sql);

$sql = "SELECT * FROM parts WHERE quantity_in_stock > 0 ORDER BY part_name";
$products = $db->fetchAll($sql);

$sql = "SELECT * FROM categories ORDER BY category_name";
$categories = $db->fetchAll($sql);

$current_page = 'sell';
$success = $_GET['success'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Sale - <?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <div class="sidebar">
        <div class="sidebar-header">
            <div class="logo">
                <i class="fas fa-cogs"></i>
                <span>Auto Parts</span>
            </div>
        </div>

        <nav class="sidebar-nav">
            <a href="dashboard.php" class="nav-item <?php echo $current_page === 'dashboard' ? 'active' : ''; ?>">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>

            <a href="inventory.php" class="nav-item <?php echo $current_page === 'inventory' ? 'active' : ''; ?>">
                <i class="fas fa-boxes"></i>
                <span>Inventory</span>
            </a>

            <a href="sell.php" class="nav-item <?php echo $current_page === 'sell' ? 'active' : ''; ?>">
                <i class="fas fa-shopping-cart"></i>
                <span>New Sale</span>
            </a>

            <?php if (isAdmin()): ?>
            <a href="manage_users.php" class="nav-item <?php echo $current_page === 'manage_users' ? 'active' : ''; ?>">
                <i class="fas fa-users"></i>
                <span>Users</span>
            </a>
            <?php endif; ?>

            <?php if (isAdmin()): ?>
            <a href="admin.php" class="nav-item <?php echo $current_page === 'admin' ? 'active' : ''; ?>">
                <i class="fas fa-user-shield"></i>
                <span>Admin</span>
            </a>
            <?php endif; ?>

            <div class="nav-divider"></div>

            <a href="logout.php" class="nav-item logout">
                <i class="fas fa-sign-out-alt"></i>
                <span>Logout</span>
            </a>
        </nav>

        <div class="sidebar-footer">
            <div class="user-info">
                <div class="user-avatar">
                    <i class="fas fa-user"></i>
                </div>
                <div class="user-details">
                    <div class="user-name"><?php echo sanitize($user['full_name']); ?></div>
                    <div class="user-role"><?php echo ucfirst($user['role']); ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="main-content">
        <div class="page-header">
            <h1><i class="fas fa-shopping-cart"></i> New Sale</h1>
            <a href="?action=lock" class="btn btn-warning" style="margin-left: auto;"><i class="fas fa-lock"></i> Lock</a>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo sanitize($success); ?>
            </div>
        <?php endif; ?>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                <?php echo sanitize($message); ?>
            </div>
        <?php endif; ?>

        <div class="sale-container">
            <div class="sale-products">
                <div class="filter-bar">
                    <input type="text" id="searchProduct" placeholder="Search products..." class="search-input">
                    <select id="categoryFilter" class="filter-select">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo $cat['id']; ?>"><?php echo sanitize($cat['category_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="products-grid" id="productsGrid">
                    <?php foreach ($products as $product): ?>
                        <div class="product-card" data-id="<?php echo $product['id']; ?>"
                             data-name="<?php echo sanitize($product['part_name']); ?>"
                             data-price="<?php echo $product['selling_price']; ?>"
                             data-stock="<?php echo $product['quantity_in_stock']; ?>"
                             data-category="<?php echo $product['category_id']; ?>"
                             onclick='addToCart(<?php echo json_encode($product, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                            <div class="product-name"><?php echo sanitize($product['part_name']); ?></div>
                            <div class="product-meta">
                                <span class="product-price"><?php echo formatCurrency($product['selling_price']); ?></span>
                                <span class="product-stock">Stock: <?php echo $product['quantity_in_stock']; ?></span>
                            </div>
                            <div class="product-number"><?php echo sanitize($product['part_number']); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="sale-cart">
                <div class="cart-header">
                    <h2><i class="fas fa-shopping-basket"></i> Cart</h2>
                    <button class="btn btn-secondary btn-sm" onclick="clearCart()">Clear</button>
                </div>

                <form method="POST" id="saleForm">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="complete_sale">
                    <input type="hidden" name="items" id="cartItems">

                    <div class="cart-items" id="cartItemsContainer">
                        <div class="empty-cart">
                            <i class="fas fa-shopping-cart"></i>
                            <p>Click products to add them</p>
                        </div>
                    </div>

                    <div class="cart-summary">
                        <div class="summary-row">
                            <span>Subtotal:</span>
                            <span id="subtotal">0.00</span>
                        </div>
                        <div class="summary-row">
                            <span>Tax (16%):</span>
                            <span id="tax">0.00</span>
                        </div>
                        <div class="summary-row">
                            <span>Discount:</span>
                            <input type="number" name="discount" id="discount" value="0" min="0" step="0.01" onchange="updateTotals()">
                        </div>
                        <div class="summary-row total">
                            <span>Total:</span>
                            <span id="total">0.00</span>
                        </div>
                    </div>

                    <div class="cart-customer">
                        <div class="form-group">
                            <label>Customer</label>
                            <select name="customer_id" id="customerSelect">
                                <option value="">Walk-in Customer</option>
                                <?php foreach ($customers as $cust): ?>
                                    <option value="<?php echo $cust['id']; ?>"><?php echo sanitize($cust['customer_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Payment Method</label>
                            <select name="payment_method" required>
                                <option value="cash">Cash</option>
                                <option value="card">Card</option>
                                <option value="credit">Credit</option>
                                <option value="bank_transfer">Bank Transfer</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Payment Status</label>
                            <select name="payment_status" required>
                                <option value="paid">Paid</option>
                                <option value="pending">Pending</option>
                                <option value="partial">Partial</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Notes</label>
                            <textarea name="notes" rows="2" placeholder="Any special instructions..."></textarea>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-success btn-block" id="completeSaleBtn" disabled>
                        <i class="fas fa-check"></i> Complete Sale
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        let cart = [];
        const taxRate = 0.16;

        function addToCart(product) {
            if (product.quantity_in_stock <= 0) {
                alert('This item is out of stock');
                return;
            }

            const existingItem = cart.find(item => item.id === product.id);

            if (existingItem) {
                if (existingItem.quantity >= product.quantity_in_stock) {
                    alert('Maximum stock reached');
                    return;
                }
                existingItem.quantity++;
            } else {
                cart.push({
                    id: product.id,
                    name: product.part_name,
                    price: parseFloat(product.selling_price),
                    stock: product.quantity_in_stock,
                    quantity: 1
                });
            }

            renderCart();
        }

        function removeFromCart(productId) {
            cart = cart.filter(item => item.id !== productId);
            renderCart();
        }

        function updateQuantity(productId, change) {
            const item = cart.find(i => i.id === productId);
            if (item) {
                const newQty = item.quantity + change;
                if (newQty <= 0) {
                    removeFromCart(productId);
                } else if (newQty <= item.stock) {
                    item.quantity = newQty;
                    renderCart();
                } else {
                    alert('Maximum stock reached');
                }
            }
        }

        function clearCart() {
            if (confirm('Are you sure you want to clear the cart?')) {
                cart = [];
                renderCart();
            }
        }

        function renderCart() {
            const container = document.getElementById('cartItemsContainer');
            
            if (cart.length === 0) {
                container.innerHTML = `
                    <div class="empty-cart">
                        <i class="fas fa-shopping-cart"></i>
                        <p>Click products to add them</p>
                    </div>
                `;
                document.getElementById('completeSaleBtn').disabled = true;
            } else {
                let html = '';
                cart.forEach(item => {
                    html += `
                        <div class="cart-item">
                            <div class="cart-item-info">
                                <div class="cart-item-name">${item.name}</div>
                                <div class="cart-item-price">${formatCurrency(item.price)} each</div>
                            </div>
                            <div class="cart-item-quantity">
                                <button onclick="updateQuantity(${item.id}, -1)">-</button>
                                <span>${item.quantity}</span>
                                <button onclick="updateQuantity(${item.id}, 1)">+</button>
                            </div>
                            <div class="cart-item-total">${formatCurrency(item.price * item.quantity)}</div>
                            <button class="cart-item-remove" onclick="removeFromCart(${item.id})">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    `;
                });
                container.innerHTML = html;
                document.getElementById('completeSaleBtn').disabled = false;
            }

            document.getElementById('cartItems').value = JSON.stringify(cart);
            updateTotals();
        }

        function updateTotals() {
            const subtotal = cart.reduce((sum, item) => sum + (item.price * item.quantity), 0);
            const tax = subtotal * taxRate;
            const discount = parseFloat(document.getElementById('discount').value) || 0;
            const total = subtotal + tax - discount;

            document.getElementById('subtotal').textContent = formatCurrency(subtotal);
            document.getElementById('tax').textContent = formatCurrency(tax);
            document.getElementById('total').textContent = formatCurrency(total);
        }

        function formatCurrency(amount) {
            return amount.toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,');
        }

        document.getElementById('searchProduct').addEventListener('input', function(e) {
            filterProducts();
        });

        document.getElementById('categoryFilter').addEventListener('change', function() {
            filterProducts();
        });

        function filterProducts() {
            const search = document.getElementById('searchProduct').value.toLowerCase();
            const category = document.getElementById('categoryFilter').value;
            const cards = document.querySelectorAll('.product-card');

            cards.forEach(card => {
                const name = card.dataset.name.toLowerCase();
                const cardCategory = card.dataset.category;
                const matchesSearch = name.includes(search);
                const matchesCategory = !category || cardCategory === category;

                card.style.display = matchesSearch && matchesCategory ? 'block' : 'none';
            });
        }

        document.getElementById('saleForm').addEventListener('submit', function(e) {
            if (cart.length === 0) {
                e.preventDefault();
                alert('Please add items to cart');
            }
        });
    </script>
</body>
</html>
