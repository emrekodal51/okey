<?php
require_once __DIR__ . '/../config.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {
    case 'list':
        handleList();
        break;
    case 'send':
        handleSend();
        break;
    default:
        jsonResponse(['error' => 'Geçersiz işlem'], 400);
}

function handleList() {
    $userId = requireLogin();
    $tableId = intval($_GET['table_id'] ?? 0);
    $after = intval($_GET['after'] ?? 0);

    if ($tableId <= 0) {
        jsonResponse(['error' => 'Geçersiz masa'], 400);
    }

    $db = getDB();

    // Kullanıcı bu masada mı kontrol et
    $stmt = $db->prepare("
        SELECT 1 FROM tables_game WHERE id = ? AND creator_id = ?
        UNION
        SELECT 1 FROM table_seats WHERE table_id = ? AND user_id = ? AND status = 'approved'
    ");
    $stmt->execute([$tableId, $userId, $tableId, $userId]);
    if (!$stmt->fetch()) {
        jsonResponse(['error' => 'Bu masada değilsiniz'], 403);
    }

    $sql = "SELECT m.id, m.message, m.created_at, u.username, u.gender, u.avatar
            FROM messages m
            JOIN users u ON m.user_id = u.id
            WHERE m.table_id = ?";
    $params = [$tableId];

    if ($after > 0) {
        $sql .= " AND m.id > ?";
        $params[] = $after;
    }

    $sql .= " ORDER BY m.created_at ASC LIMIT 100";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $messages = $stmt->fetchAll();

    foreach ($messages as &$msg) {
        if ($msg['avatar']) {
            $msg['avatar_url'] = 'uploads/' . $msg['avatar'];
        } else {
            $msg['avatar_url'] = 'assets/default_' . ($msg['gender'] === 'erkek' ? 'male' : 'female') . '.png';
        }
        $msg['is_mine'] = ($msg['username'] === null) ? false : true;
    }

    jsonResponse($messages);
}

function handleSend() {
    $userId = requireLogin();
    $input = getInput();
    $tableId = intval($input['table_id'] ?? 0);
    $message = trim($input['message'] ?? '');

    if ($tableId <= 0) {
        jsonResponse(['error' => 'Geçersiz masa'], 400);
    }
    if (strlen($message) < 1) {
        jsonResponse(['error' => 'Mesaj boş olamaz'], 400);
    }
    if (strlen($message) > 500) {
        jsonResponse(['error' => 'Mesaj çok uzun (max 500 karakter)'], 400);
    }

    $db = getDB();

    // Kullanıcı bu masada mı kontrol et
    $stmt = $db->prepare("
        SELECT 1 FROM tables_game WHERE id = ? AND creator_id = ?
        UNION
        SELECT 1 FROM table_seats WHERE table_id = ? AND user_id = ? AND status = 'approved'
    ");
    $stmt->execute([$tableId, $userId, $tableId, $userId]);
    if (!$stmt->fetch()) {
        jsonResponse(['error' => 'Bu masada değilsiniz'], 403);
    }

    $stmt = $db->prepare('INSERT INTO messages (table_id, user_id, message) VALUES (?, ?, ?)');
    $stmt->execute([$tableId, $userId, $message]);

    jsonResponse(['success' => true, 'message_id' => $db->lastInsertId()]);
}
