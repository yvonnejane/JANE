a<?php
require_once 'db.php';
requireAdmin();

// Extra admin panel password check
$admin_panel_password = getenv('ADMIN_PANEL_PASSWORD') ?: ($_ENV['ADMIN_PANEL_PASSWORD'] ?? 'yvonne2024');
$panel_verified = isset($_SESSION['admin_panel_verified']) && $_SESSION['admin_panel_verified'] === true;

// Handle lock action
if (isset($_GET['action']) && $_GET['action'] === 'lock') {
    unset($_SESSION['admin_panel_verified']);
    $panel_verified = false;
}

// Handle password verification
$password_error = '';
if (!$panel_verified && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'verify_password') {
    // DEBUG: Write detailed log to file (before trim)
    $debug = "=== " . date('Y-m-d H:i:s') . " ===\n";
    $debug .= "Expected (from env): [" . $admin_panel_password . "] len=" . strlen($admin_panel_password) . "\n";
    $raw_submitted = $_POST['admin_password'] ?? '';
    $debug .= "Submitted raw: [" . $raw_submitted . "] len=" . strlen($raw_submitted) . "\n";
    $debug .= "After trim: [" . trim($raw_submitted) . "] len=" . strlen(trim($raw_submitted)) . "\n";
    $debug .= "CSRF token (session): " . ($_SESSION['csrf_token'] ?? 'NOT SET') . "\n";
    $debug .= "CSRF token (form): " . ($_POST['csrf_token'] ?? 'NOT SET') . "\n";
    $debug .= "CSRF valid: " . (verify_csrf_token($_POST['csrf_token'] ?? '') ? 'YES' : 'NO') . "\n";
    
    // Verify CSRF token
    $submitted_token = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($submitted_token)) {
        $password_error = 'Invalid request. Please try again.';
        $debug .= "Result: CSRF FAIL\n";
    } else {
        $submitted_password = trim($_POST['admin_password'] ?? '');
        if ($submitted_password === $admin_panel_password) {
            $_SESSION['admin_panel_verified'] = true;
            $panel_verified = true;
            $debug .= "Result: PASSWORD CORRECT (after trim)\n";
        } else {
            $password_error = 'Invalid admin panel password';
            $debug .= "Result: PASSWORD MISMATCH (after trim)\n";
            // Show byte-by-byte for first 20 chars
            for ($i = 0; $i < min(20, max(strlen($submitted_password), strlen($admin_panel_password))); $i++) {
                $a = $i < strlen($submitted_password) ? ord($submitted_password[$i]) : '--';
                $b = $i < strlen($admin_panel_password) ? ord($admin_panel_password[$i]) : '--';
                $mark = ($a === $b) ? '' : ' <<< DIFF';
                $debug .= "  byte $i: sub=$a exp=$b$mark\n";
            }
        }
    }
    $debug .= "\n";
    file_put_contents('admin_password_debug.log', $debug, FILE_APPEND);
}

$user = getCurrentUser();
$db = getDB();

