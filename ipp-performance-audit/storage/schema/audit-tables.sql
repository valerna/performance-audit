
/* ===== FILE 5: /storage/schema/audit-tables.sql ===== */
-- File: /storage/schema/audit-tables.sql
-- IPP Audit Database Schema

-- Main metrics table
CREATE TABLE IF NOT EXISTS `{prefix}ipp_audit_metrics` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `metric_type` varchar(50) NOT NULL,
  `metric_name` varchar(100) NOT NULL,
  `value` decimal(10,4) NOT NULL,
  `unit` varchar(20) DEFAULT NULL,
  `page_type` varchar(50) DEFAULT NULL,
  `url` varchar(255) DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `session_id` varchar(32) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_metric_type` (`metric_type`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_page_type` (`page_type`),
  KEY `idx_session` (`session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Plugin performance metrics
CREATE TABLE IF NOT EXISTS `{prefix}ipp_audit_plugin_metrics` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `plugin_name` varchar(255) NOT NULL,
  `plugin_file` varchar(255) NOT NULL,
  `hook_name` varchar(100) DEFAULT NULL,
  `hook_type` enum('action','filter') DEFAULT NULL,
  `priority` int(11) DEFAULT 10,
  `load_time` decimal(10,6) NOT NULL,
  `memory_usage` bigint(20) unsigned DEFAULT NULL,
  `queries_count` int(11) DEFAULT 0,
  `page_type` varchar(50) DEFAULT NULL,
  `url` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_plugin_name` (`plugin_name`),
  KEY `idx_hook_name` (`hook_name`),
  KEY `idx_load_time` (`load_time`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Database query log
CREATE TABLE IF NOT EXISTS `{prefix}ipp_audit_query_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `query_hash` varchar(32) NOT NULL,
  `query_type` enum('SELECT','INSERT','UPDATE','DELETE','OTHER') NOT NULL,
  `query_text` text,
  `query_time` decimal(10,6) NOT NULL,
  `rows_affected` int(11) DEFAULT NULL,
  `calling_function` varchar(255) DEFAULT NULL,
  `calling_plugin` varchar(255) DEFAULT NULL,
  `backtrace` text,
  `page_type` varchar(50) DEFAULT NULL,
  `url` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_query_hash` (`query_hash`),
  KEY `idx_query_type` (`query_type`),
  KEY `idx_query_time` (`query_time`),
  KEY `idx_calling_plugin` (`calling_plugin`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Asset loading tracking
CREATE TABLE IF NOT EXISTS `{prefix}ipp_audit_assets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `asset_handle` varchar(100) DEFAULT NULL,
  `asset_url` varchar(500) NOT NULL,
  `asset_type` enum('css','js','image','font','other') NOT NULL,
  `file_size` bigint(20) unsigned DEFAULT NULL,
  `load_time` decimal(10,6) DEFAULT NULL,
  `load_order` int(11) DEFAULT NULL,
  `dependencies` text,
  `version` varchar(50) DEFAULT NULL,
  `is_external` tinyint(1) DEFAULT 0,
  `is_async` tinyint(1) DEFAULT 0,
  `is_defer` tinyint(1) DEFAULT 0,
  `is_inline` tinyint(1) DEFAULT 0,
  `is_render_blocking` tinyint(1) DEFAULT 0,
  `is_duplicate` tinyint(1) DEFAULT 0,
  `library_name` varchar(100) DEFAULT NULL,
  `source_plugin` varchar(255) DEFAULT NULL,
  `page_type` varchar(50) DEFAULT NULL,
  `url` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_asset_type` (`asset_type`),
  KEY `idx_load_time` (`load_time`),
  KEY `idx_source_plugin` (`source_plugin`),
  KEY `idx_page_type` (`page_type`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- AJAX calls tracking
CREATE TABLE IF NOT EXISTS `{prefix}ipp_audit_ajax` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `action_name` varchar(100) NOT NULL,
  `request_method` varchar(10) DEFAULT 'POST',
  `response_time` decimal(10,6) NOT NULL,
  `response_code` int(11) DEFAULT NULL,
  `payload_size` bigint(20) unsigned DEFAULT NULL,
  `response_size` bigint(20) unsigned DEFAULT NULL,
  `memory_usage` bigint(20) unsigned DEFAULT NULL,
  `calling_plugin` varchar(255) DEFAULT NULL,
  `is_admin` tinyint(1) DEFAULT 0,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `page_url` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_action_name` (`action_name`),
  KEY `idx_response_time` (`response_time`),
  KEY `idx_calling_plugin` (`calling_plugin`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cache performance metrics
CREATE TABLE IF NOT EXISTS `{prefix}ipp_audit_cache_metrics` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cache_type` enum('object','page','browser','cdn','opcache') NOT NULL,
  `cache_key` varchar(255) DEFAULT NULL,
  `cache_group` varchar(100) DEFAULT NULL,
  `operation` enum('get','set','delete','hit','miss') NOT NULL,
  `execution_time` decimal(10,6) DEFAULT NULL,
  `data_size` bigint(20) unsigned DEFAULT NULL,
  `hit_rate` decimal(5,2) DEFAULT NULL,
  `calling_function` varchar(255) DEFAULT NULL,
  `page_type` varchar(50) DEFAULT NULL,
  `url` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cache_type` (`cache_type`),
  KEY `idx_operation` (`operation`),
  KEY `idx_cache_group` (`cache_group`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- CDN analytics
CREATE TABLE IF NOT EXISTS `{prefix}ipp_audit_cdn_metrics` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cdn_provider` varchar(50) DEFAULT NULL,
  `resource_url` varchar(500) NOT NULL,
  `resource_type` varchar(50) DEFAULT NULL,
  `response_time` decimal(10,6) DEFAULT NULL,
  `cache_status` enum('hit','miss','bypass','expired') DEFAULT NULL,
  `bandwidth_saved` bigint(20) unsigned DEFAULT NULL,
  `edge_location` varchar(50) DEFAULT NULL,
  `page_url` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cdn_provider` (`cdn_provider`),
  KEY `idx_cache_status` (`cache_status`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Memory snapshots
CREATE TABLE IF NOT EXISTS `{prefix}ipp_audit_memory_snapshots` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `snapshot_point` varchar(100) NOT NULL,
  `memory_usage` bigint(20) unsigned NOT NULL,
  `memory_peak` bigint(20) unsigned NOT NULL,
  `memory_limit` bigint(20) unsigned DEFAULT NULL,
  `execution_time` decimal(10,6) DEFAULT NULL,
  `included_files` int(11) DEFAULT NULL,
  `page_type` varchar(50) DEFAULT NULL,
  `url` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_snapshot_point` (`snapshot_point`),
  KEY `idx_memory_usage` (`memory_usage`),
  KEY `idx_page_type` (`page_type`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Hook execution tracking
CREATE TABLE IF NOT EXISTS `{prefix}ipp_audit_hooks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `hook_name` varchar(100) NOT NULL,
  `hook_type` enum('action','filter') NOT NULL,
  `callback_count` int(11) DEFAULT 0,
  `total_execution_time` decimal(10,6) DEFAULT NULL,
  `avg_execution_time` decimal(10,6) DEFAULT NULL,
  `max_execution_time` decimal(10,6) DEFAULT NULL,
  `memory_impact` bigint(20) DEFAULT NULL,
  `page_type` varchar(50) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_hook_name` (`hook_name`),
  KEY `idx_hook_type` (`hook_type`),
  KEY `idx_execution_time` (`total_execution_time`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Autoload options analysis
CREATE TABLE IF NOT EXISTS `{prefix}ipp_audit_autoload` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `option_name` varchar(191) NOT NULL,
  `option_size` bigint(20) unsigned NOT NULL,
  `load_time` decimal(10,6) DEFAULT NULL,
  `is_serialized` tinyint(1) DEFAULT 0,
  `source_plugin` varchar(255) DEFAULT NULL,
  `recommendation` text,
  `analyzed_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_option_name` (`option_name`),
  KEY `idx_option_size` (`option_size`),
  KEY `idx_source_plugin` (`source_plugin`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Event logs
CREATE TABLE IF NOT EXISTS `{prefix}ipp_audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `event_type` varchar(50) NOT NULL,
  `event_data` text,
  `severity` enum('info','warning','error','critical') DEFAULT 'info',
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_event_type` (`event_type`),
  KEY `idx_severity` (`severity`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Reports metadata
CREATE TABLE IF NOT EXISTS `{prefix}ipp_audit_reports` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `report_name` varchar(255) NOT NULL,
  `report_type` varchar(50) NOT NULL,
  `report_data` longtext,
  `recommendations` text,
  `score` int(11) DEFAULT NULL,
  `generated_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_report_type` (`report_type`),
  KEY `idx_score` (`score`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create indexes for performance
CREATE INDEX idx_combined_plugin_metrics ON `{prefix}ipp_audit_plugin_metrics` (`plugin_name`, `created_at`, `load_time`);
CREATE INDEX idx_combined_query_log ON `{prefix}ipp_audit_query_log` (`calling_plugin`, `query_type`, `created_at`);
CREATE INDEX idx_combined_assets ON `{prefix}ipp_audit_assets` (`source_plugin`, `asset_type`, `created_at`);
CREATE INDEX idx_combined_ajax ON `{prefix}ipp_audit_ajax` (`calling_plugin`, `action_name`, `created_at`);