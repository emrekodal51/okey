<?php
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../config.php';

try {
    $action = $_GET['action'] ?? $_POST['action'] ?? '';

    switch ($action) {
        case 'venues':
            handleVenues();
            break;
        case 'add_venue':
            handleAddVenue();
            break;
        case 'delete_venue':
            handleDeleteVenue();
            break;
        case 'check':
            handleCheckAdmin();
            break;
        case 'users':
            handleUsers();
            break;
        case 'delete_user':
            handleDeleteUser();
            break;
        default:
            jsonResponse(['error' => 'Geçersiz işlem'], 400);
    }
} catch (Exception $e) {
    jsonResponse(['error' => 'Sunucu hatası: ' . $e->getMessage()], 500);
}

function requireAdmin() {
    $userId = requireLogin();
    $db = getDB();
    $stmt = $db->prepare('SELECT is_admin FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if (!$user || !$user['is_admin']) {
        jsonResponse(['error' => 'Admin yetkisi gerekli'], 403);
    }
    return $userId;
}

function handleCheckAdmin() {
    $userId = requireLogin();
    $db = getDB();
    $stmt = $db->prepare('SELECT is_admin FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    jsonResponse(['is_admin' => (bool)($user['is_admin'] ?? false)]);
}

function handleUsers() {
    requireAdmin();
    $db = getDB();
    $stmt = $db->prepare('
        SELECT u.id, u.username, u.gender, u.age, u.is_admin, u.created_at,
               c.name as city_name, d.name as district_name
        FROM users u
        LEFT JOIN cities c ON u.city_id = c.id
        LEFT JOIN districts d ON u.district_id = d.id
        ORDER BY u.created_at DESC
    ');
    $stmt->execute();
    $users = $stmt->fetchAll();
    foreach ($users as &$u) {
        $u['created_at_formatted'] = date('d.m.Y H:i', strtotime($u['created_at']));
    }
    jsonResponse($users);
}

function handleDeleteUser() {
    requireAdmin();
    $input = getInput();
    $userId = intval($input['user_id'] ?? 0);

    if (!$userId) {
        jsonResponse(['error' => 'Geçersiz kullanıcı'], 400);
    }

    $db = getDB();
    $stmt = $db->prepare('SELECT is_admin FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if ($user && $user['is_admin']) {
        jsonResponse(['error' => 'Admin kullanıcı silinemez'], 400);
    }

    $stmt = $db->prepare('DELETE FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    jsonResponse(['success' => true]);
}

function handleVenues() {
    $db = getDB();
    $cityId = intval($_GET['city_id'] ?? 0);

    $sql = "SELECT v.id, v.name, v.city_id, v.district_id, v.image, v.is_sponsor, v.created_at,
                   c.name as city_name, d.name as district_name
            FROM venues v
            LEFT JOIN cities c ON v.city_id = c.id
            LEFT JOIN districts d ON v.district_id = d.id
            WHERE v.is_sponsor = 1";
    $params = [];

    if ($cityId > 0) {
        $sql .= " AND v.city_id = ?";
        $params[] = $cityId;
    }

    $sql .= " ORDER BY v.created_at DESC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $venues = $stmt->fetchAll();

    foreach ($venues as &$v) {
        $v['image_url'] = $v['image'] ? 'uploads/' . $v['image'] : null;
    }

    jsonResponse($venues);
}

function handleAddVenue() {
    requireAdmin();

    $name = trim($_POST['name'] ?? '');
    $cityId = intval($_POST['city_id'] ?? 0);
    $districtId = intval($_POST['district_id'] ?? 0);

    if (strlen($name) < 2) {
        jsonResponse(['error' => 'Mekan adı en az 2 karakter olmalı'], 400);
    }
    if ($cityId <= 0) {
        jsonResponse(['error' => 'İl seçilmeli'], 400);
    }

    $imageName = null;

    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['image'];

        if ($file['size'] > MAX_FILE_SIZE) {
            jsonResponse(['error' => 'Dosya boyutu çok büyük (max 2MB)'], 400);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);

        if (!in_array($mime, ALLOWED_TYPES)) {
            jsonResponse(['error' => 'Geçersiz dosya türü'], 400);
        }

        $extMap = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp'
        ];
        $ext = $extMap[$mime] ?? 'jpg';

        $imageName = 'venue_' . time() . '_' . mt_rand(1000, 9999) . '.' . $ext;

        $uploadDir = __DIR__ . '/../uploads/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        if (!move_uploaded_file($file['tmp_name'], $uploadDir . $imageName)) {
            jsonResponse(['error' => 'Dosya kaydedilemedi'], 500);
        }
    }

    $db = getDB();
    $stmt = $db->prepare('INSERT INTO venues (name, city_id, district_id, image) VALUES (?, ?, ?, ?)');
    $stmt->execute([$name, $cityId, $districtId ?: null, $imageName]);

    jsonResponse(['success' => true, 'venue_id' => $db->lastInsertId()]);
}

function handleDeleteVenue() {
    requireAdmin();
    $input = getInput();
    $venueId = intval($input['venue_id'] ?? 0);

    $db = getDB();

    $stmt = $db->prepare('SELECT image FROM venues WHERE id = ?');
    $stmt->execute([$venueId]);
    $old = $stmt->fetchColumn();
    if ($old) {
        $path = __DIR__ . '/../uploads/' . $old;
        if (file_exists($path)) {
            @unlink($path);
        }
    }

    $stmt = $db->prepare('DELETE FROM venues WHERE id = ?');
    $stmt->execute([$venueId]);

    jsonResponse(['success' => true]);
}
