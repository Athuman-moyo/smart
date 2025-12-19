<?php
// Temporary debug - remove in production
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'config.php';
require_once 'auth.php';
require_once 'products.php';

// Initialize error messages
$login_error = '';
$register_error = '';
$register_success = '';
$checkout_error = '';
$checkout_success = '';

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);
    
    if (empty($email) || empty($password)) {
        $login_error = 'Please fill in all fields';
    } else {
        $user = loginUser($email, $password);
        if ($user) {
            // Login successful, redirect or refresh
            header('Location: index.php');
            exit();
        } else {
            $login_error = 'Invalid email or password';
        }
    }
}

// Handle registration form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $password = trim($_POST['password']);
    $confirm_password = trim($_POST['confirm_password']);
    
    // Validate inputs
    if (empty($name) || empty($email) || empty($phone) || empty($password) || empty($confirm_password)) {
        $register_error = 'Please fill in all fields';
    } elseif ($password !== $confirm_password) {
        $register_error = 'Passwords do not match';
    } elseif (strlen($password) < 6) {
        $register_error = 'Password must be at least 6 characters';
    } else {
        // Check if email already exists
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        
        if ($stmt->rowCount() > 0) {
            $register_error = 'Email already registered';
        } else {
            // Hash password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            // Insert new user
            $stmt = $pdo->prepare("INSERT INTO users (name, email, phone, password) VALUES (?, ?, ?, ?)");
            if ($stmt->execute([$name, $email, $phone, $hashed_password])) {
                $register_success = 'Registration successful! You can now login.';
                // Clear form
                $_POST = array();
            } else {
                $register_error = 'Registration failed. Please try again.';
            }
        }
    }
}

// Handle checkout form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['checkout'])) {
    if (!isLoggedIn()) {
        $checkout_error = 'Please login to complete your order';
    } else {
        $user = getCurrentUser();
        $delivery_address = trim($_POST['delivery_address']);
        $payment_method = $_POST['payment_method'];
        $cart_items = json_decode($_POST['cart_items'], true);
        
        if (empty($delivery_address)) {
            $checkout_error = 'Please provide a delivery address';
        } elseif (empty($cart_items)) {
            $checkout_error = 'Your cart is empty';
        } else {
            try {
                // Create order
                $order_id = createOrder($user['id'], $cart_items, $delivery_address, $payment_method);
                
                if ($order_id) {
                    $checkout_success = "Order placed successfully! Your order ID is #{$order_id}";
                    // Clear cart
                    echo '<script>localStorage.removeItem("cart");</script>';
                } else {
                    $checkout_error = 'Failed to create order. Please try again.';
                }
            } catch (Exception $e) {
                $checkout_error = 'Order failed: ' . $e->getMessage();
            }
        }
    }
}

// Get services data
$services = getAllServices();

// Handle service booking form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book_service'])) {
    if (!isLoggedIn()) {
        $booking_error = 'Please login to book a service';
    } else {
        $user = getCurrentUser();
        $service_id = $_POST['service_id'];
        $booking_date = $_POST['booking_date'];
        $booking_time = $_POST['booking_time'];
        $vehicle_type = $_POST['vehicle_type'];
        $license_plate = $_POST['license_plate'];
        $additional_notes = $_POST['additional_notes'] ?? '';
        
        // Combine date and time
        $booking_datetime = $booking_date . ' ' . $booking_time . ':00';
        
        // Validate inputs
        if (empty($service_id) || empty($booking_date) || empty($booking_time) || empty($vehicle_type) || empty($license_plate)) {
            $booking_error = 'Please fill in all required fields';
        } elseif (strtotime($booking_datetime) < time()) {
            $booking_error = 'Please select a future date and time';
        } else {
            try {
                // Debug logging
                error_log("Attempting to create booking for user: " . $user['id']);
                
                // Create booking
                $booking_id = createServiceBooking($user['id'], $service_id, $booking_datetime, $vehicle_type, $license_plate, $additional_notes);
                
                if ($booking_id) {
                    $booking_success = "Service booked successfully! Your booking ID is #{$booking_id}. We'll contact you to confirm.";
                    // You might want to redirect or clear the form here
                } else {
                    $booking_error = 'Failed to book service. Please try again. Check error logs for details.';
                    error_log("Booking creation returned false for user: " . $user['id']);
                }
            } catch (Exception $e) {
                $booking_error = 'Booking failed: ' . $e->getMessage();
                error_log("Booking exception: " . $e->getMessage());
            }
        }
    }
}
// Initialize products
$beverages = getAllProducts('beverages');
$snacks = getAllProducts('snacks');
$car_care = getAllProducts('car_care');

