SET NAMES utf8mb4;

-- =====================================================
-- 1. РЕСУРСЫ РЕКЛАМОДАТЕЛЕЙ
-- =====================================================

CREATE TABLE IF NOT EXISTS `resources` (

    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    `url` VARCHAR(1024) NOT NULL,

    `title` VARCHAR(100) NOT NULL,

    `description` VARCHAR(500) NOT NULL,

    `status` ENUM(
        'pending_payment',
        'moderation',
        'active',
        'suspended',
        'rejected',
        'expired'
    ) NOT NULL DEFAULT 'pending_payment',

    `created_at` DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    `updated_at` DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    `expires_at` DATETIME DEFAULT NULL,

    PRIMARY KEY (`id`),

    KEY `idx_status_expires` (`status`, `expires_at`)

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 2. УНИКАЛЬНЫЕ ТЕГИ
-- =====================================================

CREATE TABLE IF NOT EXISTS `tags` (

    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    `name` VARCHAR(40) NOT NULL,

    PRIMARY KEY (`id`),

    UNIQUE KEY `uq_name` (`name`)

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_bin;


-- =====================================================
-- 3. СВЯЗИ РЕСУРСОВ С ТЕГАМИ
-- =====================================================

CREATE TABLE IF NOT EXISTS `resource_tags` (

    `resource_id` BIGINT UNSIGNED NOT NULL,

    `tag_id` BIGINT UNSIGNED NOT NULL,

    PRIMARY KEY (`resource_id`, `tag_id`),

    KEY `idx_tag_resource` (`tag_id`, `resource_id`),

    CONSTRAINT `fk_rt_resource`

        FOREIGN KEY (`resource_id`)
        REFERENCES `resources` (`id`)

        ON DELETE CASCADE,

    CONSTRAINT `fk_rt_tag`

        FOREIGN KEY (`tag_id`)
        REFERENCES `tags` (`id`)

        ON DELETE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 4. ОБЩАЯ СТАТИСТИКА ПОИСКА ЗА СУТКИ
-- =====================================================

CREATE TABLE IF NOT EXISTS `search_stats` (

    `stat_date` DATE NOT NULL,

    `requests` BIGINT UNSIGNED NOT NULL DEFAULT 0,

    `full_matches` BIGINT UNSIGNED NOT NULL DEFAULT 0,

    `partial_matches` BIGINT UNSIGNED NOT NULL DEFAULT 0,

    `empty_matches` BIGINT UNSIGNED NOT NULL DEFAULT 0,

    PRIMARY KEY (`stat_date`)

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 5. СТАТИСТИКА ОТДЕЛЬНЫХ ТЕГОВ
-- =====================================================

CREATE TABLE IF NOT EXISTS `tag_stats` (

    `tag_id` BIGINT UNSIGNED NOT NULL,

    `stat_date` DATE NOT NULL,

    `requests` BIGINT UNSIGNED NOT NULL DEFAULT 0,

    PRIMARY KEY (`tag_id`, `stat_date`),

    KEY `idx_tag_stats_date` (`stat_date`, `requests`),

    CONSTRAINT `fk_tag_stats_tag`

        FOREIGN KEY (`tag_id`)
        REFERENCES `tags` (`id`)

        ON DELETE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 6. УНИКАЛЬНЫЕ СОЧЕТАНИЯ ТЕГОВ
-- =====================================================

CREATE TABLE IF NOT EXISTS `tag_combinations` (

    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    `combination_hash` BINARY(32) NOT NULL,

    `tag_ids` VARCHAR(420)
        CHARACTER SET ascii
        COLLATE ascii_bin
        NOT NULL,

    `tag_count` TINYINT UNSIGNED NOT NULL,

    `approved` TINYINT UNSIGNED NOT NULL DEFAULT 0,

    `created_at` DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),

    UNIQUE KEY `uq_combination_hash` (`combination_hash`)

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 7. СУТОЧНАЯ СТАТИСТИКА СОЧЕТАНИЙ
-- =====================================================

CREATE TABLE IF NOT EXISTS `combination_stats` (

    `combination_id` BIGINT UNSIGNED NOT NULL,

    `stat_date` DATE NOT NULL,

    `requests` BIGINT UNSIGNED NOT NULL DEFAULT 0,

    `full_matches` BIGINT UNSIGNED NOT NULL DEFAULT 0,

    `partial_matches` BIGINT UNSIGNED NOT NULL DEFAULT 0,

    `empty_matches` BIGINT UNSIGNED NOT NULL DEFAULT 0,

    PRIMARY KEY (`combination_id`, `stat_date`),

    KEY `idx_combination_date`
        (`stat_date`, `requests`),

    CONSTRAINT `fk_combination_stats`

        FOREIGN KEY (`combination_id`)
        REFERENCES `tag_combinations` (`id`)

        ON DELETE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


-- =====================================================
-- 8. УНИКАЛЬНЫЕ ПОСЕТИТЕЛИ ЗА СУТКИ
-- =====================================================

CREATE TABLE IF NOT EXISTS `search_visitors` (

    `stat_date` DATE NOT NULL,

    `combination_id` BIGINT UNSIGNED NOT NULL,

    `visitor_hash` BINARY(32) NOT NULL,

    `had_empty` TINYINT UNSIGNED NOT NULL DEFAULT 0,

    `had_partial` TINYINT UNSIGNED NOT NULL DEFAULT 0,

    PRIMARY KEY (
        `stat_date`,
        `combination_id`,
        `visitor_hash`
    ),

    KEY `idx_daily_visitor`
        (`stat_date`, `visitor_hash`),

    KEY `idx_visitor_combination`
        (`combination_id`, `stat_date`),

    CONSTRAINT `fk_search_visitor_combination`

        FOREIGN KEY (`combination_id`)
        REFERENCES `tag_combinations` (`id`)

        ON DELETE CASCADE

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
