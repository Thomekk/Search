<?php

declare(strict_types=1);

defined('ROOT') || exit;

/* Подключение MySQL при первом обращении */
function db(): PDO
{
    static $pdo = null;

    if ($pdo !== null) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        env('DB_HOST'),
        (int)env('DB_PORT', '3306'),
        env('DB_NAME')
    );

    $pdo = new PDO(
        $dsn,
        env('DB_USER'),
        env('DB_PASSWORD'),
        [
            PDO::ATTR_ERRMODE =>
                PDO::ERRMODE_EXCEPTION,

            PDO::ATTR_DEFAULT_FETCH_MODE =>
                PDO::FETCH_ASSOC,

            PDO::ATTR_EMULATE_PREPARES =>
                false,

            PDO::ATTR_PERSISTENT =>
                false,

            PDO::ATTR_TIMEOUT =>
                3,

            PDO::MYSQL_ATTR_INIT_COMMAND =>
                "SET time_zone='+00:00'",

            PDO::MYSQL_ATTR_MULTI_STATEMENTS =>
                false
        ]
    );

    return $pdo;
}

/* Выполнение параметризованного SQL-запроса */
function sql(string $query, array $params = []): PDOStatement
{
    $stmt = db()->prepare($query);

    $stmt->execute($params);

    return $stmt;
}

/* Получение одной записи */
function row(string $query, array $params = []): ?array
{
    $result = sql($query, $params)->fetch();

    return $result === false ? null : $result;
}

/* Получение нескольких записей */
function rows(string $query, array $params = []): array
{
    return sql($query, $params)->fetchAll();
}

/* Получение одного значения */
function value(string $query, array $params = []): mixed
{
    return sql($query, $params)->fetchColumn();
}

/* Выполнение нескольких запросов в одной транзакции */
function transaction(callable $callback): mixed
{
    $pdo = db();

    $pdo->beginTransaction();

    try {

        $result = $callback();

        $pdo->commit();

        return $result;

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }
}
