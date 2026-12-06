<?php

declare(strict_types=1);

/**
 * Резервное копирование и восстановление базы данных средствами PDO.
 *
 * Дамп содержит структуру таблиц и данные. Восстановление выполняется
 * запрос за запросом с отключёнными внешними ключами.
 */

const BACKUP_MAX_UPLOAD = 32 * 1024 * 1024;

function db_quote_identifier(string $identifier): string
{
    return '`' . str_replace('`', '``', $identifier) . '`';
}

/**
 * Полный SQL-дамп текущей базы данных.
 */
function db_backup_sql(PDO $pdo, string $database): string
{
    set_time_limit(0);

    $stamp = date('Y-m-d H:i:s');
    $database = $database !== '' ? $database : (string) $pdo->query('SELECT DATABASE()')->fetchColumn();

    $sql = "-- VolvoCarsBy database backup\n"
        . "-- Database: {$database}\n"
        . "-- Generated: {$stamp}\n"
        . "-- Restore with the admin panel or mysql client\n\n"
        . "SET NAMES utf8mb4;\n"
        . "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n"
        . "SET time_zone = '+00:00';\n"
        . "SET FOREIGN_KEY_CHECKS = 0;\n\n";

    $tables = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
    $viewsSql = '';

    foreach ($tables as $tableInfo) {
        $table = (string) ($tableInfo[0] ?? '');
        $type  = strtoupper((string) ($tableInfo[1] ?? 'BASE TABLE'));

        if ($table === '') {
            continue;
        }

        $quoted = db_quote_identifier($table);

        if ($type === 'VIEW') {
            $create = $pdo->query('SHOW CREATE VIEW ' . $quoted)->fetch(PDO::FETCH_ASSOC);
            $createSql = (string) ($create['Create View'] ?? '');
            // Убираем DEFINER, чтобы дамп восстанавливался под другим пользователем БД.
            $createSql = preg_replace('/\sDEFINER=`[^`]*`@`[^`]*`/i', '', $createSql) ?? $createSql;

            if ($createSql !== '') {
                $viewsSql .= "DROP VIEW IF EXISTS {$quoted};\n{$createSql};\n\n";
            }
            continue;
        }

        $create = $pdo->query('SHOW CREATE TABLE ' . $quoted)->fetch(PDO::FETCH_ASSOC);
        $createSql = (string) ($create['Create Table'] ?? '');

        $sql .= "DROP TABLE IF EXISTS {$quoted};\n";
        if ($createSql !== '') {
            $sql .= $createSql . ";\n\n";
        }

        $rows = $pdo->query('SELECT * FROM ' . $quoted);
        $columns = null;
        $batch = [];

        while (($row = $rows->fetch(PDO::FETCH_ASSOC)) !== false) {
            if ($columns === null) {
                $columns = array_keys($row);
            }

            $values = [];
            foreach ($row as $value) {
                $values[] = $value === null ? 'NULL' : $pdo->quote((string) $value);
            }
            $batch[] = '(' . implode(', ', $values) . ')';

            if (count($batch) >= 100) {
                $sql .= db_insert_sql($quoted, $columns, $batch);
                $batch = [];
            }
        }

        if ($batch !== []) {
            $sql .= db_insert_sql($quoted, $columns, $batch);
        }

        $sql .= "\n";
    }

    $sql .= $viewsSql;
    $sql .= "SET FOREIGN_KEY_CHECKS = 1;\n";

    return $sql;
}

/**
 * @param array<int, string> $columns
 * @param array<int, string> $values
 */
function db_insert_sql(string $table, array $columns, array $values): string
{
    $columnList = implode(', ', array_map('db_quote_identifier', $columns));

    return "INSERT INTO {$table} ({$columnList}) VALUES\n"
        . implode(",\n", $values) . ";\n";
}

/**
 * Разбивает SQL-файл на отдельные запросы, учитывая строки и комментарии.
 *
 * @return array<int, string>
 */
