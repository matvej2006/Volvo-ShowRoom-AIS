<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/functions.php';

require_manager();

$pdo = db();

$statusLabels = [
    'new'         => ['Ожидание', 'pill-new'],
    'in_progress' => ['Одобрен', 'pill-progress'],
    'done'        => ['Пройден', 'pill-done'],
    'canceled'    => ['Отменён', 'pill-canceled'],
];

/* ---------- Фильтры ---------- */
$q = trim((string) ($_GET['search'] ?? ''));
$statusFilter = (string) ($_GET['status'] ?? '');

if (mb_strlen($q) > 100) {
    $q = mb_substr($q, 0, 100);
}
if (!isset($statusLabels[$statusFilter])) {
    $statusFilter = '';
}

$flashSuccess = flash('success');
$flashError   = flash('error');

/* ---------- Действия менеджера ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['approve', 'done', 'cancel'], true)) {
    csrf_check();

    $action = (string) $_POST['action'];
    $leadId = (int) ($_POST['id'] ?? 0);

    $backParams = array_filter([
        'search' => $q,
        'status' => $statusFilter,
    ], static fn ($value): bool => $value !== '' && $value !== null);
    $backUrl = app_base() . 'manager/leads.php'
        . ($backParams !== [] ? '?' . http_build_query($backParams) : '');

    if ($leadId <= 0) {
        flash('error', 'Заявка не найдена.');
        redirect($backUrl);
    }

    $stmt = $pdo->prepare('SELECT status FROM test_drives WHERE id = ? LIMIT 1');
    $stmt->execute([$leadId]);
    $current = $stmt->fetchColumn();

    if ($current === false) {
        flash('error', 'Заявка не найдена.');
        redirect($backUrl);
    }

    $newStatus = null;
    $message   = '';
    $logAction = '';

    if ($action === 'approve' && $current === 'new') {
        $newStatus = 'in_progress';
        $message   = 'Заявка одобрена.';
        $logAction = 'test_drive.approve';
    } elseif ($action === 'done' && in_array($current, ['new', 'in_progress'], true)) {
        $newStatus = 'done';
        $message   = 'Тест-драйв отмечен как пройденный.';
        $logAction = 'test_drive.done';
    } elseif ($action === 'cancel' && in_array($current, ['new', 'in_progress'], true)) {
        $newStatus = 'canceled';
        $message   = 'Заявка отменена.';
        $logAction = 'test_drive.cancel';
    }

    if ($newStatus === null) {
        flash('error', 'Это действие недоступно для текущего статуса.');
        redirect($backUrl);
    }

    $stmt = $pdo->prepare('UPDATE test_drives SET status = ? WHERE id = ?');
    $stmt->execute([$newStatus, $leadId]);

    log_action($logAction, 'test_drives', $leadId);
    flash('success', $message);
    redirect($backUrl);
}

/* ---------- Выборка заявок ---------- */
$where  = [];
$params = [];

