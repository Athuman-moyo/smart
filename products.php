<?php
require_once 'config.php';

// Function to get all products
function getAllProducts($category = null) {
    global $pdo;
    
    try {
        $sql = "SELECT * FROM products WHERE 1=1";
        $params = [];
        
        if ($category) {
            $sql .= " AND category = ?";
            $params[] = $category;
        }
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error getting products: " . $e->getMessage());
        return [];
    }
}

// Function to get product by ID with proper error handling
function getProductById($id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$product) {
            error_log("Product not found with ID: " . $id);
            return null;
        }
        
        return $product;
    } catch (PDOException $e) {
        error_log("Error getting product by ID: " . $e->getMessage());
        return null;
    }
}

// Function to create an order with improved error handling
function createOrder($userId, $items, $deliveryAddress, $paymentMethod) {
    global $pdo;
    
    try {
        $pdo->beginTransaction();
        
        // Validate and calculate total amount
        $total = 0;
        $validItems = [];
        
        foreach ($items as $item) {
            // Check if product_id exists and is valid
            if (!isset($item['product_id']) || empty($item['product_id'])) {
                throw new Exception("Invalid product ID in cart item");
            }
            
            $product = getProductById($item['product_id']);
            if (!$product) {
                throw new Exception("Product not found with ID: " . $item['product_id']);
            }
            
            // Check if quantity is valid
            if (!isset($item['quantity']) || $item['quantity'] <= 0) {
                throw new Exception("Invalid quantity for product: " . $product['name']);
            }
            
            $total += $product['price'] * $item['quantity'];
            $validItems[] = [
                'product_id' => $item['product_id'],
                'product' => $product,
                'quantity' => $item['quantity']
            ];
        }
        
        if ($total <= 0) {
            throw new Exception("Order total must be greater than 0");
        }
        
        // Create order
        $stmt = $pdo->prepare("INSERT INTO orders (user_id, total_amount, delivery_address, payment_method, status) VALUES (?, ?, ?, ?, 'pending')");
        $stmt->execute([$userId, $total, $deliveryAddress, $paymentMethod]);
        $orderId = $pdo->lastInsertId();
        
        // Add order items
        foreach ($validItems as $item) {
            $stmt = $pdo->prepare("INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)");
            $stmt->execute([
                $orderId, 
                $item['product_id'], 
                $item['quantity'], 
                $item['product']['price']
            ]);
            
            // Optional: Update stock if needed
            // $stmt = $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");
            // $stmt->execute([$item['quantity'], $item['product_id']]);
        }
        
        $pdo->commit();
        return $orderId;
        
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Order creation failed: " . $e->getMessage());
        throw new Exception("Failed to create order: " . $e->getMessage());
    }
}

// Function to get user orders
function getUserOrders($userId) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT o.*, 
                   (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) AS item_count
            FROM orders o
            WHERE user_id = ?
            ORDER BY created_at DESC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error getting user orders: " . $e->getMessage());
        return [];
    }
}

