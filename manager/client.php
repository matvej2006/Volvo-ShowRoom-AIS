<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/functions.php';

require_manager();

$pdo = db();

$clientId = (int) ($_GET['id'] ?? 0);
if ($clientId <= 0) {
    flash('error', 'Клиент не найден.');
    redirect(app_base() . 'manager/clients.php');
}

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'client' LIMIT 1");
$stmt->execute([$clientId]);
$client = $stmt->fetch();

if (!$client) {
    flash('error', 'Клиент не найден.');
    redirect(app_base() . 'manager/clients.php');
}

$stmt = $pdo->prepare(
    'SELECT td.id, td.preferred_date, td.status, td.comment, td.created_at,
            m.name AS model_name, c.year
       FROM test_drives td
       JOIN cars c ON c.id = td.car_id
       JOIN car_models m ON m.id = c.model_id
      WHERE td.user_id = ?
   ORDER BY td.created_at DESC'
);
$stmt->execute([$clientId]);
$testDrives = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT b.id, b.status, b.expires_at, b.created_at,
            m.name AS model_name, c.year, c.price
       FROM bookings b
       JOIN cars c ON c.id = b.car_id
       JOIN car_models m ON m.id = c.model_id
      WHERE b.user_id = ?
   ORDER BY b.created_at DESC'
);
$stmt->execute([$clientId]);
$bookings = $stmt->fetchAll();

$stmt = $pdo->prepare(
    'SELECT s.id, s.contract_number, s.price, s.payment_type, s.sold_at,
            m.name AS model_name, c.year
       FROM sales s
       JOIN cars c ON c.id = s.car_id
       JOIN car_models m ON m.id = c.model_id
      WHERE s.client_id = ?
   ORDER BY s.sold_at DESC'
);
$stmt->execute([$clientId]);
$sales = $stmt->fetchAll();

$totalSpent = 0.0;
foreach ($sales as $sale) {
    $totalSpent += (float) $sale['price'];
}

$words = preg_split('/\s+/u', trim((string) $client['name']), -1, PREG_SPLIT_NO_EMPTY) ?: [];
$initials = '';
foreach (array_slice($words, 0, 2) as $word) {
    $initials .= mb_strtoupper(mb_substr($word, 0, 1));
}
if ($initials === '') {
    $initials = '?';
}

$testDriveStatuses = [
    'new'         => ['Ожидание', 'pill-new'],
    'in_progress' => ['Одобрен', 'pill-progress'],
    'done'        => ['Пройден', 'pill-done'],
    'canceled'    => ['Отменён', 'pill-canceled'],
];
$bookingStatuses = [
    'new'       => ['Новая', 'pill-new'],
    'confirmed' => ['Подтверждена', 'pill-confirmed'],
    'canceled'  => ['Отменена', 'pill-canceled'],
    'expired'   => ['Истекла', 'pill-canceled'],
];
$paymentLabels = [
    'cash'    => 'Наличные',
    'credit'  => 'Кредит',
    'leasing' => 'Лизинг',
    'card'    => 'Карта',
];

$fmtMoney = static fn ($value): string => number_format((float) $value, 0, ',', ' ') . ' Br';
$fmtDate  = static fn (?string $dt): string => $dt ? date('d.m.Y H:i', strtotime($dt)) : '—';
$isActive = (int) $client['is_active'] === 1;

?>
<!DOCTYPE html>
<html lang="<?= current_lang() ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Клиент — VolvoCarsBy</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>

