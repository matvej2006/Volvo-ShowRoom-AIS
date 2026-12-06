<?php

declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/functions.php';

require_login();

$userId = (int) current_user()['id'];

$stmt = db()->prepare(
    'SELECT c.id, c.vin, c.year, c.price, c.mileage, c.color, c.status, c.main_image,
            m.name AS model_name, m.body_type,
            cfg.engine, cfg.power_hp, cfg.transmission, cfg.fuel, cfg.drive, cfg.trim,
            f.created_at AS added_at
       FROM favorites f
       JOIN cars c       ON c.id = f.car_id
       JOIN car_models m ON m.id = c.model_id
  LEFT JOIN car_config cfg ON cfg.car_id = c.id
      WHERE f.user_id = ?
   ORDER BY f.created_at DESC'
);
$stmt->execute([$userId]);
$cars = $stmt->fetchAll();

$statusLabels       = car_status_labels();
$transmissionLabels = car_transmission_labels();
$fuelLabels         = car_fuel_labels();
$driveLabels        = car_drive_labels();

$fmtMoney  = static fn ($value): string => number_format((float) $value, 0, ',', ' ') . ' Br';
$fmtNumber = static fn ($value): string => number_format((float) $value, 0, ',', ' ');

$favReturn = 'favorites.php';

?>
<!DOCTYPE html>
<html lang="<?= current_lang() ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Избранное — VolvoCarsBy</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

    <?php require __DIR__ . '/includes/logged_header.php'; ?>

    <section class="page-hero">
        <div class="container">
            <nav class="breadcrumbs" aria-label="Хлебные крошки">
                <a href="index.php">Главная</a>
                <span class="sep">/</span>
                <span>Избранное</span>
            </nav>

            <div class="section-header page-hero-head">
                <span class="section-label">Избранное</span>
                <h1 class="section-title">Избранные <strong>автомобили</strong></h1>
                <span class="catalog-count">Сохранено: <?= count($cars) ?></span>
            </div>

            <?php if ($cars === []): ?>
                <div class="catalog-empty">
                    <h2>В избранном пока пусто</h2>
                    <p>Добавляйте автомобили сердечком в каталоге — они появятся здесь.</p>
                    <a href="catalog.php" class="btn btn-dark">Перейти в каталог</a>
                </div>
            <?php else: ?>
                <div class="catalog-list">
                    <?php foreach ($cars as $car): ?>
                        <?php
                        $isFavorite = true;
                        include __DIR__ . '/includes/car_card.php';
                        ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        </div>
    </section>

    <?php require __DIR__ . '/includes/footer.php'; ?>

    <script src="assets/js/main.js"></script>

</body>

</html>
