<?php

declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/functions.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('catalog.php');
}

csrf_check();

$userId = (int) current_user()['id'];
$carId  = (int) ($_POST['car_id'] ?? 0);

$return = (string) ($_POST['return'] ?? '');
$allowedReturn = preg_match('~^(catalog|favorites)\.php(\?[^\s]*)?$~', $return)
    || preg_match('~^car\.php\?id=\d+$~', $return);

if (!$allowedReturn) {
    $return = 'catalog.php';
}

if ($carId <= 0) {
    redirect($return);
}

$stmt = db()->prepare('SELECT id FROM cars WHERE id = ? LIMIT 1');
$stmt->execute([$carId]);

if (!$stmt->fetchColumn()) {
    redirect($return);
}

$stmt = db()->prepare('SELECT id FROM favorites WHERE user_id = ? AND car_id = ? LIMIT 1');
$stmt->execute([$userId, $carId]);
$favoriteId = $stmt->fetchColumn();

if ($favoriteId) {
    $stmt = db()->prepare('DELETE FROM favorites WHERE id = ?');
    $stmt->execute([(int) $favoriteId]);
    log_action('favorite.remove', 'cars', $carId);
} else {
    $stmt = db()->prepare('INSERT IGNORE INTO favorites (user_id, car_id) VALUES (?, ?)');
    $stmt->execute([$userId, $carId]);
    log_action('favorite.add', 'cars', $carId);
}

redirect($return);
