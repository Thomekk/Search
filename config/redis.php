<?php

declare(strict_types=1);

defined('ROOT') || exit;

/* Подключение Redis при первом обращении */
function redisConnection(): ?Redis
{
    static $redis = null;
    static $checked = false;

    if ($checked) {
        return $redis;
    }

    $checked = true;

    /* Redis отключён или расширение отсутствует */
    if (
        env('REDIS_ENABLED', '0') !== '1' ||
        !class_exists('Redis')
    ) {
        return null;
    }

    try {

        $client = new Redis();

        /* Ограничение ожидания соединения */
        if (!$client->connect(
            env('REDIS_HOST', '127.0.0.1'),
            (int)env('REDIS_PORT', '6379'),
            (float)env('REDIS_TIMEOUT', '0.3')
        )) {
            return null;
        }

        $client->setOption(
            Redis::OPT_READ_TIMEOUT,
            (float)env('REDIS_TIMEOUT', '0.3')
        );

        /* Авторизация Redis */
        $password = env('REDIS_PASSWORD');

        if ($password !== '') {

            $username = env('REDIS_USERNAME');

            $auth = $username !== ''
                ? [$username, $password]
                : $password;

            if (!$client->auth($auth)) {
                return null;
            }
        }

        /* Выбор базы Redis */
        $database = (int)env('REDIS_DATABASE', '0');

        if ($database !== 0 && !$client->select($database)) {
            return null;
        }

        /* Общий префикс ключей проекта */
        $client->setOption(
            Redis::OPT_PREFIX,
            env('REDIS_PREFIX', 'find:')
        );

        return $redis = $client;

    } catch (Throwable $e) {

        /* Недоступность Redis не останавливает поисковик */
        return null;
    }
}
