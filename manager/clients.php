<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/functions.php';

require_manager();

$pdo = db();

/* ---------- Фильтры и сортировка ---------- */
$q            = trim((string) ($_GET['search'] ?? ''));
$statusFilter = (string) ($_GET['status'] ?? '');
$sortParam    = (string) ($_GET['sort'] ?? 'created_desc');

if (mb_strlen($q) > 100) {
    $q = mb_substr($q, 0, 100);
}
if (!in_array($statusFilter, ['0', '1'], true)) {
    $statusFilter = '';
}

$sortOptions = [
    'created_desc' => 'Новые сначала',
    'created_asc'  => 'Старые сначала',
    'name_asc'     => 'Имя: А–Я',
    'name_desc'    => 'Имя: Я–А',
    'spent_desc'   => 'Покупки: больше',
    'spent_asc'    => 'Покупки: меньше',
];

$sortMap = [
    'created_desc' => 'u.created_at DESC, u.id DESC',
    'created_asc'  => 'u.created_at ASC, u.id ASC',
    'name_asc'     => 'u.name ASC',
    'name_desc'    => 'u.name DESC',
    'spent_desc'   => 'total_spent DESC, u.name ASC',
    'spent_asc'    => 'total_spent ASC, u.name ASC',
];
if (!isset($sortMap[$sortParam])) {
    $sortParam = 'created_desc';
}
$orderSql = $sortMap[$sortParam];

$flashSuccess = flash('success');
$flashError   = flash('error');

/* ---------- Блокировка / разблокировка клиента ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_active') {
    csrf_check();

    $targetId = (int) ($_POST['user_id'] ?? 0);

    $backParams = array_filter([
        'search' => $q,
        'status' => $statusFilter,
        'sort'   => $sortParam,
    ], static fn ($value): bool => $value !== '' && $value !== null);
    $backUrl = app_base() . 'manager/clients.php'
        . ($backParams !== [] ? '?' . http_build_query($backParams) : '');

    if ($targetId <= 0) {
        flash('error', 'Клиент не найден.');
        redirect($backUrl);
    }

    $stmt = $pdo->prepare("SELECT id, is_active FROM users WHERE id = ? AND role = 'client' LIMIT 1");
    $stmt->execute([$targetId]);
    $target = $stmt->fetch();

    if (!$target) {
        flash('error', 'Клиент не найден.');
        redirect($backUrl);
    }

    $newActive = (int) $target['is_active'] === 1 ? 0 : 1;

    $stmt = $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?');
    $stmt->execute([$newActive, $targetId]);

    log_action($newActive === 1 ? 'user.unblock' : 'user.block', 'users', $targetId);
    flash('success', $newActive === 1 ? 'Клиент разблокирован.' : 'Клиент заблокирован.');
    redirect($backUrl);
}

/* ---------- Выборка клиентов ---------- */
$where  = ["u.role = 'client'"];
$params = [];

if ($q !== '') {
    $like = '%' . addcslashes($q, "\\%_") . '%';
    $where[]  = '(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($statusFilter !== '') {
    $where[]  = 'u.is_active = ?';
    $params[] = (int) $statusFilter;
}

$sql = 'SELECT u.id, u.name, u.email, u.phone, u.is_active, u.created_at,
               (SELECT COUNT(*) FROM test_drives td WHERE td.user_id = u.id) AS test_drives_count,
               (SELECT COUNT(*) FROM bookings b WHERE b.user_id = u.id) AS bookings_count,
               (SELECT COUNT(*) FROM sales s WHERE s.client_id = u.id) AS purchases_count,
               (SELECT COALESCE(SUM(s.price), 0) FROM sales s WHERE s.client_id = u.id) AS total_spent
          FROM users u
         WHERE ' . implode(' AND ', $where) . '
      ORDER BY ' . $orderSql;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$clients = $stmt->fetchAll();

$isFiltered = ($q !== '' || $statusFilter !== '');

$fmtMoney = static fn ($value): string => number_format((float) $value, 0, ',', ' ') . ' Br';
$fmtDate  = static fn (?string $dt): string => $dt ? date('d.m.Y', strtotime($dt)) : '—';

$backQuery = http_build_query(array_filter([
    'search' => $q,
    'status' => $statusFilter,
    'sort'   => $sortParam,
], static fn ($value): bool => $value !== '' && $value !== null));
$formAction = 'clients.php' . ($backQuery !== '' ? '?' . $backQuery : '');

?>
<!DOCTYPE html>
<html lang="<?= current_lang() ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Клиенты — VolvoCarsBy</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="../assets/css/custom-select.css">
</head>

