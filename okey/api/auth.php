<?php
require_once __DIR__ . '/../config.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {
    case 'register':
        handleRegister();
        break;
    case 'login':
        handleLogin();
        break;
    case 'logout':
        handleLogout();
        break;
    case 'me':
        handleMe();
        break;
    case 'upload_avatar':
        handleUploadAvatar();
        break;
    default:
        jsonResponse(['error' => 'Geçersiz işlem'], 400);
}

function handleRegister() {
    $input = getInput();
    $username = trim($input['username'] ?? '');
    $password = $input['password'] ?? '';
    $gender = $input['gender'] ?? '';
    $age = intval($input['age'] ?? 0);
    $cityId = intval($input['city_id'] ?? 57);
    $districtId = intval($input['district_id'] ?? 0);

    if (strlen($username) < 3) {
        jsonResponse(['error' => 'Kullanıcı adı en az 3 karakter olmalı'], 400);
    }
    if (strlen($password) < 4) {
        jsonResponse(['error' => 'Şifre en az 4 karakter olmalı'], 400);
    }
    if (!in_array($gender, ['erkek', 'kadin'])) {
        jsonResponse(['error' => 'Geçersiz cinsiyet'], 400);
    }
    if ($age < 18 || $age > 99) {
        jsonResponse(['error' => 'Yaş 18-99 arasında olmalı'], 400);
    }

    $db = getDB();

    // Kullanıcı adı kontrolü
    $stmt = $db->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute([$username]);
    if ($stmt->fetch()) {
        jsonResponse(['error' => 'Bu kullanıcı adı zaten kullanılıyor'], 400);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $db->prepare('INSERT INTO users (username, password_hash, gender, age, city_id, district_id) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([$username, $hash, $gender, $age, $cityId, $districtId ?: null]);

    $userId = $db->lastInsertId();
    $_SESSION['user_id'] = $userId;

    jsonResponse(['success' => true, 'user' => getUserData($userId)]);
}

function handleLogin() {
    $input = getInput();
    $username = trim($input['username'] ?? '');
    $password = $input['password'] ?? '';

    $db = getDB();
    $stmt = $db->prepare('SELECT id, password_hash FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        jsonResponse(['error' => 'Kullanıcı adı veya şifre hatalı'], 401);
    }

    $_SESSION['user_id'] = $user['id'];
    jsonResponse(['success' => true, 'user' => getUserData($user['id'])]);
}

function handleLogout() {
    session_destroy();
    jsonResponse(['success' => true]);
}

function handleMe() {
    if (!isset($_SESSION['user_id'])) {
        jsonResponse(['loggedIn' => false]);
    }
    jsonResponse(['loggedIn' => true, 'user' => getUserData($_SESSION['user_id'])]);
}

function handleUploadAvatar() {
    $userId = requireLogin();

    if (!isset($_FILES['avatar'])) {
        jsonResponse(['error' => 'Dosya yüklenmedi'], 400);
    }

    $file = $_FILES['avatar'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        jsonResponse(['error' => 'Dosya yükleme hatası'], 400);
    }

    if ($file['size'] > MAX_FILE_SIZE) {
        jsonResponse(['error' => 'Dosya boyutu çok büyük (max 2MB)'], 400);
    }

    $mime = mime_content_type($file['tmp_name']);
    if (!in_array($mime, ALLOWED_TYPES)) {
        jsonResponse(['error' => 'Geçersiz dosya türü'], 400);
    }

    $ext = match($mime) {
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        default => 'jpg'
    };

    $filename = 'avatar_' . $userId . '_' . time() . '.' . $ext;
    $destination = UPLOAD_DIR . $filename;

    // Eski avatarı sil
    $db = getDB();
    $stmt = $db->prepare('SELECT avatar FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $old = $stmt->fetchColumn();
    if ($old && file_exists(UPLOAD_DIR . $old)) {
        unlink(UPLOAD_DIR . $old);
    }

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        jsonResponse(['error' => 'Dosya kaydedilemedi'], 500);
    }

    $stmt = $db->prepare('UPDATE users SET avatar = ? WHERE id = ?');
    $stmt->execute([$filename, $userId]);

    jsonResponse(['success' => true, 'avatar' => 'uploads/' . $filename]);
}

function getUserData($userId) {
    $db = getDB();
    $stmt = $db->prepare('
        SELECT u.id, u.username, u.gender, u.age, u.avatar, u.city_id, u.district_id,
               u.is_admin, c.name as city_name, d.name as district_name
        FROM users u
        LEFT JOIN cities c ON u.city_id = c.id
        LEFT JOIN districts d ON u.district_id = d.id
        WHERE u.id = ?
    ');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if ($user) {
        $user['is_admin'] = (bool)$user['is_admin'];
        if ($user['avatar']) {
            $user['avatar_url'] = 'uploads/' . $user['avatar'];
        } else {
            $user['avatar_url'] = 'assets/default_' . ($user['gender'] === 'erkek' ? 'male' : 'female') . '.png';
        }
    }
    return $user;
}
