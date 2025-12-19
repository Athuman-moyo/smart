<?php
require_once 'config.php';
require_once 'auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    
    // Basic validation
    if (empty($name) || empty($email) || empty($password)) {
        echo json_encode(['status' => 'error', 'message' => 'All fields are required']);
        exit;
    }
    
    // Check if name starts with a number
    if (preg_match('/^\d/', $name)) {
        echo json_encode(['status' => 'error', 'message' => 'Name cannot start with a number']);
        exit;
    }
    
    // Check if name contains emoji
    if (preg_match('/[\x{1F600}-\x{1F64F}\x{1F300}-\x{1F5FF}\x{1F680}-\x{1F6FF}\x{1F700}-\x{1F77F}\x{1F780}-\x{1F7FF}\x{1F800}-\x{1F8FF}\x{1F900}-\x{1F9FF}\x{1FA00}-\x{1FA6F}\x{1FA70}-\x{1FAFF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}\x{2B50}\x{1F004}\x{1F0CF}]/u', $name)) {
        echo json_encode(['status' => 'error', 'message' => 'Name cannot contain emojis']);
        exit;
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid email format']);
        exit;
    }
    
    // Validate Kenyan phone number
    if (!empty($phone)) {
        $phone = preg_replace('/\s+/', '', $phone); // Remove whitespace
        if (!preg_match('/^(\+254|254|0)?(7|1)\d{8}$/', $phone)) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid Kenyan phone number. Use format: 07XXXXXXXX or +2547XXXXXXXX']);
            exit;
        }
    }
    
    if (strlen($password) < 6) {
        echo json_encode(['status' => 'error', 'message' => 'Password must be at least 6 characters']);
        exit;
    }
    
    $result = registerUser($name, $email, $password, $phone);
    echo json_encode($result);
    exit;
}