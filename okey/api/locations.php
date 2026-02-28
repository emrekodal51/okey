<?php
require_once __DIR__ . '/../config.php';

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'cities':
        handleCities();
        break;
    case 'districts':
        handleDistricts();
        break;
    default:
        jsonResponse(['error' => 'Geçersiz işlem'], 400);
}

function handleCities() {
    $db = getDB();
    $stmt = $db->query('SELECT id, name FROM cities ORDER BY name');
    jsonResponse($stmt->fetchAll());
}

function handleDistricts() {
    $cityId = intval($_GET['city_id'] ?? 0);
    if ($cityId <= 0) {
        jsonResponse(['error' => 'Geçersiz il'], 400);
    }
    $db = getDB();
    $stmt = $db->prepare('SELECT id, name FROM districts WHERE city_id = ? ORDER BY name');
    $stmt->execute([$cityId]);
    jsonResponse($stmt->fetchAll());
}
