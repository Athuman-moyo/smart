<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'products.php';

// Ensure session is active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$user = getCurrentUser();
if (!$user) {
    die("User not found.");
}

// Handle order actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['cancel_order'])) {
        $order_id = $_POST['order_id'];
        $stmt = $pdo->prepare("UPDATE orders SET status = 'cancelled', cancelled_at = NOW(), cancelled_by = 'user' WHERE id = ? AND user_id = ?");
        if ($stmt->execute([$order_id, $user['id']])) {
            $_SESSION['success_message'] = "Order #{$order_id} has been cancelled successfully.";
        } else {
            $_SESSION['error_message'] = "Failed to cancel order. Please try again.";
        }
    }
    
    if (isset($_POST['reorder'])) {
        $order_id = $_POST['order_id'];
        $order_details = getOrderDetails($order_id);
        
        if ($order_details && isset($order_details['items'])) {
            $reorder_items = [];
            foreach ($order_details['items'] as $item) {
                $reorder_items[] = [
                    'product_id' => $item['product_id'],
                    'name' => $item['name'],
                    'price' => $item['price'],
                    'quantity' => $item['quantity']
                ];
            }
            $_SESSION['reorder_items'] = $reorder_items;
            $_SESSION['success_message'] = "Items from order #{$order_id} have been added to your cart!";
        }
    }
    
    if (isset($_POST['request_return'])) {
        $order_id = $_POST['order_id'];
        $product_id = $_POST['product_id'];
        $reason = $_POST['return_reason'];
        $quantity = $_POST['return_quantity'];
        
        // Check if return request already exists
        $check_stmt = $pdo->prepare("SELECT id FROM return_requests WHERE order_id = ? AND product_id = ? AND status != 'rejected'");
        $check_stmt->execute([$order_id, $product_id]);
        
        if ($check_stmt->rowCount() > 0) {
            $_SESSION['error_message'] = "A return request for this product already exists.";
        } else {
            $stmt = $pdo->prepare("INSERT INTO return_requests (order_id, user_id, product_id, reason, quantity, status, created_at) VALUES (?, ?, ?, ?, ?, 'pending', NOW())");
            if ($stmt->execute([$order_id, $user['id'], $product_id, $reason, $quantity])) {
                $_SESSION['success_message'] = "Return request submitted successfully! We'll process it within 3-5 business days.";
            } else {
                $_SESSION['error_message'] = "Failed to submit return request.";
            }
        }
    }
    
    if (isset($_POST['track_order'])) {
        $order_id = $_POST['order_id'];
        // In a real system, this would integrate with a shipping API
        $tracking_info = [
            'status' => 'in_transit',
            'estimated_delivery' => date('Y-m-d', strtotime('+3 days')),
            'current_location' => 'Nairobi Distribution Center',
            'tracking_number' => 'TRK' . str_pad($order_id, 8, '0', STR_PAD_LEFT),
            'updates' => [
                ['date' => date('Y-m-d H:i:s', strtotime('-2 days')), 'status' => 'Order confirmed', 'location' => 'Warehouse'],
                ['date' => date('Y-m-d H:i:s', strtotime('-1 day')), 'status' => 'Processing', 'location' => 'Quality Check'],
                ['date' => date('Y-m-d H:i:s', strtotime('-12 hours')), 'status' => 'Shipped', 'location' => 'Mombasa Hub'],
                ['date' => date('Y-m-d H:i:s'), 'status' => 'In transit', 'location' => 'Nairobi Distribution Center']
            ]
        ];
        $_SESSION['tracking_info'] = $tracking_info;
        $_SESSION['tracked_order'] = $order_id;
    }
    
    if (isset($_POST['contact_support'])) {
        $order_id = $_POST['order_id'] ?? null;
        $subject = $_POST['support_subject'];
        $message = $_POST['support_message'];
        $priority = $_POST['support_priority'];
        
        $stmt = $pdo->prepare("INSERT INTO support_tickets (user_id, order_id, subject, message, priority, status, created_at) VALUES (?, ?, ?, ?, ?, 'open', NOW())");
        if ($stmt->execute([$user['id'], $order_id, $subject, $message, $priority])) {
            $_SESSION['success_message'] = "Support ticket created successfully! We'll contact you within 24 hours.";
        } else {
            $_SESSION['error_message'] = "Failed to create support ticket.";
        }
    }
    
    if (isset($_POST['download_invoice'])) {
        $order_id = $_POST['order_id'];
        // Try to generate PDF, fallback to HTML if PDF library not available
        if (function_exists('generateInvoicePDF')) {
            generateInvoicePDF($order_id, $user['id']);
        } else {
            generateSimpleInvoicePDF($order_id, $user['id']);
        }
        exit;
    }
    
    // Redirect to prevent form resubmission
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

