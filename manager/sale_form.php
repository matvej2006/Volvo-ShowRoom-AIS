<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/functions.php';

require_manager();

$pdo = db();

$availableCars = $pdo->query(
    "SELECT c.id, c.vin, c.year, c.price, c.main_image, m.name AS model_name
       FROM cars c
       JOIN car_models m ON m.id = c.model_id
      WHERE c.status = 'available'
        AND NOT EXISTS (SELECT 1 FROM sales s WHERE s.car_id = c.id)
   ORDER BY m.name, c.year DESC"
)->fetchAll();

$clients = $pdo->query(
    "SELECT id, name, email, phone, is_active
       FROM users
      WHERE role = 'client'
   ORDER BY name"
)->fetchAll();

$paymentLabels = [
    'cash'    => 'Наличные',
    'credit'  => 'Кредит',
    'leasing' => 'Лизинг',
    'card'    => 'Карта',
];

$values = [
    'car_id'          => 0,
    'client_id'       => 0,
    'price'           => '',
    'payment_type'    => 'card',
    'contract_number' => 'VLV-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2))),
    'comment'         => '',
];

$errors = [];

$imgUrl = static function (?string $path): string {
    $src = car_image_url($path);
    if (preg_match('~^(https?:)?//~i', $src)) {
        return $src;
    }
    return app_base() . ltrim($src, '/');
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $values['car_id']          = (int) ($_POST['car_id'] ?? 0);
    $values['client_id']       = (int) ($_POST['client_id'] ?? 0);
    $values['price']           = trim((string) ($_POST['price'] ?? ''));
    $values['payment_type']    = (string) ($_POST['payment_type'] ?? '');
    $values['contract_number'] = trim((string) ($_POST['contract_number'] ?? ''));
    $values['comment']         = trim((string) ($_POST['comment'] ?? ''));

    // Автомобиль: ещё раз проверяем доступность на момент сохранения.
    $car = null;
    if ($values['car_id'] > 0) {
        $stmt = $pdo->prepare(
            "SELECT c.id, c.vin, c.year, c.price, c.main_image, m.name AS model_name
               FROM cars c
               JOIN car_models m ON m.id = c.model_id
              WHERE c.id = ?
                AND c.status = 'available'
                AND NOT EXISTS (SELECT 1 FROM sales s WHERE s.car_id = c.id)
              LIMIT 1"
        );
        $stmt->execute([$values['car_id']]);
        $car = $stmt->fetch() ?: null;
    }
    if (!$car) {
        $errors['car_id'] = 'Выберите доступный автомобиль.';
    }

    // Клиент
    $client = null;
    foreach ($clients as $item) {
        if ((int) $item['id'] === $values['client_id']) {
            $client = $item;
            break;
        }
    }
    if (!$client) {
        $errors['client_id'] = 'Выберите клиента.';
    }

    // Цена: если пусто — берём цену автомобиля
    $price = 0.0;
    $priceRaw = preg_replace('/[^0-9,.\-]/', '', $values['price']);
    $priceRaw = str_replace(',', '.', (string) $priceRaw);

    if ($priceRaw === '') {
        $price = $car ? (float) $car['price'] : 0.0;
    } elseif (!is_numeric($priceRaw)) {
        $errors['price'] = 'Некорректная цена.';
    } else {
        $price = round((float) $priceRaw, 2);
    }

    if (!isset($errors['price']) && ($price <= 0 || $price > 9999999999.99)) {
        $errors['price'] = 'Цена должна быть больше 0 и в допустимом диапазоне.';
    }

    // Оплата
    if (!isset($paymentLabels[$values['payment_type']])) {
        $errors['payment_type'] = 'Выберите способ оплаты.';
    }

    // Договор
    if ($values['contract_number'] === '') {
        $values['contract_number'] = 'VLV-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
    }
    $contract = $values['contract_number'];
    if (mb_strlen($contract) > 50) {
        $errors['contract_number'] = 'Не более 50 символов.';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM sales WHERE contract_number = ? LIMIT 1');
        $stmt->execute([$contract]);
        if ($stmt->fetchColumn()) {
            $errors['contract_number'] = 'Договор с таким номером уже существует.';
        }
    }

    if ($errors === []) {
        $saved  = false;
        $saleId = 0;

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'INSERT INTO sales (car_id, client_id, manager_id, price, payment_type, contract_number, comment)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $values['car_id'],
                $values['client_id'],
                (int) current_user()['id'],
                $price,
                $values['payment_type'],
                $contract,
                $values['comment'] !== '' ? $values['comment'] : null,
            ]);
            $saleId = (int) $pdo->lastInsertId();

            $stmt = $pdo->prepare("UPDATE cars SET status = 'sold' WHERE id = ?");
            $stmt->execute([$values['car_id']]);

            $pdo->commit();
            $saved = true;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e->getCode() === '23000') {
                $errors['general'] = 'Не удалось оформить продажу: автомобиль уже продан или номер договора занят.';
            } else {
                $errors['general'] = 'Не удалось оформить продажу. Попробуйте ещё раз.';
            }
        }

        if ($saved) {
            log_action('sale.create', 'sales', $saleId);
            flash('success', 'Продажа оформлена. Автомобиль отмечен как проданный.');
            redirect(app_base() . 'manager/sales.php');
        }
    }
}

