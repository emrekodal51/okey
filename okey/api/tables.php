<?php
require_once __DIR__ . '/../config.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {
    case 'list':
        handleList();
        break;
    case 'create':
        handleCreate();
        break;
    case 'detail':
        handleDetail();
        break;
    case 'join':
        handleJoin();
        break;
    case 'approve':
        handleApprove();
        break;
    case 'reject':
        handleReject();
        break;
    case 'leave':
        handleLeave();
        break;
    case 'start':
        handleStart();
        break;
    case 'update':
        handleUpdate();
        break;
    case 'close':
        handleClose();
        break;
    default:
        jsonResponse(['error' => 'Geçersiz işlem'], 400);
}

function handleList() {
    $db = getDB();
    $cityId = intval($_GET['city_id'] ?? 0);
    $districtId = intval($_GET['district_id'] ?? 0);
    $gameType = $_GET['game_type'] ?? '';

    $sql = "SELECT t.*, u.username as creator_name, u.gender as creator_gender, u.avatar as creator_avatar, u.avg_rating as creator_rating,
                   c.name as city_name, d.name as district_name,
                   t.current_count + (SELECT COUNT(*) FROM table_seats ts WHERE ts.table_id = t.id AND ts.status = 'approved') as total_players
            FROM tables_game t
            JOIN users u ON t.creator_id = u.id
            LEFT JOIN cities c ON t.city_id = c.id
            LEFT JOIN districts d ON t.district_id = d.id
            WHERE t.status = 'waiting'";
    $params = [];

    if ($cityId > 0) {
        $sql .= " AND t.city_id = ?";
        $params[] = $cityId;
    }
    if ($districtId > 0) {
        $sql .= " AND t.district_id = ?";
        $params[] = $districtId;
    }
    if (in_array($gameType, ['normal', 'hesabina'])) {
        $sql .= " AND t.game_type = ?";
        $params[] = $gameType;
    }

    $sql .= " ORDER BY t.created_at DESC LIMIT 50";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $tables = $stmt->fetchAll();

    foreach ($tables as &$table) {
        if ($table['creator_avatar']) {
            $table['creator_avatar_url'] = 'uploads/' . $table['creator_avatar'];
        } else {
            $table['creator_avatar_url'] = 'assets/default_' . ($table['creator_gender'] === 'erkek' ? 'male' : 'female') . '.png';
        }
    }

    jsonResponse($tables);
}

function handleCreate() {
    $userId = requireLogin();
    $input = getInput();

    $title = trim($input['title'] ?? '');
    $gameType = $input['game_type'] ?? 'normal';
    $currentCount = intval($input['current_count'] ?? 1);
    $cityId = intval($input['city_id'] ?? 57);
    $districtId = intval($input['district_id'] ?? 0);

    if (strlen($title) < 3) {
        jsonResponse(['error' => 'Masa adı en az 3 karakter olmalı'], 400);
    }
    if (!in_array($gameType, ['101', 'duz_okey'])) {
        jsonResponse(['error' => 'Geçersiz oyun tipi'], 400);
    }
    if ($currentCount < 1 || $currentCount > 3) {
        jsonResponse(['error' => 'Kişi sayısı 1-3 arasında olmalı'], 400);
    }

    $db = getDB();

    // Kullanıcının zaten açık masası var mı?
    $stmt = $db->prepare("SELECT id FROM tables_game WHERE creator_id = ? AND status = 'waiting'");
    $stmt->execute([$userId]);
    if ($stmt->fetch()) {
        jsonResponse(['error' => 'Zaten bekleyen bir masanız var'], 400);
    }

    $venueName = trim($input['venue_name'] ?? '');

    $stmt = $db->prepare('INSERT INTO tables_game (creator_id, city_id, district_id, title, game_type, max_seats, current_count, venue_name) VALUES (?, ?, ?, ?, ?, 4, ?, ?)');
    $stmt->execute([$userId, $cityId, $districtId ?: null, $title, $gameType, $currentCount, $venueName ?: null]);

    jsonResponse(['success' => true, 'table_id' => $db->lastInsertId()]);
}

