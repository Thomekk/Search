<?php

declare(strict_types=1);

defined('ROOT') || exit;

const SEARCH_LIMIT = 20;
const SEARCH_TAGS = 20;
const SEARCH_LENGTH = 40;
const SEARCH_CACHE = 30;


/* Отправка JSON-ответа */
function searchResponse(array $data, int $code = 200): never
{
    $json = json_encode(
        $data,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_THROW_ON_ERROR
    );

    http_response_code($code);

    echo $json;

    exit;
}


/* Проверка и нормализация входных тегов */
function normalizeTags(mixed $values): array
{
    if (
        !is_array($values) ||
        !array_is_list($values) ||
        !$values ||
        count($values) > SEARCH_TAGS
    ) {
        searchResponse(['error' => 'tags'], 422);
    }

    $tags = [];

    foreach ($values as $value) {

        if (!is_string($value)) {
            searchResponse(['error' => 'tag'], 422);
        }

        $tag = str_replace(
            'ё',
            'е',
            mb_strtolower(trim($value), 'UTF-8')
        );

        if (
            mb_strlen($tag, 'UTF-8') > SEARCH_LENGTH ||
            !preg_match(
                '/\A[\p{L}\p{N}][\p{L}\p{N}.+#_-]*\z/u',
                $tag
            )
        ) {
            searchResponse(['error' => 'tag'], 422);
        }

        $tags[] = $tag;
    }

    $tags = array_values(array_unique($tags));

    sort($tags, SORT_STRING);

    return $tags;
}


/* Проверка позиции следующей страницы */
function searchCursor(mixed $cursor): ?array
{
    if ($cursor === null) {
        return null;
    }

    if (
        !is_array($cursor) ||
        !isset($cursor['matches'], $cursor['id']) ||
        !is_int($cursor['matches']) ||
        !is_int($cursor['id']) ||
        $cursor['matches'] < 1 ||
        $cursor['matches'] > SEARCH_TAGS ||
        $cursor['id'] < 1
    ) {
        searchResponse(['error' => 'cursor'], 422);
    }

    return [
        'matches' => $cursor['matches'],
        'id' => $cursor['id']
    ];
}


/* Ограничение запросов при наличии Redis */
function searchRateLimit(?Redis $redis): void
{
    if (!$redis) {
        return;
    }

    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    $key = 'rate:search:' .
        hash_hmac('sha256', $ip, APP_KEY) .
        ':' . intdiv(time(), 60);

    try {

        $count = $redis->eval(
            "local n=redis.call('INCR',KEYS[1])
             if n==1 then
                redis.call('EXPIRE',KEYS[1],70)
             end
             return n",
            [$key],
            1
        );

        if ($count > 60) {

            header('Retry-After: 60');

            searchResponse(['error' => 'limit'], 429);
        }

    } catch (Throwable $e) {

        // Недоступность Redis не останавливает поиск.
    }
}


/* Получение ресурсов с сортировкой по совпавшим тегам */
function searchMySQL(array $tags, ?array $cursor): array
{
    $marks = implode(',', array_fill(0, count($tags), '?'));

    $params = $tags;

    $after = '';

    if ($cursor !== null) {

        $after = '
            WHERE (
                ranked.matches < ?
                OR (
                    ranked.matches = ?
                    AND ranked.resource_id < ?
                )
            )';

        $params[] = $cursor['matches'];
        $params[] = $cursor['matches'];
        $params[] = $cursor['id'];
    }

    // Дополнительная запись определяет наличие следующей страницы.
    $limit = SEARCH_LIMIT + 1;

    $items = rows(

        "SELECT
            r.id,
            r.title,
            r.description,
            r.url,
            UNIX_TIMESTAMP(r.expires_at) AS expires,
            ranked.matches

         FROM (

            SELECT
                rt.resource_id,
                COUNT(*) AS matches

            FROM tags t

            JOIN resource_tags rt
                ON rt.tag_id=t.id

            JOIN resources active_resource
                ON active_resource.id=rt.resource_id

            WHERE t.name IN ($marks)

                AND active_resource.status='active'

                AND active_resource.expires_at>UTC_TIMESTAMP()

            GROUP BY rt.resource_id

         ) ranked

         JOIN resources r
            ON r.id=ranked.resource_id

         $after

         ORDER BY ranked.matches DESC,
                  ranked.resource_id DESC

         LIMIT $limit",

        $params
    );

    if (!$items) {
        return ['items' => [], 'next' => null];
    }

    $hasMore = count($items) > SEARCH_LIMIT;

    if ($hasMore) {
        array_pop($items);
    }

    $last = $items[array_key_last($items)];

    $next = $hasMore ? [
        'matches' => (int)$last['matches'],
        'id' => (int)$last['id']
    ] : null;

    $ids = array_column($items, 'id');

    $marks = implode(',', array_fill(0, count($ids), '?'));

    // Один запрос для всех тегов страницы вместо запроса на каждый ресурс.
    $relations = rows(

        "SELECT
            rt.resource_id,
            t.name

         FROM resource_tags rt

         JOIN tags t
            ON t.id=rt.tag_id

         WHERE rt.resource_id IN ($marks)

         ORDER BY rt.resource_id,t.name",

        $ids
    );

    $resourceTags = [];

    foreach ($relations as $relation) {

        $resourceTags[$relation['resource_id']][] =
            $relation['name'];
    }

    $result = [];

    foreach ($items as $item) {

        $url = $item['url'];

        if (
            !filter_var($url, FILTER_VALIDATE_URL) ||
            !preg_match('~\Ahttps?://~i', $url)
        ) {
            continue;
        }

        $result[] = [

            'title' => $item['title'],

            'description' => $item['description'],

            'url' => $url,

            'tags' => $resourceTags[$item['id']] ?? [],

            'expires' => (int)$item['expires']

        ];
    }

    return [
        'items' => $result,
        'next' => $next
    ];
}


