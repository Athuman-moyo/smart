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

// Handle booking actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['cancel_booking'])) {
        $booking_id = $_POST['booking_id'];
        if (cancelServiceBooking($booking_id, $user['id'])) {
            $_SESSION['success_message'] = "Booking #{$booking_id} has been cancelled successfully.";
        } else {
            $_SESSION['error_message'] = "Failed to cancel booking. Please try again.";
        }
    }
    
    // Redirect to prevent form resubmission
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

// Get success/error messages from session
$success_message = $_SESSION['success_message'] ?? '';
$error_message = $_SESSION['error_message'] ?? '';
unset($_SESSION['success_message'], $_SESSION['error_message']);

// Get user's service bookings
$bookings = getUserServiceBookings($user['id']);

// Statistics
$total_bookings = count($bookings);
$pending_bookings = count(array_filter($bookings, function($booking) {
    return $booking['status'] === 'pending';
}));
$confirmed_bookings = count(array_filter($bookings, function($booking) {
    return $booking['status'] === 'confirmed';
}));
$completed_bookings = count(array_filter($bookings, function($booking) {
    return $booking['status'] === 'completed';
}));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Bookings - Smart Company</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
        
        .booking-stats {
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
        
        .booking-card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            transition: transform 0.3s ease;
        }
        
        .booking-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 15px rgba(0,0,0,0.2);
        }
        
        .booking-header {
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            color: white;
            padding: 15px 20px;
            border-radius: 10px 10px 0 0;
        }
        
        .booking-status-badge {
            font-size: 0.8rem;
            padding: 5px 10px;
            border-radius: 20px;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
            border: none;
        }
        
        .btn-primary:hover {
            background: linear-gradient(135deg, #e55a00, #e59400);
            transform: translateY(-2px);
        }
        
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
                            <li><a class="dropdown-item" href="bookings.php"><i class="fas fa-calendar-check me-2"></i> Bookings</a></li>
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
                    <li class="nav-item">
                        <a class="nav-link" href="orders.php">Orders</a>
                    </li>
                    <li class="nav-item active">
                        <a class="nav-link" href="bookings.php">Bookings</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container py-5">
        <!-- Booking Statistics -->
        <div class="booking-stats">
            <div class="row text-center">
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="stat-number"><?= $total_bookings ?></div>
                        <div class="stat-label">Total Bookings</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="stat-number"><?= $pending_bookings ?></div>
                        <div class="stat-label">Pending</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="stat-number"><?= $confirmed_bookings ?></div>
                        <div class="stat-label">Confirmed</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stat-card">
                        <div class="stat-number"><?= $completed_bookings ?></div>
                        <div class="stat-label">Completed</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions bg-light rounded p-4 mb-4">
            <div class="row">
                <div class="col-md-4">
                    <a href="index.php#services" class="btn btn-primary btn-block">
                        <i class="fas fa-plus me-2"></i>Book New Service
                    </a>
                </div>
                <div class="col-md-4">
                    <a href="index.php#products" class="btn btn-success btn-block">
                        <i class="fas fa-shopping-cart me-2"></i>Continue Shopping
                    </a>
                </div>
                <div class="col-md-4">
                    <a href="profile.php" class="btn btn-info btn-block">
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

        <!-- Bookings List -->
        <?php if (empty($bookings)): ?>
            <div class="alert alert-info text-center">
                <h4>No bookings found</h4>
                <p>You haven't booked any services yet.</p>
                <a href="index.php#services" class="btn btn-primary">Book a Service</a>
            </div>
        <?php else: ?>
            <div class="bookings-list">
                <?php foreach ($bookings as $booking): ?>
                    <div class="card booking-card">
                        <div class="booking-header">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h5 class="mb-1">Booking #<?= $booking['id'] ?></h5>
                                    <small class="d-block">Booked on <?= date('F j, Y \a\t g:i a', strtotime($booking['created_at'])) ?></small>
                                </div>
                                <div class="text-right">
                                    <div class="booking-status-badge badge bg-<?= 
                                        $booking['status'] === 'completed' ? 'success' : 
                                        ($booking['status'] === 'confirmed' ? 'info' : 
                                        ($booking['status'] === 'cancelled' ? 'danger' : 'warning')) 
                                    ?>">
                                        <?= ucfirst($booking['status']) ?>
                                    </div>
                                    <div class="text-white mt-1">Ksh <?= number_format($booking['service_price'], 2) ?></div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card-body">
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <h6>Service Details</h6>
                                    <p class="mb-1"><strong>Service:</strong> <?= htmlspecialchars($booking['service_name']) ?></p>
                                    <p class="mb-1"><strong>Category:</strong> <?= htmlspecialchars($booking['service_category']) ?></p>
                                    <p class="mb-1"><strong>Duration:</strong> <?= $booking['service_duration'] ?> minutes</p>
                                </div>
                                <div class="col-md-6">
                                    <h6>Booking Information</h6>
                                    <p class="mb-1"><strong>Scheduled:</strong> <?= date('F j, Y \a\t g:i a', strtotime($booking['booking_date'])) ?></p>
                                    <p class="mb-1"><strong>Vehicle:</strong> <?= htmlspecialchars($booking['vehicle_type']) ?></p>
                                    <p class="mb-1"><strong>License Plate:</strong> <?= htmlspecialchars($booking['license_plate']) ?></p>
                                </div>
                            </div>

                            <?php if (!empty($booking['additional_notes'])): ?>
                                <div class="mb-3">
                                    <h6>Additional Notes</h6>
                                    <p class="mb-0"><?= htmlspecialchars($booking['additional_notes']) ?></p>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($booking['admin_notes'])): ?>
                                <div class="mb-3">
                                    <h6>Admin Notes</h6>
                                    <p class="mb-0 text-info"><?= htmlspecialchars($booking['admin_notes']) ?></p>
                                </div>
                            <?php endif; ?>

                            <!-- Booking Actions -->
                            <div class="booking-actions d-flex gap-2 flex-wrap">
                                <?php if ($booking['status'] === 'pending' || $booking['status'] === 'confirmed'): ?>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="booking_id" value="<?= $booking['id'] ?>">
                                        <button type="submit" name="cancel_booking" class="btn btn-danger btn-sm" 
                                                onclick="return confirm('Are you sure you want to cancel this booking?')">
                                            <i class="fas fa-times me-1"></i> Cancel Booking
                                        </button>
                                    </form>
                                <?php endif; ?>
                                
                                <?php if ($booking['status'] === 'completed'): ?>
                                    <button class="btn btn-success btn-sm" disabled>
                                        <i class="fas fa-check me-1"></i> Completed
                                    </button>
                                <?php endif; ?>
                                
                                <?php if ($booking['status'] === 'cancelled'): ?>
                                    <button class="btn btn-secondary btn-sm" disabled>
                                        <i class="fas fa-ban me-1"></i> Cancelled
                                    </button>
                                <?php endif; ?>
                                
                                <button class="btn btn-info btn-sm" data-bs-toggle="collapse" data-bs-target="#bookingDetails<?= $booking['id'] ?>">
                                    <i class="fas fa-info-circle me-1"></i> View Details
                                </button>
                            </div>

                            <!-- Booking Details Collapse -->
                            <div class="collapse mt-3" id="bookingDetails<?= $booking['id'] ?>">
                                <div class="card card-body">
                                    <h6>Full Booking Details</h6>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <p><strong>Service Description:</strong><br><?= htmlspecialchars($booking['service_description']) ?></p>
                                            <p><strong>Price:</strong> Ksh <?= number_format($booking['service_price'], 2) ?></p>
                                        </div>
                                        <div class="col-md-6">
                                            <p><strong>Contact Info:</strong><br>
                                                <?= htmlspecialchars($user['name']) ?><br>
                                                <?= htmlspecialchars($user['email']) ?><br>
                                                <?= htmlspecialchars($user['phone']) ?>
                                            </p>
                                        </div>
                                    </div>
                                    <div class="mt-2">
                                        <small class="text-muted">Last updated: <?= date('F j, Y \a\t g:i a', strtotime($booking['updated_at'])) ?></small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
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
                        <li><a href="bookings.php" class="text-white">My Bookings</a></li>
                        <li><a href="#" class="text-white">FAQs</a></li>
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

        // Update navbar position on scroll
        window.addEventListener('scroll', function() {
            const navbar = document.querySelector('.navbar');
            
            if (window.scrollY > 50) {
                navbar.style.top = '0';
            } else {
                navbar.style.top = '40px';
            }
        });

        // Set minimum date to today for booking forms
        document.addEventListener('DOMContentLoaded', function() {
            const today = new Date().toISOString().split('T')[0];
            document.querySelectorAll('input[type="date"]').forEach(input => {
                input.min = today;
            });
        });
    </script>
</body>
</html>