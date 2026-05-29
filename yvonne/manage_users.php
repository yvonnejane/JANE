<?php
require_once 'db.php';
requireAdmin();

$user = getCurrentUser();
$db = getDB();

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
                     case 'add':
                         // Validate role against whitelist
                         $allowed_roles = ['admin', 'manager', 'salesperson'];
                         $user_role = $_POST['role'] ?? '';
                         if (!in_array($user_role, $allowed_roles)) {
                             throw new Exception('Invalid role specified');
                         }
                         
                         // Validate status against whitelist
                         $allowed_statuses = ['active', 'inactive', 'suspended'];
                         $user_status = $_POST['status'] ?? '';
                         if (!in_array($user_status, $allowed_statuses)) {
                             throw new Exception('Invalid status specified');
                         }
                         
                         // Validate password
                         $password = $_POST['password'] ?? '';
                         if (empty($password) || strlen($password) < 6) {
                             throw new Exception('Password must be at least 6 characters');
                         }
                         
                         $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                         $sql = "INSERT INTO users (username, password, email, full_name, role, status) 
                                 VALUES (?, ?, ?, ?, ?, ?)";
                         $db->query($sql, [
                             sanitize($_POST['username']),
                             $hashed_password,
                             sanitize($_POST['email']),
                             sanitize($_POST['full_name']),
                             $user_role,
                             $user_status
                         ]);
                    logActivity($user['id'], 'Add User', 'Added new user: ' . $_POST['username']);
                    $message = 'User added successfully!';
                    $message_type = 'success';
                    break;

                case 'update':
                    // Validate role against whitelist
                    $allowed_roles = ['admin', 'manager', 'salesperson'];
                    $user_role = $_POST['role'] ?? '';
                    if (!in_array($user_role, $allowed_roles)) {
                        throw new Exception('Invalid role specified');
                    }
                    
                    // Validate status against whitelist
                    $allowed_statuses = ['active', 'inactive', 'suspended'];
                    $user_status = $_POST['status'] ?? '';
                    if (!in_array($user_status, $allowed_statuses)) {
                        throw new Exception('Invalid status specified');
                    }
                    
                    $sql = "UPDATE users SET 
                            email = ?, full_name = ?, role = ?, status = ?
                            WHERE id = ?";
                    $db->query($sql, [
                        sanitize($_POST['email']),
                        sanitize($_POST['full_name']),
                        $user_role,
                        $user_status,
                        intval($_POST['user_id'])
                    ]);
                    
                    if (!empty($_POST['password'])) {
                        $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
                        $sql = "UPDATE users SET password = ? WHERE id = ?";
                        $db->query($sql, [$password, intval($_POST['user_id'])]);
                    }
                    
                    logActivity($user['id'], 'Update User', 'Updated user ID: ' . $_POST['user_id']);
                    $message = 'User updated successfully!';
                    $message_type = 'success';
                    break;

                case 'delete':
                    if ($_POST['user_id'] == $user['id']) {
                        $message = 'You cannot delete your own account';
                        $message_type = 'error';
                    } else {
                        $sql = "DELETE FROM users WHERE id = ?";
                        $db->query($sql, [intval($_POST['user_id'])]);
                        logActivity($user['id'], 'Delete User', 'Deleted user ID: ' . $_POST['user_id']);
                        $message = 'User deleted successfully!';
                        $message_type = 'success';
                    }
                    break;
            }
        } catch (Exception $e) {
            $message = 'Error: An error occurred while processing your request.';
            $message_type = 'error';
            error_log("Manage users error: " . $e->getMessage());
        }
        }
    }
}

$search = $_GET['search'] ?? '';
$role_filter = $_GET['role'] ?? '';
$status_filter = $_GET['status'] ?? '';

$where_conditions = [];
$params = [];

if ($search) {
    $where_conditions[] = "(username LIKE ? OR email LIKE ? OR full_name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($role_filter) {
    $where_conditions[] = "role = ?";
    $params[] = $role_filter;
}

