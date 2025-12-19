<?php
require_once 'config.php';

// User registration
function registerUser($name, $email, $password, $phone = null) {
    global $pdo;
    
    // Check if user exists
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->rowCount() > 0) {
        return ['status' => 'error', 'message' => 'Email already exists'];
    }
    
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("INSERT INTO users (name, email, password, phone) VALUES (?, ?, ?, ?)");
    
    return $stmt->execute([$name, $email, $hashedPassword, $phone]) 
        ? ['status' => 'success', 'user_id' => $pdo->lastInsertId()]
        : ['status' => 'error', 'message' => 'Registration failed'];
}

// User login
function loginUser($email, $password) {
    global $pdo;
    
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user'] = $user;
        return true;
    }
    return false;
}

// Check if logged in
function isLoggedIn() {
    return isset($_SESSION['user']);
}

// Get current user
function getCurrentUser() {
    return isLoggedIn() ? $_SESSION['user'] : null;
}

// Logout
function logout() {
    unset($_SESSION['user']);
    session_destroy();
}

// Update user profile
function updateProfile($userId, $name, $phone) {
    global $pdo;
    $stmt = $pdo->prepare("UPDATE users SET name = ?, phone = ? WHERE id = ?");
    return $stmt->execute([$name, $phone, $userId]);
}

// Change password
function changePassword($userId, $currentPassword, $newPassword) {
    global $pdo;
    
    $user = getCurrentUser();
    if (!password_verify($currentPassword, $user['password'])) {
        return false;
    }
    
    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
    return $stmt->execute([$hashedPassword, $userId]);
}