// Get success/error messages from session
$success_message = $_SESSION['success_message'] ?? '';
$error_message = $_SESSION['error_message'] ?? '';
unset($_SESSION['success_message'], $_SESSION['error_message']);

// Get orders with filtering
$status_filter = $_GET['status'] ?? 'all';
$search_query = $_GET['search'] ?? '';

$orders = getUserOrders($user['id']);

// Apply filters
if ($status_filter !== 'all') {
    $orders = array_filter($orders, function($order) use ($status_filter) {
        return $order['status'] === $status_filter;
    });
}

if (!empty($search_query)) {
    $orders = array_filter($orders, function($order) use ($search_query) {
        $orderDetails = getOrderDetails($order['id']);
        foreach ($orderDetails['items'] as $item) {
            if (stripos($item['name'], $search_query) !== false) {
                return true;
            }
        }
        return stripos($order['id'], $search_query) !== false;
    });
}

// Sort orders by date (newest first)
usort($orders, function($a, $b) {
    return strtotime($b['created_at']) - strtotime($a['created_at']);
});

// Statistics
$total_orders = count(getUserOrders($user['id'])); // All orders, not filtered
$pending_orders = count(array_filter($orders, function($order) {
    return $order['status'] === 'pending';
}));
$completed_orders = count(array_filter($orders, function($order) {
    return $order['status'] === 'completed';
}));
$total_spent = array_sum(array_column($orders, 'total_amount'));

