<?php
// auth.php - Giriş/Kayıt işlemleri
require_once 'config.php';

if ($_POST['action'] == 'register') {
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $password_confirm = $_POST['password_confirm'];
    $city = $_POST['city'];
    $city_population = (int)$_POST['city_population'];
    
    // Validasyon
    if (empty($username) || empty($email) || empty($password) || empty($password_confirm)) {
        echo json_encode(['success' => false, 'message' => 'Lütfen tüm alanları doldurun!']);
        exit;
    }
    
    if ($password !== $password_confirm) {
        echo json_encode(['success' => false, 'message' => 'Şifreler eşleşmiyor!']);
        exit;
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Lütfen geçerli bir e-posta adresi girin!']);
        exit;
    }
    
    // Kullanıcı adı ve email kontrolü
    $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
    $stmt->execute([$username, $email]);
    if ($stmt->rowCount() > 0) {
        echo json_encode(['success' => false, 'message' => 'Bu kullanıcı adı veya e-posta zaten kullanılıyor!']);
        exit;
    }
    
    // IP adresi al
    $ip_address = $_SERVER['HTTP_CLIENT_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'];
    
    // Şifreyi hashle
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    
    // Kullanıcıyı kaydet
    $stmt = $pdo->prepare("INSERT INTO users (username, email, password, city, city_population, ip_address, settings) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $settings = json_encode(['sound' => true, 'notifications' => true]);
    
    if ($stmt->execute([$username, $email, $hashed_password, $city, $city_population, $ip_address, $settings])) {
        $user_id = $pdo->lastInsertId();
        $_SESSION['user_id'] = $user_id;
        $_SESSION['username'] = $username;
        echo json_encode(['success' => true, 'message' => 'Kayıt başarılı!']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Kayıt sırasında hata oluştu!']);
    }
}

if ($_POST['action'] == 'login') {
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    
    if (empty($email) || empty($password)) {
        echo json_encode(['success' => false, 'message' => 'Lütfen e-posta ve şifre girin!']);
        exit;
    }
    
    $stmt = $pdo->prepare("SELECT id, username, password FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        echo json_encode(['success' => true, 'message' => 'Giriş başarılı!']);
    } else {
        echo json_encode(['success' => false, 'message' => 'E-posta veya şifre hatalı!']);
    }
}

if ($_POST['action'] == 'logout') {
    session_destroy();
    echo json_encode(['success' => true, 'message' => 'Çıkış yapıldı!']);
}
?>