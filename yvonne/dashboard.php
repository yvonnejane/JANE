<?php
require_once 'db.php';

// Make dashboard admin-only - redirect regular users to sell.php
requireLogin();
if (!isAdmin()) {
    header("Location: sell.php?error=Admin only");
    exit();
}

$user = getCurrentUser();
$db = getDB();

// Determine if user is admin (since dashboard is admin-only, this will always be true)
$is_admin = isAdmin();

// Get user role for dashboard customization


$stats = [];

$sql = "SELECT COUNT(*) as total FROM parts";
$result = $db->fetchOne($sql);
$stats['total_products'] = $result['total'] ?? 0;

$sql = "SELECT COUNT(*) as total FROM parts WHERE quantity_in_stock <= reorder_level";
$result = $db->fetchOne($sql);
$stats['low_stock'] = $result['total'] ?? 0;

$sql = "SELECT COUNT(*) as total FROM parts WHERE quantity_in_stock = 0";
$result = $db->fetchOne($sql);
$stats['out_of_stock'] = $result['total'] ?? 0;

$sql = "SELECT COUNT(*) as total FROM customers WHERE status = 'active'";
$result = $db->fetchOne($sql);
$stats['total_customers'] = $result['total'] ?? 0;

// Admin-only stats - total users
if ($is_admin) {
    $sql = "SELECT COUNT(*) as total FROM users";
    $result = $db->fetchOne($sql);
    $stats['total_users'] = $result['total'] ?? 0;
    
    $sql = "SELECT COUNT(*) as total FROM suppliers";
    $result = $db->fetchOne($sql);
    $stats['total_suppliers'] = $result['total'] ?? 0;
}

$sql = "SELECT COUNT(*) as count, COALESCE(SUM(total_amount), 0) as total 
        FROM sales 
        WHERE DATE(sale_date) = CURDATE()";
$result = $db->fetchOne($sql);
$stats['today_sales_count'] = $result['count'] ?? 0;
$stats['today_sales_total'] = $result['total'] ?? 0;

$sql = "SELECT COUNT(*) as count, COALESCE(SUM(total_amount), 0) as total 
        FROM sales 
        WHERE MONTH(sale_date) = MONTH(CURDATE()) AND YEAR(sale_date) = YEAR(CURDATE())";
$result = $db->fetchOne($sql);
$stats['month_sales_count'] = $result['count'] ?? 0;
$stats['month_sales_total'] = $result['total'] ?? 0;

$sql = "SELECT COALESCE(SUM(quantity_in_stock * cost_price), 0) as total FROM parts";
$result = $db->fetchOne($sql);
$stats['inventory_value'] = $result['total'] ?? 0;

$sql = "SELECT s.*, u.full_name as created_by_name, c.customer_name 
        FROM sales s 
        LEFT JOIN users u ON s.created_by = u.id 
        LEFT JOIN customers c ON s.customer_id = c.id 
        ORDER BY s.sale_date DESC LIMIT 10";
$recent_sales = $db->fetchAll($sql);

$sql = "SELECT p.*, c.category_name 
        FROM parts p 
        LEFT JOIN categories c ON p.category_id = c.id 
        WHERE p.quantity_in_stock <= p.reorder_level 
        ORDER BY p.quantity_in_stock ASC LIMIT 10";
$low_stock_items = $db->fetchAll($sql);

$sql = "SELECT p.part_name, p.part_number, SUM(si.quantity) as total_sold, SUM(si.total_price) as total_revenue
        FROM sale_items si
        JOIN parts p ON si.part_id = p.id
        JOIN sales s ON si.sale_id = s.id
        WHERE MONTH(s.sale_date) = MONTH(CURDATE()) AND YEAR(s.sale_date) = YEAR(CURDATE())
        GROUP BY p.id
        ORDER BY total_sold DESC
        LIMIT 5";
$top_products = $db->fetchAll($sql);

// Admin-only activity log
if ($is_admin) {
    $sql = "SELECT al.*, u.full_name 
            FROM activity_log al 
            LEFT JOIN users u ON al.user_id = u.id 
            ORDER BY al.created_at DESC LIMIT 10";
    $activities = $db->fetchAll($sql);
} else {
    $activities = [];
}

