<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/functions.php';

require_manager();

$pdo = db();

$paymentLabels = [
    'cash'    => 'Наличные',
    'credit'  => 'Кредит',
    'leasing' => 'Лизинг',
    'card'    => 'Карта',
];

/* ---------- Фильтры и сортировка ---------- */
$q             = trim((string) ($_GET['search'] ?? ''));
$paymentFilter = (string) ($_GET['payment'] ?? '');
$sortParam     = (string) ($_GET['sort'] ?? 'sold_desc');

if (mb_strlen($q) > 100) {
    $q = mb_substr($q, 0, 100);
}
if (!isset($paymentLabels[$paymentFilter])) {
    $paymentFilter = '';
}

$sortOptions = [
    'sold_desc'  => 'Новые сначала',
    'sold_asc'   => 'Старые сначала',
    'price_desc' => 'Сумма: больше',
    'price_asc'  => 'Сумма: меньше',
];
$sortMap = [
    'sold_desc'  => 's.sold_at DESC, s.id DESC',
    'sold_asc'   => 's.sold_at ASC, s.id ASC',
    'price_desc' => 's.price DESC, s.sold_at DESC',
    'price_asc'  => 's.price ASC, s.sold_at ASC',
];
if (!isset($sortMap[$sortParam])) {
    $sortParam = 'sold_desc';
}
$orderSql = $sortMap[$sortParam];

$flashSuccess = flash('success');
$flashError   = flash('error');

/* ---------- Выборка продаж ---------- */
$where  = [];
$params = [];

