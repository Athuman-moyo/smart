<?php
require_once 'config.php';

// Database connection functions with error handling
function getDBConnection() {
    global $pdo;
    try {
        // Check if connection is still alive
        $pdo->query('SELECT 1');
        return $pdo;
    } catch (PDOException $e) {
        // Reconnect if connection is lost
        try {
            $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME, DB_USER, DB_PASS);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            return $pdo;
        } catch (PDOException $e) {
            die("Database connection failed: " . $e->getMessage());
        }
    }
}

// Authentication functions
function isAdminLoggedIn() {
    return isset($_SESSION['admin']) && $_SESSION['admin']['role'] === 'admin';
}

function adminLogin($email, $password) {
    $pdo = getDBConnection();
    
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND role = 'admin'");
    $stmt->execute([$email]);
    $admin = $stmt->fetch();
    
    if ($admin && password_verify($password, $admin['password'])) {
        $_SESSION['admin'] = $admin;
        return true;
    }
    return false;
}

function adminLogout() {
    unset($_SESSION['admin']);
    session_destroy();
}

// Check if products table has image column
function hasImageColumn() {
    $pdo = getDBConnection();
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM products LIKE 'image'");
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        return false;
    }
}

// Create image column if it doesn't exist
function createImageColumn() {
    $pdo = getDBConnection();
    try {
        $stmt = $pdo->prepare("ALTER TABLE products ADD COLUMN image VARCHAR(500) NULL AFTER description");
        $stmt->execute();
        return true;
    } catch (PDOException $e) {
        // If column already exists or other error, just continue
        error_log("Image column creation failed: " . $e->getMessage());
        return false;
    }
}

// Check if orders table has tracking_number column
function hasTrackingNumberColumn() {
    $pdo = getDBConnection();
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM orders LIKE 'tracking_number'");
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        return false;
    }
}

// Create tracking_number column if it doesn't exist
function createTrackingNumberColumn() {
    $pdo = getDBConnection();
    try {
        $stmt = $pdo->prepare("ALTER TABLE orders ADD COLUMN tracking_number VARCHAR(255) NULL AFTER status");
        $stmt->execute();
        return true;
    } catch (PDOException $e) {
        // If column already exists or other error, just continue
        error_log("Tracking number column creation failed: " . $e->getMessage());
        return false;
    }
}

// Safe query execution with reconnection
function safeQuery($sql, $params = []) {
    $pdo = getDBConnection();
    try {
        if (empty($params)) {
            return $pdo->query($sql);
        } else {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        }
    } catch (PDOException $e) {
        error_log("Query failed: " . $e->getMessage() . " - SQL: " . $sql);
        throw $e;
    }
}

// Handle logout
if (isset($_GET['logout'])) {
    adminLogout();
    header('Location: admin.php');
    exit;
}

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect to login if not authenticated
if (!isAdminLoggedIn() && basename($_SERVER['PHP_SELF']) !== 'admin.php') {
    header('Location: admin.php');
    exit;
}

// Handle login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    
    if (adminLogin($email, $password)) {
        header('Location: admin.php');
        exit;
    } else {
        $login_error = "Invalid email or password";
    }
}