$current_page = 'dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?php echo SITE_NAME; ?></title>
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
        <?php if ($is_admin): ?>
        <div class="alert alert-info" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border: none;">
            <i class="fas fa-user-shield"></i>
            <strong>Admin Dashboard:</strong> You have full access to all features. <a href="admin.php" style="color: white; text-decoration: underline;">Go to Admin Panel</a>
        </div>
        <?php else: ?>
        <div class="alert alert-info" style="background: #e3f2fd; color: #1565c0; border-left: 4px solid #1565c0;">
            <i class="fas fa-user"></i>
            <strong>Staff Dashboard:</strong> You have access to sales and inventory viewing. Contact your administrator for additional permissions.
        </div>
        <?php endif; ?>
        
        <!-- Video Hero Section with Auto Parts -->
        <div class="video-hero">
            <video class="video-hero-bg" autoplay muted loop playsinline>
                <source src="https://commondatastorage.googleapis.com/gtv-videos-bucket/sample/BigBuckBunny.mp4" type="video/mp4">
                Your browser does not support the video tag.
            </video>
            <div class="video-hero-overlay">
                <!-- Floating Auto Parts Decorations -->
                <div class="auto-parts-decoration part-1">
                    <i class="fas fa-filter" style="font-size: 24px;"></i>
                </div>
                <div class="auto-parts-decoration part-2">
                    <i class="fas fa-wrench" style="font-size: 20px;"></i>
                </div>
                <div class="auto-parts-decoration part-3">
                    <i class="fas fa-tire-rugged" style="font-size: 22px;"></i>
                </div>
                <div class="auto-parts-decoration part-4">
                    <i class="fas fa-bolt" style="font-size: 20px;"></i>
                </div>
                <div class="auto-parts-decoration part-5">
                    <i class="fas fa-tools" style="font-size: 22px;"></i>
                </div>
                
                <div class="video-hero-content">
                    <h1><i class="fas fa-cogs"></i> Auto Parts Management System</h1>
                    <p>Premium vehicle parts: Air Cleaners, Oil Filters, Bolts, Nuts, Screws, Tie Cables & More</p>
                </div>
            </div>
        </div>
        
