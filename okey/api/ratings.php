<?php
require_once __DIR__ . '/../config.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {
    case 'rate':
        handleRate();
        break;
    case 'check':
        handleCheck();
        break;
    case 'user':
        handleUserRatings();
        break;
    default:
        jsonResponse(['error' => 'Geçersiz işlem'], 400);
}

function handleRate() {
    $userId = requireLogin();
    $input = getInput();
    $tableId = intval($input['table_id'] ?? 0);
    $ratedId = intval($input['rated_id'] ?? 0);
    $stars = intval($input['stars'] ?? 0);
    $comment = trim($input['comment'] ?? '');

    if ($stars < 1 || $stars > 5) {
        jsonResponse(['error' => 'Puan 1-5 arasında olmalı'], 400);
    }
    if ($userId == $ratedId) {
        jsonResponse(['error' => 'Kendinize puan veremezsiniz'], 400);
    }

    $db = getDB();

    // Masada mıydı kontrol et
    $stmt = $db->prepare("
        SELECT 1 FROM tables_game WHERE id = ? AND (creator_id = ? OR id IN (SELECT table_id FROM table_seats WHERE user_id = ? AND status = 'approved'))
    ");
    $stmt->execute([$tableId, $userId, $userId]);
    if (!$stmt->fetch()) {
        jsonResponse(['error' => 'Bu masada değildiniz'], 403);
    }

    // Daha önce oy vermiş mi?
    $stmt = $db->prepare('SELECT id FROM ratings WHERE table_id = ? AND rater_id = ? AND rated_id = ?');
    $stmt->execute([$tableId, $userId, $ratedId]);
    if ($stmt->fetch()) {
        jsonResponse(['error' => 'Bu kişiye zaten puan verdiniz'], 400);
    }

    $stmt = $db->prepare('INSERT INTO ratings (table_id, rater_id, rated_id, stars, comment) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$tableId, $userId, $ratedId, $stars, $comment ?: null]);

    // Kullanıcının avg_rating güncelle
    $stmt = $db->prepare('SELECT AVG(stars) as avg_stars, COUNT(*) as cnt FROM ratings WHERE rated_id = ?');
    $stmt->execute([$ratedId]);
    $result = $stmt->fetch();
    $db->prepare('UPDATE users SET avg_rating = ?, total_ratings = ? WHERE id = ?')
       ->execute([round($result['avg_stars'], 2), $result['cnt'], $ratedId]);

    jsonResponse(['success' => true]);
}

function handleCheck() {
    $userId = requireLogin();
    $tableId = intval($_GET['table_id'] ?? 0);

    $db = getDB();

    // Masadaki oyuncuları getir (puanlanabilir olanlar)
    $stmt = $db->prepare("
        SELECT u.id, u.username, u.gender, u.avatar, u.age, u.avg_rating
        FROM users u
        WHERE u.id != ?
        AND (
            u.id IN (SELECT creator_id FROM tables_game WHERE id = ?)
            OR u.id IN (SELECT user_id FROM table_seats WHERE table_id = ? AND status = 'approved')
        )
    ");
    $stmt->execute([$userId, $tableId, $tableId]);
    $players = $stmt->fetchAll();

    foreach ($players as &$p) {
        $p['avatar_url'] = $p['avatar']
            ? 'uploads/' . $p['avatar']
            : 'assets/default_' . ($p['gender'] === 'erkek' ? 'male' : 'female') . '.png';

        // Zaten puanlandı mı?
        $stmt2 = $db->prepare('SELECT id FROM ratings WHERE table_id = ? AND rater_id = ? AND rated_id = ?');
        $stmt2->execute([$tableId, $userId, $p['id']]);
        $p['already_rated'] = (bool)$stmt2->fetch();
    }

    jsonResponse($players);
}

function handleUserRatings() {
    $userId = intval($_GET['user_id'] ?? 0);
    if ($userId <= 0) {
        jsonResponse(['error' => 'Geçersiz kullanıcı'], 400);
    }

    $db = getDB();
    $stmt = $db->prepare("
        SELECT r.stars, r.comment, r.created_at, u.username as rater_name
        FROM ratings r
        JOIN users u ON r.rater_id = u.id
        WHERE r.rated_id = ?
        ORDER BY r.created_at DESC
        LIMIT 20
    ");
    $stmt->execute([$userId]);
    jsonResponse($stmt->fetchAll());
}