// Get return requests for the user
$return_requests_stmt = $pdo->prepare("
    SELECT rr.*, p.name as product_name 
    FROM return_requests rr 
    LEFT JOIN products p ON rr.product_id = p.id 
    WHERE rr.user_id = ? 
    ORDER BY rr.created_at DESC
");
$return_requests_stmt->execute([$user['id']]);
$return_requests = $return_requests_stmt->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Management - Smart Company</title>
    <!-- Bootstrap 5 CDN -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #FF6B00;
            --secondary-color: #0F3443;
            --accent-color: #FFA500;
            --light-color: #F8F9FA;
            --dark-color: #343A40;
        }
        
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f8f9fa;
            color: var(--dark-color);
            padding-top: 120px;
        }
        
        /* Header Styles - Consistent with index.php */
        .top-strip {
            position: fixed;
            top: 0;
            width: 100%;
            background-color: var(--secondary-color);
            color: white;
            padding: 8px 0;
            z-index: 1040;
        }
        
        .navbar {
            position: fixed;
            top: 40px;
            width: 100%;
            background: linear-gradient(90deg, var(--primary-color), var(--accent-color));
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            z-index: 1030;
            transition: all 0.3s ease;
        }
        
        .order-stats {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 30px;
        }
        .stat-card {
            text-align: center;
            padding: 15px;
        }
        .stat-number {
            font-size: 2.5rem;
            font-weight: bold;
            margin-bottom: 5px;
        }
        .stat-label {
            font-size: 0.9rem;
            opacity: 0.9;
        }
        .order-card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            transition: transform 0.3s ease;
        }
        .order-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 15px rgba(0,0,0,0.2);
        }
        .order-header {
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            color: white;
            padding: 15px 20px;
            border-radius: 10px 10px 0 0;
        }
        .order-status-badge {
            font-size: 0.8rem;
            padding: 5px 10px;
            border-radius: 20px;
        }
        .order-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin: 15px 0;
        }
        .action-btn {
            padding: 8px 15px;
            border: none;
            border-radius: 5px;
            font-size: 0.9rem;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .action-btn:hover {
            transform: translateY(-2px);
        }
        .tracking-timeline {
            position: relative;
            padding: 20px 0;
        }
        .tracking-step {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
            position: relative;
        }
        .tracking-step::before {
            content: '';
            position: absolute;
            left: 15px;
            top: 30px;
            bottom: -15px;
            width: 2px;
            background: #e9ecef;
        }
        .tracking-step:last-child::before {
            display: none;
        }
        .step-icon {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: #6c757d;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            z-index: 2;
        }
        .step-icon.active {
            background: var(--success-color);
        }
        .step-icon.completed {
            background: var(--info-color);
        }
        .quick-actions {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 30px;
        }
        .filter-section {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .nav-tabs .nav-link.active {
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            color: white;
            border: none;
        }
        .nav-tabs .nav-link {
            color: var(--primary-color);
            border: 1px solid #dee2e6;
        }
        .return-request-card {
            border-left: 4px solid var(--info-color);
        }
        .return-request-card.approved {
            border-left-color: var(--success-color);
        }
        .return-request-card.rejected {
            border-left-color: var(--danger-color);
        }
        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            border: none;
        }
        .btn-primary:hover {
            background: linear-gradient(135deg, #e55a00, #e59400);
            transform: translateY(-2px);
        }
        
        /* Cancellation badge */
        .cancellation-badge {
            background: #dc3545;
            color: white;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            margin-left: 5px;
        }
        
        /* Responsive Adjustments */
        @media (max-width: 768px) {
            body {
                padding-top: 100px;
            }
            
            .navbar {
                top: 30px;
            }
            
            .order-actions {
                flex-direction: column;
            }
            
            .action-btn {
                width: 100%;
                margin-bottom: 5px;
            }
        }
    </style>
</head>
<body>
    <!-- Top Strip - Consistent with index.php -->
    <div class="top-strip">
        <div class="container d-flex justify-content-between align-items-center">
            <p class="m-0"><i class="fas fa-map-marker-alt me-2"></i> Kenya/Kwale</p>
            <div>
                <?php if ($user): ?>
                    <div class="dropdown">
                        <button class="btn btn-sm btn-outline-light dropdown-toggle" type="button" id="userDropdown" data-bs-toggle="dropdown">
                            <i class="fas fa-user me-1"></i> <?= htmlspecialchars($user['name']) ?>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="profile.php"><i class="fas fa-user me-2"></i> Profile</a></li>
                            <li><a class="dropdown-item" href="orders.php"><i class="fas fa-history me-2"></i> Orders</a></li>
                            <li><a class="dropdown-item" href="bookings.php"><i class="fas fa-history me-2"></i> Bookings</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" onclick="logout()"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
                        </ul>
                    </div>
                <?php else: ?>
                    <button class="btn btn-sm btn-outline-light" data-bs-toggle="modal" data-bs-target="#loginModal">Login</button>
                    <button class="btn btn-sm btn-outline-light ms-2" data-bs-toggle="modal" data-bs-target="#registerModal">Register</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Navigation - Consistent with index.php -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container">
            <a class="navbar-brand fw-bold" href="index.php">
                <i class="fas fa-star me-2"></i>SMART COMPANY
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="index.php">Home</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="index.php#products">Products</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="index.php#services">Services</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="index.php#about">About</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="index.php#contact">Contact</a>
                    </li>
                    <li class="nav-item active">
                        <a class="nav-link" href="orders.php">Orders</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container py-5">
        <!-- Order Statistics -->
        <div class="order-stats">
            <div class="row text-center">
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="stat-number"><?= $total_orders ?></div>
                        <div class="stat-label">Total Orders</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="stat-number"><?= $pending_orders ?></div>
                        <div class="stat-label">Pending</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="stat-number"><?= $completed_orders ?></div>
                        <div class="stat-label">Completed</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="stat-number">Ksh <?= number_format($total_spent, 2) ?></div>
                        <div class="stat-label">Total Spent</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <div class="row">
                <div class="col-md-4">
                    <a href="index.php#products" class="btn btn-primary btn-block">
                        <i class="fas fa-shopping-cart me-2"></i>Continue Shopping
                    </a>
                </div>
                <div class="col-md-4">
                    <button class="btn btn-info btn-block" data-bs-toggle="modal" data-bs-target="#supportModal">
                        <i class="fas fa-headset me-2"></i>Contact Support
                    </button>
                </div>
                <div class="col-md-4">
                    <a href="profile.php" class="btn btn-success btn-block">
                        <i class="fas fa-user me-2"></i>Manage Account
                    </a>
                </div>
            </div>
        </div>

        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?= $success_message ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <?= $error_message ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Tabs for Orders and Returns -->
        <ul class="nav nav-tabs mb-4" id="ordersTabs" role="tablist">
            <li class="nav-item">
                <a class="nav-link active" id="orders-tab" data-bs-toggle="tab" href="#orders" role="tab">
                    <i class="fas fa-shopping-bag me-2"></i>My Orders (<?= count($orders) ?>)
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" id="returns-tab" data-bs-toggle="tab" href="#returns" role="tab">
                    <i class="fas fa-undo me-2"></i>Return Requests (<?= count($return_requests) ?>)
                </a>
            </li>
        </ul>

        <div class="tab-content" id="ordersTabsContent">
            <!-- Orders Tab -->
            <div class="tab-pane fade show active" id="orders" role="tabpanel">
                <!-- Filters -->
                <div class="filter-section">
                    <form method="GET" class="row">
                        <div class="col-md-4">
                            <label><strong>Filter by Status:</strong></label>
                            <select name="status" class="form-control" onchange="this.form.submit()">
                                <option value="all" <?= $status_filter === 'all' ? 'selected' : '' ?>>All Orders</option>
                                <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="processing" <?= $status_filter === 'processing' ? 'selected' : '' ?>>Processing</option>
                                <option value="shipped" <?= $status_filter === 'shipped' ? 'selected' : '' ?>>Shipped</option>
                                <option value="completed" <?= $status_filter === 'completed' ? 'selected' : '' ?>>Completed</option>
                                <option value="cancelled" <?= $status_filter === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label><strong>Search Orders:</strong></label>
                            <div class="input-group">
                                <input type="text" name="search" class="form-control" placeholder="Search by order ID or product name..." value="<?= htmlspecialchars($search_query) ?>">
                                <div class="input-group-append">
                                    <button class="btn btn-primary" type="submit">
                                        <i class="fas fa-search"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <label>&nbsp;</label>
                            <a href="orders.php" class="btn btn-secondary btn-block">Reset</a>
                        </div>
                    </form>
                </div>

                <!-- Orders List -->
                <?php if (empty($orders)): ?>
                    <div class="alert alert-info text-center">
                        <h4>No orders found</h4>
                        <p>You haven't placed any orders yet or no orders match your search criteria.</p>
                        <a href="index.php#products" class="btn btn-primary">Start Shopping</a>
                    </div>
                <?php else: ?>
                    <div class="orders-list">
                        <?php foreach ($orders as $order): ?>
                            <?php 
                            $orderDetails = getOrderDetails($order['id']);
                            // Check if order was cancelled by user
                            $cancelled_by_user = ($order['status'] === 'cancelled' && isset($order['cancelled_by']) && $order['cancelled_by'] === 'user');
                            ?>
                            <div class="card order-card">
                                <div class="order-header">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <h5 class="mb-1">Order #<?= $order['id'] ?></h5>
                                            <small class="d-block">Placed on <?= date('F j, Y \a\t g:i a', strtotime($order['created_at'])) ?></small>
                                            <?php if ($order['status'] === 'shipped' && !empty($order['tracking_number'])): ?>
                                                <small class="d-block mt-1">
                                                    <i class="fas fa-shipping-fast me-1"></i>
                                                    Tracking: <?= $order['tracking_number'] ?>
                                                </small>
                                            <?php endif; ?>
                                            <?php if ($cancelled_by_user): ?>
                                                <small class="d-block mt-1 text-warning">
                                                    <i class="fas fa-info-circle me-1"></i>
                                                    Cancelled by you on <?= date('F j, Y \a\t g:i a', strtotime($order['cancelled_at'])) ?>
                                                </small>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-right">
                                            <div class="order-status-badge badge bg-<?= 
                                                $order['status'] === 'completed' ? 'success' : 
                                                ($order['status'] === 'processing' ? 'warning' : 
                                                ($order['status'] === 'cancelled' ? 'danger' : 
                                                ($order['status'] === 'shipped' ? 'info' : 'primary'))) 
                                            ?>">
                                                <?= ucfirst($order['status']) ?>
                                                <?php if ($cancelled_by_user): ?>
                                                    <span class="cancellation-badge">by you</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-white mt-1">Ksh <?= number_format($order['total_amount'], 2) ?></div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="card-body">
                                    <!-- Order Items Summary -->
                                    <div class="row mb-3">
                                        <div class="col-md-8">
                                            <h6>Items:</h6>
                                            <div class="d-flex flex-wrap">
                                                <?php foreach (array_slice($orderDetails['items'], 0, 3) as $item): ?>
                                                    <div class="me-3 mb-2">
                                                        <small><?= htmlspecialchars($item['name']) ?> x <?= $item['quantity'] ?></small>
                                                    </div>
                                                <?php endforeach; ?>
                                                <?php if (count($orderDetails['items']) > 3): ?>
                                                    <div class="mb-2">
                                                        <small class="text-muted">+<?= count($orderDetails['items']) - 3 ?> more items</small>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="col-md-4 text-right">
                                            <small class="text-muted d-block">Payment: <?= ucfirst($order['payment_method']) ?></small>
                                            <small class="text-muted d-block">Items: <?= count($orderDetails['items']) ?></small>
                                        </div>
                                    </div>

                                    <!-- Order Actions -->
                                    <div class="order-actions">
                                        <?php if ($order['status'] === 'pending' || $order['status'] === 'processing'): ?>
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                                <button type="submit" name="cancel_order" class="action-btn btn-danger" 
                                                        onclick="return confirm('Are you sure you want to cancel this order?')">
                                                    <i class="fas fa-times me-1"></i> Cancel Order
                                                </button>
                                            </form>
                                            
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                                <button type="submit" name="track_order" class="action-btn btn-info">
                                                    <i class="fas fa-shipping-fast me-1"></i> Track Order
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        
                                        <?php if ($order['status'] === 'shipped'): ?>
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                                <button type="submit" name="track_order" class="action-btn btn-info">
                                                    <i class="fas fa-map-marker-alt me-1"></i> Track Package
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        
                                        <?php if ($order['status'] === 'completed'): ?>
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                                <button type="submit" name="reorder" class="action-btn btn-primary">
                                                    <i class="fas fa-redo me-1"></i> Reorder All
                                                </button>
                                            </form>
                                            
                                            <button class="action-btn btn-warning" data-bs-toggle="modal" data-bs-target="#returnModal<?= $order['id'] ?>">
                                                <i class="fas fa-undo me-1"></i> Return Items
                                            </button>
                                        <?php endif; ?>
                                        
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                            <button type="submit" name="download_invoice" class="action-btn btn-success">
                                                <i class="fas fa-file-pdf me-1"></i> Download Invoice
                                            </button>
                                        </form>
                                        
                                        <button class="action-btn btn-secondary" data-bs-toggle="collapse" data-bs-target="#orderDetails<?= $order['id'] ?>">
                                            <i class="fas fa-info-circle me-1"></i> View Details
                                        </button>
                                    </div>

                                    <!-- Order Tracking (if available) -->
                                    <?php if (isset($_SESSION['tracked_order']) && $_SESSION['tracked_order'] == $order['id']): ?>
                                        <div class="tracking-timeline mt-3 p-3 bg-light rounded">
                                            <h6><i class="fas fa-shipping-fast me-2"></i>Order Tracking</h6>
                                            <div class="mb-2">
                                                <strong>Tracking Number:</strong> <?= $_SESSION['tracking_info']['tracking_number'] ?><br>
                                                <strong>Current Status:</strong> <?= ucfirst(str_replace('_', ' ', $_SESSION['tracking_info']['status'])) ?><br>
                                                <strong>Estimated Delivery:</strong> <?= date('F j, Y', strtotime($_SESSION['tracking_info']['estimated_delivery'])) ?>
                                            </div>
                                            <?php foreach ($_SESSION['tracking_info']['updates'] as $index => $update): ?>
                                                <div class="tracking-step">
                                                    <div class="step-icon <?= $index === count($_SESSION['tracking_info']['updates']) - 1 ? 'active' : 'completed' ?>">
                                                        <i class="fas fa-<?= $index === count($_SESSION['tracking_info']['updates']) - 1 ? 'circle' : 'check' ?>"></i>
                                                    </div>
                                                    <div>
                                                        <strong><?= $update['status'] ?></strong>
                                                        <div class="text-muted"><?= $update['location'] ?></div>
                                                        <small class="text-muted"><?= date('M j, g:i a', strtotime($update['date'])) ?></small>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <?php unset($_SESSION['tracked_order'], $_SESSION['tracking_info']); ?>
                                    <?php endif; ?>

                                    <!-- Order Details Collapse -->
                                    <div class="collapse mt-3" id="orderDetails<?= $order['id'] ?>">
                                        <div class="card card-body">
                                            <h6>Order Details</h6>
                                            <div class="row">
                                                <div class="col-md-6">
                                                    <p><strong>Delivery Address:</strong><br><?= nl2br(htmlspecialchars($order['delivery_address'])) ?></p>
                                                </div>
                                                <div class="col-md-6">
                                                    <p><strong>Contact Info:</strong><br>
                                                        <?= htmlspecialchars($user['name']) ?><br>
                                                        <?= htmlspecialchars($user['email']) ?><br>
                                                        <?= htmlspecialchars($user['phone']) ?>
                                                    </p>
                                                </div>
                                            </div>
                                            
                                            <h6>Order Items</h6>
                                            <div class="table-responsive">
                                                <table class="table table-sm">
                                                    <thead>
                                                        <tr>
                                                            <th>Product</th>
                                                            <th>Price</th>
                                                            <th>Quantity</th>
                                                            <th>Total</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php foreach ($orderDetails['items'] as $item): ?>
                                                            <tr>
                                                                <td><?= htmlspecialchars($item['name']) ?></td>
                                                                <td>Ksh <?= number_format($item['price'], 2) ?></td>
                                                                <td><?= $item['quantity'] ?></td>
                                                                <td>Ksh <?= number_format($item['price'] * $item['quantity'], 2) ?></td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                    <tfoot>
                                                        <tr>
                                                            <td colspan="3" class="text-right"><strong>Total:</strong></td>
                                                            <td><strong>Ksh <?= number_format($order['total_amount'], 2) ?></strong></td>
                                                        </tr>
                                                    </tfoot>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Return Modal for each order -->
                            <div class="modal fade" id="returnModal<?= $order['id'] ?>" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title">Return Items - Order #<?= $order['id'] ?></h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <form method="POST">
                                            <div class="modal-body">
                                                <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                                <div class="form-group mb-3">
                                                    <label class="form-label">Select Product to Return:</label>
                                                    <select name="product_id" class="form-control" required>
                                                        <option value="">Select a product...</option>
                                                        <?php foreach ($orderDetails['items'] as $item): ?>
                                                            <option value="<?= $item['product_id'] ?>">
                                                                <?= htmlspecialchars($item['name']) ?> (Qty: <?= $item['quantity'] ?>)
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div class="form-group mb-3">
                                                    <label class="form-label">Quantity to Return:</label>
                                                    <input type="number" name="return_quantity" class="form-control" min="1" required>
                                                </div>
                                                <div class="form-group mb-3">
                                                    <label class="form-label">Reason for Return:</label>
                                                    <select name="return_reason" class="form-control" required>
                                                        <option value="">Select reason...</option>
                                                        <option value="damaged">Product Damaged</option>
                                                        <option value="wrong_item">Wrong Item Received</option>
                                                        <option value="not_as_described">Not as Described</option>
                                                        <option value="changed_mind">Changed Mind</option>
                                                        <option value="defective">Defective Product</option>
                                                        <option value="other">Other</option>
                                                    </select>
                                                </div>
                                                <div class="form-group mb-3">
                                                    <label class="form-label">Additional Notes (Optional):</label>
                                                    <textarea name="return_notes" class="form-control" rows="3" placeholder="Please provide any additional information about your return..."></textarea>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                <button type="submit" name="request_return" class="btn btn-primary">Submit Return Request</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Returns Tab -->
            <div class="tab-pane fade" id="returns" role="tabpanel">
                <?php if (empty($return_requests)): ?>
                    <div class="alert alert-info text-center">
                        <h4>No return requests</h4>
                        <p>You haven't submitted any return requests yet.</p>
                        <p>You can request returns for completed orders from the "My Orders" tab.</p>
                    </div>
                <?php else: ?>
                    <div class="return-requests">
                        <?php foreach ($return_requests as $request): ?>
                            <div class="card mb-3 return-request-card <?= $request['status'] ?>">
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-8">
                                            <h6>Return Request #<?= $request['id'] ?></h6>
                                            <p class="mb-1"><strong>Product:</strong> <?= htmlspecialchars($request['product_name']) ?></p>
                                            <p class="mb-1"><strong>Order ID:</strong> #<?= $request['order_id'] ?></p>
                                            <p class="mb-1"><strong>Quantity:</strong> <?= $request['quantity'] ?></p>
                                            <p class="mb-1"><strong>Reason:</strong> <?= ucfirst(str_replace('_', ' ', $request['reason'])) ?></p>
                                            <p class="mb-1"><strong>Submitted:</strong> <?= date('F j, Y \a\t g:i a', strtotime($request['created_at'])) ?></p>
                                            <?php if (!empty($request['admin_notes'])): ?>
                                                <p class="mb-1"><strong>Admin Response:</strong> <?= htmlspecialchars($request['admin_notes']) ?></p>
                                            <?php endif; ?>
                                        </div>
                                        <div class="col-md-4 text-right">
                                            <div class="badge bg-<?= 
                                                $request['status'] === 'approved' ? 'success' : 
                                                ($request['status'] === 'rejected' ? 'danger' : 'warning')
                                            ?> p-2 mb-2">
                                                <?= ucfirst($request['status']) ?>
                                            </div>
                                            <br>
                                            <?php if ($request['status'] === 'approved'): ?>
                                                <small class="text-success">
                                                    <i class="fas fa-check-circle me-1"></i>
                                                    Refund processed
                                                </small>
                                            <?php elseif ($request['status'] === 'rejected'): ?>
                                                <small class="text-danger">
                                                    <i class="fas fa-times-circle me-1"></i>
                                                    Request denied
                                                </small>
                                            <?php else: ?>
                                                <small class="text-warning">
                                                    <i class="fas fa-clock me-1"></i>
                                                    Under review
                                                </small>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Support Modal -->
    <div class="modal fade" id="supportModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Contact Support</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="form-group mb-3">
                            <label class="form-label">Related Order (Optional):</label>
                            <select name="order_id" class="form-control">
                                <option value="">Select order...</option>
                                <?php foreach ($orders as $order): ?>
                                    <option value="<?= $order['id'] ?>">Order #<?= $order['id'] ?> - <?= date('M j, Y', strtotime($order['created_at'])) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group mb-3">
                            <label class="form-label">Subject:</label>
                            <input type="text" name="support_subject" class="form-control" required placeholder="Brief description of your issue">
                        </div>
                        <div class="form-group mb-3">
                            <label class="form-label">Priority:</label>
                            <select name="support_priority" class="form-control" required>
                                <option value="low">Low - General inquiry</option>
                                <option value="medium" selected>Medium - Order issue</option>
                                <option value="high">High - Urgent problem</option>
                                <option value="urgent">Urgent - Critical issue</option>
                            </select>
                        </div>
                        <div class="form-group mb-3">
                            <label class="form-label">Message:</label>
                            <textarea name="support_message" class="form-control" rows="5" required placeholder="Please provide detailed information about your issue..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="contact_support" class="btn btn-primary">Submit Ticket</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="py-5 bg-dark text-white">
        <div class="container">
            <div class="row">
                <div class="col-lg-4 mb-4">
                    <h4>Smart Company</h4>
                    <p>Your trusted provider of quality beverages, car care products, and services in Kwale County.</p>
                    <div class="social-icons">
                        <a href="#"><i class="fab fa-facebook-f"></i></a>
                        <a href="#"><i class="fab fa-twitter"></i></a>
                        <a href="#"><i class="fab fa-instagram"></i></a>
                        <a href="#"><i class="fab fa-whatsapp"></i></a>
                    </div>
                </div>
                <div class="col-lg-2 col-md-6 mb-4">
                    <h5>Quick Links</h5>
                    <ul class="list-unstyled">
                        <li><a href="index.php" class="text-white">Home</a></li>
                        <li><a href="index.php#products" class="text-white">Products</a></li>
                        <li><a href="index.php#services" class="text-white">Services</a></li>
                        <li><a href="index.php#about" class="text-white">About</a></li>
                        <li><a href="index.php#contact" class="text-white">Contact</a></li>
                    </ul>
                </div>
                <div class="col-lg-3 col-md-6 mb-4">
                    <h5>Customer Service</h5>
                    <ul class="list-unstyled">
                        <li><a href="profile.php" class="text-white">My Account</a></li>
                        <li><a href="orders.php" class="text-white">Order History</a></li>
                        <li><a href="#" class="text-white">FAQs</a></li>
                        <li><a href="#" class="text-white">Shipping Policy</a></li>
                    </ul>
                </div>
                <div class="col-lg-3 mb-4">
                    <h5>Contact Info</h5>
                    <ul class="list-unstyled">
                        <li><i class="fas fa-map-marker-alt me-2"></i> Smart Base, Box 564, Kwale, Kenya</li>
                        <li><i class="fas fa-phone me-2"></i> +254 715 475601</li>
                        <li><i class="fas fa-envelope me-2"></i> smartboss@gmail.com</li>
                    </ul>
                </div>
            </div>
            <hr class="bg-light">
            <div class="row">
                <div class="col-md-6 text-center text-md-start">
                    <p class="mb-0">&copy; 2023 Smart Company. All rights reserved.</p>
                </div>
                <div class="col-md-6 text-center text-md-right">
                    <p class="mb-0">Designed by <a href="#" class="text-primary">Wizkiller</a></p>
                </div>
            </div>
        </div>
    </footer>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        function logout() {
            fetch('logout.php', {
                method: 'POST'
            }).then(() => {
                window.location.reload();
            });
        }

        // Handle reorder items from session
        <?php if (isset($_SESSION['reorder_items'])): ?>
            const reorderItems = <?= json_encode($_SESSION['reorder_items']) ?>;
            let cart = JSON.parse(localStorage.getItem('cart')) || [];
            
            reorderItems.forEach(item => {
                const existingItem = cart.find(cartItem => cartItem.id === item.product_id);
                if (existingItem) {
                    existingItem.quantity += item.quantity;
                } else {
                    cart.push({
                        id: item.product_id,
                        product_id: item.product_id,
                        name: item.name,
                        price: item.price,
                        quantity: item.quantity
                    });
                }
            });
            
            localStorage.setItem('cart', JSON.stringify(cart));
            alert('Items have been added to your cart! You can review them on the homepage.');
            <?php unset($_SESSION['reorder_items']); ?>
        <?php endif; ?>

        // Auto-refresh tracking information every 30 seconds
        setInterval(function() {
            if (window.location.hash === '#tracking') {
                location.reload();
            }
        }, 30000);

        // Update navbar position on scroll
        window.addEventListener('scroll', function() {
            const navbar = document.querySelector('.navbar');
            
            if (window.scrollY > 50) {
                navbar.style.top = '0';
            } else {
                navbar.style.top = '40px';
            }
        });
    </script>
</body>
</html>