function db_split_sql(string $sql): array
{
    $sql = preg_replace('/^\xEF\xBB\xBF/', '', $sql) ?? $sql;
    $statements = [];
    $buffer = '';
    $length = strlen($sql);

    $inSingle = false;
    $inDouble = false;
    $inBacktick = false;
    $inLineComment = false;
    $inBlockComment = false;

    for ($i = 0; $i < $length; $i++) {
        $char = $sql[$i];
        $next = $i + 1 < $length ? $sql[$i + 1] : '';

        if ($inLineComment) {
            if ($char === "\n") {
                $inLineComment = false;
                $buffer .= "\n";
            }
            continue;
        }

        if ($inBlockComment) {
            if ($char === '*' && $next === '/') {
                $inBlockComment = false;
                $i++;
            }
            continue;
        }

        if ($inSingle || $inDouble || $inBacktick) {
            $buffer .= $char;

            if ($char === '\\' && $next !== '') {
                $buffer .= $next;
                $i++;
                continue;
            }

            if ($inSingle && $char === "'") {
                if ($next === "'") {
                    $buffer .= $next;
                    $i++;
                } else {
                    $inSingle = false;
                }
            } elseif ($inDouble && $char === '"') {
                if ($next === '"') {
                    $buffer .= $next;
                    $i++;
                } else {
                    $inDouble = false;
                }
            } elseif ($inBacktick && $char === '`') {
                if ($next === '`') {
                    $buffer .= $next;
                    $i++;
                } else {
                    $inBacktick = false;
                }
            }
            continue;
        }

        if ($char === '-' && $next === '-' && ($i + 2 >= $length || ctype_space($sql[$i + 2]))) {
            $inLineComment = true;
            $i++;
            continue;
        }

        if ($char === '#') {
            $inLineComment = true;
            continue;
        }

        if ($char === '/' && $next === '*') {
            $inBlockComment = true;
            $i++;
            continue;
        }

        if ($char === "'") {
            $inSingle = true;
            $buffer .= $char;
            continue;
        }

        if ($char === '"') {
            $inDouble = true;
            $buffer .= $char;
            continue;
        }

        if ($char === '`') {
            $inBacktick = true;
            $buffer .= $char;
            continue;
        }

        if ($char === ';') {
            $statement = trim($buffer);
            if ($statement !== '') {
                $statements[] = $statement;
            }
            $buffer = '';
            continue;
        }

        $buffer .= $char;
    }

    $statement = trim($buffer);
    if ($statement !== '') {
        $statements[] = $statement;
    }

    return $statements;
}

function db_restore_statement_allowed(string $statement): bool
{
    $statement = ltrim($statement);

    if (preg_match('/^(DELIMITER|CREATE\s+(PROCEDURE|FUNCTION|TRIGGER|EVENT|USER|DATABASE)|ALTER\s+USER|DROP\s+(DATABASE|USER)|GRANT|REVOKE|USE\s|LOAD\s+DATA|SHUTDOWN|KILL)\b/i', $statement)) {
        return false;
    }

    if (preg_match('/\bINTO\s+(OUT|DUMP)FILE\b/i', $statement)) {
        return false;
    }

    return (bool) preg_match(
        '/^(SET|DROP\s+TABLE|DROP\s+VIEW|CREATE\s+TABLE|CREATE\s+.*\bVIEW\b|INSERT|REPLACE|ALTER\s+TABLE|TRUNCATE|DELETE|UPDATE|LOCK\s+TABLES|UNLOCK\s+TABLES|START\s+TRANSACTION|COMMIT|ROLLBACK|CREATE\s+INDEX|DROP\s+INDEX)\b/i',
        $statement
    );
}

/**
 * Восстанавливает базу из SQL-дампа.
 *
 * @return array{ok:bool, executed:int, error?:string, statement?:string, forbidden?:bool}
 */
function db_restore_sql(PDO $pdo, string $sql): array
{
    set_time_limit(0);

    $statements = db_split_sql($sql);
    if ($statements === []) {
        return ['ok' => false, 'executed' => 0, 'error' => 'Файл не содержит SQL-запросов.'];
    }

    $executed = 0;

    try {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

        foreach ($statements as $statement) {
            if (!db_restore_statement_allowed($statement)) {
                return [
                    'ok'        => false,
                    'executed'  => $executed,
                    'error'     => 'Запрос не разрешён при восстановлении.',
                    'statement' => mb_substr($statement, 0, 200),
                    'forbidden' => true,
                ];
            }

            $pdo->exec($statement);
            $executed++;
        }
    } catch (PDOException $e) {
        return [
            'ok'        => false,
            'executed'  => $executed,
            'error'     => $e->getMessage(),
            'statement' => mb_substr($statement ?? '', 0, 200),
        ];
    } finally {
        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        } catch (PDOException $e) {
            // Соединение могло быть разорвано — не маскируем исходную ошибку.
        }
    }

    return ['ok' => true, 'executed' => $executed];
}