<body class="admin-body">

    <?php $base = '../'; require __DIR__ . '/../includes/admin_header.php'; ?>

    <main class="admin-main">

        <div class="admin-page-head">
            <div>
                <h1 class="admin-title">Клиенты <span>· база клиентов</span></h1>
                <p class="admin-subtitle"><?= $isFiltered ? 'Найдено' : 'Всего' ?>: <?= count($clients) ?></p>
            </div>
            <div class="admin-date"><?= date('d.m.Y, H:i') ?></div>
        </div>

        <?php if ($flashSuccess !== null): ?>
            <div class="a-alert a-alert-success"><?= e($flashSuccess) ?></div>
        <?php endif; ?>

        <?php if ($flashError !== null): ?>
            <div class="a-alert a-alert-error"><?= e($flashError) ?></div>
        <?php endif; ?>

        <form class="panel users-toolbar-panel" method="get" action="clients.php">
            <div class="panel-body">
                <div class="users-toolbar">
                    <div class="a-field">
                        <label for="search">Поиск</label>
                        <input type="text" id="search" name="search" class="a-input" maxlength="100"
                               value="<?= e($q) ?>" placeholder="Имя, email или телефон">
                    </div>
                    <div class="a-field">
                        <label for="status">Статус</label>
                        <select id="status" name="status" class="a-select">
                            <option value="">Все</option>
                            <option value="1" <?= $statusFilter === '1' ? 'selected' : '' ?>>Активные</option>
                            <option value="0" <?= $statusFilter === '0' ? 'selected' : '' ?>>Заблокированные</option>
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
                        <a class="a-btn a-btn-ghost" href="clients.php">Сбросить</a>
                    </div>
                </div>
            </div>
        </form>

        <?php if ($clients !== []): ?>
            <div class="panel">
                <div style="overflow-x:auto">
                    <table class="a-table clients-table">
                        <colgroup>
                            <col style="width: 14%">
                            <col style="width: 20%">
                            <col style="width: 10%">
                            <col style="width: 7%">
                            <col style="width: 7%">
                            <col style="width: 11%">
                            <col style="width: 11%">
                            <col style="width: 20%">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Клиент</th>
                                <th>Контакты</th>
                                <th>Регистрация</th>
                                <th class="count-cell">Заявки</th>
                                <th class="count-cell">Брони</th>
                                <th>Покупки</th>
                                <th>Статус</th>
                                <th>Действия</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($clients as $client): ?>
                                <?php
                                $isActive = (int) $client['is_active'] === 1;
                                $clientId = (int) $client['id'];
                                ?>
                                <tr>
                                    <td>
                                        <a class="client-link" href="client.php?id=<?= $clientId ?>">
                                            <?= i18n_skip($client['name']) ?>
                                        </a>
                                    </td>
                                    <td>
                                        <span class="a-strong"><?= e($client['email']) ?></span>
                                        <span class="cell-sub"><?= !empty($client['phone']) ? e($client['phone']) : '—' ?></span>
                                    </td>
                                    <td class="a-muted a-mono"><?= e($fmtDate($client['created_at'])) ?></td>
                                    <td class="count-cell a-mono"><?= (int) $client['test_drives_count'] ?></td>
                                    <td class="count-cell a-mono"><?= (int) $client['bookings_count'] ?></td>
                                    <td>
                                        <span class="a-mono"><?= (int) $client['purchases_count'] ?></span>
                                        <span class="cell-sub"><?= e($fmtMoney($client['total_spent'])) ?></span>
                                    </td>
                                    <td>
                                        <?php if ($isActive): ?>
                                            <span class="pill pill-confirmed">Активен</span>
                                        <?php else: ?>
                                            <span class="pill pill-canceled">Заблокирован</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="lead-actions">
                                            <a class="a-btn a-btn-ghost a-btn-sm" href="client.php?id=<?= $clientId ?>">
                                                Подробнее
                                            </a>
                                            <form method="post" action="<?= e($formAction) ?>">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="toggle_active">
                                                <input type="hidden" name="user_id" value="<?= $clientId ?>">
                                                <button type="submit" class="a-btn a-btn-sm <?= $isActive ? 'a-btn-danger' : 'a-btn-ghost' ?>">
                                                    <?= $isActive ? 'Заблокировать' : 'Разблокировать' ?>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php else: ?>
            <section class="panel">
                <div class="empty">
                    Клиенты не найдены.
                    <?php if ($isFiltered): ?>
                        <a href="clients.php">Сбросить фильтры</a>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

    </main>

    <script src="../assets/js/custom-select.js"></script>

</body>

</html>
