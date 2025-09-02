<?php
// game_api.php - Oyun API işlemleri
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Oturum geçersiz!']);
    exit;
}

$user_id = $_SESSION['user_id'];

switch ($_POST['action']) {
    case 'get_game_data':
        // Kullanıcı verilerini al
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Mağazaları al
        $stmt = $pdo->prepare("SELECT * FROM stores WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $stores = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Yatırımları al
        $stmt = $pdo->prepare("SELECT * FROM investments WHERE user_id = ? AND status = 'active'");
        $stmt->execute([$user_id]);
        $investments = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Kredileri al
        $stmt = $pdo->prepare("SELECT * FROM loans WHERE user_id = ? AND status = 'active'");
        $stmt->execute([$user_id]);
        $loans = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true,
            'user' => $user,
            'stores' => $stores,
            'investments' => $investments,
            'loans' => $loans
        ]);
        break;
        
    case 'buy_store':
        $store_type = $_POST['store_type'];
        
        // Mağaza maliyetlerini kontrol et
        $store_costs = [
            'market' => 50000,
            'giyim' => 150000,
            'elektronik' => 500000,
            'restoran' => 300000,
            'otomobil' => 2000000
        ];
        
        if (!isset($store_costs[$store_type])) {
            echo json_encode(['success' => false, 'message' => 'Geçersiz mağaza türü!']);
            exit;
        }
        
        $cost = $store_costs[$store_type];
        
        // Kullanıcının parasını kontrol et
        $stmt = $pdo->prepare("SELECT money FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user_money = $stmt->fetchColumn();
        
        if ($user_money < $cost) {
            echo json_encode(['success' => false, 'message' => 'Yeterli paranız yok!']);
            exit;
        }
        
        // Para düş ve mağaza ekle
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("UPDATE users SET money = money - ?, company_value = company_value + ? WHERE id = ?");
            $stmt->execute([$cost, $cost * 0.8, $user_id]);
            
            $stmt = $pdo->prepare("INSERT INTO stores (user_id, type) VALUES (?, ?)");
            $stmt->execute([$user_id, $store_type]);
            
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Mağaza başarıyla satın alındı!']);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Mağaza satın alınırken hata oluştu!']);
        }
        break;
        
    case 'upgrade_store':
        $store_id = (int)$_POST['store_id'];
        
        // Mağaza bilgilerini al
        $stmt = $pdo->prepare("SELECT s.*, u.money FROM stores s JOIN users u ON s.user_id = u.id WHERE s.id = ? AND s.user_id = ?");
        $stmt->execute([$store_id, $user_id]);
        $store_data = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$store_data) {
            echo json_encode(['success' => false, 'message' => 'Mağaza bulunamadı!']);
            exit;
        }
        
        // Yükseltme maliyetlerini hesapla
        $upgrade_costs = [
            'market' => 25000,
            'giyim' => 75000,
            'elektronik' => 250000,
            'restoran' => 150000,
            'otomobil' => 1000000
        ];
        
        $upgrade_cost = $upgrade_costs[$store_data['type']] * $store_data['level'];
        
        if ($store_data['money'] < $upgrade_cost) {
            echo json_encode(['success' => false, 'message' => 'Yeterli paranız yok!']);
            exit;
        }
        
        // Mağazayı yükselt
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("UPDATE users SET money = money - ?, company_value = company_value + ? WHERE id = ?");
            $stmt->execute([$upgrade_cost, $upgrade_cost * 0.5, $user_id]);
            
            $stmt = $pdo->prepare("UPDATE stores SET level = level + 1 WHERE id = ?");
            $stmt->execute([$store_id]);
            
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Mağaza başarıyla yükseltildi!']);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Mağaza yükseltilirken hata oluştu!']);
        }
        break;
        
    case 'collect_income':
        // Son gelir toplama zamanını kontrol et
        $stmt = $pdo->prepare("SELECT last_income_time, money FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user_data = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $last_income_time = strtotime($user_data['last_income_time']);
        $current_time = time();
        $elapsed_minutes = ($current_time - $last_income_time) / 60;
        
        if ($elapsed_minutes >= 1) {
            // Mağazaların toplam gelirini hesapla
            $stmt = $pdo->prepare("SELECT type, level FROM stores WHERE user_id = ?");
            $stmt->execute([$user_id]);
            $stores = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $store_incomes = [
                'market' => 500,
                'giyim' => 1200,
                'elektronik' => 4000,
                'restoran' => 2500,
                'otomobil' => 15000
            ];
            
            $total_income = 0;
            foreach ($stores as $store) {
                $total_income += $store_incomes[$store['type']] * $store['level'];
            }
            
            // Şehir ve rebirth bonuslarını hesapla
            $stmt = $pdo->prepare("SELECT city_population, rebirth_count FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $bonus_data = $stmt->fetch(PDO::FETCH_ASSOC);
            
            $population_bonus = 1 + ($bonus_data['city_population'] / 100000 * 0.001);
            $rebirth_bonus = 1 + ($bonus_data['rebirth_count'] * 0.1);
            
            $final_income = $total_income * $elapsed_minutes * $population_bonus * $rebirth_bonus;
            $xp_gain = $final_income * 0.1;
            
            // Geliri ekle
            $stmt = $pdo->prepare("UPDATE users SET money = money + ?, total_income = total_income + ?, xp = xp + ?, last_income_time = NOW() WHERE id = ?");
            $stmt->execute([$final_income, $final_income, $xp_gain, $user_id]);
            
            // Seviye kontrolü
            $stmt = $pdo->prepare("SELECT level, xp, next_level_xp FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $level_data = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($level_data['xp'] >= $level_data['next_level_xp']) {
                $new_level = $level_data['level'] + 1;
                $new_next_xp = round($level_data['next_level_xp'] * 1.5);
                
                $stmt = $pdo->prepare("UPDATE users SET level = ?, xp = 0, next_level_xp = ? WHERE id = ?");
                $stmt->execute([$new_level, $new_next_xp, $user_id]);
                
                echo json_encode(['success' => true, 'message' => 'Gelir toplandı! Seviye atladınız: ' . $new_level, 'level_up' => true]);
            } else {
                echo json_encode(['success' => true, 'message' => 'Gelir toplandı: ₺' . number_format($final_income, 2), 'income' => $final_income]);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Henüz gelir toplanacak kadar zaman geçmedi!']);
        }
        break;
        
    case 'make_investment':
        $investment_type = $_POST['investment_type'];
        $amount = (float)$_POST['amount'];
        $return_rate = (float)$_POST['return_rate'];
        $term_days = (int)$_POST['term_days'];
        
        if ($amount <= 0) {
            echo json_encode(['success' => false, 'message' => 'Geçersiz miktar!']);
            exit;
        }
        
        // Kullanıcının parasını kontrol et
        $stmt = $pdo->prepare("SELECT money FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user_money = $stmt->fetchColumn();
        
        if ($user_money < $amount) {
            echo json_encode(['success' => false, 'message' => 'Yeterli paranız yok!']);
            exit;
        }
        
        // Yatırım yap
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("UPDATE users SET money = money - ? WHERE id = ?");
            $stmt->execute([$amount, $user_id]);
            
            $stmt = $pdo->prepare("INSERT INTO investments (user_id, type, amount, return_rate, term_days) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$user_id, $investment_type, $amount, $return_rate, $term_days]);
            
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Yatırım başarıyla yapıldı!']);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Yatırım yapılırken hata oluştu!']);
        }
        break;
        
    case 'bank_deposit':
        $amount = (float)$_POST['amount'];
        
        if ($amount <= 0) {
            echo json_encode(['success' => false, 'message' => 'Geçersiz miktar!']);
            exit;
        }
        
        $stmt = $pdo->prepare("SELECT money FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user_money = $stmt->fetchColumn();
        
        if ($user_money < $amount) {
            echo json_encode(['success' => false, 'message' => 'Yeterli paranız yok!']);
            exit;
        }
        
        $stmt = $pdo->prepare("UPDATE users SET money = money - ?, bank_balance = bank_balance + ? WHERE id = ?");
        $stmt->execute([$amount, $amount, $user_id]);
        
        echo json_encode(['success' => true, 'message' => 'Para bankaya yatırıldı!']);
        break;
        
    case 'bank_withdraw':
        $amount = (float)$_POST['amount'];
        
        if ($amount <= 0) {
            echo json_encode(['success' => false, 'message' => 'Geçersiz miktar!']);
            exit;
        }
        
        $stmt = $pdo->prepare("SELECT bank_balance FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $bank_balance = $stmt->fetchColumn();
        
        if ($bank_balance < $amount) {
            echo json_encode(['success' => false, 'message' => 'Banka hesabınızda yeterli bakiye yok!']);
            exit;
        }
        
        $stmt = $pdo->prepare("UPDATE users SET money = money + ?, bank_balance = bank_balance - ? WHERE id = ?");
        $stmt->execute([$amount, $amount, $user_id]);
        
        echo json_encode(['success' => true, 'message' => 'Para bankadan çekildi!']);
        break;
        
    case 'take_loan':
        $amount = (float)$_POST['amount'];
        $credit_limit = 50000;
        
        if ($amount <= 0 || $amount > $credit_limit) {
            echo json_encode(['success' => false, 'message' => 'Geçersiz miktar veya kredi limitini aştınız!']);
            exit;
        }
        
        // Aktif kredileri kontrol et
        $stmt = $pdo->prepare("SELECT SUM(amount) FROM loans WHERE user_id = ? AND status = 'active'");
        $stmt->execute([$user_id]);
        $current_debt = $stmt->fetchColumn() ?? 0;
        
        if ($current_debt + $amount > $credit_limit) {
            echo json_encode(['success' => false, 'message' => 'Kredi limitinizi aşıyorsunuz!']);
            exit;
        }
        
        // Kredi ver
        $due_date = date('Y-m-d H:i:s', strtotime('+30 days'));
        
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("UPDATE users SET money = money + ? WHERE id = ?");
            $stmt->execute([$amount, $user_id]);
            
            $stmt = $pdo->prepare("INSERT INTO loans (user_id, amount, interest_rate, due_date) VALUES (?, ?, ?, ?)");
            $stmt->execute([$user_id, $amount, 5.0, $due_date]);
            
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Kredi çekildi!']);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Kredi çekilirken hata oluştu!']);
        }
        break;
        
    case 'repay_loan':
        // En eski aktif krediyi al
        $stmt = $pdo->prepare("SELECT id, amount, interest_rate FROM loans WHERE user_id = ? AND status = 'active' ORDER BY taken_date LIMIT 1");
        $stmt->execute([$user_id]);
        $loan = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$loan) {
            echo json_encode(['success' => false, 'message' => 'Ödenecek krediniz bulunmamaktadır!']);
            exit;
        }
        
        $total_amount = $loan['amount'] + ($loan['amount'] * ($loan['interest_rate'] / 100));
        
        $stmt = $pdo->prepare("SELECT money FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user_money = $stmt->fetchColumn();
        
        if ($user_money < $total_amount) {
            echo json_encode(['success' => false, 'message' => 'Krediyi ödemek için yeterli paranız yok!']);
            exit;
        }
        
        // Kredi öde
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("UPDATE users SET money = money - ? WHERE id = ?");
            $stmt->execute([$total_amount, $user_id]);
            
            $stmt = $pdo->prepare("UPDATE loans SET status = 'paid' WHERE id = ?");
            $stmt->execute([$loan['id']]);
            
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Kredi ödendi!']);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Kredi ödenirken hata oluştu!']);
        }
        break;
        
    case 'do_rebirth':
        $stmt = $pdo->prepare("SELECT money FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user_money = $stmt->fetchColumn();
        
        if ($user_money < 10000000) {
            echo json_encode(['success' => false, 'message' => 'Rebirth yapmak için 10M paranız olmalı!']);
            exit;
        }
        
        // Rebirth yap
        $pdo->beginTransaction();
        try {
            // Kullanıcı verilerini sıfırla
            $stmt = $pdo->prepare("UPDATE users SET money = 50000.00, company_value = 50000.00, level = 1, xp = 0, next_level_xp = 1000, bank_balance = 0.00, rebirth_count = rebirth_count + 1, rebirth_bonus = (rebirth_count + 1) * 0.1 WHERE id = ?");
            $stmt->execute([$user_id]);
            
            // Mağazaları sil
            $stmt = $pdo->prepare("DELETE FROM stores WHERE user_id = ?");
            $stmt->execute([$user_id]);
            
            // Yatırımları sil
            $stmt = $pdo->prepare("DELETE FROM investments WHERE user_id = ?");
            $stmt->execute([$user_id]);
            
            // Kredileri sil
            $stmt = $pdo->prepare("DELETE FROM loans WHERE user_id = ?");
            $stmt->execute([$user_id]);
            
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Rebirth yapıldı!']);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Rebirth yapılırken hata oluştu!']);
        }
        break;
        
    case 'get_leaderboard':
        $stmt = $pdo->prepare("SELECT username, company_value FROM users ORDER BY company_value DESC LIMIT 10");
        $stmt->execute();
        $leaderboard = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'leaderboard' => $leaderboard]);
        break;
        
    case 'save_settings':
        $settings = json_encode([
            'sound' => $_POST['sound'] == 'true',
            'notifications' => $_POST['notifications'] == 'true'
        ]);
        
        $stmt = $pdo->prepare("UPDATE users SET settings = ? WHERE id = ?");
        $stmt->execute([$settings, $user_id]);
        
        echo json_encode(['success' => true, 'message' => 'Ayarlar kaydedildi!']);
        break;
        
    case 'send_chat_message':
        $message = trim($_POST['message']);
        
        if (empty($message)) {
            echo json_encode(['success' => false, 'message' => 'Mesaj boş olamaz!']);
            exit;
        }
        
        $stmt = $pdo->prepare("INSERT INTO chat_messages (user_id, username, message) VALUES (?, ?, ?)");
        $stmt->execute([$user_id, $_SESSION['username'], $message]);
        
        echo json_encode(['success' => true, 'message' => 'Mesaj gönderildi!']);
        break;
        
    case 'get_chat_messages':
        $stmt = $pdo->prepare("SELECT username, message, created_at FROM chat_messages ORDER BY created_at DESC LIMIT 50");
        $stmt->execute();
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'messages' => array_reverse($messages)]);
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Geçersiz işlem!']);
        break;
}
?>