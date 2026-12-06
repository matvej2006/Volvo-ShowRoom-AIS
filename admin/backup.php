<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/backup.php';

require_admin();

$pdo = db();

if (isset($_GET['download'])) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    set_time_limit(0);

    $database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    $sql      = db_backup_sql($pdo, $database);
    $filename = 'volvo-backup-' . date('Y-m-d-H-i-s') . '.sql';

    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($sql));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');

    echo $sql;
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $file   = $_FILES['backup'] ?? null;
    $errors = [];

    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $errors[] = 'Файл не выбран.';
    } elseif (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        $errors[] = 'Ошибка загрузки файла (код ' . (int) $file['error'] . ').';
    } elseif (($file['size'] ?? 0) <= 0) {
        $errors[] = 'Файл пустой.';
    } elseif (($file['size'] ?? 0) > BACKUP_MAX_UPLOAD) {
        $errors[] = 'Файл слишком большой. Максимум — 32 МБ.';
    } elseif (strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION)) !== 'sql') {
        $errors[] = 'Допустимы только .sql-файлы.';
    } elseif (!is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
        $errors[] = 'Не удалось прочитать загруженный файл.';
    } else {
        $sql = file_get_contents((string) $file['tmp_name']);

        if ($sql === false || trim($sql) === '') {
            $errors[] = 'Файл пустой.';
        } else {
            $result = db_restore_sql($pdo, $sql);

            if ($result['ok']) {
                flash('success', 'База данных восстановлена. Выполнено запросов: ' . (int) $result['executed'] . '.');
            } else {
                $message = 'Ошибка восстановления: ' . (string) ($result['error'] ?? 'неизвестная ошибка');
                if (!empty($result['statement'])) {
                    $message .= ' Запрос: ' . (string) $result['statement'];
                }
                flash('error', $message);
            }
        }
    }

    if ($errors !== []) {
        flash('error', implode(' ', $errors));
    }

    redirect('backup.php');
}

$flashSuccess = flash('success');
$flashError   = flash('error');

$database     = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
$tableCount   = count($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM));
$uploadLimit  = (string) ini_get('upload_max_filesize');
$postLimit    = (string) ini_get('post_max_size');

?>
<!DOCTYPE html>
<html lang="<?= current_lang() ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Резервная копия — VolvoCarsBy</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>

<body class="admin-body">

    <?php $base = '../'; require __DIR__ . '/../includes/admin_header.php'; ?>

    <main class="admin-main">

        <div class="admin-page-head">
            <div>
                <h1 class="admin-title">Резервная копия <span>· база данных</span></h1>
                <p class="admin-subtitle">Создание и восстановление резервной копии БД</p>
            </div>
            <a class="a-btn a-btn-ghost" href="index.php">← На дашборд</a>
        </div>

        <?php if ($flashSuccess !== null): ?>
            <div class="a-alert a-alert-success"><?= e($flashSuccess) ?></div>
        <?php endif; ?>

        <?php if ($flashError !== null): ?>
            <div class="a-alert a-alert-error"><?= e($flashError) ?></div>
        <?php endif; ?>

        <div class="backup-grid">

            <section class="panel backup-card">
                <div class="panel-head">
                    <h2>Скачать резервную копию</h2>
                </div>
                <div class="panel-body">
                    <p class="backup-text">
                        Будет создан полный SQL-дамп базы данных: структура таблиц и все записи.
                    </p>

                    <ul class="backup-meta">
                        <li><span>Текущая база</span><strong><?= e($database) ?></strong></li>
                        <li><span>Таблиц</span><strong><?= $tableCount ?></strong></li>
                        <li><span>Формат</span><strong>.sql</strong></li>
                    </ul>

                    <a class="a-btn a-btn-primary" href="backup.php?download=1">Скачать .sql</a>
                </div>
            </section>

            <section class="panel backup-card">
                <div class="panel-head">
                    <h2>Восстановить базу данных</h2>
                </div>
                <div class="panel-body">
                    <p class="backup-warning">
                        Восстановление перезапишет текущие таблицы и данные. Сначала скачайте резервную копию.
                    </p>

                    <form method="post" action="backup.php" enctype="multipart/form-data" class="backup-form">
                        <?= csrf_field() ?>

                        <div class="a-field">
                            <label for="backup">Файл резервной копии (.sql)</label>
                            <input type="file" id="backup" name="backup" class="a-input backup-file"
                                   accept=".sql,application/sql,text/plain" required>
                            <span class="a-field-hint">
                                Максимум 32 МБ. Лимиты PHP: <?= e($uploadLimit) ?> / <?= e($postLimit) ?>.
                            </span>
                        </div>

                        <button type="submit" class="a-btn a-btn-danger">Восстановить</button>
                    </form>
                </div>
            </section>

        </div>

        <section class="panel">
            <div class="panel-head">
                <h2>Что важно знать</h2>
            </div>
            <div class="panel-body">
                <ul class="backup-notes">
                    <li>Восстановление заменяет таблицы и данные текущей базы.</li>
                    <li>Используйте дампы, созданные этой страницей — они содержат структуру и данные.</li>
                    <li>Импорт выполняется запрос за запросом; при ошибке процесс останавливается.</li>
                    <li>После восстановления проверьте вход в систему и основные разделы.</li>
                </ul>
            </div>
        </section>

    </main>

</body>

</html>
