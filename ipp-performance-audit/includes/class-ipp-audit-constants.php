<?php
// File: ipp-performance-audit/includes/class-ipp-audit-constants.php

/**
 * Plugin constants and configuration values
 */
class IPP_Audit_Constants {
    
    /**
     * Page types for classification
     */
    const PAGE_TYPES = array(
        'home'       => 'Homepage',
        'single'     => 'Single Post',
        'page'       => 'Page',
        'archive'    => 'Archive',
        'category'   => 'Category',
        'tag'        => 'Tag',
        'author'     => 'Author',
        'search'     => 'Search',
        'product'    => 'Product Page',
        'shop'       => 'Shop Page',
        'cart'       => 'Cart',
        'checkout'   => 'Checkout',
        'account'    => 'My Account',
        'admin'      => 'Admin',
        'ajax'       => 'AJAX',
        'rest'       => 'REST API',
        'cron'       => 'Cron Job',
        '404'        => '404 Error',
        'other'      => 'Other'
    );
    
    /**
     * Severity levels
     */
    const SEVERITY_LEVELS = array(
        'critical' => array(
            'label' => 'Critical',
            'color' => '#dc3545',
            'threshold' => 90
        ),
        'high' => array(
            'label' => 'High',
            'color' => '#fd7e14',
            'threshold' => 70
        ),
        'medium' => array(
            'label' => 'Medium',
            'color' => '#ffc107',
            'threshold' => 50
        ),
        'low' => array(
            'label' => 'Low',
            'color' => '#28a745',
            'threshold' => 30
        )
    );
    
    /**
     * Performance thresholds
     */
    const PERFORMANCE_THRESHOLDS = array(
        'load_time' => array(
            'excellent' => 1.0,
            'good'      => 2.0,
            'average'   => 3.0,
            'poor'      => 5.0
        ),
        'memory' => array(
            'excellent' => 32,  // MB
            'good'      => 64,
            'average'   => 128,
            'poor'      => 256
        ),
        'queries' => array(
            'excellent' => 25,
            'good'      => 50,
            'average'   => 100,
            'poor'      => 200
        ),
        'query_time' => array(
            'excellent' => 0.5,  // seconds
            'good'      => 1.0,
            'average'   => 2.0,
            'poor'      => 3.0
        )
    );
    
    /**
     * Known cache plugins for compatibility checking
     */
    const CACHE_PLUGINS = array(
        'wp-rocket/wp-rocket.php' => 'WP Rocket',
        'w3-total-cache/w3-total-cache.php' => 'W3 Total Cache',
        'wp-super-cache/wp-cache.php' => 'WP Super Cache',
        'litespeed-cache/litespeed-cache.php' => 'LiteSpeed Cache',
        'wp-fastest-cache/wpFastestCache.php' => 'WP Fastest Cache',
        'cache-enabler/cache-enabler.php' => 'Cache Enabler',
        'hyper-cache/plugin.php' => 'Hyper Cache',
        'comet-cache/comet-cache.php' => 'Comet Cache',
        'breeze/breeze.php' => 'Breeze',
        'sg-cachepress/sg-cachepress.php' => 'SG Optimizer',
        'powered-cache/powered-cache.php' => 'Powered Cache',
        'nginx-helper/nginx-helper.php' => 'Nginx Helper'
    );
    
    /**
     * Known optimization plugins
     */
    const OPTIMIZATION_PLUGINS = array(
        'perfmatters/perfmatters.php' => 'Perfmatters',
        'autoptimize/autoptimize.php' => 'Autoptimize',
        'wp-optimize/wp-optimize.php' => 'WP-Optimize',
        'clearfy/clearfy.php' => 'Clearfy',
        'asset-cleanup/wpacu.php' => 'Asset CleanUp',
        'wp-performance/wp-performance.php' => 'WP Performance',
        'flying-scripts/flying-scripts.php' => 'Flying Scripts',
        'flying-pages/flying-pages.php' => 'Flying Pages',
        'lazy-load-by-wp-rocket/lazy-load-by-wp-rocket.php' => 'Lazy Load by WP Rocket',
        'a3-lazy-load/a3-lazy-load.php' => 'a3 Lazy Load'
    );
    
    /**
     * Core WordPress hooks that indicate plugin activity
     */
    const CRITICAL_HOOKS = array(
        'init',
        'wp_loaded',
        'wp',
        'template_redirect',
        'wp_head',
        'wp_footer',
        'admin_init',
        'admin_menu',
        'wp_enqueue_scripts',
        'admin_enqueue_scripts'
    );
    
