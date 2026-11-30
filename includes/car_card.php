<?php
/**
 * Карточка автомобиля для каталога и избранного.
 * Ожидает: $car, опционально $isFavorite и $favReturn.
 */
$car = $car ?? null;
if (!is_array($car) || !isset($car['id'])) {
    return;
}

$statusLabels       = $statusLabels ?? car_status_labels();
$transmissionLabels = $transmissionLabels ?? car_transmission_labels();
$fuelLabels         = $fuelLabels ?? car_fuel_labels();
$driveLabels        = $driveLabels ?? car_drive_labels();

$fmtMoney  = $fmtMoney ?? static fn ($value): string => number_format((float) $value, 0, ',', ' ') . ' Br';
$fmtNumber = $fmtNumber ?? static fn ($value): string => number_format((float) $value, 0, ',', ' ');

$isFavorite = $isFavorite ?? false;
$favReturn  = $favReturn ?? 'catalog.php';

[$statusText, $statusClass] = $statusLabels[$car['status']] ?? [$car['status'], 'car-badge-sold'];
$modelName = 'Volvo ' . $car['model_name'];
$engineText = trim((string) ($car['engine'] ?? ''));
if ($engineText === '') {
    $engineText = $fuelLabels[$car['fuel'] ?? ''] ?? '—';
}
?>
<div class="catalog-card">
    <a class="catalog-card-link" href="car.php?id=<?= (int) $car['id'] ?>"
       aria-label="<?= e($modelName . ', ' . $car['year'] . ' год, ' . $fmtMoney($car['price'])) ?>"></a>

    <div class="catalog-photo">
        <img src="<?= e(car_image_url($car['main_image'])) ?>" alt="<?= e($modelName) ?>" loading="lazy">

        <?php if (is_logged()): ?>
            <form class="fav-form" method="post" action="favorite_toggle.php">
                <?= csrf_field() ?>
                <input type="hidden" name="car_id" value="<?= (int) $car['id'] ?>">
                <input type="hidden" name="return" value="<?= e($favReturn) ?>">
                <button type="submit"
                        class="fav-btn<?= $isFavorite ? ' is-active' : '' ?>"
                        aria-pressed="<?= $isFavorite ? 'true' : 'false' ?>"
                        aria-label="<?= $isFavorite ? 'Убрать из избранного' : 'Добавить в избранное' ?>"
                        title="<?= $isFavorite ? 'Убрать из избранного' : 'Добавить в избранное' ?>">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21.2l7.8-7.8 1-1a5.5 5.5 0 0 0 0-7.8z"/>
                    </svg>
                </button>
            </form>
        <?php endif; ?>
    </div>

    <div class="catalog-body">
        <div class="catalog-head">
            <div class="catalog-heading">
                <span class="car-badge <?= e($statusClass) ?>"><?= e($statusText) ?></span>
                <h2 class="catalog-title">Volvo <strong><?= e($car['model_name']) ?></strong></h2>
            </div>
            <span class="catalog-price"><?= e($fmtMoney($car['price'])) ?></span>
        </div>

        <p class="catalog-subtitle">
            <?= e($car['year']) ?> год
            <?php if (!empty($car['body_type'])): ?>
                <span class="car-dot">·</span> <?= e($car['body_type']) ?>
            <?php endif; ?>
            <?php if (!empty($car['color'])): ?>
                <span class="car-dot">·</span> <?= e($car['color']) ?>
            <?php endif; ?>
            <?php if (!empty($car['trim'])): ?>
                <span class="car-dot">·</span> <?= e($car['trim']) ?>
            <?php endif; ?>
        </p>

        <div class="catalog-specs">
            <div class="catalog-spec">
                <span class="spec-value"><?= !empty($car['power_hp']) ? e((int) $car['power_hp'] . ' л.с.') : '—' ?></span>
                <span class="spec-label">Мощность</span>
            </div>
            <div class="catalog-spec">
                <span class="spec-value catalog-spec-text"><?= e($engineText) ?></span>
                <span class="spec-label">Двигатель</span>
            </div>
            <div class="catalog-spec">
                <span class="spec-value catalog-spec-text"><?= e($transmissionLabels[$car['transmission'] ?? ''] ?? '—') ?></span>
                <span class="spec-label">Коробка</span>
            </div>
            <div class="catalog-spec">
                <span class="spec-value catalog-spec-text"><?= e($driveLabels[$car['drive'] ?? ''] ?? '—') ?></span>
                <span class="spec-label">Привод</span>
            </div>
        </div>

        <div class="catalog-foot">
            <span class="catalog-meta">
                Пробег: <?= (int) $car['mileage'] === 0 ? 'новый автомобиль' : e($fmtNumber($car['mileage']) . ' км') ?>
                <span class="car-dot">·</span> <?= e($fuelLabels[$car['fuel'] ?? ''] ?? '—') ?>
            </span>
            <span class="catalog-more">Подробнее →</span>
        </div>
    </div>
</div>
