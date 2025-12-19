<?php
require_once 'config.php';
require_once 'auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']);
    
    if (loginUser($email, $password)) {
        if ($remember) {
            // Set cookie to remember user (30 days)
            setcookie('remember_user', $_SESSION['user_id'], time() + (86400 * 30), "/");
        }
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Invalid email or password']);
    }
    exit;
}

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: profile.php');
    exit;
}