// Function to get order details
function getOrderDetails($orderId) {
    global $pdo;
    
    try {
        // Get order info
        $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$order) {
            return null;
        }
        
        // Get order items
        $stmt = $pdo->prepare("
            SELECT oi.*, p.name, p.image 
            FROM order_items oi
            LEFT JOIN products p ON oi.product_id = p.id
            WHERE oi.order_id = ?
        ");
        $stmt->execute([$orderId]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return [
            'order' => $order,
            'items' => $items
        ];
    } catch (PDOException $e) {
        error_log("Error getting order details: " . $e->getMessage());
        return null;
    }
}

// NEW FUNCTIONS ADDED FOR ORDER MANAGEMENT

/**
 * Generate invoice PDF for an order
 */
function generateInvoicePDF($order_id, $user_id) {
    global $pdo;
    
    // Verify order belongs to user
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ?");
    $stmt->execute([$order_id, $user_id]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$order) {
        return false;
    }
    
    // Get user information
    $user_stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $user_stmt->execute([$user_id]);
    $user = $user_stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get order items
    $orderDetails = getOrderDetails($order_id);
    
    // Create simple HTML invoice (in real implementation, use a PDF library like TCPDF or Dompdf)
    $invoice_html = "
        <html>
        <head>
            <style>
                body { font-family: Arial, sans-serif; margin: 20px; }
                .header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #333; padding-bottom: 20px; }
                .section { margin-bottom: 20px; }
                table { width: 100%; border-collapse: collapse; margin: 20px 0; }
                th, td { border: 1px solid #ddd; padding: 12px; text-align: left; }
                th { background-color: #f2f2f2; font-weight: bold; }
                .total { font-weight: bold; background-color: #f9f9f9; }
                .company-info { background: #f5f5f5; padding: 15px; border-radius: 5px; }
                .customer-info { background: #f0f8ff; padding: 15px; border-radius: 5px; }
                .footer { margin-top: 50px; text-align: center; color: #666; font-size: 0.9em; }
            </style>
        </head>
        <body>
            <div class='header'>
                <h1>INVOICE</h1>
                <h3>Smart Company</h3>
                <p>Smart Base, Box 564, Kwale, Kenya</p>
                <p>Phone: +254 715 475601 | Email: smartboss@gmail.com</p>
            </div>
            
            <div class='section'>
                <div class='row' style='display: flex; justify-content: space-between;'>
                    <div class='company-info' style='flex: 1; margin-right: 20px;'>
                        <h3>From:</h3>
                        <p><strong>Smart Company</strong><br>
                        Smart Base, Box 564<br>
                        Kwale, Kenya<br>
                        Phone: +254 715 475601<br>
                        Email: smartboss@gmail.com</p>
                    </div>
                    <div class='customer-info' style='flex: 1;'>
                        <h3>Bill To:</h3>
                        <p><strong>" . htmlspecialchars($user['name']) . "</strong><br>
                        " . htmlspecialchars($user['email']) . "<br>
                        " . (!empty($user['phone']) ? htmlspecialchars($user['phone']) : 'N/A') . "<br>
                        Delivery Address:<br>
                        " . nl2br(htmlspecialchars($order['delivery_address'])) . "</p>
                    </div>
                </div>
            </div>
            
            <div class='section'>
                <h3>Order Information</h3>
                <p><strong>Invoice #:</strong> INV-" . str_pad($order_id, 6, '0', STR_PAD_LEFT) . "</p>
                <p><strong>Order Date:</strong> " . date('F j, Y', strtotime($order['created_at'])) . "</p>
                <p><strong>Order ID:</strong> #{$order_id}</p>
                <p><strong>Status:</strong> " . ucfirst($order['status']) . "</p>
                <p><strong>Payment Method:</strong> " . ucfirst($order['payment_method']) . "</p>
            </div>
            
            <div class='section'>
                <h3>Order Items</h3>
                <table>
                    <thead>
                        <tr>
                            <th>Product Name</th>
                            <th>Quantity</th>
                            <th>Unit Price (Ksh)</th>
                            <th>Total (Ksh)</th>
                        </tr>
                    </thead>
                    <tbody>";
    
    foreach ($orderDetails['items'] as $item) {
        $invoice_html .= "
                        <tr>
                            <td>" . htmlspecialchars($item['name']) . "</td>
                            <td>{$item['quantity']}</td>
                            <td>" . number_format($item['price'], 2) . "</td>
                            <td>" . number_format($item['price'] * $item['quantity'], 2) . "</td>
                        </tr>";
    }
    
    $invoice_html .= "
                        <tr class='total'>
                            <td colspan='3' style='text-align: right;'><strong>Total Amount:</strong></td>
                            <td><strong>Ksh " . number_format($order['total_amount'], 2) . "</strong></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            
            <div class='section'>
                <div class='terms'>
                    <h3>Terms & Conditions</h3>
                    <p>1. Goods sold are not returnable unless defective.</p>
                    <p>2. Payment due upon receipt of invoice.</p>
                    <p>3. Late payments may incur additional charges.</p>
                </div>
            </div>
            
            <div class='footer'>
                <p><strong>Thank you for your business!</strong></p>
                <p>Smart Company - Your trusted provider of quality beverages and car care products</p>
                <p>Generated on: " . date('F j, Y \a\t g:i a') . "</p>
            </div>
        </body>
        </html>
    ";
    
    // For now, we'll save as HTML file. In production, use a PDF library like TCPDF or Dompdf
    $filename = "invoice_order_{$order_id}_" . date('Y-m-d') . ".html";
    file_put_contents($filename, $invoice_html);
    
    // Set headers for download
    header('Content-Type: text/html');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($filename));
    readfile($filename);
    
    // Clean up
    unlink($filename);
    exit;
}

/**
 * Update order status
 */
function updateOrderStatus($order_id, $status) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("UPDATE orders SET status = ?, updated_at = NOW() WHERE id = ?");
        return $stmt->execute([$status, $order_id]);
    } catch (PDOException $e) {
        error_log("Error updating order status: " . $e->getMessage());
        return false;
    }
}

/**
 * Cancel order
 */
function cancelOrder($order_id, $user_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("UPDATE orders SET status = 'cancelled', cancelled_at = NOW() WHERE id = ? AND user_id = ?");
        return $stmt->execute([$order_id, $user_id]);
    } catch (PDOException $e) {
        error_log("Error cancelling order: " . $e->getMessage());
        return false;
    }
}

/**
 * Get return requests for a user
 */
function getUserReturnRequests($user_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT rr.*, p.name as product_name, o.id as order_id
            FROM return_requests rr 
            LEFT JOIN products p ON rr.product_id = p.id 
            LEFT JOIN orders o ON rr.order_id = o.id
            WHERE rr.user_id = ? 
            ORDER BY rr.created_at DESC
        ");
        $stmt->execute([$user_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error getting return requests: " . $e->getMessage());
        return [];
    }
}

/**
 * Create return request
 */
function createReturnRequest($order_id, $user_id, $product_id, $reason, $quantity, $notes = '') {
    global $pdo;
    
    try {
        // Check if return request already exists
        $check_stmt = $pdo->prepare("SELECT id FROM return_requests WHERE order_id = ? AND product_id = ? AND status != 'rejected'");
        $check_stmt->execute([$order_id, $product_id]);
        
        if ($check_stmt->rowCount() > 0) {
            throw new Exception("A return request for this product already exists.");
        }
        
        $stmt = $pdo->prepare("INSERT INTO return_requests (order_id, user_id, product_id, reason, quantity, notes, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 'pending', NOW())");
        return $stmt->execute([$order_id, $user_id, $product_id, $reason, $quantity, $notes]);
    } catch (PDOException $e) {
        error_log("Error creating return request: " . $e->getMessage());
        throw new Exception("Failed to create return request: " . $e->getMessage());
    }
}

/**
 * Create support ticket
 */
function createSupportTicket($user_id, $order_id, $subject, $message, $priority) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("INSERT INTO support_tickets (user_id, order_id, subject, message, priority, status, created_at) VALUES (?, ?, ?, ?, ?, 'open', NOW())");
        return $stmt->execute([$user_id, $order_id, $subject, $message, $priority]);
    } catch (PDOException $e) {
        error_log("Error creating support ticket: " . $e->getMessage());
        return false;
    }
}

/**
 * Get user support tickets
 */
function getUserSupportTickets($user_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT st.*, o.id as order_number
            FROM support_tickets st 
            LEFT JOIN orders o ON st.order_id = o.id
            WHERE st.user_id = ? 
            ORDER BY st.created_at DESC
        ");
        $stmt->execute([$user_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error getting support tickets: " . $e->getMessage());
        return [];
    }
}

// SERVICE FUNCTIONS

/**
 * Get all services
 */
function getAllServices() {
    global $pdo;
    
    try {
        $stmt = $pdo->query("SELECT * FROM services");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Database error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get service by ID
 */
function getServiceById($id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("SELECT * FROM services WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Database error: " . $e->getMessage());
        return false;
    }
}

// Add these functions to your products.php file

/**
 * Create a service booking with enhanced functionality
 */
function createServiceBooking($userId, $serviceId, $bookingDate, $vehicleType, $licensePlate, $additionalNotes = '') {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("INSERT INTO service_bookings (user_id, service_id, booking_date, vehicle_type, license_plate, additional_notes, status) 
                              VALUES (?, ?, ?, ?, ?, ?, 'pending')");
        $stmt->execute([$userId, $serviceId, $bookingDate, $vehicleType, $licensePlate, $additionalNotes]);
        return $pdo->lastInsertId();
    } catch (PDOException $e) {
        error_log("Database error: " . $e->getMessage());
        return false;
    }
}

/**
 * Get user's service bookings with service details
 */
function getUserServiceBookings($userId) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT sb.*, s.name as service_name, s.description as service_description, s.price as service_price,
                   s.duration as service_duration, s.category as service_category
            FROM service_bookings sb
            JOIN services s ON sb.service_id = s.id
            WHERE sb.user_id = ?
            ORDER BY sb.booking_date DESC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Database error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get service booking details
 */
function getServiceBookingDetails($bookingId, $userId = null) {
    global $pdo;
    
    try {
        $sql = "
            SELECT sb.*, s.name as service_name, s.description as service_description, s.price as service_price,
                   s.duration as service_duration, s.category as service_category,
                   u.name as user_name, u.email as user_email, u.phone as user_phone
            FROM service_bookings sb
            JOIN services s ON sb.service_id = s.id
            JOIN users u ON sb.user_id = u.id
            WHERE sb.id = ?
        ";
        
        $params = [$bookingId];
        
        if ($userId) {
            $sql .= " AND sb.user_id = ?";
            $params[] = $userId;
        }
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Database error: " . $e->getMessage());
        return false;
    }
}

/**
 * Cancel service booking
 */
function cancelServiceBooking($bookingId, $userId) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("UPDATE service_bookings SET status = 'cancelled', updated_at = NOW() WHERE id = ? AND user_id = ?");
        return $stmt->execute([$bookingId, $userId]);
    } catch (PDOException $e) {
        error_log("Database error: " . $e->getMessage());
        return false;
    }
}
// DATABASE INITIALIZATION FUNCTIONS

/**
 * Check if required database tables exist
 */
function checkDatabaseTables() {
    global $pdo;
    
    $requiredTables = ['users', 'products', 'orders', 'order_items', 'services', 'service_bookings', 'return_requests', 'support_tickets'];
    $missingTables = [];
    
    foreach ($requiredTables as $table) {
        try {
            $result = $pdo->query("SELECT 1 FROM $table LIMIT 1");
        } catch (PDOException $e) {
            $missingTables[] = $table;
        }
    }
    
    return $missingTables;
}

/**
 * Initialize database tables if they don't exist
 */
function initializeDatabase() {
    global $pdo;
    
    try {
        // Create products table if it doesn't exist
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS products (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                description TEXT,
                price DECIMAL(10,2) NOT NULL,
                image VARCHAR(500),
                stock INT DEFAULT 0,
                category VARCHAR(100),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            )
        ");
        
        // Create orders table if it doesn't exist
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS orders (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                total_amount DECIMAL(10,2) NOT NULL,
                delivery_address TEXT NOT NULL,
                payment_method VARCHAR(50) NOT NULL,
                status ENUM('pending', 'processing', 'shipped', 'completed', 'cancelled') DEFAULT 'pending',
                tracking_number VARCHAR(100),
                cancelled_at TIMESTAMP NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            )
        ");
        
        // Create order_items table if it doesn't exist
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS order_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                order_id INT NOT NULL,
                product_id INT NOT NULL,
                quantity INT NOT NULL,
                price DECIMAL(10,2) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
                FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
            )
        ");
        
        // Create services table if it doesn't exist
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS services (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                description TEXT,
                price DECIMAL(10,2) NOT NULL,
                duration INT DEFAULT 60,
                category VARCHAR(100),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");
        
        // Create service_bookings table if it doesn't exist
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS service_bookings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                service_id INT NOT NULL,
                booking_date DATETIME NOT NULL,
                vehicle_type VARCHAR(100),
                license_plate VARCHAR(50),
                additional_notes TEXT,
                status ENUM('pending', 'confirmed', 'in_progress', 'completed', 'cancelled') DEFAULT 'pending',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
            )
        ");
        
        // Create return_requests table if it doesn't exist
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS return_requests (
                id INT AUTO_INCREMENT PRIMARY KEY,
                order_id INT NOT NULL,
                user_id INT NOT NULL,
                product_id INT NOT NULL,
                reason VARCHAR(255) NOT NULL,
                quantity INT NOT NULL,
                notes TEXT,
                status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
                admin_notes TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
            )
        ");
        
        // Create support_tickets table if it doesn't exist
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS support_tickets (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                order_id INT,
                subject VARCHAR(255) NOT NULL,
                message TEXT NOT NULL,
                priority ENUM('low', 'medium', 'high', 'urgent') DEFAULT 'medium',
                status ENUM('open', 'in_progress', 'resolved', 'closed') DEFAULT 'open',
                admin_response TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL
            )
        ");
        
        
      
        
        return true;
    } catch (PDOException $e) {
        error_log("Database initialization failed: " . $e->getMessage());
        return false;
    }
}

// Initialize database on include
initializeDatabase();

// HELPER FUNCTIONS

/**
 * Get order statistics for a user
 */
function getUserOrderStatistics($user_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total_orders,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_orders,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_orders,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_orders,
                COALESCE(SUM(total_amount), 0) as total_spent
            FROM orders 
            WHERE user_id = ?
        ");
        $stmt->execute([$user_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error getting order statistics: " . $e->getMessage());
        return [
            'total_orders' => 0,
            'pending_orders' => 0,
            'completed_orders' => 0,
            'cancelled_orders' => 0,
            'total_spent' => 0
        ];
    }
}

/**
 * Format currency for display
 */
function formatCurrency($amount) {
    return 'Ksh ' . number_format($amount, 2);
}

/**
 * Get status badge class for orders
 */
function getOrderStatusBadgeClass($status) {
    $classes = [
        'pending' => 'badge-primary',
        'processing' => 'badge-warning',
        'shipped' => 'badge-info',
        'completed' => 'badge-success',
        'cancelled' => 'badge-danger'
    ];
    
    return $classes[$status] ?? 'badge-secondary';
}

/**
 * Get status badge class for return requests
 */
function getReturnStatusBadgeClass($status) {
    $classes = [
        'pending' => 'badge-warning',
        'approved' => 'badge-success',
        'rejected' => 'badge-danger'
    ];
    
    return $classes[$status] ?? 'badge-secondary';
}

/**
 * Validate and sanitize order data
 */
function validateOrderData($data) {
    $errors = [];
    
    if (empty($data['delivery_address'])) {
        $errors[] = "Delivery address is required";
    }
    
    if (empty($data['payment_method'])) {
        $errors[] = "Payment method is required";
    }
    
    if (empty($data['items']) || !is_array($data['items'])) {
        $errors[] = "Order items are required";
    }
    
    return $errors;
}
?>