/* Поиск через Redis с автоматическим резервом MySQL */
function findResources(
    array $tags,
    ?array $cursor,
    ?Redis $redis
): array {

    $key = 'tag-search:v1:' . hash_hmac(
        'sha256',
        json_encode([$tags, $cursor], JSON_THROW_ON_ERROR),
        APP_KEY
    );

    if ($redis) {

        try {

            $cached = $redis->get($key);

            if ($cached !== false) {

                $result = json_decode(
                    $cached,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                if (
                    isset($result['items']) &&
                    is_array($result['items'])
                ) {
                    return $result;
                }
            }

        } catch (Throwable $e) {

            // Ошибка кеша: продолжаем через MySQL.
        }
    }

    $result = searchMySQL($tags, $cursor);

    if ($redis) {

        try {

            $ttl = SEARCH_CACHE;

            // Кеш не должен пережить окончание подписки.
            foreach ($result['items'] as $item) {

                $ttl = min(
                    $ttl,
                    $item['expires'] - time()
                );
            }

            if ($ttl > 0) {

                $redis->setex(
                    $key,
                    $ttl,
                    json_encode(
                        $result,
                        JSON_UNESCAPED_UNICODE |
                        JSON_THROW_ON_ERROR
                    )
                );
            }

        } catch (Throwable $e) {

            // Поиск доступен даже без кеширования.
        }
    }

    return $result;
}


/* Резерв для будущей статистики тегов */
function saveTagStatistics(array $tags, bool $empty): void
{
    /*
     * Позже:
     * 1. Увеличить общее количество запросов.
     * 2. Увеличить статистику отдельных тегов.
     * 3. Увеличить статистику сочетания тегов.
     * 4. Отдельно учитывать запросы без результатов.
     * 5. Учитывать уникальность посетителей за сутки.
     */
}


/* Обработка поискового POST-запроса */
function handleSearch(): never
{
    $type = strtolower(trim(explode(
        ';',
        $_SERVER['CONTENT_TYPE'] ?? ''
    )[0]));

    if ($type !== 'application/json') {
        searchResponse(['error' => 'content_type'], 415);
    }

    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 8192) {
        searchResponse(['error' => 'size'], 413);
    }

    $raw = file_get_contents(
        'php://input',
        false,
        null,
        0,
        8193
    );

    if ($raw === false || strlen($raw) > 8192) {
        searchResponse(['error' => 'size'], 413);
    }

    try {

        $data = json_decode(
            $raw,
            true,
            8,
            JSON_THROW_ON_ERROR
        );

    } catch (JsonException $e) {

        searchResponse(['error' => 'json'], 400);
    }

    if (!is_array($data)) {
        searchResponse(['error' => 'request'], 400);
    }

    $tags = normalizeTags($data['tags'] ?? null);

    $cursor = searchCursor($data['cursor'] ?? null);

    $redis = redisConnection();

    searchRateLimit($redis);

    $result = findResources(
        $tags,
        $cursor,
        $redis
    );

    // Первичный запрос учитывается один раз.
    // Нажатие «Показать ещё» не увеличивает статистику.
    if ($cursor === null) {

        saveTagStatistics(
            $tags,
            empty($result['items'])
        );
    }

    // Не отправляем клиенту служебные данные.
    foreach ($result['items'] as &$item) {
        unset($item['expires']);
    }

    unset($item);

    searchResponse($result);
}