// Check if user is logged in
$user = isLoggedIn() ? getCurrentUser() : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Products & Services Company</title>
    <link rel="icon" type="image/x-icon" href="data:image/png;base64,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">

    <!-- Bootstrap CDN -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Custom CSS -->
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
        
        /* Header Styles */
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
        
        /* Error messages */
        .error-message {
            color: #dc3545;
            font-size: 0.875rem;
            margin-top: 0.25rem;
        }
        
        .success-message {
            color: #28a745;
            font-size: 0.875rem;
            margin-top: 0.25rem;
        }
        
        /* Hero Section */
        .hero-section {
            background: linear-gradient(rgba(0,0,0,0.6), rgba(0,0,0,0.6)), url('https://images.unsplash.com/photo-1556740738-b6a63e27c4df?ixlib=rb-1.2.1&auto=format&fit=crop&w=1350&q=80');
            background-size: cover;
            background-position: center;
            color: white;
            padding: 100px 0;
            margin-bottom: 50px;
        }
        
        /* Product Cards */
        .product-card {
            border: none;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            margin-bottom: 20px;
        }
        
        .product-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 15px 30px rgba(0,0,0,0.2);
        }
        
        .product-img {
            height: 200px;
            object-fit: cover;
            transition: transform 0.5s ease;
        }
        
        .product-card:hover .product-img {
            transform: scale(1.05);
        }
        
        /* Cart Icon */
        .cart-icon {
            position: fixed;
            bottom: 30px;
            right: 30px;
            background-color: var(--primary-color);
            color: white;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
            z-index: 1000;
            cursor: pointer;
        }
        
        .cart-count {
            position: absolute;
            top: -5px;
            right: -5px;
            background-color: var(--secondary-color);
            color: white;
            width: 25px;
            height: 25px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
        }
        
        /* Toast Notification */
        .toast-notification {
            position: fixed;
            bottom: 20px;
            right: 20px;
            background-color: #333;
            color: white;
            padding: 12px 24px;
            border-radius: 4px;
            z-index: 1000;
            animation: fadeIn 0.3s, fadeOut 0.3s 2.7s;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        @keyframes fadeOut {
            from { opacity: 1; transform: translateY(0); }
            to { opacity: 0; transform: translateY(20px); }
        }
        
        /* Responsive Adjustments */
        @media (max-width: 768px) {
            body {
                padding-top: 100px;
            }
            
            .navbar {
                top: 30px;
            }
        }
    </style>
</head>
<body>
    <!-- Top Strip -->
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
    
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container">
            <a class="navbar-brand fw-bold" href="#">
                <i class="fas fa-star me-2"></i>SMART COMPANY
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link active" href="#home">Home</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#products">Products</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#services">Services</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#about">About</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#contact">Contact</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section id="home" class="hero-section">
        <div class="container text-center">
            <h1 class="display-4 fw-bold mb-4">Smart Products & Services</h1>
            <p class="lead mb-5">Your one-stop shop for quality beverages, car care, and more!</p>
            <a href="#products" class="btn btn-primary btn-lg px-4">Explore Products</a>
        </div>
    </section>

    <!-- Features Section -->
    <section class="py-5">
        <div class="container">
            <div class="row g-4">
                <div class="col-md-4">
                    <div class="card h-100 border-0 shadow-sm">
                        <div class="card-body text-center p-4">
                            <div class="text-primary mb-3">
                                <i class="fas fa-truck fa-3x"></i>
                            </div>
                            <h4 class="card-title">Fast Delivery</h4>
                            <p class="card-text">Get your orders delivered within 24 hours in Kwale County.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card h-100 border-0 shadow-sm">
                        <div class="card-body text-center p-4">
                            <div class="text-primary mb-3">
                                <i class="fas fa-percentage fa-3x"></i>
                            </div>
                            <h4 class="card-title">Great Discounts</h4>
                            <p class="card-text">Enjoy amazing discounts on bulk purchases.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card h-100 border-0 shadow-sm">
                        <div class="card-body text-center p-4">
                            <div class="text-primary mb-3">
                                <i class="fas fa-headset fa-3x"></i>
                            </div>
                            <h4 class="card-title">24/7 Support</h4>
                            <p class="card-text">Our customer care team is always ready to assist you.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Marquee -->
    <div class="bg-primary text-white py-2">
        <div class="container">
            <marquee>
                Special Offer: Get 10% off on all orders above Ksh 2000! | Free delivery for orders above Ksh 3000 within Kwale County
            </marquee>
        </div>
    </div>

    <!-- Products Section -->
    <section id="products" class="py-5">
        <div class="container">
            <h2 class="text-center mb-5 position-relative">Our Products</h2>
            
            <!-- Beverages -->
            <div class="mb-5">
                <h3 class="mb-4 position-relative pb-2">Beverages</h3>
                <div class="row g-4">
                    <?php foreach ($beverages as $product): ?>
                    <div class="col-lg-3 col-md-6">
                        <div class="product-card">
                            <?php if (isset($product['discount']) && $product['discount'] > 0): ?>
                            <span class="position-absolute top-0 end-0 bg-danger text-white p-2 m-2 rounded">-<?= $product['discount'] ?>%</span>
                            <?php endif; ?>
                            <img src="<?= isset($product['image']) ? $product['image'] : 'https://via.placeholder.com/300' ?>" class="product-img w-100" alt="<?= htmlspecialchars($product['name']) ?>">
                            <div class="card-body">
                                <h5 class="card-title"><?= htmlspecialchars($product['name']) ?></h5>
                                <p class="card-text"><?= htmlspecialchars($product['description'] ?? '') ?></p>
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <span class="fw-bold text-primary">Ksh <?= number_format($product['price'], 2) ?></span>
                                    <?php if (isset($product['old_price']) && $product['old_price'] > 0): ?>
                                    <span class="text-decoration-line-through text-muted">Ksh <?= number_format($product['old_price'], 2) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="quantity-control d-flex justify-content-center mb-3">
                                    <button class="btn btn-outline-secondary quantity-btn minus" data-id="<?= $product['id'] ?>">-</button>
                                    <input type="text" class="form-control text-center quantity-input mx-2" value="0" readonly data-id="<?= $product['id'] ?>">
                                    <button class="btn btn-outline-secondary quantity-btn plus" data-id="<?= $product['id'] ?>">+</button>
                                </div>
                                <button class="btn btn-primary w-100 add-to-cart" data-id="<?= $product['id'] ?>">Add to Cart</button>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <!-- Snacks -->
            <div class="mb-5">
                <h3 class="mb-4 position-relative pb-2">Snacks</h3>
                <div class="row g-4">
                    <?php foreach ($snacks as $product): ?>
                    <div class="col-lg-3 col-md-6">
                        <div class="product-card">
                            <?php if (isset($product['discount']) && $product['discount'] > 0): ?>
                            <span class="position-absolute top-0 end-0 bg-danger text-white p-2 m-2 rounded">-<?= $product['discount'] ?>%</span>
                            <?php endif; ?>
                            <img src="<?= isset($product['image']) ? $product['image'] : 'https://via.placeholder.com/300' ?>" class="product-img w-100" alt="<?= htmlspecialchars($product['name']) ?>">
                            <div class="card-body">
                                <h5 class="card-title"><?= htmlspecialchars($product['name']) ?></h5>
                                <p class="card-text"><?= htmlspecialchars($product['description'] ?? '') ?></p>
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <span class="fw-bold text-primary">Ksh <?= number_format($product['price'], 2) ?></span>
                                    <?php if (isset($product['old_price']) && $product['old_price'] > 0): ?>
                                    <span class="text-decoration-line-through text-muted">Ksh <?= number_format($product['old_price'], 2) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="quantity-control d-flex justify-content-center mb-3">
                                    <button class="btn btn-outline-secondary quantity-btn minus" data-id="<?= $product['id'] ?>">-</button>
                                    <input type="text" class="form-control text-center quantity-input mx-2" value="0" readonly data-id="<?= $product['id'] ?>">
                                    <button class="btn btn-outline-secondary quantity-btn plus" data-id="<?= $product['id'] ?>">+</button>
                                </div>
                                <button class="btn btn-primary w-100 add-to-cart" data-id="<?= $product['id'] ?>">Add to Cart</button>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <!-- Car Care -->
            <div class="mb-5">
                <h3 class="mb-4 position-relative pb-2">Car Care</h3>
                <div class="row g-4">
                    <?php foreach ($car_care as $product): ?>
                    <div class="col-lg-3 col-md-6">
                        <div class="product-card">
                            <?php if (isset($product['discount']) && $product['discount'] > 0): ?>
                            <span class="position-absolute top-0 end-0 bg-danger text-white p-2 m-2 rounded">-<?= $product['discount'] ?>%</span>
                            <?php endif; ?>
                            <img src="<?= isset($product['image']) ? $product['image'] : 'https://via.placeholder.com/300' ?>" class="product-img w-100" alt="<?= htmlspecialchars($product['name']) ?>">
                            <div class="card-body">
                                <h5 class="card-title"><?= htmlspecialchars($product['name']) ?></h5>
                                <p class="card-text"><?= htmlspecialchars($product['description'] ?? '') ?></p>
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <span class="fw-bold text-primary">Ksh <?= number_format($product['price'], 2) ?></span>
                                    <?php if (isset($product['old_price']) && $product['old_price'] > 0): ?>
                                    <span class="text-decoration-line-through text-muted">Ksh <?= number_format($product['old_price'], 2) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="quantity-control d-flex justify-content-center mb-3">
                                    <button class="btn btn-outline-secondary quantity-btn minus" data-id="<?= $product['id'] ?>">-</button>
                                    <input type="text" class="form-control text-center quantity-input mx-2" value="0" readonly data-id="<?= $product['id'] ?>">
                                    <button class="btn btn-outline-secondary quantity-btn plus" data-id="<?= $product['id'] ?>">+</button>
                                </div>
                                <button class="btn btn-primary w-100 add-to-cart" data-id="<?= $product['id'] ?>">Add to Cart</button>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </section>

        <!-- Services Section -->
    <section id="services" class="py-5 bg-light">
        <div class="container">
            <h2 class="text-center mb-5 position-relative">Our Services</h2>
            
            <?php if (isset($booking_success)): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?= $booking_success ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <?php if (isset($booking_error)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?= $booking_error ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <div class="row g-4">
                <?php if (empty($services)): ?>
                    <div class="col-12 text-center">
                        <p class="text-muted">No services available at the moment.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($services as $service): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="card h-100 border-0 shadow-sm">
                            <div class="card-body">
                                <h3 class="card-title"><?= htmlspecialchars($service['name']) ?></h3>
                                <p class="card-text"><?= htmlspecialchars($service['description']) ?></p>
                                <div class="service-details mb-3">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="fw-bold text-primary">Price:</span>
                                        <span class="fw-bold">Ksh <?= number_format($service['price'], 2) ?></span>
                                    </div>
                                    <?php if (isset($service['duration']) && $service['duration'] > 0): ?>
                                    <div class="d-flex justify-content-between align-items-center mt-2">
                                        <span class="fw-bold text-primary">Duration:</span>
                                        <span><?= $service['duration'] ?> minutes</span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (isset($service['category']) && !empty($service['category'])): ?>
                                    <div class="d-flex justify-content-between align-items-center mt-2">
                                        <span class="fw-bold text-primary">Category:</span>
                                        <span><?= htmlspecialchars($service['category']) ?></span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <button class="btn btn-primary w-100" data-bs-toggle="modal" data-bs-target="#bookingModal<?= $service['id'] ?>">
                                    Book Now
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Booking Modal for each service -->
                    <div class="modal fade" id="bookingModal<?= $service['id'] ?>" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Book <?= htmlspecialchars($service['name']) ?></h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <form method="POST">
                                    <div class="modal-body">
                                        <input type="hidden" name="service_id" value="<?= $service['id'] ?>">
                                        
                                        <div class="mb-3">
                                            <label class="form-label">Service</label>
                                            <input type="text" class="form-control" value="<?= htmlspecialchars($service['name']) ?> - Ksh <?= number_format($service['price'], 2) ?>" readonly>
                                        </div>
                                        
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label for="booking_date_<?= $service['id'] ?>" class="form-label">Booking Date *</label>
                                                    <input type="date" class="form-control" id="booking_date_<?= $service['id'] ?>" name="booking_date" min="<?= date('Y-m-d') ?>" required>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label for="booking_time_<?= $service['id'] ?>" class="form-label">Booking Time *</label>
                                                    <select class="form-select" id="booking_time_<?= $service['id'] ?>" name="booking_time" required>
                                                        <option value="">Select Time</option>
                                                        <option value="08:00">08:00 AM</option>
                                                        <option value="09:00">09:00 AM</option>
                                                        <option value="10:00">10:00 AM</option>
                                                        <option value="11:00">11:00 AM</option>
                                                        <option value="12:00">12:00 PM</option>
                                                        <option value="13:00">01:00 PM</option>
                                                        <option value="14:00">02:00 PM</option>
                                                        <option value="15:00">03:00 PM</option>
                                                        <option value="16:00">04:00 PM</option>
                                                        <option value="17:00">05:00 PM</option>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="vehicle_type_<?= $service['id'] ?>" class="form-label">Vehicle Type *</label>
                                            <select class="form-select" id="vehicle_type_<?= $service['id'] ?>" name="vehicle_type" required>
                                                <option value="">Select Vehicle Type</option>
                                                <option value="Saloon Car">Saloon Car</option>
                                                <option value="SUV">SUV</option>
                                                <option value="Pickup Truck">Pickup Truck</option>
                                                <option value="Motorcycle">Motorcycle</option>
                                                <option value="Van">Van</option>
                                                <option value="Bus">Bus</option>
                                                <option value="Other">Other</option>
                                            </select>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="license_plate_<?= $service['id'] ?>" class="form-label">License Plate *</label>
                                            <input type="text" class="form-control" id="license_plate_<?= $service['id'] ?>" name="license_plate" placeholder="e.g., KAA 123A" required>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="additional_notes_<?= $service['id'] ?>" class="form-label">Additional Notes</label>
                                            <textarea class="form-control" id="additional_notes_<?= $service['id'] ?>" name="additional_notes" rows="3" placeholder="Any special requirements or notes..."></textarea>
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                        <button type="submit" name="book_service" class="btn btn-primary">Confirm Booking</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- Testimonials -->
    <section class="py-5">
        <div class="container">
            <h2 class="text-center mb-5 position-relative">What Our Customers Say</h2>
            <div class="row g-4">
                <!-- Testimonial cards -->
            </div>
        </div>
    </section>

    <!-- About Section -->
    <section id="about" class="py-5 bg-light">
        <div class="container">
            <div class="row align-items-center g-4">
                <div class="col-lg-6">
                    <h2 class="mb-4 position-relative">About Smart Company</h2>
                    <p>Founded in 2015, Smart Company has grown from a small beverage distributor to a comprehensive provider of quality products and services in Kwale County and beyond.</p>
                    <p>Our mission is to provide our customers with high-quality products at affordable prices, coupled with exceptional service that exceeds expectations.</p>
                    <a href="#contact" class="btn btn-primary mt-3">Contact Us</a>
                </div>
                <div class="col-lg-6">
                    <img src="https://images.unsplash.com/photo-1556740738-b6a63e27c4df?ixlib=rb-1.2.1&auto=format&fit=crop&w=1350&q=80" class="img-fluid rounded" alt="Our Store">
                </div>
            </div>
        </div>
    </section>

    <!-- Contact Section -->
    <section id="contact" class="py-5">
        <div class="container">
            <h2 class="text-center mb-5 position-relative">Contact Us</h2>
            <div class="row g-4">
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <h3 class="card-title mb-4">Get in Touch</h3>
                            <p><i class="fas fa-map-marker-alt me-2"></i> Smart Base, Box 564, Kwale, Kenya</p>
                            <p><i class="fas fa-phone me-2"></i> +254 715 475601</p>
                            <p><i class="fas fa-envelope me-2"></i> smartboss@gmail.com</p>
                            <p><i class="fas fa-clock me-2"></i> Open Monday-Saturday: 8:00 AM - 8:00 PM</p>
                            
                            <div class="mt-4">
                                <a href="#" class="text-dark me-3"><i class="fab fa-facebook-f fa-lg"></i></a>
                                <a href="#" class="text-dark me-3"><i class="fab fa-twitter fa-lg"></i></a>
                                <a href="#" class="text-dark me-3"><i class="fab fa-instagram fa-lg"></i></a>
                                <a href="#" class="text-dark"><i class="fab fa-whatsapp fa-lg"></i></a>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <h3 class="card-title mb-4">Send Us a Message</h3>
                            <form>
                                <div class="mb-3">
                                    <input type="text" class="form-control" placeholder="Your Name" required>
                                </div>
                                <div class="mb-3">
                                    <input type="email" class="form-control" placeholder="Your Email" required>
                                </div>
                                <div class="mb-3">
                                    <input type="tel" class="form-control" placeholder="Your Phone">
                                </div>
                                <div class="mb-3">
                                    <select class="form-select">
                                        <option>Select Subject</option>
                                        <option>Product Inquiry</option>
                                        <option>Order Inquiry</option>
                                        <option>Service Booking</option>
                                        <option>Feedback</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <textarea class="form-control" rows="4" placeholder="Your Message" required></textarea>
                                </div>
                                <button type="submit" class="btn btn-primary w-100">Send Message</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Map -->
    <div class="container-fluid p-0">
        <iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d9301.659150974698!2d39.44699683236935!3d-4.175826571927537!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x18405d7ba2119e25%3A0x7da8a395ca46e563!2sSmart%20Soft%20Drinks%20Depot!5e0!3m2!1sen!2ske!4v1677509246979!5m2!1sen!2ske" width="100%" height="450" style="border:0;" allowfullscreen="" loading="lazy"></iframe>
    </div>

    <!-- Footer -->
    <footer class="bg-dark text-white py-5">
        <div class="container">
            <div class="row g-4">
                <div class="col-lg-4">
                    <h4>Smart Company</h4>
                    <p>Your trusted provider of quality beverages, car care products, and services in Kwale County.</p>
                    <div class="social-icons">
                        <a href="#" class="text-white me-3"><i class="fab fa-facebook-f"></i></a>
                        <a href="#" class="text-white me-3"><i class="fab fa-twitter"></i></a>
                        <a href="#" class="text-white me-3"><i class="fab fa-instagram"></i></a>
                        <a href="#" class="text-white"><i class="fab fa-whatsapp"></i></a>
                    </div>
                </div>
                <div class="col-lg-2 col-md-6">
                    <h5>Quick Links</h5>
                    <ul class="list-unstyled">
                        <li><a href="#home" class="text-white text-decoration-none">Home</a></li>
                        <li><a href="#products" class="text-white text-decoration-none">Products</a></li>
                        <li><a href="#services" class="text-white text-decoration-none">Services</a></li>
                        <li><a href="#about" class="text-white text-decoration-none">About</a></li>
                        <li><a href="#contact" class="text-white text-decoration-none">Contact</a></li>
                    </ul>
                </div>
                <div class="col-lg-3 col-md-6">
                    <h5>Products</h5>
                    <ul class="list-unstyled">
                        <li><a href="#" class="text-white text-decoration-none">Beverages</a></li>
                        <li><a href="#" class="text-white text-decoration-none">Snacks</a></li>
                        <li><a href="#" class="text-white text-decoration-none">Car Care</a></li>
                        <li><a href="#" class="text-white text-decoration-none">Special Offers</a></li>
                    </ul>
                </div>
                <div class="col-lg-3">
                    <h5>Newsletter</h5>
                    <p>Subscribe to our newsletter for the latest updates and offers.</p>
                    <form class="mt-3">
                        <div class="input-group mb-3">
                            <input type="email" class="form-control" placeholder="Your Email" required>
                            <button class="btn btn-primary" type="submit">Subscribe</button>
                        </div>
                    </form>
                </div>
            </div>
            <hr class="my-4">
            <div class="row">
                <div class="col-md-6 text-center text-md-start">
                    <p class="mb-0">&copy; 2023 Smart Company. All rights reserved.</p>
                </div>
                <div class="col-md-6 text-center text-md-end">
                    <p class="mb-0">Designed by <a href="#" class="text-white">Wizkiller</a></p>
                </div>
            </div>
        </div>
    </footer>

    <!-- Cart Icon -->
    <div class="cart-icon" id="cartIcon">
        <i class="fas fa-shopping-cart"></i>
        <span class="cart-count" id="cartCount">0</span>
    </div>

    <!-- Cart Modal -->
    <div class="modal fade" id="cartModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">Your Shopping Cart</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Price</th>
                                    <th>Quantity</th>
                                    <th>Total</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="cartItems">
                                <!-- Cart items will be populated here -->
                            </tbody>
                        </table>
                    </div>
                    <div class="text-end mt-3">
                        <h5>Subtotal: <span id="cartSubtotal">Ksh 0.00</span></h5>
                        <p class="small text-muted">Delivery charges calculated at checkout</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Continue Shopping</button>
                    <button type="button" class="btn btn-primary" id="checkoutBtn">Proceed to Checkout</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Checkout Modal -->
    <div class="modal fade" id="checkoutModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">Complete Your Order</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <?php if ($checkout_error): ?>
                        <div class="alert alert-danger"><?= $checkout_error ?></div>
                    <?php endif; ?>
                    <?php if ($checkout_success): ?>
                        <div class="alert alert-success"><?= $checkout_success ?></div>
                    <?php endif; ?>
                    
                    <div id="checkoutFormContainer">
                        <form id="checkoutForm" method="POST">
                            <input type="hidden" name="checkout" value="1">
                            <input type="hidden" name="cart_items" id="cartItemsInput">
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <h6>Order Summary</h6>
                                    <div id="checkoutItems" class="mb-3">
                                        <!-- Checkout items will be populated here -->
                                    </div>
                                    <div class="border-top pt-2">
                                        <div class="d-flex justify-content-between">
                                            <strong>Total:</strong>
                                            <strong id="checkoutTotal">Ksh 0.00</strong>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <h6>Delivery Information</h6>
                                    <div class="mb-3">
                                        <label for="delivery_address" class="form-label">Delivery Address *</label>
                                        <textarea class="form-control" id="delivery_address" name="delivery_address" rows="3" required placeholder="Enter your complete delivery address"></textarea>
                                    </div>
                                    <div class="mb-3">
                                        <label for="payment_method" class="form-label">Payment Method *</label>
                                        <select class="form-select" id="payment_method" name="payment_method" required>
                                            <option value="">Select Payment Method</option>
                                            <option value="cash">Cash on Delivery</option>
                                            <option value="mpesa">M-Pesa</option>
                                            <option value="card">Credit/Debit Card</option>
                                        </select>
                                    </div>
                                    <div class="form-check mb-3">
                                        <input class="form-check-input" type="checkbox" id="terms" required>
                                        <label class="form-check-label" for="terms">
                                            I agree to the <a href="#" class="text-decoration-none">terms and conditions</a>
                                        </label>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mt-4">
                                <button type="submit" class="btn btn-success w-100 btn-lg">
                                    <i class="fas fa-shopping-bag me-2"></i>Place Order
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Login Modal -->
    <div class="modal fade" id="loginModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Login</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="loginForm" method="POST">
                        <input type="hidden" name="login" value="1">
                        <?php if ($login_error): ?>
                            <div class="alert alert-danger"><?= $login_error ?></div>
                        <?php endif; ?>
                        <div class="mb-3">
                            <label for="loginEmail" class="form-label">Email address</label>
                            <input type="email" class="form-control" id="loginEmail" name="email" required>
                        </div>
                        <div class="mb-3">
                            <label for="loginPassword" class="form-label">Password</label>
                            <input type="password" class="form-control" id="loginPassword" name="password" required>
                        </div>
                        <div class="mb-3 form-check">
                            <input type="checkbox" class="form-check-input" id="rememberMe">
                            <label class="form-check-label" for="rememberMe">Remember me</label>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Login</button>
                    </form>
                    
                    <div class="text-center mt-3">
                        <a href="#" data-bs-toggle="modal" data-bs-target="#forgotPasswordModal" data-bs-dismiss="modal">Forgot password?</a>
                        <p class="mt-2">Don't have an account? <a href="#" onclick="switchToRegister()">Register here</a></p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Register Modal -->
    <div class="modal fade" id="registerModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Register</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="registerForm" method="POST">
                        <input type="hidden" name="register" value="1">
                        <?php if ($register_error): ?>
                            <div class="alert alert-danger"><?= $register_error ?></div>
                        <?php endif; ?>
                        <?php if ($register_success): ?>
                            <div class="alert alert-success"><?= $register_success ?></div>
                        <?php endif; ?>
                        <div class="mb-3">
                            <label for="registerName" class="form-label">Full Name</label>
                            <input type="text" class="form-control" id="registerName" name="name" value="<?= isset($_POST['name']) ? htmlspecialchars($_POST['name']) : '' ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="registerEmail" class="form-label">Email address</label>
                            <input type="email" class="form-control" id="registerEmail" name="email" value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="registerPhone" class="form-label">Phone Number</label>
                            <input type="tel" class="form-control" id="registerPhone" name="phone" value="<?= isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : '' ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="registerPassword" class="form-label">Password</label>
                            <input type="password" class="form-control" id="registerPassword" name="password" required>
                        </div>
                        <div class="mb-3">
                            <label for="registerConfirmPassword" class="form-label">Confirm Password</label>
                            <input type="password" class="form-control" id="registerConfirmPassword" name="confirm_password" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Register</button>
                    </form>
                    
                    <div class="text-center mt-3">
                        <p>Already have an account? <a href="#" onclick="switchToLogin()">Login here</a></p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Forgot Password Modal -->
    <div class="modal fade" id="forgotPasswordModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Forgot Password</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="forgotPasswordForm">
                        <div class="mb-3">
                            <label for="forgotEmail" class="form-label">Email address</label>
                            <input type="email" class="form-control" id="forgotEmail" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Reset Password</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Initialize cart from localStorage or empty array
        let cart = JSON.parse(localStorage.getItem('cart')) || [];
        
        // Update cart count display
        function updateCartCount() {
            const count = cart.reduce((total, item) => total + item.quantity, 0);
            document.getElementById('cartCount').textContent = count;
            localStorage.setItem('cart', JSON.stringify(cart));
        }
        
        // Show toast notification
        function showToast(message) {
            const toast = document.createElement('div');
            toast.className = 'toast-notification';
            toast.textContent = message;
            document.body.appendChild(toast);
            
            setTimeout(() => {
                toast.remove();
            }, 3000);
        }
        
        // Quantity button handlers
        document.querySelectorAll('.quantity-btn').forEach(button => {
            button.addEventListener('click', function() {
                const input = document.querySelector(`.quantity-input[data-id="${this.dataset.id}"]`);
                let value = parseInt(input.value);
                
                if (this.classList.contains('minus')) {
                    value = Math.max(0, value - 1);
                } else {
                    value++;
                }
                
                input.value = value;
            });
        });
        
        // Add to cart button handler
        document.querySelectorAll('.add-to-cart').forEach(button => {
    button.addEventListener('click', function() {
        const productId = this.dataset.id;
        const productCard = this.closest('.product-card');
        const productName = productCard.querySelector('.card-title').textContent;
        const productPrice = parseFloat(productCard.querySelector('.fw-bold').textContent.replace('Ksh ', ''));
        const quantity = parseInt(productCard.querySelector(`.quantity-input[data-id="${productId}"]`).value);
        
        if (quantity > 0) {
            const existingItem = cart.find(item => item.id === productId);
            
            if (existingItem) {
                existingItem.quantity += quantity;
            } else {
                cart.push({
                    id: productId,
                    product_id: productId, // Add both id and product_id for compatibility
                    name: productName,
                    price: productPrice,
                    quantity: quantity
                });
            }
            
            productCard.querySelector(`.quantity-input[data-id="${productId}"]`).value = 0;
            updateCartCount();
            showToast(`${quantity} ${productName}(s) added to cart!`);
        }
    });
});
        // Cart icon click handler
        document.getElementById('cartIcon').addEventListener('click', function() {
            const cartItems = document.getElementById('cartItems');
            cartItems.innerHTML = '';
            
            let subtotal = 0;
            
            cart.forEach((item, index) => {
                const total = item.price * item.quantity;
                subtotal += total;
                
                const row = document.createElement('tr');
                row.innerHTML = `
                    <td>${item.name}</td>
                    <td>Ksh ${item.price.toFixed(2)}</td>
                    <td>
                        <button class="btn btn-sm btn-outline-secondary minus-btn" data-index="${index}">-</button>
                        <span class="quantity-display">${item.quantity}</span>
                        <button class="btn btn-sm btn-outline-secondary plus-btn" data-index="${index}">+</button>
                    </td>
                    <td>Ksh ${total.toFixed(2)}</td>
                    <td><button class="btn btn-sm btn-outline-danger remove-btn" data-index="${index}"><i class="fas fa-trash"></i></button></td>
                `;
                
                cartItems.appendChild(row);
            });
            
            document.getElementById('cartSubtotal').textContent = `Ksh ${subtotal.toFixed(2)}`;
            
            const cartModal = new bootstrap.Modal(document.getElementById('cartModal'));
            cartModal.show();
        });
        
        // Cart item quantity controls
        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('minus-btn') || e.target.classList.contains('plus-btn')) {
                const index = e.target.dataset.index;
                
                if (e.target.classList.contains('minus-btn')) {
                    cart[index].quantity = Math.max(0, cart[index].quantity - 1);
                } else {
                    cart[index].quantity++;
                }
                
                if (cart[index].quantity === 0) {
                    cart.splice(index, 1);
                }
                
                updateCartCount();
                document.getElementById('cartIcon').click();
            }
            
            if (e.target.classList.contains('remove-btn')) {
                const index = e.target.dataset.index;
                cart.splice(index, 1);
                updateCartCount();
                document.getElementById('cartIcon').click();
            }
        });
        
        // Checkout button handler
        document.getElementById('checkoutBtn').addEventListener('click', function() {
            if (cart.length === 0) {
                showToast('Your cart is empty!');
                return;
            }
            
            <?php if ($user): ?>
                // Show checkout modal for logged in users
                const cartModal = bootstrap.Modal.getInstance(document.getElementById('cartModal'));
                cartModal.hide();
                
                // Populate checkout form
                populateCheckoutForm();
                
                const checkoutModal = new bootstrap.Modal(document.getElementById('checkoutModal'));
                checkoutModal.show();
            <?php else: ?>
                // Show login modal for guest users
                const cartModal = bootstrap.Modal.getInstance(document.getElementById('cartModal'));
                cartModal.hide();
                
                const loginModal = new bootstrap.Modal(document.getElementById('loginModal'));
                loginModal.show();
                
                showToast('Please login to proceed with checkout.');
            <?php endif; ?>
        });
        
        // Populate checkout form with cart items
       function populateCheckoutForm() {
    const checkoutItems = document.getElementById('checkoutItems');
    const cartItemsInput = document.getElementById('cartItemsInput');
    const checkoutTotal = document.getElementById('checkoutTotal');
    
    checkoutItems.innerHTML = '';
    let total = 0;
    
    // Create properly structured cart items for the server
    const serverCartItems = cart.map(item => ({
        product_id: item.id || item.product_id, // Use id as fallback for product_id
        quantity: item.quantity,
        price: item.price
    }));
    
    cart.forEach((item, index) => {
        const itemTotal = item.price * item.quantity;
        total += itemTotal;
        
        const itemElement = document.createElement('div');
        itemElement.className = 'd-flex justify-content-between align-items-center mb-2';
        itemElement.innerHTML = `
            <div>
                <span class="fw-bold">${item.name}</span>
                <small class="text-muted d-block">Ksh ${item.price.toFixed(2)} x ${item.quantity}</small>
            </div>
            <span class="fw-bold">Ksh ${itemTotal.toFixed(2)}</span>
        `;
        
        checkoutItems.appendChild(itemElement);
    });
    
    checkoutTotal.textContent = `Ksh ${total.toFixed(2)}`;
    cartItemsInput.value = JSON.stringify(serverCartItems);
}
        // Switch between login and register modals
        function switchToRegister() {
            const loginModal = bootstrap.Modal.getInstance(document.getElementById('loginModal'));
            loginModal.hide();
            
            const registerModal = new bootstrap.Modal(document.getElementById('registerModal'));
            registerModal.show();
        }
        
        function switchToLogin() {
            const registerModal = bootstrap.Modal.getInstance(document.getElementById('registerModal'));
            registerModal.hide();
            
            const loginModal = new bootstrap.Modal(document.getElementById('loginModal'));
            loginModal.show();
        }
        
        // Logout function
        function logout() {
            fetch('logout.php', {
                method: 'POST'
            }).then(() => {
                window.location.reload();
            });
        }
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            updateCartCount();
            
            // Show checkout success message if exists
            <?php if ($checkout_success): ?>
                const checkoutModal = new bootstrap.Modal(document.getElementById('checkoutModal'));
                checkoutModal.show();
            <?php endif; ?>
            
            // Show register modal if there was a registration attempt
            <?php if (isset($_POST['register'])): ?>
                const registerModal = new bootstrap.Modal(document.getElementById('registerModal'));
                registerModal.show();
            <?php endif; ?>
            
            // Show login modal if there was a login attempt
            <?php if (isset($_POST['login'])): ?>
                const loginModal = new bootstrap.Modal(document.getElementById('loginModal'));
                loginModal.show();
            <?php endif; ?>
            
            // Smooth scrolling for anchor links
            document.querySelectorAll('a[href^="#"]').forEach(anchor => {
                anchor.addEventListener('click', function(e) {
                    e.preventDefault();
                    
                    const targetId = this.getAttribute('href');
                    const targetElement = document.querySelector(targetId);
                    
                    if (targetElement) {
                        window.scrollTo({
                            top: targetElement.offsetTop - 100,
                            behavior: 'smooth'
                        });
                    }
                });
            });
            
            // Update navbar position on scroll
            window.addEventListener('scroll', function() {
                const navbar = document.querySelector('.navbar');
                
                if (window.scrollY > 50) {
                    navbar.style.top = '0';
                } else {
                    navbar.style.top = '40px';
                }
            });
        });
    </script>
</body>
</html>