$selectedCar = null;
foreach ($availableCars as $item) {
    if ((int) $item['id'] === (int) $values['car_id']) {
        $selectedCar = $item;
        break;
    }
}

$fmtMoney = static fn ($value): string => number_format((float) $value, 0, ',', ' ') . ' Br';

?>
<!DOCTYPE html>
<html lang="<?= current_lang() ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Оформление продажи — VolvoCarsBy</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="../assets/css/custom-select.css">
</head>

<body class="admin-body">

    <?php $base = '../'; require __DIR__ . '/../includes/admin_header.php'; ?>

    <main class="admin-main">

        <div class="admin-page-head">
            <div>
                <h1 class="admin-title">Оформление <span>· новая продажа</span></h1>
                <p class="admin-subtitle">Автомобиль из наличия, клиент и условия сделки</p>
            </div>
            <a class="a-btn a-btn-ghost" href="sales.php">← К списку продаж</a>
        </div>

        <?php if ($availableCars === [] || $clients === []): ?>
            <section class="panel">
                <div class="empty">
                    <?php if ($availableCars === []): ?>
                        Нет доступных автомобилей для продажи.
                    <?php endif; ?>
                    <?php if ($clients === []): ?>
                        Нет зарегистрированных клиентов.
                    <?php endif; ?>
                    <a href="sales.php">Вернуться к продажам</a>
                </div>
            </section>
        <?php else: ?>

            <div class="a-form-grid">
                <form class="a-form-card" id="saleForm" method="post" action="sale_form.php">
                    <?= csrf_field() ?>

                    <?php if (isset($errors['general'])): ?>
                        <div class="a-alert a-alert-error"><?= e($errors['general']) ?></div>
                    <?php elseif ($errors !== []): ?>
                        <div class="a-alert a-alert-error">Проверьте выделенные поля.</div>
                    <?php endif; ?>

                    <section class="a-form-section">
                        <h2>Автомобиль и клиент</h2>

                        <div class="a-field">
                            <label for="car_id">Автомобиль</label>
                            <select id="car_id" name="car_id" class="a-select" required>
                                <option value="">— Выберите автомобиль —</option>
                                <?php foreach ($availableCars as $car): ?>
                                    <option value="<?= (int) $car['id'] ?>"
                                            data-model="<?= e($car['model_name']) ?>"
                                            data-year="<?= e((string) $car['year']) ?>"
                                            data-price-raw="<?= e(number_format((float) $car['price'], 0, '', '')) ?>"
                                            data-price-text="<?= e($fmtMoney($car['price'])) ?>"
                                            data-image="<?= e($imgUrl($car['main_image'])) ?>"
                                            data-vin="<?= e($car['vin']) ?>"
                                            <?= (int) $values['car_id'] === (int) $car['id'] ? 'selected' : '' ?>>
                                        Volvo <?= e($car['model_name']) ?>, <?= e((string) $car['year']) ?> — <?= e($fmtMoney($car['price'])) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (isset($errors['car_id'])): ?>
                                <span class="a-field-error"><?= e($errors['car_id']) ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="a-field">
                            <label for="client_id">Клиент</label>
                            <select id="client_id" name="client_id" class="a-select" required>
                                <option value="">— Выберите клиента —</option>
                                <?php foreach ($clients as $client): ?>
                                    <option value="<?= (int) $client['id'] ?>"
                                            <?= (int) $values['client_id'] === (int) $client['id'] ? 'selected' : '' ?>>
                                        <?= i18n_skip($client['name']) ?> (<?= e($client['email']) ?>)<?= (int) $client['is_active'] === 1 ? '' : ' — заблокирован' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (isset($errors['client_id'])): ?>
                                <span class="a-field-error"><?= e($errors['client_id']) ?></span>
                            <?php endif; ?>
                        </div>
                    </section>

                    <section class="a-form-section">
                        <h2>Условия сделки</h2>

                        <div class="a-form-row">
                            <div class="a-field">
                                <label for="price">Цена продажи, Br</label>
                                <input type="text" id="price" name="price" class="a-input" inputmode="decimal"
                                       value="<?= e((string) $values['price']) ?>"
                                       placeholder="Подставится из карточки авто">
                                <?php if (isset($errors['price'])): ?>
                                    <span class="a-field-error"><?= e($errors['price']) ?></span>
                                <?php else: ?>
                                    <span class="a-field-hint">Можно изменить цену сделки (скидка и т.п.).</span>
                                <?php endif; ?>
                            </div>
                            <div class="a-field">
                                <label for="payment_type">Способ оплаты</label>
                                <select id="payment_type" name="payment_type" class="a-select">
                                    <?php foreach ($paymentLabels as $val => $label): ?>
                                        <option value="<?= e($val) ?>" <?= $values['payment_type'] === $val ? 'selected' : '' ?>>
                                            <?= e($label) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['payment_type'])): ?>
                                    <span class="a-field-error"><?= e($errors['payment_type']) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="a-field">
                            <label for="contract_number">Номер договора</label>
                            <input type="text" id="contract_number" name="contract_number" class="a-input" maxlength="50"
                                   value="<?= e((string) $values['contract_number']) ?>">
                            <?php if (isset($errors['contract_number'])): ?>
                                <span class="a-field-error"><?= e($errors['contract_number']) ?></span>
                            <?php else: ?>
                                <span class="a-field-hint">Должен быть уникальным; предложенный номер можно изменить.</span>
                            <?php endif; ?>
                        </div>

                        <div class="a-field">
                            <label for="comment">Комментарий</label>
                            <textarea id="comment" name="comment" class="a-textarea" rows="3"><?= e((string) $values['comment']) ?></textarea>
                        </div>
                    </section>

                    <div class="a-form-actions">
                        <a class="a-btn a-btn-ghost" href="sales.php">Отмена</a>
                        <button type="submit" class="a-btn a-btn-primary">Оформить продажу</button>
                    </div>
                </form>

                <aside class="a-side">
                    <div class="a-preview" id="salePreview" <?= $selectedCar === null ? 'hidden' : '' ?>>
                        <div class="a-preview-media">
                            <img id="salePreviewImage"
                                 src="<?= $selectedCar !== null ? e($imgUrl($selectedCar['main_image'])) : '' ?>"
                                 alt="">
                        </div>
                        <div class="a-preview-body">
                            <span class="a-preview-label">Выбранный автомобиль</span>
                            <strong class="a-preview-name" id="salePreviewName">
                                <?= $selectedCar !== null ? 'Volvo ' . e($selectedCar['model_name']) : '' ?>
                            </strong>
                            <span class="a-preview-meta" id="salePreviewMeta">
                                <?= $selectedCar !== null ? e((string) $selectedCar['year']) . ' · ' . e($fmtMoney($selectedCar['price'])) : '' ?>
                            </span>
                            <span class="a-preview-meta" id="salePreviewVin">
                                <?= $selectedCar !== null ? 'VIN: ' . e($selectedCar['vin']) : '' ?>
                            </span>
                        </div>
                    </div>

                    <div class="a-preview-empty" id="salePreviewEmpty" <?= $selectedCar !== null ? 'hidden' : '' ?>>
                        Выберите автомобиль — здесь появятся фото, цена и VIN.
                    </div>

                    <div class="a-note">
                        <h3>Важно</h3>
                        <p>После оформления автомобиль получит статус <strong>«Продан»</strong> и исчезнет из доступных для продажи.</p>
                        <p>Продажа автоматически появится в истории клиента и в выручке.</p>
                        <p>Номер договора должен быть уникальным.</p>
                    </div>
                </aside>
            </div>

            <script>
                (function () {
                    var carSelect = document.getElementById('car_id');
                    if (!carSelect) {
                        return;
                    }

                    var priceInput = document.getElementById('price');
                    var preview = document.getElementById('salePreview');
                    var previewEmpty = document.getElementById('salePreviewEmpty');
                    var previewImage = document.getElementById('salePreviewImage');
                    var previewName = document.getElementById('salePreviewName');
                    var previewMeta = document.getElementById('salePreviewMeta');
                    var previewVin = document.getElementById('salePreviewVin');

                    function updatePreview(applyPrice) {
                        var option = carSelect.options[carSelect.selectedIndex];

                        if (!option || option.value === '') {
                            preview.hidden = true;
                            previewEmpty.hidden = false;
                            return;
                        }

                        preview.hidden = false;
                        previewEmpty.hidden = true;

                        previewImage.src = option.dataset.image || '';
                        previewName.textContent = 'Volvo ' + (option.dataset.model || '');
                        previewMeta.textContent = (option.dataset.year || '') + ' · ' + (option.dataset.priceText || '');
                        previewVin.textContent = 'VIN: ' + (option.dataset.vin || '');

                        if (applyPrice && priceInput) {
                            priceInput.value = option.dataset.priceRaw || '';
                        }
                    }

                    carSelect.addEventListener('change', function () {
                        updatePreview(true);
                    });

                    updatePreview(false);
                })();
            </script>

        <?php endif; ?>

    </main>

    <script src="../assets/js/custom-select.js"></script>

</body>

</html>
