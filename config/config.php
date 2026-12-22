<?php

declare(strict_types=1);

defined('ROOT') || exit;

/* Загрузка конфигурации */
$config = parse_ini_file(
    ROOT . '/.env',
    false,
    INI_SCANNER_RAW
);

if ($config === false) {
    throw new RuntimeException('Cannot load .env');
}

/* Проверка обязательных параметров */
foreach ([
    'APP_KEY',
    'DB_HOST',
    'DB_NAME',
    'DB_USER',
    'DB_PASSWORD'
] as $key) {

    if (!isset($config[$key]) || $config[$key] === '') {
        throw new RuntimeException("Missing configuration: $key");
    }
}

/* Проверка секретного ключа */
if (!preg_match('/\A[a-f0-9]{64}\z/i', $config['APP_KEY'])) {
    throw new RuntimeException('Invalid APP_KEY');
}

/* Общие настройки */
define('CONFIG', $config);
define('APP_KEY', $config['APP_KEY']);
define('APP_URL', rtrim($config['APP_URL'] ?? '', '/'));

date_default_timezone_set(
    $config['APP_TIMEZONE'] ?? 'Europe/Moscow'
);

unset($config, $key);

/* Получение значения конфигурации */
function env(string $key, string $default = ''): string
{
    return (string)(CONFIG[$key] ?? $default);
}
