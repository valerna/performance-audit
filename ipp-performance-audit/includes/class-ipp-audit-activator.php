<?php

/**
 * Fired during plugin activation
 *
 * @package IPP_Performance_Audit
 * @subpackage Includes
 * @since 1.0.0
 */

namespace IPP_Performance_Audit\Includes;

if (!defined('ABSPATH')) {
    exit;
}

class IPP_Audit_Activator {
    
    /**
     * Plugin activation handler
     *
     * Creates necessary database tables, sets default options,
     * and schedules initial cron events
     *
     * @since 1.0.0
     */
    public static function activate() {
        // Check minimum requirements
        if (!self::check_requirements()) {
            deactivate_plugins(plugin_basename(IPP_AUDIT_PLUGIN_FILE));
            wp_die(
                __('IPP Performance Audit requires WordPress 5.0+ and PHP 7.2+', 'ipp-performance-audit'),
                __('Plugin Activation Error', 'ipp-performance-audit'),
                ['back_link' => true]
            );
        }
        
        // Create database tables
        self::create_tables();
        
        // Set default options
        self::set_default_options();
        
        // Schedule cron events
        self::schedule_events();
        
        // Create upload directories
        self::create_directories();
        
        // Clear any existing cache
        self::clear_cache();
        
        // Set activation flag for welcome message
        set_transient('ipp_audit_activated', true, 30);
        
        // Log activation
        self::log_activation();
    }
    
    /**
     * Check minimum requirements
     *
     * @return bool
     */
    private static function check_requirements() {
        global $wp_version;
        
        // Check WordPress version
        if (version_compare($wp_version, '5.0', '<')) {
            return false;
        }
        
        // Check PHP version
        if (version_compare(PHP_VERSION, '7.2', '<')) {
            return false;
        }
        
        // Check required PHP extensions
        $required_extensions = ['json', 'mysqli'];
        foreach ($required_extensions as $ext) {
            if (!extension_loaded($ext)) {
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Create custom database tables
     */
    private static function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        // Performance metrics table
        $table_metrics = $wpdb->prefix . 'ipp_performance_metrics';
        $sql_metrics = "CREATE TABLE IF NOT EXISTS $table_metrics (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            timestamp datetime DEFAULT CURRENT_TIMESTAMP,
            page_type varchar(50) DEFAULT NULL,
            page_id bigint(20) DEFAULT NULL,
            plugin_slug varchar(255) DEFAULT NULL,
            metric_type varchar(50) NOT NULL,
            metric_value float NOT NULL,
            details longtext DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_timestamp (timestamp),
            KEY idx_plugin (plugin_slug),
            KEY idx_type (metric_type),
            KEY idx_page (page_type, page_id)
        ) $charset_collate;";
        
        // Query log table
        $table_queries = $wpdb->prefix . 'ipp_query_log';
        $sql_queries = "CREATE TABLE IF NOT EXISTS $table_queries (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            timestamp datetime DEFAULT CURRENT_TIMESTAMP,
            query_hash varchar(32) NOT NULL,
            query_text text NOT NULL,
            execution_time float NOT NULL,
            calling_function varchar(255) DEFAULT NULL,
            plugin_slug varchar(255) DEFAULT NULL,
            rows_affected int DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_timestamp (timestamp),
            KEY idx_hash (query_hash),
            KEY idx_plugin (plugin_slug),
            KEY idx_time (execution_time)
        ) $charset_collate;";
        
        // Asset tracking table
        $table_assets = $wpdb->prefix . 'ipp_asset_tracking';
        $sql_assets = "CREATE TABLE IF NOT EXISTS $table_assets (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            asset_url text NOT NULL,
            asset_type varchar(20) NOT NULL,
            plugin_slug varchar(255) DEFAULT NULL,
            file_size int DEFAULT NULL,
            load_time float DEFAULT NULL,
            is_render_blocking tinyint(1) DEFAULT 0,
            is_duplicate tinyint(1) DEFAULT 0,
            page_types text DEFAULT NULL,
            last_seen datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_plugin (plugin_slug),
            KEY idx_type (asset_type),
            KEY idx_blocking (is_render_blocking)
        ) $charset_collate;";
        