if ($q !== '') {
    $like = '%' . addcslashes($q, "\\%_") . '%';
    $where[]  = '(s.contract_number LIKE ? OR cl.name LIKE ? OR cl.email LIKE ? OR m.name LIKE ? OR c.vin LIKE ?)';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($paymentFilter !== '') {
    $where[]  = 's.payment_type = ?';
    $params[] = $paymentFilter;
}

$sql = 'SELECT s.id, s.contract_number, s.price, s.payment_type, s.sold_at, s.comment,
               c.id AS car_id, c.vin, c.year, m.name AS model_name,
               cl.id AS client_id, cl.name AS client_name, cl.email AS client_email,
               mg.name AS manager_name
          FROM sales s
          JOIN cars c       ON c.id = s.car_id
          JOIN car_models m ON m.id = c.model_id
          JOIN users cl     ON cl.id = s.client_id
          JOIN users mg     ON mg.id = s.manager_id';
if ($where !== []) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY ' . $orderSql;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$sales = $stmt->fetchAll();

$totalSales   = count($sales);
$totalRevenue = 0.0;
foreach ($sales as $sale) {
    $totalRevenue += (float) $sale['price'];
}
$monthStart  = strtotime(date('Y-m-01 00:00:00'));
$monthSales  = 0;
foreach ($sales as $sale) {
    if (strtotime((string) $sale['sold_at']) >= $monthStart) {
        $monthSales++;
    }
}
$avgSale = $totalSales > 0 ? $totalRevenue / $totalSales : 0.0;

$isFiltered = ($q !== '' || $paymentFilter !== '');

$fmtMoney = static fn ($value): string => number_format((float) $value, 0, ',', ' ') . ' Br';
$fmtDate  = static fn (?string $dt): string => $dt ? date('d.m.Y H:i', strtotime($dt)) : '—';

?>
<!DOCTYPE html>
<html lang="<?= current_lang() ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Продажи — VolvoCarsBy</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="../assets/css/custom-select.css">
</head>

<body class="admin-body">

    <?php $base = '../'; require __DIR__ . '/../includes/admin_header.php'; ?>

    <main class="admin-main">

        <div class="admin-page-head">
            <div>
                <h1 class="admin-title">Продажи <span>· оформленные сделки</span></h1>
                <p class="admin-subtitle"><?= $isFiltered ? 'Найдено' : 'Всего' ?>: <?= $totalSales ?></p>
            </div>
            <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
                <a class="a-btn a-btn-primary" href="sale_form.php">+ Оформить продажу</a>
                <div class="admin-date"><?= date('d.m.Y, H:i') ?></div>
            </div>
        </div>

        <?php if ($flashSuccess !== null): ?>
            <div class="a-alert a-alert-success"><?= e($flashSuccess) ?></div>
        <?php endif; ?>

        <?php if ($flashError !== null): ?>
            <div class="a-alert a-alert-error"><?= e($flashError) ?></div>
        <?php endif; ?>

        <section class="kpi-grid">
            <div class="kpi">
                <div class="kpi-label">Продаж всего</div>
                <div class="kpi-value"><?= $totalSales ?></div>
                <div class="kpi-sub">по текущей выборке</div>
            </div>
            <div class="kpi is-accent">
                <div class="kpi-label">Выручка</div>
                <div class="kpi-value"><?= e($fmtMoney($totalRevenue)) ?></div>
                <div class="kpi-sub">сумма по договорам</div>
            </div>
            <div class="kpi">
                <div class="kpi-label">За месяц</div>
                <div class="kpi-value"><?= $monthSales ?></div>
                <div class="kpi-sub">с начала месяца</div>
            </div>
            <div class="kpi">
                <div class="kpi-label">Средний чек</div>
                <div class="kpi-value"><?= e($fmtMoney($avgSale)) ?></div>
                <div class="kpi-sub">на одну продажу</div>
            </div>
        </section>

        <form class="panel users-toolbar-panel" method="get" action="sales.php">
            <div class="panel-body">
                <div class="users-toolbar">
                    <div class="a-field">
                        <label for="search">Поиск</label>
                        <input type="text" id="search" name="search" class="a-input" maxlength="100"
                               value="<?= e($q) ?>" placeholder="Договор, клиент, модель или VIN">
                    </div>
                    <div class="a-field">
                        <label for="payment">Оплата</label>
                        <select id="payment" name="payment" class="a-select">
                            <option value="">Все способы</option>
                            <?php foreach ($paymentLabels as $val => $label): ?>
                                <option value="<?= e($val) ?>" <?= $paymentFilter === $val ? 'selected' : '' ?>>
                                    <?= e($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="a-field">
                        <label for="sort">Сортировка</label>
                        <select id="sort" name="sort" class="a-select">
                            <?php foreach ($sortOptions as $val => $label): ?>
                                <option value="<?= e($val) ?>" <?= $sortParam === $val ? 'selected' : '' ?>>
                                    <?= e($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="users-toolbar-actions">
                        <button type="submit" class="a-btn a-btn-primary">Найти</button>
                        <a class="a-btn a-btn-ghost" href="sales.php">Сбросить</a>
                    </div>
                </div>
            </div>
        </form>

        <?php if ($sales !== []): ?>
            <div class="panel">
                <div style="overflow-x:auto">
                    <table class="a-table sales-table">
                        <colgroup>
                            <col style="width: 13%">
                            <col style="width: 22%">
                            <col style="width: 18%">
                            <col style="width: 14%">
                            <col style="width: 12%">
                            <col style="width: 10%">
                            <col style="width: 11%">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Договор</th>
                                <th>Автомобиль</th>
                                <th>Клиент</th>
                                <th>Менеджер</th>
                                <th>Стоимость</th>
                                <th>Оплата</th>
                                <th>Дата</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sales as $sale): ?>
                                <tr>
                                    <td class="a-mono"><?= e($sale['contract_number']) ?></td>
                                    <td>
                                        <a class="client-link" href="../car.php?id=<?= (int) $sale['car_id'] ?>">
                                            Volvo <?= e($sale['model_name']) ?>, <?= e((string) $sale['year']) ?>
                                        </a>
                                        <span class="cell-sub">VIN: <?= e($sale['vin']) ?></span>
                                    </td>
                                    <td>
                                        <a class="client-link" href="client.php?id=<?= (int) $sale['client_id'] ?>">
                                            <?= i18n_skip($sale['client_name']) ?>
                                        </a>
                                        <span class="cell-sub"><?= e($sale['client_email']) ?></span>
                                    </td>
                                    <td><?= i18n_skip($sale['manager_name']) ?></td>
                                    <td class="a-mono a-strong"><?= e($fmtMoney($sale['price'])) ?></td>
                                    <td><?= e($paymentLabels[$sale['payment_type']] ?? $sale['payment_type']) ?></td>
                                    <td class="a-muted a-mono"><?= e($fmtDate($sale['sold_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php else: ?>
            <section class="panel">
                <div class="empty">
                    Продаж не найдено.
                    <?php if ($isFiltered): ?>
                        <a href="sales.php">Сбросить фильтры</a>
                    <?php else: ?>
                        <a href="sale_form.php">Оформить первую продажу</a>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

    </main>

    <script src="../assets/js/custom-select.js"></script>

</body>

</html>