// If not verified, show password form
if (!$panel_verified):
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - <?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { display: flex; align-items: center; justify-content: center; min-height: 100vh; background: #f5f5f5; }
        .admin-password-box { background: white; padding: 40px; border-radius: 10px; box-shadow: 0 4px 20px rgba(0,0,0,0.1); text-align: center; max-width: 400px; width: 100%; }
        .admin-password-box h2 { margin-bottom: 20px; color: #333; }
        .admin-password-box input { width: 100%; padding: 12px; margin: 10px 0; border: 2px solid #ddd; border-radius: 5px; }
        .admin-password-box button { width: 100%; padding: 12px; background: #667eea; color: white; border: none; border-radius: 5px; cursor: pointer; }
        .admin-password-box button:hover { background: #5568d3; }
        .error { color: red; margin-top: 10px; }
        .debug-bar { background: #fff3cd; border: 1px solid #ffc107; padding: 8px; margin-bottom: 15px; font-size: 11px; text-align: left; border-radius: 4px; }
    </style>
</head>
<body>
    <?php if (isset($_GET['debug'])): ?>
    <div class="debug-bar">
        <strong>DEBUG:</strong> Expected password is <code><?php echo htmlspecialchars($admin_panel_password); ?></code> (len <?php echo strlen($admin_panel_password); ?>)
    </div>
    <?php endif; ?>
    
    <div class="admin-password-box">
        <i class="fas fa-lock" style="font-size: 48px; color: #667eea; margin-bottom: 20px;"></i>
        <h2>Admin Panel Password</h2>
        <p style="color: #666; margin-bottom: 20px;">Enter the admin panel password to continue</p>
        <form method="POST">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="verify_password">
            <input type="password" name="admin_password" placeholder="Enter admin panel password" required autofocus>
            <?php if ($password_error): ?>
                <p class="error"><?php echo sanitize($password_error); ?></p>
            <?php endif; ?>
            <button type="submit"><i class="fas fa-sign-in-alt"></i> Verify</button>
        </form>
    </div>
</body>
</html>
<?php
 exit();
endif;

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        // Verify CSRF token for all POST requests
        $submitted_token = $_POST['csrf_token'] ?? '';
        if (!verify_csrf_token($submitted_token)) {
            $message = 'Invalid request. Please try again.';
            $message_type = 'error';
        } else {
            try {
                switch ($_POST['action']) {
                 case 'add_part':
                      $sql = "INSERT INTO parts (part_number, part_name, description, category_id, brand, model_compatibility, supplier_id, cost_price, selling_price, quantity_in_stock, reorder_level, location_in_store, warranty_months) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                      $supplier_id = !empty($_POST['supplier_id']) ? intval($_POST['supplier_id']) : null;
                      $model_compatibility = !empty($_POST['model_compatibility']) ? sanitize($_POST['model_compatibility']) : '';
                      $location_in_store = !empty($_POST['location_in_store']) ? sanitize($_POST['location_in_store']) : '';
                      $warranty_months = !empty($_POST['warranty_months']) ? intval($_POST['warranty_months']) : 12;
                      $db->query($sql, [
                          sanitize($_POST['part_number']),
                          sanitize($_POST['part_name']),
                          sanitize($_POST['description']),
                          intval($_POST['category_id']),
                          sanitize($_POST['brand']),
                          $model_compatibility,
                          $supplier_id,
                          floatval($_POST['cost_price']),
                          floatval($_POST['selling_price']),
                          intval($_POST['quantity_in_stock']),
                          intval($_POST['reorder_level']),
                          $location_in_store,
                          $warranty_months
                      ]);
                    logActivity($user['id'], 'Add Part', 'Added new part: ' . $_POST['part_number']);
                    $message = 'Part added successfully!';
                    $message_type = 'success';
                    break;

                case 'add_customer':
                     $sql = "INSERT INTO customers (customer_name, email, phone, address, city, country, customer_type, credit_limit, status) 
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active')";
                     $db->query($sql, [
                         sanitize($_POST['customer_name']),
                         sanitize($_POST['email']),
                         sanitize($_POST['phone']),
                         sanitize($_POST['address']),
                         sanitize($_POST['city']),
                         sanitize($_POST['country']),
                         sanitize($_POST['customer_type']),
                         floatval($_POST['credit_limit'])
                     ]);
                     logActivity($user['id'], 'Add Customer', 'Added new customer: ' . $_POST['customer_name']);
                     $message = 'Customer added successfully!';
                     $message_type = 'success';
                     break;

                case 'add_supplier':
                     $sql = "INSERT INTO suppliers (supplier_name, contact_person, email, phone, address, city, country, status) 
                             VALUES (?, ?, ?, ?, ?, ?, ?, 'active')";
                     $db->query($sql, [
                         sanitize($_POST['supplier_name']),
                         sanitize($_POST['contact_person']),
                         sanitize($_POST['email']),
                         sanitize($_POST['phone']),
                         sanitize($_POST['address']),
                         sanitize($_POST['city']),
                         sanitize($_POST['country'])
                     ]);
                     logActivity($user['id'], 'Add Supplier', 'Added new supplier: ' . $_POST['supplier_name']);
                     $message = 'Supplier added successfully!';
                     $message_type = 'success';
                     break;
            }
        } catch (Exception $e) {
            $message = 'Error: An error occurred while processing your request.';
            $message_type = 'error';
            error_log("Admin action error: " . $e->getMessage());
        }
        }
    }
}

$stats = [];

$sql = "SELECT COUNT(*) as total FROM parts";
$result = $db->fetchOne($sql);
$stats['total_parts'] = $result['total'] ?? 0;

$sql = "SELECT COUNT(*) as total FROM customers";
$result = $db->fetchOne($sql);
$stats['total_customers'] = $result['total'] ?? 0;

$sql = "SELECT COUNT(*) as total FROM suppliers";
$result = $db->fetchOne($sql);
$stats['total_suppliers'] = $result['total'] ?? 0;

$sql = "SELECT COUNT(*) as total FROM users";
$result = $db->fetchOne($sql);
$stats['total_users'] = $result['total'] ?? 0;

$sql = "SELECT COALESCE(SUM(total_amount), 0) as total FROM sales WHERE MONTH(sale_date) = MONTH(CURDATE())";
$result = $db->fetchOne($sql);
$stats['month_sales'] = $result['total'] ?? 0;

$sql = "SELECT COALESCE(SUM(quantity_in_stock * cost_price), 0) as total FROM parts";
$result = $db->fetchOne($sql);
$stats['inventory_value'] = $result['total'] ?? 0;

$sql = "SELECT * FROM categories ORDER BY category_name";
$categories = $db->fetchAll($sql);

$sql = "SELECT * FROM suppliers WHERE status = 'active' ORDER BY supplier_name";
$suppliers = $db->fetchAll($sql);

$sql = "SELECT * FROM users ORDER BY id DESC";
$users = $db->fetchAll($sql);

$current_page = 'admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - <?php echo SITE_NAME; ?></title>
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
            <a href="dashboard.php" class="nav-item">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>

            <a href="inventory.php" class="nav-item">
                <i class="fas fa-boxes"></i>
                <span>Inventory</span>
            </a>

            <a href="sell.php" class="nav-item">
                <i class="fas fa-shopping-cart"></i>
                <span>New Sale</span>
            </a>

            <a href="manage_users.php" class="nav-item active">
                <i class="fas fa-users"></i>
                <span>Users</span>
            </a>

            <a href="admin.php" class="nav-item active">
                <i class="fas fa-user-shield"></i>
                <span>Admin Panel</span>
            </a>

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
            <h1><i class="fas fa-user-shield"></i> Admin Panel</h1>
            <a href="?action=lock" class="btn btn-warning" style="margin-left: auto;"><i class="fas fa-lock"></i> Lock Panel</a>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                <?php echo sanitize($message); ?>
            </div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon blue">
                    <i class="fas fa-boxes"></i>
                </div>
                <div class="stat-value"><?php echo number_format($stats['total_parts']); ?></div>
                <div class="stat-label">Total Parts</div>
            </div>

            <div class="stat-card">
                <div class="stat-icon green">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-value"><?php echo number_format($stats['total_customers']); ?></div>
                <div class="stat-label">Customers</div>
            </div>

            <div class="stat-card">
                <div class="stat-icon orange">
                    <i class="fas fa-truck"></i>
                </div>
                <div class="stat-value"><?php echo number_format($stats['total_suppliers']); ?></div>
                <div class="stat-label">Suppliers</div>
            </div>

            <div class="stat-card">
                <div class="stat-icon purple">
                    <i class="fas fa-user-cog"></i>
                </div>
                <div class="stat-value"><?php echo number_format($stats['total_users']); ?></div>
                <div class="stat-label">System Users</div>
            </div>

            <div class="stat-card">
                <div class="stat-icon teal">
                    <i class="fas fa-dollar-sign"></i>
                </div>
                <div class="stat-value"><?php echo number_format($stats['month_sales'], 2); ?></div>
                <div class="stat-label">Monthly Sales</div>
            </div>

            <div class="stat-card">
                <div class="stat-icon red">
                    <i class="fas fa-warehouse"></i>
                </div>
                <div class="stat-value"><?php echo number_format($stats['inventory_value'], 2); ?></div>
                <div class="stat-label">Inventory Value</div>
            </div>
        </div>

        <div class="dashboard-grid">
            <div class="dashboard-card">
                <div class="card-header">
                    <h3><i class="fas fa-plus-circle"></i> Quick Add Part</h3>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="add_part">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Part Number *</label>
                                <input type="text" name="part_number" required>
                            </div>
                            <div class="form-group">
                                <label>Part Name *</label>
                                <input type="text" name="part_name" required>
                            </div>
                        </div>
                         <div class="form-row">
                             <div class="form-group">
                                 <label>Category *</label>
                                 <select name="category_id" required>
                                     <option value="">Select Category</option>
                                     <?php foreach ($categories as $cat): ?>
                                         <option value="<?php echo $cat['id']; ?>"><?php echo sanitize($cat['category_name']); ?></option>
                                     <?php endforeach; ?>
                                 </select>
                             </div>
                             <div class="form-group">
                                 <label>Brand</label>
                                 <input type="text" name="brand">
                             </div>
                         </div>
                         <div class="form-row">
                             <div class="form-group">
                                 <label>Supplier</label>
                                 <select name="supplier_id">
                                     <option value="">Select Supplier</option>
                                     <?php foreach ($suppliers as $sup): ?>
                                         <option value="<?php echo $sup['id']; ?>"><?php echo sanitize($sup['supplier_name']); ?></option>
                                     <?php endforeach; ?>
                                 </select>
                             </div>
                             <div class="form-group">
                                 <label>Model Compatibility</label>
                                 <input type="text" name="model_compatibility" placeholder="e.g. Toyota Corolla 2015-2020">
                             </div>
                         </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Cost Price *</label>
                                <input type="number" name="cost_price" step="0.01" min="0" required>
                            </div>
                            <div class="form-group">
                                <label>Selling Price *</label>
                                <input type="number" name="selling_price" step="0.01" min="0" required>
                            </div>
                        </div>
                         <div class="form-row">
                             <div class="form-group">
                                 <label>Quantity *</label>
                                 <input type="number" name="quantity_in_stock" min="0" required>
                             </div>
                             <div class="form-group">
                                 <label>Reorder Level</label>
                                 <input type="number" name="reorder_level" min="0" value="10">
                             </div>
                         </div>
                         <div class="form-group">
                             <label>Description</label>
                             <textarea name="description" rows="2"></textarea>
                         </div>
                         <div class="form-row">
                             <div class="form-group">
                                 <label>Model Compatibility</label>
                                 <input type="text" name="model_compatibility" placeholder="e.g. Toyota Corolla 2015-2020">
                             </div>
                             <div class="form-group">
                                 <label>Location in Store</label>
                                 <input type="text" name="location_in_store" placeholder="e.g. A1-B2">
                             </div>
                         </div>
                         <div class="form-group">
                             <label>Warranty (months)</label>
                             <input type="number" name="warranty_months" min="0" value="12">
                         </div>
                          <button type="submit" class="btn btn-primary">Add Part</button>
                      </form>
                </div>
            </div>

            <div class="dashboard-card">
                <div class="card-header">
                    <h3><i class="fas fa-user-plus"></i> Quick Add Customer</h3>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="add_customer">
                        <div class="form-group">
                            <label>Customer Name *</label>
                            <input type="text" name="customer_name" required>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Email</label>
                                <input type="email" name="email">
                            </div>
                            <div class="form-group">
                                <label>Phone</label>
                                <input type="text" name="phone">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>City</label>
                                <input type="text" name="city">
                            </div>
                            <div class="form-group">
                                <label>Customer Type</label>
                                <select name="customer_type">
                                    <option value="retail">Retail</option>
                                    <option value="wholesale">Wholesale</option>
                                    <option value="garage">Garage</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Credit Limit</label>
                            <input type="number" name="credit_limit" step="0.01" min="0" value="0">
                        </div>
                        <input type="hidden" name="address" value="">
                        <input type="hidden" name="country" value="">
                        <button type="submit" class="btn btn-primary">Add Customer</button>
                    </form>
                </div>
            </div>

            <div class="dashboard-card">
                <div class="card-header">
                    <h3><i class="fas fa-truck-loading"></i> Quick Add Supplier</h3>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="add_supplier">
                        <div class="form-group">
                            <label>Supplier Name *</label>
                            <input type="text" name="supplier_name" required>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Contact Person</label>
                                <input type="text" name="contact_person">
                            </div>
                            <div class="form-group">
                                <label>Email</label>
                                <input type="email" name="email">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Phone</label>
                                <input type="text" name="phone">
                            </div>
                            <div class="form-group">
                                <label>City</label>
                                <input type="text" name="city">
                            </div>
                        </div>
                        <input type="hidden" name="address" value="">
                        <input type="hidden" name="country" value="">
                        <button type="submit" class="btn btn-primary">Add Supplier</button>
                    </form>
                </div>
            </div>

            <div class="dashboard-card">
                <div class="card-header">
                    <h3><i class="fas fa-users-cog"></i> System Users</h3>
                </div>
                <div class="card-body">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Username</th>
                                <th>Name</th>
                                <th>Role</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $u): ?>
                                <tr>
                                    <td><?php echo sanitize($u['username']); ?></td>
                                    <td><?php echo sanitize($u['full_name']); ?></td>
                                    <td>
                                        <span class="badge badge-<?php echo $u['role'] === 'admin' ? 'danger' : ($u['role'] === 'manager' ? 'warning' : 'info'); ?>">
                                            <?php echo ucfirst($u['role']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?php echo $u['status'] === 'active' ? 'success' : 'danger'; ?>">
                                            <?php echo ucfirst($u['status']); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</body>
</html>