if ($q !== '') {
    $like = '%' . addcslashes($q, "\\%_") . '%';
    $where[]  = '(u.name LIKE ? OR u.email LIKE ? OR m.name LIKE ?)';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($statusFilter !== '') {
    $where[]  = 'td.status = ?';
    $params[] = $statusFilter;
}

$sql = 'SELECT td.id, td.preferred_date, td.comment, td.status, td.created_at,
               u.name AS user_name, u.email AS user_email, u.phone AS user_phone,
               c.id AS car_id, c.vin, c.year, m.name AS model_name
          FROM test_drives td
          JOIN cars c ON c.id = td.car_id
          JOIN car_models m ON m.id = c.model_id
     LEFT JOIN users u ON u.id = td.user_id';
if ($where !== []) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY td.created_at DESC, td.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$leads = $stmt->fetchAll();

$isFiltered = ($q !== '' || $statusFilter !== '');

$fmtDate = static fn (?string $dt): string => $dt ? date('d.m.Y H:i', strtotime($dt)) : '—';

$backQuery = http_build_query(array_filter([
    'search' => $q,
    'status' => $statusFilter,
], static fn ($value): bool => $value !== '' && $value !== null));
$formAction = 'leads.php' . ($backQuery !== '' ? '?' . $backQuery : '');

?>
<!DOCTYPE html>
<html lang="<?= current_lang() ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Заявки на тест-драйв — VolvoCarsBy</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="../assets/css/custom-select.css">
</head>

<body class="admin-body">

    <?php $base = '../'; require __DIR__ . '/../includes/admin_header.php'; ?>

    <main class="admin-main admin-main-wide">

        <div class="admin-page-head">
            <div>
                <h1 class="admin-title">Заявки на тест-драйв <span>· управление</span></h1>
                <p class="admin-subtitle"><?= $isFiltered ? 'Найдено' : 'Всего' ?>: <?= count($leads) ?></p>
            </div>
            <div class="admin-date"><?= date('d.m.Y, H:i') ?></div>
        </div>

        <?php if ($flashSuccess !== null): ?>
            <div class="a-alert a-alert-success"><?= e($flashSuccess) ?></div>
        <?php endif; ?>

        <?php if ($flashError !== null): ?>
            <div class="a-alert a-alert-error"><?= e($flashError) ?></div>
        <?php endif; ?>

        <form class="panel users-toolbar-panel" method="get" action="leads.php">
            <div class="panel-body">
                <div class="users-toolbar">
                    <div class="a-field">
                        <label for="search">Поиск</label>
                        <input type="text" id="search" name="search" class="a-input" maxlength="100"
                               value="<?= e($q) ?>" placeholder="Клиент, email или модель">
                    </div>
                    <div class="a-field">
                        <label for="status">Статус</label>
                        <select id="status" name="status" class="a-select">
                            <option value="">Все статусы</option>
                            <?php foreach ($statusLabels as $val => $meta): ?>
                                <option value="<?= e($val) ?>" <?= $statusFilter === $val ? 'selected' : '' ?>>
                                    <?= e($meta[0]) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="users-toolbar-actions">
                        <button type="submit" class="a-btn a-btn-primary">Найти</button>
                        <a class="a-btn a-btn-ghost" href="leads.php">Сбросить</a>
                    </div>
                </div>
            </div>
        </form>

        <?php if ($leads !== []): ?>
            <div class="panel">
                <div style="overflow-x:auto">
                    <table class="a-table leads-table">
                        <colgroup>
                            <col style="width: 14%">
                            <col style="width: 15%">
                            <col style="width: 10%">
                            <col style="width: 43%">
                            <col style="width: 9%">
                            <col style="width: 9%">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Клиент</th>
                                <th>Автомобиль</th>
                                <th>Дата</th>
                                <th>Комментарий</th>
                                <th>Статус</th>
                                <th>Действия</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($leads as $lead): ?>
                                <?php [$statusText, $statusClass] = $statusLabels[$lead['status']] ?? [$lead['status'], 'pill-canceled']; ?>
                                <tr>
                                    <td>
                                        <span class="a-strong"><?= i18n_skip_or($lead['user_name'] ?? '', 'Гость') ?></span>
                                        <?php if (!empty($lead['user_email']) || !empty($lead['user_phone'])): ?>
                                            <span class="cell-sub">
                                                <?= e((string) ($lead['user_email'] ?? '')) ?><?= !empty($lead['user_phone']) ? ' · ' . e((string) $lead['user_phone']) : '' ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="a-strong">Volvo <?= e($lead['model_name']) ?>, <?= e((string) $lead['year']) ?></span>
                                        <span class="cell-sub">VIN: <?= e($lead['vin']) ?></span>
                                    </td>
                                    <td>
                                        <span class="a-strong"><?= e($fmtDate($lead['preferred_date'])) ?></span>
                                        <span class="cell-sub">Создана: <?= e($fmtDate($lead['created_at'])) ?></span>
                                    </td>
                                    <td>
                                        <div class="lead-comment">
                                            <?= !empty($lead['comment']) ? i18n_skip($lead['comment']) : '<span class="a-muted">—</span>' ?>
                                        </div>
                                    </td>
                                    <td><span class="pill <?= $statusClass ?>"><?= e($statusText) ?></span></td>
                                    <td>
                                        <div class="lead-actions">
                                            <?php if ($lead['status'] === 'new'): ?>
                                                <form method="post" action="<?= e($formAction) ?>">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="approve">
                                                    <input type="hidden" name="id" value="<?= (int) $lead['id'] ?>">
                                                    <button type="submit" class="a-btn a-btn-primary a-btn-sm">Одобрить</button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if (in_array($lead['status'], ['new', 'in_progress'], true)): ?>
                                                <form method="post" action="<?= e($formAction) ?>">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="done">
                                                    <input type="hidden" name="id" value="<?= (int) $lead['id'] ?>">
                                                    <button type="submit" class="a-btn a-btn-ghost a-btn-sm">Пройден</button>
                                                </form>

                                                <form method="post" action="<?= e($formAction) ?>">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="cancel">
                                                    <input type="hidden" name="id" value="<?= (int) $lead['id'] ?>">
                                                    <button type="submit" class="a-btn a-btn-danger a-btn-sm">Отменить</button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if (!in_array($lead['status'], ['new', 'in_progress'], true)): ?>
                                                <span class="a-muted">—</span>
                                            <?php endif; ?>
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
                    Заявок не найдено.
                    <?php if ($isFiltered): ?>
                        <a href="leads.php">Сбросить фильтры</a>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

    </main>

    <script src="../assets/js/custom-select.js"></script>

</body>

</html>