// Only proceed with admin functionality if logged in
if (isAdminLoggedIn()) {
    // Check and create image column if needed
    if (!hasImageColumn()) {
        createImageColumn();
    }
    
    // Check and create tracking_number column if needed
    if (!hasTrackingNumberColumn()) {
        createTrackingNumberColumn();
    }
    
    // Determine active tab
    $active_tab = $_GET['tab'] ?? 'dashboard';

    // Handle form submissions
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Users management
        if (isset($_POST['delete_user'])) {
            $user_id = $_POST['user_id'];
            $stmt = safeQuery("DELETE FROM users WHERE id = ?", [$user_id]);
        } elseif (isset($_POST['update_role'])) {
            $user_id = $_POST['user_id'];
            $role = $_POST['role'];
            $stmt = safeQuery("UPDATE users SET role = ? WHERE id = ?", [$role, $user_id]);
        }
        
        // Products management
        if (isset($_POST['add_product'])) {
            $name = $_POST['name'];
            $description = $_POST['description'];
            $price = $_POST['price'];
            $stock = $_POST['stock'];
            $category = $_POST['category'];
            
            $image = '';
            
            // Handle image upload (file)
            if (isset($_FILES['image_file']) && $_FILES['image_file']['error'] === UPLOAD_ERR_OK) {
                $target_dir = "uploads/products/";
                if (!is_dir($target_dir)) {
                    mkdir($target_dir, 0755, true);
                }
                
                // Validate file type
                $allowed_types = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                $file_ext = strtolower(pathinfo($_FILES["image_file"]["name"], PATHINFO_EXTENSION));
                
                if (in_array($file_ext, $allowed_types)) {
                    $target_file = $target_dir . uniqid() . '.' . $file_ext;
                    if (move_uploaded_file($_FILES["image_file"]["tmp_name"], $target_file)) {
                        $image = $target_file;
                    }
                }
            }
            
            // Handle image URL
            if (empty($image) && !empty($_POST['image_url'])) {
                $image_url = filter_var($_POST['image_url'], FILTER_VALIDATE_URL);
                if ($image_url) {
                    $image = $image_url;
                }
            }
            
            // Check if image column exists and build query accordingly
            if (hasImageColumn()) {
                safeQuery("INSERT INTO products (name, description, price, image, stock, category) VALUES (?, ?, ?, ?, ?, ?)", 
                         [$name, $description, $price, $image, $stock, $category]);
            } else {
                // Fallback without image column
                safeQuery("INSERT INTO products (name, description, price, stock, category) VALUES (?, ?, ?, ?, ?)", 
                         [$name, $description, $price, $stock, $category]);
            }
            
            $product_success = "Product added successfully!";
            
        } elseif (isset($_POST['update_product'])) {
            $id = $_POST['product_id'];
            $name = $_POST['name'];
            $description = $_POST['description'];
            $price = $_POST['price'];
            $stock = $_POST['stock'];
            $category = $_POST['category'];
            
            $image = $_POST['current_image'] ?? '';
            
            // Handle image upload (file) for update
            if (isset($_FILES['image_file']) && $_FILES['image_file']['error'] === UPLOAD_ERR_OK) {
                $target_dir = "uploads/products/";
                if (!is_dir($target_dir)) {
                    mkdir($target_dir, 0755, true);
                }
                
                $allowed_types = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                $file_ext = strtolower(pathinfo($_FILES["image_file"]["name"], PATHINFO_EXTENSION));
                
                if (in_array($file_ext, $allowed_types)) {
                    $target_file = $target_dir . uniqid() . '.' . $file_ext;
                    if (move_uploaded_file($_FILES["image_file"]["tmp_name"], $target_file)) {
                        $image = $target_file;
                    }
                }
            }
            
            // Handle image URL for update
            if (!empty($_POST['image_url'])) {
                $image_url = filter_var($_POST['image_url'], FILTER_VALIDATE_URL);
                if ($image_url) {
                    $image = $image_url;
                }
            }
            
            // Check if image column exists and build query accordingly
            if (hasImageColumn()) {
                safeQuery("UPDATE products SET name = ?, description = ?, price = ?, image = ?, stock = ?, category = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?", 
                         [$name, $description, $price, $image, $stock, $category, $id]);
            } else {
                // Fallback without image column
                safeQuery("UPDATE products SET name = ?, description = ?, price = ?, stock = ?, category = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?", 
                         [$name, $description, $price, $stock, $category, $id]);
            }
            
            $product_success = "Product updated successfully!";
            
        } elseif (isset($_POST['delete_product'])) {
            $id = $_POST['product_id'];
            safeQuery("DELETE FROM products WHERE id = ?", [$id]);
        }
        
        // Orders management
        if (isset($_POST['update_status'])) {
            $order_id = $_POST['order_id'];
            $status = $_POST['status'];
            $tracking_number = $_POST['tracking_number'] ?? null;
            
            // Check if tracking_number column exists and build query accordingly
            if (hasTrackingNumberColumn()) {
                if ($status === 'cancelled') {
                    safeQuery("UPDATE orders SET status = ?, cancelled_at = NOW(), cancelled_by = 'admin', tracking_number = ? WHERE id = ?", 
                             [$status, $tracking_number, $order_id]);
                } else {
                    safeQuery("UPDATE orders SET status = ?, tracking_number = ? WHERE id = ?", 
                             [$status, $tracking_number, $order_id]);
                }
            } else {
                // Fallback without tracking_number column
                if ($status === 'cancelled') {
                    safeQuery("UPDATE orders SET status = ?, cancelled_at = NOW(), cancelled_by = 'admin' WHERE id = ?", 
                             [$status, $order_id]);
                } else {
                    safeQuery("UPDATE orders SET status = ? WHERE id = ?", 
                             [$status, $order_id]);
                }
            }
        }
        
        // Return requests management
        if (isset($_POST['update_return_status'])) {
            $return_id = $_POST['return_id'];
            $status = $_POST['return_status'];
            $admin_notes = $_POST['admin_notes'] ?? '';
            
            safeQuery("UPDATE return_requests SET status = ?, admin_notes = ?, updated_at = NOW() WHERE id = ?", 
                     [$status, $admin_notes, $return_id]);
        }
        
        // Support tickets management
        if (isset($_POST['update_ticket_status'])) {
            $ticket_id = $_POST['ticket_id'];
            $status = $_POST['ticket_status'];
            $admin_response = $_POST['admin_response'] ?? '';
            
            safeQuery("UPDATE support_tickets SET status = ?, admin_response = ?, updated_at = NOW() WHERE id = ?", 
                     [$status, $admin_response, $ticket_id]);
        }
        
        // Service bookings management
        if (isset($_POST['update_booking_status'])) {
            $booking_id = $_POST['booking_id'];
            $status = $_POST['booking_status'];
            $admin_notes = $_POST['booking_admin_notes'] ?? '';
            
            safeQuery("UPDATE service_bookings SET status = ?, admin_notes = ?, updated_at = NOW() WHERE id = ?", 
                     [$status, $admin_notes, $booking_id]);
        }
        
        // Services management
        if (isset($_POST['add_service'])) {
            $name = $_POST['name'];
            $description = $_POST['description'];
            $price = $_POST['price'];
            $duration = $_POST['duration'];
            $category = $_POST['category'];
            
            safeQuery("INSERT INTO services (name, description, price, duration, category) VALUES (?, ?, ?, ?, ?)", 
                     [$name, $description, $price, $duration, $category]);
            
            $service_success = "Service added successfully!";
            
        } elseif (isset($_POST['update_service'])) {
            $id = $_POST['service_id'];
            $name = $_POST['name'];
            $description = $_POST['description'];
            $price = $_POST['price'];
            $duration = $_POST['duration'];
            $category = $_POST['category'];
            
            safeQuery("UPDATE services SET name = ?, description = ?, price = ?, duration = ?, category = ? WHERE id = ?", 
                     [$name, $description, $price, $duration, $category, $id]);
            
            $service_success = "Service updated successfully!";
            
        } elseif (isset($_POST['delete_service'])) {
            $id = $_POST['service_id'];
            safeQuery("DELETE FROM services WHERE id = ?", [$id]);
        }
    }

    // Fetch data for all tabs with error handling
    try {
        $users_count = safeQuery("SELECT COUNT(*) FROM users")->fetchColumn();
        $products_count = safeQuery("SELECT COUNT(*) FROM products")->fetchColumn();
        $orders_count = safeQuery("SELECT COUNT(*) FROM orders")->fetchColumn();
        $returns_count = safeQuery("SELECT COUNT(*) FROM return_requests WHERE status = 'pending'")->fetchColumn();
        $tickets_count = safeQuery("SELECT COUNT(*) FROM support_tickets WHERE status = 'open'")->fetchColumn();
        $bookings_count = safeQuery("SELECT COUNT(*) FROM service_bookings WHERE status = 'pending'")->fetchColumn();
        
        $recent_orders = safeQuery("SELECT o.*, u.name as user_name FROM orders o JOIN users u ON o.user_id = u.id ORDER BY created_at DESC LIMIT 5")->fetchAll();
        $users = safeQuery("SELECT * FROM users ORDER BY created_at DESC")->fetchAll();
        
        // Fetch products - handle image column gracefully
        if (hasImageColumn()) {
            $products = safeQuery("SELECT * FROM products ORDER BY created_at DESC")->fetchAll();
        } else {
            $products = safeQuery("SELECT id, name, description, price, stock, category, created_at FROM products ORDER BY created_at DESC")->fetchAll();
        }
        
        // Fetch orders - handle tracking_number column gracefully
        if (hasTrackingNumberColumn()) {
            $orders = safeQuery("SELECT o.*, u.name as user_name, u.email as user_email FROM orders o JOIN users u ON o.user_id = u.id ORDER BY o.created_at DESC")->fetchAll();
        } else {
            $orders = safeQuery("SELECT o.id, o.user_id, o.total_amount, o.status, o.delivery_address, o.created_at, o.cancelled_at, o.cancelled_by, u.name as user_name, u.email as user_email FROM orders o JOIN users u ON o.user_id = u.id ORDER BY o.created_at DESC")->fetchAll();
        }
        
        // Fetch return requests
        $return_requests = safeQuery("
            SELECT rr.*, u.name as user_name, u.email as user_email, p.name as product_name, o.id as order_id
            FROM return_requests rr 
            JOIN users u ON rr.user_id = u.id 
            JOIN products p ON rr.product_id = p.id 
            LEFT JOIN orders o ON rr.order_id = o.id
            ORDER BY rr.created_at DESC
        ")->fetchAll();
        
        // Fetch support tickets
        $support_tickets = safeQuery("
            SELECT st.*, u.name as user_name, u.email as user_email, o.id as order_id
            FROM support_tickets st 
            JOIN users u ON st.user_id = u.id 
            LEFT JOIN orders o ON st.order_id = o.id
            ORDER BY st.created_at DESC
        ")->fetchAll();
        
        // Fetch service bookings
        $service_bookings = safeQuery("
            SELECT sb.*, u.name as user_name, u.email as user_email, u.phone as user_phone, s.name as service_name, s.price as service_price
            FROM service_bookings sb 
            JOIN users u ON sb.user_id = u.id 
            JOIN services s ON sb.service_id = s.id
            ORDER BY sb.booking_date DESC
        ")->fetchAll();
        
        // Fetch services
        $services = safeQuery("SELECT * FROM services ORDER BY created_at DESC")->fetchAll();
        
    } catch (PDOException $e) {
        $db_error = "Database error: " . $e->getMessage();
        // Initialize empty arrays to prevent undefined variable errors
        $users_count = $products_count = $orders_count = $returns_count = $tickets_count = $bookings_count = 0;
        $recent_orders = $users = $products = $orders = $return_requests = $support_tickets = $service_bookings = $services = [];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.0/css/all.min.css">
    <style>
        .admin-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }
        .nav-tabs .nav-link.active {
            font-weight: bold;
            border-bottom: 3px solid #0d6efd;
        }
        .stat-card {
            border-radius: 10px;
            transition: transform 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .stat-card i {
            font-size: 2rem;
            opacity: 0.7;
        }
        .sidebar {
            width: 280px;
            position: fixed;
            left: 0;
            top: 0;
            bottom: 0;
            background: #343a40;
            color: white;
            padding: 20px 0;
            overflow-y: auto;
        }
        .main-content {
            margin-left: 280px;
            padding: 20px;
        }
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
        }
        .product-image-preview {
            max-width: 100px;
            max-height: 100px;
            object-fit: cover;
            border-radius: 5px;
            margin: 5px 0;
        }
        .image-preview-container {
            text-align: center;
            margin: 10px 0;
        }
        .image-option-tabs .nav-link {
            padding: 8px 15px;
            font-size: 0.9rem;
        }
        .badge-pending { background-color: #ffc107; color: #000; }
        .badge-processing { background-color: #17a2b8; color: #fff; }
        .badge-completed { background-color: #28a745; color: #fff; }
        .badge-cancelled { background-color: #dc3545; color: #fff; }
        .badge-open { background-color: #fd7e14; color: #fff; }
        .badge-in-progress { background-color: #17a2b8; color: #fff; }
        .badge-resolved { background-color: #28a745; color: #fff; }
        .badge-closed { background-color: #6c757d; color: #fff; }
        .badge-approved { background-color: #28a745; color: #fff; }
        .badge-rejected { background-color: #dc3545; color: #fff; }
        
        .notification-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background: #dc3545;
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            font-size: 0.7rem;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .nav-item {
            position: relative;
        }
        
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                position: relative;
                height: auto;
            }
            .main-content {
                margin-left: 0;
            }
        }
    </style>
</head>
<body>
    <?php if (!isAdminLoggedIn()): ?>
    <!-- Login Form -->
    <div class="container d-flex justify-content-center align-items-center min-vh-100">
        <div class="card shadow-lg" style="width: 400px;">
            <div class="card-body p-4">
                <h3 class="text-center mb-4">Admin Login</h3>
                <?php if (isset($login_error)): ?>
                    <div class="alert alert-danger"><?= $login_error ?></div>
                <?php endif; ?>
                <form method="POST">
                    <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" class="form-control" id="email" name="email" required>
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label">Password</label>
                        <input type="password" class="form-control" id="password" name="password" required>
                    </div>
                    <button type="submit" name="login" class="btn btn-primary w-100">Login</button>
                </form>
            </div>
        </div>
    </div>
    <?php else: ?>
    <!-- Admin Dashboard -->
    <div class="d-flex">
        <!-- Sidebar -->
        <div class="sidebar d-flex flex-column">
            <div class="text-center mb-4">
                <img src="https://ui-avatars.com/api/?name=<?= urlencode($_SESSION['admin']['name']) ?>&background=random" class="rounded-circle mb-2" width="80" alt="Admin">
                <h5><?= htmlspecialchars($_SESSION['admin']['name']) ?></h5>
                <small class="text-muted">Administrator</small>
            </div>
            <ul class="nav flex-column">
                <li class="nav-item">
                    <a class="nav-link text-white <?= $active_tab === 'dashboard' ? 'active' : '' ?>" href="?tab=dashboard">
                        <i class="fas fa-tachometer-alt me-2"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-white <?= $active_tab === 'users' ? 'active' : '' ?>" href="?tab=users">
                        <i class="fas fa-users me-2"></i> Users
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-white <?= $active_tab === 'products' ? 'active' : '' ?>" href="?tab=products">
                        <i class="fas fa-box-open me-2"></i> Products
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-white <?= $active_tab === 'services' ? 'active' : '' ?>" href="?tab=services">
                        <i class="fas fa-concierge-bell me-2"></i> Services
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-white <?= $active_tab === 'orders' ? 'active' : '' ?>" href="?tab=orders">
                        <i class="fas fa-shopping-cart me-2"></i> Orders
                        <?php if ($orders_count > 0): ?>
                            <span class="notification-badge"><?= $orders_count ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-white <?= $active_tab === 'returns' ? 'active' : '' ?>" href="?tab=returns">
                        <i class="fas fa-undo me-2"></i> Returns
                        <?php if ($returns_count > 0): ?>
                            <span class="notification-badge"><?= $returns_count ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-white <?= $active_tab === 'support' ? 'active' : '' ?>" href="?tab=support">
                        <i class="fas fa-headset me-2"></i> Support
                        <?php if ($tickets_count > 0): ?>
                            <span class="notification-badge"><?= $tickets_count ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-white <?= $active_tab === 'bookings' ? 'active' : '' ?>" href="?tab=bookings">
                        <i class="fas fa-calendar-check me-2"></i> Bookings
                        <?php if ($bookings_count > 0): ?>
                            <span class="notification-badge"><?= $bookings_count ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li class="nav-item mt-auto">
                    <a class="nav-link text-danger" href="?logout">
                        <i class="fas fa-sign-out-alt me-2"></i> Logout
                    </a>
                </li>
            </ul>
        </div>

        <!-- Main Content -->
        <div class="main-content flex-grow-1">
            <div class="admin-container">
                <?php if (isset($db_error)): ?>
                    <div class="alert alert-danger"><?= $db_error ?></div>
                <?php endif; ?>
                
                <!-- Dashboard Tab -->
                <?php if ($active_tab === 'dashboard'): ?>
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card stat-card bg-primary text-white mb-3">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <h5 class="card-title">Users</h5>
                                        <h2 class="mb-0"><?= $users_count ?></h2>
                                    </div>
                                    <i class="fas fa-users"></i>
                                </div>
                            </div>
                            <a href="?tab=users" class="card-footer text-white d-block text-center">View All</a>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card stat-card bg-success text-white mb-3">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <h5 class="card-title">Products</h5>
                                        <h2 class="mb-0"><?= $products_count ?></h2>
                                    </div>
                                    <i class="fas fa-boxes"></i>
                                </div>
                            </div>
                            <a href="?tab=products" class="card-footer text-white d-block text-center">View All</a>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card stat-card bg-warning text-white mb-3">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <h5 class="card-title">Orders</h5>
                                        <h2 class="mb-0"><?= $orders_count ?></h2>
                                    </div>
                                    <i class="fas fa-shopping-cart"></i>
                                </div>
                            </div>
                            <a href="?tab=orders" class="card-footer text-white d-block text-center">View All</a>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card stat-card bg-info text-white mb-3">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <h5 class="card-title">Pending Actions</h5>
                                        <h2 class="mb-0"><?= $returns_count + $tickets_count + $bookings_count ?></h2>
                                    </div>
                                    <i class="fas fa-tasks"></i>
                                </div>
                            </div>
                            <a href="?tab=returns" class="card-footer text-white d-block text-center">View All</a>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Recent Orders</h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($recent_orders)): ?>
                                    <p class="text-muted">No recent orders found.</p>
                                <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover table-sm">
                                        <thead>
                                            <tr>
                                                <th>Order ID</th>
                                                <th>Customer</th>
                                                <th>Amount</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($recent_orders as $order): ?>
                                            <tr>
                                                <td><?= $order['id'] ?></td>
                                                <td><?= htmlspecialchars($order['user_name']) ?></td>
                                                <td>KSh <?= number_format($order['total_amount'], 2) ?></td>
                                                <td>
                                                    <span class="badge badge-<?= $order['status'] ?>">
                                                        <?= ucfirst($order['status']) ?>
                                                    </span>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Quick Stats</h5>
                            </div>
                            <div class="card-body">
                                <div class="row text-center">
                                    <div class="col-4">
                                        <div class="border rounded p-3">
                                            <h4 class="text-warning"><?= $returns_count ?></h4>
                                            <small>Pending Returns</small>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="border rounded p-3">
                                            <h4 class="text-danger"><?= $tickets_count ?></h4>
                                            <small>Open Tickets</small>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="border rounded p-3">
                                            <h4 class="text-info"><?= $bookings_count ?></h4>
                                            <small>Pending Bookings</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Users Tab -->
                <?php if ($active_tab === 'users'): ?>
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">Users Management</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($users)): ?>
                            <p class="text-muted">No users found.</p>
                        <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Phone</th>
                                        <th>Role</th>
                                        <th>Registered</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($users as $user): ?>
                                    <tr>
                                        <td><?= $user['id'] ?></td>
                                        <td><?= htmlspecialchars($user['name']) ?></td>
                                        <td><?= htmlspecialchars($user['email']) ?></td>
                                        <td><?= htmlspecialchars($user['phone']) ?></td>
                                        <td>
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                                <select name="role" class="form-select form-select-sm" onchange="this.form.submit()">
                                                    <option value="customer" <?= $user['role'] === 'customer' ? 'selected' : '' ?>>Customer</option>
                                                    <option value="admin" <?= $user['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                                                </select>
                                                <input type="hidden" name="update_role" value="1">
                                            </form>
                                        </td>
                                        <td><?= date('M d, Y', strtotime($user['created_at'])) ?></td>
                                        <td>
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                                <button type="submit" name="delete_user" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure? This action cannot be undone.')">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Products Tab -->
                <?php if ($active_tab === 'products'): ?>
                <div class="row">
                    <div class="col-md-4">
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">Add New Product</h5>
                            </div>
                            <div class="card-body">
                                <?php if (isset($product_success)): ?>
                                    <div class="alert alert-success"><?= $product_success ?></div>
                                <?php endif; ?>
                                <form method="POST" enctype="multipart/form-data">
                                    <div class="mb-3">
                                        <label class="form-label">Product Name</label>
                                        <input type="text" name="name" class="form-control" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Description</label>
                                        <textarea name="description" class="form-control" rows="3"></textarea>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Price (KSh)</label>
                                        <input type="number" name="price" step="0.01" class="form-control" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Stock Quantity</label>
                                        <input type="number" name="stock" class="form-control" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Category</label>
                                        <input type="text" name="category" class="form-control">
                                    </div>
                                    
                                    <!-- Image Input Section -->
                                    <div class="mb-3">
                                        <label class="form-label">Product Image</label>
                                        
                                        <!-- Image Option Tabs -->
                                        <ul class="nav nav-tabs image-option-tabs mb-3" id="imageOptionTabs" role="tablist">
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link active" id="file-tab" data-bs-toggle="tab" data-bs-target="#file-tab-pane" type="button" role="tab">Upload File</button>
                                            </li>
                                            <li class="nav-item" role="presentation">
                                                <button class="nav-link" id="url-tab" data-bs-toggle="tab" data-bs-target="#url-tab-pane" type="button" role="tab">Image URL</button>
                                            </li>
                                        </ul>
                                        
                                        <div class="tab-content" id="imageOptionTabsContent">
                                            <!-- File Upload Tab -->
                                            <div class="tab-pane fade show active" id="file-tab-pane" role="tabpanel" tabindex="0">
                                                <input type="file" name="image_file" class="form-control" accept="image/*">
                                                <small class="form-text text-muted">Supported formats: JPG, PNG, GIF, WebP (Max: 5MB)</small>
                                            </div>
                                            
                                            <!-- URL Input Tab -->
                                            <div class="tab-pane fade" id="url-tab-pane" role="tabpanel" tabindex="0">
                                                <input type="url" name="image_url" class="form-control" placeholder="https://example.com/image.jpg">
                                                <small class="form-text text-muted">Enter a direct link to the product image</small>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <button type="submit" name="add_product" class="btn btn-primary">Add Product</button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">All Products</h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($products)): ?>
                                    <p class="text-muted">No products found.</p>
                                <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>ID</th>
                                                <th>Image</th>
                                                <th>Name</th>
                                                <th>Price</th>
                                                <th>Stock</th>
                                                <th>Category</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($products as $product): ?>
                                            <tr>
                                                <td><?= $product['id'] ?></td>
                                                <td>
                                                    <?php if (!empty($product['image'])): ?>
                                                        <img src="<?= htmlspecialchars($product['image']) ?>" 
                                                             alt="<?= htmlspecialchars($product['name']) ?>" 
                                                             class="product-image-preview"
                                                             onerror="this.style.display='none'">
                                                    <?php else: ?>
                                                        <span class="text-muted">No Image</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= htmlspecialchars($product['name']) ?></td>
                                                <td>KSh <?= number_format($product['price'], 2) ?></td>
                                                <td><?= $product['stock'] ?></td>
                                                <td><?= htmlspecialchars($product['category']) ?></td>
                                                <td>
                                                    <button class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#editProductModal<?= $product['id'] ?>">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <form method="POST" class="d-inline">
                                                        <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                                                        <button type="submit" name="delete_product" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure? This action cannot be undone.')">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                </td>
                                            </tr>
                                            
                                            <!-- Edit Product Modal -->
                                            <div class="modal fade" id="editProductModal<?= $product['id'] ?>" tabindex="-1" aria-hidden="true">
                                                <div class="modal-dialog modal-lg">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title">Edit Product</h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                        </div>
                                                        <form method="POST" enctype="multipart/form-data">
                                                            <div class="modal-body">
                                                                <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                                                                <input type="hidden" name="current_image" value="<?= htmlspecialchars($product['image'] ?? '') ?>">
                                                                
                                                                <div class="mb-3">
                                                                    <label class="form-label">Product Name</label>
                                                                    <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($product['name']) ?>" required>
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label class="form-label">Description</label>
                                                                    <textarea name="description" class="form-control" rows="3"><?= htmlspecialchars($product['description']) ?></textarea>
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label class="form-label">Price (KSh)</label>
                                                                    <input type="number" name="price" step="0.01" class="form-control" value="<?= $product['price'] ?>" required>
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label class="form-label">Stock Quantity</label>
                                                                    <input type="number" name="stock" class="form-control" value="<?= $product['stock'] ?>" required>
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label class="form-label">Category</label>
                                                                    <input type="text" name="category" class="form-control" value="<?= htmlspecialchars($product['category']) ?>">
                                                                </div>
                                                                
                                                                <!-- Current Image Preview -->
                                                                <?php if (!empty($product['image'])): ?>
                                                                <div class="mb-3">
                                                                    <label class="form-label">Current Image</label>
                                                                    <div class="image-preview-container">
                                                                        <img src="<?= htmlspecialchars($product['image']) ?>" 
                                                                             alt="Current Image" 
                                                                             class="product-image-preview"
                                                                             onerror="this.style.display='none'">
                                                                        <div class="mt-2">
                                                                            <small class="text-muted"><?= htmlspecialchars($product['image']) ?></small>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                                <?php endif; ?>
                                                                
                                                                <!-- Image Update Section -->
                                                                <div class="mb-3">
                                                                    <label class="form-label">Update Product Image</label>
                                                                    
                                                                    <!-- Image Option Tabs -->
                                                                    <ul class="nav nav-tabs image-option-tabs mb-3" id="editImageOptionTabs<?= $product['id'] ?>" role="tablist">
                                                                        <li class="nav-item" role="presentation">
                                                                            <button class="nav-link active" id="edit-file-tab<?= $product['id'] ?>" data-bs-toggle="tab" data-bs-target="#edit-file-tab-pane<?= $product['id'] ?>" type="button" role="tab">Upload File</button>
                                                                        </li>
                                                                        <li class="nav-item" role="presentation">
                                                                            <button class="nav-link" id="edit-url-tab<?= $product['id'] ?>" data-bs-toggle="tab" data-bs-target="#edit-url-tab-pane<?= $product['id'] ?>" type="button" role="tab">Image URL</button>
                                                                        </li>
                                                                    </ul>
                                                                    
                                                                    <div class="tab-content" id="editImageOptionTabsContent<?= $product['id'] ?>">
                                                                        <!-- File Upload Tab -->
                                                                        <div class="tab-pane fade show active" id="edit-file-tab-pane<?= $product['id'] ?>" role="tabpanel" tabindex="0">
                                                                            <input type="file" name="image_file" class="form-control" accept="image/*">
                                                                            <small class="form-text text-muted">Supported formats: JPG, PNG, GIF, WebP (Max: 5MB)</small>
                                                                        </div>
                                                                        
                                                                        <!-- URL Input Tab -->
                                                                        <div class="tab-pane fade" id="edit-url-tab-pane<?= $product['id'] ?>" role="tabpanel" tabindex="0">
                                                                            <input type="url" name="image_url" class="form-control" placeholder="https://example.com/image.jpg" value="<?= !empty($product['image']) && filter_var($product['image'], FILTER_VALIDATE_URL) ? htmlspecialchars($product['image']) : '' ?>">
                                                                            <small class="form-text text-muted">Enter a direct link to the product image</small>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                                <button type="submit" name="update_product" class="btn btn-primary">Save Changes</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Services Tab -->
                <?php if ($active_tab === 'services'): ?>
                <div class="row">
                    <div class="col-md-4">
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0">Add New Service</h5>
                            </div>
                            <div class="card-body">
                                <?php if (isset($service_success)): ?>
                                    <div class="alert alert-success"><?= $service_success ?></div>
                                <?php endif; ?>
                                <form method="POST">
                                    <div class="mb-3">
                                        <label class="form-label">Service Name</label>
                                        <input type="text" name="name" class="form-control" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Description</label>
                                        <textarea name="description" class="form-control" rows="3"></textarea>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Price (KSh)</label>
                                        <input type="number" name="price" step="0.01" class="form-control" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Duration (minutes)</label>
                                        <input type="number" name="duration" class="form-control" value="60">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Category</label>
                                        <input type="text" name="category" class="form-control" placeholder="e.g., Car Care, Maintenance">
                                    </div>
                                    <button type="submit" name="add_service" class="btn btn-primary">Add Service</button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">All Services</h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($services)): ?>
                                    <p class="text-muted">No services found.</p>
                                <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>ID</th>
                                                <th>Name</th>
                                                <th>Description</th>
                                                <th>Price</th>
                                                <th>Duration</th>
                                                <th>Category</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($services as $service): ?>
                                            <tr>
                                                <td><?= $service['id'] ?></td>
                                                <td><?= htmlspecialchars($service['name']) ?></td>
                                                <td><?= htmlspecialchars($service['description']) ?></td>
                                                <td>KSh <?= number_format($service['price'], 2) ?></td>
                                                <td><?= $service['duration'] ?> mins</td>
                                                <td><?= htmlspecialchars($service['category']) ?></td>
                                                <td>
                                                    <button class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#editServiceModal<?= $service['id'] ?>">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <form method="POST" class="d-inline">
                                                        <input type="hidden" name="service_id" value="<?= $service['id'] ?>">
                                                        <button type="submit" name="delete_service" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure? This action cannot be undone.')">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                </td>
                                            </tr>
                                            
                                            <!-- Edit Service Modal -->
                                            <div class="modal fade" id="editServiceModal<?= $service['id'] ?>" tabindex="-1" aria-hidden="true">
                                                <div class="modal-dialog">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title">Edit Service</h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                        </div>
                                                        <form method="POST">
                                                            <div class="modal-body">
                                                                <input type="hidden" name="service_id" value="<?= $service['id'] ?>">
                                                                
                                                                <div class="mb-3">
                                                                    <label class="form-label">Service Name</label>
                                                                    <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($service['name']) ?>" required>
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label class="form-label">Description</label>
                                                                    <textarea name="description" class="form-control" rows="3"><?= htmlspecialchars($service['description']) ?></textarea>
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label class="form-label">Price (KSh)</label>
                                                                    <input type="number" name="price" step="0.01" class="form-control" value="<?= $service['price'] ?>" required>
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label class="form-label">Duration (minutes)</label>
                                                                    <input type="number" name="duration" class="form-control" value="<?= $service['duration'] ?>">
                                                                </div>
                                                                <div class="mb-3">
                                                                    <label class="form-label">Category</label>
                                                                    <input type="text" name="category" class="form-control" value="<?= htmlspecialchars($service['category']) ?>">
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                                <button type="submit" name="update_service" class="btn btn-primary">Save Changes</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Orders Tab -->
                <?php if ($active_tab === 'orders'): ?>
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Orders Management</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($orders)): ?>
                            <p class="text-muted">No orders found.</p>
                        <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Order ID</th>
                                        <th>Customer</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                        <?php if (hasTrackingNumberColumn()): ?>
                                        <th>Tracking</th>
                                        <?php endif; ?>
                                        <th>Date</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($orders as $order): ?>
                                    <tr>
                                        <td><?= $order['id'] ?></td>
                                        <td>
                                            <?= htmlspecialchars($order['user_name']) ?><br>
                                            <small><?= htmlspecialchars($order['user_email']) ?></small>
                                        </td>
                                        <td>KSh <?= number_format($order['total_amount'], 2) ?></td>
                                        <td>
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                                <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                                                    <option value="pending" <?= $order['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                                                    <option value="processing" <?= $order['status'] === 'processing' ? 'selected' : '' ?>>Processing</option>
                                                    <option value="shipped" <?= $order['status'] === 'shipped' ? 'selected' : '' ?>>Shipped</option>
                                                    <option value="completed" <?= $order['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                                                    <option value="cancelled" <?= $order['status'] === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                                                </select>
                                                <input type="hidden" name="update_status" value="1">
                                            </form>
                                        </td>
                                        <?php if (hasTrackingNumberColumn()): ?>
                                        <td>
                                            <input type="text" name="tracking_number" class="form-control form-control-sm" 
                                                   placeholder="Tracking #" value="<?= htmlspecialchars($order['tracking_number'] ?? '') ?>"
                                                   onchange="updateTracking(this, <?= $order['id'] ?>)">
                                        </td>
                                        <?php endif; ?>
                                        <td><?= date('M d, Y h:i A', strtotime($order['created_at'])) ?></td>
                                        <td>
                                            <a href="?tab=orders&view=<?= $order['id'] ?>" class="btn btn-sm btn-primary">
                                                <i class="fas fa-eye"></i> View
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Order Detail View -->
                <?php if (isset($_GET['view'])): 
                    try {
                        $order_id = $_GET['view'];
                        $order = safeQuery("SELECT o.*, u.name as user_name, u.email as user_email, u.phone as user_phone 
                                         FROM orders o JOIN users u ON o.user_id = u.id 
                                         WHERE o.id = ?", [$order_id])->fetch();
                        $order_items = safeQuery("SELECT oi.*, p.name as product_name, p.image as product_image
                                               FROM order_items oi JOIN products p ON oi.product_id = p.id 
                                               WHERE oi.order_id = ?", [$order_id])->fetchAll();
                    } catch (PDOException $e) {
                        $order = false;
                        $order_items = [];
                    }
                ?>
                <?php if ($order): ?>
                <div class="modal fade show" id="orderModal" tabindex="-1" style="display: block; background: rgba(0,0,0,0.5);">
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">Order #<?= $order['id'] ?></h5>
                                <a href="?tab=orders" class="btn-close"></a>
                            </div>
                            <div class="modal-body">
                                <div class="row mb-4">
                                    <div class="col-md-6">
                                        <h6>Customer Information</h6>
                                        <p>
                                            <strong>Name:</strong> <?= htmlspecialchars($order['user_name']) ?><br>
                                            <strong>Email:</strong> <?= htmlspecialchars($order['user_email']) ?><br>
                                            <strong>Phone:</strong> <?= htmlspecialchars($order['user_phone']) ?>
                                        </p>
                                    </div>
                                    <div class="col-md-6">
                                        <h6>Order Information</h6>
                                        <p>
                                            <strong>Date:</strong> <?= date('M d, Y h:i A', strtotime($order['created_at'])) ?><br>
                                            <strong>Status:</strong> 
                                            <span class="badge badge-<?= $order['status'] ?>">
                                                <?= ucfirst($order['status']) ?>
                                                <?php if ($order['status'] === 'cancelled' && isset($order['cancelled_by'])): ?>
                                                    (by <?= $order['cancelled_by'] ?>)
                                                <?php endif; ?>
                                            </span><br>
                                            <strong>Total:</strong> KSh <?= number_format($order['total_amount'], 2) ?><br>
                                            <?php if (hasTrackingNumberColumn() && !empty($order['tracking_number'])): ?>
                                                <strong>Tracking:</strong> <?= htmlspecialchars($order['tracking_number']) ?>
                                            <?php endif; ?>
                                        </p>
                                    </div>
                                </div>

                                <h6>Delivery Address</h6>
                                <p class="mb-4"><?= nl2br(htmlspecialchars($order['delivery_address'])) ?></p>

                                <h6>Order Items</h6>
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Product</th>
                                            <th>Price</th>
                                            <th>Quantity</th>
                                            <th>Subtotal</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($order_items as $item): ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <?php if (!empty($item['product_image'])): ?>
                                                        <img src="<?= htmlspecialchars($item['product_image']) ?>" 
                                                             alt="<?= htmlspecialchars($item['product_name']) ?>" 
                                                             class="product-image-preview me-2"
                                                             onerror="this.style.display='none'">
                                                    <?php endif; ?>
                                                    <?= htmlspecialchars($item['product_name']) ?>
                                                </div>
                                            </td>
                                            <td>KSh <?= number_format($item['price'], 2) ?></td>
                                            <td><?= $item['quantity'] ?></td>
                                            <td>KSh <?= number_format($item['price'] * $item['quantity'], 2) ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <td colspan="3" class="text-end"><strong>Total:</strong></td>
                                            <td><strong>KSh <?= number_format($order['total_amount'], 2) ?></strong></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                            <div class="modal-footer">
                                <a href="?tab=orders" class="btn btn-secondary">Close</a>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                <?php endif; ?>
                <?php endif; ?>

                <!-- Returns Tab -->
                <?php if ($active_tab === 'returns'): ?>
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Return Requests Management</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($return_requests)): ?>
                            <p class="text-muted">No return requests found.</p>
                        <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Return ID</th>
                                        <th>Customer</th>
                                        <th>Order ID</th>
                                        <th>Product</th>
                                        <th>Quantity</th>
                                        <th>Reason</th>
                                        <th>Status</th>
                                        <th>Date</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($return_requests as $return): ?>
                                    <tr>
                                        <td><?= $return['id'] ?></td>
                                        <td>
                                            <?= htmlspecialchars($return['user_name']) ?><br>
                                            <small><?= htmlspecialchars($return['user_email']) ?></small>
                                        </td>
                                        <td>#<?= $return['order_id'] ?></td>
                                        <td><?= htmlspecialchars($return['product_name']) ?></td>
                                        <td><?= $return['quantity'] ?></td>
                                        <td><?= ucfirst(str_replace('_', ' ', $return['reason'])) ?></td>
                                        <td>
                                            <span class="badge badge-<?= $return['status'] ?>">
                                                <?= ucfirst($return['status']) ?>
                                            </span>
                                        </td>
                                        <td><?= date('M d, Y', strtotime($return['created_at'])) ?></td>
                                        <td>
                                            <button class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#returnModal<?= $return['id'] ?>">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    
                                    <!-- Return Request Modal -->
                                    <div class="modal fade" id="returnModal<?= $return['id'] ?>" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Manage Return Request #<?= $return['id'] ?></h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <form method="POST">
                                                    <div class="modal-body">
                                                        <input type="hidden" name="return_id" value="<?= $return['id'] ?>">
                                                        
                                                        <div class="mb-3">
                                                            <label class="form-label">Customer</label>
                                                            <input type="text" class="form-control" value="<?= htmlspecialchars($return['user_name']) ?> (<?= htmlspecialchars($return['user_email']) ?>)" readonly>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Product</label>
                                                            <input type="text" class="form-control" value="<?= htmlspecialchars($return['product_name']) ?>" readonly>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Quantity</label>
                                                            <input type="text" class="form-control" value="<?= $return['quantity'] ?>" readonly>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Reason</label>
                                                            <input type="text" class="form-control" value="<?= ucfirst(str_replace('_', ' ', $return['reason'])) ?>" readonly>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Status</label>
                                                            <select name="return_status" class="form-select" required>
                                                                <option value="pending" <?= $return['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                                                                <option value="approved" <?= $return['status'] === 'approved' ? 'selected' : '' ?>>Approved</option>
                                                                <option value="rejected" <?= $return['status'] === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                                                            </select>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Admin Notes</label>
                                                            <textarea name="admin_notes" class="form-control" rows="3" placeholder="Add notes for the customer..."><?= htmlspecialchars($return['admin_notes'] ?? '') ?></textarea>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                        <button type="submit" name="update_return_status" class="btn btn-primary">Save Changes</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Support Tab -->
                <?php if ($active_tab === 'support'): ?>
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Support Tickets Management</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($support_tickets)): ?>
                            <p class="text-muted">No support tickets found.</p>
                        <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Ticket ID</th>
                                        <th>Customer</th>
                                        <th>Subject</th>
                                        <th>Priority</th>
                                        <th>Status</th>
                                        <th>Date</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($support_tickets as $ticket): ?>
                                    <tr>
                                        <td><?= $ticket['id'] ?></td>
                                        <td>
                                            <?= htmlspecialchars($ticket['user_name']) ?><br>
                                            <small><?= htmlspecialchars($ticket['user_email']) ?></small>
                                        </td>
                                        <td><?= htmlspecialchars($ticket['subject']) ?></td>
                                        <td>
                                            <span class="badge bg-<?= 
                                                $ticket['priority'] === 'urgent' ? 'danger' : 
                                                ($ticket['priority'] === 'high' ? 'warning' : 
                                                ($ticket['priority'] === 'medium' ? 'info' : 'secondary')) ?>">
                                                <?= ucfirst($ticket['priority']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge badge-<?= $ticket['status'] ?>">
                                                <?= ucfirst(str_replace('_', ' ', $ticket['status'])) ?>
                                            </span>
                                        </td>
                                        <td><?= date('M d, Y', strtotime($ticket['created_at'])) ?></td>
                                        <td>
                                            <button class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#ticketModal<?= $ticket['id'] ?>">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    
                                    <!-- Support Ticket Modal -->
                                    <div class="modal fade" id="ticketModal<?= $ticket['id'] ?>" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-lg">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Support Ticket #<?= $ticket['id'] ?></h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <form method="POST">
                                                    <div class="modal-body">
                                                        <input type="hidden" name="ticket_id" value="<?= $ticket['id'] ?>">
                                                        
                                                        <div class="row mb-3">
                                                            <div class="col-md-6">
                                                                <label class="form-label">Customer</label>
                                                                <input type="text" class="form-control" value="<?= htmlspecialchars($ticket['user_name']) ?> (<?= htmlspecialchars($ticket['user_email']) ?>)" readonly>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <label class="form-label">Order ID</label>
                                                                <input type="text" class="form-control" value="<?= $ticket['order_id'] ? '#' . $ticket['order_id'] : 'N/A' ?>" readonly>
                                                            </div>
                                                        </div>
                                                        
                                                        <div class="mb-3">
                                                            <label class="form-label">Subject</label>
                                                            <input type="text" class="form-control" value="<?= htmlspecialchars($ticket['subject']) ?>" readonly>
                                                        </div>
                                                        
                                                        <div class="mb-3">
                                                            <label class="form-label">Customer Message</label>
                                                            <textarea class="form-control" rows="4" readonly><?= htmlspecialchars($ticket['message']) ?></textarea>
                                                        </div>
                                                        
                                                        <?php if (!empty($ticket['admin_response'])): ?>
                                                        <div class="mb-3">
                                                            <label class="form-label">Previous Admin Response</label>
                                                            <textarea class="form-control" rows="3" readonly><?= htmlspecialchars($ticket['admin_response']) ?></textarea>
                                                        </div>
                                                        <?php endif; ?>
                                                        
                                                        <div class="mb-3">
                                                            <label class="form-label">Status</label>
                                                            <select name="ticket_status" class="form-select" required>
                                                                <option value="open" <?= $ticket['status'] === 'open' ? 'selected' : '' ?>>Open</option>
                                                                <option value="in_progress" <?= $ticket['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                                                                <option value="resolved" <?= $ticket['status'] === 'resolved' ? 'selected' : '' ?>>Resolved</option>
                                                                <option value="closed" <?= $ticket['status'] === 'closed' ? 'selected' : '' ?>>Closed</option>
                                                            </select>
                                                        </div>
                                                        
                                                        <div class="mb-3">
                                                            <label class="form-label">Admin Response</label>
                                                            <textarea name="admin_response" class="form-control" rows="4" placeholder="Enter your response to the customer..."><?= htmlspecialchars($ticket['admin_response'] ?? '') ?></textarea>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                        <button type="submit" name="update_ticket_status" class="btn btn-primary">Save Changes</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Bookings Tab -->
                <?php if ($active_tab === 'bookings'): ?>
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Service Bookings Management</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($service_bookings)): ?>
                            <p class="text-muted">No service bookings found.</p>
                        <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Booking ID</th>
                                        <th>Customer</th>
                                        <th>Service</th>
                                        <th>Vehicle</th>
                                        <th>Booking Date</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($service_bookings as $booking): ?>
                                    <tr>
                                        <td><?= $booking['id'] ?></td>
                                        <td>
                                            <?= htmlspecialchars($booking['user_name']) ?><br>
                                            <small><?= htmlspecialchars($booking['user_email']) ?></small><br>
                                            <small><?= htmlspecialchars($booking['user_phone']) ?></small>
                                        </td>
                                        <td>
                                            <?= htmlspecialchars($booking['service_name']) ?><br>
                                            <small>KSh <?= number_format($booking['service_price'], 2) ?></small>
                                        </td>
                                        <td>
                                            <?= htmlspecialchars($booking['vehicle_type']) ?><br>
                                            <small><?= htmlspecialchars($booking['license_plate']) ?></small>
                                        </td>
                                        <td><?= date('M d, Y h:i A', strtotime($booking['booking_date'])) ?></td>
                                        <td>
                                            <span class="badge badge-<?= $booking['status'] ?>">
                                                <?= ucfirst(str_replace('_', ' ', $booking['status'])) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#bookingModal<?= $booking['id'] ?>">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    
                                    <!-- Booking Modal -->
                                    <div class="modal fade" id="bookingModal<?= $booking['id'] ?>" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Manage Booking #<?= $booking['id'] ?></h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <form method="POST">
                                                    <div class="modal-body">
                                                        <input type="hidden" name="booking_id" value="<?= $booking['id'] ?>">
                                                        
                                                        <div class="mb-3">
                                                            <label class="form-label">Customer</label>
                                                            <input type="text" class="form-control" value="<?= htmlspecialchars($booking['user_name']) ?> (<?= htmlspecialchars($booking['user_email']) ?>)" readonly>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Service</label>
                                                            <input type="text" class="form-control" value="<?= htmlspecialchars($booking['service_name']) ?> - KSh <?= number_format($booking['service_price'], 2) ?>" readonly>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Vehicle Information</label>
                                                            <input type="text" class="form-control" value="<?= htmlspecialchars($booking['vehicle_type']) ?> - <?= htmlspecialchars($booking['license_plate']) ?>" readonly>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Booking Date</label>
                                                            <input type="text" class="form-control" value="<?= date('M d, Y h:i A', strtotime($booking['booking_date'])) ?>" readonly>
                                                        </div>
                                                        <?php if (!empty($booking['additional_notes'])): ?>
                                                        <div class="mb-3">
                                                            <label class="form-label">Customer Notes</label>
                                                            <textarea class="form-control" rows="2" readonly><?= htmlspecialchars($booking['additional_notes']) ?></textarea>
                                                        </div>
                                                        <?php endif; ?>
                                                        <div class="mb-3">
                                                            <label class="form-label">Status</label>
                                                            <select name="booking_status" class="form-select" required>
                                                                <option value="pending" <?= $booking['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                                                                <option value="confirmed" <?= $booking['status'] === 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
                                                                <option value="in_progress" <?= $booking['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                                                                <option value="completed" <?= $booking['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                                                                <option value="cancelled" <?= $booking['status'] === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                                                            </select>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Admin Notes</label>
                                                            <textarea name="booking_admin_notes" class="form-control" rows="3" placeholder="Add internal notes or instructions..."><?= htmlspecialchars($booking['admin_notes'] ?? '') ?></textarea>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                        <button type="submit" name="update_booking_status" class="btn btn-primary">Save Changes</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Close order modal when clicking outside
        document.addEventListener('DOMContentLoaded', function() {
            const orderModal = document.getElementById('orderModal');
            if (orderModal) {
                orderModal.addEventListener('click', function(e) {
                    if (e.target === this) {
                        window.location.href = '?tab=orders';
                    }
                });
            }
        });

        // Update tracking number
        function updateTracking(input, orderId) {
            const trackingNumber = input.value;
            const formData = new FormData();
            formData.append('order_id', orderId);
            formData.append('tracking_number', trackingNumber);
            formData.append('update_status', '1');
            formData.append('status', 'shipped'); // Assuming tracking means shipped
            
            fetch('', {
                method: 'POST',
                body: formData
            }).then(response => {
                if (response.ok) {
                    input.classList.add('is-valid');
                    setTimeout(() => {
                        input.classList.remove('is-valid');
                    }, 2000);
                }
            });
        }

        // Auto-refresh for pending actions
        setInterval(() => {
            const activeTab = '<?= $active_tab ?>';
            if (activeTab === 'dashboard' || activeTab === 'returns' || activeTab === 'support' || activeTab === 'bookings') {
                window.location.reload();
            }
        }, 30000); // Refresh every 30 seconds for real-time updates
    </script>
</body>
</html>