        // Hook tracking table
        $table_hooks = $wpdb->prefix . 'ipp_hook_tracking';
        $sql_hooks = "CREATE TABLE IF NOT EXISTS $table_hooks (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            timestamp datetime DEFAULT CURRENT_TIMESTAMP,
            hook_name varchar(255) NOT NULL,
            hook_type varchar(20) NOT NULL,
            plugin_slug varchar(255) DEFAULT NULL,
            callback_function varchar(255) DEFAULT NULL,
            execution_time float DEFAULT NULL,
            memory_usage int DEFAULT NULL,
            priority int DEFAULT 10,
            PRIMARY KEY (id),
            KEY idx_hook (hook_name),
            KEY idx_plugin (plugin_slug),
            KEY idx_time (execution_time)
        ) $charset_collate;";
        
        // Reports table
        $table_reports = $wpdb->prefix . 'ipp_audit_reports';
        $sql_reports = "CREATE TABLE IF NOT EXISTS $table_reports (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            report_type varchar(50) NOT NULL,
            period_start datetime NOT NULL,
            period_end datetime NOT NULL,
            report_data longtext NOT NULL,
            recommendations longtext DEFAULT NULL,
            score int DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_created (created_at),
            KEY idx_type (report_type)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        dbDelta($sql_metrics);
        dbDelta($sql_queries);
        dbDelta($sql_assets);
        dbDelta($sql_hooks);
        dbDelta($sql_reports);
        
        // Store database version for future upgrades
        update_option('ipp_audit_db_version', '1.0.0');
    }
    
    /**
     * Set default plugin options
     */
    private static function set_default_options() {
        $defaults = [
            'ipp_audit_enabled' => true,
            'ipp_audit_monitoring_level' => 'balanced', // minimal, balanced, comprehensive
            'ipp_audit_data_retention' => 30, // days
            'ipp_audit_slow_query_threshold' => 0.05, // seconds
            'ipp_audit_memory_threshold' => 50, // MB
            'ipp_audit_excluded_plugins' => [],
            'ipp_audit_monitored_hooks' => ['init', 'wp', 'wp_head', 'wp_footer', 'admin_init'],
            'ipp_audit_track_ajax' => true,
            'ipp_audit_track_rest' => true,
            'ipp_audit_track_cron' => true,
            'ipp_audit_email_reports' => false,
            'ipp_audit_email_frequency' => 'weekly',
            'ipp_audit_email_recipients' => get_option('admin_email'),
            'ipp_audit_lighthouse_integration' => true,
            'ipp_audit_wpengine_optimization' => true,
            'ipp_audit_nitropack_aware' => true,
            'ipp_audit_perfmatters_compatible' => true,
            'ipp_audit_woocommerce_monitoring' => true,
            'ipp_audit_critical_css_detection' => true,
            'ipp_audit_lazy_load_analysis' => true,
            'ipp_audit_cdn_tracking' => true,
            'ipp_audit_database_optimization' => true,
            'ipp_audit_autoload_analysis' => true,
            'ipp_audit_transient_monitoring' => true,
            'ipp_audit_object_cache_tracking' => true
        ];
        
        foreach ($defaults as $option => $value) {
            if (get_option($option) === false) {
                add_option($option, $value);
            }
        }
        
        // Set initial benchmark data
        update_option('ipp_audit_baseline_metrics', [
            'page_load_time' => null,
            'time_to_first_byte' => null,
            'dom_content_loaded' => null,
            'largest_contentful_paint' => null,
            'first_input_delay' => null,
            'cumulative_layout_shift' => null,
            'total_blocking_time' => null
        ]);
    }
    
    /**
     * Schedule cron events
     */
    private static function schedule_events() {
        // Data cleanup cron
        if (!wp_next_scheduled('ipp_audit_cleanup')) {
            wp_schedule_event(time(), 'daily', 'ipp_audit_cleanup');
        }
        
        // Report generation cron
        if (!wp_next_scheduled('ipp_audit_generate_report')) {
            wp_schedule_event(time(), 'weekly', 'ipp_audit_generate_report');
        }
        
        // Performance snapshot cron
        if (!wp_next_scheduled('ipp_audit_performance_snapshot')) {
            wp_schedule_event(time(), 'hourly', 'ipp_audit_performance_snapshot');
        }
        
        // Database optimization cron
        if (!wp_next_scheduled('ipp_audit_optimize_tables')) {
            wp_schedule_event(time(), 'weekly', 'ipp_audit_optimize_tables');
        }
    }
    
    /**
     * Create necessary directories
     */
    private static function create_directories() {
        $upload_dir = wp_upload_dir();
        $audit_dir = $upload_dir['basedir'] . '/ipp-performance-audit';
        
        $directories = [
            $audit_dir,
            $audit_dir . '/reports',
            $audit_dir . '/exports',
            $audit_dir . '/cache',
            $audit_dir . '/logs'
        ];
        
        foreach ($directories as $dir) {
            if (!file_exists($dir)) {
                wp_mkdir_p($dir);
                
                // Add .htaccess for security
                $htaccess_content = "Options -Indexes\nDeny from all";
                file_put_contents($dir . '/.htaccess', $htaccess_content);
            }
        }
        
        // Create index.php files for additional security
        foreach ($directories as $dir) {
            if (!file_exists($dir . '/index.php')) {
                file_put_contents($dir . '/index.php', '<?php // Silence is golden');
            }
        }
    }
    
    /**
     * Clear cache from various caching plugins
     */
    private static function clear_cache() {
        // WP Engine
        if (class_exists('WpeCommon')) {
            if (method_exists('WpeCommon', 'purge_memcached')) {
                \WpeCommon::purge_memcached();
            }
            if (method_exists('WpeCommon', 'purge_varnish_cache')) {
                \WpeCommon::purge_varnish_cache();
            }
        }
        
        // W3 Total Cache
        if (function_exists('w3tc_flush_all')) {
            w3tc_flush_all();
        }
        
        // WP Super Cache
        if (function_exists('wp_cache_clear_cache')) {
            wp_cache_clear_cache();
        }
        
        // WP Rocket
        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain();
        }
        
        // Perfmatters
        if (class_exists('Perfmatters\Core')) {
            do_action('perfmatters_clear_cache');
        }
        
        // Clear WordPress object cache
        wp_cache_flush();
    }
    
    /**
     * Log activation for debugging
     */
    private static function log_activation() {
        $log_data = [
            'timestamp' => current_time('mysql'),
            'php_version' => PHP_VERSION,
            'wp_version' => get_bloginfo('version'),
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time'),
            'active_plugins' => get_option('active_plugins'),
            'theme' => get_option('stylesheet'),
            'site_url' => get_site_url(),
            'wp_engine' => defined('WPE_APIKEY'),
            'multisite' => is_multisite()
        ];
        
        update_option('ipp_audit_activation_log', $log_data);
    }
}