if ($status_filter) {
    $where_conditions[] = "status = ?";
    $params[] = $status_filter;
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

$sql = "SELECT * FROM users $where_clause ORDER BY id DESC";
$users = $db->fetchAll($sql, $params);

$current_page = 'manage_users';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - <?php echo SITE_NAME; ?></title>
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

            <a href="manage_users.php" class="nav-item <?php echo $current_page === 'manage_users' ? 'active' : ''; ?>">
                <i class="fas fa-users"></i>
                <span>Users</span>
            </a>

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
            <h1><i class="fas fa-users"></i> User Management</h1>
            <button class="btn btn-primary" onclick="openModal('addUserModal')">
                <i class="fas fa-plus"></i> Add New User
            </button>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                <?php echo sanitize($message); ?>
            </div>
        <?php endif; ?>

        <div class="filter-bar">
            <form method="GET" class="filter-form">
                <input type="text" name="search" placeholder="Search users..." value="<?php echo sanitize($search); ?>" class="search-input">
                <select name="role" class="filter-select">
                    <option value="">All Roles</option>
                    <option value="admin" <?php echo $role_filter === 'admin' ? 'selected' : ''; ?>>Admin</option>
                    <option value="manager" <?php echo $role_filter === 'manager' ? 'selected' : ''; ?>>Manager</option>
                    <option value="salesperson" <?php echo $role_filter === 'salesperson' ? 'selected' : ''; ?>>Salesperson</option>
                </select>
                <select name="status" class="filter-select">
                    <option value="">All Status</option>
                    <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                    <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                    <option value="suspended" <?php echo $status_filter === 'suspended' ? 'selected' : ''; ?>>Suspended</option>
                </select>
                <button type="submit" class="btn btn-secondary">
                    <i class="fas fa-filter"></i> Filter
                </button>
                <a href="manage_users.php" class="btn btn-secondary">
                    <i class="fas fa-redo"></i> Reset
                </a>
            </form>
        </div>

        <div class="table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Username</th>
                        <th>Full Name</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Last Login</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($users)): ?>
                        <tr>
                            <td colspan="8" class="text-center">No users found</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($users as $u): ?>
                            <tr>
                                <td><?php echo $u['id']; ?></td>
                                <td><?php echo sanitize($u['username']); ?></td>
                                <td><?php echo sanitize($u['full_name']); ?></td>
                                <td><?php echo sanitize($u['email']); ?></td>
                                <td>
                                    <span class="badge badge-<?php 
                                        echo $u['role'] === 'admin' ? 'danger' : 
                                            ($u['role'] === 'manager' ? 'warning' : 'info'); ?>">
                                        <?php echo ucfirst($u['role']); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge badge-<?php 
                                        echo $u['status'] === 'active' ? 'success' : 
                                            ($u['status'] === 'inactive' ? 'warning' : 'danger'); ?>">
                                        <?php echo ucfirst($u['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo $u['last_login'] ? formatDate($u['last_login'], 'M d, H:i') : 'Never'; ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn-icon" onclick='editUser(<?php echo json_encode($u, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)' title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <?php if ($u['id'] != $user['id']): ?>
                                        <button class="btn-icon btn-danger" onclick="deleteUser(<?php echo $u['id']; ?>, '<?php echo addslashes(sanitize($u['username'])); ?>')" title="Delete">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div id="addUserModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Add New User</h2>
                <span class="close" onclick="closeModal('addUserModal')">&times;</span>
            </div>
            <form method="POST" class="modal-form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="add">
                <div class="form-row">
                    <div class="form-group">
                        <label>Username *</label>
                        <input type="text" name="username" required>
                    </div>
                    <div class="form-group">
                        <label>Full Name *</label>
                        <input type="text" name="full_name" required>
                    </div>
                </div>
                <div class="form-group">
                    <label>Email *</label>
                    <input type="email" name="email" required>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Password *</label>
                        <input type="password" name="password" required minlength="6">
                    </div>
                    <div class="form-group">
                        <label>Role *</label>
                        <select name="role" required>
                            <option value="salesperson">Salesperson</option>
                            <option value="manager">Manager</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="suspended">Suspended</option>
                    </select>
                </div>
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addUserModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add User</button>
                </div>
            </form>
        </div>
    </div>

    <div id="editUserModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Edit User</h2>
                <span class="close" onclick="closeModal('editUserModal')">&times;</span>
            </div>
            <form method="POST" class="modal-form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="user_id" id="edit_user_id">
                <div class="form-row">
                    <div class="form-group">
                        <label>Username</label>
                        <input type="text" id="edit_username" readonly>
                    </div>
                    <div class="form-group">
                        <label>Full Name *</label>
                        <input type="text" name="full_name" id="edit_full_name" required>
                    </div>
                </div>
                <div class="form-group">
                    <label>Email *</label>
                    <input type="email" name="email" id="edit_email" required>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>New Password (leave blank to keep current)</label>
                        <input type="password" name="password" minlength="6">
                    </div>
                    <div class="form-group">
                        <label>Role *</label>
                        <select name="role" id="edit_role" required>
                            <option value="salesperson">Salesperson</option>
                            <option value="manager">Manager</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status" id="edit_status">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="suspended">Suspended</option>
                    </select>
                </div>
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('editUserModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update User</button>
                </div>
            </form>
        </div>
    </div>

    <div id="deleteModal" class="modal">
        <div class="modal-content modal-sm">
            <div class="modal-header">
                <h2>Delete User</h2>
                <span class="close" onclick="closeModal('deleteModal')">&times;</span>
            </div>
            <form method="POST" class="modal-form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="user_id" id="delete_user_id">
                <p>Are you sure you want to delete user <strong id="delete_username"></strong>?</p>
                <p style="color: #f56565; font-size: 14px;">This action cannot be undone.</p>
                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('deleteModal')">Cancel</button>
                    <button type="submit" class="btn btn-danger">Delete</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openModal(modalId) {
            document.getElementById(modalId).style.display = 'block';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        function editUser(user) {
            document.getElementById('edit_user_id').value = user.id;
            document.getElementById('edit_username').value = user.username;
            document.getElementById('edit_full_name').value = user.full_name;
            document.getElementById('edit_email').value = user.email;
            document.getElementById('edit_role').value = user.role;
            document.getElementById('edit_status').value = user.status;
            openModal('editUserModal');
        }

        function deleteUser(userId, username) {
            document.getElementById('delete_user_id').value = userId;
            document.getElementById('delete_username').textContent = username;
            openModal('deleteModal');
        }

        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        }
    </script>
</body>
</html>