function handleDetail() {
    $tableId = intval($_GET['id'] ?? 0);
    if ($tableId <= 0) {
        jsonResponse(['error' => 'Geçersiz masa'], 400);
    }

    $db = getDB();
    $stmt = $db->prepare("
        SELECT t.*, u.username as creator_name, u.gender as creator_gender, u.avatar as creator_avatar, u.age as creator_age, u.avg_rating as creator_rating, u.total_ratings as creator_total_ratings,
               c.name as city_name, d.name as district_name
        FROM tables_game t
        JOIN users u ON t.creator_id = u.id
        LEFT JOIN cities c ON t.city_id = c.id
        LEFT JOIN districts d ON t.district_id = d.id
        WHERE t.id = ?
    ");
    $stmt->execute([$tableId]);
    $table = $stmt->fetch();

    if (!$table) {
        jsonResponse(['error' => 'Masa bulunamadı'], 404);
    }

    if ($table['creator_avatar']) {
        $table['creator_avatar_url'] = 'uploads/' . $table['creator_avatar'];
    } else {
        $table['creator_avatar_url'] = 'assets/default_' . ($table['creator_gender'] === 'erkek' ? 'male' : 'female') . '.png';
    }

    // Koltukları getir
    $stmt = $db->prepare("
        SELECT ts.*, u.username, u.gender, u.avatar, u.age, u.avg_rating, u.total_ratings
        FROM table_seats ts
        JOIN users u ON ts.user_id = u.id
        WHERE ts.table_id = ?
        ORDER BY ts.seat_number
    ");
    $stmt->execute([$tableId]);
    $seats = $stmt->fetchAll();

    foreach ($seats as &$seat) {
        if ($seat['avatar']) {
            $seat['avatar_url'] = 'uploads/' . $seat['avatar'];
        } else {
            $seat['avatar_url'] = 'assets/default_' . ($seat['gender'] === 'erkek' ? 'male' : 'female') . '.png';
        }
    }

    $table['seats'] = $seats;

    // Mevcut kullanıcının durumunu kontrol et
    if (isset($_SESSION['user_id'])) {
        $table['is_creator'] = ($table['creator_id'] == $_SESSION['user_id']);
        $stmtCheck = $db->prepare("SELECT COUNT(*) FROM table_seats WHERE table_id = ? AND user_id = ? AND status != 'rejected'");
        $stmtCheck->execute([$tableId, $_SESSION['user_id']]);
        $table['my_seat_count'] = intval($stmtCheck->fetchColumn());
    }

    jsonResponse($table);
}

function handleJoin() {
    $userId = requireLogin();
    $input = getInput();
    $tableId = intval($input['table_id'] ?? 0);
    $seatNumbers = $input['seat_numbers'] ?? [];

    if ($tableId <= 0) {
        jsonResponse(['error' => 'Geçersiz masa'], 400);
    }

    if (!is_array($seatNumbers) || count($seatNumbers) === 0) {
        jsonResponse(['error' => 'En az bir koltuk seçmelisiniz'], 400);
    }

    if (count($seatNumbers) > 3) {
        jsonResponse(['error' => 'En fazla 3 koltuk seçebilirsiniz'], 400);
    }

    $db = getDB();

    // Masa kontrolü
    $stmt = $db->prepare("SELECT * FROM tables_game WHERE id = ? AND status = 'waiting'");
    $stmt->execute([$tableId]);
    $table = $stmt->fetch();
    if (!$table) {
        jsonResponse(['error' => 'Masa bulunamadı veya dolu'], 404);
    }

    // Masa sahibi katılamaz
    if ($table['creator_id'] == $userId) {
        jsonResponse(['error' => 'Kendi masanıza katılamazsınız'], 400);
    }

    // Daha önce istek göndermiş mi?
    $stmt = $db->prepare("SELECT id FROM table_seats WHERE table_id = ? AND user_id = ? AND status != 'rejected'");
    $stmt->execute([$tableId, $userId]);
    if ($stmt->fetch()) {
        jsonResponse(['error' => 'Zaten bu masaya istek gönderdiniz'], 400);
    }

    // Her koltuk için kontrol et ve ekle
    foreach ($seatNumbers as $seatNum) {
        $seatNum = intval($seatNum);
        if ($seatNum < 1 || $seatNum > 4) continue;

        // Koltuk dolu mu veya bekleyen var mı?
        $stmt = $db->prepare("SELECT id FROM table_seats WHERE table_id = ? AND seat_number = ? AND status != 'rejected'");
        $stmt->execute([$tableId, $seatNum]);
        if ($stmt->fetch()) {
            jsonResponse(['error' => "Koltuk $seatNum zaten dolu veya beklemede"], 400);
        }

        $stmt = $db->prepare('INSERT INTO table_seats (table_id, user_id, seat_number) VALUES (?, ?, ?)');
        $stmt->execute([$tableId, $userId, $seatNum]);
    }

    $count = count($seatNumbers);
    jsonResponse(['success' => true, 'message' => "$count koltuk için katılma isteği gönderildi"]);
}

function handleApprove() {
    $userId = requireLogin();
    $input = getInput();
    $seatId = intval($input['seat_id'] ?? 0);

    $db = getDB();

    // Masa sahibi mi kontrol et
    $stmt = $db->prepare("
        SELECT ts.*, t.creator_id, t.max_seats
        FROM table_seats ts
        JOIN tables_game t ON ts.table_id = t.id
        WHERE ts.id = ?
    ");
    $stmt->execute([$seatId]);
    $seat = $stmt->fetch();

    if (!$seat || $seat['creator_id'] != $userId) {
        jsonResponse(['error' => 'Yetkiniz yok'], 403);
    }

    $stmt = $db->prepare("UPDATE table_seats SET status = 'approved' WHERE id = ?");
    $stmt->execute([$seatId]);

    jsonResponse(['success' => true]);
}

function handleReject() {
    $userId = requireLogin();
    $input = getInput();
    $seatId = intval($input['seat_id'] ?? 0);

    $db = getDB();

    $stmt = $db->prepare("
        SELECT ts.*, t.creator_id
        FROM table_seats ts
        JOIN tables_game t ON ts.table_id = t.id
        WHERE ts.id = ?
    ");
    $stmt->execute([$seatId]);
    $seat = $stmt->fetch();

    if (!$seat || $seat['creator_id'] != $userId) {
        jsonResponse(['error' => 'Yetkiniz yok'], 403);
    }

    $stmt = $db->prepare("UPDATE table_seats SET status = 'rejected' WHERE id = ?");
    $stmt->execute([$seatId]);

    jsonResponse(['success' => true]);
}

function handleLeave() {
    $userId = requireLogin();
    $input = getInput();
    $tableId = intval($input['table_id'] ?? 0);

    $db = getDB();

    // Masa sahibi ise masayı kapat
    $stmt = $db->prepare("SELECT * FROM tables_game WHERE id = ? AND creator_id = ?");
    $stmt->execute([$tableId, $userId]);
    if ($stmt->fetch()) {
        $db->prepare("UPDATE tables_game SET status = 'finished' WHERE id = ?")->execute([$tableId]);
        jsonResponse(['success' => true, 'message' => 'Masa kapatıldı']);
    }

    // Normal kullanıcı ise koltuktan kalk
    $stmt = $db->prepare("DELETE FROM table_seats WHERE table_id = ? AND user_id = ?");
    $stmt->execute([$tableId, $userId]);

    jsonResponse(['success' => true]);
}

function handleStart() {
    $userId = requireLogin();
    $input = getInput();
    $tableId = intval($input['table_id'] ?? 0);

    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM tables_game WHERE id = ? AND creator_id = ? AND status = 'waiting'");
    $stmt->execute([$tableId, $userId]);
    if (!$stmt->fetch()) {
        jsonResponse(['error' => 'Yetkiniz yok veya masa bulunamadı'], 403);
    }

    $db->prepare("UPDATE tables_game SET status = 'playing' WHERE id = ?")->execute([$tableId]);
    jsonResponse(['success' => true]);
}

function handleUpdate() {
    $userId = requireLogin();
    $input = getInput();
    $tableId = intval($input['table_id'] ?? 0);
    $currentCount = intval($input['current_count'] ?? 0);

    if ($currentCount < 1 || $currentCount > 3) {
        jsonResponse(['error' => 'Kişi sayısı 1-3 arasında olmalı'], 400);
    }

    $db = getDB();

    // Masanın sahibi mi?
    $stmt = $db->prepare("SELECT * FROM tables_game WHERE id = ? AND creator_id = ? AND status = 'waiting'");
    $stmt->execute([$tableId, $userId]);
    $table = $stmt->fetch();
    if (!$table) {
        jsonResponse(['error' => 'Yetkiniz yok veya masa bulunamadı'], 403);
    }

    // Onaylı koltuk sayısını kontrol et
    $stmt = $db->prepare("SELECT COUNT(*) FROM table_seats WHERE table_id = ? AND status = 'approved'");
    $stmt->execute([$tableId]);
    $approvedCount = intval($stmt->fetchColumn());

    // current_count + approvedCount <= 4 olmalı
    if ($currentCount + $approvedCount > 4) {
        jsonResponse(['error' => 'Toplam kişi sayısı 4\'ü geçemez. Şu anda ' . $approvedCount . ' onaylı oyuncu var.'], 400);
    }

    $db->prepare("UPDATE tables_game SET current_count = ? WHERE id = ?")->execute([$currentCount, $tableId]);
    jsonResponse(['success' => true, 'current_count' => $currentCount]);
}

function handleClose() {
    $userId = requireLogin();
    $input = getInput();
    $tableId = intval($input['table_id'] ?? 0);

    $db = getDB();

    $stmt = $db->prepare("SELECT * FROM tables_game WHERE id = ? AND creator_id = ?");
    $stmt->execute([$tableId, $userId]);
    if (!$stmt->fetch()) {
        jsonResponse(['error' => 'Yetkiniz yok'], 403);
    }

    $db->prepare("UPDATE tables_game SET status = 'finished' WHERE id = ?")->execute([$tableId]);
    jsonResponse(['success' => true, 'message' => 'Masa kapatıldı']);
}