<body class="admin-body">

    <?php $base = '../'; require __DIR__ . '/../includes/admin_header.php'; ?>

    <main class="admin-main">

        <div class="admin-page-head">
            <div>
                <h1 class="admin-title">Клиент <span>· <?= i18n_skip($client['name']) ?></span></h1>
                <p class="admin-subtitle"><?= e($client['email']) ?></p>
            </div>
            <a class="a-btn a-btn-ghost" href="clients.php">← К списку клиентов</a>
        </div>

        <section class="kpi-grid">
            <div class="kpi">
                <div class="kpi-label">Тест-драйвы</div>
                <div class="kpi-value"><?= count($testDrives) ?></div>
                <div class="kpi-sub">всего заявок</div>
            </div>
            <div class="kpi">
                <div class="kpi-label">Брони</div>
                <div class="kpi-value"><?= count($bookings) ?></div>
                <div class="kpi-sub">всего броней</div>
            </div>
            <div class="kpi">
                <div class="kpi-label">Покупки</div>
                <div class="kpi-value"><?= count($sales) ?></div>
                <div class="kpi-sub">автомобилей</div>
            </div>
            <div class="kpi is-accent">
                <div class="kpi-label">Потрачено</div>
                <div class="kpi-value"><?= e($fmtMoney($totalSpent)) ?></div>
                <div class="kpi-sub">по договорам</div>
            </div>
        </section>

        <div class="a-form-grid">
            <div class="client-panels">

                <section class="panel">
                    <div class="panel-head">
                        <h2>Тест-драйвы</h2>
                        <span class="panel-badge"><?= count($testDrives) ?></span>
                    </div>
                    <?php if ($testDrives !== []): ?>
                        <div style="overflow-x:auto">
                            <table class="a-table">
                                <thead>
                                    <tr>
                                        <th>Автомобиль</th>
                                        <th>Дата визита</th>
                                        <th>Комментарий</th>
                                        <th>Статус</th>
                                        <th>Создана</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($testDrives as $td): ?>
                                        <?php [$tdText, $tdClass] = $testDriveStatuses[$td['status']] ?? [$td['status'], 'pill-canceled']; ?>
                                        <tr>
                                            <td class="a-strong">Volvo <?= e($td['model_name']) ?>, <?= e((string) $td['year']) ?></td>
                                            <td><?= e($fmtDate($td['preferred_date'])) ?></td>
                                            <td>
                                                <div class="lead-comment">
                                                    <?= !empty($td['comment']) ? i18n_skip($td['comment']) : '<span class="a-muted">—</span>' ?>
                                                </div>
                                            </td>
                                            <td><span class="pill <?= $tdClass ?>"><?= e($tdText) ?></span></td>
                                            <td class="a-muted a-mono"><?= e($fmtDate($td['created_at'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty">Тест-драйвов нет</div>
                    <?php endif; ?>
                </section>

                <section class="panel">
                    <div class="panel-head">
                        <h2>Бронирования</h2>
                        <span class="panel-badge"><?= count($bookings) ?></span>
                    </div>
                    <?php if ($bookings !== []): ?>
                        <div style="overflow-x:auto">
                            <table class="a-table">
                                <thead>
                                    <tr>
                                        <th>Автомобиль</th>
                                        <th>Стоимость</th>
                                        <th>Статус</th>
                                        <th>Действует до</th>
                                        <th>Создана</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($bookings as $booking): ?>
                                        <?php [$bText, $bClass] = $bookingStatuses[$booking['status']] ?? [$booking['status'], 'pill-canceled']; ?>
                                        <tr>
                                            <td class="a-strong">Volvo <?= e($booking['model_name']) ?>, <?= e((string) $booking['year']) ?></td>
                                            <td class="a-mono"><?= e($fmtMoney($booking['price'])) ?></td>
                                            <td><span class="pill <?= $bClass ?>"><?= e($bText) ?></span></td>
                                            <td class="a-muted"><?= e($fmtDate($booking['expires_at'])) ?></td>
                                            <td class="a-muted a-mono"><?= e($fmtDate($booking['created_at'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty">Броней нет</div>
                    <?php endif; ?>
                </section>

                <section class="panel">
                    <div class="panel-head">
                        <h2>История покупок</h2>
                        <span class="panel-badge"><?= count($sales) ?></span>
                    </div>
                    <?php if ($sales !== []): ?>
                        <div style="overflow-x:auto">
                            <table class="a-table">
                                <thead>
                                    <tr>
                                        <th>Автомобиль</th>
                                        <th>Договор</th>
                                        <th>Стоимость</th>
                                        <th>Оплата</th>
                                        <th>Дата</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($sales as $sale): ?>
                                        <tr>
                                            <td class="a-strong">Volvo <?= e($sale['model_name']) ?>, <?= e((string) $sale['year']) ?></td>
                                            <td class="a-mono"><?= e($sale['contract_number']) ?></td>
                                            <td class="a-mono"><?= e($fmtMoney($sale['price'])) ?></td>
                                            <td class="a-muted"><?= e($paymentLabels[$sale['payment_type']] ?? $sale['payment_type']) ?></td>
                                            <td class="a-muted a-mono"><?= e($fmtDate($sale['sold_at'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty">Покупок нет</div>
                    <?php endif; ?>
                </section>

            </div>

            <aside class="a-side">
                <div class="a-user-preview">
                    <div class="a-user-avatar"><?= e($initials) ?></div>
                    <div class="a-user-preview-name"><?= i18n_skip($client['name']) ?></div>
                    <div class="a-user-preview-pills">
                        <span class="pill pill-confirmed">Клиент</span>
                        <?php if ($isActive): ?>
                            <span class="pill pill-confirmed">Активен</span>
                        <?php else: ?>
                            <span class="pill pill-canceled">Заблокирован</span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="a-note">
                    <h3>Контакты</h3>
                    <p><strong>Email:</strong> <?= e($client['email']) ?></p>
                    <p><strong>Телефон:</strong> <?= !empty($client['phone']) ? e($client['phone']) : '—' ?></p>
                    <p><strong>Регистрация:</strong> <?= e($fmtDate($client['created_at'])) ?></p>
                    <p><a href="clients.php">← Все клиенты</a></p>
                </div>
            </aside>
        </div>

    </main>

</body>

</html>
