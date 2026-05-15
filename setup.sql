-- ─────────────────────────────────────────────
-- Run this once to set up the required tables
-- ─────────────────────────────────────────────

-- Table: your actual job posts
CREATE TABLE IF NOT EXISTS `jobs` (
  `id`               INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `title`            VARCHAR(255)    NOT NULL,
  `slug`             VARCHAR(300)    NOT NULL UNIQUE,
  `meta_description` VARCHAR(160)    DEFAULT NULL,
  `description`      LONGTEXT        NOT NULL,
  `raw_html`         LONGTEXT        DEFAULT NULL,
  `job_details`      JSON            DEFAULT NULL,
  `featured_image`   VARCHAR(500)    DEFAULT NULL,
  `apply_url`        VARCHAR(500)    DEFAULT NULL,
  `source_url`       VARCHAR(500)    DEFAULT NULL COMMENT 'Original post URL for reference',
  `status`           ENUM('draft','published') NOT NULL DEFAULT 'published',
  `created_at`       DATETIME        NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Table: tracks which source posts have already been processed (prevents duplicates)
CREATE TABLE IF NOT EXISTS `synced_jobs` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `source_url`   VARCHAR(500) NOT NULL COMMENT 'Original post URL',
  `job_id`       INT UNSIGNED NOT NULL COMMENT 'FK to jobs.id',
  `synced_at`    DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_source_url` (`source_url`),
  KEY `idx_job_id` (`job_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;