<div class="dashboard-header">
            <h1><i class="fas fa-tachometer-alt"></i> Dashboard</h1>
            <p>Welcome back, <?php echo sanitize($user['full_name']); ?>! Here's what's happening today. <span style="color: #ffcc00;">✓ <?php echo number_format($stats['total_products']); ?> auto parts in stock</span></p>
        </div>
        
        <!-- Auto Parts Categories Overview -->
        <div class="stats-grid" style="margin-bottom: 20px;">
            <div class="stat-card" style="background: linear-gradient(135deg, #2c3e50 0%, #34495e 100%); border: 1px solid rgba(255,255,255,0.1);">
                <div class="stat-icon" style="background: linear-gradient(135deg, #e74c3c 0%, #c0392b 100%);">
                    <i class="fas fa-filter"></i>
                </div>
                <div class="stat-value">Air Cleaners</div>
                <div class="stat-label">Engine Protection</div>
                <div class="stat-sublabel">Premium filtration systems for optimal engine performance</div>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%); border: 1px solid rgba(255,255,255,0.1);">
                <div class="stat-icon" style="background: linear-gradient(135deg, #3498db 0%, #2980b9 100%);">
                    <i class="fas fa-tint"></i>
                </div>
                <div class="stat-value">Oil Filters</div>
                <div class="stat-label">Lubrication</div>
                <div class="stat-sublabel">High-performance oil filtration for engine longevity</div>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, #2d3436 0%, #636e72 100%); border: 1px solid rgba(255,255,255,0.1);">
                <div class="stat-icon" style="background: linear-gradient(135deg, #e67e22 0%, #d35400 100%);">
                    <i class="fas fa-bolt"></i>
                </div>
                <div class="stat-value">Bolts & Nuts</div>
                <div class="stat-label">Fasteners</div>
                <div class="stat-sublabel">Heavy-duty fasteners for secure assembly</div>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, #3d3d3d 0%, #595959 100%); border: 1px solid rgba(255,255,255,0.1);">
                <div class="stat-icon" style="background: linear-gradient(135deg, #e84393 0%, #fd79a8 100%);">
                    <i class="fas fa-screwdriver"></i>
                </div>
                <div class="stat-value">Screws</div>
                <div class="stat-label">Precision Fasteners</div>
                <div class="stat-sublabel">Various sizes for detailed repairs</div>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%); border: 1px solid rgba(255,255,255,0.1);">
                <div class="stat-icon" style="background: linear-gradient(135deg, #00b894 0%, #00a085 100%);">
                    <i class="fas fa-tire-rugged"></i>
                </div>
                <div class="stat-value">Tie Cables</div>
                <div class="stat-label">Cable Management</div>
                <div class="stat-sublabel">Durable cables for secure connections</div>
            </div>
            <div class="stat-card" style="background: linear-gradient(135deg, #6c5ce7 0%, #a29bfe 100%); border: 1px solid rgba(255,255,255,0.1);">
                <div class="stat-icon" style="background: linear-gradient(135deg, #fdcb6e 0%, #e17055 100%);">
                    <i class="fas fa-tools"></i>
                </div>
                <div class="stat-value">Tools & Hardware</div>
                <div class="stat-label">Complete Solutions</div>
                <div class="stat-sublabel">Professional grade installation tools</div>
            </div>
        </div>

        <div class="dashboard-grid">
            <div class="dashboard-card">
                <div class="card-header">
                    <h3><i class="fas fa-shopping-cart"></i> Recent Sales</h3>
                    <a href="sell.php" class="btn btn-primary">New Sale</a>
                </div>
                <div class="card-body">
                    <?php if (empty($recent_sales)): ?>
                        <div class="empty-state">
                            <i class="fas fa-shopping-cart"></i>
                            <p>No sales yet</p>
                        </div>
                    <?php else: ?>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Invoice</th>
                                    <th>Customer</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_sales as $sale): ?>
                                    <tr>
                                        <td><?php echo sanitize($sale['invoice_number']); ?></td>
                                        <td><?php echo sanitize($sale['customer_name'] ?? 'Walk-in Customer'); ?></td>
                                        <td><?php echo formatCurrency($sale['total_amount']); ?></td>
                                        <td>
                                            <span class="badge badge-<?php echo $sale['payment_status'] === 'paid' ? 'success' : ($sale['payment_status'] === 'pending' ? 'warning' : 'danger'); ?>">
                                                <?php echo ucfirst($sale['payment_status']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

            <div class="dashboard-card">
                <div class="card-header">
                    <h3><i class="fas fa-exclamation-triangle"></i> Low Stock Alerts</h3>
                    <a href="inventory.php?filter=low_stock" class="btn btn-warning">View All</a>
                </div>
                <div class="card-body">
                    <?php if (empty($low_stock_items)): ?>
                        <div class="empty-state">
                            <i class="fas fa-check-circle"></i>
                            <p>All items are well stocked</p>
                        </div>
                    <?php else: ?>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Part #</th>
                                    <th>Name</th>
                                    <th>Stock</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($low_stock_items as $item): ?>
                                    <tr>
                                        <td><?php echo sanitize($item['part_number']); ?></td>
                                        <td><?php echo sanitize($item['part_name']); ?></td>
                                        <td><?php echo $item['quantity_in_stock']; ?> / <?php echo $item['reorder_level']; ?></td>
                                        <td>
                                            <span class="badge badge-<?php echo $item['quantity_in_stock'] == 0 ? 'danger' : 'warning'; ?>">
                                                <?php echo $item['quantity_in_stock'] == 0 ? 'Out of Stock' : 'Low Stock'; ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

            <div class="dashboard-card">
                <div class="card-header">
                    <h3><i class="fas fa-fire"></i> Top Selling Products</h3>
                    <span>This Month</span>
                </div>
                <div class="card-body">
                    <?php if (empty($top_products)): ?>
                        <div class="empty-state">
                            <i class="fas fa-chart-line"></i>
                            <p>No sales data yet</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($top_products as $product): ?>
                            <div class="activity-item">
                                <div class="activity-icon">
                                    <i class="fas fa-box"></i>
                                </div>
                                <div class="activity-content">
                                    <div class="activity-title"><?php echo sanitize($product['part_name']); ?></div>
                                    <div class="activity-meta">
                                        <?php echo $product['total_sold']; ?> sold | <?php echo formatCurrency($product['total_revenue']); ?> revenue
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="dashboard-card">
                <div class="card-header">
                    <h3><i class="fas fa-history"></i> Recent Activity</h3>
                </div>
                <div class="card-body">
                    <?php if ($is_admin): ?>
                        <?php if (empty($activities)): ?>
                            <div class="empty-state">
                                <i class="fas fa-clock"></i>
                                <p>No recent activity</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($activities as $activity): ?>
                                <div class="activity-item">
                                    <div class="activity-icon">
                                        <i class="fas fa-user"></i>
                                    </div>
                                    <div class="activity-content">
                                        <div class="activity-title"><?php echo sanitize($activity['full_name']); ?> - <?php echo sanitize($activity['action']); ?></div>
                                        <div class="activity-meta">
                                            <?php echo sanitize($activity['description']); ?> | <?php echo formatDate($activity['created_at'], 'M d, H:i'); ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-lock"></i>
                            <p>Activity log is only visible to administrators</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script>
        setInterval(function() {
        }, 30000);
    </script>
</body>
</html>