    /**
     * Database query types to monitor
     */
    const QUERY_TYPES = array(
        'SELECT',
        'INSERT',
        'UPDATE',
        'DELETE',
        'SHOW',
        'DESCRIBE',
        'CREATE',
        'DROP',
        'ALTER'
    );
    
    /**
     * Asset types to track
     */
    const ASSET_TYPES = array(
        'css' => array(
            'extensions' => array('.css', '.min.css'),
            'mime_types' => array('text/css')
        ),
        'js' => array(
            'extensions' => array('.js', '.min.js'),
            'mime_types' => array('application/javascript', 'text/javascript')
        ),
        'image' => array(
            'extensions' => array('.jpg', '.jpeg', '.png', '.gif', '.svg', '.webp', '.ico'),
            'mime_types' => array('image/jpeg', 'image/png', 'image/gif', 'image/svg+xml', 'image/webp')
        ),
        'font' => array(
            'extensions' => array('.woff', '.woff2', '.ttf', '.otf', '.eot'),
            'mime_types' => array('font/woff', 'font/woff2', 'font/ttf', 'font/otf', 'application/vnd.ms-fontobject')
        )
    );
    
    /**
     * Report types
     */
    const REPORT_TYPES = array(
        'daily_summary'     => 'Daily Summary',
        'weekly_analysis'   => 'Weekly Analysis',
        'plugin_impact'     => 'Plugin Impact Report',
        'optimization'      => 'Optimization Recommendations',
        'performance_audit' => 'Full Performance Audit',
        'comparison'        => 'Before/After Comparison',
        'custom'           => 'Custom Report'
    );
    
    /**
     * Get page type by WordPress conditionals
     */
    public static function get_current_page_type() {
        if (is_admin()) {
            return 'admin';
        } elseif (is_home() || is_front_page()) {
            return 'home';
        } elseif (is_single()) {
            if (function_exists('is_product') && is_product()) {
                return 'product';
            }
            return 'single';
        } elseif (is_page()) {
            if (function_exists('is_cart') && is_cart()) {
                return 'cart';
            } elseif (function_exists('is_checkout') && is_checkout()) {
                return 'checkout';
            } elseif (function_exists('is_account_page') && is_account_page()) {
                return 'account';
            }
            return 'page';
        } elseif (is_category()) {
            return 'category';
        } elseif (is_tag()) {
            return 'tag';
        } elseif (is_author()) {
            return 'author';
        } elseif (is_archive()) {
            if (function_exists('is_shop') && is_shop()) {
                return 'shop';
            }
            return 'archive';
        } elseif (is_search()) {
            return 'search';
        } elseif (is_404()) {
            return '404';
        } elseif (wp_doing_ajax()) {
            return 'ajax';
        } elseif (wp_doing_cron()) {
            return 'cron';
        } elseif (defined('REST_REQUEST') && REST_REQUEST) {
            return 'rest';
        }
        
        return 'other';
    }
    
    /**
     * Get performance rating based on value and metric type
     */
    public static function get_performance_rating($value, $metric_type) {
        if (!isset(self::PERFORMANCE_THRESHOLDS[$metric_type])) {
            return 'unknown';
        }
        
        $thresholds = self::PERFORMANCE_THRESHOLDS[$metric_type];
        
        if ($value <= $thresholds['excellent']) {
            return 'excellent';
        } elseif ($value <= $thresholds['good']) {
            return 'good';
        } elseif ($value <= $thresholds['average']) {
            return 'average';
        } elseif ($value <= $thresholds['poor']) {
            return 'poor';
        }
        
        return 'critical';
    }
    
    /**
     * Get severity color
     */
    public static function get_severity_color($severity) {
        return isset(self::SEVERITY_LEVELS[$severity]) 
            ? self::SEVERITY_LEVELS[$severity]['color'] 
            : '#6c757d';
    }
    
    /**
     * Check if plugin is a known cache plugin
     */
    public static function is_cache_plugin($plugin_file) {
        return isset(self::CACHE_PLUGINS[$plugin_file]);
    }
    
    /**
     * Check if plugin is a known optimization plugin
     */
    public static function is_optimization_plugin($plugin_file) {
        return isset(self::OPTIMIZATION_PLUGINS[$plugin_file]);
    }
    
    /**
     * Get asset type from URL
     */
    public static function get_asset_type($url) {
        $extension = strtolower(pathinfo($url, PATHINFO_EXTENSION));
        
        foreach (self::ASSET_TYPES as $type => $config) {
            foreach ($config['extensions'] as $ext) {
                if (strpos($ext, $extension) !== false) {
                    return $type;
                }
            }
        }
        
        return 'other';
    }
}